<?php

if (!defined('ABSPATH')) {
    exit;
}

class Printful_Product_Sync {
    
    private $printful_api;
    
    public function __construct() {
        $this->printful_api = new Printful_API();
        $this->init_hooks();
    }
    
    private function init_hooks() {
        add_action('woocommerce_product_options_general_product_data', array($this, 'add_printful_fields'));
        add_action('woocommerce_process_product_meta', array($this, 'save_printful_fields'));
        
        if (get_option('printful_integration_auto_sync_products') === 'yes') {
            add_action('woocommerce_new_product', array($this, 'auto_sync_new_product'));
            add_action('woocommerce_update_product', array($this, 'auto_sync_updated_product'));
        }
        
        add_action('wp_ajax_printful_sync_product', array($this, 'ajax_sync_product'));
        add_action('wp_ajax_printful_import_products', array($this, 'ajax_import_products'));
        add_action('wp_ajax_printful_get_product_variants', array($this, 'ajax_get_product_variants'));
    }
    
    /**
     * Add Printful fields to product admin
     */
    public function add_printful_fields() {
        global $post;
        
        echo '<div class="options_group">';
        echo '<h3>' . __('Printful Integration', 'printful-integration') . '</h3>';
        
        // Sync product ID
        woocommerce_wp_text_input(array(
            'id' => '_printful_sync_product_id',
            'label' => __('Printful Sync Product ID', 'printful-integration'),
            'description' => __('The Printful sync product ID (auto-generated when synced)', 'printful-integration'),
            'type' => 'number',
            'custom_attributes' => array('readonly' => 'readonly')
        ));
        
        // Sync variant ID
        woocommerce_wp_text_input(array(
            'id' => '_printful_sync_variant_id',
            'label' => __('Printful Sync Variant ID', 'printful-integration'),
            'description' => __('The Printful sync variant ID (auto-generated when synced)', 'printful-integration'),
            'type' => 'number',
            'custom_attributes' => array('readonly' => 'readonly')
        ));
        
        // Catalog product ID
        woocommerce_wp_select(array(
            'id' => '_printful_catalog_product_id',
            'label' => __('Printful Catalog Product', 'printful-integration'),
            'description' => __('Select the Printful catalog product to sync with', 'printful-integration'),
            'options' => $this->get_catalog_products_options()
        ));
        
        // Catalog variant ID
        woocommerce_wp_select(array(
            'id' => '_printful_catalog_variant_id',
            'label' => __('Printful Catalog Variant', 'printful-integration'),
            'description' => __('Select the specific variant of the catalog product', 'printful-integration'),
            'options' => array('' => __('Select variant...', 'printful-integration'))
        ));
        
        // Print files
        woocommerce_wp_textarea_input(array(
            'id' => '_printful_print_files',
            'label' => __('Print Files (JSON)', 'printful-integration'),
            'description' => __('JSON array of print files for this product', 'printful-integration'),
            'rows' => 4
        ));
        
        // Sync status
        $sync_status = get_post_meta($post->ID, '_printful_sync_status', true);
        echo '<p class="form-field">';
        echo '<label>' . __('Sync Status', 'printful-integration') . '</label>';
        echo '<span class="printful-sync-status ' . esc_attr($sync_status) . '">';
        echo $this->get_sync_status_label($sync_status);
        echo '</span>';
        echo '</p>';
        
        // Sync button
        echo '<p class="form-field">';
        echo '<button type="button" class="button button-secondary" id="printful-sync-product" data-product-id="' . $post->ID . '">';
        echo __('Sync with Printful', 'printful-integration');
        echo '</button>';
        echo '</p>';
        
        echo '</div>';
        
        // Add JavaScript for dynamic variant loading
        $this->add_admin_scripts();
    }
    
    /**
     * Save Printful fields
     */
    public function save_printful_fields($post_id) {
        $fields = array(
            '_printful_catalog_product_id',
            '_printful_catalog_variant_id',
            '_printful_print_files'
        );
        
        foreach ($fields as $field) {
            if (isset($_POST[$field])) {
                update_post_meta($post_id, $field, sanitize_text_field($_POST[$field]));
            }
        }
    }
    
    /**
     * Get catalog products options for select field
     */
    private function get_catalog_products_options() {
        $options = array('' => __('Select product...', 'printful-integration'));
        
        $response = $this->printful_api->get_catalog_products();
        
        if ($response['success'] && isset($response['data']['result'])) {
            foreach ($response['data']['result'] as $product) {
                $options[$product['id']] = $product['title'];
            }
        }
        
        return $options;
    }
    
    /**
     * Get sync status label
     */
    private function get_sync_status_label($status) {
        $labels = array(
            'not_synced' => __('Not Synced', 'printful-integration'),
            'syncing' => __('Syncing...', 'printful-integration'),
            'synced' => __('Synced', 'printful-integration'),
            'error' => __('Sync Error', 'printful-integration')
        );
        
        return isset($labels[$status]) ? $labels[$status] : __('Unknown', 'printful-integration');
    }
    
