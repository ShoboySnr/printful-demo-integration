<?php

if (!defined('ABSPATH')) {
    exit;
}

class Printful_Integration_Admin_Settings {
    
    private $page_slug = 'printful-integration-settings';
    
    public function __construct() {
        $this->init_hooks();
    }
    
    private function init_hooks() {
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_init', array($this, 'init_settings'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));
        
        add_action('wp_ajax_printful_test_connection', array($this, 'ajax_test_connection'));
        add_action('wp_ajax_printful_setup_webhooks', array($this, 'ajax_setup_webhooks'));
        add_action('wp_ajax_printful_clear_logs', array($this, 'ajax_clear_logs'));
        
        add_action('update_option_printful_integration_printful_api_key', array($this, 'reset_connection_status'));
    }
    
    /**
     * Add admin menu
     */
    public function add_admin_menu() {
        add_menu_page(
            __('Printful Integration', 'printful-integration'),
            __('Printful Integration', 'printful-integration'),
            'manage_options',
            $this->page_slug,
            array($this, 'render_settings_page'),
            'dashicons-store',
            30
        );
        
        add_submenu_page(
            $this->page_slug,
            __('Settings', 'printful-integration'),
            __('Settings', 'printful-integration'),
            'manage_options',
            $this->page_slug,
            array($this, 'render_settings_page')
        );
        
        add_submenu_page(
            $this->page_slug,
            __('Product Sync', 'printful-integration'),
            __('Product Sync', 'printful-integration'),
            'manage_options',
            'printful-product-sync',
            array($this, 'render_product_sync_page')
        );
        
        add_submenu_page(
            $this->page_slug,
            __('Order Management', 'printful-integration'),
            __('Order Management', 'printful-integration'),
            'manage_options',
            'printful-order-management',
            array($this, 'render_order_management_page')
        );
        
        add_submenu_page(
            $this->page_slug,
            __('Logs', 'printful-integration'),
            __('Logs', 'printful-integration'),
            'manage_options',
            'printful-logs',
            array($this, 'render_logs_page')
        );
    }
    
    /**
     * Initialize settings
     */
    public function init_settings() {
        // Register individual settings with sanitization
        register_setting('printful_integration_settings', 'printful_integration_printful_api_key', array(
            'sanitize_callback' => 'sanitize_text_field'
        ));
        register_setting('printful_integration_settings', 'printful_integration_printful_store_id', array(
            'sanitize_callback' => 'sanitize_text_field'
        ));
        register_setting('printful_integration_settings', 'printful_integration_hello_custom_webhook_url', array(
            'sanitize_callback' => 'esc_url_raw'
        ));
        register_setting('printful_integration_settings', 'printful_integration_auto_sync_products', array(
            'sanitize_callback' => array($this, 'sanitize_checkbox')
        ));
        register_setting('printful_integration_settings', 'printful_integration_auto_fulfill_orders', array(
            'sanitize_callback' => array($this, 'sanitize_checkbox')
        ));
        register_setting('printful_integration_settings', 'printful_integration_auto_update_order_status', array(
            'sanitize_callback' => array($this, 'sanitize_checkbox')
        ));
        register_setting('printful_integration_settings', 'printful_integration_debug_mode', array(
            'sanitize_callback' => array($this, 'sanitize_checkbox')
        ));
        
        // API Settings Section
        add_settings_section(
            'printful_api_settings',
            __('Printful API Settings', 'printful-integration'),
            array($this, 'render_api_settings_section'),
            $this->page_slug
        );
        
        add_settings_field(
            'printful_api_key',
            __('Printful API Key', 'printful-integration'),
            array($this, 'render_api_key_field'),
            $this->page_slug,
            'printful_api_settings'
        );
        
        add_settings_field(
            'printful_store_id',
            __('Printful Store ID', 'printful-integration'),
            array($this, 'render_store_id_field'),
            $this->page_slug,
            'printful_api_settings'
        );
        
        // Hello Custom Settings Section
        add_settings_section(
            'hello_custom_settings',
            __('Hello Custom Integration', 'printful-integration'),
            array($this, 'render_hello_custom_settings_section'),
            $this->page_slug
        );
        
        add_settings_field(
            'hello_custom_webhook_url',
            __('Hello Custom Webhook URL', 'printful-integration'),
            array($this, 'render_hello_custom_webhook_field'),
            $this->page_slug,
            'hello_custom_settings'
        );
        
        // Automation Settings Section
        add_settings_section(
            'automation_settings',
            __('Automation Settings', 'printful-integration'),
            array($this, 'render_automation_settings_section'),
            $this->page_slug
        );
        
        add_settings_field(
            'auto_sync_products',
            __('Auto Sync Products', 'printful-integration'),
            array($this, 'render_auto_sync_field'),
            $this->page_slug,
            'automation_settings'
        );
        
        add_settings_field(
            'auto_fulfill_orders',
            __('Auto Fulfill Orders', 'printful-integration'),
            array($this, 'render_auto_fulfill_field'),
            $this->page_slug,
            'automation_settings'
        );
        
        add_settings_field(
            'auto_update_order_status',
            __('Auto Update Order Status', 'printful-integration'),
            array($this, 'render_auto_update_status_field'),
            $this->page_slug,
            'automation_settings'
        );
        
        // Debug Settings Section
        add_settings_section(
            'debug_settings',
            __('Debug Settings', 'printful-integration'),
            array($this, 'render_debug_settings_section'),
            $this->page_slug
        );
        
        add_settings_field(
            'debug_mode',
            __('Debug Mode', 'printful-integration'),
            array($this, 'render_debug_mode_field'),
            $this->page_slug,
            'debug_settings'
        );
    }
    
