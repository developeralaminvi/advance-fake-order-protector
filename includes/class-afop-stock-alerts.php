<?php
/**
 * Optional inventory reminders for products that manage their own stock.
 *
 * @package Advance_Fake_Order_Protector
 */

if (!defined('ABSPATH')) {
    exit;
}

class AFOP_Stock_Alerts {
    /** Request-local results; inventory is never cached between requests. */
    private $results = array();

    public function __construct() {
        add_action('init', array($this, 'sync_schedule'));
        add_action('admin_menu', array($this, 'register_menu'));
        add_action('admin_post_afop_save_stock_alerts', array($this, 'save_settings'));
        add_action('admin_notices', array($this, 'render_notice'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_notice_script'));
        add_action('wp_ajax_afop_dismiss_stock_notice', array($this, 'dismiss_notice'));
        add_action('afop_stock_daily_check', array($this, 'send_daily_email'));
        add_action('afop_stock_changed_check', array($this, 'send_daily_email'));
        add_action('woocommerce_product_set_stock', array($this, 'stock_changed'));
        add_action('woocommerce_variation_set_stock', array($this, 'stock_changed'));
        add_action('woocommerce_update_product', array($this, 'stock_changed'));
        add_action('woocommerce_update_product_variation', array($this, 'stock_changed'));
        add_action('woocommerce_new_product', array($this, 'stock_changed'));
        add_action('woocommerce_new_product_variation', array($this, 'stock_changed'));
    }

    public function enabled() {
        return get_option('afop_stock_alerts_enabled', 'no') === 'yes';
    }

    public function threshold() {
        return max(0, min(1000000, (int) get_option('afop_stock_alert_threshold', 20)));
    }

    private function today() {
        return wp_date('Y-m-d');
    }

    public function sync_schedule() {
        if (!$this->enabled()) {
            if (wp_next_scheduled('afop_stock_daily_check')) {
                wp_clear_scheduled_hook('afop_stock_daily_check');
            }
            if (wp_next_scheduled('afop_stock_changed_check')) {
                wp_clear_scheduled_hook('afop_stock_changed_check');
            }
            return;
        }
        if (!wp_next_scheduled('afop_stock_daily_check')) {
            wp_schedule_event(time() + MINUTE_IN_SECONDS, 'daily', 'afop_stock_daily_check');
        }
    }

    /** Coalesce stock changes; never send email inside a checkout request. */
    public function stock_changed() {
        $this->results = array();
        if ($this->enabled() && !wp_next_scheduled('afop_stock_changed_check')) {
            wp_schedule_single_event(time() + 30, 'afop_stock_changed_check');
        }
    }

    /**
     * WooCommerce's stock lookup avoids scanning the entire catalog in PHP.
     * The own-stock meta check excludes variations inheriting a parent's stock.
     * Draft/private/trashed products and children of unpublished parents are omitted.
     */
    public function low_stock($page = 1, $limit = 20) {
        if (!$this->enabled()) {
            return array('products' => array(), 'total' => 0);
        }
        $page = max(1, (int) $page);
        $limit = max(1, min(100, (int) $limit));
        $key = $this->threshold() . ':' . $page . ':' . $limit;
        if (isset($this->results[$key])) {
            return $this->results[$key];
        }
        global $wpdb;
        $lookup = $wpdb->prefix . 'wc_product_meta_lookup';
        $from = $wpdb->prepare(
            "FROM %i AS inventory INNER JOIN %i AS product ON product.ID = inventory.product_id
            WHERE product.post_type IN ('product', 'product_variation') AND product.post_status = 'publish'
            AND inventory.stock_quantity IS NOT NULL AND inventory.stock_quantity <= %d
            AND EXISTS (SELECT 1 FROM %i AS stock_setting WHERE stock_setting.post_id = product.ID
                AND stock_setting.meta_key = '_manage_stock' AND stock_setting.meta_value = 'yes')
            AND (product.post_type = 'product' OR EXISTS (SELECT 1 FROM %i AS parent
                WHERE parent.ID = product.post_parent AND parent.post_status = 'publish' AND parent.post_type = 'product'))",
            $lookup, $wpdb->posts, $this->threshold(), $wpdb->postmeta, $wpdb->posts
        );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Fully prepared lookup query; inventory must reflect current quantities in this request.
        $total = (int) $wpdb->get_var('SELECT COUNT(*) ' . $from);
        $pagination = $wpdb->prepare(' ORDER BY inventory.stock_quantity ASC, product.ID ASC LIMIT %d OFFSET %d', $limit, ($page - 1) * $limit);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Both SQL fragments are prepared above; bounded IDs hydrate through WooCommerce CRUD.
        $ids = $wpdb->get_col('SELECT product.ID ' . $from . $pagination);
        $products = array();
        foreach ($ids as $id) {
            $product = wc_get_product($id);
            if ($product && $product->get_manage_stock('edit') === true && $product->get_stock_quantity('edit') !== null && $product->get_stock_quantity('edit') <= $this->threshold()) {
                $products[] = $product;
            }
        }
        $this->results[$key] = array('products' => $products, 'total' => $total);
        return $this->results[$key];
    }

    public function register_menu() {
        add_submenu_page('afop-settings', __('Low Stock & Alerts', 'advance-fake-order-protector'), __('Stock Alerts', 'advance-fake-order-protector'), 'manage_woocommerce', 'afop-stock-alerts', array($this, 'render_page'));
    }

    private function page_url() {
        return admin_url('admin.php?page=afop-stock-alerts');
    }

    private function edit_url($product) {
        $id = $product->is_type('variation') ? $product->get_parent_id() : $product->get_id();
        return admin_url('post.php?post=' . absint($id) . '&action=edit');
    }

    public function save_settings() {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('You cannot manage stock alerts.', 'advance-fake-order-protector'), '', array('response' => 403));
        }
        check_admin_referer('afop_save_stock_alerts');
        $email = isset($_POST['afop_stock_alert_email']) ? sanitize_email(wp_unslash($_POST['afop_stock_alert_email'])) : '';
        $raw_email = isset($_POST['afop_stock_alert_email']) ? trim(sanitize_text_field(wp_unslash($_POST['afop_stock_alert_email']))) : '';
        if ($raw_email !== '' && (!is_email($email) || $email !== $raw_email)) {
            wp_safe_redirect(add_query_arg('afop_stock_error', 'email', $this->page_url()));
            exit;
        }
        $threshold = isset($_POST['afop_stock_alert_threshold']) ? max(0, min(1000000, (int) $_POST['afop_stock_alert_threshold'])) : 20;
        update_option('afop_stock_alert_threshold', $threshold, false);
        update_option('afop_stock_alert_email', $email, false);
        update_option('afop_stock_alerts_enabled', isset($_POST['afop_stock_alerts_enabled']) ? 'yes' : 'no', false);
        $this->results = array();
        $this->sync_schedule();
        $this->stock_changed();
        wp_safe_redirect(add_query_arg('afop_stock_saved', '1', $this->page_url()));
        exit;
    }

