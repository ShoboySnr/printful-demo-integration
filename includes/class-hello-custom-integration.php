<?php

if (!defined('ABSPATH')) {
    exit;
}

class Hello_Custom_Integration {
    
    public function __construct() {
        $this->init_hooks();
    }
    
    private function init_hooks() {
        add_action('init', array($this, 'add_webhook_endpoint'));
        add_action('template_redirect', array($this, 'handle_webhook'));
        
        add_action('woocommerce_product_options_general_product_data', array($this, 'add_hello_custom_fields'));
        add_action('woocommerce_process_product_meta', array($this, 'save_hello_custom_fields'));
    }
    
    /**
     * Add webhook endpoint for Hello Custom
     */
    public function add_webhook_endpoint() {
        add_rewrite_rule(
            '^printful-integration/hello-custom-webhook/?$',
            'index.php?printful_hello_custom_webhook=1',
            'top'
        );
        
        add_filter('query_vars', function($vars) {
            $vars[] = 'printful_hello_custom_webhook';
            return $vars;
        });
    }
    
    /**
     * Handle Hello Custom webhook
     */
    public function handle_webhook() {
        if (get_query_var('printful_hello_custom_webhook')) {
            $this->process_webhook();
            exit;
        }
    }
    
    /**
     * Process incoming webhook from Hello Custom
     */
    private function process_webhook() {
        // Verify webhook authenticity (implement signature verification if available)
        $raw_payload = file_get_contents('php://input');
        $payload = json_decode($raw_payload, true);
        
        if (!$payload) {
            http_response_code(400);
            echo json_encode(array('error' => 'Invalid JSON payload'));
            return;
        }
        
        // Log webhook for debugging
        $this->log_webhook($payload);
        
        // Process different webhook types
        $webhook_type = isset($payload['type']) ? $payload['type'] : 'unknown';
        
        switch ($webhook_type) {
            case 'personalization_completed':
                $this->handle_personalization_completed($payload);
                break;
            case 'order_processed':
                $this->handle_order_processed($payload);
                break;
            case 'design_approved':
                $this->handle_design_approved($payload);
                break;
            default:
                $this->handle_generic_webhook($payload);
                break;
        }
        
        // Send success response
        http_response_code(200);
        echo json_encode(array('status' => 'success', 'message' => 'Webhook processed'));
    }
    
    /**
     * Handle personalization completed webhook
     */
    private function handle_personalization_completed($payload) {
        $order_id = isset($payload['order_id']) ? $payload['order_id'] : null;
        $personalized_file_url = isset($payload['personalized_file_url']) ? $payload['personalized_file_url'] : null;
        
        if ($order_id && $personalized_file_url) {
            // Update WooCommerce order with personalized file
            $order = wc_get_order($order_id);
            if ($order) {
                $order->add_order_note(
                    sprintf(__('Hello Custom personalization completed. File: %s', 'printful-integration'), $personalized_file_url)
                );
                
                // Store personalized file URL as order meta
                $order->update_meta_data('_hello_custom_personalized_file', $personalized_file_url);
                $order->save();
                
                // Trigger Printful order creation if auto-fulfill is enabled
                if (get_option('printful_integration_auto_fulfill_orders') === 'yes') {
                    $this->trigger_printful_order($order, $personalized_file_url);
                }
            }
        }
    }
    
    /**
     * Handle order processed webhook
     */
    private function handle_order_processed($payload) {
        $order_id = isset($payload['order_id']) ? $payload['order_id'] : null;
        $status = isset($payload['status']) ? $payload['status'] : null;
        
        if ($order_id) {
            $order = wc_get_order($order_id);
            if ($order) {
                $order->add_order_note(
                    sprintf(__('Hello Custom order processed with status: %s', 'printful-integration'), $status)
                );
                $order->save();
            }
        }
    }
    
    /**
     * Handle design approved webhook
     */
    private function handle_design_approved($payload) {
        $design_id = isset($payload['design_id']) ? $payload['design_id'] : null;
        $approved_file_url = isset($payload['approved_file_url']) ? $payload['approved_file_url'] : null;
        
        if ($design_id && $approved_file_url) {
            // Store approved design for future use
            update_option('hello_custom_approved_design_' . $design_id, $approved_file_url);
        }
    }
    
    /**
     * Handle generic webhook
     */
    private function handle_generic_webhook($payload) {
        // Store generic webhook data for manual processing
        $this->store_webhook_log($payload);
    }
    
    /**
     * Trigger Printful order creation
     */
    private function trigger_printful_order($order, $personalized_file_url) {
        $printful_api = new Printful_API();
        
        // Prepare order data for Printful
        $order_data = $this->prepare_printful_order_data($order, $personalized_file_url);
        
        // Create order in Printful
        $result = $printful_api->create_order($order_data);
        
        if ($result['success']) {
            $printful_order_id = $result['data']['result']['id'];
            $order->update_meta_data('_printful_order_id', $printful_order_id);
            $order->add_order_note(
                sprintf(__('Printful order created: %s', 'printful-integration'), $printful_order_id)
            );
            $order->save();
        } else {
            $order->add_order_note(
                sprintf(__('Failed to create Printful order: %s', 'printful-integration'), $result['error'])
            );
        }
    }
    
