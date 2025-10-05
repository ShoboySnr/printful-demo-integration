# Printful Integration

WordPress plugin for integrating Printful and Hello Custom services with WooCommerce.

## Features

### Printful Integration
- Full API integration with Printful's REST API
- Sync WooCommerce products with Printful catalog
- Automatic order creation and fulfillment
- Webhook support for real-time order updates
- Shipping and production cost calculation
- Product mockup generation

### Hello Custom Integration
- Personalization workflow integration
- Webhook notifications for completed personalizations
- Automated processing from personalization to fulfillment
- Custom product personalization fields

### Admin Features
- Dashboard widgets showing sync status and recent orders
- Settings management for API keys and automation
- Bulk product import and sync interface
- Order tracking and management
- Debug logging for API interactions
- Real-time connection status indicators

## Installation

1. Upload the plugin files to `/wp-content/plugins/printful-integration/`
2. Activate the plugin through the 'Plugins' screen in WordPress
3. Navigate to 'Printful Integration' in the admin menu
4. Configure your API credentials and settings

## Configuration

### Printful Setup
1. Get your API key from [Printful Developer Portal](https://developers.printful.com)
2. Enter your API key in the plugin settings
3. Optionally add your Store ID for store-specific operations
4. Test the connection to ensure proper setup

### Hello Custom Setup
1. Configure the Hello Custom webhook URL in settings
2. Set up your webhook endpoint URL in Hello Custom dashboard
3. Enable personalization for specific products

### Automation Settings
- **Auto Sync Products**: Automatically sync new/updated products to Printful
- **Auto Fulfill Orders**: Create Printful orders when WooCommerce orders are placed
- **Auto Update Status**: Update WooCommerce order status when items ship

## Usage

### Product Management
1. **Manual Sync**: Go to product edit page and use "Sync with Printful" button
2. **Bulk Import**: Use "Import Products from Printful" to bring existing products
3. **Bulk Sync**: Sync all products at once from the Product Sync page

### Order Processing
1. Orders are automatically created in Printful when enabled
2. Track order status in the WooCommerce order admin
3. View tracking information when items ship
4. Manual actions available for draft orders

### Personalization Workflow
1. Enable Hello Custom for specific products
2. Add personalization fields and template IDs
3. Orders with personalization are processed through Hello Custom
4. Completed personalizations trigger Printful order creation

## API Endpoints

The plugin creates the following webhook endpoints:

- **Printful Webhooks**: `/printful-integration/webhook/`
- **Hello Custom Webhooks**: `/printful-integration/hello-custom-webhook/`

## Database Tables

The plugin creates two custom tables:

- `wp_printful_sync_logs`: Stores product sync operation logs
- `wp_printful_webhook_logs`: Stores incoming webhook data

## Requirements

- WordPress 5.0 or higher
- WooCommerce 3.0 or higher
- PHP 7.4 or higher
- cURL extension enabled
- Valid Printful API credentials

## Supported Printful Features

- **Catalog API**: Browse and select products/variants
- **Products API**: Create and manage sync products
- **Orders API**: Create, update, and track orders
- **File Library API**: Upload and manage print files
- **Mockup Generator API**: Generate product mockups
- **Webhooks API**: Receive real-time updates
- **Shipping Rate API**: Calculate shipping costs

## Hooks and Filters

### Actions
- `printful_integration_order_created`: Fired when Printful order is created
- `printful_integration_order_shipped`: Fired when order ships
- `printful_integration_product_synced`: Fired when product sync completes
- `printful_integration_webhook_received`: Fired when webhook is received

### Filters
- `printful_integration_order_data`: Filter order data before sending to Printful
- `printful_integration_product_data`: Filter product data before sync
- `printful_integration_api_request`: Filter API request parameters

## Troubleshooting

### Common Issues

1. **Connection Failed**
   - Verify API key is correct
   - Check if server can make outbound HTTPS requests
   - Ensure cURL is enabled

2. **Sync Errors**
   - Check product has required Printful catalog product/variant selected
   - Verify print files are properly formatted
   - Review sync logs for detailed error messages

3. **Webhook Issues**
   - Ensure webhook URLs are accessible
   - Check server logs for incoming requests
   - Verify webhook signatures if implemented

### Debug Mode
Enable debug mode in settings to log all API requests and responses to WordPress error log.

## Support

For support and bug reports:
1. Check the plugin logs first
2. Enable debug mode to get detailed information
3. Review Printful API documentation for specific errors
4. Contact plugin support with relevant log entries

## Changelog

### Version 1.0.0
- Initial release
- Complete Printful API integration
- Hello Custom webhook integration
- Product sync functionality
- Order management features
- Admin dashboard and settings
- Comprehensive logging system

## License

This plugin is licensed under the GPL v2 or later.

## Credits

- Built for WordPress and WooCommerce
- Integrates with [Printful API](https://developers.printful.com)
- Supports [Hello Custom](https://hellocustom.io) personalization service
