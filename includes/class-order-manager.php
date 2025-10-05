<?php

if (!defined('ABSPATH')) {
    exit;
}

class Printful_Order_Manager {
    
    private $printful_api;
    
    public function __construct() {
        $this->printful_api = new Printful_API();
        $this->init_hooks();
    }
    
    private function init_hooks() {
        add_action('woocommerce_order_status_processing', array($this, 'handle_order_processing'));
        add_action('woocommerce_order_status_completed', array($this, 'handle_order_completed'));
        add_action('woocommerce_order_status_cancelled', array($this, 'handle_order_cancelled'));
        
        add_action('woocommerce_order_actions', array($this, 'add_order_actions'));
        add_action('woocommerce_order_action_printful_create_order', array($this, 'create_printful_order'));
        add_action('woocommerce_order_action_printful_sync_status', array($this, 'sync_printful_order_status'));
        
        add_action('add_meta_boxes', array($this, 'add_order_meta_box'));
        
        add_action('wp_ajax_printful_estimate_costs', array($this, 'ajax_estimate_costs'));
        add_action('wp_ajax_printful_confirm_order', array($this, 'ajax_confirm_order'));
        add_action('wp_ajax_printful_sync_order_status', array($this, 'ajax_sync_order_status'));
        
        add_action('init', array($this, 'add_webhook_endpoint'));
        add_action('template_redirect', array($this, 'handle_printful_webhook'));
    }
    
    /**
     * Handle order processing status
     */
    public function handle_order_processing($order_id) {
        if (get_option('printful_integration_auto_fulfill_orders') === 'yes') {
            $this->create_printful_order_from_wc($order_id);
        }
    }
    
    /**
     * Handle order completed status
     */
    public function handle_order_completed($order_id) {
        $printful_order_id = get_post_meta($order_id, '_printful_order_id', true);
        
        if ($printful_order_id) {
            // Confirm order for fulfillment
            $this->confirm_printful_order($printful_order_id, $order_id);
        }
    }
    
    /**
     * Handle order cancelled status
     */
    public function handle_order_cancelled($order_id) {
        $printful_order_id = get_post_meta($order_id, '_printful_order_id', true);
        
        if ($printful_order_id) {
            $response = $this->printful_api->cancel_order($printful_order_id);
            
            $order = wc_get_order($order_id);
            if ($response['success']) {
                $order->add_order_note(__('Printful order cancelled successfully', 'printful-integration'));
            } else {
                $order->add_order_note(
                    sprintf(__('Failed to cancel Printful order: %s', 'printful-integration'), $response['error'])
                );
            }
        }
    }
    
    /**
     * Add custom order actions
     */
    public function add_order_actions($actions) {
        $actions['printful_create_order'] = __('Create Printful Order', 'printful-integration');
        $actions['printful_sync_status'] = __('Sync Printful Order Status', 'printful-integration');
        return $actions;
    }
    
    /**
     * Create Printful order action
     */
    public function create_printful_order($order) {
        $this->create_printful_order_from_wc($order->get_id());
    }
    
    /**
     * Sync Printful order status action
     */
    public function sync_printful_order_status($order) {
        $this->sync_order_status($order->get_id());
    }
    
    /**
     * Add order meta box
     */
    public function add_order_meta_box() {
        add_meta_box(
            'printful-order-details',
            __('Printful Order Details', 'printful-integration'),
            array($this, 'render_order_meta_box'),
            'shop_order',
            'side',
            'default'
        );
    }
    
