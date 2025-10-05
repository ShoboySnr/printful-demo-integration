<?php
/**
 * Admin Dashboard Class
 * 
 * Handles dashboard widgets and overview functionality
 */

if (!defined('ABSPATH')) {
    exit;
}

class Printful_Integration_Admin_Dashboard {
    
    /**
     * Constructor
     */
    public function __construct() {
        $this->init_hooks();
    }
    
    /**
     * Initialize WordPress hooks
     */
    private function init_hooks() {
        add_action('wp_dashboard_setup', array($this, 'add_dashboard_widgets'));
        add_action('admin_notices', array($this, 'show_admin_notices'));
        add_action('admin_bar_menu', array($this, 'add_admin_bar_menu'), 100);
        
        // AJAX handlers for dashboard widgets
        add_action('wp_ajax_printful_dashboard_stats', array($this, 'ajax_dashboard_stats'));
        add_action('wp_ajax_printful_recent_orders', array($this, 'ajax_recent_orders'));
    }
    
    /**
     * Add dashboard widgets
     */
    public function add_dashboard_widgets() {
        if (!current_user_can('manage_woocommerce')) {
            return;
        }
        
        wp_add_dashboard_widget(
            'printful_integration_overview',
            __('Printful Integration Overview', 'printful-integration'),
            array($this, 'render_overview_widget')
        );
        
        wp_add_dashboard_widget(
            'printful_integration_recent_orders',
            __('Recent Printful Orders', 'printful-integration'),
            array($this, 'render_recent_orders_widget')
        );
        
        wp_add_dashboard_widget(
            'printful_integration_sync_status',
            __('Product Sync Status', 'printful-integration'),
            array($this, 'render_sync_status_widget')
        );
    }
    
    /**
     * Show admin notices
     */
    public function show_admin_notices() {
        // Check if API key is configured
        $api_key = get_option('printful_integration_printful_api_key', '');
        if (empty($api_key) && $this->is_plugin_page()) {
            ?>
            <div class="notice notice-warning is-dismissible">
                <p>
                    <?php _e('Printful Integration: Please configure your API key to start using the plugin.', 'printful-integration'); ?>
                    <a href="<?php echo admin_url('admin.php?page=printful-integration-settings'); ?>" class="button button-small">
                        <?php _e('Configure Now', 'printful-integration'); ?>
                    </a>
                </p>
            </div>
            <?php
        }
        
        // Check for recent sync errors
        $this->show_sync_error_notices();
        
        // Check for webhook configuration
        $this->show_webhook_notices();
    }
    
    /**
     * Add admin bar menu
     */
    public function add_admin_bar_menu($wp_admin_bar) {
        if (!current_user_can('manage_woocommerce')) {
            return;
        }
        
        $stats = $this->get_quick_stats();
        
        $wp_admin_bar->add_node(array(
            'id' => 'printful-integration',
            'title' => sprintf(__('Printful (%d pending)', 'printful-integration'), $stats['pending_orders']),
            'href' => admin_url('admin.php?page=printful-order-management')
        ));
        
        $wp_admin_bar->add_node(array(
            'parent' => 'printful-integration',
            'id' => 'printful-settings',
            'title' => __('Settings', 'printful-integration'),
            'href' => admin_url('admin.php?page=printful-integration-settings')
        ));
        
        $wp_admin_bar->add_node(array(
            'parent' => 'printful-integration',
            'id' => 'printful-sync',
            'title' => __('Product Sync', 'printful-integration'),
            'href' => admin_url('admin.php?page=printful-product-sync')
        ));
    }
    
