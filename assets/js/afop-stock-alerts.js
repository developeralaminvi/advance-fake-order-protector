/* global afopStockAlerts, jQuery */
(function ($) {
    'use strict';
    $(document).on('click', '.afop-stock-notice .notice-dismiss', function () {
        $.post(afopStockAlerts.url, {
            action: 'afop_dismiss_stock_notice',
            nonce: afopStockAlerts.nonce
        });
    });
})(jQuery);
