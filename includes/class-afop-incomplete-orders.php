<?php
/**
 * Real-Time Incomplete Order / Abandoned Checkout Capture Engine
 * Captures checkout details ONLY when an 11-digit phone number is entered.
 * Automatically marks as converted/removes when order is placed.
 */

if (!defined('ABSPATH')) {
    exit;
}

class AFOP_Incomplete_Orders {

    public function __construct() {
        // AJAX endpoint for live checkout data capture
        add_action('wp_ajax_afop_capture_incomplete_order', array($this, 'ajax_capture_incomplete_order'));
        add_action('wp_ajax_nopriv_afop_capture_incomplete_order', array($this, 'ajax_capture_incomplete_order'));

        // Handle order placement - convert/clean incomplete order
        add_action('woocommerce_checkout_order_processed', array($this, 'handle_order_converted'), 10, 3);

        // Admin AJAX Actions
        add_action('wp_ajax_afop_delete_incomplete_ajax', array($this, 'ajax_delete_incomplete'));
        add_action('wp_ajax_afop_set_lead_status_ajax', array($this, 'ajax_set_lead_status'));
    }

    /**
     * Statuses staff can assign. 'converted' is set only by a placed order.
     */
    public static function get_manual_statuses() {
        return array(
            'incomplete' => __('Pending', 'advance-fake-order-protector'),
            'called'     => __('Called', 'advance-fake-order-protector'),
            'confirmed'  => __('Confirmed', 'advance-fake-order-protector'),
            'cancelled'  => __('Cancelled', 'advance-fake-order-protector'),
            'recovered'  => __('Recovered', 'advance-fake-order-protector'),
        );
    }

    /**
     * Every status, in display order
     */
    public static function get_statuses() {
        return self::get_manual_statuses() + array('converted' => __('Converted', 'advance-fake-order-protector'));
    }

    /**
     * Number of leads in every status
     */
    public static function get_status_counts() {
        global $wpdb;
        $counts = array_fill_keys(array_keys(self::get_statuses()), 0);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared operations on plugin-owned recovery/blocklist tables require current records and counts after admin or checkout writes.
        $rows = $wpdb->get_results($wpdb->prepare("SELECT status, COUNT(id) AS total FROM %i GROUP BY status", $wpdb->prefix . 'afop_incomplete_orders'));
        foreach ($rows as $row) {
            if (isset($counts[$row->status])) { $counts[$row->status] = (int) $row->total; }
        }
        return $counts;
    }

