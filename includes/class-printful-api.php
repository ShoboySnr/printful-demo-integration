<?php

if (!defined('ABSPATH')) {
    exit;
}

class Printful_API {
    
    private $api_base_url = 'https://api.printful.com/';
    private $api_key;
    private $store_id;
    
    public function __construct() {
        $this->api_key = get_option('printful_integration_printful_api_key', '');
        $this->store_id = get_option('printful_integration_printful_store_id', '');
    }
    
    private function make_request($endpoint, $method = 'GET', $data = null) {
        $url = $this->api_base_url . ltrim($endpoint, '/');
        
        $headers = array(
            'Authorization' => 'Bearer ' . $this->api_key,
            'Content-Type' => 'application/json',
            'User-Agent' => 'WordPress Printful Integration Plugin/' . PRINTFUL_INTEGRATION_VERSION
        );
        
        // Add store ID header if available
        if (!empty($this->store_id)) {
            $headers['X-PF-Store-Id'] = $this->store_id;
        }
        
        $args = array(
            'method' => $method,
            'headers' => $headers,
            'timeout' => 30,
        );
        
        if ($data && in_array($method, array('POST', 'PUT', 'PATCH'))) {
            $args['body'] = json_encode($data);
        }
        
        $response = wp_remote_request($url, $args);
        
        if (is_wp_error($response)) {
            return array(
                'success' => false,
                'error' => $response->get_error_message()
            );
        }
        
        $response_code = wp_remote_retrieve_response_code($response);
        $response_body = wp_remote_retrieve_body($response);
        $decoded_body = json_decode($response_body, true);
        
        if ($response_code >= 200 && $response_code < 300) {
            return array(
                'success' => true,
                'data' => $decoded_body
            );
        } else {
            return array(
                'success' => false,
                'error' => isset($decoded_body['error']) ? $decoded_body['error'] : 'API request failed',
                'response_code' => $response_code
            );
        }
    }
    
    public function test_connection() {
        return $this->make_request('oauth/scopes');
    }
    
    public function is_configured() {
        return !empty($this->api_key);
    }
    
    public function has_store_id() {
        return !empty($this->store_id);
    }
    
    public function get_store_info() {
        return $this->make_request('store');
    }
    
    public function get_catalog_products($params = array()) {
        $query_string = !empty($params) ? '?' . http_build_query($params) : '';
        return $this->make_request('products' . $query_string);
    }
    
    public function get_catalog_product($product_id) {
        return $this->make_request('products/' . $product_id);
    }
    
    public function get_product_variants($product_id) {
        return $this->make_request('products/' . $product_id . '/variants');
    }
    
    public function get_sync_products($params = array()) {
        if (empty($this->store_id)) {
            return array(
                'success' => false,
                'error' => 'Store ID is required for sync operations. Please configure your Printful Store ID in the plugin settings.'
            );
        }
        
        $query_string = !empty($params) ? '?' . http_build_query($params) : '';
        return $this->make_request('stores/' . $this->store_id . '/sync/products' . $query_string);
    }
    
    public function create_sync_product($product_data) {
        if (empty($this->store_id)) {
            return array(
                'success' => false,
                'error' => 'Store ID is required for sync operations. Please configure your Printful Store ID in the plugin settings.'
            );
        }
        
        return $this->make_request('stores/' . $this->store_id . '/sync/products', 'POST', $product_data);
    }
    
    public function get_sync_product($sync_product_id) {
        if (!empty($this->store_id)) {
            return $this->make_request('stores/' . $this->store_id . '/sync/products/' . $sync_product_id);
        } else {
            return $this->make_request('sync/products/' . $sync_product_id);
        }
    }
    
    public function update_sync_product($sync_product_id, $product_data) {
        if (!empty($this->store_id)) {
            return $this->make_request('stores/' . $this->store_id . '/sync/products/' . $sync_product_id, 'PUT', $product_data);
        } else {
            return $this->make_request('sync/products/' . $sync_product_id, 'PUT', $product_data);
        }
    }
    
