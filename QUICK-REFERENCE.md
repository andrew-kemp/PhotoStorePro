# PhotoStore Pro - Quick Reference

Quick reference guide for common tasks and configurations.

## 📋 Table of Contents
- [Common Commands](#common-commands)
- [File Locations](#file-locations)
- [Configuration Quick Links](#configuration-quick-links)
- [Pricing Configuration](#pricing-configuration)
- [Database Tables](#database-tables)
- [AJAX Endpoints](#ajax-endpoints)
- [Useful Code Snippets](#useful-code-snippets)

---

## Common Commands

### Installation
```bash
# Clone repository
git clone https://github.com/yourusername/PhotoStorePro.git

# Install dependencies
cd PhotoStorePro
composer install

# Update dependencies
composer update
```

### Composer
```bash
# Check installed packages
composer show

# Validate composer.json
composer validate

# Clear cache
composer clear-cache
```

---

## File Locations

### Core Files
```
functions.php           # Main theme functions (11,000+ lines)
style.css              # Main stylesheet with theme info
composer.json          # PHP dependency management
```

### Templates
```
page-store.php         # Store/shop page
page-gallery.php       # Gallery listing
single-gallery.php     # Individual gallery
page-portfolio.php     # Portfolio page
page-order-status.php  # Order tracking
```

### JavaScript
```
assets/js/store.js     # Store functionality (basket, favorites, filters)
assets/js/galleries.js # Gallery interactions
assets/js/theme.js     # Global theme JavaScript
```

### Blocks
```
blocks/featured-galleries.php  # Gutenberg block registration
assets/js/*-block.js          # Block editor JavaScript
```

### Uploads
```
wp-content/uploads/store-photos/          # Local photo storage
wp-content/uploads/store-photos/thumbs/   # Thumbnails
wp-content/uploads/store-photos/display/  # Watermarked versions
```

---

## Configuration Quick Links

### WordPress Admin Panels

```
Admin Menu: "Andy Kemp Photos"
├── Photo Management    (andykemp-photos)
├── Order Management    (andykemp-orders)
├── Azure Settings      (andykemp-azure)
├── Email Templates     (andykemp-emails)
└── Watermark Settings  (andykemp-watermark)
```

### WordPress Settings
```
Settings → Reading     # Set homepage
Appearance → Menus     # Configure navigation
Appearance → Themes    # Activate theme
```

---

## Pricing Configuration

### Print Prices
Location: `assets/js/store.js` (line ~250)

```javascript
const printPrices = {
    'A3': 25.00,      // 297mm × 420mm
    'A4': 15.00,      // 210mm × 297mm
    '8x10': 12.00     // 203mm × 254mm
};

const framePrice = 15.00;    // Frame upcharge
const digitalPrice = 5.00;    // Digital download
```

### Postage Rates
Location: `assets/js/store.js` (line ~200)

```javascript
function calculatePostage(items) {
    const physical = items.filter(i => i.printType !== 'digital');
    if (physical.length === 0) return 0;
    if (physical.length <= 3) return 3.50;
    return 7.00;
}
```

---

## Database Tables

### Orders Table
```sql
Table: wp_photo_orders

Key Columns:
- order_id          VARCHAR(50)    Unique order ID (ORD-20251226-ABC123)
- customer_email    VARCHAR(200)   Customer email
- order_data        LONGTEXT       JSON encoded order details
- status            VARCHAR(20)    pending|processing|dispatched|delivered
- total             DECIMAL(10,2)  Order total amount
- created_at        DATETIME       Order creation timestamp
```

### Favorites Table
```sql
Table: wp_photo_favorites

Key Columns:
- photo_id          VARCHAR(50)    Photo unique identifier
- favorite_count    INT(11)        Number of favorites
- updated_at        DATETIME       Last update timestamp
```

### Photo Metadata
```php
// Stored in WordPress options
Option: store_photo_meta

Structure:
[
    'photo-unique-id' => [
        'caption' => 'Photo caption',
        'tags' => ['Gallery Name', 'Another Gallery'],
        'orientation' => 'landscape|portrait'
    ]
]
```

---

## AJAX Endpoints

### Photo Favorites
```javascript
// Toggle favorite
jQuery.post(ajaxData.ajaxUrl, {
    action: 'track_photo_favorite',
    nonce: ajaxData.nonce,
    photo_id: 'photo-123',
    is_favorite: 'true'
});
```

### Get Most Favorited
```javascript
// Get top 10 photos
jQuery.post(ajaxData.ajaxUrl, {
    action: 'get_most_favorited',
    nonce: ajaxData.nonce
});
```

### Submit Order
```javascript
// Place order
jQuery.post(ajaxData.ajaxUrl, {
    action: 'submit_order',
    nonce: ajaxData.nonce,
    order_data: JSON.stringify(orderData)
});
```

---

## Useful Code Snippets

### Get All Photos
```php
$photos = get_store_photos();
// Returns array of photo objects with metadata
```

### Get Gallery Photos
```php
$gallery_name = 'Landscape Photography';
$photo_meta = get_option('store_photo_meta');

$gallery_photos = array_filter($photos, function($photo) use ($gallery_name, $photo_meta) {
    $tags = $photo_meta[$photo['unique_name']]['tags'] ?? [];
    return in_array($gallery_name, $tags);
});
```

### Generate SAS Token
```php
$sas_token = generate_sas_token(
    $account_name,
    $account_key,
    $container,
    $expiry_days = 7
);
```

### Send Order Email
```php
send_order_confirmation_email($order_id, $customer_email);
```

### Apply Watermark
```php
apply_watermark_to_image(
    $source_path,
    $destination_path,
    $watermark_path
);
```

### Check Azure Connection
```php
$is_connected = test_azure_connection(
    $account_name,
    $account_key,
    $container
);
```

---

## Environment Variables

### Stripe Keys (in functions.php or wp-config.php)
```php
define('STRIPE_PUBLISHABLE_KEY', 'pk_live_...');
define('STRIPE_SECRET_KEY', 'sk_live_...');

// Test mode
define('STRIPE_PUBLISHABLE_KEY', 'pk_test_...');
define('STRIPE_SECRET_KEY', 'sk_test_...');
```

### Azure Configuration (stored in WordPress options)
```php
$account = get_option('azure_storage_account');
$key = get_option('azure_storage_key');
$container = get_option('azure_storage_container');
$enabled = get_option('azure_storage_enabled');
```

---

## Debugging

### Enable WordPress Debug
```php
// In wp-config.php
define('WP_DEBUG', true);
define('WP_DEBUG_LOG', true);
define('WP_DEBUG_DISPLAY', false);
define('SCRIPT_DEBUG', true);

// View logs
tail -f wp-content/debug.log
```

### Check JavaScript Errors
```javascript
// Browser console (F12)
// Look for errors in:
// - Console tab
// - Network tab (failed AJAX calls)
```

### Database Queries
```php
// Add to wp-config.php
define('SAVEQUERIES', true);

// View queries
global $wpdb;
print_r($wpdb->queries);
```

---

## Common Tasks

### Upload New Photos
1. Andy Kemp Photos → Photo Management
2. Click "Upload Photos"
3. Select files
4. Add caption and tags
5. Click "Save"

### Process Orders
1. Andy Kemp Photos → Order Management
2. Filter by status: "pending"
3. Update to "processing"
4. Prepare order
5. Update to "dispatched" with tracking
6. Email sent automatically

### Update Email Templates
1. Andy Kemp Photos → Email Templates
2. Edit subject/body
3. Use variables: `{customer_name}`, `{order_id}`
4. Click "Save Email Templates"

### Regenerate Azure SAS Token
1. Andy Kemp Photos → Azure Settings
2. Check expiry date
3. Click "Regenerate SAS Token"
4. Or save settings (auto-generates)

### Apply New Watermark
1. Andy Kemp Photos → Watermark Settings
2. Upload new PNG image
3. Click "Apply to All Photos"
4. Wait for processing

---

## Support

### Documentation
- [README.md](README.md) - Complete documentation
- [INSTALLATION.md](INSTALLATION.md) - Installation guide
- [CONTRIBUTING.md](CONTRIBUTING.md) - Development guide

### Contact
- **Email**: andy@andykemp.photography
- **GitHub Issues**: Report bugs and request features
- **WordPress**: Compatible with WP 5.8+

---

## Quick Troubleshooting

| Issue | Solution |
|-------|----------|
| Photos not showing | Check Azure connection, SAS token expiry |
| Composer errors | Run `composer install` in theme directory |
| Orders not saving | Check database tables exist |
| Emails not sending | Install WP Mail SMTP plugin |
| Upload fails | Increase PHP `upload_max_filesize` to 64M |
| Permission errors | Set uploads folder to 755/775 |

---

**Last Updated**: December 28, 2025  
**Version**: 2.0.0