    /**
     * Prepare order data for Printful API
     */
    private function prepare_printful_order_data($order, $personalized_file_url) {
        $order_data = array(
            'external_id' => $order->get_id(),
            'recipient' => array(
                'name' => $order->get_billing_first_name() . ' ' . $order->get_billing_last_name(),
                'company' => $order->get_billing_company(),
                'address1' => $order->get_billing_address_1(),
                'address2' => $order->get_billing_address_2(),
                'city' => $order->get_billing_city(),
                'state_code' => $order->get_billing_state(),
                'country_code' => $order->get_billing_country(),
                'zip' => $order->get_billing_postcode(),
                'phone' => $order->get_billing_phone(),
                'email' => $order->get_billing_email()
            ),
            'items' => array()
        );
        
        // Add order items
        foreach ($order->get_items() as $item) {
            $product = $item->get_product();
            $sync_variant_id = get_post_meta($product->get_id(), '_printful_sync_variant_id', true);
            
            if ($sync_variant_id) {
                $order_item = array(
                    'sync_variant_id' => $sync_variant_id,
                    'quantity' => $item->get_quantity(),
                    'retail_price' => $item->get_total() / $item->get_quantity()
                );
                
                // Add personalized file if available
                if ($personalized_file_url) {
                    $order_item['files'] = array(
                        array(
                            'url' => $personalized_file_url
                        )
                    );
                }
                
                $order_data['items'][] = $order_item;
            }
        }
        
        return $order_data;
    }
    
    /**
     * Add Hello Custom fields to product admin
     */
    public function add_hello_custom_fields() {
        global $post;
        
        echo '<div class="options_group">';
        
        woocommerce_wp_checkbox(array(
            'id' => '_hello_custom_enabled',
            'label' => __('Enable Hello Custom', 'printful-integration'),
            'description' => __('Enable Hello Custom personalization for this product', 'printful-integration')
        ));
        
        woocommerce_wp_text_input(array(
            'id' => '_hello_custom_template_id',
            'label' => __('Hello Custom Template ID', 'printful-integration'),
            'description' => __('Enter the Hello Custom template ID for this product', 'printful-integration'),
            'type' => 'text'
        ));
        
        woocommerce_wp_textarea_input(array(
            'id' => '_hello_custom_personalization_fields',
            'label' => __('Personalization Fields', 'printful-integration'),
            'description' => __('Enter personalization fields (JSON format)', 'printful-integration'),
            'rows' => 4
        ));
        
        echo '</div>';
    }
    
    /**
     * Save Hello Custom fields
     */
    public function save_hello_custom_fields($post_id) {
        $hello_custom_enabled = isset($_POST['_hello_custom_enabled']) ? 'yes' : 'no';
        update_post_meta($post_id, '_hello_custom_enabled', $hello_custom_enabled);
        
        if (isset($_POST['_hello_custom_template_id'])) {
            update_post_meta($post_id, '_hello_custom_template_id', sanitize_text_field($_POST['_hello_custom_template_id']));
        }
        
        if (isset($_POST['_hello_custom_personalization_fields'])) {
            update_post_meta($post_id, '_hello_custom_personalization_fields', sanitize_textarea_field($_POST['_hello_custom_personalization_fields']));
        }
    }
    
    /**
     * Get webhook URL for Hello Custom configuration
     */
    public function get_webhook_url() {
        return home_url('/printful-integration/hello-custom-webhook/');
    }
    
    /**
     * Send personalization request to Hello Custom
     * This would be used if Hello Custom provides an API endpoint
     */
    public function send_personalization_request($order_id, $personalization_data) {
        // This is a placeholder for when Hello Custom provides API access
        // For now, this would need to be handled through their web interface
        
        $webhook_url = get_option('printful_integration_hello_custom_webhook_url', '');
        
        if (empty($webhook_url)) {
            return array(
                'success' => false,
                'error' => 'Hello Custom webhook URL not configured'
            );
        }
        
        $data = array(
            'order_id' => $order_id,
            'personalization_data' => $personalization_data,
            'callback_url' => $this->get_webhook_url()
        );
        
        $response = wp_remote_post($webhook_url, array(
            'body' => json_encode($data),
            'headers' => array(
                'Content-Type' => 'application/json'
            ),
            'timeout' => 30
        ));
        
        if (is_wp_error($response)) {
            return array(
                'success' => false,
                'error' => $response->get_error_message()
            );
        }
        
        return array(
            'success' => true,
            'response' => wp_remote_retrieve_body($response)
        );
    }
    
    /**
     * Log webhook for debugging
     */
    private function log_webhook($payload) {
        if (get_option('printful_integration_debug_mode') === 'yes') {
            error_log('Hello Custom Webhook: ' . json_encode($payload));
        }
    }
    
    /**
     * Store webhook log in database
     */
    private function store_webhook_log($payload) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'printful_webhook_logs';
        
        $wpdb->insert(
            $table_name,
            array(
                'webhook_type' => 'hello_custom',
                'payload' => json_encode($payload),
                'processed' => 0,
                'created_at' => current_time('mysql')
            ),
            array('%s', '%s', '%d', '%s')
        );
    }
}