    public function render_page() {
        if (!current_user_can('manage_woocommerce')) {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination; access is checked above and all settings writes require a nonce.
        $page = isset($_GET['paged']) ? max(1, absint($_GET['paged'])) : 1;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This flag only displays a fixed confirmation message; it changes no settings.
        $saved = isset($_GET['afop_stock_saved']);
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This flag only displays a fixed validation message; it changes no settings.
        $error = isset($_GET['afop_stock_error']);
        $data = $this->low_stock($page);
        ?>
        <div class="wrap afop-admin-wrap afop-stock-page">
            <div class="afop-header-banner">
                <div class="afop-header-top"><span><?php esc_html_e('SARKAR IT / STORE TOOLS', 'advance-fake-order-protector'); ?></span><span class="afop-version">v<?php echo esc_html(AFOP_VERSION); ?></span></div>
                <div class="afop-header-content"><h1><span class="dashicons dashicons-archive" aria-hidden="true"></span> <?php esc_html_e('Low Stock & Alerts', 'advance-fake-order-protector'); ?></h1>
                <p><?php esc_html_e('Keep an eye on inventory. Restock before your next sale.', 'advance-fake-order-protector'); ?></p></div>
            </div>
            <hr class="wp-header-end">
            <?php if ($saved) : ?>
                <div class="notice notice-success"><p><?php esc_html_e('Stock alert settings saved.', 'advance-fake-order-protector'); ?></p></div>
            <?php endif; ?>
            <?php if ($error) : ?>
                <div class="notice notice-error"><p><?php esc_html_e('Enter a valid email address. Settings were not changed.', 'advance-fake-order-protector'); ?></p></div>
            <?php endif; ?>
            <div class="afop-stock-summary">
                <div><span class="afop-section-kicker"><?php esc_html_e('MONITORING', 'advance-fake-order-protector'); ?></span><strong class="<?php echo $this->enabled() ? 'afop-status-on' : 'afop-status-off'; ?>"><?php echo esc_html($this->enabled() ? __('Active', 'advance-fake-order-protector') : __('Off', 'advance-fake-order-protector')); ?></strong></div>
                <div><span class="afop-section-kicker"><?php esc_html_e('LOW-STOCK LIMIT', 'advance-fake-order-protector'); ?></span><strong><?php echo esc_html($this->threshold()); ?> <small><?php esc_html_e('units or fewer', 'advance-fake-order-protector'); ?></small></strong></div>
                <div><span class="afop-section-kicker"><?php esc_html_e('NEEDS ATTENTION', 'advance-fake-order-protector'); ?></span><strong><?php echo esc_html($data['total']); ?> <small><?php esc_html_e('products / variations', 'advance-fake-order-protector'); ?></small></strong></div>
            </div>
            <form class="afop-settings-section afop-stock-settings" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
                <div class="afop-section-heading"><span class="afop-section-kicker"><?php esc_html_e('PREFERENCES', 'advance-fake-order-protector'); ?></span><h2><?php esc_html_e('Make reminders work for your store', 'advance-fake-order-protector'); ?></h2><p><?php esc_html_e('Choose when stock needs attention and where the daily summary goes.', 'advance-fake-order-protector'); ?></p></div>
                <input type="hidden" name="action" value="afop_save_stock_alerts">
                <?php wp_nonce_field('afop_save_stock_alerts'); ?>
                <table class="form-table" role="presentation">
                    <tr><th scope="row"><?php esc_html_e('Stock Alerts', 'advance-fake-order-protector'); ?></th><td>
                        <label class="afop-toggle-label"><input class="afop-toggle" type="checkbox" name="afop_stock_alerts_enabled" value="yes" <?php checked($this->enabled()); ?>><span class="afop-toggle-track" aria-hidden="true"></span><span><?php esc_html_e('Enable low-stock emails and daily admin reminders', 'advance-fake-order-protector'); ?></span></label>
                        <p class="description"><?php esc_html_e('Off by default. Only published products and variations with their own Manage stock option enabled are included.', 'advance-fake-order-protector'); ?></p>
                    </td></tr>
                    <tr><th scope="row"><label for="afop-stock-threshold"><?php esc_html_e('Alert when stock is at or below', 'advance-fake-order-protector'); ?></label></th><td><input id="afop-stock-threshold" name="afop_stock_alert_threshold" type="number" min="0" max="1000000" step="1" value="<?php echo esc_attr($this->threshold()); ?>" class="small-text">
                        <p class="description"><?php esc_html_e('Default: 20. Includes zero and negative stock. This does not change quantities or WooCommerce stock settings.', 'advance-fake-order-protector'); ?></p>
                    </td></tr>
                    <tr><th scope="row"><label for="afop-stock-email"><?php esc_html_e('Notification email', 'advance-fake-order-protector'); ?></label></th><td><input id="afop-stock-email" name="afop_stock_alert_email" type="email" value="<?php echo esc_attr(get_option('afop_stock_alert_email', '')); ?>" placeholder="<?php echo esc_attr(get_option('admin_email')); ?>" class="regular-text">
                        <p class="description"><?php esc_html_e('Leave blank to use the WordPress administration email. One combined email per site calendar day while stock remains low. Stock changes queue a background check; daily reminders depend on WP-Cron and working WordPress email delivery.', 'advance-fake-order-protector'); ?></p>
                    </td></tr>
                </table>
                <?php submit_button(__('Save Stock Alerts', 'advance-fake-order-protector')); ?>
            </form>
            <section class="afop-card-panel afop-stock-inventory"><div class="afop-section-heading"><span class="afop-section-kicker"><?php esc_html_e('INVENTORY WATCHLIST', 'advance-fake-order-protector'); ?></span><h2><?php esc_html_e('Products needing stock', 'advance-fake-order-protector'); ?></h2></div>
            <?php if (!$this->enabled()) : ?>
                <p><?php esc_html_e('Stock Alerts are off. Enable the switch above to activate the list, emails and admin reminders.', 'advance-fake-order-protector'); ?></p>
            <?php else : ?>
                <p><?php echo esc_html(sprintf(/* translators: 1: number of products, 2: configured stock threshold. */ __('%1$d products or variations have %2$d units or fewer. Quantities refresh as stock changes.', 'advance-fake-order-protector'), $data['total'], $this->threshold())); ?></p>
                <div class="afop-table-scroll"><table class="widefat striped"><thead><tr><th><?php esc_html_e('Product / variation', 'advance-fake-order-protector'); ?></th><th><?php esc_html_e('SKU', 'advance-fake-order-protector'); ?></th><th><?php esc_html_e('Stock remaining', 'advance-fake-order-protector'); ?></th><th><?php esc_html_e('Action', 'advance-fake-order-protector'); ?></th></tr></thead><tbody>
                <?php foreach ($data['products'] as $product) : ?>
                    <tr><td><strong><?php echo esc_html($product->get_name()); ?></strong> <small class="afop-product-id">#<?php echo esc_html($product->get_id()); ?></small></td><td><?php echo esc_html($product->get_sku() ?: '—'); ?></td><td><span class="afop-stock-quantity <?php echo $product->get_stock_quantity('edit') <= 0 ? 'afop-stock-empty' : ''; ?>"><?php echo esc_html(wc_format_stock_quantity_for_display($product->get_stock_quantity('edit'), $product)); ?></span></td><td>
                    <?php $edit_id = $product->is_type('variation') ? $product->get_parent_id() : $product->get_id(); ?>
                    <?php if (current_user_can('edit_post', $edit_id)) : ?><a class="button" href="<?php echo esc_url($this->edit_url($product)); ?>"><?php esc_html_e('Edit product', 'advance-fake-order-protector'); ?></a><?php endif; ?>
                    </td></tr>
                <?php endforeach; ?>
                <?php if (!$data['products']) : ?><tr><td colspan="4" class="afop-empty-state"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><strong><?php esc_html_e('No low-stock products on this page.', 'advance-fake-order-protector'); ?></strong><p><?php esc_html_e('Products appear here when their managed quantity reaches your alert limit.', 'advance-fake-order-protector'); ?></p></td></tr><?php endif; ?>
                </tbody></table></div>
                <?php
                echo wp_kses_post(paginate_links(array('base' => add_query_arg('paged', '%#%', $this->page_url()), 'format' => '', 'current' => $page, 'total' => max(1, (int) ceil($data['total'] / 20)))));
                ?>
                <p class="description"><?php esc_html_e('For variations, Edit product opens the parent product. Use the variation name, SKU or ID above to find its inventory settings.', 'advance-fake-order-protector'); ?></p>
            <?php endif; ?>
            </section>
        </div>
        <?php
    }

    public function enqueue_notice_script() {
        if (!$this->enabled() || !current_user_can('manage_woocommerce')) {
            return;
        }
        wp_enqueue_style('afop-stock-notice', AFOP_PLUGIN_URL . 'assets/css/afop-stock-alerts.css', array(), AFOP_VERSION);
        wp_enqueue_script('afop-stock-alerts', AFOP_PLUGIN_URL . 'assets/js/afop-stock-alerts.js', array('jquery'), AFOP_VERSION, true);
        wp_localize_script('afop-stock-alerts', 'afopStockAlerts', array('url' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce('afop_dismiss_stock_notice')));
    }

    public function render_notice() {
        if (!$this->enabled() || !current_user_can('manage_woocommerce') || get_user_meta(get_current_user_id(), 'afop_stock_notice_dismissed', true) === $this->today()) {
            return;
        }
        $data = $this->low_stock(1, 5);
        if (!$data['products']) {
            return;
        }
        ?>
        <div class="notice notice-warning is-dismissible afop-stock-notice">
            <div class="afop-stock-notice-heading"><span class="dashicons dashicons-archive" aria-hidden="true"></span><div><span class="afop-stock-notice-eyebrow"><?php esc_html_e('SARKAR IT / INVENTORY ALERT', 'advance-fake-order-protector'); ?></span><h2><?php esc_html_e('Your next restock starts here.', 'advance-fake-order-protector'); ?></h2><p><?php esc_html_e('These products are running low. Review their quantities and update stock when ready.', 'advance-fake-order-protector'); ?></p></div></div>
            <ul class="afop-stock-notice-products">
                <?php foreach ($data['products'] as $product) : ?>
                    <li><div><strong><?php echo esc_html($product->get_name()); ?></strong><span class="afop-stock-notice-quantity"><?php echo esc_html(sprintf(/* translators: %s: remaining stock quantity. */ __('%s remaining', 'advance-fake-order-protector'), wc_format_stock_quantity_for_display($product->get_stock_quantity('edit'), $product))); ?></span></div>
                    <?php $edit_id = $product->is_type('variation') ? $product->get_parent_id() : $product->get_id(); ?>
                    <?php if (current_user_can('edit_post', $edit_id)) : ?><a href="<?php echo esc_url($this->edit_url($product)); ?>"><?php esc_html_e('Edit product', 'advance-fake-order-protector'); ?> <span aria-hidden="true">↗</span></a><?php endif; ?></li>
                <?php endforeach; ?>
            </ul>
            <div class="afop-stock-notice-footer"><a href="<?php echo esc_url($this->page_url()); ?>"><?php esc_html_e('View all low-stock products and alert settings', 'advance-fake-order-protector'); ?> <span aria-hidden="true">→</span></a><span><?php esc_html_e('Dismiss for today. We will remind you tomorrow if needed.', 'advance-fake-order-protector'); ?></span></div>
        </div>
        <?php
    }

    public function dismiss_notice() {
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(array('message' => __('Not allowed.', 'advance-fake-order-protector')), 403);
        }
        check_ajax_referer('afop_dismiss_stock_notice', 'nonce');
        update_user_meta(get_current_user_id(), 'afop_stock_notice_dismissed', $this->today());
        wp_send_json_success();
    }