    /**
     * Auto sync new product
     */
    public function auto_sync_new_product($product_id) {
        $this->sync_product_to_printful($product_id);
    }
    
    /**
     * Auto sync updated product
     */
    public function auto_sync_updated_product($product_id) {
        $sync_product_id = get_post_meta($product_id, '_printful_sync_product_id', true);
        
        if ($sync_product_id) {
            $this->update_printful_product($product_id);
        }
    }
    
    /**
     * AJAX handler for product sync
     */
    public function ajax_sync_product() {
        check_ajax_referer('printful_admin_nonce', 'nonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_die(__('Insufficient permissions', 'printful-integration'));
        }
        
        $product_id = intval($_POST['product_id']);
        
        if (!$product_id) {
            wp_send_json_error(__('Invalid product ID', 'printful-integration'));
        }
        
        $result = $this->sync_product_to_printful($product_id);
        
        if ($result['success']) {
            wp_send_json_success($result['message']);
        } else {
            wp_send_json_error($result['message']);
        }
    }
    
    /**
     * AJAX handler for importing Printful products
     */
    public function ajax_import_products() {
        check_ajax_referer('printful_admin_nonce', 'nonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_die(__('Insufficient permissions', 'printful-integration'));
        }
        
        $result = $this->import_printful_products();
        
        if ($result['success']) {
            wp_send_json_success($result['message']);
        } else {
            wp_send_json_error($result['message']);
        }
    }
    
    /**
     * AJAX handler for getting product variants
     */
    public function ajax_get_product_variants() {
        check_ajax_referer('printful_admin_nonce', 'nonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_die(__('Insufficient permissions', 'printful-integration'));
        }
        
        $product_id = intval($_POST['product_id']);
        
        if (!$product_id) {
            wp_send_json_error(__('Invalid product ID', 'printful-integration'));
        }
        
        $response = $this->printful_api->get_product_variants($product_id);
        
        if ($response['success']) {
            $variants = array();
            foreach ($response['data']['result']['variants'] as $variant) {
                $variants[] = array(
                    'id' => $variant['id'],
                    'name' => $variant['name']
                );
            }
            wp_send_json_success($variants);
        } else {
            wp_send_json_error($response['error']);
        }
    }
    
    /**
     * Sync WooCommerce product to Printful
     */
    public function sync_product_to_printful($product_id) {
        $product = wc_get_product($product_id);
        
        if (!$product) {
            return array(
                'success' => false,
                'message' => __('Product not found', 'printful-integration')
            );
        }
        
        // Update sync status
        update_post_meta($product_id, '_printful_sync_status', 'syncing');
        
        // Get product data
        $catalog_product_id = get_post_meta($product_id, '_printful_catalog_product_id', true);
        $catalog_variant_id = get_post_meta($product_id, '_printful_catalog_variant_id', true);
        $print_files = get_post_meta($product_id, '_printful_print_files', true);
        
        if (!$catalog_product_id || !$catalog_variant_id) {
            update_post_meta($product_id, '_printful_sync_status', 'error');
            return array(
                'success' => false,
                'message' => __('Catalog product and variant must be selected', 'printful-integration')
            );
        }
        
        // Prepare sync product data
        $sync_product_data = array(
            'sync_product' => array(
                'external_id' => $product_id,
                'name' => $product->get_name(),
                'thumbnail' => wp_get_attachment_url($product->get_image_id())
            ),
            'sync_variants' => array(
                array(
                    'external_id' => $product_id . '_' . $catalog_variant_id,
                    'variant_id' => $catalog_variant_id,
                    'retail_price' => $product->get_regular_price(),
                    'is_ignored' => false
                )
            )
        );
        
        // Add print files if provided
        if (!empty($print_files)) {
            $files = json_decode($print_files, true);
            if ($files) {
                $sync_product_data['sync_variants'][0]['files'] = $files;
            }
        }
        
        // Create sync product in Printful
        $response = $this->printful_api->create_sync_product($sync_product_data);
        
        if ($response['success']) {
            $sync_product = $response['data']['result'];
            
            // Save sync product data
            update_post_meta($product_id, '_printful_sync_product_id', $sync_product['id']);
            update_post_meta($product_id, '_printful_sync_variant_id', $sync_product['sync_variants'][0]['id']);
            update_post_meta($product_id, '_printful_sync_status', 'synced');
            
            // Log sync
            $this->log_sync($product_id, 'create', 'success', 'Product synced successfully');
            
            return array(
                'success' => true,
                'message' => __('Product synced successfully', 'printful-integration')
            );
        } else {
            update_post_meta($product_id, '_printful_sync_status', 'error');
            
            // Log sync error
            $this->log_sync($product_id, 'create', 'error', $response['error']);
            
            return array(
                'success' => false,
                'message' => $response['error']
            );
        }
    }
    
