# Installation Guide

This guide will walk you through installing PhotoStore Pro on your WordPress site.

## Prerequisites

Before you begin, ensure your hosting environment meets these requirements:

### Server Requirements
- ✅ **WordPress**: 5.8 or higher
- ✅ **PHP**: 7.4 or higher (8.0+ recommended)
- ✅ **MySQL**: 5.7+ or MariaDB 10.3+
- ✅ **Web Server**: Apache 2.4+ or Nginx 1.18+

### PHP Extensions
```bash
php-curl      # Required for API calls (Stripe, Azure)
php-gd        # Required for image processing
php-json      # Required for data handling
php-mbstring  # Required for string operations
php-xml       # Required for XML parsing
php-zip       # Required for file operations
```

### PHP Configuration
Your `php.ini` should have at least:
```ini
memory_limit = 256M
max_execution_time = 300
upload_max_filesize = 64M
post_max_size = 64M
```

### Required Tools
- **Composer**: For installing PHP dependencies
- **Git**: For cloning the repository (optional)
- **FTP/SSH Access**: For file uploads

## Installation Methods

Choose the method that works best for you:

### Method 1: Via WordPress Admin (Recommended for Non-Developers)

1. **Download the theme**
   - Download the latest release ZIP from GitHub
   - Do NOT unzip the file

2. **Upload to WordPress**
   - Log in to WordPress Admin
   - Go to **Appearance → Themes**
   - Click **Add New** → **Upload Theme**
   - Choose the ZIP file
   - Click **Install Now**

3. **Install Composer dependencies**
   - You'll need SSH or FTP access for this step
   - Connect to your server
   - Navigate to: `wp-content/themes/PhotoStorePro`
   - Run: `composer install`
   
   If you don't have Composer on your server:
   ```bash
   # Download composer
   curl -sS https://getcomposer.org/installer | php
   
   # Install dependencies
   php composer.phar install
   ```

4. **Activate the theme**
   - Go to **Appearance → Themes**
   - Find "PhotoStore Pro"
   - Click **Activate**

### Method 2: Via FTP

1. **Download and extract**
   - Download the theme from GitHub
   - Extract the ZIP file

2. **Install dependencies locally**
   ```bash
   cd PhotoStorePro
   composer install
   ```

3. **Upload via FTP**
   - Connect to your site via FTP
   - Navigate to `wp-content/themes/`
   - Upload the entire `PhotoStorePro` folder
   - Ensure the `vendor/` folder is included

4. **Activate in WordPress**
   - Log in to WordPress Admin
   - Go to **Appearance → Themes**
   - Activate "PhotoStore Pro"

### Method 3: Via Git (For Developers)

1. **Clone the repository**
   ```bash
   cd /path/to/wordpress/wp-content/themes/
   git clone https://github.com/yourusername/PhotoStorePro.git
   cd PhotoStorePro
   ```

2. **Install dependencies**
   ```bash
   composer install
   ```

3. **Activate the theme**
   - WordPress Admin → Appearance → Themes
   - Activate "PhotoStore Pro"

## Post-Installation Setup

### Step 1: Database Tables

Database tables are created automatically on theme activation. To verify:

1. Go to **phpMyAdmin**
2. Check for these tables:
   - `wp_photo_orders`
   - `wp_photo_favorites`

If tables don't exist, deactivate and reactivate the theme.

### Step 2: Create Required Pages

Create these pages in **Pages → Add New**:

| Page Name | Template | Slug |
|-----------|----------|------|
| Home | Default | home |
| Portfolio | Default | portfolio |
| Galleries | Default (child of Portfolio) | galleries |
| Store | Store Template | store |
| About | About Template | about |
| Contact | Contact Template | contact |
| Order Status | Order Status Template | order-status |

**Set Homepage:**
- Go to **Settings → Reading**
- Set "Your homepage displays" to "A static page"
- Select "Home" as the homepage

### Step 3: Create Gallery Pages

