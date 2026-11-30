/**
 * AFOP Admin Interactivity Script
 * Handles 1-click block/unblock toggles, toast alerts, multi-provider tabbed courier modal, bulk block, and CSV import/export.
 */

(function ($) {
    'use strict';
    function escapeHtml(value) { return $('<div>').text(String(value == null ? '' : value)).html().replace(/"/g, '&quot;').replace(/'/g, '&#39;'); }
    function safeUrl(value) { try { var url = new URL(value, window.location.href); return /^https?:$/.test(url.protocol) ? escapeHtml(url.href) : '#'; } catch (e) { return '#'; } }
    function courierCount(value, fallback) { return value === null || value === undefined ? (fallback || '—') : String(value); }


    if (typeof afop_admin_data === 'undefined') {
        return;
    }

    var AFOP_Admin = {
        currentModalPhone: '',
        currentModalName: '',
        currentProvider: 'bdcourier',
        modalProvidersData: {},

        init: function () {
            this.bindEvents();
        },

        bindEvents: function () {
            var self = this;

            // 1. One-Click Block / Unblock Toggle in Orders List & Meta Box
            $(document).on('click', '.afop-toggle-block-btn', function (e) {
                e.preventDefault();
                e.stopPropagation();
                if (e.stopImmediatePropagation) e.stopImmediatePropagation();

                var $btn = $(this);
                var type = $btn.data('type');
                var value = $btn.data('value');

                if (!type || !value) return false;

                $btn.prop('disabled', true).css('opacity', '0.6');

                $.ajax({
                    url: afop_admin_data.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'afop_toggle_block_ajax',
                        nonce: afop_admin_data.nonce,
                        type: type,
                        value: value
                    },
                    success: function (res) {
                        $btn.prop('disabled', false).css('opacity', '1');
                        if (res.success && res.data) {
                            var isBlocked = res.data.is_blocked;
                            var $matchingBtns = $('.afop-toggle-block-btn[data-value="' + value + '"]');

                            if (isBlocked) {
                                $matchingBtns.removeClass('is-safe').addClass('is-blocked');
                                if (type === 'phone') {
                                    $matchingBtns.find('.afop-btn-icon').html('<i class="fa-solid fa-ban"></i>');
                                    $matchingBtns.find('.afop-btn-text').text('Blocked');
                                    $matchingBtns.attr('title', 'Click to unblock Phone');
                                } else {
                                    $matchingBtns.find('.afop-btn-icon').html('<i class="fa-solid fa-ban"></i>');
                                    $matchingBtns.find('.afop-btn-text').text('IP Blocked');
                                    $matchingBtns.attr('title', 'Click to unblock IP');
                                }
                            } else {
                                $matchingBtns.removeClass('is-blocked').addClass('is-safe');
                                if (type === 'phone') {
                                    $matchingBtns.find('.afop-btn-icon').html('<i class="fa-solid fa-phone-slash"></i>');
                                    $matchingBtns.find('.afop-btn-text').text('Block Phone');
                                    $matchingBtns.attr('title', 'Click to block Phone');
                                } else {
                                    $matchingBtns.find('.afop-btn-icon').html('<i class="fa-solid fa-globe"></i>');
                                    $matchingBtns.find('.afop-btn-text').text('Block IP');
                                    $matchingBtns.attr('title', 'Click to block IP');
                                }
                            }

                            self.showToast(res.data.message || 'Updated successfully!');
                        } else {
                            self.showToast(res.data ? res.data.message : 'Error updating block state.', 'error');
                        }
                    },
                    error: function () {
                        $btn.prop('disabled', false).css('opacity', '1');
                        self.showToast('Network error while toggling block status.', 'error');
                    }
                });

                return false;
            });

            // 2. Open Courier Ratio Modal
            $(document).on('click', '.afop-check-courier-btn', function (e) {
                e.preventDefault();
                e.stopPropagation();
                if (e.stopImmediatePropagation) e.stopImmediatePropagation();

                var phone = $(this).data('phone');
                var name = $(this).data('name') || 'Customer';

                if (!phone) return false;

                self.currentModalPhone = phone;
                self.currentModalName = name;

                self.openCourierModal(phone, name, false);
                return false;
            });

            // Prevent WooCommerce Orders Table row click redirection when clicking our custom columns/actions
            $(document).on('click', '.column-afop_courier_ratio, .column-afop_security_actions, .afop-courier-mini-graph, .afop-order-actions-wrap, .afop-actions-row, .afop-toggle-block-btn, .afop-btn-box, .afop-phone-pill-link, .afop-ip-pill-link, .afop-wa-pill-link, .afop-customer-orders-btn', function (e) {
                e.stopPropagation();
            });

            // Open Customer Store Orders Modal
            $(document).on('click', '.afop-customer-orders-btn', function (e) {
                e.preventDefault();
                e.stopPropagation();
                if (e.stopImmediatePropagation) e.stopImmediatePropagation();

                var phone = $(this).data('phone');
                var name = $(this).data('name') || 'Customer';

                if (!phone) return false;

                self.openCustomerOrdersModal(phone, name);
                return false;
            });

            // Close Customer Store Orders Modal
            $(document).on('click', '#afop-close-cust-orders-modal, #afop-modal-close-cust-orders-btn', function () {
                $('#afop-admin-customer-orders-modal').fadeOut(200);
            });

            // Courier Provider Tabs Switch
            $(document).on('click', '.afop-courier-tab-btn', function () {
                var provider = $(this).data('provider');
                $('.afop-courier-tab-btn').removeClass('active');
                $(this).addClass('active');
                self.currentProvider = provider;

                if (self.modalProvidersData && self.modalProvidersData[provider]) {
                    self.renderCourierModalData(self.modalProvidersData[provider]);
                }
            });

            // Close Courier Modal
            $(document).on('click', '#afop-close-courier-modal, #afop-modal-close-footer-btn', function () {
                self.closeCourierModal();
            });

            // Force Refresh Courier Data inside Modal
            $(document).on('click', '#afop-refresh-courier-btn', function () {
                if (self.currentModalPhone) {
                    self.openCourierModal(self.currentModalPhone, self.currentModalName, true);
                }
            });

            // Block Phone inside Courier Modal
            $(document).on('click', '#afop-modal-block-phone-btn', function () {
                if (!self.currentModalPhone) return;

                var $btn = $(this);
                $btn.prop('disabled', true);

                $.ajax({
                    url: afop_admin_data.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'afop_toggle_block_ajax',
                        nonce: afop_admin_data.nonce,
                        type: 'phone',
                        value: self.currentModalPhone
                    },
                    success: function (res) {
                        $btn.prop('disabled', false);
                        if (res.success && res.data) {
                            if (res.data.is_blocked) {
                                $btn.html('<i class="fa-solid fa-unlock"></i> Unblock This Phone').removeClass('button-danger');
                            } else {
                                $btn.html('<i class="fa-solid fa-ban"></i> Block This Phone').addClass('button-danger');
                            }
                            self.showToast(res.data.message);
                            $('.afop-toggle-block-btn[data-value="' + self.currentModalPhone + '"]').trigger('afop_refresh_state');
                        }
                    }
                });
            });

            // 3. Check Saved Credentials (Settings Tab)
            $(document).on('click', '#afop-test-api-btn', function (e) {
                e.preventDefault();
                var $btn = $(this);
                var $res = $('#afop-test-api-result');

                $btn.prop('disabled', true).html('<i class="fa-solid fa-spinner fa-spin"></i> Checking credentials...');
                $res.html('<span style="color: #64748b;">Checking API server...</span>');

                $.ajax({
                    url: afop_admin_data.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'afop_test_courier_api',
                        nonce: afop_admin_data.nonce
                    },
                    success: function (res) {
                        $btn.prop('disabled', false).html('<i class="fa-solid fa-plug"></i> Check Saved Credentials');
                        if (res.success) {
                            $res.html('<span style="color: #16a34a; font-weight: 600;"><i class="fa-solid fa-circle-check"></i> ' + escapeHtml(res.data.message) + '</span>');
                        } else {
                            $res.html('<span style="color: #dc2626; font-weight: 600;"><i class="fa-solid fa-circle-xmark"></i> ' + escapeHtml(res.data.message) + '</span>');
                        }
                    },
                    error: function () {
                        $btn.prop('disabled', false).html('<i class="fa-solid fa-plug"></i> Check Saved Credentials');
                        $res.html('<span style="color: #dc2626;"><i class="fa-solid fa-triangle-exclamation"></i> Server connection error.</span>');
                    }
                });
            });

            // 4. Blocklist Toolbar Toggle Buttons
            $('#afop-toggle-single-block').on('click', function () {
                $('#afop-single-block-panel').slideDown(200);
                $('#afop-bulk-block-panel').slideUp(200);
                $('#afop-import-block-panel').slideUp(200);
            });

            $('#afop-toggle-bulk-block').on('click', function () {
                $('#afop-bulk-block-panel').slideDown(200);
                $('#afop-single-block-panel').slideUp(200);
                $('#afop-import-block-panel').slideUp(200);
            });

            $('#afop-cancel-bulk-btn').on('click', function () {
                $('#afop-bulk-block-panel').slideUp(200);
                $('#afop-single-block-panel').slideDown(200);
            });

            $('#afop-toggle-import-block').on('click', function () {
                $('#afop-import-block-panel').slideDown(200);
                $('#afop-single-block-panel').slideUp(200);
                $('#afop-bulk-block-panel').slideUp(200);
            });

            $('#afop-cancel-import-btn').on('click', function () {
                $('#afop-import-block-panel').slideUp(200);
                $('#afop-single-block-panel').slideDown(200);
            });

            // Single Block Submit
            $('#afop-add-block-form').on('submit', function (e) {
                e.preventDefault();
                var type = $('#afop-new-block-type').val();
                var value = $.trim($('#afop-new-block-value').val());
                var reason = $.trim($('#afop-new-block-reason').val());

                if (!value) return;

                $.ajax({
                    url: afop_admin_data.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'afop_add_block_ajax',
                        nonce: afop_admin_data.nonce,
                        type: type,
                        value: value,
                        reason: reason
                    },
                    success: function (res) {
                        if (res.success) {
                            self.showToast(res.data.message);
                            setTimeout(function () { location.reload(); }, 600);
                        } else {
                            self.showToast(res.data.message, 'error');
                        }
                    }
                });
            });

            // Bulk Block Form Submit
            $('#afop-bulk-block-form').on('submit', function (e) {
                e.preventDefault();
                var type = $('#afop-bulk-block-type').val();
                var values = $('#afop-bulk-block-values').val();
                var reason = $('#afop-bulk-block-reason').val();

                if (!values) return;

                var $submitBtn = $(this).find('button[type="submit"]');
                $submitBtn.prop('disabled', true).html('<i class="fa-solid fa-spinner fa-spin"></i> Blocking...');

                $.ajax({
                    url: afop_admin_data.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'afop_bulk_block_ajax',
                        nonce: afop_admin_data.nonce,
                        type: type,
                        bulk_values: values,
                        reason: reason
                    },
                    success: function (res) {
                        $submitBtn.prop('disabled', false).html('<i class="fa-solid fa-ban"></i> Bulk Block All');
                        if (res.success) {
                            self.showToast(res.data.message);
                            setTimeout(function () { location.reload(); }, 700);
                        } else {
                            self.showToast(res.data.message, 'error');
                        }
                    }
                });
            });

            // Import CSV Form Submit
            $('#afop-import-block-form').on('submit', function (e) {
                e.preventDefault();
                var fileInput = $('#afop-import-file')[0];
                if (!fileInput.files.length) return;

                var formData = new FormData();
                formData.append('action', 'afop_import_blocklist_ajax');
                formData.append('nonce', afop_admin_data.nonce);
                formData.append('file', fileInput.files[0]);

                var $status = $('#afop-import-status');
                $status.html('<span style="color: #64748b;"><i class="fa-solid fa-spinner fa-spin"></i> Importing...</span>');

                $.ajax({
                    url: afop_admin_data.ajax_url,
                    type: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    success: function (res) {
                        if (res.success) {
                            $status.html('<span style="color: #16a34a;"><i class="fa-solid fa-check"></i> ' + escapeHtml(res.data.message) + '</span>');
                            self.showToast(res.data.message);
                            setTimeout(function () { location.reload(); }, 900);
                        } else {
                            $status.html('<span style="color: #dc2626;">' + escapeHtml(res.data.message) + '</span>');
                        }
                    }
                });
            });

            // Select All Checkbox Handler
            $('#cb-select-all').on('change', function () {
                var checked = $(this).is(':checked');
                $('.afop-block-cb').prop('checked', checked);
                self.updateBulkDeleteButton();
            });

            $(document).on('change', '.afop-block-cb', function () {
                self.updateBulkDeleteButton();
            });

            // Bulk Delete Selected
            $('#afop-bulk-delete-btn').on('click', function (e) {
                e.preventDefault();
                var selectedIds = [];
                $('.afop-block-cb:checked').each(function () {
                    selectedIds.push($(this).val());
                });

                if (!selectedIds.length) return;
                if (!confirm(afop_admin_data.i18n.confirm_bulk_del || 'Delete selected records?')) return;

                $.ajax({
                    url: afop_admin_data.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'afop_bulk_delete_block_ajax',
                        nonce: afop_admin_data.nonce,
                        ids: selectedIds
                    },
                    success: function (res) {
                        if (res.success) {
                            self.showToast(res.data.message);
                            setTimeout(function () { location.reload(); }, 600);
                        } else {
                            self.showToast(res.data.message, 'error');
                        }
                    }
                });
            });

            // Single Delete Block Record
            $(document).on('click', '.afop-btn-delete-block', function (e) {
                e.preventDefault();
                if (!confirm(afop_admin_data.i18n.confirm_delete || 'Are you sure?')) return;

                var id = $(this).data('id');
                var $row = $('#afop-block-row-' + id);

                $.ajax({
                    url: afop_admin_data.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'afop_delete_block_ajax',
                        nonce: afop_admin_data.nonce,
                        id: id
                    },
                    success: function (res) {
                        if (res.success) {
                            $row.fadeOut(300, function () { $(this).remove(); });
                            self.showToast(res.data.message);
                        }
                    }
                });
            });

            // Incomplete Leads: Delete Lead
            $(document).on('click', '.afop-btn-delete-lead', function (e) {
                e.preventDefault();
                if (!confirm(afop_admin_data.i18n.confirm_delete || 'Are you sure?')) return;

                var id = $(this).data('id');
                var $row = $('#afop-incomplete-row-' + id);

                $.ajax({
                    url: afop_admin_data.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'afop_delete_incomplete_ajax',
                        nonce: afop_admin_data.nonce,
                        id: id
                    },
                    success: function (res) {
                        if (res.success) {
                            $row.fadeOut(300, function () { $(this).remove(); });
                            self.showToast(res.data.message);
                        }
                    }
                });
            });

            // Incomplete Leads: Change Status
            $(document).on('change', '.afop-lead-status', function () {
                var $select = $(this);
                var previous = $select.attr('data-current');
                var status = $select.val();
                var id = $select.data('id');

                function fail(res) {
                    $select.val(previous).prop('disabled', false);
                    self.showToast((res && res.data && res.data.message) || afop_admin_data.i18n.status_failed, 'error');
                }

                $select.prop('disabled', true);
                $.ajax({
                    url: afop_admin_data.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'afop_set_lead_status_ajax',
                        nonce: afop_admin_data.nonce,
                        id: id,
                        status: status
                    },
                    success: function (res) {
                        if (!res.success) { fail(res); return; }
                        $select.prop('disabled', false).attr('data-current', status)
                            .removeClass('status-' + previous).addClass('status-' + status);
                        $.each(res.data.counts, function (key, count) {
                            $('[data-afop-count="' + key + '"]').text(count);
                        });
                        var filter = $('#afop-leads-table').data('filter');
                        if (filter !== 'all' && filter !== status) {
                            $('#afop-incomplete-row-' + id).fadeOut(300, function () { $(this).remove(); });
                        }
                        self.showToast(res.data.message);
                    },
                    error: function (xhr) { fail(xhr.responseJSON); }
                });
            });
        },

        updateBulkDeleteButton: function () {
            var count = $('.afop-block-cb:checked').length;
            if (count > 0) {
                $('#afop-bulk-delete-btn').html('<i class="fa-solid fa-trash-can"></i> Delete Selected (' + count + ')').show();
            } else {
                $('#afop-bulk-delete-btn').hide();
            }
        },

        openCourierModal: function (phone, name, forceRefresh) {
            var self = this;
            var $modal = $('#afop-admin-courier-modal');
            var $loading = $('#afop-courier-loading');
            var $content = $('#afop-courier-content');

            $('#afop-courier-customer-title').text(name || 'Customer');
            $('#afop-courier-phone-badge').html('<i class="fa-solid fa-phone"></i> ' + phone);

            $modal.fadeIn(200);
            $loading.show();
            $content.hide();

            $.ajax({
                url: afop_admin_data.ajax_url,
                type: 'POST',
                data: {
                    action: 'afop_get_courier_ratio_ajax',
                    nonce: afop_admin_data.nonce,
                    phone: phone,
                    provider: 'all',
                    force_refresh: forceRefresh ? 'true' : 'false'
                },
                success: function (res) {
                    $loading.hide();
                    if (res.success && res.data) {
                        if (res.data.multi_provider && res.data.providers) {
                            self.modalProvidersData = res.data.providers;
                            var defaultProv = res.data.active_provider || 'bdcourier';
                            self.currentProvider = defaultProv;

                            // Update Provider Tabs Configuration Badges
                            if (res.data.configured_status) {
                                $.each(res.data.configured_status, function (pKey, isConfigured) {
                                    var $tabBtn = $('.afop-courier-tab-btn[data-provider="' + pKey + '"]');
                                    if (!isConfigured) {
                                        $tabBtn.addClass('no-api-tab');
                                        if ($tabBtn.find('.no-api-tag').length === 0) {
                                            $tabBtn.append(' <small class="no-api-tag" style="font-size:10px; color:#d97706; opacity:0.85; font-weight:600;">(No API)</small>');
                                        }
                                    } else {
                                        $tabBtn.removeClass('no-api-tab');
                                        $tabBtn.find('.no-api-tag').remove();
                                    }
                                });
                            }

                            $('.afop-courier-tab-btn').removeClass('active');
                            $('.afop-courier-tab-btn[data-provider="' + defaultProv + '"]').addClass('active');

                            if (self.modalProvidersData[defaultProv]) {
                                self.renderCourierModalData(self.modalProvidersData[defaultProv]);
                            }
                        } else {
                            self.renderCourierModalData(res.data);
                        }
                        $content.fadeIn(200);
                    } else {
                        self.showToast(res.data ? res.data.message : 'Error fetching courier data.', 'error');
                        self.closeCourierModal();
                    }
                },
                error: function () {
                    $loading.hide();
                    self.showToast('Network error while connecting to courier API.', 'error');
                    self.closeCourierModal();
                }
            });
        },

        closeCourierModal: function () {
            $('#afop-admin-courier-modal').fadeOut(200);
        },

        renderCourierModalData: function (data) {
            var self = this;
            var isNoApi = data.no_api || data.has_api === false;

            if (isNoApi || data.success === false) {
                $('#afop-delivery-rate-text, #afop-return-rate-text, #afop-delivered-count, #afop-returned-count, #afop-total-count').text('—');

                var $circle = $('#afop-gauge-circle');
                $circle.removeClass('risk-medium risk-high');

                var $badge = $('#afop-risk-badge');
                $badge.removeClass('safe medium high').addClass('medium').text(isNoApi ? 'API Key Missing' : 'Report Unavailable');

                var msg = data.message || 'আপনি এই কুরিয়ারের API অ্যাড করেন নাই। সেটিংস থেকে API Key যুক্ত করুন।';
                $('#afop-demo-notice-banner').text(msg).css({'background': '#fffbebfb', 'border': '1px solid #fcd34d', 'color': '#92400e'}).show();

                var $tbody = $('#afop-courier-breakdown-tbody');
                $tbody.empty().append('<tr><td colspan="5" style="text-align: center; padding: 20px; color: #b45309;">' + escapeHtml(msg) + '</td></tr>');
                return;
            }

            var rate = parseFloat(data.delivery_rate || 0);
            var returnRate = parseFloat(data.return_rate || 0);

            $('#afop-delivery-rate-text').text(data.delivery_rate == null ? '—' : rate + '%');
            $('#afop-return-rate-text').text(data.return_rate == null ? '—' : returnRate + '%');

            var $circle = $('#afop-gauge-circle');
            $circle.removeClass('risk-medium risk-high');

            var $badge = $('#afop-risk-badge');
            $badge.removeClass('safe medium high');

            if (data.risk_level === 'high') {
                $circle.addClass('risk-high');
                $badge.addClass('high').html('<i class="fa-solid fa-triangle-exclamation"></i> High Risk Alert');
            } else if (data.risk_level === 'medium') {
                $circle.addClass('risk-medium');
                $badge.addClass('medium').html('<i class="fa-solid fa-circle-exclamation"></i> Medium Risk');
            } else if (data.risk_level === 'unknown') {
                $badge.addClass('medium').text('Insufficient History');
            } else {
                $badge.addClass('safe').html('<i class="fa-solid fa-circle-check"></i> Safe Customer');
            }

            if (data.customer_rating) {
                $badge.text(data.rating_label || 'Customer Rating');
            }

            // Metrics Counts
            $('#afop-delivered-count').text(courierCount(data.delivered));
            $('#afop-returned-count').text(courierCount(data.returned));
            $('#afop-total-count').text(courierCount(data.total_orders, data.volume_range));

            // Demo Notice
            if (data.report_notice) {
                $('#afop-demo-notice-banner').text(data.report_notice).css({'background': '#eff6ff', 'border': '1px solid #bfdbfe', 'color': '#1e40af'}).show();
            } else if (data.is_demo && data.demo_notice) {
                $('#afop-demo-notice-banner').html('<i class="fa-solid fa-circle-info"></i> ' + data.demo_notice).show();
            } else {
                $('#afop-demo-notice-banner').hide();
            }

            // Courier Breakdown Table
            var $tbody = $('#afop-courier-breakdown-tbody');
            $tbody.empty();

            if (data.couriers && data.couriers.length > 0) {
                $.each(data.couriers, function (i, c) {
                    if (c.data_type === 'rating') {
                        var isRisky = (c.risk_level === 'high' || c.risk_level === 'very_high' || c.customer_rating === 'risky_customer');
                        var isMedium = (c.risk_level === 'medium' || c.customer_rating === 'moderate_customer');
                        var isSafe = c.risk_level === 'safe' || c.risk_level === 'low';
                        var badgeStyle = isRisky ? 'background: #fee2e2; color: #991b1b;' : (isMedium ? 'background: #fef9c3; color: #854d0e;' : (isSafe ? 'background: #dcfce7; color: #166534;' : 'background: #f1f5f9; color: #475569;'));
                        var iconClass = isRisky ? 'fa-triangle-exclamation' : (isMedium ? 'fa-circle-exclamation' : (isSafe ? 'fa-circle-check' : 'fa-circle-info'));

                        var ratingText = c.rating_message || c.rating_label || 'Pathao Rating';
                        var rateText = c.success_rate != null ? c.success_rate + '%' : 'Not supplied';

                        var rowHtml = '<tr>' +
                            '<td><strong>' + escapeHtml(c.name) + '</strong> <small style="color: #64748b;">(Rating)</small></td>' +
                            '<td colspan="3"><span style="display: inline-flex; align-items: center; gap: 4px; padding: 3px 8px; border-radius: 4px; font-size: 11.5px; font-weight: 600; ' + badgeStyle + '"><i class="fa-solid ' + iconClass + '"></i> ' + escapeHtml(ratingText) + '</span></td>' +
                            '<td><strong>' + escapeHtml(rateText) + '</strong></td>' +
                            '</tr>';
                        $tbody.append(rowHtml);
                    } else {
                        var successPercent = c.delivery_rate != null ? c.delivery_rate : ((c.total > 0 && c.delivered != null) ? Math.round((c.delivered / c.total) * 100) : null);
                        var rowHtml = '<tr>' +
                            '<td><strong>' + escapeHtml(c.name) + '</strong></td>' +
                            '<td>' + escapeHtml(courierCount(c.total, c.volume_range)) + '</td>' +
                            '<td><span style="color: #16a34a; font-weight: 600;">' + escapeHtml(courierCount(c.delivered)) + '</span></td>' +
                            '<td><span style="color: #dc2626; font-weight: 600;">' + escapeHtml(courierCount(c.returned)) + '</span></td>' +
                            '<td><strong>' + (successPercent == null ? '—' : escapeHtml(successPercent) + '%') + '</strong></td>' +
                            '</tr>';
                        $tbody.append(rowHtml);
                    }
                });
            } else {
                $tbody.append('<tr><td colspan="5" style="text-align: center; color: #64748b;">No individual breakdown available</td></tr>');
            }

            // Update Block Phone button in modal
            var $blockBtn = $('#afop-modal-block-phone-btn');
            if (data.is_blocked) {
                $blockBtn.html('<i class="fa-solid fa-unlock"></i> Unblock This Phone').removeClass('button-danger');
            } else {
                $blockBtn.html('<i class="fa-solid fa-ban"></i> Block This Phone').addClass('button-danger');
            }

            // Dynamically sync updated stats to order table mini-graph card if visible
            if (self.currentModalPhone) {
                var phoneKey = self.currentModalPhone;
                var $miniCard = $('.afop-courier-mini-graph[data-phone="' + phoneKey + '"]');
                if ($miniCard.length) {
                    var safeRisk = data.risk_level === 'unknown' ? 'neutral' : (data.risk_level || (rate >= 75 ? 'safe' : (rate >= 50 ? 'medium' : 'high')));
                    var safeTag = data.customer_rating ? (data.rating_label || 'Rating') : (safeRisk === 'neutral' ? 'No History' : ((safeRisk === 'safe') ? 'Safe' : ((safeRisk === 'medium') ? 'Medium' : 'Risky')));

                    $miniCard.removeClass('risk-safe risk-medium risk-high risk-neutral').addClass('risk-' + safeRisk);
                    $miniCard.find('.afop-circle-progress').attr('stroke-dasharray', Math.round(rate) + ', 100');
                    $miniCard.find('.afop-mini-chart-percent').text(data.delivery_rate == null ? '—' : Math.round(rate) + '%');
                    $miniCard.find('.afop-mini-rate-text').text(data.delivery_rate == null ? (data.customer_rating ? 'Pathao Rating' : 'Ratio unavailable') : Math.round(rate) + '% Delivery');
                    $miniCard.find('.afop-mini-risk-tag').removeClass('tag-safe tag-medium tag-high tag-neutral').addClass('tag-' + safeRisk).text(safeTag);
                    $miniCard.find('.afop-mini-bar-fill').removeClass('fill-safe fill-medium fill-high fill-neutral').addClass('fill-' + safeRisk).css('width', Math.round(rate) + '%');
                    $miniCard.find('.afop-mini-graph-sub').html('<span><i class="fa-solid fa-check"></i> ' + escapeHtml(courierCount(data.delivered)) + '</span> <span><i class="fa-solid fa-rotate-left"></i> ' + escapeHtml(courierCount(data.returned)) + '</span> <span>(' + escapeHtml(courierCount(data.total_orders, data.volume_range)) + ')</span>');
                }
            }
        },

        openCustomerOrdersModal: function (phone, name) {
            var self = this;
            var $modal = $('#afop-admin-customer-orders-modal');
            var $loading = $('#afop-cust-orders-loading');
            var $content = $('#afop-cust-orders-content');

            $('#afop-cust-orders-title').text(name || 'Customer');
            $('#afop-cust-orders-phone-badge').html('<i class="fa-solid fa-phone"></i> ' + phone);

            $modal.fadeIn(200);
            $loading.show();
            $content.hide();

            $.ajax({
                url: afop_admin_data.ajax_url,
                type: 'POST',
                data: {
                    action: 'afop_get_customer_orders_ajax',
                    nonce: afop_admin_data.nonce,
                    phone: phone
                },
                success: function (res) {
                    $loading.hide();
                    if (res.success && res.data) {
                        $('#afop-cust-orders-count-val').text(res.data.order_count || 0);
                        $('#afop-cust-orders-spent-val').text(res.data.formatted_spent || '0');

                        var $tbody = $('#afop-cust-orders-tbody');
                        $tbody.empty();

                        if (res.data.orders && res.data.orders.length > 0) {
                            $.each(res.data.orders, function (i, o) {
                                var statusClass = 'background: #e2e8f0; color: #334155;';
                                if (o.status === 'completed') {
                                    statusClass = 'background: #dcfce7; color: #166534;';
                                } else if (o.status === 'processing') {
                                    statusClass = 'background: #dbeafe; color: #1e40af;';
                                } else if (o.status === 'cancelled' || o.status === 'failed' || o.status === 'refunded') {
                                    statusClass = 'background: #fee2e2; color: #991b1b;';
                                }

                                var itemsHtml = '';
                                if (o.items && o.items.length > 0) {
                                    itemsHtml = $.map(o.items, function (it) {
                                        return '<span style="display: block; font-size: 11.5px; color: #334155;">&bull; ' + escapeHtml(it.name) + ' <strong>(&times;' + escapeHtml(it.qty) + ')</strong></span>';
                                    }).join('');
                                } else {
                                    itemsHtml = '<span style="color: #94a3b8; font-size: 11px;">No details</span>';
                                }

                                var rowHtml = '<tr>' +
                                    '<td><strong>#' + escapeHtml(o.number) + '</strong></td>' +
                                    '<td><span style="font-size: 11.5px; color: #64748b;">' + escapeHtml(o.date) + '</span></td>' +
                                    '<td><span style="display: inline-block; padding: 2px 7px; border-radius: 4px; font-size: 11px; font-weight: 600; ' + statusClass + '">' + escapeHtml(o.status_name) + '</span></td>' +
                                    '<td>' + itemsHtml + '</td>' +
                                    '<td><strong>' + escapeHtml(Number(o.raw_total) || 0) + '</strong></td>' +
                                    '<td><a href="' + safeUrl(o.edit_url) + '" target="_blank" class="button button-small"><i class="fa-solid fa-arrow-up-right-from-square"></i> View</a></td>' +
                                    '</tr>';
                                $tbody.append(rowHtml);
                            });
                        } else {
                            $tbody.append('<tr><td colspan="6" style="text-align: center; color: #64748b;">No orders found for this customer</td></tr>');
                        }

                        $content.fadeIn(200);
                    } else {
                        self.showToast(res.data ? res.data.message : 'Error fetching order history.', 'error');
                        $modal.fadeOut(200);
                    }
                },
                error: function () {
                    $loading.hide();
                    self.showToast('Network error fetching order history.', 'error');
                    $modal.fadeOut(200);
                }
            });
        },

        showToast: function (msg, type) {
            var $container = $('#afop-toast-container');
            if (!$container.length) {
                $container = $('<div id="afop-toast-container" class="afop-toast-container"></div>').appendTo('body');
            }

            var icon = (type === 'error') ? '<i class="fa-solid fa-circle-xmark"></i>' : '<i class="fa-solid fa-circle-check"></i>';
            var $toast = $('<div class="afop-toast">' + icon + ' <span>' + escapeHtml(msg) + '</span></div>');

            if (type === 'error') {
                $toast.css('background', '#dc2626');
            }

            $container.append($toast);

            setTimeout(function () {
                $toast.addClass('afop-toast-out');
                setTimeout(function () { $toast.remove(); }, 300);
            }, 3500);
        }
    };

    $(document).ready(function () {
        AFOP_Admin.init();
    });

})(jQuery);