    /** A site-wide atomic lock and local-calendar date prevent duplicate digests. */
    public function send_daily_email() {
        if (!$this->enabled()) {
            return;
        }
        $lock = get_option('afop_stock_email_lock');
        if (is_array($lock) && isset($lock['time']) && (int) $lock['time'] < time() - 5 * MINUTE_IN_SECONDS) {
            delete_option('afop_stock_email_lock');
        }
        $token = array('time' => time(), 'token' => wp_generate_uuid4());
        if (!add_option('afop_stock_email_lock', $token, '', false)) {
            return;
        }
        try {
            if (get_option('afop_stock_email_sent_day') === $this->today() || !$this->enabled()) {
                return;
            }
            $this->results = array();
            $data = $this->low_stock(1, 100);
            if (!$data['products']) {
                return;
            }
            $recipient = get_option('afop_stock_alert_email', '');
            if ($recipient === '') {
                $recipient = get_option('admin_email');
            }
            if (!is_email($recipient)) {
                return;
            }
            $site = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
            $site = str_replace(array("\r", "\n"), ' ', $site);
            $subject = sprintf(/* translators: %s: site name. */ __('[%s] Low stock reminder', 'advance-fake-order-protector'), $site);
            $lines = array(
                sprintf(/* translators: %d: stock threshold. */ __('Your store has products with %d units or fewer. Please review and replenish stock.', 'advance-fake-order-protector'), $this->threshold()),
                '',
            );
            foreach ($data['products'] as $product) {
                $lines[] = sprintf(/* translators: 1: product name, 2: product ID, 3: SKU, 4: remaining quantity. */ __('%1$s (ID: %2$d, SKU: %3$s) — stock remaining: %4$s', 'advance-fake-order-protector'), wp_strip_all_tags($product->get_name(), true), $product->get_id(), $product->get_sku(), $product->get_stock_quantity('edit'));
                $lines[] = $this->edit_url($product);
                $lines[] = '';
            }
            $lines[] = __('View all low-stock products / change or disable alerts:', 'advance-fake-order-protector');
            $lines[] = $this->page_url();
            $lines[] = __('This digest lists up to 100 products. The admin list includes all matching products. At most one email is sent per site calendar day.', 'advance-fake-order-protector');
            if (wp_mail($recipient, $subject, implode("\n", $lines), array('Content-Type: text/plain; charset=UTF-8'))) {
                update_option('afop_stock_email_sent_day', $this->today(), false);
            }
        } finally {
            if (get_option('afop_stock_email_lock') === $token) {
                delete_option('afop_stock_email_lock');
            }
        }
    }
}