Under the **Galleries** page, create child pages for each gallery:

1. **Pages → Add New**
2. Set **Parent** to "Galleries"
3. Add **Title** (e.g., "Landscape Photography")
4. Set **Featured Image** (gallery cover)
5. **Publish**

Example galleries:
- Landscape Photography
- Wildlife
- Urban Scenes
- Portraits
- Nature

### Step 4: Configure Menu

1. **Appearance → Menus**
2. Create a new menu called "Primary Menu"
3. Add pages:
   ```
   Home
   Portfolio
     └─ Galleries
        ├─ Landscape Photography
        ├─ Wildlife
        └─ Urban Scenes
   Store
   About
   Contact
   ```
4. Set as **Primary Menu**

### Step 5: Upload Photos

#### Option A: Via Admin Panel

1. **Andy Kemp Photos → Photo Management**
2. Click **Upload Photos**
3. Select images (can select multiple)
4. For each photo:
   - Add caption
   - Add tags (gallery names, comma-separated)
   - Set orientation (normal/panoramic)
5. Click **Save**

#### Option B: Via Azure (After Azure Setup)

1. Configure Azure (see Step 7)
2. Upload directly to Azure container
3. Photos will sync automatically

### Step 6: Assign Photos to Galleries

1. **Andy Kemp Photos → Photo Management**
2. Click **Edit** on a photo
3. In **Tags** field, enter gallery names:
   ```
   Landscape Photography, Featured
   ```
4. Click **Update**

Photos tagged with a gallery name will appear in that gallery.

### Step 7: Configure Azure Storage (Optional but Recommended)

#### Create Azure Resources