    /**
     * Update existing Printful product
     */
    public function update_printful_product($product_id) {
        $product = wc_get_product($product_id);
        $sync_product_id = get_post_meta($product_id, '_printful_sync_product_id', true);
        
        if (!$product || !$sync_product_id) {
            return false;
        }
        
        $update_data = array(
            'sync_product' => array(
                'name' => $product->get_name(),
                'thumbnail' => wp_get_attachment_url($product->get_image_id())
            )
        );
        
        $response = $this->printful_api->update_sync_product($sync_product_id, $update_data);
        
        if ($response['success']) {
            $this->log_sync($product_id, 'update', 'success', 'Product updated successfully');
            return true;
        } else {
            $this->log_sync($product_id, 'update', 'error', $response['error']);
            return false;
        }
    }
    
    /**
     * Import products from Printful
     */
    public function import_printful_products() {
        $response = $this->printful_api->get_sync_products();
        
        if (!$response['success']) {
            return array(
                'success' => false,
                'message' => $response['error']
            );
        }
        
        $imported_count = 0;
        $sync_products = $response['data']['result'];
        
        foreach ($sync_products as $sync_product) {
            $external_id = $sync_product['external_id'];
            
            // Check if product already exists
            if ($external_id && get_post($external_id)) {
                continue;
            }
            
            // Create WooCommerce product
            $product_data = array(
                'post_title' => $sync_product['name'],
                'post_content' => '',
                'post_status' => 'publish',
                'post_type' => 'product'
            );
            
            $product_id = wp_insert_post($product_data);
            
            if ($product_id) {
                // Set product type
                wp_set_object_terms($product_id, 'simple', 'product_type');
                
                // Save Printful data
                update_post_meta($product_id, '_printful_sync_product_id', $sync_product['id']);
                update_post_meta($product_id, '_printful_sync_status', 'synced');
                
                // Set product price from first variant
                if (!empty($sync_product['sync_variants'])) {
                    $variant = $sync_product['sync_variants'][0];
                    update_post_meta($product_id, '_regular_price', $variant['retail_price']);
                    update_post_meta($product_id, '_price', $variant['retail_price']);
                    update_post_meta($product_id, '_printful_sync_variant_id', $variant['id']);
                }
                
                $imported_count++;
            }
        }
        
        return array(
            'success' => true,
            'message' => sprintf(__('Imported %d products from Printful', 'printful-integration'), $imported_count)
        );
    }
    
    /**
     * Log sync operation
     */
    private function log_sync($product_id, $sync_type, $status, $message) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'printful_sync_logs';
        
        $wpdb->insert(
            $table_name,
            array(
                'sync_type' => $sync_type,
                'product_id' => $product_id,
                'status' => $status,
                'message' => $message,
                'created_at' => current_time('mysql')
            ),
            array('%s', '%d', '%s', '%s', '%s')
        );
    }
    
    /**
     * Add admin scripts for product sync
     */
    private function add_admin_scripts() {
        ?>
        <script type="text/javascript">
        jQuery(document).ready(function($) {
            // Handle catalog product change
            $('#_printful_catalog_product_id').change(function() {
                var productId = $(this).val();
                if (productId) {
                    // Load variants for selected product
                    loadProductVariants(productId);
                } else {
                    $('#_printful_catalog_variant_id').html('<option value=""><?php echo esc_js(__('Select variant...', 'printful-integration')); ?></option>');
                }
            });
            
            // Handle sync button click
            $('#printful-sync-product').click(function() {
                var button = $(this);
                var productId = button.data('product-id');
                
                button.prop('disabled', true).text('<?php echo esc_js(__('Syncing...', 'printful-integration')); ?>');
                
                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'printful_sync_product',
                        product_id: productId,
                        nonce: '<?php echo wp_create_nonce('printful_sync_nonce'); ?>'
                    },
                    success: function(response) {
                        if (response.success) {
                            alert('<?php echo esc_js(__('Product synced successfully!', 'printful-integration')); ?>');
                            location.reload();
                        } else {
                            alert('<?php echo esc_js(__('Sync failed:', 'printful-integration')); ?> ' + response.data);
                        }
                    },
                    error: function() {
                        alert('<?php echo esc_js(__('Sync failed due to network error', 'printful-integration')); ?>');
                    },
                    complete: function() {
                        button.prop('disabled', false).text('<?php echo esc_js(__('Sync with Printful', 'printful-integration')); ?>');
                    }
                });
            });
            
            function loadProductVariants(productId) {
                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'printful_get_product_variants',
                        product_id: productId,
                        nonce: '<?php echo wp_create_nonce('printful_variants_nonce'); ?>'
                    },
                    success: function(response) {
                        if (response.success) {
                            var options = '<option value=""><?php echo esc_js(__('Select variant...', 'printful-integration')); ?></option>';
                            $.each(response.data, function(index, variant) {
                                options += '<option value="' + variant.id + '">' + variant.name + '</option>';
                            });
                            $('#_printful_catalog_variant_id').html(options);
                        }
                    }
                });
            }
        });
        </script>
        <?php
    }
}