    /**
     * AJAX endpoint to capture incomplete checkout details
     */
    public function ajax_capture_incomplete_order() {
        check_ajax_referer('afop_frontend_nonce', 'nonce');

        if (get_option('afop_enable_incomplete_capture', 'no') !== 'yes') {
            wp_send_json_error(array('message' => 'Incomplete capture disabled.'));
        }

        if (!function_exists('WC') || !WC()->session || !WC()->cart || WC()->cart->is_empty()) {
            wp_send_json_error(array('message' => 'An active cart is required.'), 400);
        }
        WC()->session->set_customer_session_cookie(true);
        $session_key = hash_hmac('sha256', (string) WC()->session->get_customer_id(), wp_salt('auth'));
        // Mobile operators share IPs between customers, so the IP limit is wider than the session limit.
        $limits = array(
            'afop_capture_s_' . md5($session_key) => 60,
            'afop_capture_' . md5(AFOP_Blocklist::get_client_ip()) => 300,
        );
        foreach ($limits as $rate_key => $limit) {
            $attempts = (int) get_transient($rate_key);
            if ($attempts >= $limit) {
                wp_send_json_error(array('message' => 'Please try again later.'), 429);
            }
            set_transient($rate_key, $attempts + 1, HOUR_IN_SECONDS);
        }

        $phone = isset($_POST['phone']) ? sanitize_text_field(wp_unslash($_POST['phone'])) : '';

        // Strict Requirement: MUST have a valid 11 digit BD phone number!
        $validation = AFOP_Validator::is_valid_bd_phone($phone);
        if (!$validation['valid']) {
            wp_send_json_error(array('message' => 'Valid 11 digit phone number required to record lead.'));
        }

        $normalized_phone = $validation['normalized'];

        // Get checkout fields
        $name        = isset($_POST['name']) ? sanitize_text_field(wp_unslash($_POST['name'])) : '';
        $email       = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
        $address     = isset($_POST['address']) ? sanitize_textarea_field(wp_unslash($_POST['address'])) : '';
        $city        = isset($_POST['city']) ? sanitize_text_field(wp_unslash($_POST['city'])) : '';
        // Extract Cart Data
        $cart_items = array();
        $cart_total = 0.00;

        if (WC()->cart) {
            $cart_total = WC()->cart->get_total('edit');
            foreach (WC()->cart->get_cart() as $cart_item) {
                $product = $cart_item['data'];
                if ($product) {
                    $cart_items[] = array(
                        'product_id'   => $cart_item['product_id'],
                        'variation_id' => $cart_item['variation_id'],
                        'name'         => $product->get_name(),
                        'quantity'     => $cart_item['quantity'],
                        'price'        => wc_price($product->get_price()),
                        'total'        => wc_price($cart_item['line_total']),
                        'image'        => wp_get_attachment_image_url($product->get_image_id(), 'thumbnail') ?: wc_placeholder_img_src('thumbnail')
                    );
                }
            }
        }

        $name = wp_html_excerpt($name, 150);
        $city = wp_html_excerpt($city, 100);
        $address = wp_html_excerpt($address, 2000);
        if (strlen($email) > 150) { $email = ''; }

        global $wpdb;
        $table = $wpdb->prefix . 'afop_incomplete_orders';
        $client_ip = AFOP_Blocklist::get_client_ip();

        // Update the open lead of this phone and session, keeping a status set by staff
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared operations on plugin-owned recovery/blocklist tables require current records and counts after admin or checkout writes.
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT id, status FROM %i WHERE phone = %s AND session_key = %s AND status IN ('incomplete', 'called') ORDER BY id DESC LIMIT 1", $table,
            $normalized_phone,
            $session_key
        ));

        if ($existing) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared operations on plugin-owned recovery/blocklist tables require current records and counts after admin or checkout writes.
            $result = $wpdb->update(
                $table,
                array(
                    'name'        => $name,
                    'email'       => $email,
                    'address'     => $address,
                    'city'        => $city,
                    'cart_data'   => wp_json_encode($cart_items),
                    'cart_total'  => $cart_total,
                    'ip_address'  => $client_ip,
                    'updated_at'  => current_time('mysql')
                ),
                array('id' => $existing->id),
                array('%s', '%s', '%s', '%s', '%s', '%f', '%s', '%s'),
                array('%d')
            );
            $lead_id = $existing->id;
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared operations on plugin-owned recovery/blocklist tables require current records and counts after admin or checkout writes.
            $result = $wpdb->insert(
                $table,
                array(
                    'session_key' => $session_key,
                    'phone'       => $normalized_phone,
                    'name'        => $name,
                    'email'       => $email,
                    'address'     => $address,
                    'city'        => $city,
                    'cart_data'   => wp_json_encode($cart_items),
                    'cart_total'  => $cart_total,
                    'ip_address'  => $client_ip,
                    'status'      => 'incomplete',
                    'created_at'  => current_time('mysql'),
                    'updated_at'  => current_time('mysql')
                ),
                array('%s', '%s', '%s', '%s', '%s', '%s', '%s', '%f', '%s', '%s', '%s', '%s')
            );
            $lead_id = $wpdb->insert_id;
        }

        if ($result === false) { wp_send_json_error(array('message' => 'Could not save checkout recovery details. Please try again.'), 500); }
        wp_send_json_success(array('saved' => true));
    }

    /**
     * Mark incomplete order as converted when the order is successfully placed
     */
    public function handle_order_converted($order_id, $posted_data, $order) {
        if (!$order) {
            $order = wc_get_order($order_id);
        }
        if (!$order) {
            return;
        }

        $phone = AFOP_Validator::normalize_phone($order->get_billing_phone());
        if (empty($phone)) {
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'afop_incomplete_orders';

        // Convert every lead of this phone that staff has not closed
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared operations on plugin-owned recovery/blocklist tables require current records and counts after admin or checkout writes.
        $wpdb->query($wpdb->prepare(
            "UPDATE %i SET status = 'converted', order_id = %d, updated_at = %s WHERE phone = %s AND status IN ('incomplete', 'called', 'confirmed')", $table,
            $order_id,
            current_time('mysql'),
            $phone
        ));
    }

    /**
     * Admin AJAX to delete an incomplete record
     */
    public function ajax_delete_incomplete() {
        check_ajax_referer('afop_admin_nonce', 'nonce');

        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(array('message' => 'Unauthorized.'));
        }

        $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
        if (!$id) {
            wp_send_json_error(array('message' => 'Invalid ID.'));
        }

        global $wpdb;
        $table = $wpdb->prefix . 'afop_incomplete_orders';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared operations on plugin-owned recovery/blocklist tables require current records and counts after admin or checkout writes.
        $wpdb->delete($table, array('id' => $id), array('%d'));

        wp_send_json_success(array('message' => __('Incomplete lead deleted.', 'advance-fake-order-protector')));
    }

    /**
     * Admin AJAX to change the status of a lead
     */
    public function ajax_set_lead_status() {
        check_ajax_referer('afop_admin_nonce', 'nonce');

        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(array('message' => __('Unauthorized.', 'advance-fake-order-protector')), 403);
        }

        $id = isset($_POST['id']) ? absint($_POST['id']) : 0;
        $status = isset($_POST['status']) ? sanitize_key(wp_unslash($_POST['status'])) : '';
        $statuses = self::get_manual_statuses();
        if (!$id || !isset($statuses[$status])) {
            wp_send_json_error(array('message' => __('Invalid lead or status.', 'advance-fake-order-protector')), 400);
        }

        global $wpdb;
        $table = $wpdb->prefix . 'afop_incomplete_orders';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared operations on plugin-owned recovery/blocklist tables require current records and counts after admin or checkout writes.
        $current = $wpdb->get_var($wpdb->prepare("SELECT status FROM %i WHERE id = %d", $table, $id));
        if ($current === null) {
            wp_send_json_error(array('message' => __('This lead no longer exists.', 'advance-fake-order-protector')), 404);
        }
        if ($current === 'converted') {
            wp_send_json_error(array('message' => __('This lead already became an order.', 'advance-fake-order-protector')), 409);
        }

        // The status guard keeps an order placed during this request as converted.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared operations on plugin-owned recovery/blocklist tables require current records and counts after admin or checkout writes.
        $updated = $wpdb->query($wpdb->prepare(
            "UPDATE %i SET status = %s, updated_at = %s WHERE id = %d AND status <> 'converted'", $table,
            $status,
            current_time('mysql'),
            $id
        ));
        if ($updated === false) {
            wp_send_json_error(array('message' => __('Could not save the status. Please try again.', 'advance-fake-order-protector')), 500);
        }

        wp_send_json_success(array(
            /* translators: %s: new lead status */
            'message' => sprintf(__('Status changed to %s.', 'advance-fake-order-protector'), $statuses[$status]),
            'status'  => $status,
            'counts'  => self::get_status_counts(),
        ));
    }
}