1. **Sign in to [Azure Portal](https://portal.azure.com)**

2. **Create Storage Account**
   - Click **Create a resource**
   - Select **Storage account**
   - Configure:
     - Name: `yourphotostorage` (unique)
     - Performance: Standard
     - Replication: LRS or GRS
   - Click **Review + Create**

3. **Create Container**
   - Go to your storage account
   - Click **Containers**
   - Click **+ Container**
   - Name: `photos`
   - Access level: **Private**
   - Click **Create**

4. **Get Access Key**
   - In storage account, go to **Access keys**
   - Copy **Key** (key1 or key2)

#### Configure in WordPress

1. **WordPress Admin → Andy Kemp Photos → Azure Settings**
2. Fill in:
   - ☑️ Enable Azure Storage
   - Storage Account Name: `yourphotostorage`
   - Storage Access Key: (paste key)
   - Container Name: `photos`
3. Click **Save Settings**
4. Click **Test Connection** to verify

### Step 8: Configure Stripe Payments

1. **Create Stripe Account**
   - Sign up at [stripe.com](https://stripe.com)
   - Complete account setup

2. **Get API Keys**
   - Go to **Developers → API keys**
   - Copy:
     - Publishable key
     - Secret key

3. **Configure in Theme**
   - Open `functions.php`
   - Find Stripe configuration section
   - Add your keys:
   ```php
   define('STRIPE_PUBLISHABLE_KEY', 'pk_live_...');
   define('STRIPE_SECRET_KEY', 'sk_live_...');
   ```

4. **Test Mode**
   - Use test keys during development:
     - `pk_test_...`
     - `sk_test_...`

### Step 9: Upload Watermark

1. **Andy Kemp Photos → Watermark Settings**
2. Click **Select Watermark Image**
3. Upload PNG with transparent background
4. Click **Use This Image**
5. (Optional) Click **Apply to All Photos**

**Watermark Guidelines:**
- Format: PNG with transparency
- Recommended size: 200-400px width
- Keep text readable but not intrusive

### Step 10: Configure Email Templates

1. **Andy Kemp Photos → Email Templates**
2. Customize each template:
   - **Order Confirmation**
   - **Order Update**
   - **Order Dispatched**
3. Use variables:
   - `{customer_name}`
   - `{order_id}`
   - `{order_date}`
   - `{order_total}`
   - `{tracking_number}`
4. Click **Save Email Templates**

### Step 11: Test Installation

#### Test Photo Display
1. Visit Store page
2. Verify photos load correctly
3. Test favorite button
4. Test view size controls

#### Test Order Process
1. Add photo to basket
2. Select print type/size
3. Proceed to checkout
4. Fill in details
5. Use Stripe test card: `4242 4242 4242 4242`
6. Verify order confirmation email

#### Test Admin Features
1. **Andy Kemp Photos → Orders**
2. View test order
3. Update status
4. Test email notifications

## Troubleshooting Installation

### Composer Dependencies Not Found

**Error:** `Fatal error: Class 'MicrosoftAzure\Storage\...' not found`

**Solution:**
```bash
cd wp-content/themes/PhotoStorePro
composer install
```

### Database Tables Not Created

**Solution:**
1. Deactivate theme
2. Check PHP error log for issues
3. Reactivate theme
4. Or manually run table creation:
   - Add this to `functions.php` temporarily:
   ```php
   add_action('init', 'create_orders_table');
   add_action('init', 'create_favorites_table');
   ```
   - Visit any page
   - Remove the code

### Photos Not Showing

**Check:**
1. Photos uploaded in Photo Management?
2. Azure connection working (if enabled)?
3. SAS token not expired?
4. Browser console for JavaScript errors?

### Upload Errors

**Solution:**
1. Check PHP settings:
   ```bash
   php -i | grep upload_max_filesize
   php -i | grep post_max_size
   php -i | grep memory_limit
   ```
2. Increase limits in `php.ini`
3. Or add to `wp-config.php`:
   ```php
   @ini_set('upload_max_filesize', '64M');
   @ini_set('post_max_size', '64M');
   @ini_set('memory_limit', '256M');
   ```

### Permission Errors

**Solution:**
```bash
# Set correct ownership
chown -R www-data:www-data /path/to/wordpress/

# Set correct permissions
find /path/to/wordpress/ -type d -exec chmod 755 {} \;
find /path/to/wordpress/ -type f -exec chmod 644 {} \;

# Make uploads writable
chmod 775 wp-content/uploads/
```

## Verifying Installation

### Checklist

- [ ] Theme activated successfully
- [ ] All pages created and configured
- [ ] Menu structure set up
- [ ] Photos uploaded and visible
- [ ] Azure storage connected (if using)
- [ ] Stripe keys configured
- [ ] Watermark uploaded
- [ ] Email templates customized
- [ ] Test order completed successfully
- [ ] All admin panels accessible
- [ ] No PHP errors in log
- [ ] No JavaScript errors in console

## Next Steps

After installation:

1. **Customize Branding**
   - Upload logo
   - Set site colors
   - Customize email templates

2. **Add Content**
   - Upload all photos
   - Create all galleries
   - Write about page content

3. **Configure Pricing**
   - Review print prices
   - Adjust postage rates
   - Set digital download price

4. **Test Thoroughly**
   - Place test orders
   - Test on mobile devices
   - Verify email delivery
   - Test payment processing

5. **Go Live**
   - Switch Stripe to live keys
   - Set up backups
   - Configure caching
   - Submit to search engines

## Getting Help

If you encounter issues:

1. Check the [Troubleshooting section](#troubleshooting-installation)
2. Review the main [README.md](README.md)
3. Check [GitHub Issues](https://github.com/yourusername/PhotoStorePro/issues)
4. Contact: andy@andykemp.photography

## Additional Resources

- [WordPress Documentation](https://wordpress.org/support/)
- [Stripe Documentation](https://stripe.com/docs)
- [Azure Storage Documentation](https://docs.microsoft.com/en-us/azure/storage/)
- [Composer Documentation](https://getcomposer.org/doc/)

---

**Congratulations! Your PhotoStore Pro theme is now installed and ready to use!** 🎉