    /**
     * Render order meta box
     */
    public function render_order_meta_box($post) {
        $order = wc_get_order($post->ID);
        $printful_order_id = get_post_meta($post->ID, '_printful_order_id', true);
        $printful_status = get_post_meta($post->ID, '_printful_order_status', true);
        $printful_tracking = get_post_meta($post->ID, '_printful_tracking_number', true);
        
        ?>
        <div class="printful-order-details">
            <?php if ($printful_order_id): ?>
                <p><strong><?php _e('Printful Order ID:', 'printful-integration'); ?></strong><br>
                <?php echo esc_html($printful_order_id); ?></p>
                
                <p><strong><?php _e('Printful Status:', 'printful-integration'); ?></strong><br>
                <span class="printful-status <?php echo esc_attr($printful_status); ?>">
                    <?php echo esc_html($this->get_status_label($printful_status)); ?>
                </span></p>
                
                <?php if ($printful_tracking): ?>
                <p><strong><?php _e('Tracking Number:', 'printful-integration'); ?></strong><br>
                <?php echo esc_html($printful_tracking); ?></p>
                <?php endif; ?>
                
                <p>
                    <button type="button" class="button" id="printful-sync-status" data-order-id="<?php echo $post->ID; ?>">
                        <?php _e('Sync Status', 'printful-integration'); ?>
                    </button>
                    <button type="button" class="button" id="printful-estimate-costs" data-order-id="<?php echo $post->ID; ?>">
                        <?php _e('Estimate Costs', 'printful-integration'); ?>
                    </button>
                </p>
                
                <?php if ($printful_status === 'draft'): ?>
                <p>
                    <button type="button" class="button button-primary" id="printful-confirm-order" data-order-id="<?php echo $post->ID; ?>">
                        <?php _e('Confirm for Fulfillment', 'printful-integration'); ?>
                    </button>
                </p>
                <?php endif; ?>
                
            <?php else: ?>
                <p><?php _e('No Printful order created yet.', 'printful-integration'); ?></p>
                <p>
                    <button type="button" class="button button-primary" id="printful-create-order" data-order-id="<?php echo $post->ID; ?>">
                        <?php _e('Create Printful Order', 'printful-integration'); ?>
                    </button>
                </p>
            <?php endif; ?>
        </div>
        
        <script type="text/javascript">
        jQuery(document).ready(function($) {
            $('#printful-create-order').click(function() {
                var button = $(this);
                var orderId = button.data('order-id');
                
                button.prop('disabled', true).text('<?php echo esc_js(__('Creating...', 'printful-integration')); ?>');
                
                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'printful_create_order',
                        order_id: orderId,
                        nonce: '<?php echo wp_create_nonce('printful_order_nonce'); ?>'
                    },
                    success: function(response) {
                        if (response.success) {
                            location.reload();
                        } else {
                            alert('<?php echo esc_js(__('Failed to create order:', 'printful-integration')); ?> ' + response.data);
                        }
                    },
                    complete: function() {
                        button.prop('disabled', false).text('<?php echo esc_js(__('Create Printful Order', 'printful-integration')); ?>');
                    }
                });
            });
            