    public function delete_sync_product($sync_product_id) {
        if (!empty($this->store_id)) {
            return $this->make_request('stores/' . $this->store_id . '/sync/products/' . $sync_product_id, 'DELETE');
        } else {
            return $this->make_request('sync/products/' . $sync_product_id, 'DELETE');
        }
    }
    
    /**
     * Create sync variant
     */
    public function create_sync_variant($sync_product_id, $variant_data) {
        return $this->make_request('sync/products/' . $sync_product_id . '/variants', 'POST', $variant_data);
    }
    
    /**
     * Get sync variant
     */
    public function get_sync_variant($sync_variant_id) {
        return $this->make_request('sync/variant/' . $sync_variant_id);
    }
    
    /**
     * Update sync variant
     */
    public function update_sync_variant($sync_variant_id, $variant_data) {
        return $this->make_request('sync/variant/' . $sync_variant_id, 'PUT', $variant_data);
    }
    
    /**
     * Delete sync variant
     */
    public function delete_sync_variant($sync_variant_id) {
        return $this->make_request('sync/variant/' . $sync_variant_id, 'DELETE');
    }
    
    /**
     * Get orders
     */
    public function get_orders($params = array()) {
        $query_string = !empty($params) ? '?' . http_build_query($params) : '';
        return $this->make_request('orders' . $query_string);
    }
    
    /**
     * Create order
     */
    public function create_order($order_data) {
        return $this->make_request('orders', 'POST', $order_data);
    }
    
    /**
     * Get order
     */
    public function get_order($order_id) {
        return $this->make_request('orders/' . $order_id);
    }
    
    /**
     * Update order
     */
    public function update_order($order_id, $order_data) {
        return $this->make_request('orders/' . $order_id, 'PUT', $order_data);
    }
    
    /**
     * Cancel order
     */
    public function cancel_order($order_id) {
        return $this->make_request('orders/' . $order_id, 'DELETE');
    }
    
    /**
     * Confirm order for fulfillment
     */
    public function confirm_order($order_id) {
        return $this->make_request('orders/' . $order_id . '/confirm', 'POST');
    }
    
    /**
     * Estimate order costs
     */
    public function estimate_order_costs($order_data) {
        return $this->make_request('orders/estimate-costs', 'POST', $order_data);
    }
    
    /**
     * Upload file to library
     */
    public function upload_file($file_data) {
        return $this->make_request('files', 'POST', $file_data);
    }
    
    /**
     * Get file from library
     */
    public function get_file($file_id) {
        return $this->make_request('files/' . $file_id);
    }
    
    /**
     * Calculate shipping rates
     */
    public function calculate_shipping_rates($shipping_data) {
        return $this->make_request('shipping/rates', 'POST', $shipping_data);
    }
    
    /**
     * Get webhook configuration
     */
    public function get_webhook_config() {
        return $this->make_request('webhooks');
    }
    
    /**
     * Set webhook configuration
     */
    public function set_webhook_config($webhook_data) {
        return $this->make_request('webhooks', 'POST', $webhook_data);
    }
    
    /**
     * Disable webhooks
     */
    public function disable_webhooks() {
        return $this->make_request('webhooks', 'DELETE');
    }
    
    /**
     * Get countries list
     */
    public function get_countries() {
        return $this->make_request('countries');
    }
    
    /**
     * Generate mockup
     */
    public function generate_mockup($mockup_data) {
        return $this->make_request('mockup-generator/create-task', 'POST', $mockup_data);
    }
    
    /**
     * Get mockup task result
     */
    public function get_mockup_task($task_key) {
        return $this->make_request('mockup-generator/task', 'GET', array('task_key' => $task_key));
    }
    
    /**
     * Log API request for debugging
     */
    private function log_request($endpoint, $method, $data, $response) {
        if (get_option('printful_integration_debug_mode') === 'yes') {
            error_log(sprintf(
                'Printful API Request: %s %s | Data: %s | Response: %s',
                $method,
                $endpoint,
                json_encode($data),
                json_encode($response)
            ));
        }
    }
}