    /**
     * Enqueue admin scripts
     */
    public function enqueue_admin_scripts($hook) {
        if (strpos($hook, 'printful-integration') === false) {
            return;
        }
        
        wp_enqueue_script(
            'printful-admin',
            PRINTFUL_INTEGRATION_PLUGIN_URL . 'assets/js/admin.js',
            array('jquery'),
            PRINTFUL_INTEGRATION_VERSION,
            true
        );
        
        wp_enqueue_style(
            'printful-admin',
            PRINTFUL_INTEGRATION_PLUGIN_URL . 'assets/css/admin.css',
            array(),
            PRINTFUL_INTEGRATION_VERSION
        );
        
        wp_localize_script('printful-admin', 'printful_admin', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('printful_admin_nonce'),
            'strings' => array(
                'testing_connection' => __('Testing connection...', 'printful-integration'),
                'connection_successful' => __('Connection successful!', 'printful-integration'),
                'connection_failed' => __('Connection failed:', 'printful-integration'),
                'setting_up_webhooks' => __('Setting up webhooks...', 'printful-integration'),
                'webhooks_setup_successful' => __('Webhooks setup successful!', 'printful-integration'),
                'webhooks_setup_failed' => __('Webhooks setup failed:', 'printful-integration')
            )
        ));
    }
    
    /**
     * Render settings page
     */
    public function render_settings_page() {
        ?>
        <div class="wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
            
            <div class="printful-admin-header">
                <div class="printful-status-cards">
                    <div class="status-card">
                        <h3><?php _e('API Connection', 'printful-integration'); ?></h3>
                        <div class="status-indicator" id="api-status">
                            <?php 
                            $connection_status = get_option('printful_integration_connection_status', 'unknown');
                            $status_class = $connection_status === 'connected' ? 'success' : ($connection_status === 'failed' ? 'error' : 'unknown');
                            $status_text = $connection_status === 'connected' ? __('Connected', 'printful-integration') : 
                                          ($connection_status === 'failed' ? __('Failed', 'printful-integration') : __('Unknown', 'printful-integration'));
                            ?>
                            <span class="status-dot <?php echo esc_attr($status_class); ?>"></span>
                            <span class="status-text"><?php echo esc_html($status_text); ?></span>
                        </div>
                        <button type="button" class="button" id="test-connection">
                            <?php _e('Test Connection', 'printful-integration'); ?>
                        </button>
                    </div>
                    
                    <div class="status-card">
                        <h3><?php _e('Webhooks', 'printful-integration'); ?></h3>
                        <div class="status-indicator" id="webhook-status">
                            <span class="status-dot unknown"></span>
                            <span class="status-text"><?php _e('Not configured', 'printful-integration'); ?></span>
                        </div>
                        <button type="button" class="button" id="setup-webhooks">
                            <?php _e('Setup Webhooks', 'printful-integration'); ?>
                        </button>
                    </div>
                </div>
            </div>
            
            <form method="post" action="options.php">
                <?php
                settings_fields('printful_integration_settings');
                do_settings_sections($this->page_slug);
                submit_button();
                ?>
            </form>
        </div>
        <?php
    }
    
    /**
     * Render product sync page
     */
    public function render_product_sync_page() {
        ?>
        <div class="wrap">
            <h1><?php _e('Product Sync', 'printful-integration'); ?></h1>
            
            <div class="printful-sync-actions">
                <button type="button" class="button button-primary" id="import-printful-products">
                    <?php _e('Import Products from Printful', 'printful-integration'); ?>
                </button>
                <button type="button" class="button" id="sync-all-products">
                    <?php _e('Sync All Products to Printful', 'printful-integration'); ?>
                </button>
            </div>
            
            <div class="printful-sync-status" id="sync-status" style="display: none;">
                <div class="sync-progress">
                    <div class="progress-bar">
                        <div class="progress-fill" style="width: 0%;"></div>
                    </div>
                    <div class="progress-text">0%</div>
                </div>
                <div class="sync-log"></div>
            </div>
            
            <?php $this->render_product_sync_table(); ?>
        </div>
        <?php
    }
    
    /**
     * Render order management page
     */
    public function render_order_management_page() {
        ?>
        <div class="wrap">
            <h1><?php _e('Order Management', 'printful-integration'); ?></h1>
            
            <?php $this->render_order_management_table(); ?>
        </div>
        <?php
    }
    
    /**
     * Render logs page
     */
    public function render_logs_page() {
        ?>
        <div class="wrap">
            <h1><?php _e('Logs', 'printful-integration'); ?></h1>
            
            <div class="tablenav top">
                <div class="alignleft actions">
                    <select name="log_type" id="log-type-filter">
                        <option value=""><?php _e('All log types', 'printful-integration'); ?></option>
                        <option value="sync"><?php _e('Sync logs', 'printful-integration'); ?></option>
                        <option value="webhook"><?php _e('Webhook logs', 'printful-integration'); ?></option>
                    </select>
                    <button type="button" class="button" id="filter-logs">
                        <?php _e('Filter', 'printful-integration'); ?>
                    </button>
                </div>
                <div class="alignright actions">
                    <button type="button" class="button" id="clear-logs">
                        <?php _e('Clear Logs', 'printful-integration'); ?>
                    </button>
                </div>
            </div>
            
            <?php $this->render_logs_table(); ?>
        </div>
        <?php
    }
    
    /**
     * Render API settings section
     */
    public function render_api_settings_section() {
        echo '<p>' . __('Configure your Printful OAuth 2.0 API credentials. Create a new OAuth 2.0 token at <a href="https://developers.printful.com/" target="_blank">https://developers.printful.com/</a>', 'printful-integration') . '</p>';
        echo '<p><strong>' . __('Note:', 'printful-integration') . '</strong> ' . __('Basic API authentication is no longer supported. You must use OAuth 2.0 tokens.', 'printful-integration') . '</p>';
    }
    
    /**
     * Render API key field
     */
    public function render_api_key_field() {
        $value = get_option('printful_integration_printful_api_key', '');
        echo '<input type="password" name="printful_integration_printful_api_key" value="' . esc_attr($value) . '" class="regular-text" />';
        echo '<p class="description">' . __('Your Printful OAuth 2.0 token from the Developer Portal (not the old API key)', 'printful-integration') . '</p>';
    }
    
    /**
     * Render store ID field
     */
    public function render_store_id_field() {
        $value = get_option('printful_integration_printful_store_id', '');
        echo '<input type="text" name="printful_integration_printful_store_id" value="' . esc_attr($value) . '" class="regular-text" />';
        echo '<p class="description">' . __('Your Printful store ID (optional for account-level tokens)', 'printful-integration') . '</p>';
    }
    
    /**
     * Render Hello Custom settings section
     */
    public function render_hello_custom_settings_section() {
        echo '<p>' . __('Configure Hello Custom integration for automated personalization.', 'printful-integration') . '</p>';
    }
    
    /**
     * Render Hello Custom webhook field
     */
    public function render_hello_custom_webhook_field() {
        $value = get_option('printful_integration_hello_custom_webhook_url', '');
        echo '<input type="url" name="printful_integration_hello_custom_webhook_url" value="' . esc_attr($value) . '" class="regular-text" />';
        echo '<p class="description">' . __('Hello Custom webhook URL for receiving personalization updates', 'printful-integration') . '</p>';
        
        $hello_custom = new Hello_Custom_Integration();
        echo '<p class="description">' . sprintf(__('Your webhook endpoint: %s', 'printful-integration'), '<code>' . $hello_custom->get_webhook_url() . '</code>') . '</p>';
    }
    
    /**
     * Render automation settings section
     */
    public function render_automation_settings_section() {
        echo '<p>' . __('Configure automation settings for seamless integration.', 'printful-integration') . '</p>';
    }
    
    /**
     * Render auto sync field
     */
    public function render_auto_sync_field() {
        $value = get_option('printful_integration_auto_sync_products', 'no');
        echo '<label><input type="checkbox" name="printful_integration_auto_sync_products" value="yes" ' . checked($value, 'yes', false) . ' /> ';
        echo __('Automatically sync products to Printful when created or updated', 'printful-integration') . '</label>';
    }
    
    /**
     * Render auto fulfill field
     */
    public function render_auto_fulfill_field() {
        $value = get_option('printful_integration_auto_fulfill_orders', 'no');
        echo '<label><input type="checkbox" name="printful_integration_auto_fulfill_orders" value="yes" ' . checked($value, 'yes', false) . ' /> ';
        echo __('Automatically create Printful orders when WooCommerce orders are placed', 'printful-integration') . '</label>';
    }
    
    /**
     * Render auto update status field
     */
    public function render_auto_update_status_field() {
        $value = get_option('printful_integration_auto_update_order_status', 'no');
        echo '<label><input type="checkbox" name="printful_integration_auto_update_order_status" value="yes" ' . checked($value, 'yes', false) . ' /> ';
        echo __('Automatically update WooCommerce order status when Printful orders are shipped', 'printful-integration') . '</label>';
    }
    
    /**
     * Render debug settings section
     */
    public function render_debug_settings_section() {
        echo '<p>' . __('Enable debug mode to log API requests and responses for troubleshooting.', 'printful-integration') . '</p>';
    }
    
    /**
     * Render debug mode field
     */
    public function render_debug_mode_field() {
        $value = get_option('printful_integration_debug_mode', 'no');
        echo '<label><input type="checkbox" name="printful_integration_debug_mode" value="yes" ' . checked($value, 'yes', false) . ' /> ';
        echo __('Enable debug logging', 'printful-integration') . '</label>';
        echo '<p class="description">' . __('Debug logs will be written to the WordPress error log', 'printful-integration') . '</p>';
    }
    
    
    /**
     * Sanitize checkbox value
     */
    public function sanitize_checkbox($value) {
        return $value === 'yes' ? 'yes' : 'no';
    }
    
    /**
     * AJAX handler for testing connection
     */
    public function ajax_test_connection() {
        check_ajax_referer('printful_admin_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'printful-integration'));
        }
        
        $printful_api = new Printful_API();
        $response = $printful_api->test_connection();
        
        if ($response['success']) {
            update_option('printful_integration_connection_status', 'connected');
            update_option('printful_integration_last_connection_test', current_time('timestamp'));
            wp_send_json_success(__('Connection successful!', 'printful-integration'));
        } else {
            update_option('printful_integration_connection_status', 'failed');
            update_option('printful_integration_last_connection_test', current_time('timestamp'));
            wp_send_json_error($response['error']);
        }
    }
    
    /**
     * AJAX handler for setting up webhooks
     */
    public function ajax_setup_webhooks() {
        check_ajax_referer('printful_admin_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'printful-integration'));
        }
        
        $printful_api = new Printful_API();
        
        $webhook_data = array(
            'url' => home_url('/printful-integration/webhook/'),
            'types' => array(
                'package_shipped',
                'order_updated',
                'order_failed',
                'order_canceled',
                'product_synced',
                'product_updated'
            )
        );
        
        $response = $printful_api->set_webhook_config($webhook_data);
        
        if ($response['success']) {
            wp_send_json_success(__('Webhooks setup successful!', 'printful-integration'));
        } else {
            wp_send_json_error($response['error']);
        }
    }
    
    /**
     * AJAX handler for clearing logs
     */
    public function ajax_clear_logs() {
        check_ajax_referer('printful_admin_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'printful-integration'));
        }
        
        global $wpdb;
        
        // Clear sync logs
        $wpdb->query("TRUNCATE TABLE {$wpdb->prefix}printful_sync_logs");
        
        // Clear webhook logs
        $wpdb->query("TRUNCATE TABLE {$wpdb->prefix}printful_webhook_logs");
        
        wp_send_json_success(__('Logs cleared successfully!', 'printful-integration'));
    }
    
    public function reset_connection_status() {
        delete_option('printful_integration_connection_status');
        delete_option('printful_integration_last_connection_test');
    }
    
    /**
     * Render product sync table
     */
    private function render_product_sync_table() {
        $products = get_posts(array(
            'post_type' => 'product',
            'posts_per_page' => 20,
            'meta_query' => array(
                array(
                    'key' => '_printful_sync_product_id',
                    'compare' => 'EXISTS'
                )
            )
        ));
        
        ?>
        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th><?php _e('Product', 'printful-integration'); ?></th>
                    <th><?php _e('Sync Status', 'printful-integration'); ?></th>
                    <th><?php _e('Printful ID', 'printful-integration'); ?></th>
                    <th><?php _e('Last Sync', 'printful-integration'); ?></th>
                    <th><?php _e('Actions', 'printful-integration'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($products as $product): ?>
                <tr>
                    <td>
                        <strong><a href="<?php echo get_edit_post_link($product->ID); ?>"><?php echo esc_html($product->post_title); ?></a></strong>
                    </td>
                    <td>
                        <?php
                        $status = get_post_meta($product->ID, '_printful_sync_status', true);
                        echo '<span class="sync-status ' . esc_attr($status) . '">' . esc_html($this->get_sync_status_label($status)) . '</span>';
                        ?>
                    </td>
                    <td>
                        <?php echo esc_html(get_post_meta($product->ID, '_printful_sync_product_id', true)); ?>
                    </td>
                    <td>
                        <?php echo esc_html(get_post_meta($product->ID, '_printful_last_sync', true) ?: __('Never', 'printful-integration')); ?>
                    </td>
                    <td>
                        <button type="button" class="button button-small sync-product" data-product-id="<?php echo $product->ID; ?>">
                            <?php _e('Sync', 'printful-integration'); ?>
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php
    }
    
    /**
     * Render order management table
     */
    private function render_order_management_table() {
        $orders = wc_get_orders(array(
            'limit' => 20,
            'meta_key' => '_printful_order_id',
            'meta_compare' => 'EXISTS'
        ));
        
        ?>
        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th><?php _e('Order', 'printful-integration'); ?></th>
                    <th><?php _e('Customer', 'printful-integration'); ?></th>
                    <th><?php _e('Printful Status', 'printful-integration'); ?></th>
                    <th><?php _e('Printful ID', 'printful-integration'); ?></th>
                    <th><?php _e('Tracking', 'printful-integration'); ?></th>
                    <th><?php _e('Actions', 'printful-integration'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($orders as $order): ?>
                <tr>
                    <td>
                        <strong><a href="<?php echo $order->get_edit_order_url(); ?>">#<?php echo $order->get_order_number(); ?></a></strong>
                        <br><small><?php echo $order->get_date_created()->format('Y-m-d H:i'); ?></small>
                    </td>
                    <td>
                        <?php echo esc_html($order->get_billing_first_name() . ' ' . $order->get_billing_last_name()); ?>
                    </td>
                    <td>
                        <?php
                        $status = $order->get_meta('_printful_order_status');
                        echo '<span class="printful-status ' . esc_attr($status) . '">' . esc_html($this->get_printful_status_label($status)) . '</span>';
                        ?>
                    </td>
                    <td>
                        <?php echo esc_html($order->get_meta('_printful_order_id')); ?>
                    </td>
                    <td>
                        <?php
                        $tracking = $order->get_meta('_printful_tracking_number');
                        if ($tracking) {
                            echo '<a href="' . esc_url($order->get_meta('_printful_tracking_url')) . '" target="_blank">' . esc_html($tracking) . '</a>';
                        } else {
                            echo __('N/A', 'printful-integration');
                        }
                        ?>
                    </td>
                    <td>
                        <button type="button" class="button button-small sync-order-status" data-order-id="<?php echo $order->get_id(); ?>">
                            <?php _e('Sync Status', 'printful-integration'); ?>
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php
    }
    
    /**
     * Render logs table
     */
    private function render_logs_table() {
        global $wpdb;
        
        $sync_logs = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}printful_sync_logs ORDER BY created_at DESC LIMIT 50");
        $webhook_logs = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}printful_webhook_logs ORDER BY created_at DESC LIMIT 50");
        
        ?>
        <div class="log-tabs">
            <button type="button" class="log-tab active" data-tab="sync"><?php _e('Sync Logs', 'printful-integration'); ?></button>
            <button type="button" class="log-tab" data-tab="webhook"><?php _e('Webhook Logs', 'printful-integration'); ?></button>
        </div>
        
        <div class="log-content" id="sync-logs">
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th><?php _e('Date', 'printful-integration'); ?></th>
                        <th><?php _e('Type', 'printful-integration'); ?></th>
                        <th><?php _e('Product ID', 'printful-integration'); ?></th>
                        <th><?php _e('Status', 'printful-integration'); ?></th>
                        <th><?php _e('Message', 'printful-integration'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($sync_logs as $log): ?>
                    <tr>
                        <td><?php echo esc_html($log->created_at); ?></td>
                        <td><?php echo esc_html($log->sync_type); ?></td>
                        <td><?php echo esc_html($log->product_id); ?></td>
                        <td><span class="log-status <?php echo esc_attr($log->status); ?>"><?php echo esc_html($log->status); ?></span></td>
                        <td><?php echo esc_html($log->message); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <div class="log-content" id="webhook-logs" style="display: none;">
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th><?php _e('Date', 'printful-integration'); ?></th>
                        <th><?php _e('Type', 'printful-integration'); ?></th>
                        <th><?php _e('Processed', 'printful-integration'); ?></th>
                        <th><?php _e('Payload', 'printful-integration'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($webhook_logs as $log): ?>
                    <tr>
                        <td><?php echo esc_html($log->created_at); ?></td>
                        <td><?php echo esc_html($log->webhook_type); ?></td>
                        <td><?php echo $log->processed ? __('Yes', 'printful-integration') : __('No', 'printful-integration'); ?></td>
                        <td><code><?php echo esc_html(substr($log->payload, 0, 100)) . '...'; ?></code></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
    }
    
    /**
     * Get sync status label
     */
    private function get_sync_status_label($status) {
        $labels = array(
            'not_synced' => __('Not Synced', 'printful-integration'),
            'syncing' => __('Syncing...', 'printful-integration'),
            'synced' => __('Synced', 'printful-integration'),
            'error' => __('Error', 'printful-integration')
        );
        
        return isset($labels[$status]) ? $labels[$status] : __('Unknown', 'printful-integration');
    }
    
    /**
     * Get Printful status label
     */
    private function get_printful_status_label($status) {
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
}