            $('#printful-sync-status').click(function() {
                var button = $(this);
                var orderId = button.data('order-id');
                
                button.prop('disabled', true).text('<?php echo esc_js(__('Syncing...', 'printful-integration')); ?>');
                
                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'printful_sync_status',
                        order_id: orderId,
                        nonce: '<?php echo wp_create_nonce('printful_order_nonce'); ?>'
                    },
                    success: function(response) {
                        if (response.success) {
                            location.reload();
                        } else {
                            alert('<?php echo esc_js(__('Failed to sync status:', 'printful-integration')); ?> ' + response.data);
                        }
                    },
                    complete: function() {
                        button.prop('disabled', false).text('<?php echo esc_js(__('Sync Status', 'printful-integration')); ?>');
                    }
                });
            });
            
            $('#printful-estimate-costs').click(function() {
                var button = $(this);
                var orderId = button.data('order-id');
                
                button.prop('disabled', true);
                
                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'printful_estimate_costs',
                        order_id: orderId,
                        nonce: '<?php echo wp_create_nonce('printful_order_nonce'); ?>'
                    },
                    success: function(response) {
                        if (response.success) {
                            alert('<?php echo esc_js(__('Estimated costs:', 'printful-integration')); ?> ' + response.data);
                        } else {
                            alert('<?php echo esc_js(__('Failed to estimate costs:', 'printful-integration')); ?> ' + response.data);
                        }
                    },
                    complete: function() {
                        button.prop('disabled', false);
                    }
                });
            });
            
            $('#printful-confirm-order').click(function() {
                var button = $(this);
                var orderId = button.data('order-id');
                
                if (!confirm('<?php echo esc_js(__('Are you sure you want to confirm this order for fulfillment?', 'printful-integration')); ?>')) {
                    return;
                }
                
                button.prop('disabled', true).text('<?php echo esc_js(__('Confirming...', 'printful-integration')); ?>');
                
                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'printful_confirm_order',
                        order_id: orderId,
                        nonce: '<?php echo wp_create_nonce('printful_order_nonce'); ?>'
                    },
                    success: function(response) {
                        if (response.success) {
                            location.reload();
                        } else {
                            alert('<?php echo esc_js(__('Failed to confirm order:', 'printful-integration')); ?> ' + response.data);
                        }
                    },
                    complete: function() {
                        button.prop('disabled', false).text('<?php echo esc_js(__('Confirm for Fulfillment', 'printful-integration')); ?>');
                    }
                });
            });
        });
        </script>
        <?php
    }
    
    /**
     * Create Printful order from WooCommerce order
     */
    public function create_printful_order_from_wc($order_id) {
        $order = wc_get_order($order_id);
        
        if (!$order) {
            return false;
        }
        
        // Check if order already has Printful order
        $existing_printful_order = get_post_meta($order_id, '_printful_order_id', true);
        if ($existing_printful_order) {
            return false;
        }
        
        // Prepare order data
        $order_data = $this->prepare_order_data($order);
        
        if (empty($order_data['items'])) {
            $order->add_order_note(__('No Printful-enabled products found in this order', 'printful-integration'));
            return false;
        }
        
        // Create order in Printful
        $response = $this->printful_api->create_order($order_data);
        
        if ($response['success']) {
            $printful_order = $response['data']['result'];
            
            // Save Printful order data
            update_post_meta($order_id, '_printful_order_id', $printful_order['id']);
            update_post_meta($order_id, '_printful_order_status', $printful_order['status']);
            
            $order->add_order_note(
                sprintf(__('Printful order created: %s', 'printful-integration'), $printful_order['id'])
            );
            
            return $printful_order['id'];
        } else {
            $order->add_order_note(
                sprintf(__('Failed to create Printful order: %s', 'printful-integration'), $response['error'])
            );
            return false;
        }
    }
    
    /**
     * Prepare order data for Printful API
     */
    private function prepare_order_data($order) {
        $order_data = array(
            'external_id' => $order->get_id(),
            'recipient' => array(
                'name' => $order->get_shipping_first_name() . ' ' . $order->get_shipping_last_name(),
                'company' => $order->get_shipping_company(),
                'address1' => $order->get_shipping_address_1(),
                'address2' => $order->get_shipping_address_2(),
                'city' => $order->get_shipping_city(),
                'state_code' => $order->get_shipping_state(),
                'country_code' => $order->get_shipping_country(),
                'zip' => $order->get_shipping_postcode(),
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
                
                // Add personalized files if available
                $personalized_file = get_post_meta($order->get_id(), '_hello_custom_personalized_file', true);
                if ($personalized_file) {
                    $order_item['files'] = array(
                        array(
                            'url' => $personalized_file
                        )
                    );
                }
                
                $order_data['items'][] = $order_item;
            }
        }
        
        return $order_data;
    }
    
    /**
     * Confirm Printful order for fulfillment
     */
    private function confirm_printful_order($printful_order_id, $order_id) {
        $response = $this->printful_api->confirm_order($printful_order_id);
        
        $order = wc_get_order($order_id);
        
        if ($response['success']) {
            update_post_meta($order_id, '_printful_order_status', 'confirmed');
            $order->add_order_note(__('Printful order confirmed for fulfillment', 'printful-integration'));
        } else {
            $order->add_order_note(
                sprintf(__('Failed to confirm Printful order: %s', 'printful-integration'), $response['error'])
            );
        }
    }
    
    /**
     * Sync order status from Printful
     */
    public function sync_order_status($order_id) {
        $printful_order_id = get_post_meta($order_id, '_printful_order_id', true);
        
        if (!$printful_order_id) {
            return false;
        }
        
        $response = $this->printful_api->get_order($printful_order_id);
        
        if ($response['success']) {
            $printful_order = $response['data']['result'];
            
            // Update order status
            update_post_meta($order_id, '_printful_order_status', $printful_order['status']);
            
            // Update tracking information if available
            if (!empty($printful_order['shipments'])) {
                foreach ($printful_order['shipments'] as $shipment) {
                    if (!empty($shipment['tracking_number'])) {
                        update_post_meta($order_id, '_printful_tracking_number', $shipment['tracking_number']);
                        update_post_meta($order_id, '_printful_tracking_url', $shipment['tracking_url']);
                        
                        $order = wc_get_order($order_id);
                        $order->add_order_note(
                            sprintf(__('Tracking number: %s', 'printful-integration'), $shipment['tracking_number'])
                        );
                    }
                }
            }
            
            return true;
        }
        
        return false;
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
     * AJAX handler for cost estimation
     */
    public function ajax_estimate_costs() {
        check_ajax_referer('printful_admin_nonce', 'nonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_die(__('Insufficient permissions', 'printful-integration'));
        }
        
        $order_id = intval($_POST['order_id']);
        $order = wc_get_order($order_id);
        
        if (!$order) {
            wp_send_json_error(__('Order not found', 'printful-integration'));
        }
        
        $order_data = $this->prepare_order_data($order);
        $response = $this->printful_api->estimate_order_costs($order_data);
        
        if ($response['success']) {
            $costs = $response['data']['result'];
            $total_cost = $costs['costs']['total'];
            wp_send_json_success($total_cost);
        } else {
            wp_send_json_error($response['error']);
        }
    }
    
    /**
     * AJAX handler for order confirmation
     */
    public function ajax_confirm_order() {
        check_ajax_referer('printful_admin_nonce', 'nonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_die(__('Insufficient permissions', 'printful-integration'));
        }
        
        $order_id = intval($_POST['order_id']);
        $printful_order_id = get_post_meta($order_id, '_printful_order_id', true);
        
        if (!$printful_order_id) {
            wp_send_json_error(__('No Printful order found', 'printful-integration'));
        }
        
        $this->confirm_printful_order($printful_order_id, $order_id);
        wp_send_json_success(__('Order confirmed for fulfillment', 'printful-integration'));
    }
    
    /**
     * AJAX handler for syncing order status
     */
    public function ajax_sync_order_status() {
        check_ajax_referer('printful_admin_nonce', 'nonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_die(__('Insufficient permissions', 'printful-integration'));
        }
        
        $order_id = intval($_POST['order_id']);
        
        if (!$order_id) {
            wp_send_json_error(__('Invalid order ID', 'printful-integration'));
        }
        
        $result = $this->sync_order_status($order_id);
        
        if ($result) {
            wp_send_json_success(__('Order status synced successfully', 'printful-integration'));
        } else {
            wp_send_json_error(__('Failed to sync order status', 'printful-integration'));
        }
    }
    
    /**
     * Add webhook endpoint for Printful order updates
     */
    public function add_webhook_endpoint() {
        add_rewrite_rule(
            '^printful-integration/webhook/?$',
            'index.php?printful_webhook=1',
            'top'
        );
        
        add_filter('query_vars', function($vars) {
            $vars[] = 'printful_webhook';
            return $vars;
        });
    }
    
    /**
     * Handle Printful webhook
     */
    public function handle_printful_webhook() {
        if (get_query_var('printful_webhook')) {
            $this->process_printful_webhook();
            exit;
        }
    }
    
    /**
     * Process Printful webhook
     */
    private function process_printful_webhook() {
        $raw_payload = file_get_contents('php://input');
        $payload = json_decode($raw_payload, true);
        
        if (!$payload) {
            http_response_code(400);
            echo json_encode(array('error' => 'Invalid JSON payload'));
            return;
        }
        
        $webhook_type = isset($payload['type']) ? $payload['type'] : 'unknown';
        
        switch ($webhook_type) {
            case 'package_shipped':
                $this->handle_package_shipped($payload);
                break;
            case 'order_updated':
                $this->handle_order_updated($payload);
                break;
            case 'order_failed':
                $this->handle_order_failed($payload);
                break;
        }
        
        http_response_code(200);
        echo json_encode(array('status' => 'success'));
    }
    
    /**
     * Handle package shipped webhook
     */
    private function handle_package_shipped($payload) {
        $order_data = $payload['data']['order'];
        $external_id = $order_data['external_id'];
        
        if ($external_id) {
            $order = wc_get_order($external_id);
            if ($order) {
                $shipment = $payload['data']['shipment'];
                
                update_post_meta($external_id, '_printful_tracking_number', $shipment['tracking_number']);
                update_post_meta($external_id, '_printful_tracking_url', $shipment['tracking_url']);
                
                $order->add_order_note(
                    sprintf(__('Package shipped. Tracking: %s', 'printful-integration'), $shipment['tracking_number'])
                );
                
                // Update order status to shipped if configured
                if (get_option('printful_integration_auto_update_order_status') === 'yes') {
                    $order->update_status('completed');
                }
            }
        }
    }
    
    /**
     * Handle order updated webhook
     */
    private function handle_order_updated($payload) {
        $order_data = $payload['data'];
        $external_id = $order_data['external_id'];
        
        if ($external_id) {
            update_post_meta($external_id, '_printful_order_status', $order_data['status']);
        }
    }
    
    /**
     * Handle order failed webhook
     */
    private function handle_order_failed($payload) {
        $order_data = $payload['data'];
        $external_id = $order_data['external_id'];
        
        if ($external_id) {
            $order = wc_get_order($external_id);
            if ($order) {
                $order->add_order_note(__('Printful order failed', 'printful-integration'));
                update_post_meta($external_id, '_printful_order_status', 'failed');
            }
        }
    }
}
