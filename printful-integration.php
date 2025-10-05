<?php
/**
 * Plugin Name: Printful Integration
 * Plugin URI: https://github.com/yourusername/printful-integration
 * Description: Integrates Printful and Hello Custom services with WooCommerce for automated print-on-demand fulfillment.
 * Version: 1.0.0
 * Author: Your Name
 * Author URI: https://yourwebsite.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: printful-integration
 * Domain Path: /languages
 * Requires at least: 5.0
 * Tested up to: 6.4
 * Requires PHP: 7.4
 * Network: false
 */

if (!defined('ABSPATH')) {
    exit;
}

if (class_exists('Printful_Integration')) {
    add_action('admin_notices', function() {
        echo '<div class="notice notice-error"><p>';
        echo __('Printful Integration: Another Printful plugin is already active. Please deactivate it first.', 'printful-integration');
        echo '</p></div>';
    });
    return;
}

define('PRINTFUL_INTEGRATION_VERSION', '1.0.0');
define('PRINTFUL_INTEGRATION_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('PRINTFUL_INTEGRATION_PLUGIN_URL', plugin_dir_url(__FILE__));
define('PRINTFUL_INTEGRATION_PLUGIN_FILE', __FILE__);

class Printful_Integration_Plugin {
    
    private static $instance = null;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        $this->setup_hooks();
    }
    
    private function setup_hooks() {
        add_action('init', array($this, 'init'));
        add_action('plugins_loaded', array($this, 'load_textdomain'));
        
        register_activation_hook(__FILE__, array($this, 'activate'));
        register_deactivation_hook(__FILE__, array($this, 'deactivate'));
    }
    
    public function init() {
        $this->load_dependencies();
        
        if (is_admin()) {
            $this->init_admin();
        }
        
        $this->init_frontend();
    }
    
    private function load_dependencies() {
        require_once PRINTFUL_INTEGRATION_PLUGIN_DIR . 'includes/class-printful-api.php';
        require_once PRINTFUL_INTEGRATION_PLUGIN_DIR . 'includes/class-hello-custom-integration.php';
        require_once PRINTFUL_INTEGRATION_PLUGIN_DIR . 'includes/class-product-sync.php';
        require_once PRINTFUL_INTEGRATION_PLUGIN_DIR . 'includes/class-order-manager.php';
        
        if (is_admin()) {
            require_once PRINTFUL_INTEGRATION_PLUGIN_DIR . 'admin/class-admin-settings.php';
            require_once PRINTFUL_INTEGRATION_PLUGIN_DIR . 'admin/class-admin-dashboard.php';
        }
    }
    
    private function init_admin() {
        new Printful_Integration_Admin_Settings();
        new Printful_Integration_Admin_Dashboard();
        new Printful_Product_Sync();
        new Printful_Order_Manager();
        new Hello_Custom_Integration();
    }
    
    private function init_frontend() {
        
    }
    
    /**
     * Load plugin textdomain
     */
    public function load_textdomain() {
        load_plugin_textdomain(
            'printful-integration',
            false,
            dirname(plugin_basename(__FILE__)) . '/languages/'
        );
    }
    
    /**
     * Plugin activation
     */
    public function activate() {
        // Create database tables if needed
        $this->create_tables();
        
        // Set default options
        $this->set_default_options();
        
        // Flush rewrite rules
        flush_rewrite_rules();
    }
    
    /**
     * Plugin deactivation
     */
    public function deactivate() {
        // Clean up temporary data
        flush_rewrite_rules();
    }
    
    /**
     * Create database tables
     */
    private function create_tables() {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
        
        // Table for storing sync logs
        $table_name = $wpdb->prefix . 'printful_sync_logs';
        
        $sql = "CREATE TABLE $table_name (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            sync_type varchar(50) NOT NULL,
            product_id bigint(20),
            status varchar(20) NOT NULL,
            message text,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) $charset_collate;";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
        
        // Table for storing webhook logs
        $webhook_table = $wpdb->prefix . 'printful_webhook_logs';
        
        $webhook_sql = "CREATE TABLE $webhook_table (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            webhook_type varchar(50) NOT NULL,
            payload longtext,
            processed tinyint(1) DEFAULT 0,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) $charset_collate;";
        
        dbDelta($webhook_sql);
    }
    
    /**
     * Set default plugin options
     */
    private function set_default_options() {
        $default_options = array(
            'printful_api_key' => '',
            'printful_store_id' => '',
            'hello_custom_webhook_url' => '',
            'auto_sync_products' => 'no',
            'auto_fulfill_orders' => 'no',
            'debug_mode' => 'no'
        );
        
        foreach ($default_options as $option_name => $default_value) {
            if (get_option('printful_integration_' . $option_name) === false) {
                add_option('printful_integration_' . $option_name, $default_value);
            }
        }
    }
}

/**
 * Initialize the plugin
 */
function printful_integration_init() {
    return Printful_Integration_Plugin::get_instance();
}

// Start the plugin
printful_integration_init();