    /**
     * Render overview widget
     */
    public function render_overview_widget() {
        $stats = $this->get_dashboard_stats();
        ?>
        <div class="printful-overview-widget">
            <div class="stats-grid">
                <div class="stat-item">
                    <div class="stat-number"><?php echo esc_html($stats['synced_products']); ?></div>
                    <div class="stat-label"><?php _e('Synced Products', 'printful-integration'); ?></div>
                </div>
                <div class="stat-item">
                    <div class="stat-number"><?php echo esc_html($stats['pending_orders']); ?></div>
                    <div class="stat-label"><?php _e('Pending Orders', 'printful-integration'); ?></div>
                </div>
                <div class="stat-item">
                    <div class="stat-number"><?php echo esc_html($stats['fulfilled_orders']); ?></div>
                    <div class="stat-label"><?php _e('Fulfilled Orders', 'printful-integration'); ?></div>
                </div>
                <div class="stat-item">
                    <div class="stat-number"><?php echo esc_html($stats['sync_errors']); ?></div>
                    <div class="stat-label"><?php _e('Sync Errors', 'printful-integration'); ?></div>
                </div>
            </div>
            
            <div class="widget-actions">
                <a href="<?php echo admin_url('admin.php?page=printful-product-sync'); ?>" class="button">
                    <?php _e('Manage Products', 'printful-integration'); ?>
                </a>
                <a href="<?php echo admin_url('admin.php?page=printful-order-management'); ?>" class="button">
                    <?php _e('Manage Orders', 'printful-integration'); ?>
                </a>
            </div>
        </div>
        
        <style>
        .printful-overview-widget .stats-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-bottom: 15px;
        }
        .printful-overview-widget .stat-item {
            text-align: center;
            padding: 10px;
            background: #f9f9f9;
            border-radius: 4px;
        }
        .printful-overview-widget .stat-number {
            font-size: 24px;
            font-weight: bold;
            color: #23282d;
        }
        .printful-overview-widget .stat-label {
            font-size: 12px;
            color: #666;
            margin-top: 5px;
        }
        .printful-overview-widget .widget-actions {
            text-align: center;
        }
        .printful-overview-widget .widget-actions .button {
            margin: 0 5px;
        }
        </style>
        <?php
    }
    
    /**
     * Render recent orders widget
     */
    public function render_recent_orders_widget() {
        $orders = $this->get_recent_printful_orders();
        ?>
        <div class="printful-recent-orders-widget">
            <?php if (!empty($orders)): ?>
                <table class="widefat">
                    <thead>
                        <tr>
                            <th><?php _e('Order', 'printful-integration'); ?></th>
                            <th><?php _e('Status', 'printful-integration'); ?></th>
                            <th><?php _e('Date', 'printful-integration'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($orders as $order): ?>
                        <tr>
                            <td>
                                <a href="<?php echo $order->get_edit_order_url(); ?>">
                                    #<?php echo $order->get_order_number(); ?>
                                </a>
                            </td>
                            <td>
                                <?php
                                $status = $order->get_meta('_printful_order_status');
                                echo '<span class="printful-status ' . esc_attr($status) . '">' . esc_html($this->get_status_label($status)) . '</span>';
                                ?>
                            </td>
                            <td><?php echo $order->get_date_created()->format('M j, Y'); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p><?php _e('No recent Printful orders found.', 'printful-integration'); ?></p>
            <?php endif; ?>
            
            <div class="widget-actions">
                <a href="<?php echo admin_url('admin.php?page=printful-order-management'); ?>" class="button">
                    <?php _e('View All Orders', 'printful-integration'); ?>
                </a>
            </div>
        </div>
        
        <style>
        .printful-recent-orders-widget .widefat {
            margin-bottom: 15px;
        }
        .printful-recent-orders-widget .printful-status {
            padding: 2px 8px;
            border-radius: 3px;
            font-size: 11px;
            font-weight: bold;
            text-transform: uppercase;
        }
        .printful-recent-orders-widget .printful-status.draft { background: #f0f0f1; color: #646970; }
        .printful-recent-orders-widget .printful-status.pending { background: #fcf9e8; color: #996800; }
        .printful-recent-orders-widget .printful-status.inprocess { background: #e7f3ff; color: #0073aa; }
        .printful-recent-orders-widget .printful-status.fulfilled { background: #edfaef; color: #008a00; }
        .printful-recent-orders-widget .printful-status.shipped { background: #d5e5d6; color: #135e96; }
        .printful-recent-orders-widget .printful-status.failed { background: #fbeaea; color: #d63638; }
        .printful-recent-orders-widget .widget-actions {
            text-align: center;
        }
        </style>
        <?php
    }
    
    /**
     * Render sync status widget
     */
    public function render_sync_status_widget() {
        $sync_stats = $this->get_sync_stats();
        ?>
        <div class="printful-sync-status-widget">
            <div class="sync-summary">
                <div class="sync-stat">
                    <span class="count"><?php echo esc_html($sync_stats['synced']); ?></span>
                    <span class="label"><?php _e('Synced', 'printful-integration'); ?></span>
                </div>
                <div class="sync-stat">
                    <span class="count"><?php echo esc_html($sync_stats['pending']); ?></span>
                    <span class="label"><?php _e('Pending', 'printful-integration'); ?></span>
                </div>
                <div class="sync-stat">
                    <span class="count"><?php echo esc_html($sync_stats['errors']); ?></span>
                    <span class="label"><?php _e('Errors', 'printful-integration'); ?></span>
                </div>
            </div>
            
            <?php if ($sync_stats['errors'] > 0): ?>
            <div class="sync-errors">
                <h4><?php _e('Recent Sync Errors', 'printful-integration'); ?></h4>
                <?php
                $recent_errors = $this->get_recent_sync_errors();
                foreach ($recent_errors as $error):
                ?>
                <div class="error-item">
                    <strong><?php echo esc_html(get_the_title($error->product_id)); ?></strong>
                    <span class="error-message"><?php echo esc_html($error->message); ?></span>
                    <span class="error-date"><?php echo esc_html($error->created_at); ?></span>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
            
            <div class="widget-actions">
                <button type="button" class="button" id="bulk-sync-products">
                    <?php _e('Sync All Products', 'printful-integration'); ?>
                </button>
                <a href="<?php echo admin_url('admin.php?page=printful-product-sync'); ?>" class="button">
                    <?php _e('Manage Sync', 'printful-integration'); ?>
                </a>
            </div>
        </div>
        
        <style>
        .printful-sync-status-widget .sync-summary {
            display: flex;
            justify-content: space-around;
            margin-bottom: 15px;
            padding: 15px;
            background: #f9f9f9;
            border-radius: 4px;
        }
        .printful-sync-status-widget .sync-stat {
            text-align: center;
        }
        .printful-sync-status-widget .sync-stat .count {
            display: block;
            font-size: 20px;
            font-weight: bold;
            color: #23282d;
        }
        .printful-sync-status-widget .sync-stat .label {
            font-size: 12px;
            color: #666;
        }
        .printful-sync-status-widget .sync-errors {
            margin-bottom: 15px;
        }
        .printful-sync-status-widget .error-item {
            padding: 8px;
            margin-bottom: 5px;
            background: #fbeaea;
            border-left: 3px solid #d63638;
            border-radius: 3px;
        }
        .printful-sync-status-widget .error-message {
            display: block;
            font-size: 12px;
            color: #666;
        }
        .printful-sync-status-widget .error-date {
            display: block;
            font-size: 11px;
            color: #999;
        }
        .printful-sync-status-widget .widget-actions {
            text-align: center;
        }
        .printful-sync-status-widget .widget-actions .button {
            margin: 0 5px;
        }
        </style>
        
        <script type="text/javascript">
        jQuery(document).ready(function($) {
            $('#bulk-sync-products').click(function() {
                var button = $(this);
                button.prop('disabled', true).text('<?php echo esc_js(__('Syncing...', 'printful-integration')); ?>');
                
                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'printful_bulk_sync_products',
                        nonce: '<?php echo wp_create_nonce('printful_admin_nonce'); ?>'
                    },
                    success: function(response) {
                        if (response.success) {
                            alert('<?php echo esc_js(__('Bulk sync started successfully!', 'printful-integration')); ?>');
                            location.reload();
                        } else {
                            alert('<?php echo esc_js(__('Bulk sync failed:', 'printful-integration')); ?> ' + response.data);
                        }
                    },
                    complete: function() {
                        button.prop('disabled', false).text('<?php echo esc_js(__('Sync All Products', 'printful-integration')); ?>');
                    }
                });
            });
        });
        </script>
        <?php
    }
    
    /**
     * Get dashboard statistics
     */
    private function get_dashboard_stats() {
        global $wpdb;
        
        // Get synced products count
        $synced_products = $wpdb->get_var("
            SELECT COUNT(*) 
            FROM {$wpdb->postmeta} 
            WHERE meta_key = '_printful_sync_product_id' 
            AND meta_value != ''
        ");
        
        // Get pending orders count
        $pending_orders = $wpdb->get_var("
            SELECT COUNT(*) 
            FROM {$wpdb->postmeta} 
            WHERE meta_key = '_printful_order_status' 
            AND meta_value IN ('draft', 'pending')
        ");
        
        // Get fulfilled orders count
        $fulfilled_orders = $wpdb->get_var("
            SELECT COUNT(*) 
            FROM {$wpdb->postmeta} 
            WHERE meta_key = '_printful_order_status' 
            AND meta_value IN ('fulfilled', 'shipped')
        ");
        
        // Get sync errors count
        $sync_errors = $wpdb->get_var("
            SELECT COUNT(*) 
            FROM {$wpdb->prefix}printful_sync_logs 
            WHERE status = 'error' 
            AND created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)
        ");
        
        return array(
            'synced_products' => intval($synced_products),
            'pending_orders' => intval($pending_orders),
            'fulfilled_orders' => intval($fulfilled_orders),
            'sync_errors' => intval($sync_errors)
        );
    }
    
    /**
     * Get quick stats for admin bar
     */
    private function get_quick_stats() {
        global $wpdb;
        
        $pending_orders = $wpdb->get_var("
            SELECT COUNT(*) 
            FROM {$wpdb->postmeta} 
            WHERE meta_key = '_printful_order_status' 
            AND meta_value IN ('draft', 'pending')
        ");
        
        return array(
            'pending_orders' => intval($pending_orders)
        );
    }
    
    /**
     * Get recent Printful orders
     */
    private function get_recent_printful_orders($limit = 5) {
        return wc_get_orders(array(
            'limit' => $limit,
            'meta_key' => '_printful_order_id',
            'meta_compare' => 'EXISTS',
            'orderby' => 'date',
            'order' => 'DESC'
        ));
    }
    
    /**
     * Get sync statistics
     */
    private function get_sync_stats() {
        global $wpdb;
        
        $synced = $wpdb->get_var("
            SELECT COUNT(*) 
            FROM {$wpdb->postmeta} 
            WHERE meta_key = '_printful_sync_status' 
            AND meta_value = 'synced'
        ");
        
        $pending = $wpdb->get_var("
            SELECT COUNT(*) 
            FROM {$wpdb->postmeta} 
            WHERE meta_key = '_printful_sync_status' 
            AND meta_value = 'syncing'
        ");
        
        $errors = $wpdb->get_var("
            SELECT COUNT(*) 
            FROM {$wpdb->postmeta} 
            WHERE meta_key = '_printful_sync_status' 
            AND meta_value = 'error'
        ");
        
        return array(
            'synced' => intval($synced),
            'pending' => intval($pending),
            'errors' => intval($errors)
        );
    }
    
    /**
     * Get recent sync errors
     */
    private function get_recent_sync_errors($limit = 3) {
        global $wpdb;
        
        return $wpdb->get_results($wpdb->prepare("
            SELECT * 
            FROM {$wpdb->prefix}printful_sync_logs 
            WHERE status = 'error' 
            ORDER BY created_at DESC 
            LIMIT %d
        ", $limit));
    }
    
    /**
     * Get status label
     */
    private function get_status_label($status) {
        $labels = array(
            'draft' => __('Draft', 'printful-integration'),
            'pending' => __('Pending', 'printful-integration'),
            'failed' => __('Failed', 'printful-integration'),
            'canceled' => __('Canceled', 'printful-integration'),
            'onhold' => __('On Hold', 'printful-integration'),
            'inprocess' => __('In Process', 'printful-integration'),
            'fulfilled' => __('Fulfilled', 'printful-integration'),
            'shipped' => __('Shipped', 'printful-integration')
        );
        
        return isset($labels[$status]) ? $labels[$status] : ucfirst($status);
    }
    
    /**
     * Check if current page is plugin page
     */
    private function is_plugin_page() {
        $screen = get_current_screen();
        return $screen && (strpos($screen->id, 'printful-integration') !== false || $screen->id === 'dashboard');
    }
    
    /**
     * Show sync error notices
     */
    private function show_sync_error_notices() {
        global $wpdb;
        
        $recent_errors = $wpdb->get_var("
            SELECT COUNT(*) 
            FROM {$wpdb->prefix}printful_sync_logs 
            WHERE status = 'error' 
            AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)
        ");
        
        if ($recent_errors > 0 && $this->is_plugin_page()) {
            ?>
            <div class="notice notice-error is-dismissible">
                <p>
                    <?php printf(__('Printful Integration: %d sync errors occurred in the last hour.', 'printful-integration'), $recent_errors); ?>
                    <a href="<?php echo admin_url('admin.php?page=printful-logs'); ?>" class="button button-small">
                        <?php _e('View Logs', 'printful-integration'); ?>
                    </a>
                </p>
            </div>
            <?php
        }
    }
    
    /**
     * Show webhook notices
     */
    private function show_webhook_notices() {
        $api_key = get_option('printful_integration_printful_api_key', '');
        
        if (!empty($api_key) && $this->is_plugin_page()) {
            // Check if webhooks are configured
            $printful_api = new Printful_API();
            $webhook_response = $printful_api->get_webhook_config();
            
            if ($webhook_response['success'] && empty($webhook_response['data']['result'])) {
                ?>
                <div class="notice notice-info is-dismissible">
                    <p>
                        <?php _e('Printful Integration: Webhooks are not configured. Set them up to receive real-time updates.', 'printful-integration'); ?>
                        <button type="button" class="button button-small" id="setup-webhooks-notice">
                            <?php _e('Setup Now', 'printful-integration'); ?>
                        </button>
                    </p>
                </div>
                
                <script type="text/javascript">
                jQuery(document).ready(function($) {
                    $('#setup-webhooks-notice').click(function() {
                        var button = $(this);
                        button.prop('disabled', true).text('<?php echo esc_js(__('Setting up...', 'printful-integration')); ?>');
                        
                        $.ajax({
                            url: ajaxurl,
                            type: 'POST',
                            data: {
                                action: 'printful_setup_webhooks',
                                nonce: '<?php echo wp_create_nonce('printful_admin_nonce'); ?>'
                            },
                            success: function(response) {
                                if (response.success) {
                                    button.closest('.notice').fadeOut();
                                } else {
                                    alert('<?php echo esc_js(__('Failed to setup webhooks:', 'printful-integration')); ?> ' + response.data);
                                    button.prop('disabled', false).text('<?php echo esc_js(__('Setup Now', 'printful-integration')); ?>');
                                }
                            }
                        });
                    });
                });
                </script>
                <?php
            }
        }
    }
    
    /**
     * AJAX handler for dashboard stats
     */
    public function ajax_dashboard_stats() {
        check_ajax_referer('printful_admin_nonce', 'nonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_die(__('Insufficient permissions', 'printful-integration'));
        }
        
        $stats = $this->get_dashboard_stats();
        wp_send_json_success($stats);
    }
    
    /**
     * AJAX handler for recent orders
     */
    public function ajax_recent_orders() {
        check_ajax_referer('printful_admin_nonce', 'nonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_die(__('Insufficient permissions', 'printful-integration'));
        }
        
        $orders = $this->get_recent_printful_orders();
        $orders_data = array();
        
        foreach ($orders as $order) {
            $orders_data[] = array(
                'id' => $order->get_id(),
                'number' => $order->get_order_number(),
                'status' => $order->get_meta('_printful_order_status'),
                'date' => $order->get_date_created()->format('M j, Y'),
                'edit_url' => $order->get_edit_order_url()
            );
        }
        
        wp_send_json_success($orders_data);
    }
}
