(function($) {
    'use strict';

    var PrintfulAdmin = {
        
        init: function() {
            this.bindEvents();
            this.initComponents();
        },
        
        bindEvents: function() {
            $(document).on('click', '#test-connection', this.testConnection);
            $(document).on('click', '#setup-webhooks', this.setupWebhooks);
            $(document).on('click', '#import-printful-products', this.importProducts);
            $(document).on('click', '#sync-all-products', this.syncAllProducts);
            $(document).on('click', '.sync-product', this.syncSingleProduct);
            $(document).on('click', '.sync-order-status', this.syncOrderStatus);
            $(document).on('click', '#printful-create-order', this.createOrder);
            $(document).on('click', '#printful-sync-status', this.syncStatus);
            $(document).on('click', '#printful-estimate-costs', this.estimateCosts);
            $(document).on('click', '#printful-confirm-order', this.confirmOrder);
            $(document).on('click', '.log-tab', this.switchLogTab);
            $(document).on('click', '#filter-logs', this.filterLogs);
            $(document).on('click', '#clear-logs', this.clearLogs);
            $(document).on('change', '#_printful_catalog_product_id', this.loadProductVariants);
        },
        
        initComponents: function() {
            // Initialize tooltips if available
            if ($.fn.tooltip) {
                $('[data-tooltip]').tooltip();
            }
            
            // Auto-refresh dashboard widgets
            this.startAutoRefresh();
        },
        
        testConnection: function(e) {
            e.preventDefault();
            
            var $button = $(this);
            var $statusIndicator = $('#api-status');
            
            $button.prop('disabled', true).text(printful_admin.strings.testing_connection);
            
            $.ajax({
                url: printful_admin.ajax_url,
                type: 'POST',
                data: {
                    action: 'printful_test_connection',
                    nonce: printful_admin.nonce
                },
                success: function(response) {
                    if (response.success) {
                        PrintfulAdmin.showNotification(printful_admin.strings.connection_successful, 'success');
                        PrintfulAdmin.updateStatusIndicator($statusIndicator, 'connected', 'Connected');
                    } else {
                        PrintfulAdmin.showNotification(printful_admin.strings.connection_failed + ' ' + response.data, 'error');
                        PrintfulAdmin.updateStatusIndicator($statusIndicator, 'disconnected', 'Connection Failed');
                    }
                },
                error: function() {
                    PrintfulAdmin.showNotification('Network error occurred', 'error');
                    PrintfulAdmin.updateStatusIndicator($statusIndicator, 'error', 'Network Error');
                },
                complete: function() {
                    $button.prop('disabled', false).text('Test Connection');
                }
            });
        },
        
        setupWebhooks: function(e) {
            e.preventDefault();
            
            var $button = $(this);
            var $statusIndicator = $('#webhook-status');
            
            $button.prop('disabled', true).text(printful_admin.strings.setting_up_webhooks);
            
            $.ajax({
                url: printful_admin.ajax_url,
                type: 'POST',
                data: {
                    action: 'printful_setup_webhooks',
                    nonce: printful_admin.nonce
                },
                success: function(response) {
                    if (response.success) {
                        PrintfulAdmin.showNotification(printful_admin.strings.webhooks_setup_successful, 'success');
                        PrintfulAdmin.updateStatusIndicator($statusIndicator, 'connected', 'Configured');
                    } else {
                        PrintfulAdmin.showNotification(printful_admin.strings.webhooks_setup_failed + ' ' + response.data, 'error');
                        PrintfulAdmin.updateStatusIndicator($statusIndicator, 'error', 'Setup Failed');
                    }
                },
                error: function() {
                    PrintfulAdmin.showNotification('Network error occurred', 'error');
                },
                complete: function() {
                    $button.prop('disabled', false).text('Setup Webhooks');
                }
            });
        },
        
        importProducts: function(e) {
            e.preventDefault();
            
            var $button = $(this);
            
            if (!confirm('This will import all products from your Printful account. Continue?')) {
                return;
            }
            
            $button.prop('disabled', true).text('Importing...');
            PrintfulAdmin.showSyncStatus();
            
            $.ajax({
                url: printful_admin.ajax_url,
                type: 'POST',
                data: {
                    action: 'printful_import_products',
                    nonce: printful_admin.nonce
                },
                success: function(response) {
                    if (response.success) {
                        PrintfulAdmin.showNotification('Products imported successfully!', 'success');
                        PrintfulAdmin.addSyncLogEntry('Products imported successfully', 'success');
                        setTimeout(function() {
                            location.reload();
                        }, 2000);
                    } else {
                        PrintfulAdmin.showNotification('Import failed: ' + response.data, 'error');
                        PrintfulAdmin.addSyncLogEntry('Import failed: ' + response.data, 'error');
                    }
                },
                error: function() {
                    PrintfulAdmin.showNotification('Network error occurred', 'error');
                    PrintfulAdmin.addSyncLogEntry('Network error occurred', 'error');
                },
                complete: function() {
                    $button.prop('disabled', false).text('Import Products from Printful');
                    PrintfulAdmin.hideSyncStatus();
                }
            });
        },
        
        syncAllProducts: function(e) {
            e.preventDefault();
            
            var $button = $(this);
            
            if (!confirm('This will sync all products to Printful. This may take a while. Continue?')) {
                return;
            }
            
            $button.prop('disabled', true).text('Syncing...');
            PrintfulAdmin.showSyncStatus();
            
            // Get all products that need syncing
            PrintfulAdmin.startBulkSync();
        },
        
        startBulkSync: function() {
            var products = $('.sync-product').map(function() {
                return $(this).data('product-id');
            }).get();
            
            if (products.length === 0) {
                PrintfulAdmin.showNotification('No products to sync', 'info');
                return;
            }
            
            PrintfulAdmin.syncProductsBatch(products, 0);
        },
        
        syncProductsBatch: function(products, index) {
            if (index >= products.length) {
                PrintfulAdmin.showNotification('All products synced successfully!', 'success');
                PrintfulAdmin.hideSyncStatus();
                setTimeout(function() {
                    location.reload();
                }, 2000);
                return;
            }
            
            var productId = products[index];
            var progress = Math.round(((index + 1) / products.length) * 100);
            
            PrintfulAdmin.updateSyncProgress(progress);
            PrintfulAdmin.addSyncLogEntry('Syncing product ID: ' + productId, 'info');
            
            $.ajax({
                url: printful_admin.ajax_url,
                type: 'POST',
                data: {
                    action: 'printful_sync_product',
                    product_id: productId,
                    nonce: printful_admin.nonce
                },
                success: function(response) {
                    if (response.success) {
                        PrintfulAdmin.addSyncLogEntry('Product ' + productId + ' synced successfully', 'success');
                    } else {
                        PrintfulAdmin.addSyncLogEntry('Product ' + productId + ' sync failed: ' + response.data, 'error');
                    }
                },
                error: function() {
                    PrintfulAdmin.addSyncLogEntry('Product ' + productId + ' sync failed: Network error', 'error');
                },
                complete: function() {
                    // Continue with next product
                    setTimeout(function() {
                        PrintfulAdmin.syncProductsBatch(products, index + 1);
                    }, 1000); // Delay to avoid rate limiting
                }
            });
        },
        
        syncSingleProduct: function(e) {
            e.preventDefault();
            
            var $button = $(this);
            var productId = $button.data('product-id');
            
            $button.prop('disabled', true).text('Syncing...');
            
            $.ajax({
                url: printful_admin.ajax_url,
                type: 'POST',
                data: {
                    action: 'printful_sync_product',
                    product_id: productId,
                    nonce: printful_admin.nonce
                },
                success: function(response) {
                    if (response.success) {
                        PrintfulAdmin.showNotification('Product synced successfully!', 'success');
                        $button.closest('tr').find('.sync-status').removeClass().addClass('sync-status synced').text('Synced');
                    } else {
                        PrintfulAdmin.showNotification('Sync failed: ' + response.data, 'error');
                        $button.closest('tr').find('.sync-status').removeClass().addClass('sync-status error').text('Error');
                    }
                },
                error: function() {
                    PrintfulAdmin.showNotification('Network error occurred', 'error');
                },
                complete: function() {
                    $button.prop('disabled', false).text('Sync');
                }
            });
        },
        
        syncOrderStatus: function(e) {
            e.preventDefault();
            
            var $button = $(this);
            var orderId = $button.data('order-id');
            
            $button.prop('disabled', true).text('Syncing...');
            
            $.ajax({
                url: printful_admin.ajax_url,
                type: 'POST',
                data: {
                    action: 'printful_sync_order_status',
                    order_id: orderId,
                    nonce: printful_admin.nonce
                },
                success: function(response) {
                    if (response.success) {
                        PrintfulAdmin.showNotification('Order status synced successfully!', 'success');
                        setTimeout(function() {
                            location.reload();
                        }, 1000);
                    } else {
                        PrintfulAdmin.showNotification('Sync failed: ' + response.data, 'error');
                    }
                },
                error: function() {
                    PrintfulAdmin.showNotification('Network error occurred', 'error');
                },
                complete: function() {
                    $button.prop('disabled', false).text('Sync Status');
                }
            });
        },
        
        loadProductVariants: function() {
            var $select = $(this);
            var productId = $select.val();
            var $variantSelect = $('#_printful_catalog_variant_id');
            
            if (!productId) {
                $variantSelect.html('<option value="">Select variant...</option>');
                return;
            }
            
            $variantSelect.html('<option value="">Loading...</option>').prop('disabled', true);
            
            $.ajax({
                url: printful_admin.ajax_url,
                type: 'POST',
                data: {
                    action: 'printful_get_product_variants',
                    product_id: productId,
                    nonce: printful_admin.nonce
                },
                success: function(response) {
                    if (response.success) {
                        var options = '<option value="">Select variant...</option>';
                        $.each(response.data, function(index, variant) {
                            options += '<option value="' + variant.id + '">' + variant.name + '</option>';
                        });
                        $variantSelect.html(options);
                    } else {
                        $variantSelect.html('<option value="">Error loading variants</option>');
                    }
                },
                error: function() {
                    $variantSelect.html('<option value="">Error loading variants</option>');
                },
                complete: function() {
                    $variantSelect.prop('disabled', false);
                }
            });
        },
        
        switchLogTab: function(e) {
            e.preventDefault();
            
            var $tab = $(this);
            var tabType = $tab.data('tab');
            
            // Update tab appearance
            $('.log-tab').removeClass('active');
            $tab.addClass('active');
            
            // Show/hide content
            $('.log-content').hide();
            $('#' + tabType + '-logs').show();
        },
        
        filterLogs: function(e) {
            e.preventDefault();
            
            var logType = $('#log-type-filter').val();
            
            if (logType) {
                $('.log-content tbody tr').hide();
                $('.log-content tbody tr[data-type="' + logType + '"]').show();
            } else {
                $('.log-content tbody tr').show();
            }
        },
        
        clearLogs: function(e) {
            e.preventDefault();
            
            if (!confirm('Are you sure you want to clear all logs? This action cannot be undone.')) {
                return;
            }
            
            var $button = $(this);
            $button.prop('disabled', true).text('Clearing...');
            
            $.ajax({
                url: printful_admin.ajax_url,
                type: 'POST',
                data: {
                    action: 'printful_clear_logs',
                    nonce: printful_admin.nonce
                },
                success: function(response) {
                    if (response.success) {
                        PrintfulAdmin.showNotification('Logs cleared successfully!', 'success');
                        $('.log-content tbody').empty();
                    } else {
                        PrintfulAdmin.showNotification('Failed to clear logs: ' + response.data, 'error');
                    }
                },
                error: function() {
                    PrintfulAdmin.showNotification('Network error occurred', 'error');
                },
                complete: function() {
                    $button.prop('disabled', false).text('Clear Logs');
                }
            });
        },
        
        showSyncStatus: function() {
            $('#sync-status').show();
            $('.sync-progress .progress-fill').css('width', '0%');
            $('.progress-text').text('0%');
            $('.sync-log').empty();
        },
        
        hideSyncStatus: function() {
            setTimeout(function() {
                $('#sync-status').fadeOut();
            }, 3000);
        },
        
        updateSyncProgress: function(percentage) {
            $('.sync-progress .progress-fill').css('width', percentage + '%');
            $('.progress-text').text(percentage + '%');
        },
        
        addSyncLogEntry: function(message, type) {
            var timestamp = new Date().toLocaleTimeString();
            var logEntry = '<div class="sync-log-entry ' + type + '">[' + timestamp + '] ' + message + '</div>';
            $('.sync-log').append(logEntry);
            $('.sync-log').scrollTop($('.sync-log')[0].scrollHeight);
        },
        
        updateStatusIndicator: function($indicator, status, text) {
            var $dot = $indicator.find('.status-dot');
            var $text = $indicator.find('.status-text');
            
            $dot.removeClass('connected disconnected error warning unknown').addClass(status);
            $text.text(text);
        },
        
        showNotification: function(message, type) {
            var $notification = $('<div class="printful-notification ' + type + '">' + message + '</div>');
            
            // Remove existing notifications
            $('.printful-notification').remove();
            
            // Add new notification
            $('.wrap h1').after($notification);
            
            // Auto-hide after 5 seconds
            setTimeout(function() {
                $notification.fadeOut(function() {
                    $(this).remove();
                });
            }, 5000);
        },
        
        startAutoRefresh: function() {
            // Refresh dashboard widgets every 5 minutes
            if ($('.printful-overview-widget').length > 0) {
                setInterval(function() {
                    PrintfulAdmin.refreshDashboardWidgets();
                }, 300000); // 5 minutes
            }
        },
        
        refreshDashboardWidgets: function() {
            $.ajax({
                url: printful_admin.ajax_url,
                type: 'POST',
                data: {
                    action: 'printful_dashboard_stats',
                    nonce: printful_admin.nonce
                },
                success: function(response) {
                    if (response.success) {
                        var stats = response.data;
                        $('.stat-item').each(function() {
                            var $item = $(this);
                            var label = $item.find('.stat-label').text().toLowerCase().replace(' ', '_');
                            if (stats[label] !== undefined) {
                                $item.find('.stat-number').text(stats[label]);
                            }
                        });
                    }
                }
            });
        },
        
        // Utility functions
        debounce: function(func, wait, immediate) {
            var timeout;
            return function() {
                var context = this, args = arguments;
                var later = function() {
                    timeout = null;
                    if (!immediate) func.apply(context, args);
                };
                var callNow = immediate && !timeout;
                clearTimeout(timeout);
                timeout = setTimeout(later, wait);
                if (callNow) func.apply(context, args);
            };
        },
        
        throttle: function(func, limit) {
            var inThrottle;
            return function() {
                var args = arguments;
                var context = this;
                if (!inThrottle) {
                    func.apply(context, args);
                    inThrottle = true;
                    setTimeout(function() {
                        inThrottle = false;
                    }, limit);
                }
            };
        }
    };
    
    // Initialize when document is ready
    $(document).ready(function() {
        PrintfulAdmin.init();
    });
    
    // Make PrintfulAdmin globally available
    window.PrintfulAdmin = PrintfulAdmin;
    
})(jQuery);
