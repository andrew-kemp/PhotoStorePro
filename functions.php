<?php
/**
 * PhotoStore Pro Theme Functions
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Load Composer autoloader for Stripe and Azure
require_once __DIR__ . '/vendor/autoload.php';

/**
 * Theme Setup
 */
function andykemp_photography_setup() {
    // Add theme support
    add_theme_support('title-tag');
    add_theme_support('post-thumbnails');
    add_theme_support('custom-logo');
    add_theme_support('custom-background');
    add_theme_support('custom-header');
    add_theme_support('html5', array('search-form', 'comment-form', 'comment-list', 'gallery', 'caption'));
    add_theme_support('customize-selective-refresh-widgets');
    
    // Enable excerpts for pages (for gallery descriptions)
    add_post_type_support('page', 'excerpt');
    
    // Register navigation menus
    register_nav_menus(array(
        'primary' => __('Primary Menu', 'andykemp-photography'),
        'portfolio' => __('Portfolio Menu', 'andykemp-photography'),
    ));
    
    // Add image sizes for portfolio
    add_image_size('portfolio-thumb', 400, 300, true);
    add_image_size('portfolio-large', 800, 600, true);
    add_image_size('hero-image', 1920, 1080, true);
}
add_action('after_setup_theme', 'andykemp_photography_setup');

/**
 * Azure Storage Configuration and Functions
 */

// Azure Storage Settings - Move these to WordPress options or environment variables
function get_azure_storage_config() {
    $account_name = get_option('azure_storage_account_name', '');
    $account_key = get_option('azure_storage_account_key', '');
    $container_name = get_option('azure_storage_container_name', 'photos');
    $sas_url = get_option('azure_storage_sas_url', '');
    $sas_token = get_option('azure_storage_sas_token', '');
    
    // Prioritize access key method if available
    if (!empty($account_name) && !empty($account_key) && !empty($container_name)) {
        return array(
            'account_name' => $account_name,
            'account_key' => $account_key,
            'sas_token' => '',
            'container_name' => $container_name,
            'endpoint' => '',
            'enabled' => get_option('enable_azure_storage', 0),
            'sas_url' => '',
            'use_sas_url' => false
        );
    }
    
    // Fallback to SAS URL method if access key not available
    if (!empty($sas_url)) {
        $parsed = parse_url($sas_url);
        $parsed_account_name = '';
        $parsed_container_name = '';
        $parsed_sas_token = '';
        
        if ($parsed) {
            // Extract account name from hostname
            if (!empty($parsed['host']) && preg_match('/^([^.]+)\.blob\.core\.windows\.net$/', $parsed['host'], $matches)) {
                $parsed_account_name = $matches[1];
            }
            // Extract container name from path
            if (!empty($parsed['path'])) {
                $parsed_container_name = ltrim($parsed['path'], '/');
            }
            // Extract SAS token from query
            if (!empty($parsed['query'])) {
                $parsed_sas_token = $parsed['query'];
            }
        }
        
        return array(
            'account_name' => $parsed_account_name,
            'account_key' => '',
            'sas_token' => $parsed_sas_token,
            'container_name' => $parsed_container_name,
            'endpoint' => '',
            'enabled' => get_option('enable_azure_storage', 0),
            'sas_url' => $sas_url,
            'use_sas_url' => true
        );
    }
    
    // Return empty/default configuration
    return array(
        'account_name' => '',
        'account_key' => '',
        'sas_token' => '',
        'container_name' => 'photos',
        'endpoint' => '',
        'enabled' => get_option('enable_azure_storage', 0),
        'sas_url' => '',
        'use_sas_url' => false
    );
}

/**
 * Generate Azure Storage SAS URL for secure access
 */
function generate_azure_sas_url($blob_name, $account_name, $account_key, $container_name, $permissions = 'r', $expiry_hours = 24) {
    $current_time = new DateTime('now', new DateTimeZone('UTC'));
    $expiry_time = clone $current_time;
    $expiry_time->add(new DateInterval('PT' . $expiry_hours . 'H'));
    
    // Format timestamps for Azure SAS
    $signed_start = $current_time->format('Y-m-d\TH:i:s\Z');
    $signed_expiry = $expiry_time->format('Y-m-d\TH:i:s\Z');
    
    $canonical_resource = "/blob/{$account_name}/{$container_name}/{$blob_name}";
    $signed_version = '2024-11-04'; // Use latest stable API version
    $signed_protocol = 'https';
    $signed_resource = 'b'; // blob
    
    // Build string to sign according to Azure Blob Storage SAS format
    // Format for version 2024-11-04:
    // StringToSign = signedpermissions + "\n" +  
    //                signedstart + "\n" +  
    //                signedexpiry + "\n" +  
    //                canonicalizedresource + "\n" +  
    //                signedidentifier + "\n" +  
    //                signedIP + "\n" +  
    //                signedProtocol + "\n" +  
    //                signedversion + "\n" +  
    //                signedResource + "\n" +
    //                signedSnapshotTime + "\n" +
    //                signedEncryptionScope + "\n" +
    //                rscc + "\n" +  
    //                rscd + "\n" +  
    //                rsce + "\n" +  
    //                rscl + "\n" +  
    //                rsct
    
    $string_to_sign = 
        $permissions . "\n" .
        $signed_start . "\n" .
        $signed_expiry . "\n" .
        $canonical_resource . "\n" .
        "\n" .  // signedidentifier
        "\n" .  // signedIP
        $signed_protocol . "\n" .
        $signed_version . "\n" .
        $signed_resource . "\n" .
        "\n" .  // signedSnapshotTime
        "\n" .  // signedEncryptionScope
        "\n" .  // rscc (Cache-Control)
        "\n" .  // rscd (Content-Disposition)
        "\n" .  // rsce (Content-Encoding)
        "\n" .  // rscl (Content-Language)
        "";     // rsct (Content-Type) - no trailing newline
    
    // Generate signature
    $decoded_key = base64_decode($account_key);
    $signature = base64_encode(hash_hmac('sha256', $string_to_sign, $decoded_key, true));
    
    // URL encode the blob name properly (encode each path segment)
    $blob_parts = explode('/', $blob_name);
    $encoded_parts = array_map('rawurlencode', $blob_parts);
    $encoded_blob = implode('/', $encoded_parts);
    
    // Build URL with query parameters - NO ENCODING on values that are already raw strings
    // Only the signature needs URL encoding since it's base64 and may contain special chars
    $url = "https://{$account_name}.blob.core.windows.net/{$container_name}/{$encoded_blob}?" .
           "sp=" . $permissions . 
           "&st=" . $signed_start . 
           "&se=" . $signed_expiry . 
           "&spr=" . $signed_protocol . 
           "&sv=" . $signed_version . 
           "&sr=" . $signed_resource . 
           "&sig=" . urlencode($signature);
    
    // Debug logging
    error_log('Generated Azure SAS URL for blob: ' . $blob_name);
    error_log('String to sign: ' . str_replace("\n", "\\n", substr($string_to_sign, 0, 200)));
    
    return $url;
}

/**
 * Upload file to Azure Blob Storage using SAS token
 */
function upload_to_azure_blob($file_path, $blob_name, $content_type = 'application/octet-stream') {
    $config = get_azure_storage_config();
    
    if (empty($config['account_name'])) {
        error_log('Azure Storage account name not configured');
        return false;
    }
    
    $account_name = $config['account_name'];
    $container_name = $config['container_name'];
    
    // Check if we have a SAS URL, SAS token, or account key
    if (!empty($config['use_sas_url']) && !empty($config['sas_url'])) {
        // Use the original SAS URL directly - this preserves the exact signature
        $original_sas_url = $config['sas_url'];
        $parsed_url = parse_url($original_sas_url);
        
        // Replace the blob name in the path
        $container_path = $parsed_url['path']; // e.g., "/andykempphotography"  
        $new_path = $container_path . '/' . $blob_name;
        
        // Reconstruct URL with new blob path
        $url = $parsed_url['scheme'] . '://' . $parsed_url['host'] . $new_path . '?' . $parsed_url['query'];
        
        $content = file_get_contents($file_path);
        
        // HTTP headers for SAS URL upload
        $headers = array(
            "x-ms-blob-type: BlockBlob",
            "Content-Type: {$content_type}",
            "Content-Length: " . strlen($content)
        );
        
        error_log("Azure upload - Using original SAS URL method");
        error_log("Azure upload - URL: " . substr($url, 0, 100) . "...");
        
    } else if (!empty($config['sas_token'])) {
        // Use SAS token approach
        $sas_token = $config['sas_token'];
        
        // Important: Don't re-encode the SAS token, use it exactly as provided
        // The SAS token should already be properly encoded from Azure
        $sas_token = ltrim($sas_token, '?'); // Remove leading ? if present
        
        // Build the full URL with SAS token - don't encode it further
        $url = "https://{$account_name}.blob.core.windows.net/{$container_name}/{$blob_name}?" . $sas_token;
        
        $content = file_get_contents($file_path);
        
        // HTTP headers for SAS token upload (minimal headers needed)
        $headers = array(
            "x-ms-blob-type: BlockBlob",
            "Content-Type: {$content_type}",
            "Content-Length: " . strlen($content)
        );
        
        // Log the attempt for debugging
        error_log("Azure upload attempt - URL: https://{$account_name}.blob.core.windows.net/{$container_name}/{$blob_name}");
        error_log("Azure upload - Content length: " . strlen($content));
        error_log("Azure upload - SAS token start: " . substr($sas_token, 0, 50) . "...");
        error_log("Azure upload - SAS token end: ..." . substr($sas_token, -20));
        
    } else if (!empty($config['account_key'])) {
        // Use account key approach (original code)
        $account_key = $config['account_key'];
        $url = "https://{$account_name}.blob.core.windows.net/{$container_name}/{$blob_name}";
        
        $content = file_get_contents($file_path);
        $content_length = strlen($content);
        
        $date = gmdate('D, d M Y H:i:s T');
        $version = '2020-08-04';
        
        // Create authorization header
        $string_to_sign = "PUT\n\n\n{$content_length}\n\n{$content_type}\n\n\n\n\n\n\nx-ms-blob-type:BlockBlob\nx-ms-date:{$date}\nx-ms-version:{$version}\n/{$account_name}/{$container_name}/{$blob_name}";
        
        $signature = base64_encode(hash_hmac('sha256', $string_to_sign, base64_decode($account_key), true));
        $authorization = "SharedKey {$account_name}:{$signature}";
        
        // HTTP headers
        $headers = array(
            "Content-Type: {$content_type}",
            "Content-Length: {$content_length}",
            "x-ms-date: {$date}",
            "x-ms-version: {$version}",
            "x-ms-blob-type: BlockBlob",
            "Authorization: {$authorization}"
        );
    } else {
        error_log('Azure Storage: No SAS token or account key configured');
        return false;
    }
    
    // Make the request
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PUT');
    curl_setopt($ch, CURLOPT_POSTFIELDS, $content);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
    curl_setopt($ch, CURLOPT_TIMEOUT, 300); // 5 minute timeout for large files
    curl_setopt($ch, CURLOPT_VERBOSE, false); // Disable verbose for now
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_error = curl_error($ch);
    $curl_info = curl_getinfo($ch);
    curl_close($ch);
    
    // Log detailed information for debugging - make it more visible
    error_log("=== AZURE UPLOAD DEBUG ===");
    error_log("URL: " . substr($url, 0, 100) . "... (truncated)");
    error_log("HTTP Code: {$http_code}");
    error_log("Content Length: " . strlen($content));
    error_log("Headers: " . print_r($headers, true));
    
    if ($curl_error) {
        error_log("cURL Error: {$curl_error}");
    }
    
    // Show first 1000 chars of response for debugging
    if ($response) {
        error_log("Azure Response: " . substr($response, 0, 1000));
    } else {
        error_log("Azure Response: (empty)");
    }
    error_log("=== END AZURE DEBUG ===");
    
    if ($curl_error) {
        error_log("Azure Blob upload cURL error: {$curl_error}");
        return false;
    }
    
    if ($http_code >= 200 && $http_code < 300) {
        error_log("Azure Blob upload successful for: {$blob_name}");
        return array(
            'success' => true,
            'blob_url' => "https://{$account_name}.blob.core.windows.net/{$container_name}/{$blob_name}",
            'blob_name' => $blob_name
        );
    } else {
        error_log("Azure Blob upload failed with HTTP code: {$http_code}, Response: {$response}");
        return array(
            'success' => false,
            'http_code' => $http_code,
            'error_details' => $response,
            'curl_error' => $curl_error
        );
    }
}

/**
 * Get public URL for Azure blob (without SAS token for thumbnails/watermarked images)
 */
function get_azure_blob_public_url($blob_name) {
    $config = get_azure_storage_config();
    if (empty($config['account_name'])) {
        return false;
    }
    
    return "https://{$config['account_name']}.blob.core.windows.net/{$config['container_name']}/{$blob_name}";
}

/**
 * Handle Azure upload for store photo
 */
function handle_azure_upload_for_photo($file_path, $unique_name, $extension) {
    if (!get_option('enable_azure_storage', 0)) {
        return false;
    }
    
    try {
        $mime_type = wp_check_filetype($file_path);
        $content_type = $mime_type['type'] ? $mime_type['type'] : 'application/octet-stream';
        $blob_name = 'originals/' . $unique_name . '.' . $extension;
        $azure_result = upload_to_azure_blob($file_path, $blob_name, $content_type);
        
        if ($azure_result && $azure_result['success']) {
            // Store Azure blob info for later use
            $azure_photos = get_option('azure_stored_photos', array());
            $azure_photos[$unique_name] = array(
                'blob_url' => $azure_result['blob_url'],
                'blob_name' => $azure_result['blob_name'],
                'uploaded_at' => current_time('mysql'),
                'original_filename' => basename($file_path)
            );
            update_option('azure_stored_photos', $azure_photos);
            
            // Delete local original after successful Azure upload
            if (file_exists($file_path)) {
                unlink($file_path);
                error_log("Deleted local original: " . basename($file_path) . " after Azure upload");
            }
            
            error_log("Successfully uploaded " . basename($file_path) . " to Azure Storage as {$blob_name}");
            return true;
        } else {
            error_log("Failed to upload " . basename($file_path) . " to Azure Storage");
            return false;
        }
    } catch (Exception $e) {
        error_log('Azure upload error for ' . basename($file_path) . ': ' . $e->getMessage());
        return false;
    }
}

/**
 * Handle portfolio toggle for photos
 */
function handle_portfolio_toggle($photo_name, $action) {
    $photo_meta = get_option('store_photo_meta', array());
    
    if (!isset($photo_meta[$photo_name])) {
        $photo_meta[$photo_name] = array();
    }
    
    $photo_meta[$photo_name]['show_in_portfolio'] = ($action === 'add');
    
    update_option('store_photo_meta', $photo_meta);
    
    add_action('admin_notices', function() use ($action, $photo_name) {
        $message = $action === 'add' ? "Photo '{$photo_name}' added to portfolio." : "Photo '{$photo_name}' removed from portfolio.";
        echo '<div class="notice notice-success"><p>' . esc_html($message) . '</p></div>';
    });
}

/**
 * Handle bulk portfolio updates
 */
function handle_bulk_portfolio_update($photo_names, $action) {
    $photo_meta = get_option('store_photo_meta', array());
    $updated_count = 0;
    
    foreach ($photo_names as $photo_name) {
        if (!isset($photo_meta[$photo_name])) {
            $photo_meta[$photo_name] = array();
        }
        
        $photo_meta[$photo_name]['show_in_portfolio'] = ($action === 'add');
        $updated_count++;
    }
    
    update_option('store_photo_meta', $photo_meta);
    
    add_action('admin_notices', function() use ($action, $updated_count) {
        $action_text = $action === 'add' ? 'added to' : 'removed from';
        echo '<div class="notice notice-success"><p>' . esc_html($updated_count) . ' photo(s) ' . esc_html($action_text) . ' portfolio.</p></div>';
    });
}

/**
 * Handle photo metadata updates (tags, captions, etc.)
 */
function handle_photo_meta_update($photo_name, $post_data) {
    $photo_meta = get_option('store_photo_meta', array());
    
    if (!isset($photo_meta[$photo_name])) {
        $photo_meta[$photo_name] = array();
    }
    
    // Update caption
    if (isset($post_data['photo_caption'])) {
        $photo_meta[$photo_name]['caption'] = sanitize_textarea_field(wp_unslash($post_data['photo_caption']));
    }
    
    // Update tags
    if (isset($post_data['photo_tags'])) {
        $tags = array_map('trim', explode(',', $post_data['photo_tags']));
        $tags = array_filter($tags); // Remove empty tags
        $photo_meta[$photo_name]['tags'] = $tags;
    }
    
    // Update orientation
    if (isset($post_data['photo_orientation'])) {
        $photo_meta[$photo_name]['orientation'] = sanitize_text_field($post_data['photo_orientation']);
    }
    
    update_option('store_photo_meta', $photo_meta);
    
    add_action('admin_notices', function() use ($photo_name) {
        echo '<div class="notice notice-success"><p>Photo metadata updated for ' . esc_html($photo_name) . '.</p></div>';
    });
}

/**
 * Handle Azure upload for existing photos
 */
function handle_existing_photo_azure_upload($photo_name) {
    $photos = get_store_photos();
    $target_photo = null;
    
    foreach ($photos as $photo) {
        if ($photo['unique_name'] === $photo_name) {
            $target_photo = $photo;
            break;
        }
    }
    
    if (!$target_photo) {
        add_action('admin_notices', function() use ($photo_name) {
            echo '<div class="notice notice-error"><p>Photo ' . esc_html($photo_name) . ' not found.</p></div>';
        });
        return;
    }
    
    if (!get_option('enable_azure_storage', 0)) {
        add_action('admin_notices', function() {
            echo '<div class="notice notice-error"><p>Azure Storage is not enabled. Please enable it in Store Settings.</p></div>';
        });
        return;
    }
    
    $file_info = pathinfo($target_photo['path']);
    $extension = $file_info['extension'];
    
    if (handle_azure_upload_for_photo($target_photo['path'], $photo_name, $extension)) {
        add_action('admin_notices', function() use ($photo_name) {
            echo '<div class="notice notice-success"><p>Successfully uploaded ' . esc_html($photo_name) . ' to Azure Storage!</p></div>';
        });
    } else {
        add_action('admin_notices', function() use ($photo_name) {
            echo '<div class="notice notice-error"><p>Failed to upload ' . esc_html($photo_name) . ' to Azure Storage. Check Azure settings and try again.</p></div>';
        });
    }
}

/**
 * Include Custom Blocks
 */
require_once get_template_directory() . '/blocks/featured-galleries.php';

/**
 * Enqueue Scripts and Styles
 */
function andykemp_photography_scripts() {
    // Enqueue stylesheet
    wp_enqueue_style('andykemp-photography-style', get_stylesheet_uri(), array(), '1.0.9');
    
    // Enqueue Google Fonts
    wp_enqueue_style('google-fonts', 'https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap', false);
    
    // Enqueue Font Awesome for social icons
    wp_enqueue_style('font-awesome', 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css', false);
    
    // Enqueue custom JavaScript
    wp_enqueue_script('andykemp-photography-script', get_template_directory_uri() . '/assets/js/theme.js', array('jquery'), '1.0.0', true);
    // Galleries script (filtering + simple lightbox)
    wp_enqueue_script('andykemp-galleries', get_template_directory_uri() . '/assets/js/galleries.js', array(), '1.0.3', true);
    
    // Localize script for theme customizer options
    wp_localize_script('andykemp-photography-script', 'themeOptions', array(
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('theme_nonce')
    ));
    
    // Localize ajaxurl for galleries.js (for favorite tracking)
    wp_localize_script('andykemp-galleries', 'ajaxData', array(
        'ajaxurl' => admin_url('admin-ajax.php')
    ));
}
add_action('wp_enqueue_scripts', 'andykemp_photography_scripts');

/**
 * Register Widget Areas
 */
function andykemp_photography_widgets_init() {
    register_sidebar(array(
        'name' => __('Footer Widget Area', 'andykemp-photography'),
        'id' => 'footer-widgets',
        'description' => __('Add widgets here to appear in your footer.', 'andykemp-photography'),
        'before_widget' => '<section id="%1$s" class="widget %2$s">',
        'after_widget' => '</section>',
        'before_title' => '<h3 class="widget-title">',
        'after_title' => '</h3>',
    ));
    
    register_sidebar(array(
        'name' => __('Homepage Content', 'andykemp-photography'),
        'id' => 'homepage-content',
        'description' => __('Add widgets here to appear on your homepage.', 'andykemp-photography'),
        'before_widget' => '<section id="%1$s" class="widget %2$s">',
        'after_widget' => '</section>',
        'before_title' => '<h2 class="widget-title">',
        'after_title' => '</h2>',
    ));
}
add_action('widgets_init', 'andykemp_photography_widgets_init');

/**
 * Customizer Settings
 */
function andykemp_photography_customize_register($wp_customize) {
    
    // Hero Section
    $wp_customize->add_section('hero_section', array(
        'title' => __('Hero Section', 'andykemp-photography'),
        'priority' => 30,
    ));
    
    // Hero Background Image
    $wp_customize->add_setting('hero_background_image', array(
        'default' => '',
        'sanitize_callback' => 'esc_url_raw',
    ));
    
    $wp_customize->add_control(new WP_Customize_Image_Control($wp_customize, 'hero_background_image', array(
        'label' => __('Hero Background Image', 'andykemp-photography'),
        'section' => 'hero_section',
        'settings' => 'hero_background_image',
    )));
    
    // Site Tagline Override
    $wp_customize->add_setting('custom_tagline', array(
        'default' => get_bloginfo('description'),
        'sanitize_callback' => 'sanitize_text_field',
    ));
    
    $wp_customize->add_control('custom_tagline', array(
        'label' => __('Custom Tagline', 'andykemp-photography'),
        'section' => 'hero_section',
        'type' => 'text',
    ));
    
    // Social Media Section - Moved to WP-Admin menu
    // Use WP-Admin > Social Media instead
    /*
    $wp_customize->add_section('social_media', array(
        'title' => __('Social Media', 'andykemp-photography'),
        'priority' => 40,
    ));
    
    // Social media links
    $social_networks = array(
        'instagram' => 'Instagram',
        'flickr' => 'Flickr',
        'youtube' => 'YouTube',
        'facebook' => 'Facebook',
        'twitter' => 'Twitter/X',
        'linkedin' => 'LinkedIn',
        'pinterest' => 'Pinterest',
        'behance' => 'Behance',
        'vimeo' => 'Vimeo'
    );
    
    foreach ($social_networks as $network => $label) {
        $wp_customize->add_setting('social_' . $network, array(
            'default' => '',
            'sanitize_callback' => 'esc_url_raw',
        ));
        
        $wp_customize->add_control('social_' . $network, array(
            'label' => sprintf(__('%s URL', 'andykemp-photography'), $label),
            'section' => 'social_media',
            'type' => 'url',
        ));
    }
    */
    
    // Theme Options
    $wp_customize->add_section('theme_options', array(
        'title' => __('Theme Options', 'andykemp-photography'),
        'priority' => 50,
    ));
    
    // Default Theme Mode
    $wp_customize->add_setting('default_theme_mode', array(
        'default' => 'light',
        'sanitize_callback' => 'andykemp_photography_sanitize_theme_mode',
    ));
    
    $wp_customize->add_control('default_theme_mode', array(
        'label' => __('Default Theme Mode', 'andykemp-photography'),
        'section' => 'theme_options',
        'type' => 'select',
        'choices' => array(
            'light' => __('Light Mode', 'andykemp-photography'),
            'dark' => __('Dark Mode', 'andykemp-photography'),
        ),
    ));
}
add_action('customize_register', 'andykemp_photography_customize_register');

/**
 * Sanitize theme mode
 */
function andykemp_photography_sanitize_theme_mode($input) {
    $valid = array('light', 'dark');
    return in_array($input, $valid) ? $input : 'light';
}

/**
 * Get Social Media Links
 */
function andykemp_photography_get_social_links() {
    $social_networks = array(
        'instagram' => array('icon' => 'fab fa-instagram', 'label' => 'Instagram'),
        'flickr' => array('icon' => 'fab fa-flickr', 'label' => 'Flickr'),
        'youtube' => array('icon' => 'fab fa-youtube', 'label' => 'YouTube'),
        'facebook' => array('icon' => 'fab fa-facebook-f', 'label' => 'Facebook'),
        'twitter' => array('icon' => 'fab fa-x-twitter', 'label' => 'Twitter/X'),
        'linkedin' => array('icon' => 'fab fa-linkedin-in', 'label' => 'LinkedIn'),
        'pinterest' => array('icon' => 'fab fa-pinterest-p', 'label' => 'Pinterest'),
        'behance' => array('icon' => 'fab fa-behance', 'label' => 'Behance'),
        'vimeo' => array('icon' => 'fab fa-vimeo-v', 'label' => 'Vimeo')
    );
    
    $social_links = array();
    foreach ($social_networks as $network => $data) {
        $url = get_theme_mod('social_' . $network);
        if (!empty($url)) {
            $social_links[$network] = array(
                'url' => $url,
                'icon' => $data['icon'],
                'label' => $data['label']
            );
        }
    }
    
    return $social_links;
}

/**
 * Custom Walker for Navigation Menu
 */
class AndyKemp_Walker_Nav_Menu extends Walker_Nav_Menu {
    
    function start_lvl(&$output, $depth = 0, $args = null) {
        $indent = str_repeat("\t", $depth);
        $output .= "\n$indent<ul class=\"sub-menu\">\n";
    }
    
    function end_lvl(&$output, $depth = 0, $args = null) {
        $indent = str_repeat("\t", $depth);
        $output .= "$indent</ul>\n";
    }
    
    function start_el(&$output, $item, $depth = 0, $args = null, $id = 0) {
        $indent = ($depth) ? str_repeat("\t", $depth) : '';
        
        $classes = empty($item->classes) ? array() : (array) $item->classes;
        $classes[] = 'menu-item-' . $item->ID;
        
        // Check if this item has children
        $has_children = in_array('menu-item-has-children', $classes);
        
        $class_names = join(' ', apply_filters('nav_menu_css_class', array_filter($classes), $item, $args));
        $class_names = $class_names ? ' class="' . esc_attr($class_names) . '"' : '';
        
        $id = apply_filters('nav_menu_item_id', 'menu-item-' . $item->ID, $item, $args);
        $id = $id ? ' id="' . esc_attr($id) . '"' : '';
        
        $output .= $indent . '<li' . $id . $class_names .'>';
        
        $attributes = ! empty($item->attr_title) ? ' title="' . esc_attr($item->attr_title) .'"' : '';
        $attributes .= ! empty($item->target) ? ' target="' . esc_attr($item->target) .'"' : '';
        $attributes .= ! empty($item->xfn) ? ' rel="' . esc_attr($item->xfn) .'"' : '';
        $attributes .= ! empty($item->url) ? ' href="' . esc_attr($item->url) .'"' : '';
        
        $item_output = isset($args->before) ? $args->before : '';
        $item_output .= '<a' . $attributes .'>';
        $item_output .= (isset($args->link_before) ? $args->link_before : '') . apply_filters('the_title', $item->title, $item->ID) . (isset($args->link_after) ? $args->link_after : '');
        $item_output .= '</a>';
        
        // Add mobile sub-menu toggle button if this item has children
        if ($has_children) {
            $item_output .= '<button class="mobile-submenu-toggle" aria-label="Toggle ' . esc_attr($item->title) . ' submenu"><i class="fas fa-chevron-down"></i></button>';
        }
        
        $item_output .= isset($args->after) ? $args->after : '';
        
        $output .= apply_filters('walker_nav_menu_start_el', $item_output, $item, $depth, $args);
    }
    
    function end_el(&$output, $item, $depth = 0, $args = null) {
        $output .= "</li>\n";
    }
}

/**
 * Add gallery-specific image size for the galleries page
 */
function andykemp_photography_gallery_image_sizes() {
    add_image_size('gallery-thumb', 600, 375, true); // 16:10 aspect ratio for galleries page
}
add_action('after_setup_theme', 'andykemp_photography_gallery_image_sizes');

/**
 * Dynamically add gallery submenu items to the Galleries menu
 */
function add_gallery_submenu_items($items, $args) {
    // Only add to primary menu
    if ($args->theme_location != 'primary') {
        return $items;
    }
    
    $galleries = function_exists('get_all_galleries') ? get_all_galleries() : array();
    
    if (empty($galleries)) {
        return $items;
    }
    
    // Find the Galleries menu item
    $parent_id = null;
    foreach ($items as $item) {
        if (strtolower($item->title) === 'galleries' || stripos($item->url, '/gallery') !== false) {
            $parent_id = $item->ID;
            $item->classes[] = 'menu-item-has-children';
            break;
        }
    }
    
    if (!$parent_id) {
        return $items;
    }
    
    // Add each gallery as a submenu item
    $menu_order = 1000;
    foreach ($galleries as $slug => $gallery) {
        $menu_item = new stdClass();
        $menu_item->ID = 'gallery-' . $slug;
        $menu_item->db_id = 'gallery-' . $slug;
        $menu_item->menu_item_parent = $parent_id;
        $menu_item->title = $gallery['name'];
        $menu_item->url = home_url('/galleries/' . $slug . '/');
        $menu_item->classes = array('menu-item', 'menu-item-type-custom', 'menu-item-object-custom');
        $menu_item->menu_order = $menu_order++;
        $menu_item->target = '';
        $menu_item->attr_title = '';
        $menu_item->xfn = '';
        
        $items[] = $menu_item;
    }
    
    return $items;
}
add_filter('wp_nav_menu_objects', 'add_gallery_submenu_items', 10, 2);

/**
 * Custom function to get gallery pages for easier management
 * You can use this to get all gallery pages programmatically
 */
function andykemp_get_gallery_pages($parent_id = null) {
    $args = array(
        'post_type' => 'page',
        'post_status' => 'publish',
        'posts_per_page' => -1,
        'orderby' => 'menu_order title',
        'order' => 'ASC',
        'meta_query' => array(
            array(
                'key' => '_wp_page_template',
                'value' => array('page-gallery.php', 'page-galleries.php'),
                'compare' => 'NOT IN'
            )
        )
    );
    
    if ($parent_id) {
        $args['post_parent'] = $parent_id;
    }
    
    return get_posts($args);
}

/**
 * Get Latest Gallery Pages
 * Returns the most recently updated gallery pages with featured images
 */
function andykemp_photography_get_latest_galleries($limit = 3, $parent_id = 0) {
    $args = array(
        'post_type' => 'page',
        'posts_per_page' => $limit,
        'post_status' => 'publish',
        'orderby' => 'modified',
        'order' => 'DESC',
        'meta_query' => array(
            array(
                'key' => '_thumbnail_id',
                'compare' => 'EXISTS'
            )
        ),
        // Exclude main pages like home, about, contact
        'post__not_in' => array(
            get_option('page_on_front'), // Homepage
            get_option('page_for_posts'), // Blog page
        )
    );
    
    // If parent page is specified, get only child pages
    if ($parent_id > 0) {
        $args['post_parent'] = $parent_id;
        // Get child pages directly without filtering since we have a specific parent
        return get_posts($args);
    }
    
    // Original auto-detection logic for when no parent is specified
    $galleries = get_posts($args);
    
    // Filter out pages that don't look like galleries
    $filtered_galleries = array();
    foreach ($galleries as $gallery) {
        // Skip if it's a main navigation page or doesn't have content that suggests it's a gallery
        $slug = $gallery->post_name;
        $title = strtolower($gallery->post_title);
        
        // Skip common non-gallery pages
        if (in_array($slug, array('about', 'contact', 'home', 'blog'))) {
            continue;
        }
        
        // Include if it has gallery-like characteristics
        if (has_post_thumbnail($gallery->ID) && 
            (strpos($title, 'gallery') !== false || 
             strpos($title, 'collection') !== false || 
             strpos($slug, 'galleries') !== false ||
             get_post_meta($gallery->ID, '_wp_page_template', true) === 'page-galleries.php')) {
            $filtered_galleries[] = $gallery;
        }
    }
    
    return array_slice($filtered_galleries, 0, $limit);
}

/**
 * Latest Galleries Widget
 */
class Latest_Galleries_Widget extends WP_Widget {

    public function __construct() {
        parent::__construct(
            'latest_galleries_widget',
            __('Latest Galleries', 'andykemp-photography'),
            array('description' => __('Display your latest gallery pages with featured images.', 'andykemp-photography'))
        );
    }

    public function widget($args, $instance) {
        $title = !empty($instance['title']) ? $instance['title'] : __('Latest Galleries', 'andykemp-photography');
        $subtitle = !empty($instance['subtitle']) ? $instance['subtitle'] : __('Discover my most recent photographic work', 'andykemp-photography');
        $number = !empty($instance['number']) ? absint($instance['number']) : 3;
        $parent_page = !empty($instance['parent_page']) ? absint($instance['parent_page']) : 0;
        $show_cta = !empty($instance['show_cta']) ? $instance['show_cta'] : true;
        $cta_text = !empty($instance['cta_text']) ? $instance['cta_text'] : __('View All Galleries', 'andykemp-photography');
        $cta_url = !empty($instance['cta_url']) ? $instance['cta_url'] : home_url('/galleries/');

        echo $args['before_widget'];

        $latest_galleries = andykemp_photography_get_latest_galleries($number, $parent_page);

        if (!empty($latest_galleries)) : ?>

        <div class="latest-galleries-widget">
            <div class="container">
                <?php if ($title) : ?>
                <h2><?php echo esc_html($title); ?></h2>
                <?php endif; ?>
                
                <?php if ($subtitle) : ?>
                <p class="section-subtitle"><?php echo esc_html($subtitle); ?></p>
                <?php endif; ?>
                
                <div class="galleries-grid">
                    <?php foreach ($latest_galleries as $gallery) : 
                        $gallery_url = get_permalink($gallery->ID);
                        $gallery_title = get_the_title($gallery->ID);
                        $gallery_excerpt = get_the_excerpt($gallery->ID);
                        $featured_image_url = get_the_post_thumbnail_url($gallery->ID, 'portfolio-large');
                        
                        // Fallback excerpt if none exists
                        if (empty($gallery_excerpt)) {
                            $content = wp_trim_words(strip_tags($gallery->post_content), 20, '...');
                            $gallery_excerpt = !empty($content) ? $content : 'Explore this stunning collection of photographs.';
                        }
                    ?>
                    
                    <article class="gallery-card">
                        <a href="<?php echo esc_url($gallery_url); ?>" class="gallery-card-link">
                            <?php if ($featured_image_url) : ?>
                            <div class="gallery-card-image">
                                <img src="<?php echo esc_url($featured_image_url); ?>" 
                                     alt="<?php echo esc_attr($gallery_title); ?>" 
                                     loading="lazy">
                                <div class="gallery-card-overlay">
                                    <span class="view-gallery">View Gallery</span>
                                </div>
                            </div>
                            <?php endif; ?>
                            
                            <div class="gallery-card-content">
                                <h3 class="gallery-card-title"><?php echo esc_html($gallery_title); ?></h3>
                                <p class="gallery-card-excerpt"><?php echo esc_html($gallery_excerpt); ?></p>
                                <span class="gallery-card-date">Updated: <?php echo get_the_modified_date('M j, Y', $gallery->ID); ?></span>
                            </div>
                        </a>
                    </article>
                    
                    <?php endforeach; ?>
                </div>
                
                <?php if ($show_cta && $cta_text && $cta_url) : ?>
                <div class="galleries-cta">
                    <a href="<?php echo esc_url($cta_url); ?>" class="btn btn-primary"><?php echo esc_html($cta_text); ?></a>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <?php else : ?>

        <!-- Fallback if no galleries found -->
        <div class="latest-galleries-widget">
            <div class="container">
                <?php if ($title) : ?>
                <h2><?php echo esc_html($title); ?></h2>
                <?php endif; ?>
                
                <p class="section-subtitle">Gallery setup in progress</p>
                
                <div class="gallery-setup-notice">
                    <h3>Getting Started with Galleries</h3>
                    <p>To display your latest galleries here:</p>
                    <ol>
                        <li>Create new pages for each gallery collection</li>
                        <li>Add featured images to each gallery page</li>
                        <li>Add excerpts describing each collection</li>
                        <li>Your most recently updated galleries will automatically appear here</li>
                    </ol>
                    <a href="<?php echo admin_url('edit.php?post_type=page'); ?>" class="btn btn-primary">Create Gallery Pages</a>
                </div>
            </div>
        </div>

        <?php endif;

        echo $args['after_widget'];
    }

    public function form($instance) {
        $title = !empty($instance['title']) ? $instance['title'] : __('Latest Galleries', 'andykemp-photography');
        $subtitle = !empty($instance['subtitle']) ? $instance['subtitle'] : __('Discover my most recent photographic work', 'andykemp-photography');
        $number = !empty($instance['number']) ? absint($instance['number']) : 3;
        $parent_page = !empty($instance['parent_page']) ? absint($instance['parent_page']) : 0;
        $show_cta = !empty($instance['show_cta']) ? $instance['show_cta'] : true;
        $cta_text = !empty($instance['cta_text']) ? $instance['cta_text'] : __('View All Galleries', 'andykemp-photography');
        $cta_url = !empty($instance['cta_url']) ? $instance['cta_url'] : home_url('/galleries/');
        ?>
        
        <p>
            <label for="<?php echo esc_attr($this->get_field_id('title')); ?>"><?php _e('Title:', 'andykemp-photography'); ?></label>
            <input class="widefat" id="<?php echo esc_attr($this->get_field_id('title')); ?>" name="<?php echo esc_attr($this->get_field_name('title')); ?>" type="text" value="<?php echo esc_attr($title); ?>">
        </p>
        
        <p>
            <label for="<?php echo esc_attr($this->get_field_id('subtitle')); ?>"><?php _e('Subtitle:', 'andykemp-photography'); ?></label>
            <input class="widefat" id="<?php echo esc_attr($this->get_field_id('subtitle')); ?>" name="<?php echo esc_attr($this->get_field_name('subtitle')); ?>" type="text" value="<?php echo esc_attr($subtitle); ?>">
        </p>
        
        <p>
            <label for="<?php echo esc_attr($this->get_field_id('parent_page')); ?>"><?php _e('Parent Page (optional):', 'andykemp-photography'); ?></label>
            <select class="widefat" id="<?php echo esc_attr($this->get_field_id('parent_page')); ?>" name="<?php echo esc_attr($this->get_field_name('parent_page')); ?>">
                <option value="0" <?php selected($parent_page, 0); ?>><?php _e('All pages (auto-detect galleries)', 'andykemp-photography'); ?></option>
                <?php
                $pages = get_pages(array('sort_column' => 'post_title'));
                foreach ($pages as $page) {
                    echo '<option value="' . $page->ID . '"' . selected($parent_page, $page->ID, false) . '>' . esc_html($page->post_title) . '</option>';
                }
                ?>
            </select>
            <small><?php _e('Select a parent page to show only its child pages (e.g., select "Galleries" to show only gallery child pages)', 'andykemp-photography'); ?></small>
        </p>
        
        <p>
            <label for="<?php echo esc_attr($this->get_field_id('number')); ?>"><?php _e('Number of galleries to show:', 'andykemp-photography'); ?></label>
            <input class="tiny-text" id="<?php echo esc_attr($this->get_field_id('number')); ?>" name="<?php echo esc_attr($this->get_field_name('number')); ?>" type="number" step="1" min="1" max="6" value="<?php echo esc_attr($number); ?>">
        </p>
        
        <p>
            <input class="checkbox" type="checkbox" <?php checked($show_cta); ?> id="<?php echo esc_attr($this->get_field_id('show_cta')); ?>" name="<?php echo esc_attr($this->get_field_name('show_cta')); ?>">
            <label for="<?php echo esc_attr($this->get_field_id('show_cta')); ?>"><?php _e('Show "View All" button', 'andykemp-photography'); ?></label>
        </p>
        
        <p>
            <label for="<?php echo esc_attr($this->get_field_id('cta_text')); ?>"><?php _e('Button Text:', 'andykemp-photography'); ?></label>
            <input class="widefat" id="<?php echo esc_attr($this->get_field_id('cta_text')); ?>" name="<?php echo esc_attr($this->get_field_name('cta_text')); ?>" type="text" value="<?php echo esc_attr($cta_text); ?>">
        </p>
        
        <p>
            <label for="<?php echo esc_attr($this->get_field_id('cta_url')); ?>"><?php _e('Button URL:', 'andykemp-photography'); ?></label>
            <input class="widefat" id="<?php echo esc_attr($this->get_field_id('cta_url')); ?>" name="<?php echo esc_attr($this->get_field_name('cta_url')); ?>" type="url" value="<?php echo esc_attr($cta_url); ?>">
        </p>
        
        <?php
    }

    public function update($new_instance, $old_instance) {
        $instance = array();
        $instance['title'] = (!empty($new_instance['title'])) ? sanitize_text_field($new_instance['title']) : '';
        $instance['subtitle'] = (!empty($new_instance['subtitle'])) ? sanitize_text_field($new_instance['subtitle']) : '';
        $instance['number'] = (!empty($new_instance['number'])) ? absint($new_instance['number']) : 3;
        $instance['parent_page'] = (!empty($new_instance['parent_page'])) ? absint($new_instance['parent_page']) : 0;
        $instance['show_cta'] = (!empty($new_instance['show_cta'])) ? 1 : 0;
        $instance['cta_text'] = (!empty($new_instance['cta_text'])) ? sanitize_text_field($new_instance['cta_text']) : '';
        $instance['cta_url'] = (!empty($new_instance['cta_url'])) ? esc_url_raw($new_instance['cta_url']) : '';
        
        return $instance;
    }
}

// Register the widget
function register_latest_galleries_widget() {
    register_widget('Latest_Galleries_Widget');
}
add_action('widgets_init', 'register_latest_galleries_widget');

/**
 * Photo Store Functions
 */

/**
 * Enqueue store scripts on store page
 */
function enqueue_store_scripts() {
    if (is_page_template('page-store.php')) {
        wp_enqueue_script('store-script', get_template_directory_uri() . '/assets/js/store.js', array('jquery'), '1.0.2', true);
        
        // Pass pricing data to JavaScript
        $pricing = get_store_pricing_settings();
        $currency_symbol = get_currency_symbol($pricing['currency']);
        
        $pricing_data = array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('theme_nonce'),
            'currency_symbol' => $currency_symbol,
            'prices' => array(
                'digital' => floatval($pricing['price_digital']),
                'print-unframed' => floatval($pricing['price_print_unframed']),
                'print-framed' => floatval($pricing['price_print_unframed']) + floatval($pricing['price_frame_addon'])
            ),
            'panoramic_prices' => array(
                'digital' => floatval($pricing['price_digital']) + 10,
                'print-unframed' => floatval($pricing['price_print_unframed']) + 10,
                'print-framed' => floatval($pricing['price_print_unframed']) + floatval($pricing['price_frame_addon']) + 10
            ),
            'size_prices' => array(
                '6x4' => floatval($pricing['size_6x4']),
                '8x6' => floatval($pricing['size_8x6']),
                '10x8' => floatval($pricing['size_10x8']),
                '12x8' => floatval($pricing['size_12x8']),
                '16x12' => floatval($pricing['size_16x12']),
                '20x16' => floatval($pricing['size_20x16'])
            ),
            'pano_size_prices' => array(
                '12x4' => floatval($pricing['pano_size_12x4']),
                '18x6' => floatval($pricing['pano_size_18x6']),
                '24x8' => floatval($pricing['pano_size_24x8']),
                '36x12' => floatval($pricing['pano_size_36x12']),
                '48x16' => floatval($pricing['pano_size_48x16'])
            ),
            'postage_rate' => floatval($pricing['postage_cost']),
            'free_delivery_threshold' => floatval($pricing['free_delivery_threshold']),
            'panoramic_photos' => get_option('panoramic_photos', array())
        );
        
        wp_localize_script('store-script', 'storePricing', $pricing_data);
        wp_localize_script('store-script', 'ajaxData', array(
            'ajaxurl' => admin_url('admin-ajax.php')
        ));
    }
}
add_action('wp_enqueue_scripts', 'enqueue_store_scripts');

/**
 * Handle photo order submission
 */
function handle_photo_order_submission() {
    try {
        // Verify nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'theme_nonce')) {
            wp_send_json_error('Invalid nonce');
            return;
        }
        
        // Check if order_data exists
        if (!isset($_POST['order_data'])) {
            wp_send_json_error('No order data received');
            return;
        }
        
        // Get order data
        $order_data = json_decode(stripslashes($_POST['order_data']), true);
        
        if (!$order_data) {
            wp_send_json_error('Invalid order data JSON');
            return;
        }
        
        // Validate required fields
        $required_fields = ['customer.name', 'customer.email'];
        foreach ($required_fields as $field) {
            $keys = explode('.', $field);
            $value = $order_data;
            foreach ($keys as $key) {
                if (!isset($value[$key])) {
                    wp_send_json_error('Missing field: ' . $field);
                    return;
                }
                $value = $value[$key];
            }
            if (empty($value)) {
                wp_send_json_error('Empty required field: ' . $field);
                return;
            }
        }
        
        // Check if physical prints require address
        $needs_address = false;
        if (isset($order_data['items']) && is_array($order_data['items'])) {
            foreach ($order_data['items'] as $item) {
                if (isset($item['printType']) && $item['printType'] !== 'digital') {
                    $needs_address = true;
                    break;
                }
            }
        }
        
        if ($needs_address) {
            $address_fields = ['customer.address.line1', 'customer.address.city', 'customer.address.postcode'];
            foreach ($address_fields as $field) {
                $keys = explode('.', $field);
                $value = $order_data;
                foreach ($keys as $key) {
                    if (!isset($value[$key])) {
                        wp_send_json_error('Missing address field: ' . $field);
                        return;
                    }
                    $value = $value[$key];
                }
                if (empty($value)) {
                    wp_send_json_error('Empty address field: ' . $field);
                    return;
                }
            }
        }
        
        // Generate order ID
        $order_id = 'AKP-' . date('Ymd') . '-' . substr(md5(time() . rand()), 0, 6);
        
        // Save order to database
        save_order_to_database($order_id, $order_data);
        
        // Send emails
        $admin_email_sent = send_order_admin_email($order_id, $order_data);
        $customer_email_sent = send_order_customer_email($order_id, $order_data);
        
        if ($admin_email_sent && $customer_email_sent) {
            wp_send_json_success(array('order_id' => $order_id));
        } else {
            wp_send_json_error('Failed to send email - Admin: ' . ($admin_email_sent ? 'OK' : 'FAIL') . ', Customer: ' . ($customer_email_sent ? 'OK' : 'FAIL'));
        }
    } catch (Exception $e) {
        wp_send_json_error('Server error: ' . $e->getMessage());
    } catch (Error $e) {
        wp_send_json_error('PHP error: ' . $e->getMessage());
    }
}
add_action('wp_ajax_submit_photo_order', 'handle_photo_order_submission');
add_action('wp_ajax_nopriv_submit_photo_order', 'handle_photo_order_submission');

/**
 * Send order email to admin
 */
function send_order_admin_email($order_id, $order_data) {
    $admin_email = get_option('admin_email');
    $site_name = get_bloginfo('name');
    
    $subject = sprintf('[%s] New Photo Order - %s', $site_name, $order_id);
    
    // Get photo metadata for UUIDs and URLs
    $photo_meta = get_option('store_photo_meta', array());
    $azure_photos = get_option('azure_stored_photos', array());
    $upload_dir = wp_upload_dir();
    $store_url = $upload_dir['baseurl'] . '/store-photos';
    
    // Build HTML email
    $message = '<html><body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333;">';
    $message .= '<h2 style="color: #0073aa;">New Photo Order Received</h2>';
    $message .= '<p><strong>Order ID:</strong> ' . esc_html($order_id) . '</p>';
    $message .= '<p><strong>Date:</strong> ' . date('j F Y, g:i a') . '</p>';
    
    // Customer details
    $message .= '<h3 style="color: #0073aa; border-bottom: 2px solid #0073aa; padding-bottom: 5px;">Customer Details</h3>';
    $message .= '<p><strong>Name:</strong> ' . esc_html($order_data['customer']['name']) . '<br>';
    $message .= '<strong>Email:</strong> ' . esc_html($order_data['customer']['email']) . '<br>';
    if (!empty($order_data['customer']['phone'])) {
        $message .= '<strong>Phone:</strong> ' . esc_html($order_data['customer']['phone']) . '<br>';
    }
    $message .= '</p>';
    
    // Address if needed
    if (!empty($order_data['customer']['address']['line1'])) {
        $message .= '<h3 style="color: #0073aa; border-bottom: 2px solid #0073aa; padding-bottom: 5px;">Delivery Address</h3>';
        $message .= '<p>';
        $message .= esc_html($order_data['customer']['address']['line1']) . '<br>';
        if (!empty($order_data['customer']['address']['line2'])) {
            $message .= esc_html($order_data['customer']['address']['line2']) . '<br>';
        }
        $message .= esc_html($order_data['customer']['address']['city']) . '<br>';
        $message .= esc_html($order_data['customer']['address']['postcode']) . '<br>';
        $message .= esc_html($order_data['customer']['address']['country']);
        $message .= '</p>';
    }
    
    // Order items table
    $message .= '<h3 style="color: #0073aa; border-bottom: 2px solid #0073aa; padding-bottom: 5px;">Order Items</h3>';
    $message .= '<table style="width: 100%; border-collapse: collapse; margin: 20px 0;">';
    $message .= '<thead><tr style="background-color: #0073aa; color: white;">';
    $message .= '<th style="padding: 12px; text-align: left; border: 1px solid #ddd;">Photo Caption</th>';
    $message .= '<th style="padding: 12px; text-align: left; border: 1px solid #ddd;">Unique ID</th>';
    $message .= '<th style="padding: 12px; text-align: left; border: 1px solid #ddd;">Size</th>';
    $message .= '<th style="padding: 12px; text-align: left; border: 1px solid #ddd;">Framed</th>';
    $message .= '<th style="padding: 12px; text-align: left; border: 1px solid #ddd;">Photo URL</th>';
    $message .= '<th style="padding: 12px; text-align: right; border: 1px solid #ddd;">Price</th>';
    $message .= '</tr></thead><tbody>';
    
    foreach ($order_data['items'] as $item) {
        $unique_name = $item['uniqueName'];
        
        // Use the unique_name (short ID) instead of the UUID for display
        $display_id = $unique_name;
        
        // Determine photo URL (Azure if available, otherwise local)
        $photo_url = '#';
        if (isset($azure_photos[$unique_name]['blob_url'])) {
            $photo_url = $azure_photos[$unique_name]['blob_url'];
            $url_label = 'Azure';
        } else {
            // Check if local file exists
            $local_file = $upload_dir['basedir'] . '/store-photos/' . $unique_name . '.jpg';
            if (file_exists($local_file)) {
                $photo_url = $store_url . '/' . $unique_name . '.jpg';
                $url_label = 'Local';
            } else {
                $url_label = 'N/A';
            }
        }
        
        $framed = ($item['printType'] === 'print-framed') ? 'Yes' : 'No';
        $size = ($item['printType'] === 'digital') ? 'N/A' : $item['printSize'];
        
        $message .= '<tr style="border-bottom: 1px solid #ddd;">';
        $message .= '<td style="padding: 12px; border: 1px solid #ddd;">' . esc_html($item['title']) . '</td>';
        $message .= '<td style="padding: 12px; border: 1px solid #ddd; font-family: monospace; font-size: 12px;">' . esc_html($display_id) . '</td>';
        $message .= '<td style="padding: 12px; border: 1px solid #ddd;">' . esc_html($size) . '</td>';
        $message .= '<td style="padding: 12px; border: 1px solid #ddd;">' . esc_html($framed) . '</td>';
        $message .= '<td style="padding: 12px; border: 1px solid #ddd;"><a href="' . esc_url($photo_url) . '" style="color: #0073aa;">' . $url_label . '</a></td>';
        $message .= '<td style="padding: 12px; text-align: right; border: 1px solid #ddd;">£' . number_format($item['price'], 2) . '</td>';
        $message .= '</tr>';
    }
    
    $message .= '</tbody></table>';
    
    // Totals
    $message .= '<table style="width: 300px; margin-left: auto; margin-top: 20px; border-collapse: collapse;">';
    $message .= '<tr><td style="padding: 8px;"><strong>Subtotal:</strong></td><td style="text-align: right; padding: 8px;">£' . number_format($order_data['totals']['subtotal'], 2) . '</td></tr>';
    $message .= '<tr><td style="padding: 8px;"><strong>Postage:</strong></td><td style="text-align: right; padding: 8px;">£' . number_format($order_data['totals']['postage'], 2) . '</td></tr>';
    $message .= '<tr style="border-top: 2px solid #333;"><td style="padding: 8px;"><strong>Total:</strong></td><td style="text-align: right; padding: 8px;"><strong>£' . number_format($order_data['totals']['total'], 2) . '</strong></td></tr>';
    $message .= '</table>';
    
    // Special instructions
    if (!empty($order_data['specialInstructions'])) {
        $message .= '<h3 style="color: #0073aa; border-bottom: 2px solid #0073aa; padding-bottom: 5px;">Special Instructions</h3>';
        $message .= '<p>' . nl2br(esc_html($order_data['specialInstructions'])) . '</p>';
    }
    
    // Quick action link to mark as processing
    $action_token = md5($order_id . wp_salt('auth') . 'quick_action');
    $action_url = add_query_arg([
        'action' => 'quick_order_processing',
        'order_id' => $order_id,
        'token' => $action_token,
    ], admin_url('admin.php'));
    
    $message .= '<div style="margin: 30px 0; padding: 20px; background: #f0f7ff; border-left: 4px solid #0073aa; border-radius: 4px;">';
    $message .= '<h3 style="margin-top: 0; color: #0073aa;">Quick Actions</h3>';
    $message .= '<p><a href="' . esc_url($action_url) . '" style="display: inline-block; background: #0073aa; color: white; padding: 12px 24px; text-decoration: none; border-radius: 4px; font-weight: bold;">✓ Mark as Processing</a></p>';
    $message .= '<p style="font-size: 12px; color: #666; margin-bottom: 0;">Click to move this order from Pending to Processing and notify the customer.</p>';
    $message .= '</div>';
    
    $message .= '</body></html>';
    
    // Send HTML email
    $headers = array('Content-Type: text/html; charset=UTF-8');
    return wp_mail($admin_email, $subject, $message, $headers);
}

/**
 * Send confirmation email to customer
 */
function send_order_customer_email($order_id, $order_data) {
    $customer_email = $order_data['customer']['email'];
    $site_name = get_bloginfo('name');
    $site_url = home_url();
    $site_tagline = get_theme_mod('custom_tagline', get_bloginfo('description'));
    
    $subject = sprintf('Order Confirmation - %s - %s', $order_id, $site_name);
    
    // Get logo
    $logo_id = get_theme_mod('custom_logo');
    $logo_url = '';
    if ($logo_id) {
        $logo_url = wp_get_attachment_image_url($logo_id, 'full');
    }
    
    // Get hero background image
    $hero_image = get_theme_mod('hero_background_image');
    if (!$hero_image && has_custom_header()) {
        $hero_image = get_header_image();
    } elseif (!$hero_image) {
        $hero_image = get_template_directory_uri() . '/assets/images/hero-bg.jpg';
    }
    
    // Get social media links
    $social_links = andykemp_photography_get_social_links();
    $social_html = '';
    if (!empty($social_links)) {
        $social_html = '<div style="margin-top: 15px; text-align: center;">';
        foreach ($social_links as $platform => $data) {
            $social_html .= '<a href="' . esc_url($data['url']) . '" style="display: inline-block; margin: 0 8px; width: 40px; height: 40px; background: rgba(255,255,255,0.15); border-radius: 50%; text-align: center; line-height: 40px; color: #fff; text-decoration: none; font-size: 18px;">';
            $social_html .= '<i class="' . esc_attr($data['icon']) . '"></i>';
            $social_html .= '</a>';
        }
        $social_html .= '</div>';
    }
    
    // Create order tracking token
    $tracking_token = md5($order_id . $customer_email . wp_salt('auth'));
    
    // Get the order status page ID or use home URL
    $order_status_page = get_page_by_path('order-status');
    $base_url = $order_status_page ? get_permalink($order_status_page->ID) : home_url();
    
    $tracking_url = add_query_arg([
        'order_id' => $order_id,
        'email' => urlencode($customer_email),
        'token' => $tracking_token
    ], $base_url);
    
    // Store tracking token
    update_option('order_tracking_' . $order_id, [
        'token' => $tracking_token,
        'email' => $customer_email,
        'created' => time()
    ]);
    
    // Split site title into two lines (same as header)
    $site_title_html = '';
    $parts = explode(' ', trim($site_name));
    if (count($parts) >= 3) {
        $last_word = array_pop($parts);
        $first_part = implode(' ', $parts);
        $site_title_html = '<div style="line-height: 1.1; margin: 10px 0;">';
        $site_title_html .= '<div style="font-size: 36px; font-weight: 300; letter-spacing: 3px; color: #fff;">' . esc_html($first_part) . '</div>';
        $site_title_html .= '<div style="font-size: 36px; font-weight: 300; letter-spacing: 3px; color: #fff;">' . esc_html($last_word) . '</div>';
        $site_title_html .= '</div>';
    } elseif (count($parts) == 2) {
        $site_title_html = '<div style="line-height: 1.1; margin: 10px 0;">';
        $site_title_html .= '<div style="font-size: 36px; font-weight: 300; letter-spacing: 3px; color: #fff;">' . esc_html($parts[0]) . '</div>';
        $site_title_html .= '<div style="font-size: 36px; font-weight: 300; letter-spacing: 3px; color: #fff;">' . esc_html($parts[1]) . '</div>';
        $site_title_html .= '</div>';
    } else {
        $site_title_html = '<div style="font-size: 36px; font-weight: 300; letter-spacing: 3px; line-height: 1.1; margin: 10px 0; color: #fff;">' . esc_html($site_name) . '</div>';
    }
    
    // Get payment settings
    $enable_bank = get_option('order_enable_bank', '1');
    $bank_name = get_option('order_bank_name', '');
    $bank_sort_code = get_option('order_bank_sort_code', '');
    $bank_account = get_option('order_bank_account', '');
    $enable_paypal = get_option('order_enable_paypal', '1');
    $paypal_email = get_option('order_paypal_email', '');
    $custom_instructions = get_option('order_payment_instructions', '');
    
    // Start HTML email
    $message = '<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light dark">
    <meta name="supported-color-schemes" content="light dark">
    <style>
        :root {
            color-scheme: light dark;
            supported-color-schemes: light dark;
        }
        body { 
            margin: 0; 
            padding: 0; 
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            background-color: #f4f4f4;
        }
        .email-container {
            max-width: 600px;
            margin: 0 auto;
            background: #ffffff;
        }
        .header {
            background-image: url(' . esc_url($hero_image) . ');
            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
            position: relative;
            padding: 60px 20px;
            text-align: center;
            color: #ffffff;
        }
        .header::before {
            content: "";
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.5);
            z-index: 1;
        }
        .site-branding {
            position: relative;
            z-index: 2;
            display: inline-block;
            text-align: center;
        }
        .logo {
            width: 120px;
            height: 120px;
            margin: 0 auto 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 3px solid rgba(255,255,255,0.3);
            border-radius: 50%;
            background: rgba(0,0,0,0.5);
            padding: 0;
            overflow: hidden;
        }
        .logo img {
            width: 80px;
            height: 80px;
            object-fit: contain;
            display: block;
        }
        .site-title {
            color: #ffffff;
            margin: 10px 0;
            font-size: 36px;
            font-weight: 300;
            letter-spacing: 3px;
            line-height: 1.1;
            text-shadow: 0 2px 10px rgba(0,0,0,0.7);
        }
        .site-tagline {
            color: #ffffff;
            font-size: 14px;
            font-weight: 300;
            letter-spacing: 2px;
            text-transform: uppercase;
            margin: 5px 0 15px;
            text-shadow: 0 2px 8px rgba(0,0,0,0.6);
        }
        .social-icons {
            margin-top: 15px;
        }
        .social-icon {
            display: inline-block;
            margin: 0 8px;
            width: 40px;
            height: 40px;
            background: rgba(255,255,255,0.15);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.2);
            border-radius: 50%;
            text-align: center;
            line-height: 40px;
            color: #fff;
            text-decoration: none;
            font-size: 18px;
            transition: all 0.3s ease;
        }
        .tracking-button {
            display: inline-block;
            background: #667eea;
            color: #ffffff !important;
            padding: 14px 30px;
            border-radius: 25px;
            text-decoration: none;
            font-weight: 600;
            margin: 20px 0;
            font-size: 16px;
        }
        .tracking-button:hover {
            background: #764ba2;
        }
        .order-confirmation-title {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 20px;
            text-align: center;
            font-size: 24px;
            font-weight: 600;
        }
        .content {
            padding: 40px 30px;
        }
        .order-id-badge {
            display: inline-block;
            background: #f0f0f0;
            padding: 8px 16px;
            border-radius: 20px;
            font-weight: 600;
            color: #333;
            margin: 20px 0;
        }
        .section {
            margin: 30px 0;
        }
        .section-title {
            font-size: 18px;
            font-weight: 600;
            color: #333;
            margin-bottom: 15px;
            border-bottom: 2px solid #667eea;
            padding-bottom: 8px;
        }
        .order-items-table {
            width: 100%;
            border-collapse: collapse;
            margin: 20px 0;
        }
        .order-items-table th {
            background: #f8f9fa;
            padding: 12px;
            text-align: left;
            font-weight: 600;
            color: #555;
            border-bottom: 2px solid #dee2e6;
        }
        .order-items-table td {
            padding: 12px;
            border-bottom: 1px solid #e9ecef;
        }
        .photo-id {
            font-family: "Courier New", monospace;
            background: #f8f9fa;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 11px;
            color: #666;
        }
        .totals-table {
            width: 100%;
            margin: 20px 0;
        }
        .totals-table td {
            padding: 8px;
            text-align: right;
        }
        .totals-table .total-row {
            font-size: 18px;
            font-weight: 600;
            color: #667eea;
            border-top: 2px solid #333;
            padding-top: 12px;
        }
        .payment-box {
            background: #f8f9fa;
            border-left: 4px solid #667eea;
            padding: 20px;
            margin: 20px 0;
            border-radius: 4px;
        }
        .payment-method {
            margin: 15px 0;
        }
        .payment-method h4 {
            margin: 0 0 10px 0;
            color: #667eea;
        }
        .payment-details {
            background: white;
            padding: 12px;
            border-radius: 4px;
            font-family: monospace;
            font-size: 13px;
        }
        .paypal-button {
            display: inline-block;
            background: #0070ba;
            color: white !important;
            padding: 12px 30px;
            border-radius: 25px;
            text-decoration: none;
            font-weight: 600;
            margin: 10px 0;
        }
        .address-box {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 4px;
            margin: 15px 0;
        }
        .footer {
            background: #333;
            color: #ffffff;
            padding: 30px;
            text-align: center;
            font-size: 14px;
        }
        .footer a {
            color: #667eea;
            text-decoration: none;
        }
        @media (prefers-color-scheme: dark) {
            .email-container {
                background: #1a1a1a;
            }
            .content {
                color: #e0e0e0;
            }
            .section-title {
                color: #e0e0e0;
            }
            .order-items-table th {
                background: #2a2a2a;
                color: #e0e0e0;
            }
            .order-items-table td {
                color: #e0e0e0;
                border-bottom-color: #333;
            }
            .photo-id {
                background: #2a2a2a;
                color: #b0b0b0;
            }
            .payment-box {
                background: #2a2a2a;
            }
            .payment-details {
                background: #1a1a1a;
                color: #e0e0e0;
            }
            .address-box {
                background: #2a2a2a;
                color: #e0e0e0;
            }
        }
    </style>
</head>
<body>
    <div class="email-container">
        <div class="header">
            <div class="site-branding">';
    
    if ($logo_url) {
        $message .= '<div class="logo"><img src="' . esc_url($logo_url) . '" alt="' . esc_attr($site_name) . '"></div>';
    }
    
    $message .= $site_title_html;
    
    if ($site_tagline) {
        $message .= '<p class="site-tagline">' . esc_html($site_tagline) . '</p>';
    }
    
    $message .= $social_html;
    
    $message .= '</div>
        </div>
        
        <div class="order-confirmation-title" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); background-color: #667eea; color: white; padding: 20px; text-align: center; font-size: 24px; font-weight: 600;">
            ✨ Order Confirmation
        </div>
        
        <div class="content">
            <p style="font-size: 16px; color: #555;">Dear ' . esc_html($order_data['customer']['name']) . ',</p>
            <p style="font-size: 16px; line-height: 1.6;">' . esc_html(wp_unslash(get_option('store_order_confirmation_message', 'Thank you for your order! I\'m delighted that you\'ve chosen one of my photographs.'))) . ' Here are your order details:</p>
            
            <div style="text-align: center;">
                <span class="order-id-badge">Order #' . esc_html($order_id) . '</span>
                <p style="color: #999; font-size: 14px;">' . date('l, j F Y \a\t g:i A') . '</p>
                <p style="margin: 20px 0;">
                    <a href="' . esc_url($tracking_url) . '" style="display: inline-block; background: #667eea; color: #ffffff; padding: 14px 30px; border-radius: 25px; text-decoration: none; font-weight: 600; font-size: 16px;">Track Your Order</a>
                </p>
                <p style="color: #666; font-size: 13px; font-style: italic;">Click the button above to view your order status and updates</p>
            </div>
            
            <div class="section">
                <h2 class="section-title">📸 Your Photos</h2>
                <table class="order-items-table">
                    <thead>
                        <tr>
                            <th>Photo</th>
                            <th>Details</th>
                            <th style="text-align: right;">Price</th>
                        </tr>
                    </thead>
                    <tbody>';
    
    foreach ($order_data['items'] as $item) {
        $print_type = format_print_type($item['printType']);
        $size_info = $item['printType'] === 'digital' ? 'Digital Download' : $item['printSize'];
        $framed = ($item['printType'] === 'print-framed') ? ' (Framed)' : '';
        
        $message .= '<tr>
                            <td>
                                <strong>' . esc_html($item['title']) . '</strong><br>
                                <span class="photo-id">ID: ' . esc_html($item['uniqueName']) . '</span>
                            </td>
                            <td>
                                ' . esc_html($print_type) . '<br>
                                <span style="color: #666;">' . esc_html($size_info) . esc_html($framed) . '</span>
                            </td>
                            <td style="text-align: right; font-weight: 600;">£' . number_format($item['price'], 2) . '</td>
                        </tr>';
    }
    
    $message .= '</tbody>
                </table>
                
                <table class="totals-table">
                    <tr>
                        <td><strong>Subtotal:</strong></td>
                        <td>£' . number_format($order_data['totals']['subtotal'], 2) . '</td>
                    </tr>
                    <tr>
                        <td><strong>Postage:</strong></td>
                        <td>£' . number_format($order_data['totals']['postage'], 2) . '</td>
                    </tr>
                    <tr class="total-row">
                        <td><strong>Total:</strong></td>
                        <td><strong>£' . number_format($order_data['totals']['total'], 2) . '</strong></td>
                    </tr>
                </table>
            </div>
            
            <div class="section">
                <h2 class="section-title">💳 Payment Information</h2>
                <div class="payment-box">';
    
    $has_bank = ($enable_bank === '1' && $bank_name && $bank_sort_code && $bank_account);
    $has_paypal = ($enable_paypal === '1' && $paypal_email);
    
    if ($has_bank) {
        $message .= '<div class="payment-method">
                        <h4>🏦 Bank Transfer</h4>
                        <div class="payment-details">
                            <strong>Account Name:</strong> ' . esc_html($bank_name) . '<br>
                            <strong>Sort Code:</strong> ' . esc_html($bank_sort_code) . '<br>
                            <strong>Account Number:</strong> ' . esc_html($bank_account) . '<br>
                            <strong>Reference:</strong> ' . esc_html($order_id) . '
                        </div>
                    </div>';
    }
    
    if ($has_bank && $has_paypal) {
        $message .= '<p style="text-align: center; margin: 20px 0; color: #999;"><strong>OR</strong></p>';
    }
    
    if ($has_paypal) {
        // Create PayPal payment link with order number and amount
        $paypal_url = 'https://www.paypal.com/cgi-bin/webscr?' . http_build_query([
            'cmd' => '_xclick',
            'business' => $paypal_email,
            'amount' => number_format($order_data['totals']['total'], 2, '.', ''),
            'currency_code' => 'GBP',
            'item_name' => 'Order ' . $order_id,
            'no_shipping' => $order_data['totals']['postage'] > 0 ? '2' : '1',
            'return' => $site_url,
            'cancel_return' => $site_url,
        ]);
        
        $message .= '<div class="payment-method">
                        <h4>💙 PayPal</h4>
                        <p style="text-align: center;">
                            <a href="' . esc_url($paypal_url) . '" class="paypal-button">
                                Pay £' . number_format($order_data['totals']['total'], 2) . ' with PayPal
                            </a>
                        </p>
                        <p style="text-align: center; font-size: 13px; color: #666;">
                            <strong>PayPal Email:</strong> ' . esc_html($paypal_email) . '<br>
                            <span style="font-family: monospace;">Reference: ' . esc_html($order_id) . '</span>
                        </p>
                    </div>';
    }
    
    if (!$has_bank && !$has_paypal) {
        $message .= '<p style="text-align: center; color: #666;">Payment details will be provided separately.</p>';
    }
    
    if ($custom_instructions) {
        $message .= '<div style="margin-top: 15px; padding: 12px; background: white; border-radius: 4px; font-size: 14px;">
                        ' . nl2br(esc_html($custom_instructions)) . '
                    </div>';
    }
    
    $message .= '<p style="margin-top: 20px; font-size: 14px;"><em>💡 Your order will be processed once payment is received.</em></p>
                </div>
            </div>';
    
    if ($order_data['totals']['postage'] > 0) {
        $message .= '<div class="section">
                <h2 class="section-title">📦 Delivery Address</h2>
                <div class="address-box">
                    ' . esc_html($order_data['customer']['address']['line1']) . '<br>';
        
        if (!empty($order_data['customer']['address']['line2'])) {
            $message .= esc_html($order_data['customer']['address']['line2']) . '<br>';
        }
        
        $message .= esc_html($order_data['customer']['address']['city']) . '<br>
                    ' . esc_html($order_data['customer']['address']['postcode']) . '<br>
                    ' . esc_html($order_data['customer']['address']['country']) . '
                </div>
                <p style="font-size: 14px; color: #666;">📮 Your prints will be carefully packaged and posted to the address above.</p>
            </div>';
    } else {
        $message .= '<div class="section">
                <p style="background: #e8f5e9; padding: 15px; border-radius: 4px; border-left: 4px solid #4caf50;">
                    📧 <strong>Digital Order:</strong> Your digital downloads will be emailed to you once payment is received.
                </p>
            </div>';
    }
    
    $message .= '</div>
        
        <div class="footer">
            <p style="margin: 0 0 10px 0;"><strong>Thank you for your order!</strong></p>
            <p style="margin: 0; font-size: 13px; color: #999;">
                If you have any questions, please don\'t hesitate to contact us.
            </p>
            <p style="margin: 15px 0 0 0;">
                <a href="' . esc_url($site_url) . '" style="color: #667eea;">' . esc_html($site_name) . '</a>
            </p>
        </div>
    </div>
</body>
</html>';
    
    $headers = ['Content-Type: text/html; charset=UTF-8'];
    return wp_mail($customer_email, $subject, $message, $headers);
    
    return wp_mail($customer_email, $subject, $message);
}

/**
 * Format print type for display
 */
function format_print_type($print_type) {
    switch ($print_type) {
        case 'digital':
            return 'Digital Download';
        case 'print-unframed':
            return 'Print (Unframed)';
        case 'print-framed':
            return 'Print (Framed)';
        default:
            return 'Unknown';
    }
}

/**
 * Store Photo Management Functions
 */

/**
 * Get all photos from the store folder
 */
function get_store_photos() {
    $upload_dir = wp_upload_dir();
    $store_folder = $upload_dir['basedir'] . '/store-photos';
    $store_url = $upload_dir['baseurl'] . '/store-photos';
    
    // Create store folder if it doesn't exist
    if (!file_exists($store_folder)) {
        wp_mkdir_p($store_folder);
        
        // Create an index.html file to prevent directory browsing
        file_put_contents($store_folder . '/index.html', '<!-- Store Photos Directory -->');
        
        return array(); // Return empty array if folder was just created
    }
    
    $photos = array();
    $photo_titles = get_option('store_photo_titles', array());
    $photo_meta = get_option('store_photo_meta', array());
    $azure_photos = get_option('azure_stored_photos', array());
    
    // Build photo list from metadata (includes photos with originals deleted after Azure upload)
    foreach ($photo_meta as $unique_name => $meta) {
        $extension = isset($meta['extension']) ? $meta['extension'] : 'jpg';
        
        // Check for thumbnail (should always exist)
        $thumbnail_path = $store_folder . '/thumbs/' . $unique_name . '-thumb.' . $extension;
        $thumbnail_url = $store_url . '/thumbs/' . $unique_name . '-thumb.' . $extension;
        
        // Check for display version (watermarked or reduced quality)
        $display_path = $store_folder . '/display/' . $unique_name . '-display.' . $extension;
        $display_url = $store_url . '/display/' . $unique_name . '-display.' . $extension;
        
        // Check for original (may not exist if uploaded to Azure)
        $original_path = $store_folder . '/' . $unique_name . '.' . $extension;
        $original_url = $store_url . '/' . $unique_name . '.' . $extension;
        
        // Skip if neither thumbnail nor display version exists (photo was deleted)
        if (!file_exists($thumbnail_path) && !file_exists($display_path)) {
            continue;
        }
        
        // Use custom title if set, otherwise generate from filename
        $title = isset($photo_titles[$unique_name]) ? $photo_titles[$unique_name] : ucwords(str_replace(array('-', '_'), ' ', $unique_name));
        
        // Check Azure URL
        $azure_url = null;
        if (isset($azure_photos[$unique_name])) {
            $config = get_azure_storage_config();
            if (!empty($config['account_name']) && !empty($config['account_key'])) {
                $azure_url = generate_azure_sas_url(
                    $azure_photos[$unique_name]['blob_name'],
                    $config['account_name'],
                    $config['account_key'],
                    $config['container_name'],
                    'r',
                    1
                );
            }
        }
        
        $photos[] = array(
            'unique_name' => $unique_name,
            'title' => $title,
            'filename' => isset($meta['filename']) ? $meta['filename'] : $unique_name . '.' . $extension,
            'url' => file_exists($original_path) ? $original_url : $display_url,
            'full_url' => $azure_url ? $azure_url : (file_exists($original_path) ? $original_url : $display_url),
            'local_url' => file_exists($original_path) ? $original_url : $display_url,
            'azure_url' => $azure_url,
            'display_url' => file_exists($display_path) ? $display_url : $thumbnail_url,
            'thumbnail_url' => file_exists($thumbnail_path) ? $thumbnail_url : $display_url,
            'path' => file_exists($original_path) ? $original_path : $display_path,
            'size' => file_exists($thumbnail_path) ? filesize($thumbnail_path) : 0,
            'modified' => isset($meta['upload_time']) ? $meta['upload_time'] : 0,
            'upload_time' => isset($meta['upload_time']) ? $meta['upload_time'] : 0,
            'in_azure' => !empty($azure_url)
        );
    }
    
    // Sort by upload time (newest first)
    usort($photos, function($a, $b) {
        return $b['upload_time'] - $a['upload_time'];
    });
    
    return $photos;
}

/**
 * Create thumbnail for store photo
 */
function create_store_photo_thumbnail($image_path, $unique_name) {
    $upload_dir = wp_upload_dir();
    $thumbs_folder = $upload_dir['basedir'] . '/store-photos/thumbs';
    $thumbs_url = $upload_dir['baseurl'] . '/store-photos/thumbs';
    
    // Create thumbs folder if it doesn't exist
    if (!file_exists($thumbs_folder)) {
        wp_mkdir_p($thumbs_folder);
        file_put_contents($thumbs_folder . '/index.html', '<!-- Thumbnails Directory -->');
    }
    
    $file_info = pathinfo($image_path);
    $extension = $file_info['extension'];
    $thumb_filename = $unique_name . '-thumb.' . $extension;
    $thumb_path = $thumbs_folder . '/' . $thumb_filename;
    $thumb_url = $thumbs_url . '/' . $thumb_filename;
    
    // Check if thumbnail already exists and is newer than original
    if (file_exists($thumb_path) && filemtime($thumb_path) >= filemtime($image_path)) {
        return array(
            'path' => $thumb_path,
            'url' => $thumb_url
        );
    }
    
    // Load WordPress image functions
    if (!function_exists('wp_get_image_editor')) {
        require_once ABSPATH . 'wp-admin/includes/image.php';
    }
    
    // Create thumbnail using WordPress image editor
    $image_editor = wp_get_image_editor($image_path);
    
    if (!is_wp_error($image_editor)) {
        // Resize to 400x300 (same as portfolio-thumb from original theme)
        $image_editor->resize(400, 300, true);
        
        // Save the thumbnail
        $saved = $image_editor->save($thumb_path);
        
        if (!is_wp_error($saved)) {
            return array(
                'path' => $thumb_path,
                'url' => $thumb_url
            );
        }
    }
    
    // If thumbnail creation failed, return original image
    $original_url = $upload_dir['baseurl'] . '/store-photos/' . basename($image_path);
    return array(
        'path' => $image_path,
        'url' => $original_url
    );
}

/**
 * Create watermarked version of store photo
 */
function create_store_photo_watermark($image_path, $unique_name) {
    $upload_dir = wp_upload_dir();
    $watermark_folder = $upload_dir['basedir'] . '/store-photos/watermarked';
    $watermark_url = $upload_dir['baseurl'] . '/store-photos/watermarked';
    
    // Create watermarked folder if it doesn't exist
    if (!file_exists($watermark_folder)) {
        wp_mkdir_p($watermark_folder);
        file_put_contents($watermark_folder . '/index.html', '<!-- Watermarked Photos Directory -->');
    }
    
    $file_info = pathinfo($image_path);
    $extension = $file_info['extension'];
    $watermark_filename = $unique_name . '_watermarked.' . $extension;
    $watermark_path = $watermark_folder . '/' . $watermark_filename;
    $watermark_url_full = $watermark_url . '/' . $watermark_filename;
    
    // Check if watermarked version already exists and is newer than original
    if (file_exists($watermark_path) && filemtime($watermark_path) >= filemtime($image_path)) {
        return array(
            'path' => $watermark_path,
            'url' => $watermark_url_full
        );
    }
    
    // Check if watermark is configured
    $watermark_image_id = get_option('store_watermark_image_id', 0);
    if (!$watermark_image_id) {
        // No watermark configured, return original image
        error_log('No watermark configured');
        return array(
            'path' => $image_path,
            'url' => $upload_dir['baseurl'] . '/store-photos/' . basename($image_path)
        );
    }
    
    // Apply watermark using GD library (if watermark exists)
    $result = apply_watermark_to_photo($image_path, $watermark_path);
    
    if ($result) {
        error_log('Watermark applied successfully: ' . $watermark_path);
        return array(
            'path' => $watermark_path,
            'url' => $watermark_url_full
        );
    }
    
    // If watermark creation failed, return original image URL
    error_log('Watermark creation failed, using original image');
    return array(
        'path' => $image_path,
        'url' => $upload_dir['baseurl'] . '/store-photos/' . basename($image_path)
    );
}

/**
 * Apply watermark to photo using GD library
 */
function apply_watermark_to_photo($source_path, $output_path) {
    error_log('=== Starting watermark application ===');
    error_log('Source: ' . $source_path);
    error_log('Output: ' . $output_path);
    
    // Check if GD extension is available
    if (!extension_loaded('gd')) {
        error_log('GD extension not available for watermarking');
        return false;
    }
    
    // Get watermark settings
    $watermark_image_id = get_option('store_watermark_image_id', 0);
    $watermark_size_percent = get_option('store_watermark_size', 15); // Default 15%
    $watermark_position = get_option('store_watermark_position', 'center');
    $watermark_opacity = get_option('store_watermark_opacity', 80); // Default 80%
    
    error_log('Watermark ID: ' . $watermark_image_id);
    error_log('Watermark size: ' . $watermark_size_percent . '%');
    error_log('Watermark position: ' . $watermark_position);
    error_log('Watermark opacity: ' . $watermark_opacity . '%');
    
    // Check if watermark image is selected
    if (!$watermark_image_id) {
        error_log('No watermark image selected in store settings');
        return false;
    }
    
    // Get watermark file path
    $watermark_path = get_attached_file($watermark_image_id);
    if (!$watermark_path || !file_exists($watermark_path)) {
        error_log('Watermark file not found: ' . $watermark_path);
        return false;
    }
    
    error_log('Watermark file: ' . $watermark_path);
    
    // Get image info
    $source_info = getimagesize($source_path);
    $watermark_info = getimagesize($watermark_path);
    
    if (!$source_info || !$watermark_info) {
        error_log('Could not get image info for watermarking');
        error_log('Source info: ' . print_r($source_info, true));
        error_log('Watermark info: ' . print_r($watermark_info, true));
        return false;
    }
    
    error_log('Source dimensions: ' . $source_info[0] . 'x' . $source_info[1]);
    error_log('Watermark dimensions: ' . $watermark_info[0] . 'x' . $watermark_info[1]);
    
    // Create source image resource
    switch ($source_info[2]) {
        case IMAGETYPE_JPEG:
            $source = imagecreatefromjpeg($source_path);
            break;
        case IMAGETYPE_PNG:
            $source = imagecreatefrompng($source_path);
            break;
        case IMAGETYPE_GIF:
            $source = imagecreatefromgif($source_path);
            break;
        default:
            error_log('Unsupported source image type for watermarking: ' . $source_info[2]);
            return false;
    }
    
    // Create watermark image resource based on type
    switch ($watermark_info[2]) {
        case IMAGETYPE_JPEG:
            $watermark = imagecreatefromjpeg($watermark_path);
            break;
        case IMAGETYPE_PNG:
            $watermark = imagecreatefrompng($watermark_path);
            break;
        case IMAGETYPE_GIF:
            $watermark = imagecreatefromgif($watermark_path);
            break;
        default:
            error_log('Unsupported watermark image type: ' . $watermark_info[2]);
            return false;
    }
    
    if (!$source || !$watermark) {
        error_log('Failed to create image resources for watermarking');
        return false;
    }
    
    // Enable alpha blending on the source image for transparency support
    imagealphablending($source, true);
    imagesavealpha($source, true);
    
    // Calculate watermark size (percentage of image width)
    $source_width = imagesx($source);
    $source_height = imagesy($source);
    $watermark_width = imagesx($watermark);
    $watermark_height = imagesy($watermark);
    
    $new_watermark_width = (int)($source_width * ($watermark_size_percent / 100));
    $new_watermark_height = (int)($watermark_height * ($new_watermark_width / $watermark_width));
    
    // Create resized watermark with proper transparency support
    $resized_watermark = imagecreatetruecolor($new_watermark_width, $new_watermark_height);
    
    // Enable alpha blending and save alpha for transparency
    imagealphablending($resized_watermark, false);
    imagesavealpha($resized_watermark, true);
    
    // Create fully transparent background
    $transparent = imagecolorallocatealpha($resized_watermark, 0, 0, 0, 127);
    imagefill($resized_watermark, 0, 0, $transparent);
    
    // Enable blending for the copy operation
    imagealphablending($resized_watermark, true);
    
    // Resize watermark using imagecopyresampled for better transparency handling
    imagecopyresampled(
        $resized_watermark, $watermark,
        0, 0, 0, 0,
        $new_watermark_width, $new_watermark_height,
        $watermark_width, $watermark_height
    );
    
    // Disable alpha blending on resized watermark to preserve transparency
    imagealphablending($resized_watermark, false);
    imagesavealpha($resized_watermark, true);
    
    // Calculate position based on setting
    $padding = 20;
    switch ($watermark_position) {
        case 'center':
            $dest_x = ($source_width - $new_watermark_width) / 2;
            $dest_y = ($source_height - $new_watermark_height) / 2;
            break;
        case 'top-left':
            $dest_x = $padding;
            $dest_y = $padding;
            break;
        case 'top-right':
            $dest_x = $source_width - $new_watermark_width - $padding;
            $dest_y = $padding;
            break;
        case 'bottom-left':
            $dest_x = $padding;
            $dest_y = $source_height - $new_watermark_height - $padding;
            break;
        case 'bottom-right':
        default:
            $dest_x = $source_width - $new_watermark_width - $padding;
            $dest_y = $source_height - $new_watermark_height - $padding;
            break;
    }
    
    // Copy watermark onto source image with proper alpha transparency
    if (function_exists('imagecopymerge_alpha')) {
        imagecopymerge_alpha($source, $resized_watermark, $dest_x, $dest_y, 0, 0, $new_watermark_width, $new_watermark_height, $watermark_opacity);
    } else {
        // Fallback: Use custom alpha blending
        imagecopymergealpha($source, $resized_watermark, $dest_x, $dest_y, 0, 0, $new_watermark_width, $new_watermark_height, $watermark_opacity);
    }
    
    // Save the watermarked image
    $result = false;
    switch ($source_info[2]) {
        case IMAGETYPE_JPEG:
            $result = imagejpeg($source, $output_path, 85);
            break;
        case IMAGETYPE_PNG:
            $result = imagepng($source, $output_path, 6);
            break;
        case IMAGETYPE_GIF:
            $result = imagegif($source, $output_path);
            break;
    }
    
    // Clean up memory
    imagedestroy($source);
    imagedestroy($watermark);
    imagedestroy($resized_watermark);
    
    if (!$result) {
        error_log('Failed to save watermarked image: ' . $output_path);
    } else {
        error_log('Successfully saved watermarked image: ' . $output_path . ' (size: ' . filesize($output_path) . ' bytes)');
    }
    
    error_log('=== Watermark application complete ===');
    
    return $result;
}

/**
 * Custom alpha blending function for PNG transparency
 */
function imagecopymergealpha($dst_im, $src_im, $dst_x, $dst_y, $src_x, $src_y, $src_w, $src_h, $pct) {
    // Create output image
    $cut = imagecreatetruecolor($src_w, $src_h);
    
    // Copy relevant section from destination to cut resource
    imagecopy($cut, $dst_im, 0, 0, $dst_x, $dst_y, $src_w, $src_h);
    
    // Copy relevant section from source to cut resource
    imagecopy($cut, $src_im, 0, 0, $src_x, $src_y, $src_w, $src_h);
    
    // Insert cut resource to destination image
    imagecopymerge($dst_im, $cut, $dst_x, $dst_y, 0, 0, $src_w, $src_h, $pct);
    
    imagedestroy($cut);
    return true;
}

/**
 * Create watermarked display version for store photo viewing
 */
function create_store_photo_watermark_display($image_path, $unique_name) {
    $upload_dir = wp_upload_dir();
    $display_folder = $upload_dir['basedir'] . '/store-photos/display';
    $display_url = $upload_dir['baseurl'] . '/store-photos/display';
    
    // Create display folder if it doesn't exist
    if (!file_exists($display_folder)) {
        wp_mkdir_p($display_folder);
        file_put_contents($display_folder . '/index.html', '<!-- Display Photos Directory -->');
    }
    
    $file_info = pathinfo($image_path);
    $extension = strtolower($file_info['extension']);
    
    // Ensure unique_name doesn't already have an extension
    $unique_name_clean = pathinfo($unique_name, PATHINFO_FILENAME);
    
    $display_filename = $unique_name_clean . '-display.' . $extension;
    $display_path = $display_folder . '/' . $display_filename;
    $display_url_full = $display_url . '/' . $display_filename;
    
    error_log('Display image creation - Unique name: ' . $unique_name . ', Clean name: ' . $unique_name_clean . ', Extension: ' . $extension . ', Final filename: ' . $display_filename);
    
    // Check if display version already exists and is newer than original
    if (file_exists($display_path) && filemtime($display_path) >= filemtime($image_path)) {
        return array(
            'path' => $display_path,
            'url' => $display_url_full
        );
    }
    
    // Check if watermark is configured
    $watermark_image_id = get_option('store_watermark_image_id', 0);
    if (!$watermark_image_id) {
        // No watermark configured, create reduced quality version without watermark
        $result = create_reduced_quality_image($image_path, $display_path);
        
        if ($result) {
            return array(
                'path' => $display_path,
                'url' => $display_url_full
            );
        }
        
        // Fallback to original
        return array(
            'path' => $image_path,
            'url' => $upload_dir['baseurl'] . '/store-photos/' . basename($image_path)
        );
    }
    
    // Create watermarked display version
    $result = create_watermarked_display_image($image_path, $display_path);
    
    if ($result) {
        return array(
            'path' => $display_path,
            'url' => $display_url_full
        );
    }
    
    // If watermark creation failed, still try to create a reduced quality version without watermark
    $fallback_result = create_reduced_quality_image($image_path, $display_path);
    if ($fallback_result) {
        return array(
            'path' => $display_path,
            'url' => $display_url_full
        );
    }
    
    // If everything failed, return original image as absolute fallback
    return array(
        'path' => $image_path,
        'url' => $upload_dir['baseurl'] . '/store-photos/' . basename($image_path)
    );
}

/**
 * Create reduced quality image for display (without watermark)
 */
function create_reduced_quality_image($source_path, $output_path) {
    if (!function_exists('wp_get_image_editor')) {
        require_once ABSPATH . 'wp-admin/includes/image.php';
    }
    
    error_log('Creating reduced quality image from: ' . $source_path . ' to: ' . $output_path);
    
    // Check if source exists
    if (!file_exists($source_path)) {
        error_log('Source file does not exist: ' . $source_path);
        return false;
    }
    
    // Check if output directory exists
    $output_dir = dirname($output_path);
    if (!file_exists($output_dir)) {
        error_log('Output directory does not exist: ' . $output_dir);
        wp_mkdir_p($output_dir);
    }
    
    $image_editor = wp_get_image_editor($source_path);
    
    if (is_wp_error($image_editor)) {
        error_log('Image editor error: ' . $image_editor->get_error_message());
        return false;
    }
    
    error_log('Image editor created successfully');
    
    // Resize to max 1200px wide while maintaining aspect ratio
    $resize_result = $image_editor->resize(1200, 1200, false);
    
    if (is_wp_error($resize_result)) {
        error_log('Image resize error: ' . $resize_result->get_error_message());
        return false;
    }
    
    error_log('Image resized successfully');
    
    // Save with 75% quality
    $saved = $image_editor->save($output_path, null, 75);
    
    if (is_wp_error($saved)) {
        error_log('Image save error: ' . $saved->get_error_message());
        return false;
    }
    
    error_log('Image save method completed. Result: ' . print_r($saved, true));
    
    // WordPress save() returns an array with file info, not boolean
    // Check if file was actually created
    if (file_exists($output_path)) {
        error_log('Successfully created reduced quality image: ' . $output_path . ' (size: ' . filesize($output_path) . ' bytes)');
        return true;
    } else if (is_array($saved) && isset($saved['path']) && file_exists($saved['path'])) {
        // Sometimes WordPress saves to a different path than requested
        error_log('File saved to different path: ' . $saved['path']);
        if ($saved['path'] !== $output_path) {
            // Move it to the correct location
            rename($saved['path'], $output_path);
        }
        return true;
    } else {
        error_log('File was not created despite save() returning success');
        return false;
    }
}

/**
 * Create watermarked display image with reduced quality
 */
function create_watermarked_display_image($source_path, $output_path) {
    error_log('=== Starting watermarked display creation ===');
    error_log('Source: ' . $source_path);
    error_log('Output: ' . $output_path);
    error_log('Source exists: ' . (file_exists($source_path) ? 'YES' : 'NO'));
    
    // First create reduced quality version
    $temp_path = $output_path . '.temp';
    
    if (!create_reduced_quality_image($source_path, $temp_path)) {
        error_log('Failed to create reduced quality image');
        return false;
    }
    
    error_log('Reduced quality image created at: ' . $temp_path);
    error_log('Temp file exists: ' . (file_exists($temp_path) ? 'YES' : 'NO'));
    
    // Check if watermark is configured before applying
    $watermark_image_id = get_option('store_watermark_image_id', 0);
    if (!$watermark_image_id) {
        error_log('No watermark configured, using reduced quality image without watermark');
        if (file_exists($temp_path)) {
            rename($temp_path, $output_path);
            return true;
        }
        return false;
    }
    
    error_log('Watermark ID: ' . $watermark_image_id . ', applying watermark...');
    
    // Then apply watermark to the reduced quality version
    $result = apply_watermark_to_photo($temp_path, $output_path);
    
    if (!$result) {
        error_log('Watermark application failed, using non-watermarked version');
        // If watermarking fails, at least use the reduced quality version
        if (file_exists($temp_path)) {
            rename($temp_path, $output_path);
            return true;
        }
        return false;
    }
    
    error_log('Watermark applied successfully');
    error_log('Final file exists: ' . (file_exists($output_path) ? 'YES' : 'NO'));
    if (file_exists($output_path)) {
        error_log('Final file size: ' . filesize($output_path) . ' bytes');
    }
    
    // Clean up temp file
    if (file_exists($temp_path)) {
        unlink($temp_path);
        error_log('Temp file cleaned up');
    }
    
    error_log('=== Watermarked display creation complete ===');
    return $result;
}

/**
 * Clear watermarked images cache
 */
function clear_watermarked_images_cache() {
    $upload_dir = wp_upload_dir();
    
    // Clear old watermarked folder
    $watermark_folder = $upload_dir['basedir'] . '/store-photos/watermarked';
    if (file_exists($watermark_folder)) {
        $files = glob($watermark_folder . '/*_watermarked.*');
        foreach ($files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }
    
    // Clear display versions
    $display_folder = $upload_dir['basedir'] . '/store-photos/display';
    if (file_exists($display_folder)) {
        $files = glob($display_folder . '/*-display.*');
        foreach ($files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }
}

/**
 * Test single display creation with detailed output
 */
function test_single_display_creation($photo) {
    $output = "=== Testing Display Creation for: " . $photo['filename'] . " ===\n";
    
    $upload_dir = wp_upload_dir();
    $source_path = $upload_dir['basedir'] . '/store-photos/' . $photo['filename'];
    
    $output .= "Source path: " . $source_path . "\n";
    $output .= "Source exists: " . (file_exists($source_path) ? "YES" : "NO") . "\n";
    
    if (!file_exists($source_path)) {
        $output .= "ERROR: Source file does not exist!\n";
        return $output;
    }
    
    // Test the display creation function
    $output .= "\n--- Testing create_store_photo_watermark_display function ---\n";
    $file_info = pathinfo($source_path);
    $unique_name_clean = pathinfo($photo['unique_name'], PATHINFO_FILENAME);
    $extension = strtolower($file_info['extension']);
    
    $output .= "Unique name passed: " . $photo['unique_name'] . "\n";
    $output .= "Unique name clean: " . $unique_name_clean . "\n";
    $output .= "Extension: " . $extension . "\n";
    $output .= "Expected display filename: " . $unique_name_clean . '-display.' . $extension . "\n";
    
    $display_result = create_store_photo_watermark_display($source_path, $photo['unique_name']);
    
    $output .= "Display creation result: " . (is_array($display_result) ? "SUCCESS" : "FAILED") . "\n";
    
    if (is_array($display_result)) {
        $output .= "Display path: " . $display_result['path'] . "\n";
        $output .= "Display URL: " . $display_result['url'] . "\n";
        $output .= "Display file exists: " . (file_exists($display_result['path']) ? "YES" : "NO") . "\n";
        
        if (file_exists($display_result['path'])) {
            $output .= "Display file size: " . filesize($display_result['path']) . " bytes\n";
        }
    }
    
    // Test individual components
    $output .= "\n--- Testing Components ---\n";
    
    // Test GD
    $output .= "GD extension loaded: " . (extension_loaded('gd') ? "YES" : "NO") . "\n";
    
    // Test watermark settings
    $watermark_id = get_option('store_watermark_image_id', 0);
    $output .= "Watermark ID: " . $watermark_id . "\n";
    
    if ($watermark_id) {
        $watermark_path = get_attached_file($watermark_id);
        $output .= "Watermark path: " . $watermark_path . "\n";
        $output .= "Watermark exists: " . (file_exists($watermark_path) ? "YES" : "NO") . "\n";
    }
    
    // Test display directory permissions
    $display_dir = $upload_dir['basedir'] . '/store-photos/display';
    $output .= "Display directory: " . $display_dir . "\n";
    $output .= "Display directory writable: " . (is_writable($display_dir) ? "YES" : "NO") . "\n";
    
    // Test creating a simple file in display directory
    $test_file = $display_dir . '/test.txt';
    $test_write = file_put_contents($test_file, 'test');
    $output .= "Can write test file: " . ($test_write !== false ? "YES" : "NO") . "\n";
    
    if ($test_write !== false && file_exists($test_file)) {
        unlink($test_file); // Clean up
    }
    
    return $output;
}

/**
 * Test direct watermark application
 */
function test_direct_watermark_application($photo) {
    $output = "=== Testing Direct Watermark Application for: " . $photo['filename'] . " ===\n";
    
    $upload_dir = wp_upload_dir();
    $source_path = $upload_dir['basedir'] . '/store-photos/' . $photo['filename'];
    $display_dir = $upload_dir['basedir'] . '/store-photos/display';
    
    // Fix double extension issue
    $base_name = pathinfo($photo['filename'], PATHINFO_FILENAME);
    $test_output = $display_dir . '/test-watermark-' . time() . '.jpg';
    
    $output .= "Source: " . $source_path . "\n";
    $output .= "Test output: " . $test_output . "\n";
    
    if (!file_exists($source_path)) {
        $output .= "ERROR: Source file does not exist!\n";
        return $output;
    }
    
    // First, create a reduced quality version to watermark
    $temp_path = $test_output . '.temp';
    
    $output .= "Temp path: " . $temp_path . "\n";
    $output .= "Display dir exists: " . (file_exists($display_dir) ? "YES" : "NO") . "\n";
    $output .= "Display dir writable: " . (is_writable($display_dir) ? "YES" : "NO") . "\n";
    
    $reduced_result = create_reduced_quality_image($source_path, $temp_path);
    $output .= "Reduced quality creation: " . ($reduced_result ? "SUCCESS" : "FAILED") . "\n";
    
    $output .= "Temp file exists after creation: " . (file_exists($temp_path) ? "YES" : "NO") . "\n";
    
    if (!$reduced_result) {
        $output .= "ERROR: create_reduced_quality_image() returned false!\n";
        return $output;
    }
    
    if (!file_exists($temp_path)) {
        $output .= "ERROR: Temp file was not created despite function returning true!\n";
        return $output;
    }
    
    $output .= "Temp file size: " . filesize($temp_path) . " bytes\n";
    
    // Now try to apply watermark
    $watermark_result = apply_watermark_to_photo($temp_path, $test_output);
    $output .= "Watermark application: " . ($watermark_result ? "SUCCESS" : "FAILED") . "\n";
    
    if (file_exists($test_output)) {
        $output .= "Final file exists: YES\n";
        $output .= "Final file size: " . filesize($test_output) . " bytes\n";
        $output .= "Test file URL: " . $upload_dir['baseurl'] . '/store-photos/display/' . basename($test_output) . "\n";
    } else {
        $output .= "Final file exists: NO\n";
    }
    
    // Clean up temp file
    if (file_exists($temp_path)) {
        unlink($temp_path);
        $output .= "Temp file cleaned up\n";
    }
    
    return $output;
}

/**
 * Test WordPress image editor functionality
 */
function test_image_editor_functionality($photo) {
    $output = "=== Testing Image Editor for: " . $photo['filename'] . " ===\n";
    
    $upload_dir = wp_upload_dir();
    $source_path = $upload_dir['basedir'] . '/store-photos/' . $photo['filename'];
    $display_dir = $upload_dir['basedir'] . '/store-photos/display';
    $test_output = $display_dir . '/test-editor-' . time() . '.jpg';
    
    $output .= "Source: " . $source_path . "\n";
    $output .= "Test output: " . $test_output . "\n";
    
    if (!file_exists($source_path)) {
        $output .= "ERROR: Source file does not exist!\n";
        return $output;
    }
    
    // Step 1: Check if image functions are available
    if (!function_exists('wp_get_image_editor')) {
        require_once ABSPATH . 'wp-admin/includes/image.php';
    }
    $output .= "wp_get_image_editor function: " . (function_exists('wp_get_image_editor') ? "AVAILABLE" : "NOT AVAILABLE") . "\n";
    
    // Step 2: Create image editor
    $image_editor = wp_get_image_editor($source_path);
    if (is_wp_error($image_editor)) {
        $output .= "Image editor creation: FAILED - " . $image_editor->get_error_message() . "\n";
        return $output;
    }
    $output .= "Image editor creation: SUCCESS\n";
    
    // Step 3: Get original size
    $original_size = $image_editor->get_size();
    $output .= "Original dimensions: " . $original_size['width'] . "x" . $original_size['height'] . "\n";
    
    // Step 4: Try resize
    $resize_result = $image_editor->resize(1200, 1200, false);
    if (is_wp_error($resize_result)) {
        $output .= "Resize: FAILED - " . $resize_result->get_error_message() . "\n";
        return $output;
    }
    $output .= "Resize: SUCCESS\n";
    
    // Step 5: Get new size
    $new_size = $image_editor->get_size();
    $output .= "New dimensions: " . $new_size['width'] . "x" . $new_size['height'] . "\n";
    
    // Step 6: Try save
    $saved = $image_editor->save($test_output, null, 75);
    if (is_wp_error($saved)) {
        $output .= "Save: FAILED - " . $saved->get_error_message() . "\n";
        return $output;
    }
    $output .= "Save: SUCCESS\n";
    $output .= "Save result: " . print_r($saved, true) . "\n";
    
    // Step 7: Check if file exists
    if (file_exists($test_output)) {
        $output .= "File exists: YES\n";
        $output .= "File size: " . filesize($test_output) . " bytes\n";
        $output .= "Test URL: " . $upload_dir['baseurl'] . '/store-photos/display/' . basename($test_output) . "\n";
    } else {
        $output .= "File exists: NO\n";
    }
    
    return $output;
}

/**
 * Regenerate all display versions for store photos
 */
function regenerate_all_display_versions() {
    error_log('Starting regeneration of all display versions');
    
    $photos = get_store_photos();
    $results = [
        'processed' => 0,
        'errors' => [],
        'message' => ''
    ];
    
    if (empty($photos)) {
        $results['message'] = 'No store photos found to regenerate.';
        return $results;
    }
    
    // Get upload directory
    $upload_dir = wp_upload_dir();
    $store_dir = $upload_dir['basedir'] . '/store-photos';
    $display_dir = $store_dir . '/display';
    
    // Create display directory if it doesn't exist
    if (!file_exists($display_dir)) {
        wp_mkdir_p($display_dir);
    }
    
    // Clean up existing display files with double extensions first
    $display_files = glob($display_dir . '/*.jpg.jpg');
    foreach ($display_files as $bad_file) {
        if (file_exists($bad_file)) {
            unlink($bad_file);
            error_log('Removed bad display file: ' . basename($bad_file));
        }
    }
    
    foreach ($photos as $photo) {
        $original_path = $upload_dir['basedir'] . '/store-photos/' . $photo['filename'];
        
        if (!file_exists($original_path)) {
            $results['errors'][] = 'Original file not found: ' . $photo['filename'];
            continue;
        }
        
        // Create display version with watermark using the proper function
        // First, remove existing display file to force regeneration
        $display_dir = $upload_dir['basedir'] . '/store-photos/display';
        $unique_name_clean = pathinfo($photo['unique_name'], PATHINFO_FILENAME);
        $file_info = pathinfo($original_path);
        $extension = strtolower($file_info['extension']);
        $display_filename = $unique_name_clean . '-display.' . $extension;
        $existing_display_path = $display_dir . '/' . $display_filename;
        
        if (file_exists($existing_display_path)) {
            unlink($existing_display_path);
            error_log('Removed existing display file for regeneration: ' . $existing_display_path);
        }
        
        $display_result = create_store_photo_watermark_display($original_path, $photo['unique_name']);
        
        if (is_array($display_result) && file_exists($display_result['path'])) {
            $results['processed']++;
            error_log('Successfully regenerated display version for: ' . $photo['filename'] . ' -> ' . $display_result['path']);
        } else {
            $results['errors'][] = 'Failed to create display version for: ' . $photo['filename'];
        }
    }
    
    $results['message'] = sprintf(
        'Regenerated %d display versions out of %d photos.',
        $results['processed'],
        count($photos)
    );
    
    error_log('Regeneration complete: ' . $results['message']);
    return $results;
}

/**
 * Test watermark functionality
 */
function test_watermark_functionality() {
    $results = array();
    
    try {
        // Check GD library
        $results['gd_available'] = extension_loaded('gd');
        
        // Check watermark image
        $watermark_image_id = get_option('store_watermark_image_id', 0);
        $results['watermark_configured'] = $watermark_image_id > 0;
        
        if ($watermark_image_id) {
            $watermark_path = get_attached_file($watermark_image_id);
            $results['watermark_file_exists'] = $watermark_path && file_exists($watermark_path);
            $results['watermark_path'] = $watermark_path;
        }
        
        // Check if there are store photos to test with
        $photos = get_store_photos();
        $results['photos_available'] = !empty($photos);
        
        if (!empty($photos)) {
            $test_photo = $photos[0];
            $results['test_photo'] = $test_photo['unique_name'];
            
            // Try to create watermarked version
            if ($watermark_image_id && isset($results['watermark_file_exists']) && $results['watermark_file_exists']) {
                try {
                    $watermarked_info = create_store_photo_watermark($test_photo['path'], $test_photo['unique_name']);
                    $results['watermark_creation'] = $watermarked_info && isset($watermarked_info['url']);
                    
                    if ($results['watermark_creation']) {
                        $results['watermarked_url'] = $watermarked_info['url'];
                    }
                } catch (Exception $e) {
                    $results['watermark_creation'] = false;
                    $results['error_message'] = $e->getMessage();
                }
            } else {
                $results['watermark_creation'] = false;
                $results['error_message'] = 'Watermark image not properly configured';
            }
        }
        
    } catch (Exception $e) {
        $results['error_message'] = 'Test failed: ' . $e->getMessage();
    }
    
    return $results;
}

/**
 * AJAX handler for photo upload with progress
 */
function handle_store_photo_upload_ajax() {
    // Check nonce
    if (!wp_verify_nonce($_POST['store_photos_nonce'], 'store_photos_upload')) {
        wp_die('Security check failed');
    }
    
    // Check permissions
    if (!current_user_can('upload_files')) {
        wp_send_json_error('Insufficient permissions');
        return;
    }
    
    if (empty($_FILES['photo_files']['name'][0])) {
        wp_send_json_error('No files selected');
        return;
    }
    
    $upload_dir = wp_upload_dir();
    $store_folder = $upload_dir['basedir'] . '/store-photos';
    
    // Ensure store folder exists
    if (!file_exists($store_folder)) {
        wp_mkdir_p($store_folder);
    }
    
    $uploaded_count = 0;
    $error_count = 0;
    $errors = array();
    $panoramic_detected = array();
    $azure_uploaded = array();
    
    $files = $_FILES['photo_files'];
    
    for ($i = 0; $i < count($files['name']); $i++) {
        if ($files['error'][$i] !== UPLOAD_ERR_OK) {
            $error_count++;
            continue;
        }
        
        $file_name = sanitize_file_name($files['name'][$i]);
        $file_tmp = $files['tmp_name'][$i];
        $file_size = $files['size'][$i];
        
        // Check file type
        $file_info = pathinfo($file_name);
        $extension = strtolower($file_info['extension']);
        $allowed_types = array('jpg', 'jpeg', 'png', 'gif');
        
        if (!in_array($extension, $allowed_types)) {
            $errors[] = "Skipped {$file_name}: Unsupported file type.";
            $error_count++;
            continue;
        }
        
        // Check file size
        if ($file_size > wp_max_upload_size()) {
            $errors[] = "Skipped {$file_name}: File too large.";
            $error_count++;
            continue;
        }
        
        // Generate unique filename if file already exists
        $target_file = $store_folder . '/' . $file_name;
        $counter = 1;
        while (file_exists($target_file)) {
            $name_without_ext = $file_info['filename'];
            $new_name = $name_without_ext . '-' . $counter . '.' . $extension;
            $target_file = $store_folder . '/' . $new_name;
            $counter++;
        }
        
        // Generate a short unique ID for this photo (not based on filename)
        $unique_id = strtoupper(substr(md5(uniqid(mt_rand(), true)), 0, 10));
        
        // Rename file to use unique ID instead of original filename
        $uid_filename = $unique_id . '.' . $extension;
        $target_file_with_uid = $store_folder . '/' . $uid_filename;
        
        // Move uploaded file with UID-based name
        if (move_uploaded_file($file_tmp, $target_file_with_uid)) {
            $uploaded_count++;
            $processing_status = array();
            
            // Use the unique ID as the identifier (not the filename)
            $unique_name = $unique_id;
            
            // Store the original filename as the initial caption/title
            $original_filename_without_ext = pathinfo($file_name, PATHINFO_FILENAME);
            $initial_caption = ucwords(str_replace(array('-', '_'), ' ', $original_filename_without_ext));
            
            // Generate and store unique UUID for this photo
            $photo_uuid = generate_photo_uuid();
            $photo_meta = get_option('store_photo_meta', array());
            if (!isset($photo_meta[$unique_name])) {
                $photo_meta[$unique_name] = array();
            }
            $photo_meta[$unique_name]['uuid'] = $photo_uuid;
            $photo_meta[$unique_name]['filename'] = $uid_filename;
            $photo_meta[$unique_name]['original_filename'] = $file_name;
            $photo_meta[$unique_name]['upload_time'] = time();
            $photo_meta[$unique_name]['extension'] = $extension;
            
            // Store initial caption based on original filename
            $photo_titles = get_option('store_photo_titles', array());
            $photo_titles[$unique_name] = $initial_caption;
            update_option('store_photo_titles', $photo_titles);
            
            // Store caption in photo_meta for consistency
            $photo_meta[$unique_name]['caption'] = $initial_caption;
            update_option('store_photo_meta', $photo_meta);
            
            // Auto-detect panoramic photos BEFORE processing
            $image_info = @getimagesize($target_file_with_uid);
            if ($image_info !== false) {
                $width = $image_info[0];
                $height = $image_info[1];
                $aspect_ratio = $width / $height;
                
                // Consider panoramic if aspect ratio >= 2.5:1
                if ($aspect_ratio >= 2.5) {
                    $panoramic_detected[] = $unique_name;
                }
            }
            
            // STEP 1: Create thumbnail BEFORE Azure upload
            try {
                if (!file_exists($target_file_with_uid)) {
                    throw new Exception('Original file missing');
                }
                $thumb_result = create_store_photo_thumbnail($target_file_with_uid, $unique_name);
                if ($thumb_result && file_exists($thumb_result['path'])) {
                    $processing_status[] = 'thumbnail created';
                } else {
                    throw new Exception('Thumbnail path missing');
                }
            } catch (Exception $e) {
                $errors[] = "Thumbnail failed for {$file_name}: " . $e->getMessage();
                error_log('Thumbnail error: ' . $e->getMessage());
            }
            
            // STEP 2: Create display version BEFORE Azure upload
            try {
                if (!file_exists($target_file_with_uid)) {
                    throw new Exception('Original file missing');
                }
                $display_result = create_store_photo_watermark_display($target_file_with_uid, $unique_name);
                if ($display_result && file_exists($display_result['path'])) {
                    $processing_status[] = 'display created';
                } else {
                    throw new Exception('Display path missing');
                }
            } catch (Exception $e) {
                $errors[] = "Display failed for {$file_name}: " . $e->getMessage();
                error_log('Display error: ' . $e->getMessage());
            }
            
            // STEP 3: Upload to Azure (this deletes local original)
            if (get_option('enable_azure_storage', 0)) {
                if (file_exists($target_file_with_uid)) {
                    if (handle_azure_upload_for_photo($target_file_with_uid, $unique_name, $extension)) {
                        $azure_uploaded[] = $unique_name;
                        $processing_status[] = 'uploaded to Azure';
                    }
                }
            }
        } else {
            $errors[] = "Failed to upload {$file_name}.";
            $error_count++;
        }
    }
    
    // Auto-mark detected panoramic photos
    if (!empty($panoramic_detected)) {
        $panoramic_photos = get_option('panoramic_photos', array());
        foreach ($panoramic_detected as $photo_name) {
            if (!in_array($photo_name, $panoramic_photos)) {
                $panoramic_photos[] = $photo_name;
            }
        }
        update_option('panoramic_photos', $panoramic_photos);
    }
    
    $message = "Successfully uploaded {$uploaded_count} photo(s).";
    if (!empty($panoramic_detected)) {
        $message .= " Automatically detected " . count($panoramic_detected) . " panoramic photo(s).";
    }
    if (!empty($azure_uploaded)) {
        $message .= " " . count($azure_uploaded) . " photo(s) uploaded to Azure Storage.";
    }
    
    if ($error_count > 0) {
        $message .= " {$error_count} file(s) had errors.";
    }
    
    wp_send_json_success($message);
}

// Register AJAX handlers
add_action('wp_ajax_store_photo_upload_ajax', 'handle_store_photo_upload_ajax');

/**
 * Get store photo by unique name
 */
function get_store_photo_by_name($unique_name) {
    $photos = get_store_photos();
    
    foreach ($photos as $photo) {
        if ($photo['unique_name'] === $unique_name) {
            return $photo;
        }
    }
    
    return null;
}

/**
 * Hook to create store folder on theme activation
 */
function create_store_photos_folder() {
    $upload_dir = wp_upload_dir();
    $store_folder = $upload_dir['basedir'] . '/store-photos';
    
    if (!file_exists($store_folder)) {
        wp_mkdir_p($store_folder);
        
        // Create helpful files
        file_put_contents($store_folder . '/index.html', '<!-- Store Photos Directory -->');
        
        $readme_content = "Store Photos Directory\n";
        $readme_content .= "======================\n\n";
        $readme_content .= "Upload your photos here to make them available in your store!\n\n";
        $readme_content .= "Supported formats: .jpg, .jpeg, .png, .gif\n";
        $readme_content .= "Use descriptive filenames (they become photo IDs)\n";
        $readme_content .= "Example: landscape-sunset-beach.jpg\n";
        
        file_put_contents($store_folder . '/README.txt', $readme_content);
    }
}
add_action('after_switch_theme', 'create_store_photos_folder');

/**
 * Store Photos Admin Interface
 */

// Filter photos for admin interface
function filter_admin_photos($photos, $search_term, $filter_status, $filter_tags) {
    $filtered_photos = $photos;
    
    // Apply search filter
    if (!empty($search_term)) {
        $filtered_photos = array_filter($filtered_photos, function($photo) use ($search_term) {
            $search_fields = array(
                $photo['title'],
                $photo['filename'],
                $photo['unique_name']
            );
            
            // Add metadata fields
            $photo_meta = get_option('store_photo_meta', array());
            if (isset($photo_meta[$photo['unique_name']])) {
                $meta = $photo_meta[$photo['unique_name']];
                if (isset($meta['caption'])) {
                    $search_fields[] = $meta['caption'];
                }
                if (isset($meta['tags'])) {
                    $search_fields[] = implode(' ', $meta['tags']);
                }
            }
            
            $search_string = strtolower(implode(' ', $search_fields));
            return strpos($search_string, strtolower($search_term)) !== false;
        });
    }
    
    // Apply status filter
    if ($filter_status !== 'all') {
        $filtered_photos = array_filter($filtered_photos, function($photo) use ($filter_status) {
            $photo_meta = get_option('store_photo_meta', array());
            $meta = isset($photo_meta[$photo['unique_name']]) ? $photo_meta[$photo['unique_name']] : array();
            
            // Check if it's a gallery filter (tag-based)
            if (strpos($filter_status, 'gallery_') === 0) {
                $gallery_slug = substr($filter_status, 8); // Remove 'gallery_' prefix
                
                // Check if photo has this tag
                if (!empty($meta['tags']) && is_array($meta['tags'])) {
                    foreach ($meta['tags'] as $tag) {
                        if (sanitize_title($tag) === $gallery_slug) {
                            return true;
                        }
                    }
                }
                return false;
            }
            
            $panoramic_photos = get_option('panoramic_photos', array());
            
            switch ($filter_status) {
                case 'portfolio':
                    return isset($meta['show_in_portfolio']) ? $meta['show_in_portfolio'] : true;
                case 'not_portfolio':
                    return isset($meta['show_in_portfolio']) ? !$meta['show_in_portfolio'] : false;
                case 'panoramic':
                    return in_array($photo['unique_name'], $panoramic_photos);
                case 'standard':
                    return !in_array($photo['unique_name'], $panoramic_photos);
                case 'azure':
                    return (bool)get_post_meta(get_page_by_path('store')->ID, "azure_blob_url_{$photo['filename']}", true);
                case 'local':
                    return !get_post_meta(get_page_by_path('store')->ID, "azure_blob_url_{$photo['filename']}", true);
                default:
                    return true;
            }
        });
    }
    
    // Apply tags filter
    if (!empty($filter_tags)) {
        $filter_tags_array = array_map('trim', explode(',', strtolower($filter_tags)));
        $filtered_photos = array_filter($filtered_photos, function($photo) use ($filter_tags_array) {
            $photo_meta = get_option('store_photo_meta', array());
            if (!isset($photo_meta[$photo['unique_name']]) || empty($photo_meta[$photo['unique_name']]['tags'])) {
                return false;
            }
            
            $photo_tags = array_map('strtolower', $photo_meta[$photo['unique_name']]['tags']);
            foreach ($filter_tags_array as $filter_tag) {
                if (in_array($filter_tag, $photo_tags)) {
                    return true;
                }
            }
            return false;
        });
    }
    
    return array_values($filtered_photos); // Re-index array
}

/**
 * Add admin menu for store photo management
 */
function add_store_photos_admin_menu() {
    add_menu_page(
        'Photo Management',
        'Photo Management',
        'upload_files',
        'store-admin',
        'store_photos_admin_page',
        'dashicons-camera',
        30
    );
    
    add_submenu_page(
        'store-admin',
        'Photos',
        'Photos',
        'upload_files',
        'store-admin', // Same as parent for main page
        'store_photos_admin_page'
    );
    
    add_submenu_page(
        'store-admin',
        'Pricing',
        'Pricing',
        'manage_options',
        'store-pricing',
        'store_pricing_admin_page'
    );
    
    add_submenu_page(
        'store-admin',
        'Photo Settings',
        'Photo Settings',
        'manage_options',
        'store-settings',
        'store_settings_admin_page'
    );
    
    add_submenu_page(
        'store-admin',
        'Galleries',
        'Galleries',
        'manage_options',
        'portfolio-management',
        'portfolio_admin_page'
    );
    
    add_submenu_page(
        'store-admin',
        'Gallery Overview',
        'Gallery Overview',
        'manage_options',
        'gallery-overview',
        'gallery_overview_admin_page'
    );
}
add_action('admin_menu', 'add_store_photos_admin_menu');

// Add Analytics admin menu
function analytics_admin_menu() {
    add_menu_page(
        'Analytics Settings',
        'Analytics',
        'manage_options',
        'analytics-settings',
        'analytics_settings_admin_page',
        'dashicons-chart-area',
        30
    );
}
add_action('admin_menu', 'analytics_admin_menu');

// Add Cookie Consent admin menu (separate from Analytics)
function cookie_consent_admin_menu() {
    add_menu_page(
        'Cookie Consent',
        'Cookie Consent',
        'manage_options',
        'cookie-consent',
        'cookie_consent_admin_page',
        'dashicons-privacy',
        31
    );
}
add_action('admin_menu', 'cookie_consent_admin_menu');

// Add Contact Form admin menu
function contact_form_admin_menu() {
    add_menu_page(
        'Contact Form',
        'Contact Form',
        'manage_options',
        'contact-form',
        'contact_form_admin_page',
        'dashicons-email',
        32
    );
    
    add_submenu_page(
        'contact-form',
        'Settings',
        'Settings',
        'manage_options',
        'contact-form',
        'contact_form_admin_page'
    );
    
    add_submenu_page(
        'contact-form',
        'Submissions',
        'Submissions',
        'manage_options',
        'contact-form-submissions',
        'contact_form_submissions_page'
    );
}
add_action('admin_menu', 'contact_form_admin_menu');

// Add File Uploads admin menu
function file_uploads_admin_menu() {
    add_menu_page(
        'File Upload Settings',
        'File Uploads',
        'manage_options',
        'file-upload-settings',
        'file_upload_settings_admin_page',
        'dashicons-upload',
        31
    );
}
add_action('admin_menu', 'file_uploads_admin_menu');

// Portfolio admin menu removed - now part of Store Admin

// Analytics settings admin page
function analytics_settings_admin_page() {
    // Handle form submission
    if (isset($_POST['update_analytics_settings']) && wp_verify_nonce($_POST['analytics_settings_nonce'], 'analytics_settings_update')) {
        $google_analytics_id = sanitize_text_field($_POST['google_analytics_id']);
        
        update_option('google_analytics_id', $google_analytics_id);
        
        add_action('admin_notices', function() {
            echo '<div class="notice notice-success"><p>Analytics settings updated successfully!</p></div>';
        });
    }
    
    $google_analytics_id = get_option('google_analytics_id', '');
    ?>
    <div class="wrap">
        <h1>Analytics Settings</h1>
        
        <div style="background: white; padding: 20px; border: 1px solid #ddd; border-radius: 4px; margin-top: 20px;">
            <h2>Google Analytics Integration</h2>
            <p>Configure Google Analytics tracking for your photography website.</p>
            
            <form method="post">
                <?php wp_nonce_field('analytics_settings_update', 'analytics_settings_nonce'); ?>
                
                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="google_analytics_id">Google Analytics Measurement ID</label>
                        </th>
                        <td>
                            <input type="text" id="google_analytics_id" name="google_analytics_id" value="<?php echo esc_attr($google_analytics_id); ?>" class="regular-text" placeholder="G-XXXXXXXXXX" />
                            <p class="description">Enter your GA4 Measurement ID from Google Analytics (e.g., G-XXXXXXXXXX)</p>
                        </td>
                    </tr>
                </table>
                
                <p class="submit">
                    <input type="submit" name="update_analytics_settings" class="button-primary" value="Save Analytics Settings" />
                </p>
            </form>
            
            <hr style="margin: 30px 0;">
            
            <h3>How to Get Your Google Analytics ID</h3>
            <ol style="margin-left: 20px; line-height: 1.6;">
                <li>Go to <a href="https://analytics.google.com" target="_blank">Google Analytics</a></li>
                <li>Select your property or create a new one</li>
                <li>Go to <strong>Admin</strong> → <strong>Property Settings</strong></li>
                <li>Copy your <strong>Measurement ID</strong> (starts with G-)</li>
                <li>Paste it in the field above and save</li>
            </ol>
            
            <div style="margin-top: 20px; padding: 15px; background: #e7f3ff; border-left: 4px solid #2196f3; border-radius: 4px;">
                <h4 style="margin: 0 0 10px 0; color: #1976d2;">Status</h4>
                <p style="margin: 0; color: #1976d2;">
                    <?php if ($google_analytics_id): ?>
                        ✅ <strong>Active:</strong> Tracking code is installed with ID: <?php echo esc_html($google_analytics_id); ?>
                    <?php else: ?>
                        ❌ <strong>Not configured:</strong> Enter your Measurement ID above to enable tracking
                    <?php endif; ?>
                </p>
            </div>
        </div>
    </div>
    <?php
}

/**
 * Cookie Consent Admin Page
 */
function cookie_consent_admin_page() {
    // Handle form submission
    if (isset($_POST['update_cookie_settings']) && wp_verify_nonce($_POST['cookie_settings_nonce'], 'cookie_settings_update')) {
        $enable_cookie_consent = isset($_POST['enable_cookie_consent']) ? 1 : 0;
        $cookie_message = sanitize_textarea_field($_POST['cookie_message']);
        $cookie_accept_text = sanitize_text_field($_POST['cookie_accept_text']);
        $cookie_reject_text = sanitize_text_field($_POST['cookie_reject_text']);
        $cookie_policy_link = esc_url_raw($_POST['cookie_policy_link']);
        $cookie_banner_position = sanitize_text_field($_POST['cookie_banner_position']);
        $cookie_banner_bg_color = sanitize_hex_color($_POST['cookie_banner_bg_color']);
        $cookie_banner_text_color = sanitize_hex_color($_POST['cookie_banner_text_color']);
        
        update_option('enable_cookie_consent', $enable_cookie_consent);
        update_option('cookie_message', $cookie_message);
        update_option('cookie_accept_text', $cookie_accept_text);
        update_option('cookie_reject_text', $cookie_reject_text);
        update_option('cookie_policy_link', $cookie_policy_link);
        update_option('cookie_banner_position', $cookie_banner_position);
        update_option('cookie_banner_bg_color', $cookie_banner_bg_color);
        update_option('cookie_banner_text_color', $cookie_banner_text_color);
        
        echo '<div class="notice notice-success"><p>Cookie consent settings updated successfully!</p></div>';
    }
    
    // Get current settings
    $enable_cookie_consent = get_option('enable_cookie_consent', 0);
    $cookie_message = get_option('cookie_message', 'This website uses cookies to enhance your browsing experience and provide personalized content. By clicking "Accept", you consent to our use of cookies.');
    $cookie_accept_text = get_option('cookie_accept_text', 'Accept');
    $cookie_reject_text = get_option('cookie_reject_text', 'Reject');
    $cookie_policy_link = get_option('cookie_policy_link', '');
    $cookie_banner_position = get_option('cookie_banner_position', 'bottom');
    $cookie_banner_bg_color = get_option('cookie_banner_bg_color', '#1a1a1a');
    $cookie_banner_text_color = get_option('cookie_banner_text_color', '#ffffff');
    ?>
    <div class="wrap">
        <h1>Cookie Consent Settings</h1>
        <p>Manage cookie consent banner and privacy compliance for your website.</p>
        
        <div style="background: white; padding: 20px; border: 1px solid #ddd; border-radius: 4px; margin-top: 20px;">
            <form method="post">
                <?php wp_nonce_field('cookie_settings_update', 'cookie_settings_nonce'); ?>
                
                <table class="form-table">
                    <tr>
                        <th scope="row">Enable Cookie Consent</th>
                        <td>
                            <label>
                                <input type="checkbox" name="enable_cookie_consent" value="1" <?php checked($enable_cookie_consent, 1); ?>>
                                Display cookie consent banner to visitors
                            </label>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row">
                            <label for="cookie_message">Cookie Message</label>
                        </th>
                        <td>
                            <textarea id="cookie_message" name="cookie_message" rows="4" class="large-text"><?php echo esc_textarea($cookie_message); ?></textarea>
                            <p class="description">The message displayed in the cookie consent banner</p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row">
                            <label for="cookie_accept_text">Accept Button Text</label>
                        </th>
                        <td>
                            <input type="text" id="cookie_accept_text" name="cookie_accept_text" value="<?php echo esc_attr($cookie_accept_text); ?>" class="regular-text">
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row">
                            <label for="cookie_reject_text">Reject Button Text</label>
                        </th>
                        <td>
                            <input type="text" id="cookie_reject_text" name="cookie_reject_text" value="<?php echo esc_attr($cookie_reject_text); ?>" class="regular-text">
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row">
                            <label for="cookie_policy_link">Privacy Policy Link</label>
                        </th>
                        <td>
                            <input type="url" id="cookie_policy_link" name="cookie_policy_link" value="<?php echo esc_attr($cookie_policy_link); ?>" class="regular-text" placeholder="https://yoursite.com/privacy-policy">
                            <p class="description">Optional: Link to your privacy policy page</p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row">
                            <label for="cookie_banner_position">Banner Position</label>
                        </th>
                        <td>
                            <select id="cookie_banner_position" name="cookie_banner_position">
                                <option value="bottom" <?php selected($cookie_banner_position, 'bottom'); ?>>Bottom</option>
                                <option value="top" <?php selected($cookie_banner_position, 'top'); ?>>Top</option>
                            </select>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row">
                            <label for="cookie_banner_bg_color">Background Color</label>
                        </th>
                        <td>
                            <input type="text" id="cookie_banner_bg_color" name="cookie_banner_bg_color" value="<?php echo esc_attr($cookie_banner_bg_color); ?>" class="color-picker">
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row">
                            <label for="cookie_banner_text_color">Text Color</label>
                        </th>
                        <td>
                            <input type="text" id="cookie_banner_text_color" name="cookie_banner_text_color" value="<?php echo esc_attr($cookie_banner_text_color); ?>" class="color-picker">
                        </td>
                    </tr>
                </table>
                
                <p class="submit">
                    <input type="submit" name="update_cookie_settings" class="button-primary" value="Save Cookie Settings">
                </p>
            </form>
            
            <hr style="margin: 30px 0;">
            
            <h3>Preview</h3>
            <div style="padding: 20px; background: <?php echo esc_attr($cookie_banner_bg_color); ?>; color: <?php echo esc_attr($cookie_banner_text_color); ?>; border-radius: 8px;">
                <p style="margin: 0 0 15px 0; color: <?php echo esc_attr($cookie_banner_text_color); ?>;"><?php echo esc_html($cookie_message); ?></p>
                <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                    <button style="padding: 10px 24px; background: #28a745; color: white; border: none; border-radius: 4px; cursor: pointer;"><?php echo esc_html($cookie_accept_text); ?></button>
                    <button style="padding: 10px 24px; background: #6c757d; color: white; border: none; border-radius: 4px; cursor: pointer;"><?php echo esc_html($cookie_reject_text); ?></button>
                    <?php if ($cookie_policy_link): ?>
                        <a href="#" style="padding: 10px 24px; color: <?php echo esc_attr($cookie_banner_text_color); ?>; text-decoration: underline;">Learn More</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <script>
    jQuery(document).ready(function($) {
        // Initialize color pickers
        $('.color-picker').wpColorPicker();
    });
    </script>
    <?php
}

/**
 * Contact Form Admin Page
 */
function contact_form_admin_page() {
    // Handle form submission
    if (isset($_POST['update_contact_settings']) && wp_verify_nonce($_POST['contact_settings_nonce'], 'contact_settings_update')) {
        $enable_contact_form = isset($_POST['enable_contact_form']) ? 1 : 0;
        $contact_email = sanitize_email($_POST['contact_email']);
        $form_title = sanitize_text_field($_POST['form_title']);
        $form_description = sanitize_textarea_field($_POST['form_description']);
        $success_message = sanitize_textarea_field($_POST['success_message']);
        $submit_button_text = sanitize_text_field($_POST['submit_button_text']);
        $enable_captcha = isset($_POST['enable_captcha']) ? 1 : 0;
        $enable_phone = isset($_POST['enable_phone']) ? 1 : 0;
        $enable_message = isset($_POST['enable_message']) ? 1 : 0;
        $required_fields = isset($_POST['required_fields']) ? array_map('sanitize_text_field', $_POST['required_fields']) : array();
        
        // Custom labels
        $label_name = sanitize_text_field($_POST['label_name']);
        $label_email = sanitize_text_field($_POST['label_email']);
        $label_phone = sanitize_text_field($_POST['label_phone']);
        $label_message = sanitize_text_field($_POST['label_message']);
        
        // Placeholders
        $placeholder_name = sanitize_text_field($_POST['placeholder_name']);
        $placeholder_email = sanitize_text_field($_POST['placeholder_email']);
        $placeholder_phone = sanitize_text_field($_POST['placeholder_phone']);
        $placeholder_message = sanitize_text_field($_POST['placeholder_message']);
        
        // Styling
        $form_bg_color = sanitize_hex_color($_POST['form_bg_color']);
        $form_text_color = sanitize_hex_color($_POST['form_text_color']);
        $button_bg_color = sanitize_hex_color($_POST['button_bg_color']);
        $button_text_color = sanitize_hex_color($_POST['button_text_color']);
        
        update_option('enable_contact_form', $enable_contact_form);
        update_option('contact_form_email', $contact_email);
        update_option('contact_form_title', $form_title);
        update_option('contact_form_description', $form_description);
        update_option('contact_form_success_message', $success_message);
        update_option('contact_form_submit_button_text', $submit_button_text);
        update_option('contact_form_enable_captcha', $enable_captcha);
        update_option('contact_form_enable_phone', $enable_phone);
        update_option('contact_form_enable_message', $enable_message);
        update_option('contact_form_required_fields', $required_fields);
        
        update_option('contact_form_label_name', $label_name);
        update_option('contact_form_label_email', $label_email);
        update_option('contact_form_label_phone', $label_phone);
        update_option('contact_form_label_message', $label_message);
        
        update_option('contact_form_placeholder_name', $placeholder_name);
        update_option('contact_form_placeholder_email', $placeholder_email);
        update_option('contact_form_placeholder_phone', $placeholder_phone);
        update_option('contact_form_placeholder_message', $placeholder_message);
        
        update_option('contact_form_bg_color', $form_bg_color);
        update_option('contact_form_text_color', $form_text_color);
        update_option('contact_form_button_bg_color', $button_bg_color);
        update_option('contact_form_button_text_color', $button_text_color);
        
        echo '<div class="notice notice-success"><p>Contact form settings updated successfully!</p></div>';
    }
    
    // Get current settings
    $enable_contact_form = get_option('enable_contact_form', 1);
    $contact_email = get_option('contact_form_email', get_option('admin_email'));
    $form_title = get_option('contact_form_title', 'Get In Touch');
    $form_description = get_option('contact_form_description', 'Have a question or want to work together? Send me a message and I\'ll get back to you as soon as possible.');
    $success_message = get_option('contact_form_success_message', 'Thank you for your message! I will get back to you as soon as possible.');
    $submit_button_text = get_option('contact_form_submit_button_text', 'Send Message');
    $enable_captcha = get_option('contact_form_enable_captcha', 1);
    $enable_phone = get_option('contact_form_enable_phone', 1);
    $enable_message = get_option('contact_form_enable_message', 1);
    $required_fields = get_option('contact_form_required_fields', array('name', 'email', 'message'));
    
    $label_name = get_option('contact_form_label_name', 'Name');
    $label_email = get_option('contact_form_label_email', 'Email');
    $label_phone = get_option('contact_form_label_phone', 'Phone');
    $label_message = get_option('contact_form_label_message', 'Message');
    
    $placeholder_name = get_option('contact_form_placeholder_name', 'Your name');
    $placeholder_email = get_option('contact_form_placeholder_email', 'your.email@example.com');
    $placeholder_phone = get_option('contact_form_placeholder_phone', '+44 1234 567890');
    $placeholder_message = get_option('contact_form_placeholder_message', 'Tell me about your project or inquiry...');
    
    $form_bg_color = get_option('contact_form_bg_color', '#ffffff');
    $form_text_color = get_option('contact_form_text_color', '#333333');
    $button_bg_color = get_option('contact_form_button_bg_color', '#007bff');
    $button_text_color = get_option('contact_form_button_text_color', '#ffffff');
    ?>
    <div class="wrap">
        <h1>Contact Form Settings</h1>
        <p>Configure your custom contact form and manage submissions.</p>
        
        <div style="background: white; padding: 20px; border: 1px solid #ddd; border-radius: 4px; margin-top: 20px;">
            <form method="post">
                <?php wp_nonce_field('contact_settings_update', 'contact_settings_nonce'); ?>
                
                <table class="form-table">
                    <tr>
                        <th scope="row">Enable Contact Form</th>
                        <td>
                            <label>
                                <input type="checkbox" name="enable_contact_form" value="1" <?php checked($enable_contact_form, 1); ?>>
                                Enable the contact form on your site
                            </label>
                        </td>
                    </tr>
                </table>
                
                <h2>General Settings</h2>
                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="contact_email">Recipient Email</label>
                        </th>
                        <td>
                            <input type="email" id="contact_email" name="contact_email" value="<?php echo esc_attr($contact_email); ?>" class="regular-text" required>
                            <p class="description">Email address where form submissions will be sent</p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row">
                            <label for="form_title">Form Title</label>
                        </th>
                        <td>
                            <input type="text" id="form_title" name="form_title" value="<?php echo esc_attr($form_title); ?>" class="regular-text">
                            <p class="description">Title displayed above the form (leave empty to hide)</p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row">
                            <label for="form_description">Form Description</label>
                        </th>
                        <td>
                            <textarea id="form_description" name="form_description" rows="2" class="large-text"><?php echo esc_textarea($form_description); ?></textarea>
                            <p class="description">Optional description text below the title</p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row">
                            <label for="success_message">Success Message</label>
                        </th>
                        <td>
                            <textarea id="success_message" name="success_message" rows="3" class="large-text"><?php echo esc_textarea($success_message); ?></textarea>
                            <p class="description">Message displayed after successful form submission</p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row">
                            <label for="submit_button_text">Submit Button Text</label>
                        </th>
                        <td>
                            <input type="text" id="submit_button_text" name="submit_button_text" value="<?php echo esc_attr($submit_button_text); ?>" class="regular-text">
                        </td>
                    </tr>
                </table>
                
                <h2>Form Fields</h2>
                <table class="form-table">
                    <tr>
                        <th scope="row">Enabled Fields</th>
                        <td>
                            <label style="display: block; margin-bottom: 8px;">
                                <input type="checkbox" name="enable_phone" value="1" <?php checked($enable_phone, 1); ?>>
                                Include phone number field
                            </label>
                            <label style="display: block; margin-bottom: 8px;">
                                <input type="checkbox" name="enable_message" value="1" <?php checked($enable_message, 1); ?>>
                                Include message field
                            </label>
                            <label style="display: block; margin-bottom: 8px;">
                                <input type="checkbox" name="enable_captcha" value="1" <?php checked($enable_captcha, 1); ?>>
                                Enable simple math captcha (spam prevention)
                            </label>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row">Required Fields</th>
                        <td>
                            <label style="display: block; margin-bottom: 8px;">
                                <input type="checkbox" name="required_fields[]" value="name" <?php checked(in_array('name', $required_fields), true); ?>>
                                Name
                            </label>
                            <label style="display: block; margin-bottom: 8px;">
                                <input type="checkbox" name="required_fields[]" value="email" <?php checked(in_array('email', $required_fields), true); ?>>
                                Email
                            </label>
                            <label style="display: block; margin-bottom: 8px;">
                                <input type="checkbox" name="required_fields[]" value="phone" <?php checked(in_array('phone', $required_fields), true); ?>>
                                Phone
                            </label>
                            <label style="display: block; margin-bottom: 8px;">
                                <input type="checkbox" name="required_fields[]" value="message" <?php checked(in_array('message', $required_fields), true); ?>>
                                Message
                            </label>
                        </td>
                    </tr>
                </table>
                
                <h2>Field Labels</h2>
                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="label_name">Name Field Label</label>
                        </th>
                        <td>
                            <input type="text" id="label_name" name="label_name" value="<?php echo esc_attr($label_name); ?>" class="regular-text">
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="label_email">Email Field Label</label>
                        </th>
                        <td>
                            <input type="text" id="label_email" name="label_email" value="<?php echo esc_attr($label_email); ?>" class="regular-text">
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="label_phone">Phone Field Label</label>
                        </th>
                        <td>
                            <input type="text" id="label_phone" name="label_phone" value="<?php echo esc_attr($label_phone); ?>" class="regular-text">
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="label_message">Message Field Label</label>
                        </th>
                        <td>
                            <input type="text" id="label_message" name="label_message" value="<?php echo esc_attr($label_message); ?>" class="regular-text">
                        </td>
                    </tr>
                </table>
                
                <h2>Field Placeholders</h2>
                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="placeholder_name">Name Placeholder</label>
                        </th>
                        <td>
                            <input type="text" id="placeholder_name" name="placeholder_name" value="<?php echo esc_attr($placeholder_name); ?>" class="regular-text">
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="placeholder_email">Email Placeholder</label>
                        </th>
                        <td>
                            <input type="text" id="placeholder_email" name="placeholder_email" value="<?php echo esc_attr($placeholder_email); ?>" class="regular-text">
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="placeholder_phone">Phone Placeholder</label>
                        </th>
                        <td>
                            <input type="text" id="placeholder_phone" name="placeholder_phone" value="<?php echo esc_attr($placeholder_phone); ?>" class="regular-text">
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="placeholder_message">Message Placeholder</label>
                        </th>
                        <td>
                            <textarea id="placeholder_message" name="placeholder_message" rows="2" class="large-text"><?php echo esc_textarea($placeholder_message); ?></textarea>
                        </td>
                    </tr>
                </table>
                
                <h2>Form Styling</h2>
                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="form_bg_color">Form Background Color</label>
                        </th>
                        <td>
                            <input type="text" id="form_bg_color" name="form_bg_color" value="<?php echo esc_attr($form_bg_color); ?>" class="color-picker">
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="form_text_color">Form Text Color</label>
                        </th>
                        <td>
                            <input type="text" id="form_text_color" name="form_text_color" value="<?php echo esc_attr($form_text_color); ?>" class="color-picker">
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="button_bg_color">Button Background Color</label>
                        </th>
                        <td>
                            <input type="text" id="button_bg_color" name="button_bg_color" value="<?php echo esc_attr($button_bg_color); ?>" class="color-picker">
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="button_text_color">Button Text Color</label>
                        </th>
                        <td>
                            <input type="text" id="button_text_color" name="button_text_color" value="<?php echo esc_attr($button_text_color); ?>" class="color-picker">
                        </td>
                    </tr>
                </table>
                
                <p class="submit">
                    <input type="submit" name="update_contact_settings" class="button-primary" value="Save Settings">
                </p>
            </form>
            
            <hr style="margin: 30px 0;">
            
            <h3>Usage</h3>
            <p>Use this shortcode to display the contact form on any page:</p>
            <code style="padding: 10px 15px; background: #f0f0f0; display: inline-block; border-radius: 4px; font-size: 14px;">[custom_contact_form]</code>
            
            <h3 style="margin-top: 30px;">Template Tag</h3>
            <p>Or use this PHP code in your theme templates:</p>
            <code style="padding: 10px 15px; background: #f0f0f0; display: inline-block; border-radius: 4px; font-size: 14px;">&lt;?php display_custom_contact_form(); ?&gt;</code>
        </div>
    </div>
    
    <script>
    jQuery(document).ready(function($) {
        // Initialize color pickers
        $('.color-picker').wpColorPicker();
    });
    </script>
    <?php
}

/**
 * Contact Form Submissions Page
 */
function contact_form_submissions_page() {
    // Handle deletion
    if (isset($_POST['delete_submission']) && wp_verify_nonce($_POST['delete_nonce'], 'delete_submission')) {
        $submission_id = intval($_POST['submission_id']);
        $submissions = get_option('contact_form_submissions', array());
        if (isset($submissions[$submission_id])) {
            unset($submissions[$submission_id]);
            update_option('contact_form_submissions', $submissions);
            echo '<div class="notice notice-success"><p>Submission deleted.</p></div>';
        }
    }
    
    // Handle mark as read
    if (isset($_POST['mark_read']) && wp_verify_nonce($_POST['read_nonce'], 'mark_read')) {
        $submission_id = intval($_POST['submission_id']);
        $submissions = get_option('contact_form_submissions', array());
        if (isset($submissions[$submission_id])) {
            $submissions[$submission_id]['read'] = true;
            update_option('contact_form_submissions', $submissions);
            echo '<div class="notice notice-success"><p>Marked as read.</p></div>';
        }
    }
    
    $submissions = get_option('contact_form_submissions', array());
    $submissions = array_reverse($submissions, true); // Most recent first
    
    // Count unread
    $unread_count = 0;
    foreach ($submissions as $sub) {
        if (!isset($sub['read']) || !$sub['read']) {
            $unread_count++;
        }
    }
    ?>
    <div class="wrap">
        <h1>Contact Form Submissions 
            <?php if ($unread_count > 0): ?>
                <span class="update-plugins count-<?php echo $unread_count; ?>"><span class="update-count"><?php echo $unread_count; ?></span></span>
            <?php endif; ?>
        </h1>
        
        <?php if (empty($submissions)): ?>
            <div style="text-align: center; padding: 60px 20px; background: #f8f9fa; border-radius: 8px; margin-top: 20px;">
                <span style="font-size: 48px; opacity: 0.3;">📧</span>
                <h3 style="margin: 20px 0 10px 0;">No Submissions Yet</h3>
                <p style="color: #666;">Contact form submissions will appear here.</p>
            </div>
        <?php else: ?>
            <div style="margin-top: 20px;">
                <?php foreach ($submissions as $id => $submission): 
                    $is_read = isset($submission['read']) && $submission['read'];
                ?>
                    <div style="background: <?php echo $is_read ? '#fff' : '#f0f8ff'; ?>; border: 1px solid #ddd; border-radius: 8px; padding: 20px; margin-bottom: 15px; <?php echo !$is_read ? 'border-left: 4px solid #0073aa;' : ''; ?>">
                        <div style="display: flex; justify-content: space-between; align-items: start; margin-bottom: 15px;">
                            <div>
                                <h3 style="margin: 0 0 5px 0;">
                                    <?php echo esc_html($submission['name']); ?>
                                    <?php if (!$is_read): ?>
                                        <span style="background: #0073aa; color: white; padding: 2px 8px; border-radius: 3px; font-size: 11px; font-weight: normal; margin-left: 8px;">NEW</span>
                                    <?php endif; ?>
                                </h3>
                                <p style="margin: 0; color: #666; font-size: 14px;">
                                    <?php echo esc_html($submission['email']); ?>
                                    <?php if (!empty($submission['phone'])): ?>
                                        • <?php echo esc_html($submission['phone']); ?>
                                    <?php endif; ?>
                                </p>
                                <p style="margin: 5px 0 0 0; color: #999; font-size: 13px;">
                                    <?php echo date('F j, Y g:i A', $submission['timestamp']); ?>
                                </p>
                            </div>
                            <div style="display: flex; gap: 8px;">
                                <?php if (!$is_read): ?>
                                    <form method="post" style="display: inline;">
                                        <?php wp_nonce_field('mark_read', 'read_nonce'); ?>
                                        <input type="hidden" name="submission_id" value="<?php echo $id; ?>">
                                        <button type="submit" name="mark_read" class="button" title="Mark as read">
                                            <span class="dashicons dashicons-yes"></span>
                                        </button>
                                    </form>
                                <?php endif; ?>
                                <a href="mailto:<?php echo esc_attr($submission['email']); ?>" class="button" title="Reply">
                                    <span class="dashicons dashicons-email"></span>
                                </a>
                                <form method="post" style="display: inline;" onsubmit="return confirm('Delete this submission?');">
                                    <?php wp_nonce_field('delete_submission', 'delete_nonce'); ?>
                                    <input type="hidden" name="submission_id" value="<?php echo $id; ?>">
                                    <button type="submit" name="delete_submission" class="button" title="Delete">
                                        <span class="dashicons dashicons-trash"></span>
                                    </button>
                                </form>
                            </div>
                        </div>
                        
                        <?php if (!empty($submission['message'])): ?>
                            <div style="background: #f8f9fa; padding: 15px; border-radius: 4px; margin-top: 15px;">
                                <strong style="display: block; margin-bottom: 8px; color: #333;">Message:</strong>
                                <p style="margin: 0; white-space: pre-wrap; line-height: 1.6;"><?php echo esc_html($submission['message']); ?></p>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    <?php
}

// File Upload Settings admin page
function file_upload_settings_admin_page() {
    // Handle form submission
    if (isset($_POST['update_upload_settings']) && wp_verify_nonce($_POST['upload_settings_nonce'], 'upload_settings_update')) {
        $max_file_size_mb = absint($_POST['max_file_size_mb']);
        $max_upload_time = absint($_POST['max_upload_time']);
        $memory_limit_mb = absint($_POST['memory_limit_mb']);
        
        update_option('custom_max_file_size_mb', $max_file_size_mb);
        update_option('custom_max_upload_time', $max_upload_time);
        update_option('custom_memory_limit_mb', $memory_limit_mb);
        
        add_action('admin_notices', function() {
            echo '<div class="notice notice-success"><p>File upload settings updated successfully!</p></div>';
        });
    }
    
    // Get current settings
    $max_file_size_mb = get_option('custom_max_file_size_mb', 64);
    $max_upload_time = get_option('custom_max_upload_time', 300);
    $memory_limit_mb = get_option('custom_memory_limit_mb', 256);
    
    // Get current PHP limits
    $current_upload_max = ini_get('upload_max_filesize');
    $current_post_max = ini_get('post_max_size');
    $current_memory = ini_get('memory_limit');
    $current_time = ini_get('max_execution_time');
    ?>
    <div class="wrap">
        <h1>File Upload Settings</h1>
        <p>Configure file upload limits to handle large photography files without needing plugins.</p>
        
        <!-- Current System Limits -->
        <div style="background: #f8f9fa; padding: 20px; border: 1px solid #ddd; border-radius: 4px; margin-bottom: 20px;">
            <h3>Current System Limits</h3>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px;">
                <div><strong>Upload Max:</strong> <?php echo esc_html($current_upload_max); ?></div>
                <div><strong>Post Max:</strong> <?php echo esc_html($current_post_max); ?></div>
                <div><strong>Memory Limit:</strong> <?php echo esc_html($current_memory); ?></div>
                <div><strong>Max Execution:</strong> <?php echo esc_html($current_time); ?>s</div>
            </div>
        </div>
        
        <!-- Settings Form -->
        <div style="background: white; padding: 20px; border: 1px solid #ddd; border-radius: 4px;">
            <h2>Upload Configuration</h2>
            
            <form method="post">
                <?php wp_nonce_field('upload_settings_update', 'upload_settings_nonce'); ?>
                
                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="max_file_size_mb">Maximum File Size (MB)</label>
                        </th>
                        <td>
                            <input type="number" id="max_file_size_mb" name="max_file_size_mb" value="<?php echo esc_attr($max_file_size_mb); ?>" min="1" max="1024" class="regular-text" />
                            <p class="description">Maximum size for individual file uploads (1-1024 MB)</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="max_upload_time">Upload Time Limit (seconds)</label>
                        </th>
                        <td>
                            <input type="number" id="max_upload_time" name="max_upload_time" value="<?php echo esc_attr($max_upload_time); ?>" min="30" max="3600" class="regular-text" />
                            <p class="description">Maximum time allowed for uploads (30-3600 seconds)</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="memory_limit_mb">Memory Limit (MB)</label>
                        </th>
                        <td>
                            <input type="number" id="memory_limit_mb" name="memory_limit_mb" value="<?php echo esc_attr($memory_limit_mb); ?>" min="128" max="2048" class="regular-text" />
                            <p class="description">PHP memory limit for processing uploads (128-2048 MB)</p>
                        </td>
                    </tr>
                </table>
                
                <p class="submit">
                    <input type="submit" name="update_upload_settings" class="button-primary" value="Save Upload Settings" />
                </p>
            </form>
            
            <hr style="margin: 30px 0;">
            
            <h3>Upload Test</h3>
            <div id="upload-test-area" style="border: 2px dashed #ddd; padding: 30px; text-align: center; border-radius: 4px;">
                <input type="file" id="test-upload" style="margin-bottom: 15px;" />
                <div id="upload-status"></div>
                <p style="color: #666; margin: 0;">Select a file to test current upload limits</p>
            </div>
            
            <script>
            document.getElementById('test-upload').addEventListener('change', function(e) {
                const file = e.target.files[0];
                const statusDiv = document.getElementById('upload-status');
                
                if (file) {
                    const fileSizeMB = (file.size / 1024 / 1024).toFixed(2);
                    const maxAllowed = <?php echo $max_file_size_mb; ?>;
                    
                    if (fileSizeMB > maxAllowed) {
                        statusDiv.innerHTML = '<div style="color: #d63384; font-weight: bold;">❌ File too large: ' + fileSizeMB + 'MB (limit: ' + maxAllowed + 'MB)</div>';
                    } else {
                        statusDiv.innerHTML = '<div style="color: #198754; font-weight: bold;">✅ File size OK: ' + fileSizeMB + 'MB</div>';
                    }
                }
            });
            </script>
            
            <div style="margin-top: 20px; padding: 15px; background: #fff3cd; border-left: 4px solid #ffc107; border-radius: 4px;">
                <h4 style="margin: 0 0 10px 0; color: #856404;">Important Notes</h4>
                <ul style="margin: 0; color: #856404;">
                    <li>Changes apply immediately to new uploads</li>
                    <li>Large files may take time to upload - be patient</li>
                    <li>Server limits may override these settings</li>
                    <li>Test with your largest photography files</li>
                </ul>
            </div>
        </div>
    </div>
    <?php
}

// Apply custom upload limits
function apply_custom_upload_limits() {
    $max_size_mb = get_option('custom_max_file_size_mb', 64);
    $max_time = get_option('custom_max_upload_time', 300);
    $memory_limit_mb = get_option('custom_memory_limit_mb', 256);
    
    // Set upload limits
    if ($max_size_mb > 0) {
        ini_set('upload_max_filesize', $max_size_mb . 'M');
        ini_set('post_max_size', ($max_size_mb + 8) . 'M');
    }
    
    if ($max_time > 0) {
        ini_set('max_execution_time', $max_time);
        ini_set('max_input_time', $max_time);
    }
    
    if ($memory_limit_mb > 0) {
        ini_set('memory_limit', $memory_limit_mb . 'M');
    }
    
    // Also set WordPress limits
    add_filter('upload_size_limit', function($size) use ($max_size_mb) {
        return $max_size_mb * 1024 * 1024; // Convert to bytes
    });
    
    add_filter('wp_max_upload_size', function($size) use ($max_size_mb) {
        return $max_size_mb * 1024 * 1024; // Convert to bytes
    });
}
add_action('init', 'apply_custom_upload_limits');

// Gallery management functions
function get_all_galleries() {
    // Derive galleries from tags assigned to store photos (store_photo_meta)
    $photo_meta = get_option('store_photo_meta', array());
    $galleries = array();

    // Optionally allow descriptions stored in portfolio_galleries to supplement tag-derived galleries
    $stored = get_option('portfolio_galleries', array());

    foreach ($photo_meta as $photo_name => $meta) {
        if (!empty($meta['tags']) && is_array($meta['tags'])) {
            foreach ($meta['tags'] as $tag) {
                $slug = sanitize_title($tag);
                if (!isset($galleries[$slug])) {
                    $galleries[$slug] = array(
                        'name' => $tag,
                        'description' => isset($stored[$slug]['description']) ? $stored[$slug]['description'] : '',
                        'created' => isset($stored[$slug]['created']) ? $stored[$slug]['created'] : ''
                    );
                }
            }
        }
    }

    // Keep deterministic ordering
    ksort($galleries);
    return $galleries;
}

function create_gallery($name, $description = '') {
    $galleries = get_all_galleries();
    $slug = sanitize_title($name);
    
    $galleries[$slug] = [
        'name' => $name,
        'description' => $description,
        'created' => current_time('mysql')
    ];
    
    update_option('portfolio_galleries', $galleries);
    return $slug;
}

function delete_gallery($slug) {
    $galleries = get_all_galleries();
    if (isset($galleries[$slug])) {
        unset($galleries[$slug]);
        update_option('portfolio_galleries', $galleries);
        
        // Also remove photo assignments for this gallery
        delete_option('gallery_photos_' . $slug);
    }
}

function get_gallery_thumbnail($slug) {
    $photos = get_gallery_photos($slug);
    if (!empty($photos)) {
        return $photos[0];
    }
    return null;
}

// Get photos assigned to a specific gallery
function get_gallery_photos($gallery_slug) {
    $galleries = get_all_galleries();
    if (!isset($galleries[$gallery_slug])) {
        return [];
    }

    $tag_name = $galleries[$gallery_slug]['name'];
    $store_photos = get_store_photos(); // Use the function that reads from filesystem
    $photo_meta = get_option('store_photo_meta', array());

    $photos = array();
    foreach ($store_photos as $photo) {
        $unique = isset($photo['unique_name']) ? $photo['unique_name'] : null;
        if (!$unique) continue;

        $meta = isset($photo_meta[$unique]) ? $photo_meta[$unique] : array();
        $tags = isset($meta['tags']) && is_array($meta['tags']) ? $meta['tags'] : array();

        // Case-insensitive tag match
        foreach ($tags as $t) {
            if (strcasecmp(trim($t), trim($tag_name)) === 0) {
                $photos[] = $photo;
                break;
            }
        }
    }

    return $photos;
}

// Assign photo to multiple galleries
function assign_photo_to_galleries($photo_id, $gallery_slugs) {
    // Gallery assignment is now tag-based via store_photo_meta; this helper will add tags
    $photo_meta = get_option('store_photo_meta', array());
    if (!isset($photo_meta[$photo_id])) {
        $photo_meta[$photo_id] = array();
    }

    $existing = isset($photo_meta[$photo_id]['tags']) ? $photo_meta[$photo_id]['tags'] : array();
    foreach ($gallery_slugs as $slug) {
        // Map slug back to tag name (use existing galleries mapping)
        $galleries = get_all_galleries();
        if (isset($galleries[$slug])) {
            $tag_name = $galleries[$slug]['name'];
            if (!in_array($tag_name, $existing)) {
                $existing[] = $tag_name;
            }
        }
    }

    $photo_meta[$photo_id]['tags'] = $existing;
    update_option('store_photo_meta', $photo_meta);

    return true;
}

// Helper function to format file size
function format_file_size($bytes) {
    if ($bytes >= 1073741824) {
        $bytes = number_format($bytes / 1073741824, 2) . ' GB';
    } elseif ($bytes >= 1048576) {
        $bytes = number_format($bytes / 1048576, 2) . ' MB';
    } elseif ($bytes >= 1024) {
        $bytes = number_format($bytes / 1024, 2) . ' KB';
    } elseif ($bytes > 1) {
        $bytes = $bytes . ' bytes';
    } elseif ($bytes == 1) {
        $bytes = $bytes . ' byte';
    } else {
        $bytes = '0 bytes';
    }
    
    return $bytes;
}

// Portfolio upload photo with gallery processing, tags, and captions
function portfolio_upload_photo($file, $title, $gallery_slugs = [], $tags = [], $caption = '') {
    if (!function_exists('wp_handle_upload')) {
        require_once(ABSPATH . 'wp-admin/includes/file.php');
    }
    
    $upload_dir = wp_upload_dir();
    $portfolio_folder = $upload_dir['basedir'] . '/portfolio-photos';
    $portfolio_url = $upload_dir['baseurl'] . '/portfolio-photos';
    
    // Create portfolio folder if it doesn't exist
    if (!file_exists($portfolio_folder)) {
        wp_mkdir_p($portfolio_folder);
        file_put_contents($portfolio_folder . '/index.html', '<!-- Portfolio Photos Directory -->');
    }
    
    // Handle upload
    $uploaded_file = wp_handle_upload($file, array('test_form' => false));
    
    if (isset($uploaded_file['error'])) {
        return new WP_Error('upload_error', $uploaded_file['error']);
    }
    
    $original_path = $uploaded_file['file'];
    $filename = basename($original_path);
    $name_without_ext = pathinfo($filename, PATHINFO_FILENAME);
    
    // Move to portfolio folder
    $new_path = $portfolio_folder . '/' . $filename;
    if (!rename($original_path, $new_path)) {
        return new WP_Error('move_error', 'Could not move uploaded file');
    }
    
    // Generate URLs
    $full_url = $portfolio_url . '/' . $filename;
    
    // Create thumbnail
    $thumbnail_path = $portfolio_folder . '/thumbs/';
    if (!file_exists($thumbnail_path)) {
        wp_mkdir_p($thumbnail_path);
    }
    
    $thumbnail_file = $thumbnail_path . $filename;
    $display_path = $portfolio_folder . '/display/';
    if (!file_exists($display_path)) {
        wp_mkdir_p($display_path);
    }
    
    $display_file = $display_path . $filename;
    
    // Create thumbnail (300x300 max)
    $thumbnail_created = create_portfolio_thumbnail($new_path, $thumbnail_file, 300);
    
    // Create display version with watermark (max 1200px width)
    $display_created = create_portfolio_display($new_path, $display_file, 1200);
    
    // Get image dimensions
    $image_info = getimagesize($new_path);
    $width = $image_info ? $image_info[0] : 0;
    $height = $image_info ? $image_info[1] : 0;
    
    // Determine orientation
    $orientation = 'normal';
    if ($width > $height) {
        $aspect_ratio = $width / $height;
        if ($aspect_ratio >= 2.5) {
            $orientation = 'panoramic';
        }
    }
    
    // Process tags
    if (is_string($tags)) {
        $tags = array_filter(array_map('trim', explode(',', $tags)));
    }
    
    // Store photo data
    $store_photos = get_option('store_photos', []);
    $store_photos[$name_without_ext] = [
        'unique_name' => $name_without_ext,
        'filename' => $filename,
        'title' => $title ?: $name_without_ext,
        'url' => $full_url,
        'full_url' => $full_url,
        'thumbnail_url' => $thumbnail_created ? $portfolio_url . '/thumbs/' . $filename : $full_url,
        'display_url' => $display_created ? $portfolio_url . '/display/' . $filename : $full_url,
        'path' => $new_path,
        'width' => $width,
        'height' => $height,
        'orientation' => $orientation,
        'file_size' => filesize($new_path),
        'original_size' => format_file_size(filesize($new_path)),
        'upload_date' => current_time('mysql'),
        'type' => 'portfolio',
        'tags' => $tags,
        'caption' => $caption
    ];
    
    update_option('store_photos', $store_photos);
    
    // Assign to galleries
    if (!empty($gallery_slugs)) {
        assign_photo_to_galleries($name_without_ext, $gallery_slugs);
    }
    
    return $name_without_ext;
}

// Create portfolio thumbnail
function create_portfolio_thumbnail($source_path, $thumbnail_path, $max_size = 300) {
    $image_info = getimagesize($source_path);
    if (!$image_info) return false;
    
    list($width, $height, $type) = $image_info;
    
    // Calculate new dimensions
    if ($width > $height) {
        $new_width = min($width, $max_size);
        $new_height = ($height * $new_width) / $width;
    } else {
        $new_height = min($height, $max_size);
        $new_width = ($width * $new_height) / $height;
    }
    
    // Create source image
    switch ($type) {
        case IMAGETYPE_JPEG:
            $source = imagecreatefromjpeg($source_path);
            break;
        case IMAGETYPE_PNG:
            $source = imagecreatefrompng($source_path);
            break;
        case IMAGETYPE_GIF:
            $source = imagecreatefromgif($source_path);
            break;
        default:
            return false;
    }
    
    if (!$source) return false;
    
    // Create thumbnail
    $thumbnail = imagecreatetruecolor($new_width, $new_height);
    
    // Preserve transparency for PNG/GIF
    if ($type == IMAGETYPE_PNG || $type == IMAGETYPE_GIF) {
        imagealphablending($thumbnail, false);
        imagesavealpha($thumbnail, true);
        $transparent = imagecolorallocatealpha($thumbnail, 255, 255, 255, 127);
        imagefill($thumbnail, 0, 0, $transparent);
    }
    
    imagecopyresampled($thumbnail, $source, 0, 0, 0, 0, $new_width, $new_height, $width, $height);
    
    // Save thumbnail
    switch ($type) {
        case IMAGETYPE_JPEG:
            $result = imagejpeg($thumbnail, $thumbnail_path, 85);
            break;
        case IMAGETYPE_PNG:
            $result = imagepng($thumbnail, $thumbnail_path);
            break;
        case IMAGETYPE_GIF:
            $result = imagegif($thumbnail, $thumbnail_path);
            break;
    }
    
    imagedestroy($source);
    imagedestroy($thumbnail);
    
    return $result;
}

// Create display version with watermark
function create_portfolio_display($source_path, $display_path, $max_width = 1200) {
    // First resize the image
    $image_info = getimagesize($source_path);
    if (!$image_info) return false;
    
    list($width, $height, $type) = $image_info;
    
    // Calculate new dimensions
    if ($width > $max_width) {
        $new_width = $max_width;
        $new_height = ($height * $new_width) / $width;
    } else {
        $new_width = $width;
        $new_height = $height;
    }
    
    // Create source image
    switch ($type) {
        case IMAGETYPE_JPEG:
            $source = imagecreatefromjpeg($source_path);
            break;
        case IMAGETYPE_PNG:
            $source = imagecreatefrompng($source_path);
            break;
        case IMAGETYPE_GIF:
            $source = imagecreatefromgif($source_path);
            break;
        default:
            return false;
    }
    
    if (!$source) return false;
    
    // Create resized image
    $resized = imagecreatetruecolor($new_width, $new_height);
    
    // Preserve transparency
    if ($type == IMAGETYPE_PNG || $type == IMAGETYPE_GIF) {
        imagealphablending($resized, false);
        imagesavealpha($resized, true);
        $transparent = imagecolorallocatealpha($resized, 255, 255, 255, 127);
        imagefill($resized, 0, 0, $transparent);
    }
    
    imagecopyresampled($resized, $source, 0, 0, 0, 0, $new_width, $new_height, $width, $height);
    
    // Add watermark if enabled
    $watermark_settings = get_option('store_watermark_settings', []);
    if (!empty($watermark_settings['enabled']) && $watermark_settings['enabled'] === '1') {
        add_watermark_to_image($resized, $new_width, $new_height, $watermark_settings);
    }
    
    // Save display image
    switch ($type) {
        case IMAGETYPE_JPEG:
            $result = imagejpeg($resized, $display_path, 85);
            break;
        case IMAGETYPE_PNG:
            $result = imagepng($resized, $display_path);
            break;
        case IMAGETYPE_GIF:
            $result = imagegif($resized, $display_path);
            break;
    }
    
    imagedestroy($source);
    imagedestroy($resized);
    
    return $result;
}

// Add watermark to image resource
function add_watermark_to_image($image_resource, $width, $height, $settings) {
    $watermark_text = isset($settings['text']) ? $settings['text'] : 'Andy Kemp Photography';
    $position = isset($settings['position']) ? $settings['position'] : 'bottom-right';
    
    // Create watermark
    $font_size = max(12, $width * 0.02); // Scale font size with image
    $text_color = imagecolorallocatealpha($image_resource, 255, 255, 255, 50); // Semi-transparent white
    
    // Calculate position
    $text_box = imagettfbbox($font_size, 0, __DIR__ . '/arial.ttf', $watermark_text);
    if (!$text_box) {
        // Fallback to built-in font
        $text_width = strlen($watermark_text) * $font_size * 0.6;
        $text_height = $font_size;
    } else {
        $text_width = $text_box[4] - $text_box[0];
        $text_height = $text_box[1] - $text_box[5];
    }
    
    $padding = 20;
    
    switch ($position) {
        case 'bottom-right':
            $x = $width - $text_width - $padding;
            $y = $height - $padding;
            break;
        case 'bottom-left':
            $x = $padding;
            $y = $height - $padding;
            break;
        case 'top-right':
            $x = $width - $text_width - $padding;
            $y = $text_height + $padding;
            break;
        case 'top-left':
            $x = $padding;
            $y = $text_height + $padding;
            break;
        case 'center':
            $x = ($width - $text_width) / 2;
            $y = ($height + $text_height) / 2;
            break;
        default:
            $x = $width - $text_width - $padding;
            $y = $height - $padding;
    }
    
    // Add text watermark
    imagestring($image_resource, 5, $x, $y - $text_height, $watermark_text, $text_color);
    
    return true;
}

// Portfolio admin pages
function portfolio_admin_page() {
    $galleries = get_all_galleries();
    
    // Handle flush rewrite rules
    if (isset($_POST['flush_rewrite_rules']) && wp_verify_nonce($_POST['flush_nonce'], 'flush_rewrite_rules')) {
        portfolio_flush_rewrite_rules();
        echo '<div class="notice notice-success"><p>Rewrite rules flushed! Gallery links should now work correctly.</p></div>';
    }
    
    // Handle bulk tag update
    if (isset($_POST['bulk_update_tags']) && wp_verify_nonce($_POST['bulk_tags_nonce'], 'bulk_update_tags')) {
        $selected_photos = isset($_POST['selected_gallery_photos']) ? $_POST['selected_gallery_photos'] : array();
        $new_tags = isset($_POST['bulk_new_tags']) ? sanitize_text_field($_POST['bulk_new_tags']) : '';
        $tag_action = isset($_POST['tag_action']) ? sanitize_text_field($_POST['tag_action']) : 'add';
        
        if (!empty($selected_photos) && !empty($new_tags)) {
            $tags_array = array_map('trim', explode(',', $new_tags));
            $tags_array = array_filter($tags_array);
            
            $photo_meta = get_option('store_photo_meta', array());
            $updated_count = 0;
            
            foreach ($selected_photos as $photo_name) {
                if (!isset($photo_meta[$photo_name])) {
                    $photo_meta[$photo_name] = array('tags' => array());
                }
                if (!isset($photo_meta[$photo_name]['tags'])) {
                    $photo_meta[$photo_name]['tags'] = array();
                }
                
                if ($tag_action === 'add') {
                    // Add tags (merge with existing)
                    $photo_meta[$photo_name]['tags'] = array_unique(array_merge($photo_meta[$photo_name]['tags'], $tags_array));
                } elseif ($tag_action === 'replace') {
                    // Replace all tags
                    $photo_meta[$photo_name]['tags'] = $tags_array;
                } elseif ($tag_action === 'remove') {
                    // Remove specific tags
                    $photo_meta[$photo_name]['tags'] = array_diff($photo_meta[$photo_name]['tags'], $tags_array);
                }
                $updated_count++;
            }
            
            update_option('store_photo_meta', $photo_meta);
            echo '<div class="notice notice-success"><p>' . $updated_count . ' photos updated with tags!</p></div>';
        }
    }
    
    // Handle caption update
    if (isset($_POST['update_gallery_caption']) && wp_verify_nonce($_POST['gallery_caption_nonce'], 'update_gallery_caption')) {
        $slug = sanitize_text_field($_POST['gallery_slug']);
        $caption = sanitize_textarea_field($_POST['gallery_caption']);
        
        $stored = get_option('portfolio_galleries', array());
        if (!isset($stored[$slug])) {
            $stored[$slug] = array();
        }
        $stored[$slug]['description'] = $caption;
        update_option('portfolio_galleries', $stored);
        
        echo '<div class="notice notice-success"><p>Gallery caption updated!</p></div>';
        $galleries = get_all_galleries(); // Refresh
    }
    
    // Get filtering parameters
    $filter_gallery = isset($_GET['filter_gallery']) ? sanitize_text_field($_GET['filter_gallery']) : '';
    $filter_tags = isset($_GET['filter_tags']) ? sanitize_text_field($_GET['filter_tags']) : '';
    $search_query = isset($_GET['search_photos']) ? sanitize_text_field($_GET['search_photos']) : '';
    
    // Get all photos with gallery info
    $all_photos = get_store_photos();
    $photo_meta = get_option('store_photo_meta', array());
    $gallery_photos = array();
    
    foreach ($all_photos as $photo) {
        $photo_name = $photo['unique_name'];
        $meta = isset($photo_meta[$photo_name]) ? $photo_meta[$photo_name] : array();
        $photo_tags = isset($meta['tags']) ? $meta['tags'] : array();
        
        // Apply filters
        $include_photo = true;
        
        // Gallery filter
        if ($filter_gallery) {
            if ($filter_gallery === '_none') {
                // Show only photos with no galleries
                if (!empty($photo_tags)) {
                    $include_photo = false;
                }
            } else {
                // Show photos in specific gallery
                $photo_galleries = array();
                foreach ($galleries as $slug => $gallery) {
                    if (in_array($slug, $photo_tags)) {
                        $photo_galleries[] = $slug;
                    }
                }
                if (!in_array($filter_gallery, $photo_galleries)) {
                    $include_photo = false;
                }
            }
        }
        
        // Tag filter (for filtering by specific gallery names)
        if ($filter_tags && $include_photo) {
            $filter_tags_array = array_map('trim', explode(',', $filter_tags));
            $has_tag = false;
            foreach ($filter_tags_array as $filter_tag) {
                if (in_array(strtolower($filter_tag), array_map('strtolower', $photo_tags))) {
                    $has_tag = true;
                    break;
                }
            }
            if (!$has_tag) {
                $include_photo = false;
            }
        }
        
        // Search query
        if ($search_query && $include_photo) {
            $search_lower = strtolower($search_query);
            $caption = isset($meta['caption']) ? $meta['caption'] : $photo['title'];
            if (strpos(strtolower($caption), $search_lower) === false && 
                strpos(strtolower($photo['filename']), $search_lower) === false) {
                $include_photo = false;
            }
        }
        
        if ($include_photo) {
            $gallery_photos[$photo_name] = array_merge($photo, array(
                'caption' => isset($meta['caption']) ? $meta['caption'] : $photo['title'],
                'tags' => $photo_tags
            ));
        }
    }
    
    ?>
    <div class="wrap galleries-admin-wrap">
        <h1>Galleries Management</h1>
        <p>Manage gallery photos with intelligent tag filtering and bulk editing.</p>
        
        <!-- Search and Filter Controls -->
        <div class="galleries-filter-section" style="background: #fff; padding: 20px; border: 1px solid #ddd; border-radius: 8px; margin-bottom: 20px;">
            <form method="get" class="galleries-filter-form">
                <input type="hidden" name="page" value="portfolio-management">
                
                <div style="display: grid; grid-template-columns: 1fr 1fr 1fr auto; gap: 15px; align-items: end;">
                    <div>
                        <label style="display: block; margin-bottom: 5px; font-weight: 600;">Search Photos:</label>
                        <input type="text" name="search_photos" value="<?php echo esc_attr($search_query); ?>" 
                               placeholder="Search by caption or filename..." class="regular-text">
                    </div>
                    
                    <div>
                        <label style="display: block; margin-bottom: 5px; font-weight: 600;">Filter by Gallery:</label>
                        <select name="filter_gallery" class="regular-text">
                            <option value="">All Photos</option>
                            <option value="_none" <?php selected($filter_gallery, '_none'); ?>>No Gallery</option>
                            <?php foreach ($galleries as $slug => $gallery): ?>
                                <option value="<?php echo esc_attr($slug); ?>" <?php selected($filter_gallery, $slug); ?>>
                                    <?php echo esc_html($gallery['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div>
                        <label style="display: block; margin-bottom: 5px; font-weight: 600;">Filter by Galleries:</label>
                        <input type="text" name="filter_tags" value="<?php echo esc_attr($filter_tags); ?>" 
                               placeholder="Aviation, Landscape..." class="regular-text" id="filter-tags-input">
                    </div>
                    
                    <div style="display: flex; gap: 8px; align-items: end;">
                        <button type="submit" class="button button-primary">Apply Filters</button>
                        <a href="<?php echo admin_url('admin.php?page=portfolio-management'); ?>" class="button">Clear</a>
                    </div>
                </div>
            </form>
            
            <?php if ($filter_gallery || $filter_tags || $search_query): ?>
                <div style="margin-top: 12px; padding: 10px; background: #e7f3ff; border-left: 4px solid #0073aa; font-size: 13px;">
                    <strong>Active Filters:</strong>
                    <?php if ($search_query): ?>
                        <span style="margin-left: 8px;">Search: "<?php echo esc_html($search_query); ?>"</span>
                    <?php endif; ?>
                    <?php if ($filter_gallery): ?>
                        <span style="margin-left: 8px;">Gallery: <?php echo $filter_gallery === '_none' ? 'No Gallery' : esc_html($galleries[$filter_gallery]['name']); ?></span>
                    <?php endif; ?>
                    <?php if ($filter_tags): ?>
                        <span style="margin-left: 8px;">Galleries: <?php echo esc_html($filter_tags); ?></span>
                    <?php endif; ?>
                    <span style="margin-left: 8px; color: #666;">(<?php echo count($gallery_photos); ?> photos found)</span>
                </div>
            <?php endif; ?>
        </div>
        
        <!-- Bulk Gallery Management -->
        <?php if (!empty($gallery_photos)): ?>
            <div class="bulk-tag-section" style="background: #fff; padding: 20px; border: 1px solid #ddd; border-radius: 8px; margin-bottom: 20px;">
                <form method="post" id="bulk-tags-form">
                    <?php wp_nonce_field('bulk_update_tags', 'bulk_tags_nonce'); ?>
                    
                    <div style="display: flex; align-items: center; gap: 15px; margin-bottom: 15px;">
                        <h3 style="margin: 0;">Bulk Gallery Management</h3>
                        <span id="selected-count" style="color: #666; font-size: 14px;">(0 photos selected)</span>
                    </div>
                    
                    <div style="display: grid; grid-template-columns: 1fr auto auto; gap: 15px; align-items: end;">
                        <div>
                            <label style="display: block; margin-bottom: 5px; font-weight: 600;">Galleries:</label>
                            <input type="text" name="bulk_new_tags" id="bulk-tags-input" 
                                   placeholder="Enter galleries separated by commas..." class="large-text" autocomplete="off">
                            <div id="tag-suggestions" class="tag-suggestions-dropdown"></div>
                        </div>
                        
                        <div>
                            <label style="display: block; margin-bottom: 5px; font-weight: 600;">Action:</label>
                            <select name="tag_action" class="regular-text">
                                <option value="add">Add to existing galleries</option>
                                <option value="replace">Replace all galleries</option>
                                <option value="remove">Remove these galleries</option>
                            </select>
                        </div>
                        
                        <button type="submit" name="bulk_update_tags" class="button button-primary" id="bulk-update-btn" disabled>
                            Update Selected Photos
                        </button>
                    </div>
                    
                    <div class="popular-tags-section" style="margin-top: 15px;">
                        <strong style="font-size: 13px;">Popular galleries:</strong>
                        <?php
                        $all_tags = array();
                        foreach ($photo_meta as $meta) {
                            if (isset($meta['tags'])) {
                                $all_tags = array_merge($all_tags, $meta['tags']);
                            }
                        }
                        $tag_counts = array_count_values($all_tags);
                        arsort($tag_counts);
                        $popular_tags = array_slice($tag_counts, 0, 15);
                        
                        foreach ($popular_tags as $tag => $count): ?>
                            <button type="button" class="tag-quick-add" data-tag="<?php echo esc_attr($tag); ?>" 
                                    style="margin: 4px; padding: 4px 10px; font-size: 12px; background: #f0f0f0; border: 1px solid #ddd; border-radius: 4px; cursor: pointer;">
                                <?php echo esc_html($tag); ?> (<?php echo $count; ?>)
                            </button>
                        <?php endforeach; ?>
                    </div>
                    
                    <!-- Hidden inputs for selected photos will be added by JavaScript -->
                    <div id="selected-photos-inputs"></div>
                </form>
            </div>
            
            <!-- Photo Grid with Selection -->
            <div style="background: #fff; padding: 20px; border: 1px solid #ddd; border-radius: 8px;">
                <div style="margin-bottom: 15px; display: flex; justify-content: space-between; align-items: center;">
                    <h3 style="margin: 0;">Gallery Photos</h3>
                    <label style="cursor: pointer;">
                        <input type="checkbox" id="select-all-photos"> Select All (<?php echo count($gallery_photos); ?>)
                    </label>
                </div>
                
                <div class="gallery-photos-grid" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 20px;">
                    <?php foreach ($gallery_photos as $photo_name => $photo): ?>
                        <div class="gallery-photo-card" style="position: relative; border: 1px solid #ddd; border-radius: 8px; overflow: hidden; cursor: pointer;" data-photo-id="<?php echo esc_attr($photo_name); ?>">
                            <div style="position: absolute; top: 10px; left: 10px; z-index: 10;">
                                <input type="checkbox" class="photo-checkbox" value="<?php echo esc_attr($photo_name); ?>" 
                                       style="width: 20px; height: 20px; cursor: pointer;">
                            </div>
                            <img src="<?php echo esc_url($photo['thumbnail_url']); ?>" 
                                 style="width: 100%; height: 150px; object-fit: cover; display: block;">
                            <div style="padding: 12px;">
                                <p style="margin: 0 0 8px 0; font-weight: 600; font-size: 13px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" 
                                   title="<?php echo esc_attr($photo['caption']); ?>">
                                    <?php echo esc_html($photo['caption']); ?>
                                </p>
                                <?php if (!empty($photo['tags'])): ?>
                                    <div style="font-size: 11px;">
                                        <?php foreach (array_slice($photo['tags'], 0, 3) as $tag): ?>
                                            <span style="display: inline-block; background: #e7f3ff; color: #0073aa; padding: 2px 6px; margin: 2px; border-radius: 3px;">
                                                <?php echo esc_html($tag); ?>
                                            </span>
                                        <?php endforeach; ?>
                                        <?php if (count($photo['tags']) > 3): ?>
                                            <span style="color: #666;">+<?php echo count($photo['tags']) - 3; ?> more</span>
                                        <?php endif; ?>
                                    </div>
                                <?php else: ?>
                                    <div style="font-size: 11px; color: #999; font-style: italic;">No galleries</div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php else: ?>
            <div style="text-align: center; padding: 40px; background: #f8f9fa; border-radius: 8px;">
                <h3>No Photos Found</h3>
                <?php if ($filter_gallery || $filter_tags || $search_query): ?>
                    <p>No photos match your current filters. Try adjusting your search criteria.</p>
                <?php else: ?>
                    <p>No photos assigned to galleries yet. Add galleries to photos in the <a href="<?php echo admin_url('admin.php?page=store-admin'); ?>">Photos</a> section.</p>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
    
    <!-- JavaScript for tag autocomplete and bulk selection -->
    <script>
    jQuery(document).ready(function($) {
        // All available tags from PHP
        const allTags = [
            <?php
            $all_existing_tags = array();
            $photo_meta = get_option('store_photo_meta', array());
            foreach ($photo_meta as $meta) {
                if (isset($meta['tags'])) {
                    $all_existing_tags = array_merge($all_existing_tags, $meta['tags']);
                }
            }
            $all_existing_tags = array_unique($all_existing_tags);
            foreach ($all_existing_tags as $tag) {
                echo "'" . esc_js($tag) . "',";
            }
            ?>
        ];
        
        // Tag autocomplete functionality
        function setupTagAutocomplete(inputId, suggestionsId) {
            const input = $('#' + inputId);
            const suggestionsDiv = $('#' + suggestionsId);
            
            input.on('input', function() {
                const value = $(this).val();
                const lastComma = value.lastIndexOf(',');
                const currentTag = lastComma >= 0 ? value.substring(lastComma + 1).trim() : value.trim();
                
                if (currentTag.length < 2) {
                    suggestionsDiv.hide().empty();
                    return;
                }
                
                const matches = allTags.filter(tag => 
                    tag.toLowerCase().includes(currentTag.toLowerCase()) && 
                    !value.split(',').map(t => t.trim().toLowerCase()).includes(tag.toLowerCase())
                ).slice(0, 8);
                
                if (matches.length > 0) {
                    suggestionsDiv.empty();
                    matches.forEach(tag => {
                        const item = $('<div class="tag-suggestion-item"></div>')
                            .text(tag)
                            .on('click', function() {
                                let newValue;
                                if (lastComma >= 0) {
                                    newValue = value.substring(0, lastComma + 1) + ' ' + tag + ', ';
                                } else {
                                    newValue = tag + ', ';
                                }
                                input.val(newValue).focus();
                                suggestionsDiv.hide().empty();
                            });
                        suggestionsDiv.append(item);
                    });
                    suggestionsDiv.show();
                } else {
                    suggestionsDiv.hide().empty();
                }
            });
            
            // Hide suggestions when clicking outside
            $(document).on('click', function(e) {
                if (!$(e.target).closest('#' + inputId + ', #' + suggestionsId).length) {
                    suggestionsDiv.hide();
                }
            });
        }
        
        // Setup autocomplete for both filter and bulk inputs
        setupTagAutocomplete('filter-tags-input', 'tag-suggestions');
        setupTagAutocomplete('bulk-tags-input', 'tag-suggestions');
        
        // Quick add tag buttons
        $('.tag-quick-add').on('click', function() {
            const tag = $(this).data('tag');
            const input = $('#bulk-tags-input');
            const current = input.val().trim();
            const tags = current ? current.split(',').map(t => t.trim()) : [];
            
            if (!tags.includes(tag)) {
                tags.push(tag);
                input.val(tags.join(', ') + (tags.length ? ', ' : ''));
            }
        });
        
        // Photo selection handling
        let selectedPhotos = new Set();
        
        function updateSelectedCount() {
            const count = selectedPhotos.size;
            $('#selected-count').text('(' + count + ' photo' + (count !== 1 ? 's' : '') + ' selected)');
            $('#bulk-update-btn').prop('disabled', count === 0);
            
            // Update hidden inputs
            $('#selected-photos-inputs').empty();
            selectedPhotos.forEach(photoId => {
                $('#selected-photos-inputs').append(
                    $('<input>').attr({
                        type: 'hidden',
                        name: 'selected_gallery_photos[]',
                        value: photoId
                    })
                );
            });
        }
        
        // Individual checkbox click
        $('.photo-checkbox').on('change', function() {
            const photoId = $(this).val();
            const card = $(this).closest('.gallery-photo-card');
            
            if ($(this).is(':checked')) {
                selectedPhotos.add(photoId);
                card.css('box-shadow', '0 0 0 3px #0073aa');
            } else {
                selectedPhotos.delete(photoId);
                card.css('box-shadow', 'none');
            }
            updateSelectedCount();
        });
        
        // Card click toggles checkbox
        $('.gallery-photo-card').on('click', function(e) {
            if (!$(e.target).is('input[type="checkbox"]')) {
                const checkbox = $(this).find('.photo-checkbox');
                checkbox.prop('checked', !checkbox.is(':checked')).trigger('change');
            }
        });
        
        // Select all checkbox
        $('#select-all-photos').on('change', function() {
            const isChecked = $(this).is(':checked');
            $('.photo-checkbox').each(function() {
                $(this).prop('checked', isChecked);
                const photoId = $(this).val();
                const card = $(this).closest('.gallery-photo-card');
                
                if (isChecked) {
                    selectedPhotos.add(photoId);
                    card.css('box-shadow', '0 0 0 3px #0073aa');
                } else {
                    selectedPhotos.delete(photoId);
                    card.css('box-shadow', 'none');
                }
            });
            updateSelectedCount();
        });
    });
    </script>
    
    <style>
    .tag-suggestions-dropdown {
        position: absolute;
        background: #fff;
        border: 1px solid #ddd;
        border-radius: 4px;
        box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        max-height: 200px;
        overflow-y: auto;
        z-index: 1000;
        display: none;
        margin-top: 4px;
        min-width: 250px;
    }
    
    .tag-suggestion-item {
        padding: 10px 15px;
        cursor: pointer;
        border-bottom: 1px solid #f0f0f0;
    }
    
    .tag-suggestion-item:hover {
        background: #f0f8ff;
        color: #0073aa;
    }
    
    .tag-suggestion-item:last-child {
        border-bottom: none;
    }
    
    .bulk-tag-section {
        position: relative;
    }
    
    .gallery-photo-card {
        transition: all 0.2s ease;
    }
    
    .gallery-photo-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(0,0,0,0.1) !important;
    }
    
    .tag-quick-add:hover {
        background: #e7f3ff !important;
        border-color: #0073aa !important;
        color: #0073aa;
    }
    </style>
    <?php
}

/**
 * Gallery Overview Admin Page - Shows statistics and gallery management
 */
function gallery_overview_admin_page() {
    $galleries = get_all_galleries();
    
    // Handle flush rewrite rules
    if (isset($_POST['flush_rewrite_rules']) && wp_verify_nonce($_POST['flush_nonce'], 'flush_rewrite_rules')) {
        portfolio_flush_rewrite_rules();
        echo '<div class="notice notice-success"><p>Rewrite rules flushed! Gallery links should now work correctly.</p></div>';
    }
    
    // Handle caption update
    if (isset($_POST['update_gallery_caption']) && wp_verify_nonce($_POST['gallery_caption_nonce'], 'update_gallery_caption')) {
        $slug = sanitize_text_field($_POST['gallery_slug']);
        $caption = sanitize_textarea_field($_POST['gallery_caption']);
        
        $stored = get_option('portfolio_galleries', array());
        if (!isset($stored[$slug])) {
            $stored[$slug] = array();
        }
        $stored[$slug]['description'] = $caption;
        update_option('portfolio_galleries', $stored);
        
        echo '<div class="notice notice-success"><p>Gallery caption updated!</p></div>';
        $galleries = get_all_galleries(); // Refresh
    }
    ?>
    <div class="wrap">
        <h1>Gallery Overview</h1>
        <p>View and manage your gallery statistics and captions.</p>
        
        <!-- Flush Rewrite Rules -->
        <div style="background: #fff3cd; border: 1px solid #ffeaa7; padding: 15px; border-radius: 4px; margin-bottom: 20px;">
            <h4 style="margin-top: 0;">Gallery Links Not Working?</h4>
            <p>If clicking on gallery thumbnails takes you to NextGEN gallery instead of your custom gallery pages, try flushing the rewrite rules:</p>
            <form method="post" style="margin: 0;">
                <?php wp_nonce_field('flush_rewrite_rules', 'flush_nonce'); ?>
                <button type="submit" name="flush_rewrite_rules" class="button button-secondary">Flush Rewrite Rules</button>
            </form>
        </div>
        
        <?php if (empty($galleries)): ?>
            <div style="text-align: center; padding: 40px; background: #f8f9fa; border-radius: 8px;">
                <h3>No Galleries Yet</h3>
                <p>Galleries are automatically created when you assign gallery names to photos in the <a href="<?php echo admin_url('admin.php?page=store-admin'); ?>">Photos</a> section.</p>
            </div>
        <?php else: ?>
            <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 20px; margin-top: 20px;">
                <?php foreach ($galleries as $slug => $gallery): 
                    $thumbnail = get_gallery_thumbnail($slug);
                    $default_caption = 'Photography collection featuring ' . strtolower($gallery['name']) . ' images';
                    $current_caption = !empty($gallery['description']) ? $gallery['description'] : $default_caption;
                    
                    // Count photos in this gallery
                    $photo_meta = get_option('store_photo_meta', array());
                    $photo_count = 0;
                    foreach ($photo_meta as $meta) {
                        if (isset($meta['tags']) && in_array($slug, $meta['tags'])) {
                            $photo_count++;
                        }
                    }
                ?>
                    <div style="background: white; border: 1px solid #ddd; border-radius: 8px; padding: 20px;">
                        <div style="display: flex; justify-content: space-between; align-items: start; margin-bottom: 10px;">
                            <h3 style="margin: 0;"><?php echo esc_html($gallery['name']); ?></h3>
                            <span style="background: #e7f3ff; color: #0073aa; padding: 4px 10px; border-radius: 12px; font-size: 12px; font-weight: 600;">
                                <?php echo $photo_count; ?> photo<?php echo $photo_count !== 1 ? 's' : ''; ?>
                            </span>
                        </div>
                        
                        <?php if ($thumbnail): ?>
                            <img src="<?php echo esc_url($thumbnail['thumbnail_url']); ?>" 
                                 style="width: 100%; height: 150px; object-fit: cover; border-radius: 4px; margin: 10px 0;">
                        <?php else: ?>
                            <div style="width: 100%; height: 150px; background: #f0f0f0; display: flex; align-items: center; justify-content: center; border-radius: 4px; margin: 10px 0; color: #666;">
                                No photos yet
                            </div>
                        <?php endif; ?>
                        
                        <form method="post" style="margin-top: 15px;">
                            <?php wp_nonce_field('update_gallery_caption', 'gallery_caption_nonce'); ?>
                            <input type="hidden" name="gallery_slug" value="<?php echo esc_attr($slug); ?>">
                            <label style="display: block; margin-bottom: 5px; font-weight: 600;">Caption:</label>
                            <textarea name="gallery_caption" class="large-text" rows="2" placeholder="<?php echo esc_attr($default_caption); ?>"><?php echo esc_textarea($current_caption); ?></textarea>
                            <button type="submit" name="update_gallery_caption" class="button" style="margin-top: 8px;">Update Caption</button>
                        </form>
                        
                        <div style="margin-top: 12px; padding-top: 12px; border-top: 1px solid #eee;">
                            <a href="<?php echo admin_url('admin.php?page=portfolio-management&filter_gallery=' . urlencode($slug)); ?>" class="button button-secondary" style="width: 100%; text-align: center;">
                                <span class="dashicons dashicons-images-alt2" style="vertical-align: middle;"></span> Manage Photos
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    <?php
}

function portfolio_galleries_page() {
    // Handle gallery creation
    if (isset($_POST['create_gallery']) && wp_verify_nonce($_POST['gallery_nonce'], 'gallery_management')) {
        $name = sanitize_text_field($_POST['gallery_name']);
        $description = sanitize_textarea_field($_POST['gallery_description']);
        create_gallery($name, $description);
        
        echo '<div class="notice notice-success"><p>Gallery created successfully!</p></div>';
    }
    
    // Handle gallery deletion
    if (isset($_POST['delete_gallery']) && wp_verify_nonce($_POST['delete_gallery_nonce'], 'delete_gallery')) {
        delete_gallery($_POST['gallery_slug']);
        
        echo '<div class="notice notice-success"><p>Gallery deleted successfully!</p></div>';
    }
    
    $galleries = get_all_galleries();
    ?>
    <div class="wrap">
        <h1>Gallery Management</h1>
        
        <div style="background: white; padding: 20px; border: 1px solid #ddd; border-radius: 8px; margin-bottom: 20px;">
            <h3>Create New Gallery</h3>
            <form method="post">
                <?php wp_nonce_field('gallery_management', 'gallery_nonce'); ?>
                
                <table class="form-table">
                    <tr>
                        <th><label for="gallery_name">Gallery Name</label></th>
                        <td><input type="text" id="gallery_name" name="gallery_name" class="regular-text" required></td>
                    </tr>
                    <tr>
                        <th><label for="gallery_description">Description</label></th>
                        <td><textarea id="gallery_description" name="gallery_description" class="large-text" rows="3"></textarea></td>
                    </tr>
                </table>
                
                <p class="submit">
                    <input type="submit" name="create_gallery" class="button button-primary" value="Create Gallery">
                </p>
            </form>
        </div>
        
        <div style="background: white; padding: 20px; border: 1px solid #ddd; border-radius: 8px;">
            <h3>Existing Galleries</h3>
            <?php if (empty($galleries)): ?>
                <p>No galleries created yet.</p>
            <?php else: ?>
                <table class="widefat striped">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Description</th>
                            <th>Created</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($galleries as $slug => $gallery): ?>
                            <tr>
                                <td><strong><?php echo esc_html($gallery['name']); ?></strong></td>
                                <td><?php echo esc_html($gallery['description']); ?></td>
                                <td><?php echo esc_html($gallery['created']); ?></td>
                                <td>
                                    <form method="post" style="display: inline;" onsubmit="return confirm('Delete this gallery?');">
                                        <?php wp_nonce_field('delete_gallery', 'delete_gallery_nonce'); ?>
                                        <input type="hidden" name="gallery_slug" value="<?php echo esc_attr($slug); ?>">
                                        <button type="submit" name="delete_gallery" class="button">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
    <?php
}

function portfolio_upload_page() {
    $galleries = get_all_galleries();
    
    // Handle single photo upload (for fallback)
    if (isset($_POST['upload_photo']) && isset($_FILES['photo_file'])) {
        if (!wp_verify_nonce($_POST['upload_nonce'], 'portfolio_upload')) {
            echo '<div class="notice notice-error"><p>Security check failed.</p></div>';
        } else {
            $title = sanitize_text_field($_POST['photo_title']);
            $selected_galleries = isset($_POST['galleries']) ? array_map('sanitize_text_field', $_POST['galleries']) : [];
            
            $result = portfolio_upload_photo($_FILES['photo_file'], $title, $selected_galleries);
            
            if (is_wp_error($result)) {
                echo '<div class="notice notice-error"><p>Upload failed: ' . esc_html($result->get_error_message()) . '</p></div>';
            } else {
                echo '<div class="notice notice-success"><p>Photo uploaded successfully and assigned to ' . count($selected_galleries) . ' gallery(s)!</p></div>';
            }
        }
    }
    ?>
    
    <div class="wrap">
        <h1>Upload Portfolio Photos</h1>
        <p>Upload high-resolution photos and assign them to multiple galleries. Thumbnails and watermarked display versions will be created automatically.</p>
        
        <div style="background: white; padding: 20px; border: 1px solid #ddd; border-radius: 8px; max-width: 800px;">
            <h3>Upload Photos</h3>
            
            <!-- Drag and Drop Upload Area -->
            <div id="upload-area" class="upload-area">
                <div class="upload-area-content">
                    <div class="upload-icon">📁</div>
                    <h4>Drag & Drop Photos Here</h4>
                    <p>or <button type="button" class="upload-browse-btn">Browse Files</button></p>
                    <p class="upload-help">Support multiple files: JPG, PNG, GIF</p>
                </div>
                <input type="file" id="file-input" multiple accept="image/*" style="display: none;">
            </div>
            
            <!-- Gallery Selection (Global) -->
            <div class="gallery-selection-global" style="margin-top: 20px;">
                <h4>Assign to Galleries (applies to all uploads):</h4>
                <?php if (!empty($galleries)): ?>
                    <div class="gallery-checkboxes">
                        <?php foreach ($galleries as $slug => $gallery): ?>
                            <label class="gallery-checkbox">
                                <input type="checkbox" name="global_galleries[]" value="<?php echo esc_attr($slug); ?>">
                                <span><?php echo esc_html($gallery['name']); ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="no-galleries">No galleries available. <a href="<?php echo admin_url('admin.php?page=portfolio-galleries'); ?>">Create a gallery</a> first.</p>
                <?php endif; ?>
            </div>
            
            <!-- Global Tags Input -->
            <div class="tags-selection-global" style="margin-top: 20px;">
                <h4>Add Tags (applies to all uploads):</h4>
                <input type="text" id="global-tags" placeholder="Enter tags separated by commas (e.g., landscape, nature, sunset)" class="large-text">
                <p class="description">Tags help categorize and filter your portfolio images. You can add multiple tags separated by commas.</p>
                <div class="popular-tags" id="popular-tags-section" style="margin-top: 10px;">
                    <strong>Popular tags:</strong>
                    <?php
                    $popular_tags = get_all_portfolio_tags();
                    $tag_counts = array_count_values($popular_tags);
                    arsort($tag_counts);
                    $top_tags = array_slice(array_keys($tag_counts), 0, 10);
                    
                    foreach ($top_tags as $tag): ?>
                        <button type="button" class="tag-suggestion" data-tag="<?php echo esc_attr($tag); ?>"><?php echo esc_html($tag); ?></button>
                    <?php endforeach; ?>
                </div>
            </div>
            
            <!-- Upload Queue -->
            <div id="upload-queue" class="upload-queue" style="display: none; margin-top: 20px;">
                <h4>Upload Queue</h4>
                <div id="upload-queue-items"></div>
                <div class="upload-queue-controls">
                    <button type="button" id="start-upload" class="button button-primary">Start Upload</button>
                    <button type="button" id="clear-queue" class="button">Clear Queue</button>
                    <div class="upload-progress-summary">
                        <span id="upload-progress-text">0 of 0 files uploaded</span>
                        <div class="progress-bar-container">
                            <div id="upload-progress-bar" class="progress-bar"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <?php if (!empty($galleries)): ?>
            <div style="background: white; padding: 20px; border: 1px solid #ddd; border-radius: 8px; margin-top: 20px;">
                <h3>Recent Uploads</h3>
                <?php 
                $store_photos = get_option('store_photos', []);
                $recent_photos = array_filter($store_photos, function($photo) {
                    return isset($photo['type']) && $photo['type'] === 'portfolio';
                });
                
                // Sort by upload date, most recent first
                uasort($recent_photos, function($a, $b) {
                    return strtotime($b['upload_date']) - strtotime($a['upload_date']);
                });
                
                $recent_photos = array_slice($recent_photos, 0, 8, true);
                
                if (!empty($recent_photos)): ?>
                    <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(120px, 1fr)); gap: 15px;">
                        <?php foreach ($recent_photos as $photo_id => $photo): ?>
                            <div style="text-align: center;">
                                <img src="<?php echo esc_url($photo['thumbnail_url']); ?>" 
                                     style="width: 100%; height: 80px; object-fit: cover; border-radius: 4px; border: 1px solid #ddd;">
                                <div style="font-size: 11px; margin-top: 5px; color: #666;">
                                    <?php echo esc_html($photo['title']); ?>
                                </div>
                                <div style="font-size: 10px; color: #999;">
                                    <?php echo date('M j', strtotime($photo['upload_date'])); ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p style="color: #666; font-style: italic;">No portfolio photos uploaded yet.</p>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
    
    <style>
    .upload-area {
        border: 3px dashed #ddd;
        border-radius: 12px;
        padding: 40px 20px;
        text-align: center;
        background: #fafafa;
        transition: all 0.3s ease;
        cursor: pointer;
        min-height: 200px;
        display: flex;
        align-items: center;
        justify-content: center;
    }
    
    .upload-area:hover,
    .upload-area.dragover {
        border-color: #0073aa;
        background: #f0f8ff;
        transform: translateY(-2px);
    }
    
    .upload-area-content {
        pointer-events: none;
    }
    
    .upload-icon {
        font-size: 48px;
        margin-bottom: 15px;
        opacity: 0.7;
    }
    
    .upload-area h4 {
        margin: 0 0 10px 0;
        color: #333;
    }
    
    .upload-area p {
        margin: 5px 0;
        color: #666;
    }
    
    .upload-browse-btn {
        background: none;
        border: none;
        color: #0073aa;
        text-decoration: underline;
        cursor: pointer;
        font-weight: 500;
        pointer-events: auto;
    }
    
    .upload-browse-btn:hover {
        color: #005177;
    }
    
    .upload-help {
        font-size: 0.9em;
        color: #999;
    }
    
    .gallery-selection-global {
        background: #f8f9fa;
        padding: 15px;
        border-radius: 8px;
        border: 1px solid #e0e0e0;
    }
    
    .gallery-selection-global h4 {
        margin: 0 0 15px 0;
    }
    
    .gallery-checkboxes {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 10px;
    }
    
    .gallery-checkbox {
        display: flex;
        align-items: center;
        gap: 8px;
        cursor: pointer;
        padding: 5px 0;
    }
    
    .gallery-checkbox input[type="checkbox"] {
        margin: 0;
    }
    
    .no-galleries {
        color: #d63384;
        font-style: italic;
        margin: 0;
    }
    
    .tags-selection-global {
        background: #f8f9fa;
        padding: 15px;
        border-radius: 8px;
        border: 1px solid #e0e0e0;
    }
    
    .tags-selection-global h4 {
        margin: 0 0 15px 0;
    }
    
    .popular-tags {
        margin-top: 10px;
    }
    
    .tag-suggestion {
        background: #e3f2fd;
        color: #1976d2;
        border: 1px solid #bbdefb;
        padding: 4px 8px;
        border-radius: 12px;
        font-size: 0.85em;
        margin: 2px 4px 2px 0;
        cursor: pointer;
        transition: all 0.2s ease;
    }
    
    .tag-suggestion:hover {
        background: #1976d2;
        color: white;
    }
    
    .upload-queue {
        background: #f8f9fa;
        border: 1px solid #e0e0e0;
        border-radius: 8px;
        padding: 20px;
    }
    
    .upload-queue h4 {
        margin: 0 0 15px 0;
    }
    
    .upload-queue-item {
        display: flex;
        align-items: center;
        gap: 15px;
        padding: 10px;
        background: white;
        border-radius: 6px;
        margin-bottom: 10px;
        border: 1px solid #ddd;
    }
    
    .upload-queue-item.uploading {
        border-color: #0073aa;
    }
    
    .upload-queue-item.success {
        border-color: #28a745;
        background: #f8fff8;
    }
    
    .upload-queue-item.error {
        border-color: #dc3545;
        background: #fff8f8;
    }
    
    .queue-item-preview {
        width: 60px;
        height: 60px;
        object-fit: cover;
        border-radius: 4px;
        background: #f0f0f0;
    }
    
    .queue-item-info {
        flex: 1;
    }
    
    .queue-item-name {
        font-weight: 500;
        margin-bottom: 4px;
    }
    
    .queue-item-size {
        font-size: 0.85em;
        color: #666;
    }
    
    .queue-item-progress {
        height: 4px;
        background: #e0e0e0;
        border-radius: 2px;
        margin-top: 8px;
        overflow: hidden;
    }
    
    .queue-item-progress-bar {
        height: 100%;
        background: #0073aa;
        width: 0%;
        transition: width 0.3s ease;
    }
    
    .queue-item-status {
        font-size: 0.85em;
        padding: 4px 8px;
        border-radius: 4px;
        font-weight: 500;
        min-width: 80px;
        text-align: center;
    }
    
    .queue-item-status.pending {
        background: #f0f0f0;
        color: #666;
    }
    
    .queue-item-status.uploading {
        background: #cce7ff;
        color: #0073aa;
    }
    
    .queue-item-status.success {
        background: #d4edda;
        color: #155724;
    }
    
    .queue-item-status.error {
        background: #f8d7da;
        color: #721c24;
    }
    
    .queue-item-remove {
        background: none;
        border: none;
        color: #dc3545;
        cursor: pointer;
        font-size: 18px;
        width: 30px;
        height: 30px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
    }
    
    .queue-item-remove:hover {
        background: #f8d7da;
    }
    
    .upload-queue-controls {
        display: flex;
        align-items: center;
        gap: 15px;
        margin-top: 20px;
        flex-wrap: wrap;
    }
    
    .upload-progress-summary {
        margin-left: auto;
        text-align: right;
        min-width: 200px;
    }
    
    .progress-bar-container {
        width: 200px;
        height: 6px;
        background: #e0e0e0;
        border-radius: 3px;
        margin-top: 5px;
        overflow: hidden;
    }
    
    .progress-bar {
        height: 100%;
        background: linear-gradient(45deg, #0073aa, #005177);
        width: 0%;
        transition: width 0.3s ease;
    }
    
    #upload-progress-text {
        font-size: 0.9em;
        color: #666;
        display: block;
    }
    </style>
    
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const uploadArea = document.getElementById('upload-area');
        const fileInput = document.getElementById('file-input');
        const browseBtns = document.querySelectorAll('.upload-browse-btn');
        const uploadQueue = document.getElementById('upload-queue');
        const queueItems = document.getElementById('upload-queue-items');
        const startUploadBtn = document.getElementById('start-upload');
        const clearQueueBtn = document.getElementById('clear-queue');
        const progressBar = document.getElementById('upload-progress-bar');
        const progressText = document.getElementById('upload-progress-text');
        
        let uploadFiles = [];
        let uploadInProgress = false;
        
        // Drag and drop handlers
        uploadArea.addEventListener('click', () => fileInput.click());
        browseBtns.forEach(btn => btn.addEventListener('click', () => fileInput.click()));
        
        uploadArea.addEventListener('dragover', (e) => {
            e.preventDefault();
            uploadArea.classList.add('dragover');
        });
        
        uploadArea.addEventListener('dragleave', () => {
            uploadArea.classList.remove('dragover');
        });
        
        uploadArea.addEventListener('drop', (e) => {
            e.preventDefault();
            uploadArea.classList.remove('dragover');
            
            const files = Array.from(e.dataTransfer.files);
            addFilesToQueue(files);
        });
        
        fileInput.addEventListener('change', (e) => {
            const files = Array.from(e.target.files);
            addFilesToQueue(files);
            e.target.value = ''; // Reset input
        });
        
        function addFilesToQueue(files) {
            const imageFiles = files.filter(file => file.type.startsWith('image/'));
            
            if (imageFiles.length !== files.length) {
                alert('Only image files are supported. Non-image files were ignored.');
            }
            
            imageFiles.forEach(file => {
                if (!uploadFiles.find(f => f.file.name === file.name && f.file.size === file.size)) {
                    const fileObj = {
                        id: Date.now() + Math.random(),
                        file: file,
                        status: 'pending',
                        progress: 0,
                        title: generateTitle(file.name)
                    };
                    
                    uploadFiles.push(fileObj);
                    addQueueItem(fileObj);
                }
            });
            
            updateQueueVisibility();
            updateProgressSummary();
        }
        
        function generateTitle(filename) {
            const nameWithoutExt = filename.substring(0, filename.lastIndexOf('.')) || filename;
            return nameWithoutExt.replace(/[-_]/g, ' ').replace(/\b\w/g, l => l.toUpperCase());
        }
        
        function addQueueItem(fileObj) {
            const queueItem = document.createElement('div');
            queueItem.className = 'upload-queue-item';
            queueItem.dataset.id = fileObj.id;
            
            // Create preview
            const preview = document.createElement('img');
            preview.className = 'queue-item-preview';
            
            if (fileObj.file.type.startsWith('image/')) {
                const reader = new FileReader();
                reader.onload = (e) => preview.src = e.target.result;
                reader.readAsDataURL(fileObj.file);
            }
            
            queueItem.innerHTML = `
                <div class="queue-item-info">
                    <div class="queue-item-name">${fileObj.title}</div>
                    <div class="queue-item-size">${formatFileSize(fileObj.file.size)}</div>
                    <div class="queue-item-progress">
                        <div class="queue-item-progress-bar"></div>
                    </div>
                </div>
                <div class="queue-item-status pending">Pending</div>
                <button type="button" class="queue-item-remove" onclick="removeQueueItem('${fileObj.id}')">&times;</button>
            `;
            
            queueItem.insertBefore(preview, queueItem.firstChild);
            queueItems.appendChild(queueItem);
        }
        
        window.removeQueueItem = function(id) {
            if (uploadInProgress) return;
            
            uploadFiles = uploadFiles.filter(f => f.id != id);
            const queueItem = document.querySelector(`[data-id="${id}"]`);
            if (queueItem) queueItem.remove();
            
            updateQueueVisibility();
            updateProgressSummary();
        };
        
        function updateQueueVisibility() {
            uploadQueue.style.display = uploadFiles.length > 0 ? 'block' : 'none';
        }
        
        function updateProgressSummary() {
            const completed = uploadFiles.filter(f => f.status === 'success').length;
            const total = uploadFiles.length;
            
            progressText.textContent = `${completed} of ${total} files uploaded`;
            progressBar.style.width = total > 0 ? `${(completed / total) * 100}%` : '0%';
        }
        
        function formatFileSize(bytes) {
            if (bytes === 0) return '0 Bytes';
            const k = 1024;
            const sizes = ['Bytes', 'KB', 'MB', 'GB'];
            const i = Math.floor(Math.log(bytes) / Math.log(k));
            return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
        }
        
        // Start upload
        startUploadBtn.addEventListener('click', async () => {
            if (uploadFiles.length === 0 || uploadInProgress) return;
            
            const selectedGalleries = Array.from(document.querySelectorAll('input[name="global_galleries[]"]:checked'))
                .map(cb => cb.value);
            const globalTags = document.getElementById('global-tags').value.trim();
            
            uploadInProgress = true;
            startUploadBtn.disabled = true;
            startUploadBtn.textContent = 'Uploading...';
            clearQueueBtn.disabled = true;
            
            for (let fileObj of uploadFiles.filter(f => f.status === 'pending')) {
                await uploadFile(fileObj, selectedGalleries, globalTags);
                updateProgressSummary();
            }
            
            uploadInProgress = false;
            startUploadBtn.disabled = false;
            startUploadBtn.textContent = 'Start Upload';
            clearQueueBtn.disabled = false;
            
            // Show completion message
            const completed = uploadFiles.filter(f => f.status === 'success').length;
            const failed = uploadFiles.filter(f => f.status === 'error').length;
            
            if (completed > 0) {
                alert(`Upload completed! ${completed} photos uploaded successfully${failed > 0 ? `, ${failed} failed` : ''}.`);
            }
        });
        
        async function uploadFile(fileObj, galleries, tags) {
            const queueItem = document.querySelector(`[data-id="${fileObj.id}"]`);
            const statusEl = queueItem.querySelector('.queue-item-status');
            const progressBar = queueItem.querySelector('.queue-item-progress-bar');
            
            fileObj.status = 'uploading';
            queueItem.classList.add('uploading');
            statusEl.className = 'queue-item-status uploading';
            statusEl.textContent = 'Uploading...';
            
            try {
                const formData = new FormData();
                formData.append('action', 'portfolio_upload_ajax');
                formData.append('photo_file', fileObj.file);
                formData.append('photo_title', fileObj.title);
                formData.append('galleries', JSON.stringify(galleries));
                formData.append('tags', tags);
                formData.append('nonce', '<?php echo wp_create_nonce("portfolio_upload_ajax"); ?>');
                
                const response = await fetch('<?php echo admin_url("admin-ajax.php"); ?>', {
                    method: 'POST',
                    body: formData
                });
                
                const result = await response.json();
                
                if (result.success) {
                    fileObj.status = 'success';
                    queueItem.classList.remove('uploading');
                    queueItem.classList.add('success');
                    statusEl.className = 'queue-item-status success';
                    statusEl.textContent = 'Completed';
                    progressBar.style.width = '100%';
                } else {
                    throw new Error(result.data || 'Upload failed');
                }
                
            } catch (error) {
                fileObj.status = 'error';
                queueItem.classList.remove('uploading');
                queueItem.classList.add('error');
                statusEl.className = 'queue-item-status error';
                statusEl.textContent = 'Failed';
                console.error('Upload error:', error);
            }
        }
        
        // Clear queue
        clearQueueBtn.addEventListener('click', () => {
            if (uploadInProgress) return;
            
            uploadFiles = [];
            queueItems.innerHTML = '';
            updateQueueVisibility();
            updateProgressSummary();
        });
        
        // Tag suggestions functionality
        const globalTagsInput = document.getElementById('global-tags');
        const tagSuggestions = document.querySelectorAll('.tag-suggestion');
        
        tagSuggestions.forEach(button => {
            button.addEventListener('click', function() {
                const tag = this.dataset.tag;
                const currentTags = globalTagsInput.value.trim();
                const tagsArray = currentTags ? currentTags.split(',').map(t => t.trim()) : [];
                
                if (!tagsArray.includes(tag)) {
                    tagsArray.push(tag);
                    globalTagsInput.value = tagsArray.join(', ');
                }
            });
        });
    });
    </script>
    <?php
}

// URL routing for individual gallery pages (use 'galleries' base)
add_action('init', 'portfolio_url_rewrite');
function portfolio_url_rewrite() {
    add_rewrite_rule('^galleries/([^/]+)/?$', 'index.php?gallery_slug=$matches[1]', 'top');
}

add_filter('query_vars', 'portfolio_query_vars');
function portfolio_query_vars($vars) {
    $vars[] = 'gallery_slug';
    return $vars;
}

add_action('template_redirect', 'portfolio_template_redirect');
function portfolio_template_redirect() {
    $gallery_slug = get_query_var('gallery_slug');
    
    if ($gallery_slug && function_exists('get_all_galleries')) {
        // Check if gallery exists
        $galleries = get_all_galleries();
        if (isset($galleries[$gallery_slug])) {
            include(get_template_directory() . '/single-gallery.php');
            exit;
        } else {
            // Gallery not found, redirect to main galleries
            wp_redirect('/galleries/');
            exit;
        }
    }
}

// Flush rewrite rules on theme activation
add_action('after_switch_theme', 'flush_rewrite_rules');

// Admin function to manually flush rewrite rules
function portfolio_flush_rewrite_rules() {
    portfolio_url_rewrite();
    flush_rewrite_rules();
}

// Add admin notice if rewrite rules need flushing
add_action('admin_notices', 'portfolio_rewrite_rules_notice');
function portfolio_rewrite_rules_notice() {
    if (isset($_GET['flush_portfolio_rules'])) {
        portfolio_flush_rewrite_rules();
        echo '<div class="notice notice-success is-dismissible"><p>Portfolio rewrite rules flushed successfully!</p></div>';
    }
}

// AJAX handler for portfolio uploads
add_action('wp_ajax_portfolio_upload_ajax', 'handle_portfolio_upload_ajax');
function handle_portfolio_upload_ajax() {
    // Verify nonce
    if (!wp_verify_nonce($_POST['nonce'], 'portfolio_upload_ajax')) {
        wp_send_json_error('Security check failed');
        return;
    }
    
    // Check if user has permission
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Insufficient permissions');
        return;
    }
    
    // Check if file was uploaded
    if (!isset($_FILES['photo_file']) || $_FILES['photo_file']['error'] !== UPLOAD_ERR_OK) {
        wp_send_json_error('No file uploaded or upload error');
        return;
    }
    
    $title = sanitize_text_field($_POST['photo_title']);
    $galleries = isset($_POST['galleries']) ? json_decode(stripslashes($_POST['galleries']), true) : [];
    $tags = isset($_POST['tags']) ? sanitize_text_field($_POST['tags']) : '';
    
    if (!is_array($galleries)) {
        $galleries = [];
    }
    
    $galleries = array_map('sanitize_text_field', $galleries);
    
    // Upload the photo
    $result = portfolio_upload_photo($_FILES['photo_file'], $title, $galleries, $tags);
    
    if (is_wp_error($result)) {
        wp_send_json_error($result->get_error_message());
    } else {
        wp_send_json_success([
            'photo_id' => $result,
            'title' => $title,
            'galleries' => $galleries,
            'message' => 'Photo uploaded successfully'
        ]);
    }
}

// AJAX handler for portfolio toggle
add_action('wp_ajax_toggle_portfolio', 'handle_toggle_portfolio');
function handle_toggle_portfolio() {
    // Verify nonce
    if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'toggle_portfolio_nonce')) {
        wp_send_json_error('Security check failed');
        return;
    }
    
    // Check if user has permission
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Insufficient permissions');
        return;
    }
    
    $photo_id = sanitize_text_field($_POST['photo_id']);
    $in_portfolio = $_POST['in_portfolio'] === '1';
    
    if (empty($photo_id)) {
        wp_send_json_error('Photo ID is required');
        return;
    }
    
    // Get all photos from storage
    $all_photos = get_store_photos();
    $updated = false;
    
    foreach ($all_photos as &$photo) {
        if ($photo['unique_name'] === $photo_id) {
            $photo['portfolio'] = $in_portfolio;
            $updated = true;
            break;
        }
    }
    
    if (!$updated) {
        wp_send_json_error('Photo not found');
        return;
    }
    
    // Save updated photos
    update_option('store_photos', $all_photos);
    
    wp_send_json_success([
        'message' => 'Portfolio status updated',
        'in_portfolio' => $in_portfolio
    ]);
}

add_action('admin_init', 'apply_custom_upload_limits');

/**
 * Store Pricing admin page
 */
function store_pricing_admin_page() {
    // Handle settings update
    if (isset($_POST['update_pricing']) && wp_verify_nonce($_POST['store_pricing_nonce'], 'store_pricing_update')) {
        handle_store_pricing_update();
    }
    
    // Get current pricing settings
    $pricing = get_store_pricing_settings();
    ?>
    <div class="wrap">
        <h1>Store Pricing Settings</h1>
        
        <form method="post" class="store-pricing-form">
            <?php wp_nonce_field('store_pricing_update', 'store_pricing_nonce'); ?>
            
            <div class="pricing-sections">
                <!-- Currency Settings -->
                <div class="pricing-section">
                    <h2>Currency Settings</h2>
                    <table class="form-table">
                        <tr>
                            <th scope="row">Currency</th>
                            <td>
                                <select name="currency" id="currency">
                                    <option value="GBP" <?php selected($pricing['currency'], 'GBP'); ?>>£ (GBP - British Pound)</option>
                                    <option value="USD" <?php selected($pricing['currency'], 'USD'); ?>>$ (USD - US Dollar)</option>
                                    <option value="EUR" <?php selected($pricing['currency'], 'EUR'); ?>>€ (EUR - Euro)</option>
                                    <option value="CAD" <?php selected($pricing['currency'], 'CAD'); ?>>$ (CAD - Canadian Dollar)</option>
                                    <option value="AUD" <?php selected($pricing['currency'], 'AUD'); ?>>$ (AUD - Australian Dollar)</option>
                                </select>
                                <p class="description">Select the currency for your store pricing.</p>
                            </td>
                        </tr>
                    </table>
                </div>
                
                <!-- Print Type Pricing -->
                <div class="pricing-section">
                    <h2>Print Type Pricing</h2>
                    <table class="form-table">
                        <tr>
                            <th scope="row">Digital Download</th>
                            <td>
                                <input type="number" name="price_digital" value="<?php echo esc_attr($pricing['price_digital']); ?>" step="0.01" min="0" class="small-text">
                                <p class="description">Base price for digital downloads.</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">Print (Unframed)</th>
                            <td>
                                <input type="number" name="price_print_unframed" value="<?php echo esc_attr($pricing['price_print_unframed']); ?>" step="0.01" min="0" class="small-text">
                                <p class="description">Base price for unframed prints.</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">Frame Add-on Cost</th>
                            <td>
                                <input type="number" name="price_frame_addon" value="<?php echo esc_attr($pricing['price_frame_addon']); ?>" step="0.01" min="0" class="small-text">
                                <p class="description">Additional cost to add framing to any print.</p>
                            </td>
                        </tr>
                    </table>
                </div>
                
                <!-- Print Size Pricing -->
                <div class="pricing-section">
                    <h2>Print Size Add-on Pricing</h2>
                    <p>These are additional costs added to the base print price for larger sizes.</p>
                    <table class="form-table">
                        <tr>
                            <th scope="row">6" x 4" (Standard)</th>
                            <td>
                                <input type="number" name="size_6x4" value="<?php echo esc_attr($pricing['size_6x4']); ?>" step="0.01" min="0" class="small-text">
                                <p class="description">No additional charge (usually 0).</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">8" x 6"</th>
                            <td>
                                <input type="number" name="size_8x6" value="<?php echo esc_attr($pricing['size_8x6']); ?>" step="0.01" min="0" class="small-text">
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">10" x 8"</th>
                            <td>
                                <input type="number" name="size_10x8" value="<?php echo esc_attr($pricing['size_10x8']); ?>" step="0.01" min="0" class="small-text">
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">12" x 8"</th>
                            <td>
                                <input type="number" name="size_12x8" value="<?php echo esc_attr($pricing['size_12x8']); ?>" step="0.01" min="0" class="small-text">
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">16" x 12"</th>
                            <td>
                                <input type="number" name="size_16x12" value="<?php echo esc_attr($pricing['size_16x12']); ?>" step="0.01" min="0" class="small-text">
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">20" x 16"</th>
                            <td>
                                <input type="number" name="size_20x16" value="<?php echo esc_attr($pricing['size_20x16']); ?>" step="0.01" min="0" class="small-text">
                            </td>
                        </tr>
                    </table>
                </div>
                
                <!-- Panoramic Print Size Pricing -->
                <div class="pricing-section">
                    <h2>Panoramic Print Size Add-on Pricing</h2>
                    <p>These are additional costs for panoramic photo print sizes.</p>
                    <table class="form-table">
                        <tr>
                            <th scope="row">12" x 4" (Panoramic Standard)</th>
                            <td>
                                <input type="number" name="pano_size_12x4" value="<?php echo esc_attr($pricing['pano_size_12x4']); ?>" step="0.01" min="0" class="small-text">
                                <p class="description">No additional charge (usually 0).</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">18" x 6"</th>
                            <td>
                                <input type="number" name="pano_size_18x6" value="<?php echo esc_attr($pricing['pano_size_18x6']); ?>" step="0.01" min="0" class="small-text">
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">24" x 8"</th>
                            <td>
                                <input type="number" name="pano_size_24x8" value="<?php echo esc_attr($pricing['pano_size_24x8']); ?>" step="0.01" min="0" class="small-text">
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">36" x 12"</th>
                            <td>
                                <input type="number" name="pano_size_36x12" value="<?php echo esc_attr($pricing['pano_size_36x12']); ?>" step="0.01" min="0" class="small-text">
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">48" x 16"</th>
                            <td>
                                <input type="number" name="pano_size_48x16" value="<?php echo esc_attr($pricing['pano_size_48x16']); ?>" step="0.01" min="0" class="small-text">
                            </td>
                        </tr>
                    </table>
                </div>
                
                <!-- Delivery Settings -->
                <div class="pricing-section">
                    <h2>Delivery Settings</h2>
                    <table class="form-table">
                        <tr>
                            <th scope="row">Postage/Delivery Cost</th>
                            <td>
                                <input type="number" name="postage_cost" value="<?php echo esc_attr($pricing['postage_cost']); ?>" step="0.01" min="0" class="small-text">
                                <p class="description">Flat rate shipping/postage cost per order.</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">Free Delivery Threshold</th>
                            <td>
                                <input type="number" name="free_delivery_threshold" value="<?php echo esc_attr($pricing['free_delivery_threshold']); ?>" step="0.01" min="0" class="small-text">
                                <p class="description">Order value for free delivery (0 to disable free delivery).</p>
                            </td>
                        </tr>
                    </table>
                </div>
            </div>
            
            <p class="submit">
                <input type="submit" name="update_pricing" class="button-primary" value="Update Pricing Settings">
            </p>
        </form>
    </div>
    
    <style>
    .pricing-sections {
        display: grid;
        gap: 30px;
        margin-top: 20px;
    }
    
    .pricing-section {
        background: #fff;
        padding: 20px;
        border: 1px solid #ddd;
        border-radius: 8px;
    }
    
    .pricing-section h2 {
        margin-top: 0;
        margin-bottom: 15px;
        color: #333;
        border-bottom: 1px solid #eee;
        padding-bottom: 10px;
    }
    
    .form-table th {
        width: 200px;
    }
    
    .small-text {
        width: 100px;
    }
    </style>
    <?php
}

/**
 * Get store pricing settings with defaults
 */
function get_store_pricing_settings() {
    $defaults = array(
        'currency' => 'GBP',
        'price_digital' => '5.00',
        'price_print_unframed' => '15.00',
        'price_frame_addon' => '20.00',
        'size_6x4' => '0.00',
        'size_8x6' => '5.00',
        'size_10x8' => '10.00',
        'size_12x8' => '15.00',
        'size_16x12' => '25.00',
        'size_20x16' => '40.00',
        'pano_size_12x4' => '0.00',
        'pano_size_18x6' => '8.00',
        'pano_size_24x8' => '15.00',
        'pano_size_36x12' => '30.00',
        'pano_size_48x16' => '50.00',
        'postage_cost' => '10.00',
        'free_delivery_threshold' => '0.00'
    );
    
    $saved_settings = get_option('store_pricing_settings', array());
    return array_merge($defaults, $saved_settings);
}

/**
 * Handle store pricing settings update
 */
function handle_store_pricing_update() {
    $settings = array(
        'currency' => sanitize_text_field($_POST['currency']),
        'price_digital' => floatval($_POST['price_digital']),
        'price_print_unframed' => floatval($_POST['price_print_unframed']),
        'price_frame_addon' => floatval($_POST['price_frame_addon']),
        'size_6x4' => floatval($_POST['size_6x4']),
        'size_8x6' => floatval($_POST['size_8x6']),
        'size_10x8' => floatval($_POST['size_10x8']),
        'size_12x8' => floatval($_POST['size_12x8']),
        'size_16x12' => floatval($_POST['size_16x12']),
        'size_20x16' => floatval($_POST['size_20x16']),
        'pano_size_12x4' => floatval($_POST['pano_size_12x4']),
        'pano_size_18x6' => floatval($_POST['pano_size_18x6']),
        'pano_size_24x8' => floatval($_POST['pano_size_24x8']),
        'pano_size_36x12' => floatval($_POST['pano_size_36x12']),
        'pano_size_48x16' => floatval($_POST['pano_size_48x16']),
        'postage_cost' => floatval($_POST['postage_cost']),
        'free_delivery_threshold' => floatval($_POST['free_delivery_threshold'])
    );
    
    if (update_option('store_pricing_settings', $settings)) {
        add_action('admin_notices', function() {
            echo '<div class="notice notice-success"><p>Pricing settings updated successfully!</p></div>';
        });
    } else {
        add_action('admin_notices', function() {
            echo '<div class="notice notice-error"><p>Failed to update pricing settings.</p></div>';
        });
    }
}

/**
 * Get currency symbol
 */
function get_currency_symbol($currency = null) {
    if ($currency === null) {
        $pricing = get_store_pricing_settings();
        $currency = $pricing['currency'];
    }
    
    $symbols = array(
        'GBP' => '£',
        'USD' => '$',
        'EUR' => '€',
        'CAD' => '$',
        'AUD' => '$'
    );
    
    return isset($symbols[$currency]) ? $symbols[$currency] : '$';
}

/**
 * Store Photos admin page
 */
function store_photos_admin_page() {
    // Handle photo upload
    if (isset($_POST['upload_photos']) && wp_verify_nonce($_POST['store_photos_nonce'], 'store_photos_upload')) {
        handle_store_photo_upload();
    }
    
    // Handle photo deletion
    if (isset($_POST['delete_photo']) && wp_verify_nonce($_POST['store_photos_nonce'], 'store_photos_delete')) {
        handle_store_photo_delete($_POST['photo_name']);
    }
    
    // Handle bulk actions
    if (isset($_POST['bulk_action']) && isset($_POST['selected_photos']) && wp_verify_nonce($_POST['store_photos_bulk_nonce'], 'store_photos_bulk')) {
        if ($_POST['bulk_action'] === 'delete' && !empty($_POST['selected_photos'])) {
            handle_bulk_photo_delete($_POST['selected_photos']);
        } elseif ($_POST['bulk_action'] === 'mark_panoramic' && !empty($_POST['selected_photos'])) {
            handle_bulk_panoramic_update($_POST['selected_photos'], 'add');
        } elseif ($_POST['bulk_action'] === 'mark_standard' && !empty($_POST['selected_photos'])) {
            handle_bulk_panoramic_update($_POST['selected_photos'], 'remove');
        } elseif ($_POST['bulk_action'] === 'add_to_portfolio' && !empty($_POST['selected_photos'])) {
            handle_bulk_portfolio_update($_POST['selected_photos'], 'add');
        } elseif ($_POST['bulk_action'] === 'remove_from_portfolio' && !empty($_POST['selected_photos'])) {
            handle_bulk_portfolio_update($_POST['selected_photos'], 'remove');
        }
    }
    
    // Handle individual portfolio toggle
    if (isset($_POST['toggle_portfolio']) && wp_verify_nonce($_POST['store_photos_portfolio_nonce'], 'store_photos_portfolio')) {
        handle_portfolio_toggle($_POST['photo_name'], $_POST['portfolio_action']);
    }
    
    // Handle photo metadata update
    if (isset($_POST['update_photo_meta']) && wp_verify_nonce($_POST['store_photos_meta_nonce'], 'store_photos_meta')) {
        handle_photo_meta_update($_POST['photo_name'], $_POST);
    }
    
    // Handle Azure upload for existing photo
    if (isset($_POST['upload_to_azure']) && wp_verify_nonce($_POST['azure_upload_nonce'], 'azure_upload_existing')) {
        handle_existing_photo_azure_upload($_POST['photo_name']);
    }
    
    // Handle bulk Azure upload
    if (isset($_POST['bulk_upload_azure']) && wp_verify_nonce($_POST['bulk_azure_nonce'], 'bulk_azure_upload')) {
        $upload_dir = wp_upload_dir();
        $photos = get_store_photos();
        $uploaded_count = 0;
        $failed_count = 0;
        $already_in_azure = 0;
        
        foreach ($photos as $photo) {
            $photo_name = $photo['filename'];
            
            // Check if already in Azure
            if (get_post_meta(get_page_by_path('store')->ID, "azure_blob_url_{$photo_name}", true)) {
                $already_in_azure++;
                continue;
            }
            
            // Find the original file
            $original_path = $upload_dir['basedir'] . '/' . $photo_name;
            
            if (file_exists($original_path)) {
                $blob_name = 'originals/' . $photo_name;
                $result = upload_to_azure_blob($original_path, $blob_name);
                
                if ($result && $result['success']) {
                    // Save Azure URL
                    update_post_meta(get_page_by_path('store')->ID, "azure_blob_url_{$photo_name}", $result['blob_url']);
                    update_post_meta(get_page_by_path('store')->ID, "azure_blob_name_{$photo_name}", $result['blob_name']);
                    
                    // Delete local original
                    unlink($original_path);
                    
                    $uploaded_count++;
                } else {
                    $failed_count++;
                }
            } else {
                $failed_count++;
            }
        }
        
        $message = "Bulk upload completed: {$uploaded_count} uploaded";
        if ($already_in_azure > 0) $message .= ", {$already_in_azure} already in Azure";
        if ($failed_count > 0) $message .= ", {$failed_count} failed";
        
        add_action('admin_notices', function() use ($message) {
            echo '<div class="notice notice-success"><p>' . esc_html($message) . '</p></div>';
        });
    }
    
    // Handle individual panoramic toggle
    if (isset($_POST['toggle_panoramic']) && wp_verify_nonce($_POST['store_photos_panoramic_nonce'], 'store_photos_panoramic')) {
        handle_panoramic_toggle($_POST['photo_name'], $_POST['panoramic_action']);
    }
    
    // Handle photo name update
    if (isset($_POST['update_photo_name']) && wp_verify_nonce($_POST['store_photos_edit_nonce'], 'store_photos_edit')) {
        handle_photo_name_update($_POST['photo_name'], $_POST['photo_title']);
    }
    
    // Get filtering and pagination parameters
    $search_term = isset($_GET['photo_search']) ? sanitize_text_field($_GET['photo_search']) : '';
    $filter_status = isset($_GET['filter_status']) ? sanitize_text_field($_GET['filter_status']) : 'all';
    $filter_tags = isset($_GET['filter_tags']) ? sanitize_text_field($_GET['filter_tags']) : '';
    
    // Get or set photos per page preference
    $user_id = get_current_user_id();
    if (isset($_GET['photos_per_page'])) {
        $photos_per_page = intval($_GET['photos_per_page']);
        update_user_meta($user_id, 'photos_per_page_preference', $photos_per_page);
    } else {
        $photos_per_page = get_user_meta($user_id, 'photos_per_page_preference', true);
        if (!$photos_per_page) {
            $photos_per_page = 12;
        }
    }
    
    // Get or set thumbnail size preference
    if (isset($_GET['thumbnail_size'])) {
        $thumbnail_size = sanitize_text_field($_GET['thumbnail_size']);
        update_user_meta($user_id, 'thumbnail_size_preference', $thumbnail_size);
    } else {
        $thumbnail_size = get_user_meta($user_id, 'thumbnail_size_preference', true);
        if (!$thumbnail_size) {
            $thumbnail_size = 'medium';
        }
    }
    
    $current_page = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
    
    // Get all galleries for filter dropdown
    $all_galleries = get_all_galleries();
    
    // Get and filter photos
    $all_photos = get_store_photos();
    $filtered_photos = filter_admin_photos($all_photos, $search_term, $filter_status, $filter_tags);
    
    // Calculate pagination
    $total_photos = count($filtered_photos);
    $total_pages = ceil($total_photos / $photos_per_page);
    $offset = ($current_page - 1) * $photos_per_page;
    $photos = array_slice($filtered_photos, $offset, $photos_per_page);
    ?>
    <div class="wrap">
        <h1>Store Photos Management</h1>
        
        <div class="store-admin-container">
            <!-- Upload Section -->
            <div class="store-upload-section">
                <h2>Upload New Photos</h2>
                <form method="post" enctype="multipart/form-data" class="store-upload-form">
                    <?php wp_nonce_field('store_photos_upload', 'store_photos_nonce'); ?>
                    
                    <div class="upload-area" id="upload-area">
                        <div class="upload-content">
                            <span class="dashicons dashicons-cloud-upload"></span>
                            <p>Drop photos here or click to select files</p>
                            <input type="file" id="photo-files" name="photo_files[]" multiple accept="image/*" style="display: none;">
                        </div>
                    </div>
                    
                    <div class="upload-instructions">
                        <h4>Instructions:</h4>
                        <ul>
                            <li>Supported formats: JPG, JPEG, PNG, GIF</li>
                            <li>Maximum file size: <?php echo wp_max_upload_size() / 1024 / 1024; ?>MB per file</li>
                            <li>Filenames will become unique photo IDs</li>
                            <li>Use descriptive names like: sunset-beach-2024.jpg</li>
                            <li>Avoid spaces and special characters</li>
                        </ul>
                    </div>
                    
                    <div id="file-preview" class="file-preview" style="display: none;">
                        <h4>Selected Files:</h4>
                        <div id="preview-list"></div>
                    </div>
                    
                    <div id="upload-progress" class="upload-progress" style="display: none;">
                        <h4>Upload Progress</h4>
                        <div class="progress-bar-container">
                            <div class="progress-bar" id="progress-bar">
                                <div class="progress-fill" id="progress-fill"></div>
                                <span class="progress-text" id="progress-text">0%</span>
                            </div>
                        </div>
                        <div id="upload-status" class="upload-status"></div>
                    </div>
                    
                    <button type="submit" name="upload_photos" class="button button-primary" id="upload-button">
                        <span class="dashicons dashicons-upload"></span> Upload Photos
                    </button>
                </form>
            </div>
            
            <!-- Existing Photos -->
            <div class="store-photos-section">
                <div class="photos-header">
                    <h2>Current Store Photos (<?php echo $total_photos; ?> total, showing <?php echo count($photos); ?>)</h2>
                    
                    <!-- Search and Filter Controls -->
                    <div class="photos-controls">
                        <form method="get" class="photos-filter-form">
                            <input type="hidden" name="page" value="<?php echo $_REQUEST['page']; ?>">
                            
                            <div class="control-row">
                                <div class="search-box">
                                    <input type="text" name="photo_search" value="<?php echo esc_attr($search_term); ?>" 
                                           placeholder="Search photos..." class="search-input">
                                    <button type="submit" class="search-btn">
                                        <span class="dashicons dashicons-search"></span>
                                    </button>
                                </div>
                                
                                <div class="filter-controls">
                                    <select name="filter_status" class="filter-select">
                                        <option value="all" <?php selected($filter_status, 'all'); ?>>All Photos</option>
                                        <option value="portfolio" <?php selected($filter_status, 'portfolio'); ?>>In Portfolio</option>
                                        <optgroup label="Galleries">
                                        <?php foreach ($all_galleries as $slug => $gallery) : ?>
                                            <option value="gallery_<?php echo esc_attr($slug); ?>" <?php selected($filter_status, 'gallery_' . $slug); ?>>
                                                <?php echo esc_html($gallery['name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                        </optgroup>
                                    </select>
                                    
                                    <select name="photos_per_page" class="per-page-select" onchange="this.form.submit()">
                                        <option value="6" <?php selected($photos_per_page, 6); ?>>6 per page</option>
                                        <option value="12" <?php selected($photos_per_page, 12); ?>>12 per page</option>
                                        <option value="24" <?php selected($photos_per_page, 24); ?>>24 per page</option>
                                        <option value="48" <?php selected($photos_per_page, 48); ?>>48 per page</option>
                                        <option value="100" <?php selected($photos_per_page, 100); ?>>100 per page</option>
                                    </select>
                                    
                                    <select name="thumbnail_size" class="thumbnail-size-select" onchange="this.form.submit()">
                                        <option value="small" <?php selected($thumbnail_size, 'small'); ?>>Small</option>
                                        <option value="medium" <?php selected($thumbnail_size, 'medium'); ?>>Medium</option>
                                        <option value="large" <?php selected($thumbnail_size, 'large'); ?>>Large</option>
                                    </select>
                                </div>
                            </div>
                            
                            <div class="filter-actions">
                                <button type="submit" class="button">Apply Filters</button>
                                <a href="<?php echo admin_url('admin.php?page=' . $_REQUEST['page']); ?>" class="button">Clear</a>
                                <?php if ($search_term || $filter_status !== 'all' || $filter_tags): ?>
                                    <span class="filter-status">Filters active</span>
                                <?php endif; ?>
                            </div>
                        </form>
                    </div>
                </div>
                
                <?php if (empty($photos)) : ?>
                    <p class="no-photos-message">No photos in store yet. Upload some photos above to get started!</p>
                <?php else : ?>
                    <form method="post" id="bulk-photos-form">
                        <?php wp_nonce_field('store_photos_bulk', 'store_photos_bulk_nonce'); ?>
                        
                        <div class="bulk-actions-bar">
                            <div class="bulk-actions-left">
                                <label class="select-all-container">
                                    <input type="checkbox" id="select-all-photos"> Select All
                                </label>
                                <select name="bulk_action" id="bulk-action">
                                    <option value="">Bulk Actions</option>
                                    <option value="delete">Delete Selected</option>
                                    <option value="mark_panoramic">Mark as Panoramic</option>
                                    <option value="mark_standard">Mark as Standard</option>
                                    <option value="add_to_portfolio">Add to Portfolio</option>
                                    <option value="remove_from_portfolio">Remove from Portfolio</option>
                                </select>
                                <button type="submit" class="button" id="bulk-action-btn" disabled onclick="return confirm('Are you sure you want to delete the selected photos? This action cannot be undone.');">Apply</button>
                            </div>
                            <div class="bulk-actions-center">
                                <?php
                                // Count photos not in Azure
                                $not_in_azure = 0;
                                foreach ($photos as $photo) {
                                    if (!get_post_meta(get_page_by_path('store')->ID, "azure_blob_url_{$photo['filename']}", true)) {
                                        $not_in_azure++;
                                    }
                                }
                                if ($not_in_azure > 0) : ?>
                                    <form method="post" style="display: inline;">
                                        <?php wp_nonce_field('bulk_azure_upload', 'bulk_azure_nonce'); ?>
                                        <button type="submit" name="bulk_upload_azure" class="button button-primary" style="background: #0073aa;">
                                            ☁️ Upload All to Azure (<?php echo $not_in_azure; ?> photos)
                                        </button>
                                    </form>
                                <?php else : ?>
                                    <span style="color: #46b450; font-weight: 500;">✅ All photos stored in Azure</span>
                                <?php endif; ?>
                            </div>
                            <div class="bulk-actions-right">
                                <span id="selection-count">0 photos selected</span>
                            </div>
                        </div>
                        
                        <div class="photos-grid photos-grid-<?php echo esc_attr($thumbnail_size); ?>">
                        <?php foreach ($photos as $photo) : ?>
                            <div class="photo-item-admin">
                                <div class="photo-checkbox">
                                    <input type="checkbox" name="selected_photos[]" value="<?php echo esc_attr($photo['unique_name']); ?>" class="photo-select">
                                </div>
                                <div class="photo-preview">
                                    <img src="<?php echo esc_url($photo['thumbnail_url']); ?>" alt="<?php echo esc_attr($photo['title']); ?>">
                                </div>
                                <div class="photo-details">
                                    <!-- Portfolio Metadata -->
                                    <?php 
                                    $photo_meta = get_option('store_photo_meta', array());
                                    $meta = isset($photo_meta[$photo['unique_name']]) ? $photo_meta[$photo['unique_name']] : array();
                                    $caption = isset($meta['caption']) ? $meta['caption'] : $photo['title'];
                                    $tags = isset($meta['tags']) ? implode(', ', $meta['tags']) : '';
                                    $orientation = isset($meta['orientation']) ? $meta['orientation'] : 'normal';
                                    ?>
                                    <form method="post" class="photo-meta-form">
                                        <?php wp_nonce_field('store_photos_meta', 'store_photos_meta_nonce'); ?>
                                        <input type="hidden" name="photo_name" value="<?php echo esc_attr($photo['unique_name']); ?>">
                                        
                                        <div class="form-group">
                                            <label>Caption:</label>
                                            <input type="text" name="photo_caption" value="<?php echo esc_attr($caption); ?>" 
                                                   placeholder="Enter photo caption">
                                        </div>
                                        
                                        <div class="form-group">
                                            <label>Galleries:</label>
                                            <input type="text" name="photo_tags" value="<?php echo esc_attr($tags); ?>" 
                                                   placeholder="Aviation, Black and White, Landscape">
                                        </div>
                                        
                                        <div class="form-group">
                                            <label>Orientation:</label>
                                            <select name="photo_orientation">
                                                <option value="normal" <?php selected($orientation, 'normal'); ?>>Normal</option>
                                                <option value="panoramic" <?php selected($orientation, 'panoramic'); ?>>Panoramic</option>
                                            </select>
                                        </div>
                                        
                                        <button type="submit" name="update_photo_meta" class="btn-update">
                                            <span class="dashicons dashicons-yes"></span> Update
                                        </button>
                                    </form>
                                    
                                    <div class="photo-info">
                                        <p class="photo-id">ID: <?php echo esc_html($photo['unique_name']); ?></p>
                                        <p class="photo-filename"><?php echo esc_html($photo['filename']); ?></p>
                                        <p class="photo-size"><?php echo size_format($photo['size']); ?></p>
                                        
                                        <?php
                                        // Show Azure storage status if enabled
                                        if (get_option('enable_azure_storage', 0)) {
                                            $azure_photos = get_option('azure_stored_photos', array());
                                            if (isset($azure_photos[$photo['unique_name']])) {
                                                echo '<p class="photo-azure azure-stored"><span class="dashicons dashicons-cloud"></span> Stored in Azure</p>';
                                            } else {
                                                echo '<p class="photo-azure azure-missing"><span class="dashicons dashicons-warning"></span> Not in Azure</p>';
                                                echo '<form method="post" class="azure-upload-form">';
                                                wp_nonce_field('azure_upload_existing', 'azure_upload_nonce');
                                                echo '<input type="hidden" name="photo_name" value="' . esc_attr($photo['unique_name']) . '">';
                                                echo '<button type="submit" name="upload_to_azure" class="btn-azure">';
                                                echo '<span class="dashicons dashicons-cloud-upload"></span> Upload to Azure</button>';
                                                echo '</form>';
                                            }
                                        }
                                        ?>
                                    </div>
                                </div>
                                <div class="photo-actions">
                                    <?php 
                                    $is_panoramic = get_option('panoramic_photos', array());
                                    $is_pano = in_array($photo['unique_name'], $is_panoramic);
                                    
                                    // Get portfolio status
                                    $photo_meta = get_option('store_photo_meta', array());
                                    $meta = isset($photo_meta[$photo['unique_name']]) ? $photo_meta[$photo['unique_name']] : array();
                                    $in_portfolio = isset($meta['show_in_portfolio']) ? $meta['show_in_portfolio'] : false; // Default to NOT show
                                    ?>
                                    
                                    <!-- Portfolio Checkbox -->
                                    <div class="portfolio-checkbox">
                                        <label>
                                            <input type="checkbox" class="portfolio-toggle" data-photo="<?php echo esc_attr($photo['unique_name']); ?>" <?php checked($in_portfolio); ?>>
                                            <span>In Portfolio</span>
                                        </label>
                                    </div>
                                    
                                    <!-- Action Buttons Row -->
                                    <div class="action-buttons">
                                        <form method="post" class="action-form">
                                            <?php wp_nonce_field('store_photos_panoramic', 'store_photos_panoramic_nonce'); ?>
                                            <input type="hidden" name="photo_name" value="<?php echo esc_attr($photo['unique_name']); ?>">
                                            <input type="hidden" name="panoramic_action" value="<?php echo $is_pano ? 'remove' : 'add'; ?>">
                                            <button type="submit" name="toggle_panoramic" class="btn-action <?php echo $is_pano ? 'btn-active' : 'btn-inactive'; ?>">
                                                <span class="dashicons dashicons-<?php echo $is_pano ? 'yes-alt' : 'format-image'; ?>"></span>
                                                <?php echo $is_pano ? 'Panoramic' : 'Mark Panoramic'; ?>
                                            </button>
                                        </form>
                                        
                                        <!-- View Link -->
                                        <a href="<?php echo esc_url($photo['full_url']); ?>" target="_blank" class="btn-action btn-view">
                                            <span class="dashicons dashicons-visibility"></span> View
                                        </a>
                                        
                                        <!-- Delete Button -->
                                        <form method="post" class="action-form delete-form" onsubmit="return confirm('Are you sure you want to delete this photo?');">
                                            <?php wp_nonce_field('store_photos_delete', 'store_photos_nonce'); ?>
                                            <input type="hidden" name="photo_name" value="<?php echo esc_attr($photo['unique_name']); ?>">
                                            <button type="submit" name="delete_photo" class="btn-action btn-delete">
                                                <span class="dashicons dashicons-trash"></span> Delete
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        </div>
                    </form>
                    
                    <!-- Pagination -->
                    <?php if ($total_pages > 1): ?>
                        <div class="photos-pagination">
                            <?php
                            $base_url = admin_url('admin.php?page=' . $_REQUEST['page']);
                            $query_params = array(
                                'photo_search' => $search_term,
                                'filter_status' => $filter_status,
                                'filter_tags' => $filter_tags,
                                'photos_per_page' => $photos_per_page
                            );
                            ?>
                            
                            <?php if ($current_page > 1): ?>
                                <a href="<?php echo add_query_arg(array_merge($query_params, array('paged' => 1)), $base_url); ?>" class="page-btn">« First</a>
                                <a href="<?php echo add_query_arg(array_merge($query_params, array('paged' => $current_page - 1)), $base_url); ?>" class="page-btn">‹ Previous</a>
                            <?php endif; ?>
                            
                            <span class="page-info">Page <?php echo $current_page; ?> of <?php echo $total_pages; ?></span>
                            
                            <?php if ($current_page < $total_pages): ?>
                                <a href="<?php echo add_query_arg(array_merge($query_params, array('paged' => $current_page + 1)), $base_url); ?>" class="page-btn">Next ›</a>
                                <a href="<?php echo add_query_arg(array_merge($query_params, array('paged' => $total_pages)), $base_url); ?>" class="page-btn">Last »</a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <style>
    .store-admin-container {
        display: grid;
        grid-template-columns: 1fr 2fr;
        gap: 30px;
        margin-top: 20px;
    }
    
    .store-upload-section,
    .store-photos-section {
        background: #fff;
        padding: 20px;
        border: 1px solid #ddd;
        border-radius: 8px;
    }
    
    /* Photos Header and Controls */
    .photos-header {
        margin-bottom: 25px;
    }
    
    .photos-header h2 {
        margin-bottom: 15px;
        color: #333;
    }
    
    .photos-controls {
        background: #f8f9fa;
        border: 1px solid #e9ecef;
        border-radius: 8px;
        padding: 16px;
        margin-bottom: 20px;
    }
    
    .control-row {
        display: grid;
        grid-template-columns: 300px 1fr;
        gap: 20px;
        align-items: end;
        margin-bottom: 12px;
    }
    
    .search-box {
        display: flex;
        gap: 0;
    }
    
    .search-input {
        flex: 1;
        padding: 8px 12px;
        border: 1px solid #ddd;
        border-right: none;
        border-radius: 6px 0 0 6px;
        font-size: 14px;
    }
    
    .search-btn {
        padding: 8px 12px;
        border: 1px solid #ddd;
        border-left: none;
        border-radius: 0 6px 6px 0;
        background: #f8f9fa;
        cursor: pointer;
        color: #666;
    }
    
    .search-btn:hover {
        background: #e9ecef;
    }
    
    .filter-controls {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
    }
    
    .filter-select,
    .tags-filter,
    .per-page-select {
        padding: 8px 12px;
        border: 1px solid #ddd;
        border-radius: 6px;
        font-size: 14px;
        background: white;
    }
    
    .filter-select {
        min-width: 140px;
    }
    
    .tags-filter {
        min-width: 160px;
    }
    
    .per-page-select {
        min-width: 120px;
    }
    
    .filter-actions {
        display: flex;
        align-items: center;
        gap: 10px;
    }
    
    .filter-status {
        background: #0073aa;
        color: white;
        padding: 4px 8px;
        border-radius: 4px;
        font-size: 12px;
        font-weight: 500;
    }
    
    /* Pagination Styles */
    .photos-pagination {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 10px;
        margin-top: 30px;
        padding: 20px;
        background: #f8f9fa;
        border-radius: 8px;
    }
    
    .page-btn {
        padding: 8px 12px;
        border: 1px solid #ddd;
        border-radius: 6px;
        background: white;
        color: #333;
        text-decoration: none;
        font-size: 14px;
        transition: all 0.3s ease;
    }
    
    .page-btn:hover {
        background: #0073aa;
        color: white;
        border-color: #0073aa;
        transform: translateY(-1px);
    }
    
    .page-info {
        padding: 8px 16px;
        background: white;
        border: 1px solid #ddd;
        border-radius: 6px;
        font-weight: 500;
        color: #666;
    }
    
    /* Responsive adjustments */
    @media (max-width: 768px) {
        .store-admin-container {
            grid-template-columns: 1fr;
        }
        
        .control-row {
            grid-template-columns: 1fr;
            gap: 12px;
        }
        
        .filter-controls {
            flex-direction: column;
        }
        
        .filter-select,
        .tags-filter,
        .per-page-select {
            width: 100%;
        }
        
        .photos-pagination {
            flex-wrap: wrap;
            gap: 8px;
        }
        
        .page-btn {
            padding: 6px 10px;
            font-size: 13px;
        }
    }
    
    .upload-area {
        border: 2px dashed #ddd;
        border-radius: 8px;
        padding: 40px;
        text-align: center;
        cursor: pointer;
        transition: border-color 0.3s ease;
        margin-bottom: 20px;
    }
    
    .upload-area:hover,
    .upload-area.dragover {
        border-color: #0073aa;
        background-color: #f6f7f7;
    }
    
    .upload-content .dashicons {
        font-size: 48px;
        color: #ddd;
        margin-bottom: 10px;
    }
    
    .upload-instructions {
        background: #f9f9f9;
        padding: 15px;
        border-radius: 4px;
        margin-bottom: 20px;
    }
    
    .upload-instructions ul {
        margin: 10px 0;
        padding-left: 20px;
    }
    
    .file-preview {
        margin: 20px 0;
        padding: 15px;
        background: #f9f9f9;
        border-radius: 4px;
    }
    
    .photos-grid {
        display: grid;
        gap: 20px;
        margin-top: 20px;
    }
    
    .photos-grid-small {
        grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
    }
    
    .photos-grid-medium {
        grid-template-columns: repeat(3, 1fr);
    }
    
    .photos-grid-large {
        grid-template-columns: repeat(2, 1fr);
    }
    
    .photo-item-admin {
        border: 1px solid #ddd;
        border-radius: 12px;
        overflow: hidden;
        background: #fff;
        position: relative;
        box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        transition: box-shadow 0.3s ease;
    }
    
    .photo-item-admin:hover {
        box-shadow: 0 4px 16px rgba(0,0,0,0.15);
    }
    
    .photo-checkbox {
        position: absolute;
        top: 12px;
        left: 12px;
        z-index: 2;
    }
    
    .photo-checkbox input[type="checkbox"] {
        width: 18px;
        height: 18px;
        cursor: pointer;
    }
    
    .photo-preview img {
        width: 100%;
        height: 200px;
        object-fit: cover;
    }
    
    .photo-details {
        padding: 20px;
    }
    
    /* Photo Meta Form Styling */
    .photo-meta-form {
        margin-bottom: 15px;
        background: #f8f9fa;
        border: 1px solid #e9ecef;
        border-radius: 8px;
        padding: 16px;
    }
    
    .form-group {
        margin-bottom: 12px;
    }
    
    .form-group:last-of-type {
        margin-bottom: 16px;
    }
    
    .form-group label {
        display: block;
        margin-bottom: 4px;
        font-weight: 500;
        color: #333;
        font-size: 13px;
    }
    
    .form-group input[type="text"],
    .form-group select {
        width: 100%;
        padding: 8px 12px;
        border: 1px solid #ddd;
        border-radius: 6px;
        font-size: 14px;
        transition: border-color 0.3s ease;
    }
    
    .form-group input[type="text"]:focus,
    .form-group select:focus {
        outline: none;
        border-color: #0073aa;
        box-shadow: 0 0 0 2px rgba(0,115,170,0.1);
    }
    
    .btn-update {
        background: #0073aa;
        color: white;
        border: none;
        padding: 8px 16px;
        border-radius: 6px;
        font-size: 13px;
        font-weight: 500;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        transition: background 0.3s ease;
    }
    
    .btn-update:hover {
        background: #005a87;
    }
    
    /* Photo Info Styling */
    .photo-info {
        margin-top: 12px;
        padding-top: 12px;
        border-top: 1px solid #e9ecef;
    }
    
    .photo-info p {
        margin: 4px 0;
        font-size: 12px;
        color: #666;
    }
    
    .photo-id {
        font-family: 'Courier New', monospace;
        background: #f0f0f0;
        padding: 3px 6px;
        border-radius: 4px;
        font-weight: 500;
    }
    
    .azure-stored {
        color: #0073aa !important;
        font-weight: 500;
    }
    
    .azure-missing {
        color: #d63638 !important;
    }
    
    .azure-upload-form {
        margin-top: 6px;
    }
    
    .btn-azure {
        background: #0073aa;
        color: white;
        border: none;
        padding: 6px 12px;
        border-radius: 4px;
        font-size: 12px;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 4px;
    }
    
    .btn-azure:hover {
        background: #005a87;
    }
    
    /* Photo Actions Styling */
    .photo-actions {
        padding: 16px 20px;
        border-top: 1px solid #e9ecef;
        background: #f8f9fa;
    }
    
    .action-buttons {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 8px;
    }
    
    .action-form {
        display: contents;
    }
    
    .btn-action {
        padding: 8px 12px;
        border: 1px solid #ddd;
        border-radius: 6px;
        background: white;
        color: #333;
        font-size: 12px;
        font-weight: 500;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        text-decoration: none;
        transition: all 0.3s ease;
        text-align: center;
    }
    
    .btn-action:hover {
        transform: translateY(-1px);
        box-shadow: 0 2px 8px rgba(0,0,0,0.15);
    }
    
    .btn-active {
        background: #0073aa;
        color: white;
        border-color: #0073aa;
    }
    
    .btn-inactive {
        background: white;
        color: #666;
        border-color: #ddd;
    }
    
    .btn-view {
        background: #f0f6fc;
        color: #0969da;
        border-color: #d0d7de;
    }
    
    .btn-view:hover {
        background: #0969da;
        color: white;
    }
    
    .btn-delete {
        background: #fff5f5;
        color: #d63638;
        border-color: #f87171;
    }
    
    .btn-delete:hover {
        background: #d63638;
        color: white;
        border-color: #d63638;
    }
    
    .no-photos-message {
        text-align: center;
        color: #666;
        font-style: italic;
        padding: 40px;
        background: #f9f9f9;
        border-radius: 4px;
    }
    
    .bulk-actions-bar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 15px;
        background: #f9f9f9;
        border: 1px solid #ddd;
        border-radius: 5px;
        margin-bottom: 20px;
        flex-wrap: wrap;
    }
    
    .bulk-actions-left, .bulk-actions-center, .bulk-actions-right {
        display: flex;
        align-items: center;
        gap: 10px;
    }
    
    .bulk-actions-center {
        flex: 1;
        justify-content: center;
    }
    
    @media (max-width: 768px) {
        .bulk-actions-bar {
            flex-direction: column;
            gap: 10px;
            align-items: stretch;
        }
        .bulk-actions-left, .bulk-actions-center, .bulk-actions-right {
            justify-content: center;
        }
    }
    
    .bulk-actions-bar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 15px;
        background: #f9f9f9;
        border: 1px solid #ddd;
        border-radius: 4px;
        margin-bottom: 20px;
    }
    
    .bulk-actions-left {
        display: flex;
        align-items: center;
        gap: 10px;
    }
    
    .bulk-actions-right {
        color: #666;
        font-size: 13px;
    }
    
    .select-all-container {
        display: flex;
        align-items: center;
        gap: 8px;
        cursor: pointer;
        font-weight: 500;
    }
    
    #bulk-action {
        min-width: 120px;
    }
    
    #selection-count {
        font-weight: 500;
        color: #0073aa;
    }
    
    .upload-progress {
        margin: 20px 0;
        padding: 20px;
        background: #f9f9f9;
        border: 1px solid #ddd;
        border-radius: 4px;
    }
    
    .progress-bar-container {
        margin: 10px 0;
    }
    
    .progress-bar {
        position: relative;
        width: 100%;
        height: 30px;
        background: #e0e0e0;
        border-radius: 15px;
        overflow: hidden;
        border: 1px solid #ccc;
    }
    
    .progress-fill {
        height: 100%;
        background: linear-gradient(90deg, #4CAF50 0%, #45a049 100%);
        width: 0%;
        transition: width 0.3s ease;
        border-radius: 15px;
    }
    
    .progress-text {
        position: absolute;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%);
        font-weight: 600;
        color: #333;
        font-size: 14px;
    }
    
    .upload-status {
        margin-top: 10px;
        font-size: 14px;
        color: #666;
    }
    
    .upload-status .success {
        color: #4CAF50;
        font-weight: 600;
    }
    
    .upload-status .error {
        color: #f44336;
        font-weight: 600;
    }

    @media (max-width: 1200px) {
        .store-admin-container {
            grid-template-columns: 1fr;
        }
    }
    
    /* Tag autocomplete styling */
    .photo-tag-suggestions {
        position: absolute;
        background: #fff;
        border: 1px solid #ddd;
        border-radius: 4px;
        box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        max-height: 200px;
        overflow-y: auto;
        z-index: 1000;
        display: none;
        min-width: 250px;
    }
    
    .photo-tag-suggestion-item {
        padding: 10px 15px;
        cursor: pointer;
        border-bottom: 1px solid #f0f0f0;
        transition: background 0.2s;
    }
    
    .photo-tag-suggestion-item:hover {
        background: #f0f8ff;
        color: #0073aa;
    }
    
    .photo-tag-suggestion-item:last-child {
        border-bottom: none;
    }
    
    .form-group {
        position: relative;
    }
    </style>
    
    <script>
    jQuery(document).ready(function($) {
        const uploadArea = $('#upload-area');
        const fileInput = $('#photo-files');
        const previewDiv = $('#file-preview');
        const previewList = $('#preview-list');
        
        // Click to select files
        uploadArea.on('click', function() {
            fileInput.click();
        });
        
        // Drag and drop functionality
        uploadArea.on('dragover dragenter', function(e) {
            e.preventDefault();
            uploadArea.addClass('dragover');
        });
        
        uploadArea.on('dragleave dragend drop', function(e) {
            uploadArea.removeClass('dragover');
        });
        
        uploadArea.on('drop', function(e) {
            e.preventDefault();
            const files = e.originalEvent.dataTransfer.files;
            fileInput[0].files = files;
            showFilePreview(files);
        });
        
        // File input change
        fileInput.on('change', function() {
            showFilePreview(this.files);
        });
        
        // Upload progress handling
        $('.store-upload-form').on('submit', function(e) {
            e.preventDefault();
            
            const files = fileInput[0].files;
            if (files.length === 0) {
                alert('Please select files to upload');
                return;
            }
            
            uploadWithProgress(files);
        });
        
        function uploadWithProgress(files) {
            const progressDiv = $('#upload-progress');
            const progressFill = $('#progress-fill');
            const progressText = $('#progress-text');
            const statusDiv = $('#upload-status');
            const uploadButton = $('#upload-button');
            
            // Show progress bar
            progressDiv.show();
            uploadButton.prop('disabled', true).text('Uploading...');
            
            // Reset progress
            progressFill.css('width', '0%');
            progressText.text('0%');
            statusDiv.html('<div>Preparing upload...</div>');
            
            // Create FormData
            const formData = new FormData();
            formData.append('action', 'store_photo_upload_ajax');
            formData.append('store_photos_nonce', $('input[name="store_photos_nonce"]').val());
            
            for (let i = 0; i < files.length; i++) {
                formData.append('photo_files[]', files[i]);
            }
            
            // Upload with progress
            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: formData,
                processData: false,
                contentType: false,
                xhr: function() {
                    const xhr = $.ajaxSettings.xhr();
                    if (xhr.upload) {
                        xhr.upload.addEventListener('progress', function(e) {
                            if (e.lengthComputable) {
                                const percentComplete = Math.round((e.loaded / e.total) * 100);
                                progressFill.css('width', percentComplete + '%');
                                progressText.text(percentComplete + '%');
                                statusDiv.html('<div>Uploading ' + files.length + ' file(s)... ' + percentComplete + '%</div>');
                            }
                        });
                    }
                    return xhr;
                },
                success: function(response) {
                    if (response.success) {
                        progressFill.css('width', '100%');
                        progressText.text('100%');
                        statusDiv.html('<div class="success">✅ Upload complete! Processing images...</div>');
                        
                        // Redirect to refresh page after success
                        setTimeout(function() {
                            window.location.reload();
                        }, 2000);
                    } else {
                        statusDiv.html('<div class="error">❌ Upload failed: ' + response.data + '</div>');
                        uploadButton.prop('disabled', false).html('<span class="dashicons dashicons-upload"></span> Upload Photos');
                    }
                },
                error: function() {
                    statusDiv.html('<div class="error">❌ Upload failed due to network error</div>');
                    uploadButton.prop('disabled', false).html('<span class="dashicons dashicons-upload"></span> Upload Photos');
                }
            });
        }
        
        function showFilePreview(files) {
            if (files.length > 0) {
                previewList.empty();
                previewDiv.show();
                
                Array.from(files).forEach(file => {
                    const fileName = file.name;
                    const fileSize = (file.size / 1024 / 1024).toFixed(2);
                    const fileItem = $(`
                        <div class="file-item">
                            <span class="dashicons dashicons-format-image"></span>
                            <strong>${fileName}</strong> (${fileSize}MB)
                        </div>
                    `);
                    previewList.append(fileItem);
                });
            } else {
                previewDiv.hide();
            }
        }
        
        // Bulk selection functionality
        const selectAllCheckbox = $('#select-all-photos');
        const photoCheckboxes = $('.photo-select');
        const bulkActionBtn = $('#bulk-action-btn');
        const bulkActionSelect = $('#bulk-action');
        const selectionCount = $('#selection-count');
        
        // Select all functionality
        selectAllCheckbox.on('change', function() {
            const isChecked = $(this).is(':checked');
            photoCheckboxes.prop('checked', isChecked);
            updateSelectionCount();
            updateBulkActionBtn();
        });
        
        // Individual checkbox change
        photoCheckboxes.on('change', function() {
            const totalCheckboxes = photoCheckboxes.length;
            const checkedCheckboxes = photoCheckboxes.filter(':checked').length;
            
            // Update select all checkbox state
            selectAllCheckbox.prop('checked', checkedCheckboxes === totalCheckboxes);
            selectAllCheckbox.prop('indeterminate', checkedCheckboxes > 0 && checkedCheckboxes < totalCheckboxes);
            
            updateSelectionCount();
            updateBulkActionBtn();
        });
        
        // Bulk action dropdown change
        bulkActionSelect.on('change', function() {
            updateBulkActionBtn();
        });
        
        function updateSelectionCount() {
            const checkedCount = photoCheckboxes.filter(':checked').length;
            
            if (checkedCount === 0) {
                selectionCount.text('0 photos selected');
            } else if (checkedCount === 1) {
                selectionCount.text('1 photo selected');
            } else {
                selectionCount.text(checkedCount + ' photos selected');
            }
        }
        
        function updateBulkActionBtn() {
            const checkedCount = photoCheckboxes.filter(':checked').length;
            const actionSelected = bulkActionSelect.val() !== '';
            
            bulkActionBtn.prop('disabled', checkedCount === 0 || !actionSelected);
        }
        
        // Initialize counts
        updateSelectionCount();
        updateBulkActionBtn();
        
        // Tag autocomplete functionality
        const allTags = [
            <?php
            $all_existing_tags = array();
            $photo_meta = get_option('store_photo_meta', array());
            foreach ($photo_meta as $meta) {
                if (isset($meta['tags'])) {
                    $all_existing_tags = array_merge($all_existing_tags, $meta['tags']);
                }
            }
            $all_existing_tags = array_unique($all_existing_tags);
            foreach ($all_existing_tags as $tag) {
                echo "'" . esc_js($tag) . "',";
            }
            ?>
        ];
        
        // Create suggestions dropdown for each tag input
        $('input[name="photo_tags"]').each(function() {
            const input = $(this);
            const formGroup = input.closest('.form-group');
            
            // Create suggestions dropdown if it doesn't exist
            if (formGroup.find('.photo-tag-suggestions').length === 0) {
                const suggestionsDiv = $('<div class="photo-tag-suggestions"></div>');
                formGroup.css('position', 'relative');
                formGroup.append(suggestionsDiv);
            }
            
            const suggestionsDiv = formGroup.find('.photo-tag-suggestions');
            
            input.on('input', function() {
                const value = $(this).val();
                const lastComma = value.lastIndexOf(',');
                const currentTag = lastComma >= 0 ? value.substring(lastComma + 1).trim() : value.trim();
                
                if (currentTag.length < 2) {
                    suggestionsDiv.hide().empty();
                    return;
                }
                
                const existingTags = value.split(',').map(t => t.trim().toLowerCase());
                const matches = allTags.filter(tag => 
                    tag.toLowerCase().includes(currentTag.toLowerCase()) && 
                    !existingTags.includes(tag.toLowerCase())
                ).slice(0, 8);
                
                if (matches.length > 0) {
                    suggestionsDiv.empty();
                    matches.forEach(tag => {
                        const item = $('<div class="photo-tag-suggestion-item"></div>')
                            .text(tag)
                            .on('click', function(e) {
                                e.stopPropagation();
                                let newValue;
                                if (lastComma >= 0) {
                                    newValue = value.substring(0, lastComma + 1) + ' ' + tag + ', ';
                                } else {
                                    newValue = tag + ', ';
                                }
                                input.val(newValue).focus();
                                suggestionsDiv.hide().empty();
                            });
                        suggestionsDiv.append(item);
                    });
                    
                    // Position the dropdown
                    const inputOffset = input.position();
                    suggestionsDiv.css({
                        top: input.outerHeight() + 4,
                        left: 0
                    });
                    suggestionsDiv.show();
                } else {
                    suggestionsDiv.hide().empty();
                }
            });
            
            // Hide suggestions when clicking outside
            $(document).on('click', function(e) {
                if (!$(e.target).closest('.form-group').length) {
                    $('.photo-tag-suggestions').hide();
                }
            });
        });
        
        // Portfolio checkbox toggle handler
        $('.portfolio-toggle').on('change', function() {
            const checkbox = $(this);
            const photoId = checkbox.data('photo');
            const inPortfolio = checkbox.is(':checked');
            
            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'toggle_portfolio',
                    photo_id: photoId,
                    in_portfolio: inPortfolio ? '1' : '0',
                    nonce: '<?php echo wp_create_nonce('toggle_portfolio_nonce'); ?>'
                },
                success: function(response) {
                    if (response.success) {
                        // Show success feedback
                        const label = checkbox.closest('.portfolio-checkbox');
                        const originalBg = label.css('background-color');
                        label.css('background-color', '#d4edda');
                        setTimeout(function() {
                            label.css('background-color', originalBg);
                        }, 500);
                    } else {
                        // Revert checkbox on error
                        checkbox.prop('checked', !inPortfolio);
                        alert('Failed to update portfolio status: ' + (response.data || 'Unknown error'));
                    }
                },
                error: function() {
                    // Revert checkbox on error
                    checkbox.prop('checked', !inPortfolio);
                    alert('Failed to update portfolio status. Please try again.');
                }
            });
        });
    });
    </script>
    <?php
}

/**
 * Generate a unique ID for photos (UUID v4 format)
 */
function generate_photo_uuid() {
    return sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
        mt_rand(0, 0xffff), mt_rand(0, 0xffff),
        mt_rand(0, 0xffff),
        mt_rand(0, 0x0fff) | 0x4000,
        mt_rand(0, 0x3fff) | 0x8000,
        mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
    );
}

/**
 * Handle photo upload from admin
 */
function handle_store_photo_upload() {
    if (empty($_FILES['photo_files']['name'][0])) {
        add_action('admin_notices', function() {
            echo '<div class="notice notice-error"><p>Please select at least one file to upload.</p></div>';
        });
        return;
    }
    
    $upload_dir = wp_upload_dir();
    $store_folder = $upload_dir['basedir'] . '/store-photos';
    
    // Ensure store folder exists
    if (!file_exists($store_folder)) {
        wp_mkdir_p($store_folder);
    }
    
    $uploaded_count = 0;
    $error_count = 0;
    $errors = array();
    $panoramic_detected = array();
    
    $files = $_FILES['photo_files'];
    
    for ($i = 0; $i < count($files['name']); $i++) {
        if ($files['error'][$i] !== UPLOAD_ERR_OK) {
            $error_count++;
            continue;
        }
        
        $file_name = sanitize_file_name($files['name'][$i]);
        $file_tmp = $files['tmp_name'][$i];
        $file_size = $files['size'][$i];
        
        // Check file type
        $file_info = pathinfo($file_name);
        $extension = strtolower($file_info['extension']);
        $allowed_types = array('jpg', 'jpeg', 'png', 'gif');
        
        if (!in_array($extension, $allowed_types)) {
            $errors[] = "Skipped {$file_name}: Unsupported file type.";
            $error_count++;
            continue;
        }
        
        // Check file size (WordPress upload limit)
        if ($file_size > wp_max_upload_size()) {
            $errors[] = "Skipped {$file_name}: File too large.";
            $error_count++;
            continue;
        }
        
        // Generate unique filename if file already exists
        $target_file = $store_folder . '/' . $file_name;
        $counter = 1;
        while (file_exists($target_file)) {
            $name_without_ext = $file_info['filename'];
            $new_name = $name_without_ext . '-' . $counter . '.' . $extension;
            $target_file = $store_folder . '/' . $new_name;
            $counter++;
        }
        
        // Move uploaded file
        if (move_uploaded_file($file_tmp, $target_file)) {
            $uploaded_count++;
            $processing_status = array();
            
            // Get unique name for processing
            $unique_name = pathinfo($target_file, PATHINFO_FILENAME);
            
            // Generate and store unique UUID for this photo
            $photo_uuid = generate_photo_uuid();
            $photo_meta = get_option('store_photo_meta', array());
            if (!isset($photo_meta[$unique_name])) {
                $photo_meta[$unique_name] = array();
            }
            $photo_meta[$unique_name]['uuid'] = $photo_uuid;
            $photo_meta[$unique_name]['filename'] = $file_name;
            $photo_meta[$unique_name]['upload_time'] = time();
            $photo_meta[$unique_name]['extension'] = $extension;
            update_option('store_photo_meta', $photo_meta);
            $processing_status[] = 'Metadata stored';
            
            // Auto-detect panoramic photos BEFORE processing (while original still exists)
            $image_info = @getimagesize($target_file);
            if ($image_info !== false) {
                $width = $image_info[0];
                $height = $image_info[1];
                $aspect_ratio = $width / $height;
                
                // Consider panoramic if aspect ratio >= 2.5:1
                if ($aspect_ratio >= 2.5) {
                    $panoramic_photos = get_option('panoramic_photos', array());
                    if (!in_array($unique_name, $panoramic_photos)) {
                        $panoramic_photos[] = $unique_name;
                        update_option('panoramic_photos', $panoramic_photos);
                        $panoramic_detected[] = $unique_name;
                    }
                    $processing_status[] = 'Panoramic detected';
                }
            }
            
            // STEP 1: Create thumbnail (must be done BEFORE Azure upload deletes original)
            try {
                if (!file_exists($target_file)) {
                    throw new Exception('Original file missing before thumbnail creation');
                }
                $thumb_result = create_store_photo_thumbnail($target_file, $unique_name);
                if ($thumb_result && file_exists($thumb_result['path'])) {
                    $processing_status[] = 'Thumbnail created';
                } else {
                    throw new Exception('Thumbnail creation returned no path');
                }
            } catch (Exception $e) {
                $errors[] = "Thumbnail failed for {$file_name}: " . $e->getMessage();
                error_log('Thumbnail creation error for ' . $file_name . ': ' . $e->getMessage());
                $processing_status[] = 'Thumbnail FAILED';
            }
            
            // STEP 2: Create watermarked display version (must be done BEFORE Azure upload)
            try {
                if (!file_exists($target_file)) {
                    throw new Exception('Original file missing before display creation');
                }
                $display_result = create_store_photo_watermark_display($target_file, $unique_name);
                if ($display_result && file_exists($display_result['path'])) {
                    $processing_status[] = 'Display version created';
                } else {
                    throw new Exception('Display creation returned no path');
                }
            } catch (Exception $e) {
                $errors[] = "Display version failed for {$file_name}: " . $e->getMessage();
                error_log('Display creation error for ' . $file_name . ': ' . $e->getMessage());
                $processing_status[] = 'Display FAILED';
            }
            
            // STEP 3: Upload to Azure Storage (this will delete the local original)
            if (get_option('enable_azure_storage', 0)) {
                if (!file_exists($target_file)) {
                    $errors[] = "Cannot upload {$file_name} to Azure - original file already missing";
                    $processing_status[] = 'Azure FAILED - file missing';
                } else {
                    if (handle_azure_upload_for_photo($target_file, $unique_name, $extension)) {
                        $processing_status[] = 'Uploaded to Azure & local original deleted';
                        error_log("SUCCESS: {$file_name} - " . implode(', ', $processing_status));
                    } else {
                        $processing_status[] = 'Azure upload FAILED - original kept locally';
                        error_log("Azure upload failed for {$file_name} - local copy retained");
                    }
                }
            } else {
                $processing_status[] = 'Azure disabled - original kept locally';
            }
            
            // Store processing status for admin notice
            if (!isset($GLOBALS['photo_upload_details'])) {
                $GLOBALS['photo_upload_details'] = array();
            }
            $GLOBALS['photo_upload_details'][$file_name] = $processing_status;
        } else {
            $errors[] = "Failed to upload {$file_name}.";
            $error_count++;
        }
    }
    
    // Show admin notices
    if ($uploaded_count > 0) {
        add_action('admin_notices', function() use ($uploaded_count, $panoramic_detected) {
            echo '<div class="notice notice-success"><p><strong>Successfully uploaded ' . $uploaded_count . ' photo(s).</strong></p>';
            
            // Show detailed processing status for each photo
            if (isset($GLOBALS['photo_upload_details']) && !empty($GLOBALS['photo_upload_details'])) {
                echo '<ul style="margin: 10px 0; list-style: disc; padding-left: 20px;">';
                foreach ($GLOBALS['photo_upload_details'] as $filename => $status_array) {
                    echo '<li><strong>' . esc_html($filename) . ':</strong> ' . implode(' → ', array_map('esc_html', $status_array)) . '</li>';
                }
                echo '</ul>';
            }
            
            if (!empty($panoramic_detected)) {
                echo '<p><strong>Auto-detected panoramic photos:</strong> ' . implode(', ', $panoramic_detected) . '</p>';
                echo '<p><em>These photos have been automatically marked as panoramic due to their wide aspect ratio (≥2.5:1).</em></p>';
            }
            
            echo '</div>';
        });
    }
    
    if ($error_count > 0) {
        add_action('admin_notices', function() use ($error_count, $errors) {
            echo '<div class="notice notice-warning"><p>' . $error_count . ' file(s) failed to upload.</p>';
            if (!empty($errors)) {
                echo '<ul><li>' . implode('</li><li>', $errors) . '</li></ul>';
            }
            echo '</div>';
        });
    }
}

/**
 * Handle photo name update from admin
 */
function handle_photo_name_update($photo_name, $new_title) {
    if (empty($photo_name) || empty($new_title)) {
        add_action('admin_notices', function() {
            echo '<div class="notice notice-error"><p>Photo name and title are required.</p></div>';
        });
        return;
    }
    
    $photo_name = sanitize_file_name($photo_name);
    $new_title = sanitize_text_field($new_title);
    
    // Store photo titles in WordPress options
    $photo_titles = get_option('store_photo_titles', array());
    $photo_titles[$photo_name] = $new_title;
    
    if (update_option('store_photo_titles', $photo_titles)) {
        add_action('admin_notices', function() {
            echo '<div class="notice notice-success"><p>Photo name updated successfully.</p></div>';
        });
    } else {
        add_action('admin_notices', function() {
            echo '<div class="notice notice-error"><p>Failed to update photo name.</p></div>';
        });
    }
}

/**
 * Handle bulk photo deletion from admin
 */
function handle_bulk_photo_delete($photo_names) {
    if (empty($photo_names) || !is_array($photo_names)) {
        return;
    }
    
    $upload_dir = wp_upload_dir();
    $store_folder = $upload_dir['basedir'] . '/store-photos';
    $deleted_count = 0;
    
    foreach ($photo_names as $photo_name) {
        $photo_name = sanitize_file_name($photo_name);
        
        // Find the photo file
        $files = glob($store_folder . '/' . $photo_name . '.*');
        
        foreach ($files as $file) {
            if (is_file($file)) {
                unlink($file);
                $deleted_count++;
                
                // Also delete thumbnail if it exists
                $file_info = pathinfo($file);
                $thumb_file = $store_folder . '/thumbs/' . $photo_name . '-thumb.' . $file_info['extension'];
                if (file_exists($thumb_file)) {
                    unlink($thumb_file);
                }
                break; // Only delete one file per photo name
            }
        }
    }
    
    if ($deleted_count > 0) {
        add_action('admin_notices', function() use ($deleted_count) {
            echo '<div class="notice notice-success"><p>Successfully deleted ' . $deleted_count . ' photo(s).</p></div>';
        });
    } else {
        add_action('admin_notices', function() {
            echo '<div class="notice notice-error"><p>Failed to delete selected photos.</p></div>';
        });
    }
}

/**
 * Handle photo deletion from admin
 */
function handle_store_photo_delete($photo_name) {
    $upload_dir = wp_upload_dir();
    $store_folder = $upload_dir['basedir'] . '/store-photos';
    
    // Find the photo file
    $deleted = false;
    $files = glob($store_folder . '/' . $photo_name . '.*');
    
    foreach ($files as $file) {
        if (is_file($file)) {
            unlink($file);
            $deleted = true;
            
            // Also delete thumbnail if it exists
            $file_info = pathinfo($file);
            $thumb_file = $store_folder . '/thumbs/' . $photo_name . '-thumb.' . $file_info['extension'];
            if (file_exists($thumb_file)) {
                unlink($thumb_file);
            }
        }
    }
    
    if ($deleted) {
        add_action('admin_notices', function() {
            echo '<div class="notice notice-success"><p>Photo deleted successfully.</p></div>';
        });
    } else {
        add_action('admin_notices', function() {
            echo '<div class="notice notice-error"><p>Failed to delete photo.</p></div>';
        });
    }
}

/**
 * Handle individual panoramic photo toggle
 */
function handle_panoramic_toggle($photo_name, $action) {
    $panoramic_photos = get_option('panoramic_photos', array());
    
    if ($action === 'add') {
        if (!in_array($photo_name, $panoramic_photos)) {
            $panoramic_photos[] = $photo_name;
            update_option('panoramic_photos', $panoramic_photos);
            add_action('admin_notices', function() {
                echo '<div class="notice notice-success"><p>Photo marked as panoramic.</p></div>';
            });
        }
    } elseif ($action === 'remove') {
        $key = array_search($photo_name, $panoramic_photos);
        if ($key !== false) {
            unset($panoramic_photos[$key]);
            $panoramic_photos = array_values($panoramic_photos); // Re-index array
            update_option('panoramic_photos', $panoramic_photos);
            add_action('admin_notices', function() {
                echo '<div class="notice notice-success"><p>Photo marked as standard.</p></div>';
            });
        }
    }
}

/**
 * Handle bulk panoramic photo updates
 */
function handle_bulk_panoramic_update($photo_names, $action) {
    if (empty($photo_names) || !is_array($photo_names)) {
        return;
    }
    
    $panoramic_photos = get_option('panoramic_photos', array());
    $updated_count = 0;
    
    foreach ($photo_names as $photo_name) {
        $photo_name = sanitize_file_name($photo_name);
        
        if ($action === 'add') {
            if (!in_array($photo_name, $panoramic_photos)) {
                $panoramic_photos[] = $photo_name;
                $updated_count++;
            }
        } elseif ($action === 'remove') {
            $key = array_search($photo_name, $panoramic_photos);
            if ($key !== false) {
                unset($panoramic_photos[$key]);
                $updated_count++;
            }
        }
    }
    
    if ($updated_count > 0) {
        $panoramic_photos = array_values($panoramic_photos); // Re-index array
        update_option('panoramic_photos', $panoramic_photos);
        
        $action_text = ($action === 'add') ? 'marked as panoramic' : 'marked as standard';
        add_action('admin_notices', function() use ($updated_count, $action_text) {
            echo '<div class="notice notice-success"><p>Successfully ' . $action_text . ' ' . $updated_count . ' photo(s).</p></div>';
        });
    }
}

/**
 * Store Settings admin page
 */
function store_settings_admin_page() {
    // Enqueue media library for watermark selection
    wp_enqueue_media();
    
    // Handle settings update
    if (isset($_POST['update_watermark_settings']) && wp_verify_nonce($_POST['watermark_settings_nonce'], 'watermark_settings_update')) {
        $watermark_image_id = intval($_POST['watermark_image_id']);
        $watermark_size = floatval($_POST['watermark_size']);
        $watermark_position = sanitize_text_field($_POST['watermark_position']);
        $watermark_opacity = intval($_POST['watermark_opacity']);
        
        update_option('store_watermark_image_id', $watermark_image_id);
        update_option('store_watermark_size', $watermark_size);
        update_option('store_watermark_position', $watermark_position);
        update_option('store_watermark_opacity', $watermark_opacity);
        
        // Clear existing watermarked images when settings change
        clear_watermarked_images_cache();
        
        add_action('admin_notices', function() {
            echo '<div class="notice notice-success"><p>Watermark settings updated successfully! Watermarked images will be regenerated when viewed.</p></div>';
        });
    }
    
    // Handle Azure Storage settings update
    if (isset($_POST['update_azure_settings']) && wp_verify_nonce($_POST['azure_settings_nonce'], 'azure_settings_update')) {
        $sas_url = sanitize_text_field($_POST['azure_sas_url']);
        $account_name = sanitize_text_field($_POST['azure_account_name']);
        $account_key = sanitize_text_field($_POST['azure_account_key']);
        $container_name = sanitize_text_field($_POST['azure_container_name']);
        $enable_azure = isset($_POST['enable_azure_storage']) ? 1 : 0;
        
        // Determine which method to use
        if (!empty($account_name) && !empty($account_key) && !empty($container_name)) {
            // Method 1: Access Key - prioritize this method
            update_option('azure_storage_account_name', $account_name);
            update_option('azure_storage_account_key', $account_key);
            update_option('azure_storage_container_name', $container_name);
            // Clear SAS fields when using access key
            update_option('azure_storage_sas_url', '');
            update_option('azure_storage_sas_token', '');
            
        } else if (!empty($sas_url)) {
            // Method 2: SAS URL - fallback method
            update_option('azure_storage_sas_url', $sas_url);
            $parsed = parse_url($sas_url);
            if ($parsed) {
                // Extract account name from hostname
                if (!empty($parsed['host']) && preg_match('/^([^.]+)\.blob\.core\.windows\.net$/', $parsed['host'], $matches)) {
                    update_option('azure_storage_account_name', $matches[1]);
                }
                // Extract container name from path
                if (!empty($parsed['path'])) {
                    update_option('azure_storage_container_name', ltrim($parsed['path'], '/'));
                }
                // Extract SAS token from query
                if (!empty($parsed['query'])) {
                    update_option('azure_storage_sas_token', $parsed['query']);
                }
            }
            // Clear account key when using SAS
            update_option('azure_storage_account_key', '');
            
        } else {
            add_action('admin_notices', function() {
                echo '<div class="notice notice-error"><p>Please provide either a SAS URL OR Account Name + Access Key + Container Name.</p></div>';
            });
            return; // Don't update enable_azure if configuration is incomplete
        }
        
        update_option('enable_azure_storage', $enable_azure);
        
        add_action('admin_notices', function() {
            echo '<div class="notice notice-success"><p>Azure Storage settings updated successfully!</p></div>';
        });
    }
    
    // Handle Azure Storage test
    if (isset($_POST['test_azure_storage']) && wp_verify_nonce($_POST['azure_test_nonce'], 'azure_test')) {
        $config = get_azure_storage_config();
        
        // Check if we have proper configuration (either SAS URL or individual fields)
        $sas_url = get_option('azure_storage_sas_url', '');
        if (empty($sas_url) && empty($config['account_name'])) {
            echo '<div class="notice notice-error"><p>Please provide either a SAS URL or configure individual Azure Storage settings.</p></div>';
        } else if (empty($sas_url) && empty($config['sas_token']) && empty($config['account_key'])) {
            echo '<div class="notice notice-error"><p>Either SAS token or account key is required when not using SAS URL.</p></div>';
        } else {
            // Create a test file
            $test_content = "Azure Storage Test - " . date('Y-m-d H:i:s');
            $temp_file = wp_tempnam('azure-test');
            file_put_contents($temp_file, $test_content);
            
            $test_blob_name = 'test-' . time() . '.txt';
            
            // Enable error logging for debugging
            $original_log_level = error_reporting(E_ALL);
            
            $result = upload_to_azure_blob($temp_file, $test_blob_name, 'text/plain');
            
            // Restore original error level
            error_reporting($original_log_level);
            
            if ($result && $result['success']) {
                echo '<div class="notice notice-success"><p>✅ Azure Storage test successful! Blob uploaded to: <a href="' . esc_url($result['blob_url']) . '" target="_blank">' . esc_html($test_blob_name) . '</a></p></div>';
            } else {
                // Show detailed error information including what we got from Azure
                echo '<div class="notice notice-error">';
                echo '<p>❌ Azure Storage test failed. Debug information:</p>';
                echo '<ul style="margin-left: 20px;">';
                echo '<li><strong>Account Name:</strong> ' . esc_html($config['account_name']) . '</li>';
                echo '<li><strong>Container Name:</strong> ' . esc_html($config['container_name']) . '</li>';
                $sas_url = get_option('azure_storage_sas_url', '');
                echo '<li><strong>Using SAS URL:</strong> ' . (!empty($sas_url) ? 'Yes' : 'No') . '</li>';
                echo '<li><strong>Using SAS Token:</strong> ' . (!empty($config['sas_token']) ? 'Yes' : 'No') . '</li>';
                echo '<li><strong>Using Account Key:</strong> ' . (!empty($config['account_key']) ? 'Yes' : 'No') . '</li>';
                if (!empty($config['sas_token'])) {
                    $sas_preview = substr($config['sas_token'], 0, 50) . '...';
                    echo '<li><strong>SAS Token (first 50 chars):</strong> ' . esc_html($sas_preview) . '</li>';
                }
                
                // Show the actual error details if available
                if (isset($result['error_details'])) {
                    echo '<li><strong>HTTP Response Code:</strong> ' . esc_html($result['http_code']) . '</li>';
                    echo '<li><strong>Azure Error Response:</strong> <pre style="background:#f0f0f0;padding:10px;margin:5px 0;white-space:pre-wrap;">' . esc_html($result['error_details']) . '</pre></li>';
                }
                
                echo '</ul>';
                echo '<p>Check your WordPress error log for detailed curl errors, or enable debug logging in wp-config.php</p>';
                echo '</div>';
            }
            
            unlink($temp_file);
        }
    }

    // Handle watermark test
    if (isset($_POST['test_watermark']) && wp_verify_nonce($_POST['watermark_test_nonce'], 'watermark_test')) {
        $test_results = test_watermark_functionality();
        
        // Display results immediately
        echo '<div class="notice notice-info" style="margin: 20px 0;"><h4>Watermark Test Results:</h4>';
        echo '<ul style="margin-left: 20px;">';
        echo '<li><strong>GD Library:</strong> ' . ($test_results['gd_available'] ? '✅ Available' : '❌ Not available') . '</li>';
        echo '<li><strong>Watermark Configured:</strong> ' . ($test_results['watermark_configured'] ? '✅ Yes (ID: ' . get_option('store_watermark_image_id', 0) . ')' : '❌ No') . '</li>';
        
        if (isset($test_results['watermark_file_exists'])) {
            echo '<li><strong>Watermark File:</strong> ' . ($test_results['watermark_file_exists'] ? '✅ Exists' : '❌ File not found') . '</li>';
            if (isset($test_results['watermark_path'])) {
                echo '<li><strong>File Path:</strong> ' . esc_html($test_results['watermark_path']) . '</li>';
            }
        }
        
        echo '<li><strong>Store Photos:</strong> ' . ($test_results['photos_available'] ? '✅ Available (' . count(get_store_photos()) . ' photos)' : '❌ No photos found') . '</li>';
        
        if (isset($test_results['watermark_creation'])) {
            echo '<li><strong>Watermark Creation:</strong> ' . ($test_results['watermark_creation'] ? '✅ Success' : '❌ Failed') . '</li>';
            if (isset($test_results['watermarked_url'])) {
                echo '<li><strong>Test Image:</strong> <a href="' . esc_url($test_results['watermarked_url']) . '" target="_blank">View watermarked test image</a></li>';
            }
            if (isset($test_results['error_message'])) {
                echo '<li><strong>Error:</strong> ' . esc_html($test_results['error_message']) . '</li>';
            }
        }
        
        echo '</ul></div>';
    }
    
    // Handle debug paths
    if (isset($_POST['debug_paths']) && wp_verify_nonce($_POST['debug_paths_nonce'], 'debug_paths')) {
        $upload_dir = wp_upload_dir();
        echo '<div class="notice notice-info" style="margin: 20px 0;"><h4>Debug Path Information:</h4>';
        echo '<ul style="margin-left: 20px;">';
        echo '<li><strong>Upload Base Dir:</strong> ' . esc_html($upload_dir['basedir']) . '</li>';
        echo '<li><strong>Store Photos Dir:</strong> ' . esc_html($upload_dir['basedir'] . '/store-photos') . '</li>';
        echo '<li><strong>Display Dir:</strong> ' . esc_html($upload_dir['basedir'] . '/store-photos/display') . '</li>';
        echo '<li><strong>Store Dir Exists:</strong> ' . (file_exists($upload_dir['basedir'] . '/store-photos') ? 'YES' : 'NO') . '</li>';
        echo '<li><strong>Display Dir Exists:</strong> ' . (file_exists($upload_dir['basedir'] . '/store-photos/display') ? 'YES' : 'NO') . '</li>';
        
        // Check if there are photos
        $photos = get_store_photos();
        echo '<li><strong>Photos Found:</strong> ' . count($photos) . '</li>';
        if (!empty($photos)) {
            $first_photo = $photos[0];
            echo '<li><strong>First Photo Path:</strong> ' . esc_html($upload_dir['basedir'] . '/store-photos/' . $first_photo['filename']) . '</li>';
            echo '<li><strong>First Photo Exists:</strong> ' . (file_exists($upload_dir['basedir'] . '/store-photos/' . $first_photo['filename']) ? 'YES' : 'NO') . '</li>';
        }
        echo '</ul></div>';
    }
    
    // Handle test single display creation
    if (isset($_POST['test_single_display']) && wp_verify_nonce($_POST['test_single_display_nonce'], 'test_single_display')) {
        $photos = get_store_photos();
        if (!empty($photos)) {
            $first_photo = $photos[0];
            $result = test_single_display_creation($first_photo);
            echo '<div class="notice notice-info" style="margin: 20px 0;"><h4>Single Display Creation Test:</h4>';
            echo '<pre style="background: #f1f1f1; padding: 10px; margin: 10px 0; overflow-x: auto;">' . esc_html($result) . '</pre>';
            echo '</div>';
        }
    }
    
    // Handle direct watermark test
    if (isset($_POST['test_direct_watermark']) && wp_verify_nonce($_POST['test_direct_watermark_nonce'], 'test_direct_watermark')) {
        $photos = get_store_photos();
        if (!empty($photos)) {
            $first_photo = $photos[0];
            $result = test_direct_watermark_application($first_photo);
            echo '<div class="notice notice-info" style="margin: 20px 0;"><h4>Direct Watermark Test:</h4>';
            echo '<pre style="background: #f1f1f1; padding: 10px; margin: 10px 0; overflow-x: auto;">' . esc_html($result) . '</pre>';
            echo '</div>';
        }
    }
    
    // Handle test image editor
    if (isset($_POST['test_image_editor']) && wp_verify_nonce($_POST['test_image_editor_nonce'], 'test_image_editor')) {
        $photos = get_store_photos();
        if (!empty($photos)) {
            $first_photo = $photos[0];
            $result = test_image_editor_functionality($first_photo);
            echo '<div class="notice notice-info" style="margin: 20px 0;"><h4>Image Editor Test:</h4>';
            echo '<pre style="background: #f1f1f1; padding: 10px; margin: 10px 0; overflow-x: auto;">' . esc_html($result) . '</pre>';
            echo '</div>';
        }
    }
    
    // Handle regenerate display versions
    if (isset($_POST['regenerate_display']) && wp_verify_nonce($_POST['regenerate_display_nonce'], 'regenerate_display')) {
        $result = regenerate_all_display_versions();
        echo '<div class="notice notice-success" style="margin: 20px 0;"><h4>Regenerate Complete:</h4>';
        echo '<p>' . esc_html($result['message']) . '</p>';
        if (!empty($result['errors'])) {
            echo '<p><strong>Errors:</strong></p><ul>';
            foreach ($result['errors'] as $error) {
                echo '<li>' . esc_html($error) . '</li>';
            }
            echo '</ul>';
        }
        echo '</div>';
    }
    
    // Get current settings
    $watermark_image_id = get_option('store_watermark_image_id', 0);
    $watermark_size = get_option('store_watermark_size', 15); // Default 15% of image width
    $watermark_position = get_option('store_watermark_position', 'center');
    $watermark_opacity = get_option('store_watermark_opacity', 80); // Default 80% opacity
    
    ?>
    <div class="wrap">
        <h1>Store Settings</h1>
        
        <div style="background: white; padding: 20px; border: 1px solid #ddd; margin-top: 20px;">
            <h2>Watermark Settings</h2>
            <form method="post">
                <?php wp_nonce_field('watermark_settings_update', 'watermark_settings_nonce'); ?>
                
                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="watermark_image_id">Watermark Image</label>
                        </th>
                        <td>
                            <div>
                                <input type="hidden" id="watermark_image_id" name="watermark_image_id" value="<?php echo esc_attr($watermark_image_id); ?>" />
                                <button type="button" class="button" id="select-watermark-btn">
                                    <?php echo $watermark_image_id ? 'Change Watermark Image' : 'Select Watermark Image'; ?>
                                </button>
                                <button type="button" class="button" id="remove-watermark-btn" style="<?php echo !$watermark_image_id ? 'display:none;' : ''; ?>">Remove</button>
                                
                                <div id="watermark-preview" style="margin-top: 10px;">
                                    <?php if ($watermark_image_id): ?>
                                        <?php echo wp_get_attachment_image($watermark_image_id, 'thumbnail'); ?>
                                    <?php endif; ?>
                                </div>
                                <p class="description">Select a PNG image with transparent background for best results.</p>
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="watermark_size">Watermark Size (%)</label>
                        </th>
                        <td>
                            <input type="number" id="watermark_size" name="watermark_size" value="<?php echo esc_attr($watermark_size); ?>" min="5" max="50" step="1" />
                            <p class="description">Percentage of image width (5-50%)</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="watermark_position">Watermark Position</label>
                        </th>
                        <td>
                            <select id="watermark_position" name="watermark_position">
                                <option value="center" <?php selected($watermark_position, 'center'); ?>>Center</option>
                                <option value="bottom-right" <?php selected($watermark_position, 'bottom-right'); ?>>Bottom Right</option>
                                <option value="bottom-left" <?php selected($watermark_position, 'bottom-left'); ?>>Bottom Left</option>
                                <option value="top-right" <?php selected($watermark_position, 'top-right'); ?>>Top Right</option>
                                <option value="top-left" <?php selected($watermark_position, 'top-left'); ?>>Top Left</option>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="watermark_opacity">Watermark Opacity</label>
                        </th>
                        <td>
                            <input type="range" id="watermark_opacity" name="watermark_opacity" min="10" max="100" value="<?php echo esc_attr($watermark_opacity); ?>" oninput="document.getElementById('opacity_value').innerText = this.value + '%';" />
                            <span id="opacity_value"><?php echo esc_html($watermark_opacity); ?>%</span>
                            <p class="description">Adjust watermark transparency (10% = very transparent, 100% = opaque)</p>
                        </td>
                    </tr>
                </table>
                
                <p class="submit">
                    <input type="submit" name="update_watermark_settings" class="button-primary" value="Save Watermark Settings" />
                </p>
            </form>
            
            <script>
            jQuery(document).ready(function($) {
                var watermarkUploader;
                
                $('#select-watermark-btn').click(function(e) {
                    e.preventDefault();
                    
                    if (watermarkUploader) {
                        watermarkUploader.open();
                        return;
                    }
                    
                    watermarkUploader = wp.media({
                        title: 'Choose Watermark Image',
                        button: {
                            text: 'Choose Image'
                        },
                        multiple: false
                    });
                    
                    watermarkUploader.on('select', function() {
                        var attachment = watermarkUploader.state().get('selection').first().toJSON();
                        $('#watermark_image_id').val(attachment.id);
                        $('#watermark-preview').html('<img src="' + attachment.url + '" style="max-width: 150px; height: auto;" />');
                        $('#remove-watermark-btn').show();
                    });
                    
                    watermarkUploader.open();
                });
                
                $('#remove-watermark-btn').click(function(e) {
                    e.preventDefault();
                    $('#watermark_image_id').val('');
                    $('#watermark-preview').html('');
                    $(this).hide();
                });
            });
            </script>
            
            <hr>
        </div>
        
        <div style="background: white; padding: 20px; border: 1px solid #ddd; margin-top: 20px;">
            <h2>Azure Storage Settings</h2>
            <p class="description" style="margin-bottom: 20px;">Configure Azure Blob Storage to automatically upload full-resolution images to the cloud while keeping thumbnails and watermarked images locally.</p>
            
            <form method="post">
                <?php wp_nonce_field('azure_settings_update', 'azure_settings_nonce'); ?>
                
                <?php
                $azure_account_name = get_option('azure_storage_account_name', '');
                $azure_account_key = get_option('azure_storage_account_key', '');
                $azure_sas_token = get_option('azure_storage_sas_token', '');
                $azure_container_name = get_option('azure_storage_container_name', 'photos');
                $enable_azure = get_option('enable_azure_storage', 0);
                ?>
                
                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="enable_azure_storage">Enable Azure Storage</label>
                        </th>
                        <td>
                            <input type="checkbox" id="enable_azure_storage" name="enable_azure_storage" value="1" <?php checked($enable_azure, 1); ?> />
                            <label for="enable_azure_storage">Upload original photos to Azure Blob Storage</label>
                            <p class="description">When enabled, original high-resolution images will be uploaded to Azure, keeping only thumbnails and watermarked versions locally.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="azure_sas_url">SAS URL (Easiest Method)</label>
                        </th>
                        <td>
                            <input type="password" id="azure_sas_url" name="azure_sas_url" value="<?php echo esc_attr(get_option('azure_storage_sas_url', '')); ?>" class="large-text" placeholder="https://youraccount.blob.core.windows.net/container?sp=rw&st=..." />
                            <p class="description"><strong>Option 1:</strong> Paste your complete SAS URL from Azure Portal. This automatically extracts account name, container name, and SAS token.<br>
                            <strong>Your SAS URL:</strong> https://andrewkemp.blob.core.windows.net/andykempphotography?sp=rwl&st=...</p>
                            <button type="button" id="parse-sas-url" class="button" style="margin-top: 10px;">📄 Parse SAS URL into fields below</button>
                        </td>
                    </tr>
                    <tr>
                        <td colspan="2"><hr style="margin: 20px 0;"><strong>OR use Access Key (Recommended for reliability):</strong></td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="azure_account_name">Storage Account Name</label>
                        </th>
                        <td>
                            <input type="text" id="azure_account_name" name="azure_account_name" value="<?php echo esc_attr($azure_account_name); ?>" class="regular-text" placeholder="e.g., andykempphotography" />
                            <p class="description">Your Azure Storage account name</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="azure_account_key">Storage Account Key</label>
                        </th>
                        <td>
                            <input type="password" id="azure_account_key" name="azure_account_key" value="<?php echo esc_attr($azure_config['account_key']); ?>" class="large-text" placeholder="Your storage account access key" />
                            <p class="description"><strong>Option 2:</strong> Use access key from Azure Portal → Storage Account → Security + networking → Access keys</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="azure_container_name">Container Name</label>
                        </th>
                        <td>
                            <input type="text" id="azure_container_name" name="azure_container_name" value="<?php echo esc_attr($azure_container_name); ?>" class="regular-text" placeholder="e.g., photos" />
                            <p class="description">Container name for storing photos (default: photos). Must be lowercase, no spaces.</p>
                        </td>
                    </tr>
                    <tr style="display: none;">
                        <th scope="row">
                            <label for="azure_sas_token">SAS Token (Auto-extracted)</label>
                        </th>
                        <td>
                            <input type="password" id="azure_sas_token" name="azure_sas_token" value="<?php echo esc_attr($azure_sas_token); ?>" class="large-text" readonly style="background: #f9f9f9;" />
                            <p class="description">Auto-extracted from SAS URL above (if using SAS method)</p>
                        </td>
                    </tr>
                </table>
                
                <script>
                jQuery(document).ready(function($) {
                    // Function to parse SAS URL and populate fields
                    function parseSASUrl() {
                        var sasUrl = $('#azure_sas_url').val();
                        if (!sasUrl) {
                            alert('Please enter a SAS URL first.');
                            return;
                        }
                        
                        try {
                            var url = new URL(sasUrl);
                            
                            // Extract account name from hostname
                            var accountMatch = url.hostname.match(/^([^.]+)\.blob\.core\.windows\.net$/);
                            if (accountMatch) {
                                $('#azure_account_name').val(accountMatch[1]);
                            }
                            
                            // Extract container name from pathname
                            var containerName = url.pathname.substring(1); // Remove leading slash
                            if (containerName) {
                                $('#azure_container_name').val(containerName);
                            }
                            
                            // Extract SAS token from query string
                            if (url.search) {
                                $('#azure_sas_token').val(url.search.substring(1)); // Remove leading ?
                            }
                            
                            // Show success message
                            $('.azure-parse-success').remove(); // Remove any existing message
                            $('<div class="notice notice-success azure-parse-success" style="margin-top: 10px;"><p>✅ Successfully parsed SAS URL! Account: ' + (accountMatch ? accountMatch[1] : 'Unknown') + ', Container: ' + (containerName || 'Unknown') + '</p></div>')
                                .insertAfter('#parse-sas-url')
                                .delay(3000)
                                .fadeOut();
                            
                        } catch (e) {
                            alert('Invalid SAS URL format. Please check your URL.');
                        }
                    }
                    
                    // Auto-parse when SAS URL field loses focus
                    $('#azure_sas_url').on('blur', function() {
                        if ($(this).val()) {
                            parseSASUrl();
                        }
                    });
                    
                    // Manual parse button
                    $('#parse-sas-url').on('click', parseSASUrl);
                    
                    // Auto-parse on page load if SAS URL exists
                    if ($('#azure_sas_url').val()) {
                        parseSASUrl();
                    }
                });
                </script>
                
                <p class="submit">
                    <input type="submit" name="update_azure_settings" class="button-primary" value="Save Azure Settings" />
                </p>
            </form>
            
            <hr>
            <h3>Azure Storage Test</h3>
            <form method="post" style="margin-top: 20px;">
                <?php wp_nonce_field('azure_test', 'azure_test_nonce'); ?>
                <p>
                    <input type="submit" name="test_azure_storage" class="button" value="Test Azure Storage Connection" />
                    <span style="margin-left: 10px; color: #666;">Upload a test file to verify your Azure Storage configuration.</span>
                </p>
            </form>
            
            <hr>
            <h3>Watermark Test</h3>
            <form method="post" style="margin-top: 20px;">
                <?php wp_nonce_field('watermark_test', 'watermark_test_nonce'); ?>
                <p>
                    <input type="submit" name="test_watermark" class="button" value="Test Watermark System" />
                    <span style="margin-left: 10px; color: #666;">This will test if watermarking is working with your current settings.</span>
                </p>
            </form>
            
            <hr>
            <h3>Debug Paths</h3>
            <form method="post" style="margin-top: 20px;">
                <?php wp_nonce_field('debug_paths', 'debug_paths_nonce'); ?>
                <p>
                    <input type="submit" name="debug_paths" class="button button-secondary" value="Debug File Paths" />
                    <span style="margin-left: 10px; color: #666;">Show file paths and check if directories exist.</span>
                </p>
            </form>
            
            <hr>
            <h3>Test Single Display Creation</h3>
            <form method="post" style="margin-top: 20px;">
                <?php wp_nonce_field('test_single_display', 'test_single_display_nonce'); ?>
                <p>
                    <input type="submit" name="test_single_display" class="button button-secondary" value="Test Single Display Creation" />
                    <span style="margin-left: 10px; color: #666;">Test creating one display image with detailed output.</span>
                </p>
            </form>
            
            <hr>
            <h3>Test Direct Watermark Application</h3>
            <form method="post" style="margin-top: 20px;">
                <?php wp_nonce_field('test_direct_watermark', 'test_direct_watermark_nonce'); ?>
                <p>
                    <input type="submit" name="test_direct_watermark" class="button button-secondary" value="Test Direct Watermark" />
                    <span style="margin-left: 10px; color: #666;">Test watermark application directly on a photo.</span>
                </p>
            </form>
            
            <hr>
            <h3>Test Image Editor</h3>
            <form method="post" style="margin-top: 20px;">
                <?php wp_nonce_field('test_image_editor', 'test_image_editor_nonce'); ?>
                <p>
                    <input type="submit" name="test_image_editor" class="button button-secondary" value="Test Image Editor" />
                    <span style="margin-left: 10px; color: #666;">Test WordPress image editor functionality step by step.</span>
                </p>
            </form>
            
            <hr>
            <h3>Regenerate Display Versions</h3>
            <form method="post" style="margin-top: 20px;">
                <?php wp_nonce_field('regenerate_display', 'regenerate_display_nonce'); ?>
                <p>
                    <input type="submit" name="regenerate_display" class="button button-secondary" value="Regenerate All Display Versions" 
                           onclick="return confirm('This will regenerate all display versions. Continue?');" />
                    <span style="margin-left: 10px; color: #666;">This will recreate all watermarked display versions. Use if watermark settings changed.</span>
                </p>
            </form>
        </div>
        
        <div style="background: white; padding: 20px; border-left: 4px solid #0073aa; margin-top: 20px;">
            <h2>Email Template Settings</h2>
            <form method="post">
                <?php wp_nonce_field('email_templates_update', 'email_templates_nonce'); ?>
                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="email_logo_id">Email Logo</label>
                        </th>
                        <td>
                            <input type="hidden" id="email_logo_id" name="email_logo_id" value="<?php echo esc_attr($email_logo_id); ?>" />
                            <button type="button" id="select-email-logo-btn" class="button">Select Logo</button>
                            <button type="button" id="remove-email-logo-btn" class="button" <?php echo $email_logo_id ? '' : 'style="display:none;"'; ?>>Remove Logo</button>
                            <p class="description">Logo to display in email header</p>
                            <div id="email-logo-preview" style="margin-top: 10px;">
                                <?php if ($email_logo_id): 
                                    $logo_url = wp_get_attachment_url($email_logo_id);
                                    if ($logo_url): ?>
                                        <img src="<?php echo esc_url($logo_url); ?>" style="max-width: 200px; height: auto;" />
                                    <?php endif;
                                endif; ?>
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="email_header_text">Header Text</label>
                        </th>
                        <td>
                            <input type="text" id="email_header_text" name="email_header_text" value="<?php echo esc_attr($email_header_text); ?>" class="regular-text" />
                            <p class="description">Main heading text in email header</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="email_header_color">Header Background Color</label>
                        </th>
                        <td>
                            <input type="color" id="email_header_color" name="email_header_color" value="<?php echo esc_attr($email_header_color); ?>" />
                            <p class="description">Background color for email header</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="email_footer_text">Footer Text</label>
                        </th>
                        <td>
                            <?php 
                            wp_editor($email_footer_text, 'email_footer_text', array(
                                'textarea_rows' => 5,
                                'media_buttons' => false,
                                'teeny' => true,
                                'quicktags' => false
                            )); 
                            ?>
                            <p class="description">Text to display in email footer (HTML allowed)</p>
                        </td>
                    </tr>
                </table>
                
                <h3 style="border-bottom: 2px solid #0073aa; padding-bottom: 10px; margin-top: 30px;">Order Confirmation Email</h3>
                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="email_order_confirmation_subject">Subject Line</label>
                        </th>
                        <td>
                            <input type="text" id="email_order_confirmation_subject" name="email_order_confirmation_subject" value="<?php echo esc_attr($email_order_confirmation_subject); ?>" class="large-text" />
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="email_order_confirmation_body">Email Body</label>
                        </th>
                        <td>
                            <?php 
                            wp_editor($email_order_confirmation_body, 'email_order_confirmation_body', array(
                                'textarea_rows' => 10,
                                'media_buttons' => false,
                                'teeny' => false
                            )); 
                            ?>
                            <p class="description">Available variables: {customer_name}, {order_id}, {order_date}, {order_items}, {order_total}</p>
                        </td>
                    </tr>
                </table>
                
                <h3 style="border-bottom: 2px solid #0073aa; padding-bottom: 10px; margin-top: 30px;">Order Update Email</h3>
                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="email_order_update_subject">Subject Line</label>
                        </th>
                        <td>
                            <input type="text" id="email_order_update_subject" name="email_order_update_subject" value="<?php echo esc_attr($email_order_update_subject); ?>" class="large-text" />
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="email_order_update_body">Email Body</label>
                        </th>
                        <td>
                            <?php 
                            wp_editor($email_order_update_body, 'email_order_update_body', array(
                                'textarea_rows' => 10,
                                'media_buttons' => false,
                                'teeny' => false
                            )); 
                            ?>
                            <p class="description">Available variables: {customer_name}, {order_id}</p>
                        </td>
                    </tr>
                </table>
                
                <h3 style="border-bottom: 2px solid #0073aa; padding-bottom: 10px; margin-top: 30px;">Order Dispatched Email</h3>
                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="email_order_dispatched_subject">Subject Line</label>
                        </th>
                        <td>
                            <input type="text" id="email_order_dispatched_subject" name="email_order_dispatched_subject" value="<?php echo esc_attr($email_order_dispatched_subject); ?>" class="large-text" />
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="email_order_dispatched_body">Email Body</label>
                        </th>
                        <td>
                            <?php 
                            wp_editor($email_order_dispatched_body, 'email_order_dispatched_body', array(
                                'textarea_rows' => 10,
                                'media_buttons' => false,
                                'teeny' => false
                            )); 
                            ?>
                            <p class="description">Available variables: {customer_name}, {order_id}, {tracking_number}</p>
                        </td>
                    </tr>
                </table>
                
                <p class="submit">
                    <input type="submit" name="update_email_templates" class="button-primary" value="Save Email Templates" />
                </p>
            </form>
        </div>
        
        <div style="background: white; padding: 20px; border-left: 4px solid #0073aa; margin-top: 20px;">
            <h2>Current Store Features</h2>
            <ul style="list-style: disc; padding-left: 20px;">
                <li><strong>Photo Management:</strong> Upload and organize store photos</li>
                <li><strong>Pricing System:</strong> Configure print prices and sizes</li>
                <li><strong>Automatic Thumbnails:</strong> Generated for faster loading</li>
                <li><strong>Panoramic Detection:</strong> Special pricing for panoramic photos</li>
                <li><strong>Watermark System:</strong> Customizable watermarks on viewed images</li>
                <li><strong>Order Processing:</strong> Email notifications and basket management</li>
            </ul>
            
            <h2 style="margin-top: 30px;">Future Features</h2>
            <ul style="list-style: disc; padding-left: 20px;">
                <li>Email template customization</li>
                <li>Payment gateway integration</li>
                <li>Order history and analytics</li>
                <li>Customer account management</li>
            </ul>
        </div>
    </div>
    <?php
}

// Email sender customization
function custom_wp_mail_from($original_email_address) {
    $custom_address = get_option('store_email_from_address');
    return $custom_address ? $custom_address : $original_email_address;
}

function custom_wp_mail_from_name($original_email_from) {
    $custom_name = get_option('store_email_from_name');
    return $custom_name ? $custom_name : $original_email_from;
}

add_filter('wp_mail_from', 'custom_wp_mail_from');
add_filter('wp_mail_from_name', 'custom_wp_mail_from_name');

// About page customizer - Moved to WP-Admin menu
// Use WP-Admin > About Page instead
/*
function theme_customize_register($wp_customize) {
    // Add About section
    $wp_customize->add_section('about_section', array(
        'title'    => __('About Page Settings', 'andykemp-photography'),
        'priority' => 30,
    ));

    // Profile image setting
    $wp_customize->add_setting('about_profile_image', array(
        'default'           => '',
        'sanitize_callback' => 'absint',
    ));

    $wp_customize->add_control(new WP_Customize_Media_Control($wp_customize, 'about_profile_image', array(
        'label'    => __('Profile Image', 'andykemp-photography'),
        'section'  => 'about_section',
        'settings' => 'about_profile_image',
        'mime_type' => 'image',
    )));

    // About title setting
    $wp_customize->add_setting('about_title', array(
        'default'           => 'About Andy Kemp',
        'sanitize_callback' => 'sanitize_text_field',
    ));

    $wp_customize->add_control('about_title', array(
        'label'   => __('About Page Title', 'andykemp-photography'),
        'section' => 'about_section',
        'type'    => 'text',
    ));

    // About content setting
    $wp_customize->add_setting('about_content', array(
        'default'           => '',
        'sanitize_callback' => 'wp_kses_post',
    ));

    $wp_customize->add_control('about_content', array(
        'label'   => __('About Content', 'andykemp-photography'),
        'section' => 'about_section',
        'type'    => 'textarea',
        'description' => __('Main content for the about page. HTML is allowed.', 'andykemp-photography'),
    ));

    // About excerpt setting (for homepage block)
    $wp_customize->add_setting('about_excerpt', array(
        'default'           => '',
        'sanitize_callback' => 'sanitize_textarea_field',
    ));

    $wp_customize->add_control('about_excerpt', array(
        'label'   => __('About Excerpt', 'andykemp-photography'),
        'section' => 'about_section',
        'type'    => 'textarea',
        'description' => __('Short excerpt used in homepage about block and other summaries.', 'andykemp-photography'),
    ));
}
add_action('customize_register', 'theme_customize_register');
*/

// Google Analytics integration
function add_google_analytics() {
    $ga_id = get_option('google_analytics_id', '');
    if ($ga_id) {
        echo "<!-- Google tag (gtag.js) -->\n";
        echo "<script async src='https://www.googletagmanager.com/gtag/js?id=" . esc_attr($ga_id) . "'></script>\n";
        echo "<script>\n";
        echo "  window.dataLayer = window.dataLayer || [];\n";
        echo "  function gtag(){dataLayer.push(arguments);}\n";
        echo "  gtag('js', new Date());\n";
        echo "  gtag('config', '" . esc_attr($ga_id) . "');\n";
        echo "</script>\n";
    }
}
add_action('wp_head', 'add_google_analytics');

// Register About Block
function register_about_block() {
    wp_register_script(
        'about-block',
        get_template_directory_uri() . '/blocks/about-block.js',
        array('wp-blocks', 'wp-i18n', 'wp-element', 'wp-components', 'wp-data'),
        filemtime(get_template_directory() . '/blocks/about-block.js')
    );

    register_block_type('andykemp/about-section', array(
        'editor_script' => 'about-block',
        'render_callback' => 'render_about_block',
        'attributes' => array(
            'showImage' => array(
                'type' => 'boolean',
                'default' => true
            ),
            'showExcerpt' => array(
                'type' => 'boolean',
                'default' => true
            ),
            'alignment' => array(
                'type' => 'string',
                'default' => 'left'
            )
        )
    ));
}
add_action('init', 'register_about_block');

// Render About Block
function render_about_block($attributes) {
    $profile_image_id = get_theme_mod('about_profile_image', '');
    $about_title = get_theme_mod('about_title', 'About Andy Kemp');
    $about_excerpt = get_theme_mod('about_excerpt', '');
    
    $show_image = $attributes['showImage'] ?? true;
    $show_excerpt = $attributes['showExcerpt'] ?? true;
    $alignment = $attributes['alignment'] ?? 'left';
    
    if (!$profile_image_id && !$about_excerpt) {
        return '<div class="about-block-notice"><p>Please configure your about content in the WordPress Customizer.</p></div>';
    }
    
    $output = '<div class="about-section-block alignment-' . esc_attr($alignment) . '">';
    
    if ($show_image && $profile_image_id) {
        $output .= '<div class="about-image">';
        $output .= wp_get_attachment_image($profile_image_id, 'medium', false, array('class' => 'profile-photo'));
        $output .= '</div>';
    }
    
    $output .= '<div class="about-content">';
    
    if ($show_excerpt && $about_excerpt) {
        $output .= '<div class="about-excerpt">' . wp_kses_post(wpautop($about_excerpt)) . '</div>';
    }
    
    $output .= '<a href="' . get_permalink(get_page_by_path('about')) . '" class="read-more-link">Learn More About Andy →</a>';
    $output .= '</div>';
    $output .= '</div>';
    
    // Add inline styles
    $output .= '
    <style>
    .about-section-block {
        display: flex;
        gap: 30px;
        align-items: center;
        margin: 40px 0;
        padding: 40px;
        background: #f9f9f9;
        border-radius: 8px;
    }
    
    .about-section-block.alignment-right {
        flex-direction: row-reverse;
    }
    
    .about-image {
        flex-shrink: 0;
    }
    
    .profile-photo {
        width: 200px;
        height: 200px;
        object-fit: cover;
        border-radius: 50%;
        border: 4px solid #fff;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
    }
    
    .about-content {
        flex: 1;
    }
    
    .about-excerpt {
        color: #666;
        line-height: 1.6;
        margin-bottom: 20px;
    }
    
    .about-excerpt p:last-child {
        margin-bottom: 0;
    }
    
    .read-more-link {
        display: inline-block;
        color: #0073aa;
        text-decoration: none;
        font-weight: 500;
        transition: color 0.3s ease;
    }
    
    .read-more-link:hover {
        color: #005177;
        text-decoration: underline;
    }
    
    .about-block-notice {
        padding: 20px;
        background: #fff3cd;
        border: 1px solid #ffeaa7;
        border-radius: 4px;
        color: #856404;
    }
    
    @media (max-width: 768px) {
        .about-section-block,
        .about-section-block.alignment-right {
            flex-direction: column;
            text-align: center;
        }
        
        .profile-photo {
            width: 150px;
            height: 150px;
        }
    }
    </style>';
    
    return $output;
}

// Portfolio Images Management Page
function portfolio_images_page() {
    // Handle bulk actions and individual image updates
    if (isset($_POST['action']) && wp_verify_nonce($_POST['portfolio_images_nonce'], 'portfolio_images_manage')) {
        if ($_POST['action'] === 'update_image_data') {
            handle_portfolio_image_update();
        } elseif ($_POST['action'] === 'bulk_action' && isset($_POST['bulk_action']) && !empty($_POST['selected_images'])) {
            handle_portfolio_bulk_action();
        }
    }
    
    // Get filter parameters
    $filter_gallery = isset($_GET['filter_gallery']) ? sanitize_text_field($_GET['filter_gallery']) : '';
    $filter_tag = isset($_GET['filter_tag']) ? sanitize_text_field($_GET['filter_tag']) : '';
    $search = isset($_GET['search']) ? sanitize_text_field($_GET['search']) : '';
    
    // Get all portfolio images
    $store_photos = get_option('store_photos', []);
    $portfolio_photos = array_filter($store_photos, function($photo) {
        return isset($photo['type']) && $photo['type'] === 'portfolio';
    });
    
    // Apply filters
    if ($filter_gallery) {
        $gallery_photos = get_gallery_photos($filter_gallery);
        $gallery_photo_names = array_map(function($p) { return isset($p['unique_name']) ? $p['unique_name'] : ''; }, $gallery_photos);
        $portfolio_photos = array_filter($portfolio_photos, function($photo) use ($gallery_photo_names) {
            return in_array($photo['unique_name'], $gallery_photo_names);
        });
    }
    
    if ($filter_tag) {
        $portfolio_photos = array_filter($portfolio_photos, function($photo) use ($filter_tag) {
            return isset($photo['tags']) && in_array($filter_tag, $photo['tags']);
        });
    }
    
    if ($search) {
        $portfolio_photos = array_filter($portfolio_photos, function($photo) use ($search) {
            return stripos($photo['title'], $search) !== false;
        });
    }
    
    // Get available galleries and tags
    $galleries = get_all_galleries();
    $all_tags = get_all_portfolio_tags();
    
    ?>
    <div class="wrap">
        <h1>Galleries Image Management</h1>
        <p>Manage images (use the Store admin to upload) and assign tags to place images into galleries.</p>
        
        <!-- Filters and Search -->
        <div class="portfolio-filters-section">
            <form method="get" class="portfolio-filters-form">
                <input type="hidden" name="page" value="portfolio-images">
                
                <div class="filter-controls">
                    <select name="filter_gallery" onchange="this.form.submit()">
                        <option value="">All Galleries</option>
                        <?php foreach ($galleries as $slug => $gallery): ?>
                            <option value="<?php echo esc_attr($slug); ?>" <?php selected($filter_gallery, $slug); ?>>
                                <?php echo esc_html($gallery['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    
                    <select name="filter_tag" onchange="this.form.submit()">
                        <option value="">All Tags</option>
                        <?php foreach ($all_tags as $tag): ?>
                            <option value="<?php echo esc_attr($tag); ?>" <?php selected($filter_tag, $tag); ?>>
                                <?php echo esc_html($tag); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    
                    <input type="text" name="search" value="<?php echo esc_attr($search); ?>" placeholder="Search images..." class="regular-text">
                    <button type="submit" class="button">Filter</button>
                    
                    <?php if ($filter_gallery || $filter_tag || $search): ?>
                        <a href="<?php echo admin_url('admin.php?page=store-admin'); ?>" class="button">Clear Filters</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
        
        <?php if (!empty($portfolio_photos)): ?>
            <!-- Bulk Actions -->
            <form method="post" id="portfolio-bulk-form">
                <?php wp_nonce_field('portfolio_images_manage', 'portfolio_images_nonce'); ?>
                <input type="hidden" name="action" value="bulk_action">
                
                <div class="bulk-actions">
                    <select name="bulk_action">
                        <option value="">Bulk Actions</option>
                        <option value="add_to_gallery">Add to Gallery</option>
                        <option value="remove_from_gallery">Remove from Gallery</option>
                        <option value="add_tag">Add Tag</option>
                        <option value="remove_tag">Remove Tag</option>
                        <option value="delete">Delete Images</option>
                    </select>
                    
                    <div id="bulk-options" style="display: none; margin-top: 10px;">
                        <div id="gallery-selection" style="display: none;">
                            <select name="bulk_gallery">
                                <option value="">Select Gallery</option>
                                <?php foreach ($galleries as $slug => $gallery): ?>
                                    <option value="<?php echo esc_attr($slug); ?>"><?php echo esc_html($gallery['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div id="tag-input" style="display: none;">
                            <input type="text" name="bulk_tag" placeholder="Enter tag name" class="regular-text">
                            <p class="description">Enter a tag name to add or remove.</p>
                        </div>
                    </div>
                    
                    <button type="submit" class="button" onclick="return confirmBulkAction()">Apply</button>
                </div>
                
                <!-- Images Grid -->
                <div class="portfolio-images-grid">
                    <?php foreach ($portfolio_photos as $photo_id => $photo): ?>
                        <div class="portfolio-image-item">
                            <label class="image-checkbox-label">
                                <input type="checkbox" name="selected_images[]" value="<?php echo esc_attr($photo_id); ?>" class="image-checkbox">
                                <div class="image-container">
                                    <img src="<?php echo esc_url($photo['thumbnail_url']); ?>" alt="<?php echo esc_attr($photo['title']); ?>">
                                    <div class="image-overlay">
                                        <div class="image-info">
                                            <h4><?php echo esc_html($photo['title']); ?></h4>
                                            <p class="image-size"><?php echo esc_html($photo['original_size'] ?? 'Unknown size'); ?></p>
                                        </div>
                                    </div>
                                </div>
                            </label>
                            
                            <div class="image-details">
                                <div class="image-meta">
                                    <strong><?php echo esc_html($photo['title']); ?></strong>
                                    <div class="image-actions">
                                        <button type="button" class="button button-small edit-image-btn" 
                                                data-image-id="<?php echo esc_attr($photo_id); ?>"
                                                data-title="<?php echo esc_attr($photo['title']); ?>"
                                                data-tags="<?php echo esc_attr(isset($photo['tags']) ? implode(',', $photo['tags']) : ''); ?>"
                                                data-caption="<?php echo esc_attr(isset($photo['caption']) ? wp_unslash($photo['caption']) : ''); ?>"
                                                data-galleries="<?php echo esc_attr(json_encode(get_image_galleries($photo_id))); ?>">
                                            Edit
                                        </button>
                                        <a href="<?php echo esc_url($photo['display_url']); ?>" target="_blank" class="button button-small">View</a>
                                    </div>
                                </div>
                                
                                <?php if (isset($photo['tags']) && !empty($photo['tags'])): ?>
                                    <div class="image-tags">
                                        <?php foreach ($photo['tags'] as $tag): ?>
                                            <span class="tag"><?php echo esc_html($tag); ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                                
                                <?php if (isset($photo['caption']) && !empty($photo['caption'])): ?>
                                    <div class="image-caption">
                                        <strong>Caption:</strong> <?php echo esc_html($photo['caption']); ?>
                                    </div>
                                <?php endif; ?>
                                
                                <?php
                                $image_galleries = get_image_galleries($photo_id);
                                if (!empty($image_galleries)): ?>
                                    <div class="image-galleries">
                                        <strong>In galleries:</strong>
                                        <?php foreach ($image_galleries as $slug): ?>
                                            <?php if (isset($galleries[$slug])): ?>
                                                <span class="gallery-badge"><?php echo esc_html($galleries[$slug]['name']); ?></span>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </form>
        <?php else: ?>
            <div class="no-images">
                <h3>No Gallery Images Found</h3>
                <p>No images match your current filters. Upload images in the Store admin and add tags to include them in galleries.</p>
                <a href="<?php echo admin_url('admin.php?page=store-admin'); ?>" class="button button-primary">Open Store Admin</a>
            </div>
        <?php endif; ?>
    </div>
    
    <!-- Edit Image Modal -->
    <div id="edit-image-modal" class="image-modal" style="display: none;">
        <div class="modal-content">
            <form method="post" id="edit-image-form">
                <?php wp_nonce_field('portfolio_images_manage', 'portfolio_images_nonce'); ?>
                <input type="hidden" name="action" value="update_image_data">
                <input type="hidden" name="image_id" id="edit-image-id">
                
                <h2>Edit Image</h2>
                
                <table class="form-table">
                    <tr>
                        <th><label for="edit-title">Title</label></th>
                        <td><input type="text" id="edit-title" name="title" class="regular-text" required></td>
                    </tr>
                    <tr>
                        <th><label for="edit-tags">Tags</label></th>
                        <td>
                            <input type="text" id="edit-tags" name="tags" class="regular-text" placeholder="Enter tags separated by commas">
                            <p class="description">Separate multiple tags with commas (e.g., landscape, nature, sunset)</p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="edit-caption">Caption</label></th>
                        <td>
                            <textarea id="edit-caption" name="caption" class="large-text" rows="3" placeholder="Add a caption for this image..."></textarea>
                            <p class="description">Optional caption that will be displayed with the image</p>
                        </td>
                    </tr>
                    <tr>
                        <th>Galleries</th>
                        <td>
                            <div id="edit-galleries-checkboxes">
                                <?php foreach ($galleries as $slug => $gallery): ?>
                                    <label class="gallery-checkbox">
                                        <input type="checkbox" name="galleries[]" value="<?php echo esc_attr($slug); ?>" class="edit-gallery-checkbox">
                                        <span><?php echo esc_html($gallery['name']); ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </td>
                    </tr>
                </table>
                
                <div class="modal-actions">
                    <button type="submit" class="button button-primary">Update Image</button>
                    <button type="button" class="button" onclick="closeEditModal()">Cancel</button>
                </div>
            </form>
        </div>
    </div>
    
    <style>
    .portfolio-filters-section {
        background: #f8f9fa;
        padding: 15px;
        border-radius: 8px;
        margin-bottom: 20px;
    }
    
    .filter-controls {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
    }
    
    .filter-controls select,
    .filter-controls input[type="text"] {
        margin: 0;
    }
    
    .bulk-actions {
        background: white;
        padding: 15px;
        border: 1px solid #ddd;
        border-radius: 8px;
        margin-bottom: 20px;
    }
    
    .bulk-actions select {
        margin-right: 10px;
    }
    
    .portfolio-images-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
        gap: 20px;
        margin-top: 20px;
    }
    
    .portfolio-image-item {
        background: white;
        border: 1px solid #ddd;
        border-radius: 8px;
        overflow: hidden;
        transition: box-shadow 0.3s ease;
    }
    
    .portfolio-image-item:hover {
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
    }
    
    .image-checkbox-label {
        display: block;
        cursor: pointer;
        position: relative;
        margin: 0;
    }
    
    .image-checkbox {
        position: absolute;
        top: 10px;
        left: 10px;
        z-index: 2;
        transform: scale(1.2);
    }
    
    .image-container {
        position: relative;
        height: 200px;
        overflow: hidden;
    }
    
    .image-container img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        transition: transform 0.3s ease;
    }
    
    .portfolio-image-item:hover .image-container img {
        transform: scale(1.05);
    }
    
    .image-overlay {
        position: absolute;
        bottom: 0;
        left: 0;
        right: 0;
        background: linear-gradient(transparent, rgba(0,0,0,0.8));
        color: white;
        padding: 20px 15px 15px;
        transform: translateY(100%);
        transition: transform 0.3s ease;
    }
    
    .portfolio-image-item:hover .image-overlay {
        transform: translateY(0);
    }
    
    .image-info h4 {
        margin: 0 0 5px 0;
        font-size: 1.1em;
    }
    
    .image-size {
        margin: 0;
        font-size: 0.9em;
        color: rgba(255,255,255,0.8);
    }
    
    .image-details {
        padding: 15px;
    }
    
    .image-meta {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        margin-bottom: 10px;
    }
    
    .image-actions {
        display: flex;
        gap: 5px;
    }
    
    .image-tags {
        margin-bottom: 10px;
    }
    
    .tag {
        display: inline-block;
        background: #e3f2fd;
        color: #1976d2;
        padding: 2px 8px;
        border-radius: 12px;
        font-size: 0.85em;
        margin-right: 5px;
        margin-bottom: 3px;
    }
    
    .image-galleries {
        font-size: 0.9em;
        color: #666;
    }
    
    .image-caption {
        font-size: 0.9em;
        color: #666;
        margin-bottom: 8px;
        font-style: italic;
    }
    
    .gallery-badge {
        display: inline-block;
        background: #f0f8ff;
        color: #0073aa;
        padding: 2px 6px;
        border-radius: 8px;
        font-size: 0.8em;
        margin-left: 5px;
        margin-bottom: 2px;
    }
    
    .no-images {
        text-align: center;
        padding: 60px 20px;
        background: #f8f9fa;
        border-radius: 8px;
    }
    
    .image-modal {
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: rgba(0,0,0,0.5);
        z-index: 10000;
        display: flex;
        align-items: center;
        justify-content: center;
    }
    
    .modal-content {
        background: white;
        padding: 30px;
        border-radius: 8px;
        max-width: 600px;
        width: 90%;
        max-height: 90vh;
        overflow-y: auto;
    }
    
    .modal-content h2 {
        margin-top: 0;
    }
    
    .modal-actions {
        margin-top: 20px;
        text-align: right;
    }
    
    .modal-actions button {
        margin-left: 10px;
    }
    
    .gallery-checkbox {
        display: block;
        margin-bottom: 8px;
        cursor: pointer;
    }
    
    .gallery-checkbox input[type="checkbox"] {
        margin-right: 8px;
    }
    </style>
    
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        // Bulk action handling
        const bulkActionSelect = document.querySelector('select[name="bulk_action"]');
        const bulkOptions = document.getElementById('bulk-options');
        const gallerySelection = document.getElementById('gallery-selection');
        const tagInput = document.getElementById('tag-input');
        
        bulkActionSelect.addEventListener('change', function() {
            const action = this.value;
            bulkOptions.style.display = action ? 'block' : 'none';
            
            // Hide all options first
            gallerySelection.style.display = 'none';
            tagInput.style.display = 'none';
            
            // Show relevant options
            if (action === 'add_to_gallery' || action === 'remove_from_gallery') {
                gallerySelection.style.display = 'block';
            } else if (action === 'add_tag' || action === 'remove_tag') {
                tagInput.style.display = 'block';
            }
        });
        
        // Edit image modal
        const editButtons = document.querySelectorAll('.edit-image-btn');
        const editModal = document.getElementById('edit-image-modal');
        
        editButtons.forEach(button => {
            button.addEventListener('click', function() {
                const imageId = this.dataset.imageId;
                const title = this.dataset.title;
                const tags = this.dataset.tags;
                const caption = this.dataset.caption;
                const galleries = JSON.parse(this.dataset.galleries);
                
                document.getElementById('edit-image-id').value = imageId;
                document.getElementById('edit-title').value = title;
                document.getElementById('edit-tags').value = tags;
                document.getElementById('edit-caption').value = caption;
                
                // Set gallery checkboxes
                const checkboxes = document.querySelectorAll('.edit-gallery-checkbox');
                checkboxes.forEach(checkbox => {
                    checkbox.checked = galleries.includes(checkbox.value);
                });
                
                editModal.style.display = 'flex';
            });
        });
        
        // Select all checkbox functionality
        const selectAllBtn = document.querySelector('.select-all-images');
        if (selectAllBtn) {
            selectAllBtn.addEventListener('click', function() {
                const checkboxes = document.querySelectorAll('.image-checkbox');
                const allChecked = Array.from(checkboxes).every(cb => cb.checked);
                
                checkboxes.forEach(cb => cb.checked = !allChecked);
                this.textContent = allChecked ? 'Select All' : 'Deselect All';
            });
        }
    });
    
    function closeEditModal() {
        document.getElementById('edit-image-modal').style.display = 'none';
    }
    
    function confirmBulkAction() {
        const selected = document.querySelectorAll('.image-checkbox:checked');
        const action = document.querySelector('select[name="bulk_action"]').value;
        
        if (selected.length === 0) {
            alert('Please select at least one image.');
            return false;
        }
        
        if (!action) {
            alert('Please select an action.');
            return false;
        }
        
        if (action === 'delete') {
            return confirm(`Are you sure you want to delete ${selected.length} image(s)? This action cannot be undone.`);
        }
        
        return confirm(`Apply this action to ${selected.length} image(s)?`);
    }
    
    // Close modal when clicking outside
    document.addEventListener('click', function(e) {
        if (e.target === document.getElementById('edit-image-modal')) {
            closeEditModal();
        }
    });
    </script>
    <?php
}

// Helper function to get image galleries
function get_image_galleries($image_id) {
    $galleries = get_all_galleries();
    $assigned_galleries = [];
    
    foreach ($galleries as $slug => $gallery) {
        $gallery_photos = get_option('gallery_photos_' . $slug, []);
        if (in_array($image_id, $gallery_photos)) {
            $assigned_galleries[] = $slug;
        }
    }
    
    return $assigned_galleries;
}

// Helper function to get all portfolio tags
function get_all_portfolio_tags() {
    $store_photos = get_option('store_photos', []);
    $all_tags = [];
    
    foreach ($store_photos as $photo) {
        if (isset($photo['type']) && $photo['type'] === 'portfolio' && isset($photo['tags'])) {
            $all_tags = array_merge($all_tags, $photo['tags']);
        }
    }
    
    return array_unique($all_tags);
}

// Handle portfolio image updates
function handle_portfolio_image_update() {
    if (!current_user_can('manage_options')) {
        wp_die('Unauthorized');
    }
    
    $image_id = sanitize_text_field($_POST['image_id']);
    $title = sanitize_text_field($_POST['title']);
    $tags_input = sanitize_text_field($_POST['tags']);
    $caption = sanitize_textarea_field(wp_unslash($_POST['caption']));
    $selected_galleries = isset($_POST['galleries']) ? array_map('sanitize_text_field', $_POST['galleries']) : [];
    
    // Process tags
    $tags = array_filter(array_map('trim', explode(',', $tags_input)));
    
    // Update image data
    $store_photos = get_option('store_photos', []);
    if (isset($store_photos[$image_id])) {
        $store_photos[$image_id]['title'] = $title;
        $store_photos[$image_id]['tags'] = $tags;
        $store_photos[$image_id]['caption'] = $caption;
        update_option('store_photos', $store_photos);
    }
    
    // Update gallery assignments
    $current_galleries = get_image_galleries($image_id);
    $all_galleries = get_all_galleries();
    
    foreach ($all_galleries as $slug => $gallery) {
        $gallery_photos = get_option('gallery_photos_' . $slug, []);
        $should_be_in_gallery = in_array($slug, $selected_galleries);
        $currently_in_gallery = in_array($image_id, $gallery_photos);
        
        if ($should_be_in_gallery && !$currently_in_gallery) {
            // Add to gallery
            $gallery_photos[] = $image_id;
            update_option('gallery_photos_' . $slug, $gallery_photos);
        } elseif (!$should_be_in_gallery && $currently_in_gallery) {
            // Remove from gallery
            $gallery_photos = array_filter($gallery_photos, function($id) use ($image_id) {
                return $id !== $image_id;
            });
            update_option('gallery_photos_' . $slug, array_values($gallery_photos));
        }
    }
    
    echo '<div class="notice notice-success"><p>Image updated successfully!</p></div>';
}

// Handle bulk actions
function handle_portfolio_bulk_action() {
    if (!current_user_can('manage_options')) {
        wp_die('Unauthorized');
    }
    
    $bulk_action = sanitize_text_field($_POST['bulk_action']);
    $selected_images = array_map('sanitize_text_field', $_POST['selected_images']);
    
    if (empty($selected_images)) {
        echo '<div class="notice notice-error"><p>No images selected.</p></div>';
        return;
    }
    
    $store_photos = get_option('store_photos', []);
    $success_count = 0;
    
    switch ($bulk_action) {
        case 'add_to_gallery':
        case 'remove_from_gallery':
            $gallery_slug = sanitize_text_field($_POST['bulk_gallery']);
            if (empty($gallery_slug)) break;
            
            $gallery_photos = get_option('gallery_photos_' . $gallery_slug, []);
            
            foreach ($selected_images as $image_id) {
                $is_in_gallery = in_array($image_id, $gallery_photos);
                
                if ($bulk_action === 'add_to_gallery' && !$is_in_gallery) {
                    $gallery_photos[] = $image_id;
                    $success_count++;
                } elseif ($bulk_action === 'remove_from_gallery' && $is_in_gallery) {
                    $gallery_photos = array_filter($gallery_photos, function($id) use ($image_id) {
                        return $id !== $image_id;
                    });
                    $success_count++;
                }
            }
            
            update_option('gallery_photos_' . $gallery_slug, array_values($gallery_photos));
            break;
            
        case 'add_tag':
        case 'remove_tag':
            $tag = sanitize_text_field($_POST['bulk_tag']);
            if (empty($tag)) break;
            
            foreach ($selected_images as $image_id) {
                if (isset($store_photos[$image_id])) {
                    $current_tags = isset($store_photos[$image_id]['tags']) ? $store_photos[$image_id]['tags'] : [];
                    
                    if ($bulk_action === 'add_tag' && !in_array($tag, $current_tags)) {
                        $current_tags[] = $tag;
                        $store_photos[$image_id]['tags'] = $current_tags;
                        $success_count++;
                    } elseif ($bulk_action === 'remove_tag' && in_array($tag, $current_tags)) {
                        $current_tags = array_filter($current_tags, function($t) use ($tag) {
                            return $t !== $tag;
                        });
                        $store_photos[$image_id]['tags'] = array_values($current_tags);
                        $success_count++;
                    }
                }
            }
            
            update_option('store_photos', $store_photos);
            break;
            
        case 'delete':
            foreach ($selected_images as $image_id) {
                if (isset($store_photos[$image_id])) {
                    // Remove from all galleries
                    $galleries = get_all_galleries();
                    foreach ($galleries as $slug => $gallery) {
                        $gallery_photos = get_option('gallery_photos_' . $slug, []);
                        $gallery_photos = array_filter($gallery_photos, function($id) use ($image_id) {
                            return $id !== $image_id;
                        });
                        update_option('gallery_photos_' . $slug, array_values($gallery_photos));
                    }
                    
                    // Remove image files (optional - be careful)
                    // You might want to keep files and just remove from database
                    
                    unset($store_photos[$image_id]);
                    $success_count++;
                }
            }
            
            update_option('store_photos', $store_photos);
            break;
    }
    
    $action_name = str_replace('_', ' ', $bulk_action);
    echo '<div class="notice notice-success"><p>' . ucfirst($action_name) . ' applied to ' . $success_count . ' image(s).</p></div>';
}

/**
 * Display Cookie Consent Banner
 */
function display_cookie_consent_banner() {
    if (!get_option('enable_cookie_consent', 0)) {
        return;
    }
    
    $message = get_option('cookie_message', 'This website uses cookies to enhance your browsing experience and provide personalized content. By clicking "Accept", you consent to our use of cookies.');
    $accept_text = get_option('cookie_accept_text', 'Accept');
    $reject_text = get_option('cookie_reject_text', 'Reject');
    $policy_link = get_option('cookie_policy_link', '');
    $position = get_option('cookie_banner_position', 'bottom');
    $bg_color = get_option('cookie_banner_bg_color', '#1a1a1a');
    $text_color = get_option('cookie_banner_text_color', '#ffffff');
    ?>
    <div id="cookie-consent-banner" class="cookie-consent-banner cookie-consent-<?php echo esc_attr($position); ?>" style="display: none; background-color: <?php echo esc_attr($bg_color); ?>; color: <?php echo esc_attr($text_color); ?>;">
        <div class="cookie-consent-container">
            <div class="cookie-consent-message">
                <p><?php echo esc_html($message); ?></p>
            </div>
            <div class="cookie-consent-actions">
                <button id="cookie-accept" class="cookie-btn cookie-accept"><?php echo esc_html($accept_text); ?></button>
                <button id="cookie-reject" class="cookie-btn cookie-reject"><?php echo esc_html($reject_text); ?></button>
                <?php if ($policy_link): ?>
                    <a href="<?php echo esc_url($policy_link); ?>" class="cookie-policy-link" target="_blank">Learn More</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <style>
    .cookie-consent-banner {
        position: fixed;
        left: 0;
        right: 0;
        z-index: 999999;
        padding: 20px;
        box-shadow: 0 -2px 10px rgba(0,0,0,0.2);
        animation: slideIn 0.5s ease-out;
    }
    
    .cookie-consent-bottom {
        bottom: 0;
    }
    
    .cookie-consent-top {
        top: 0;
        box-shadow: 0 2px 10px rgba(0,0,0,0.2);
    }
    
    @keyframes slideIn {
        from {
            transform: translateY(100%);
            opacity: 0;
        }
        to {
            transform: translateY(0);
            opacity: 1;
        }
    }
    
    .cookie-consent-container {
        max-width: 1200px;
        margin: 0 auto;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 20px;
        flex-wrap: wrap;
    }
    
    .cookie-consent-message {
        flex: 1;
        min-width: 300px;
    }
    
    .cookie-consent-message p {
        margin: 0;
        line-height: 1.5;
    }
    
    .cookie-consent-actions {
        display: flex;
        gap: 10px;
        align-items: center;
        flex-wrap: wrap;
    }
    
    .cookie-btn {
        padding: 12px 24px;
        border: none;
        border-radius: 4px;
        cursor: pointer;
        font-weight: 600;
        transition: all 0.3s ease;
        font-size: 14px;
    }
    
    .cookie-accept {
        background: #28a745;
        color: white;
    }
    
    .cookie-accept:hover {
        background: #218838;
        transform: translateY(-2px);
        box-shadow: 0 4px 8px rgba(40, 167, 69, 0.3);
    }
    
    .cookie-reject {
        background: #6c757d;
        color: white;
    }
    
    .cookie-reject:hover {
        background: #5a6268;
    }
    
    .cookie-policy-link {
        color: inherit;
        text-decoration: underline;
        padding: 12px 16px;
    }
    
    .cookie-policy-link:hover {
        opacity: 0.8;
    }
    
    @media (max-width: 768px) {
        .cookie-consent-container {
            flex-direction: column;
            align-items: stretch;
        }
        
        .cookie-consent-actions {
            flex-direction: column;
            width: 100%;
        }
        
        .cookie-btn {
            width: 100%;
        }
    }
    </style>
    
    <script>
    (function() {
        // Check if user has already made a choice
        function getCookie(name) {
            const value = '; ' + document.cookie;
            const parts = value.split('; ' + name + '=');
            if (parts.length === 2) return parts.pop().split(';').shift();
        }
        
        function setCookie(name, value, days) {
            const date = new Date();
            date.setTime(date.getTime() + (days * 24 * 60 * 60 * 1000));
            const expires = 'expires=' + date.toUTCString();
            document.cookie = name + '=' + value + ';' + expires + ';path=/;SameSite=Lax';
        }
        
        const cookieConsent = getCookie('cookie_consent');
        const banner = document.getElementById('cookie-consent-banner');
        
        if (!cookieConsent && banner) {
            banner.style.display = 'block';
        }
        
        // Handle accept button
        const acceptBtn = document.getElementById('cookie-accept');
        if (acceptBtn) {
            acceptBtn.addEventListener('click', function() {
                setCookie('cookie_consent', 'accepted', 365);
                banner.style.display = 'none';
                
                // Enable analytics if configured
                <?php if (get_option('google_analytics_id')): ?>
                if (typeof gtag !== 'undefined') {
                    gtag('consent', 'update', {
                        'analytics_storage': 'granted'
                    });
                }
                <?php endif; ?>
            });
        }
        
        // Handle reject button
        const rejectBtn = document.getElementById('cookie-reject');
        if (rejectBtn) {
            rejectBtn.addEventListener('click', function() {
                setCookie('cookie_consent', 'rejected', 365);
                banner.style.display = 'none';
                
                // Disable analytics if configured
                <?php if (get_option('google_analytics_id')): ?>
                if (typeof gtag !== 'undefined') {
                    gtag('consent', 'update', {
                        'analytics_storage': 'denied'
                    });
                }
                <?php endif; ?>
            });
        }
    })();
    </script>
    <?php
}
add_action('wp_footer', 'display_cookie_consent_banner');

/**
 * Handle Contact Form Submission
 */
function handle_contact_form_submission() {
    if (!isset($_POST['custom_contact_form_submit']) || !wp_verify_nonce($_POST['contact_form_nonce'], 'submit_contact_form')) {
        return;
    }
    
    $errors = array();
    $required_fields = get_option('contact_form_required_fields', array('name', 'email', 'message'));
    
    // Validate fields
    $name = isset($_POST['contact_name']) ? sanitize_text_field($_POST['contact_name']) : '';
    $email = isset($_POST['contact_email']) ? sanitize_email($_POST['contact_email']) : '';
    $phone = isset($_POST['contact_phone']) ? sanitize_text_field($_POST['contact_phone']) : '';
    $message = isset($_POST['contact_message']) ? sanitize_textarea_field($_POST['contact_message']) : '';
    
    if (in_array('name', $required_fields) && empty($name)) {
        $errors[] = 'Name is required.';
    }
    
    if (in_array('email', $required_fields) && empty($email)) {
        $errors[] = 'Email is required.';
    } elseif (!empty($email) && !is_email($email)) {
        $errors[] = 'Please enter a valid email address.';
    }
    
    if (in_array('phone', $required_fields) && empty($phone)) {
        $errors[] = 'Phone number is required.';
    }
    
    if (in_array('message', $required_fields) && empty($message)) {
        $errors[] = 'Message is required.';
    }
    
    // Captcha validation
    if (get_option('contact_form_enable_captcha', 1)) {
        $captcha_answer = isset($_POST['captcha_answer']) ? intval($_POST['captcha_answer']) : 0;
        $captcha_expected = isset($_POST['captcha_expected']) ? intval($_POST['captcha_expected']) : 0;
        
        if ($captcha_answer !== $captcha_expected) {
            $errors[] = 'Incorrect captcha answer. Please try again.';
        }
    }
    
    if (!empty($errors)) {
        return array('success' => false, 'errors' => $errors);
    }
    
    // Save submission
    $submissions = get_option('contact_form_submissions', array());
    $submission_id = count($submissions);
    
    $submissions[$submission_id] = array(
        'name' => $name,
        'email' => $email,
        'phone' => $phone,
        'message' => $message,
        'timestamp' => time(),
        'read' => false,
        'ip' => $_SERVER['REMOTE_ADDR']
    );
    
    update_option('contact_form_submissions', $submissions);
    
    // Send email notification
    $to = get_option('contact_form_email', get_option('admin_email'));
    $subject = 'New Contact Form Submission from ' . $name;
    $body = "You have received a new contact form submission:\n\n";
    $body .= "Name: $name\n";
    $body .= "Email: $email\n";
    if ($phone) $body .= "Phone: $phone\n";
    $body .= "\nMessage:\n$message\n\n";
    $body .= "---\n";
    $body .= "Submitted: " . date('F j, Y g:i A') . "\n";
    $body .= "IP Address: " . $_SERVER['REMOTE_ADDR'];
    
    $headers = array('Content-Type: text/plain; charset=UTF-8', 'From: ' . $name . ' <' . $email . '>');
    
    wp_mail($to, $subject, $body, $headers);
    
    return array('success' => true);
}
add_action('init', function() {
    if (isset($_POST['custom_contact_form_submit'])) {
        $result = handle_contact_form_submission();
        if ($result) {
            set_transient('contact_form_result_' . session_id(), $result, 60);
            // Redirect to clear POST data
            wp_redirect($_SERVER['REQUEST_URI']);
            exit;
        }
    }
});

/**
 * Display Custom Contact Form
 */
function display_custom_contact_form() {
    if (!get_option('enable_contact_form', 1)) {
        return '<p>Contact form is currently disabled.</p>';
    }
    
    // Check for submission result
    $result = get_transient('contact_form_result_' . session_id());
    if ($result) {
        delete_transient('contact_form_result_' . session_id());
    }
    
    // Get all settings
    $form_title = get_option('contact_form_title', 'Get In Touch');
    $form_description = get_option('contact_form_description', 'Have a question or want to work together? Send me a message and I\'ll get back to you as soon as possible.');
    $submit_button_text = get_option('contact_form_submit_button_text', 'Send Message');
    $enable_phone = get_option('contact_form_enable_phone', 0);
    $enable_message = get_option('contact_form_enable_message', 1);
    $enable_captcha = get_option('contact_form_enable_captcha', 1);
    $required_fields = get_option('contact_form_required_fields', array('name', 'email', 'message'));
    
    // Labels
    $label_name = get_option('contact_form_label_name', 'Name');
    $label_email = get_option('contact_form_label_email', 'Email');
    $label_phone = get_option('contact_form_label_phone', 'Phone');
    $label_message = get_option('contact_form_label_message', 'Message');
    
    // Placeholders
    $placeholder_name = get_option('contact_form_placeholder_name', 'Your name');
    $placeholder_email = get_option('contact_form_placeholder_email', 'your.email@example.com');
    $placeholder_phone = get_option('contact_form_placeholder_phone', '+44 1234 567890');
    $placeholder_message = get_option('contact_form_placeholder_message', 'Tell me about your project or inquiry...');
    
    // Styling
    $form_bg_color = get_option('contact_form_bg_color', '#ffffff');
    $form_text_color = get_option('contact_form_text_color', '#333333');
    $button_bg_color = get_option('contact_form_button_bg_color', '#007bff');
    $button_text_color = get_option('contact_form_button_text_color', '#ffffff');
    
    // Generate captcha
    $num1 = rand(1, 10);
    $num2 = rand(1, 10);
    $captcha_answer = $num1 + $num2;
    
    ob_start();
    ?>
    <div class="custom-contact-form-wrapper">
        <?php if ($result && $result['success']): ?>
            <div class="contact-form-success">
                <h3>✓ Message Sent!</h3>
                <p><?php echo esc_html(get_option('contact_form_success_message', 'Thank you for your message! I will get back to you as soon as possible.')); ?></p>
            </div>
        <?php elseif ($result && !$result['success']): ?>
            <div class="contact-form-errors">
                <h4>Please correct the following errors:</h4>
                <ul>
                    <?php foreach ($result['errors'] as $error): ?>
                        <li><?php echo esc_html($error); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
        
        <?php if (!empty($form_title)): ?>
            <h2 class="contact-form-title"><?php echo esc_html($form_title); ?></h2>
        <?php endif; ?>
        
        <?php if (!empty($form_description)): ?>
            <p class="contact-form-description"><?php echo esc_html($form_description); ?></p>
        <?php endif; ?>
        
        <form method="post" class="custom-contact-form" id="custom-contact-form" style="background-color: <?php echo esc_attr($form_bg_color); ?>; color: <?php echo esc_attr($form_text_color); ?>;">
            <?php wp_nonce_field('submit_contact_form', 'contact_form_nonce'); ?>
            
            <div class="form-row">
                <div class="form-group">
                    <label for="contact_name">
                        <?php echo esc_html($label_name); ?> <?php if (in_array('name', $required_fields)) echo '<span class="required">*</span>'; ?>
                    </label>
                    <input type="text" id="contact_name" name="contact_name" 
                           placeholder="<?php echo esc_attr($placeholder_name); ?>"
                           value="<?php echo isset($_POST['contact_name']) ? esc_attr($_POST['contact_name']) : ''; ?>"
                           <?php if (in_array('name', $required_fields)) echo 'required'; ?>>
                </div>
                
                <div class="form-group">
                    <label for="contact_email">
                        <?php echo esc_html($label_email); ?> <?php if (in_array('email', $required_fields)) echo '<span class="required">*</span>'; ?>
                    </label>
                    <input type="email" id="contact_email" name="contact_email" 
                           placeholder="<?php echo esc_attr($placeholder_email); ?>"
                           value="<?php echo isset($_POST['contact_email']) ? esc_attr($_POST['contact_email']) : ''; ?>"
                           <?php if (in_array('email', $required_fields)) echo 'required'; ?>>
                </div>
            </div>
            
            <?php if ($enable_phone): ?>
            <div class="form-group">
                <label for="contact_phone">
                    <?php echo esc_html($label_phone); ?> <?php if (in_array('phone', $required_fields)) echo '<span class="required">*</span>'; ?>
                </label>
                <input type="tel" id="contact_phone" name="contact_phone" 
                       placeholder="<?php echo esc_attr($placeholder_phone); ?>"
                       value="<?php echo isset($_POST['contact_phone']) ? esc_attr($_POST['contact_phone']) : ''; ?>"
                       <?php if (in_array('phone', $required_fields)) echo 'required'; ?>>
            </div>
            <?php endif; ?>
            
            <?php if ($enable_message): ?>
            <div class="form-group">
                <label for="contact_message">
                    <?php echo esc_html($label_message); ?> <?php if (in_array('message', $required_fields)) echo '<span class="required">*</span>'; ?>
                </label>
                <textarea id="contact_message" name="contact_message" rows="6" 
                          placeholder="<?php echo esc_attr($placeholder_message); ?>"
                          <?php if (in_array('message', $required_fields)) echo 'required'; ?>><?php echo isset($_POST['contact_message']) ? esc_textarea($_POST['contact_message']) : ''; ?></textarea>
            </div>
            <?php endif; ?>
            
            <?php if ($enable_captcha): ?>
            <div class="form-group captcha-group">
                <label for="captcha_answer">
                    What is <?php echo $num1; ?> + <?php echo $num2; ?>? <span class="required">*</span>
                </label>
                <input type="number" id="captcha_answer" name="captcha_answer" required style="max-width: 100px;">
                <input type="hidden" name="captcha_expected" value="<?php echo $captcha_answer; ?>">
            </div>
            <?php endif; ?>
            
            <div class="form-group">
                <button type="submit" name="custom_contact_form_submit" class="contact-submit-btn" style="background-color: <?php echo esc_attr($button_bg_color); ?>; color: <?php echo esc_attr($button_text_color); ?>;">
                    <?php echo esc_html($submit_button_text); ?>
                </button>
            </div>
        </form>
    </div>
    
    <style>
    .custom-contact-form-wrapper {
        max-width: 600px;
        margin: 0 auto;
    }
    
    .contact-form-title {
        text-align: center;
        margin-bottom: 10px;
        color: var(--text-primary);
    }
    
    .contact-form-description {
        text-align: center;
        margin-bottom: 30px;
        color: var(--text-secondary, #666);
        line-height: 1.6;
    }
    
    .contact-form-success {
        background: #d4edda;
        border: 1px solid #c3e6cb;
        color: #155724;
        padding: 20px;
        border-radius: 8px;
        margin-bottom: 20px;
    }
    
    .contact-form-success h3 {
        margin: 0 0 10px 0;
        color: #155724;
    }
    
    .contact-form-success p {
        margin: 0;
    }
    
    .contact-form-errors {
        background: #f8d7da;
        border: 1px solid #f5c6cb;
        color: #721c24;
        padding: 20px;
        border-radius: 8px;
        margin-bottom: 20px;
    }
    
    .contact-form-errors h4 {
        margin: 0 0 10px 0;
        color: #721c24;
    }
    
    .contact-form-errors ul {
        margin: 0;
        padding-left: 20px;
    }
    
    .custom-contact-form {
        background: var(--surface-color, #fff);
        padding: 30px;
        border-radius: 8px;
        box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    }
    
    .form-row {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 20px;
    }
    
    .form-group {
        margin-bottom: 20px;
    }
    
    .form-group label {
        display: block;
        margin-bottom: 8px;
        font-weight: 600;
        color: var(--text-primary);
    }
    
    .required {
        color: #dc3545;
    }
    
    .form-group input,
    .form-group textarea {
        width: 100%;
        padding: 12px;
        border: 1px solid #ddd;
        border-radius: 4px;
        font-size: 16px;
        background: var(--input-bg, #fff);
        color: #333 !important;
        transition: border-color 0.3s;
    }
    
    .form-group input:focus,
    .form-group textarea:focus {
        outline: none;
        border-color: var(--accent-color, #007bff);
        box-shadow: 0 0 0 3px rgba(0,123,255,0.1);
    }
    
    .contact-submit-btn {
        background: var(--accent-color, #007bff);
        color: white;
        padding: 14px 32px;
        border: none;
        border-radius: 4px;
        font-size: 16px;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.3s ease;
    }
    
    .contact-submit-btn:hover {
        background: var(--accent-hover, #0056b3);
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(0,123,255,0.3);
    }
    
    .captcha-group {
        background: #f8f9fa;
        padding: 15px;
        border-radius: 4px;
    }
    
    .captcha-group label {
        color: #333 !important;
        font-weight: 700 !important;
        font-size: 16px;
    }
    
    @media (max-width: 768px) {
        .form-row {
            grid-template-columns: 1fr;
        }
        
        .custom-contact-form {
            padding: 20px;
        }
    }
    </style>
    <?php
    return ob_get_clean();
}

// Shortcode for contact form
function custom_contact_form_shortcode() {
    return display_custom_contact_form();
}
add_shortcode('custom_contact_form', 'custom_contact_form_shortcode');
/**
 * ============================================================================
 * ORDER MANAGEMENT SYSTEM
 * ============================================================================
 */

/**
 * Create orders table on theme activation
 */
function create_orders_table() {
    global $wpdb;
    $table_name = $wpdb->prefix . 'photo_orders';
    $charset_collate = $wpdb->get_charset_collate();
    
    $sql = "CREATE TABLE IF NOT EXISTS $table_name (
        id bigint(20) NOT NULL AUTO_INCREMENT,
        order_id varchar(50) NOT NULL,
        customer_name varchar(200) NOT NULL,
        customer_email varchar(200) NOT NULL,
        customer_phone varchar(50),
        customer_address text,
        order_data longtext NOT NULL,
        status varchar(20) DEFAULT 'pending',
        payment_method varchar(50) DEFAULT 'manual',
        payment_reference varchar(255) DEFAULT NULL,
        archived tinyint(1) DEFAULT 0,
        deleted tinyint(1) DEFAULT 0,
        subtotal decimal(10,2) DEFAULT 0,
        postage decimal(10,2) DEFAULT 0,
        total decimal(10,2) DEFAULT 0,
        special_instructions text,
        tracking_info text,
        created_at datetime DEFAULT CURRENT_TIMESTAMP,
        updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        fulfilled_at datetime DEFAULT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY order_id (order_id),
        KEY status (status),
        KEY payment_method (payment_method),
        KEY payment_reference (payment_reference),
        KEY archived (archived),
        KEY deleted (deleted),
        KEY created_at (created_at),
        KEY fulfilled_at (fulfilled_at)
    ) $charset_collate;";
    
    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql);
    
    // Create favorites tracking table
    $favorites_table = $wpdb->prefix . 'photo_favorites';
    $favorites_sql = "CREATE TABLE $favorites_table (
        id bigint(20) NOT NULL AUTO_INCREMENT,
        photo_id varchar(50) NOT NULL,
        favorite_count int(11) DEFAULT 0,
        created_at datetime DEFAULT CURRENT_TIMESTAMP,
        updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        UNIQUE KEY photo_id (photo_id),
        KEY favorite_count (favorite_count)
    ) $charset_collate;";
    dbDelta($favorites_sql);
    
    // Run migrations for any missing columns
    run_orders_table_migrations();
}
add_action('after_switch_theme', 'create_orders_table');
// Temporary: Force table creation on init
add_action('init', 'create_orders_table', 1);

/**
 * Run database migrations for orders table
 */
function run_orders_table_migrations() {
    global $wpdb;
    $table_name = $wpdb->prefix . 'photo_orders';
    
    // Check if table exists
    if ($wpdb->get_var("SHOW TABLES LIKE '$table_name'") != $table_name) {
        return; // Table doesn't exist yet, will be created
    }
    
    // Get existing columns
    $columns = $wpdb->get_col("SHOW COLUMNS FROM $table_name");
    
    // Add archived column if missing
    if (!in_array('archived', $columns)) {
        $wpdb->query("ALTER TABLE $table_name ADD COLUMN archived tinyint(1) DEFAULT 0 AFTER status");
        $wpdb->query("ALTER TABLE $table_name ADD KEY archived (archived)");
    }
    
    // Add deleted column if missing
    if (!in_array('deleted', $columns)) {
        $wpdb->query("ALTER TABLE $table_name ADD COLUMN deleted tinyint(1) DEFAULT 0 AFTER archived");
        $wpdb->query("ALTER TABLE $table_name ADD KEY deleted (deleted)");
    }
    
    // Add fulfilled_at column if missing
    if (!in_array('fulfilled_at', $columns)) {
        $wpdb->query("ALTER TABLE $table_name ADD COLUMN fulfilled_at datetime DEFAULT NULL AFTER updated_at");
        $wpdb->query("ALTER TABLE $table_name ADD KEY fulfilled_at (fulfilled_at)");
    }
    
    // Add payment_method column if missing
    if (!in_array('payment_method', $columns)) {
        $wpdb->query("ALTER TABLE $table_name ADD COLUMN payment_method varchar(50) DEFAULT 'manual' AFTER status");
        $wpdb->query("ALTER TABLE $table_name ADD KEY payment_method (payment_method)");
    }
    
    // Add payment_reference column if missing
    if (!in_array('payment_reference', $columns)) {
        $wpdb->query("ALTER TABLE $table_name ADD COLUMN payment_reference varchar(255) DEFAULT NULL AFTER payment_method");
        $wpdb->query("ALTER TABLE $table_name ADD KEY payment_reference (payment_reference)");
    }
}

/**
 * Save order to database
 */
function save_order_to_database($order_id, $order_data) {
    global $wpdb;
    $table_name = $wpdb->prefix . 'photo_orders';
    
    // Prepare address
    $address = '';
    if (isset($order_data['customer']['address'])) {
        $addr = $order_data['customer']['address'];
        $address = implode("\n", array_filter([
            $addr['line1'] ?? '',
            $addr['line2'] ?? '',
            $addr['city'] ?? '',
            $addr['postcode'] ?? '',
            $addr['country'] ?? ''
        ]));
    }
    
    $wpdb->insert(
        $table_name,
        [
            'order_id' => $order_id,
            'customer_name' => $order_data['customer']['name'],
            'customer_email' => $order_data['customer']['email'],
            'customer_phone' => $order_data['customer']['phone'] ?? '',
            'customer_address' => $address,
            'order_data' => json_encode($order_data),
            'status' => 'pending',
            'subtotal' => $order_data['totals']['subtotal'],
            'postage' => $order_data['totals']['postage'],
            'total' => $order_data['totals']['total'],
            'special_instructions' => $order_data['specialInstructions'] ?? ''
        ],
        ['%s', '%s', '%s', '%s', '%s', '%s', '%s', '%f', '%f', '%f', '%s']
    );
    
    return $wpdb->insert_id;
}

/**
 * Add Orders menu to WordPress admin
 */
function add_orders_admin_menu() {
    add_menu_page(
        'Photo Orders',
        'Orders',
        'manage_options',
        'photo-orders',
        'render_orders_list_page',
        'dashicons-cart',
        30
    );
    
    add_submenu_page(
        'photo-orders',
        'All Orders',
        'All Orders',
        'manage_options',
        'photo-orders',
        'render_orders_list_page'
    );
    
    add_submenu_page(
        'photo-orders',
        'Order Settings',
        'Settings',
        'manage_options',
        'photo-order-settings',
        'render_order_settings_page'
    );
    
    add_submenu_page(
        'photo-orders',
        'Email Management',
        'Email Management',
        'manage_options',
        'photo-order-emails',
        'render_order_email_settings_page'
    );
}
add_action('admin_menu', 'add_orders_admin_menu');

/**
 * Handle quick action from email link
 */
function handle_quick_order_action() {
    if (!isset($_GET['action']) || $_GET['action'] !== 'quick_order_processing') {
        return;
    }
    
    if (!isset($_GET['order_id']) || !isset($_GET['token'])) {
        wp_die('Invalid request');
    }
    
    $order_id = sanitize_text_field($_GET['order_id']);
    $token = sanitize_text_field($_GET['token']);
    
    // Verify token (hash-based, not user-specific)
    $expected_token = md5($order_id . wp_salt('auth') . 'quick_action');
    if ($token !== $expected_token) {
        wp_die('Security check failed');
    }
    
    // Check user permissions
    if (!current_user_can('manage_options')) {
        wp_die('Unauthorized');
    }
    
    global $wpdb;
    $table_name = $wpdb->prefix . 'photo_orders';
    
    // Get order
    $order = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM $table_name WHERE order_id = %s",
        $order_id
    ));
    
    if (!$order) {
        wp_die('Order not found');
    }
    
    // Update status to processing
    $wpdb->update(
        $table_name,
        ['status' => 'processing'],
        ['order_id' => $order_id],
        ['%s'],
        ['%s']
    );
    
    // Send status update email
    send_status_update_email($order, 'processing', null);
    
    // Redirect to orders page with success message
    wp_redirect(add_query_arg([
        'page' => 'photo-orders',
        'updated' => '1',
        'order' => $order_id
    ], admin_url('admin.php')));
    exit;
}
add_action('admin_init', 'handle_quick_order_action');

/**
 * Auto-archive delivered orders after 7 days
 */
function auto_archive_old_fulfilled_orders() {
    global $wpdb;
    $table_name = $wpdb->prefix . 'photo_orders';
    
    // Archive orders that have been delivered for more than 7 days (including legacy statuses)
    $wpdb->query("
        UPDATE $table_name 
        SET archived = 1 
        WHERE status IN ('delivered', 'completed', 'fulfilled') 
        AND archived = 0 
        AND updated_at < DATE_SUB(NOW(), INTERVAL 7 DAY)
    ");
}
add_action('wp_loaded', 'auto_archive_old_fulfilled_orders');

/**
 * Render orders list page
 */
function render_orders_list_page() {
    global $wpdb;
    $table_name = $wpdb->prefix . 'photo_orders';
    
    // Show success message from quick action
    if (isset($_GET['updated']) && isset($_GET['order'])) {
        echo '<div class="notice notice-success is-dismissible"><p>Order ' . esc_html($_GET['order']) . ' has been moved to Processing!</p></div>';
    }
    
    // Handle delete
    if (isset($_POST['delete_order']) && isset($_POST['order_id'])) {
        check_admin_referer('delete_order_' . $_POST['order_id']);
        $order_id = sanitize_text_field($_POST['order_id']);
        $wpdb->update(
            $table_name,
            ['deleted' => 1],
            ['order_id' => $order_id],
            ['%d'],
            ['%s']
        );
        echo '<div class="notice notice-success is-dismissible"><p>Order deleted successfully!</p></div>';
    }
    
    // Handle status updates
    if (isset($_POST['update_status']) && isset($_POST['order_id']) && isset($_POST['new_status'])) {
        check_admin_referer('update_order_status');
        $order_id = sanitize_text_field($_POST['order_id']);
        $new_status = sanitize_text_field($_POST['new_status']);
        $tracking_info = isset($_POST['tracking_info']) ? sanitize_textarea_field($_POST['tracking_info']) : '';
        
        update_order_status($order_id, $new_status, $tracking_info);
        echo '<div class="notice notice-success"><p>Order status updated successfully!</p></div>';
    }
    
    // Get filters
    $status_filter = isset($_GET['status']) ? sanitize_text_field($_GET['status']) : 'all';
    $view = isset($_GET['view']) ? sanitize_text_field($_GET['view']) : 'active';
    $year_filter = isset($_GET['year']) ? intval($_GET['year']) : '';
    $search = isset($_GET['s']) ? sanitize_text_field($_GET['s']) : '';
    
    // Build query
    $where_clauses = [];
    
    // Never show deleted orders
    $where_clauses[] = "(deleted = 0 OR deleted IS NULL)";
    
    // Archived filter (handle NULL as not archived)
    if ($view === 'archived') {
        $where_clauses[] = "archived = 1";
    } else {
        $where_clauses[] = "(archived = 0 OR archived IS NULL)";
    }
    
    // Year filter for archives
    if ($view === 'archived' && $year_filter) {
        $where_clauses[] = $wpdb->prepare("YEAR(created_at) = %d", $year_filter);
    }
    
    // Status filter with legacy status mapping
    if ($status_filter !== 'all') {
        if ($status_filter === 'dispatched') {
            // Include dispatched and legacy fulfilled/shipped statuses
            $where_clauses[] = "status IN ('dispatched', 'fulfilled', 'shipped')";
        } elseif ($status_filter === 'delivered') {
            // Include delivered and legacy completed/fulfilled statuses
            $where_clauses[] = "status IN ('delivered', 'completed')";
        } else {
            $where_clauses[] = $wpdb->prepare("status = %s", $status_filter);
        }
    }
    
    // Search filter
    if ($search) {
        $search_like = '%' . $wpdb->esc_like($search) . '%';
        $where_clauses[] = $wpdb->prepare(
            "(order_id LIKE %s OR customer_name LIKE %s OR customer_email LIKE %s)",
            $search_like, $search_like, $search_like
        );
    }
    
    $where = '';
    if (!empty($where_clauses)) {
        $where = ' WHERE ' . implode(' AND ', $where_clauses);
    }
    
    $orders = $wpdb->get_results("SELECT * FROM $table_name $where ORDER BY created_at DESC");
    
    // Get available years for archive filter
    $available_years = $wpdb->get_col(
        "SELECT DISTINCT YEAR(created_at) as year FROM $table_name 
        WHERE archived = 1 AND (deleted = 0 OR deleted IS NULL) 
        ORDER BY year DESC"
    );
    
    // Get status counts (active orders only - handle NULL as not archived, exclude deleted)
    $pending_count = $wpdb->get_var("SELECT COUNT(*) FROM $table_name WHERE status = 'pending' AND (archived = 0 OR archived IS NULL) AND (deleted = 0 OR deleted IS NULL)");
    $processing_count = $wpdb->get_var("SELECT COUNT(*) FROM $table_name WHERE status = 'processing' AND (archived = 0 OR archived IS NULL) AND (deleted = 0 OR deleted IS NULL)");
    // Count dispatched orders including legacy statuses (fulfilled, shipped)
    $fulfilled_count = $wpdb->get_var("SELECT COUNT(*) FROM $table_name WHERE status IN ('dispatched', 'fulfilled', 'shipped') AND (archived = 0 OR archived IS NULL) AND (deleted = 0 OR deleted IS NULL)");
    $all_count = $wpdb->get_var("SELECT COUNT(*) FROM $table_name WHERE (archived = 0 OR archived IS NULL) AND (deleted = 0 OR deleted IS NULL)");
    $archived_count = $wpdb->get_var("SELECT COUNT(*) FROM $table_name WHERE archived = 1 AND (deleted = 0 OR deleted IS NULL)");
    
    ?>
    <div class="wrap">
        <h1 class="wp-heading-inline">Photo Orders</h1>
        <hr class="wp-header-end">
        
        <!-- Search Box -->
        <form method="get" action="" style="float: right; margin: 10px 0;">
            <input type="hidden" name="page" value="photo-orders">
            <input type="hidden" name="view" value="<?php echo esc_attr($view); ?>">
            <?php if ($view === 'archived' && $year_filter): ?>
                <input type="hidden" name="year" value="<?php echo esc_attr($year_filter); ?>">
            <?php endif; ?>
            <input type="search" name="s" value="<?php echo esc_attr($search); ?>" placeholder="Search orders..." style="width: 250px;">
            <button type="submit" class="button">Search</button>
            <?php if ($search): ?>
                <a href="?page=photo-orders&view=<?php echo esc_attr($view); ?>" class="button">Clear</a>
            <?php endif; ?>
        </form>
        
        <ul class="subsubsub">
            <?php if ($view === 'active'): ?>
                <li><a href="?page=photo-orders&status=all&view=active" class="<?php echo $status_filter === 'all' ? 'current' : ''; ?>">All <span class="count">(<?php echo $all_count; ?>)</span></a> |</li>
                <li><a href="?page=photo-orders&status=pending&view=active" class="<?php echo $status_filter === 'pending' ? 'current' : ''; ?>">Pending <span class="count">(<?php echo $pending_count; ?>)</span></a> |</li>
                <li><a href="?page=photo-orders&status=processing&view=active" class="<?php echo $status_filter === 'processing' ? 'current' : ''; ?>">Processing <span class="count">(<?php echo $processing_count; ?>)</span></a> |</li>
                <li><a href="?page=photo-orders&status=dispatched&view=active" class="<?php echo in_array($status_filter, ['dispatched', 'fulfilled']) ? 'current' : ''; ?>">Dispatched <span class="count">(<?php echo $fulfilled_count; ?>)</span></a> |</li>
                <li><a href="?page=photo-orders&view=archived">📦 Archived <span class="count">(<?php echo $archived_count; ?>)</span></a></li>
            <?php else: ?>
                <li><a href="?page=photo-orders&status=all&view=active">← Back to Active Orders</a> |</li>
                <li><a href="?page=photo-orders&view=archived" class="current">📦 Archived <span class="count">(<?php echo $archived_count; ?>)</span></a></li>
            <?php endif; ?>
        </ul>
        
        <?php if ($view === 'archived' && !empty($available_years)): ?>
        <div style="clear: both; padding: 10px 0;">
            <label for="year-filter"><strong>Filter by Year:</strong></label>
            <select id="year-filter" onchange="window.location.href=this.value;">
                <option value="?page=photo-orders&view=archived">All Years</option>
                <?php foreach ($available_years as $year): ?>
                    <option value="?page=photo-orders&view=archived&year=<?php echo $year; ?>" <?php selected($year_filter, $year); ?>>
                        <?php echo $year; ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php endif; ?>
        
        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th>Order ID</th>
                    <th>Customer</th>
                    <th>Items</th>
                    <th>Total</th>
                    <th>Status</th>
                    <th>Date</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($orders)) : ?>
                    <tr><td colspan="7">No orders found.</td></tr>
                <?php else : ?>
                    <?php foreach ($orders as $order) : 
                        $order_data = json_decode($order->order_data, true);
                        $item_count = count($order_data['items']);
                        ?>
                        <tr>
                            <td><strong><?php echo esc_html($order->order_id); ?></strong></td>
                            <td>
                                <?php echo esc_html($order->customer_name); ?><br>
                                <small><?php echo esc_html($order->customer_email); ?></small>
                            </td>
                            <td><?php echo $item_count; ?> item<?php echo $item_count !== 1 ? 's' : ''; ?></td>
                            <td>£<?php echo number_format($order->total, 2); ?></td>
                            <td>
                                <?php 
                                $status_class = '';
                                $status_label = $order->status;
                                switch($order->status) {
                                    case 'pending': 
                                        $status_class = 'orange'; 
                                        break;
                                    case 'processing': 
                                        $status_class = 'blue'; 
                                        break;
                                    case 'dispatched':
                                        $status_class = '#6f42c1';
                                        break;
                                    case 'delivered':
                                        $status_class = 'green';
                                        break;
                                    // Legacy statuses
                                    case 'shipped':
                                        $status_class = '#6f42c1';
                                        $status_label = 'dispatched';
                                        break;
                                    case 'fulfilled':
                                    case 'completed':
                                        $status_class = 'green'; 
                                        $status_label = 'delivered';
                                        break;
                                }
                                ?>
                                <span style="display: inline-block; padding: 3px 8px; border-radius: 3px; background: <?php echo $status_class; ?>; color: white; font-size: 11px; text-transform: uppercase;">
                                    <?php echo esc_html($status_label); ?>
                                </span>
                            </td>
                            <td><?php echo date('d M Y, H:i', strtotime($order->created_at)); ?></td>
                            <td>
                                <button type="button" class="button" onclick="viewOrder(<?php echo $order->id; ?>)">View</button>
                                <?php if ($view === 'archived'): ?>
                                    <form method="post" style="display: inline;" onsubmit="return confirm('Are you sure you want to permanently delete this order?');">
                                        <?php wp_nonce_field('delete_order_' . $order->order_id); ?>
                                        <input type="hidden" name="order_id" value="<?php echo esc_attr($order->order_id); ?>">
                                        <button type="submit" name="delete_order" class="button" style="color: #b32d2e; border-color: #b32d2e;">Delete</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    
    <!-- Order Details Modal -->
    <div id="order-modal" style="display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); z-index: 100000;">
        <div style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); background: white; padding: 30px; border-radius: 8px; max-width: 800px; width: 90%; max-height: 90vh; overflow-y: auto;">
            <span onclick="closeOrderModal()" style="position: absolute; top: 10px; right: 15px; font-size: 28px; cursor: pointer; color: #999;">&times;</span>
            <div id="order-details-content"></div>
        </div>
    </div>
    
    <script>
    function viewOrder(orderId) {
        jQuery.post(ajaxurl, {
            action: 'get_order_details',
            order_id: orderId
        }, function(response) {
            if (response.success) {
                jQuery('#order-details-content').html(response.data.html);
                jQuery('#order-modal').fadeIn(200);
            }
        });
    }
    
    function closeOrderModal() {
        jQuery('#order-modal').fadeOut(200);
    }
    
    function updateOrderStatus(orderId, orderIdStr) {
        var newStatus = jQuery('#status_' + orderId).val();
        var trackingInfo = jQuery('#tracking_' + orderId).val();
        var courier = jQuery('#courier_' + orderId).val();
        var trackingNumber = jQuery('#tracking_number_' + orderId).val();
        
        if (confirm('Update order status to ' + newStatus + '?')) {
            jQuery.post(ajaxurl, {
                action: 'update_order_status_ajax',
                order_id: orderIdStr,
                new_status: newStatus,
                tracking_info: trackingInfo,
                courier: courier,
                tracking_number: trackingNumber,
                nonce: '<?php echo wp_create_nonce('update_order_status'); ?>'
            }, function(response) {
                if (response.success) {
                    alert('Order updated and customer notified!');
                    location.reload();
                } else {
                    alert('Error: ' + response.data);
                }
            });
        }
    }
    </script>
    <?php
}

/**
 * AJAX handler to get order details
 */
function ajax_get_order_details() {
    global $wpdb;
    $table_name = $wpdb->prefix . 'photo_orders';
    
    $order_id = intval($_POST['order_id']);
    $order = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table_name WHERE id = %d", $order_id));
    
    if (!$order) {
        wp_send_json_error('Order not found');
        return;
    }
    
    $order_data = json_decode($order->order_data, true);
    
    ob_start();
    ?>
    <h2>Order Details: <?php echo esc_html($order->order_id); ?></h2>
    
    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin: 20px 0;">
        <div>
            <h3>Customer Information</h3>
            <p>
                <strong>Name:</strong> <?php echo esc_html($order->customer_name); ?><br>
                <strong>Email:</strong> <?php echo esc_html($order->customer_email); ?><br>
                <?php if ($order->customer_phone) : ?>
                    <strong>Phone:</strong> <?php echo esc_html($order->customer_phone); ?><br>
                <?php endif; ?>
            </p>
            
            <?php if ($order->customer_address) : ?>
                <h3>Delivery Address</h3>
                <p><?php echo nl2br(esc_html($order->customer_address)); ?></p>
            <?php endif; ?>
        </div>
        
        <div>
            <h3>Order Information</h3>
            <p>
                <strong>Date:</strong> <?php echo date('d M Y, H:i', strtotime($order->created_at)); ?><br>
                <strong>Status:</strong> <?php echo esc_html(ucfirst($order->status)); ?><br>
                <strong>Subtotal:</strong> £<?php echo number_format($order->subtotal, 2); ?><br>
                <strong>Postage:</strong> £<?php echo number_format($order->postage, 2); ?><br>
                <strong>Total:</strong> £<?php echo number_format($order->total, 2); ?>
            </p>
        </div>
    </div>
    
    <h3>Order Items</h3>
    <table class="wp-list-table widefat">
        <thead>
            <tr>
                <th>Photo</th>
                <th>ID</th>
                <th>Type</th>
                <th>Size</th>
                <th>Price</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($order_data['items'] as $item) : ?>
                <tr>
                    <td><?php echo esc_html($item['title']); ?></td>
                    <td><code><?php echo esc_html($item['uniqueName']); ?></code></td>
                    <td><?php echo esc_html(ucwords(str_replace('-', ' ', $item['printType']))); ?></td>
                    <td><?php echo $item['printType'] === 'digital' ? 'N/A' : esc_html($item['printSize']); ?></td>
                    <td>£<?php echo number_format($item['price'], 2); ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    
    <?php if ($order->special_instructions) : ?>
        <h3>Special Instructions</h3>
        <p><?php echo nl2br(esc_html($order->special_instructions)); ?></p>
    <?php endif; ?>
    
    <h3>Update Order Status</h3>
    <form onsubmit="updateOrderStatus(<?php echo $order->id; ?>, '<?php echo esc_js($order->order_id); ?>'); return false;">
        <p>
            <label><strong>Status:</strong></label><br>
            <select id="status_<?php echo $order->id; ?>" style="width: 200px;">
                <option value="pending" <?php selected($order->status, 'pending'); ?>>Pending</option>
                <option value="processing" <?php selected($order->status, 'processing'); ?>>Processing</option>
                <option value="dispatched" <?php selected($order->status, 'dispatched'); ?><?php selected($order->status, 'shipped'); ?>>Dispatched</option>
                <option value="delivered" <?php selected($order->status, 'delivered'); ?><?php selected($order->status, 'completed'); ?><?php selected($order->status, 'fulfilled'); ?>>Delivered</option>
            </select>
        </p>
        
        <div id="tracking_fields_<?php echo $order->id; ?>" style="<?php echo in_array($order->status, ['dispatched', 'shipped']) ? '' : 'display: none;'; ?>">
            <p>
                <label><strong>Courier:</strong></label><br>
                <select id="courier_<?php echo $order->id; ?>" style="width: 200px;">
                    <option value="">Select courier...</option>
                    <option value="Royal Mail">Royal Mail</option>
                    <option value="DPD">DPD</option>
                    <option value="Evri">Evri (Hermes)</option>
                    <option value="DHL">DHL</option>
                    <option value="Other">Other</option>
                </select>
            </p>
            <p>
                <label><strong>Tracking Number:</strong></label><br>
                <input type="text" id="tracking_number_<?php echo $order->id; ?>" style="width: 100%;" placeholder="Enter tracking number...">
            </p>
        </div>
        
        <p>
            <label><strong>Additional Notes:</strong></label><br>
            <textarea id="tracking_<?php echo $order->id; ?>" rows="3" style="width: 100%;" placeholder="Enter additional delivery details or notes..."><?php echo esc_textarea($order->tracking_info); ?></textarea>
        </p>
        <p>
            <button type="submit" class="button button-primary">Update Status & Notify Customer</button>
        </p>
    </form>
    
    <script>
    jQuery(document).ready(function($) {
        $('#status_<?php echo $order->id; ?>').on('change', function() {
            const status = $(this).val();
            const trackingFields = $('#tracking_fields_<?php echo $order->id; ?>');
            
            if (status === 'dispatched') {
                trackingFields.slideDown();
            } else {
                trackingFields.slideUp();
            }
        });
    });
    </script>
    <?php
    $html = ob_get_clean();
    
    wp_send_json_success(['html' => $html]);
}
add_action('wp_ajax_get_order_details', 'ajax_get_order_details');

/**
 * Track photo favorites globally
 */
function ajax_track_photo_favorite() {
    $photo_id = isset($_POST['photo_id']) ? sanitize_text_field($_POST['photo_id']) : '';
    // Properly handle JavaScript boolean sent as string
    $is_favorite_raw = isset($_POST['is_favorite']) ? $_POST['is_favorite'] : false;
    $is_favorite = ($is_favorite_raw === 'true' || $is_favorite_raw === true || $is_favorite_raw === 1 || $is_favorite_raw === '1');
    
    if (empty($photo_id)) {
        wp_send_json_error('Invalid photo ID');
    }
    
    global $wpdb;
    $table_name = $wpdb->prefix . 'photo_favorites';
    
    // Get or create favorite record
    $favorite = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM $table_name WHERE photo_id = %s",
        $photo_id
    ));
    
    if ($favorite) {
        // Update count
        if ($is_favorite) {
            $wpdb->query($wpdb->prepare(
                "UPDATE $table_name SET favorite_count = favorite_count + 1 WHERE photo_id = %s",
                $photo_id
            ));
        } else {
            $wpdb->query($wpdb->prepare(
                "UPDATE $table_name SET favorite_count = GREATEST(favorite_count - 1, 0) WHERE photo_id = %s",
                $photo_id
            ));
        }
    } else if ($is_favorite) {
        // Create new record
        $wpdb->insert(
            $table_name,
            [
                'photo_id' => $photo_id,
                'favorite_count' => 1
            ],
            ['%s', '%d']
        );
    }
    
    // Get updated count
    $count = $wpdb->get_var($wpdb->prepare(
        "SELECT favorite_count FROM $table_name WHERE photo_id = %s",
        $photo_id
    ));
    
    wp_send_json_success(['count' => $count ?: 0]);
}
add_action('wp_ajax_track_photo_favorite', 'ajax_track_photo_favorite');
add_action('wp_ajax_nopriv_track_photo_favorite', 'ajax_track_photo_favorite');

/**
 * Get most favorited photos
 */
function ajax_get_most_favorited() {
    global $wpdb;
    $table_name = $wpdb->prefix . 'photo_favorites';
    
    $favorites = $wpdb->get_results(
        "SELECT photo_id, favorite_count FROM $table_name 
        WHERE favorite_count > 0 
        ORDER BY favorite_count DESC 
        LIMIT 10"
    );
    
    wp_send_json_success($favorites);
}
add_action('wp_ajax_get_most_favorited', 'ajax_get_most_favorited');
add_action('wp_ajax_nopriv_get_most_favorited', 'ajax_get_most_favorited');

/**
 * Get favorite count for a specific photo
 */
function get_photo_favorite_count($photo_id) {
    global $wpdb;
    $table_name = $wpdb->prefix . 'photo_favorites';
    
    $count = $wpdb->get_var($wpdb->prepare(
        "SELECT favorite_count FROM $table_name WHERE photo_id = %s",
        $photo_id
    ));
    
    return $count ? intval($count) : 0;
}

/**
 * Get all photo favorite counts as an associative array
 */
function get_all_photo_favorite_counts() {
    global $wpdb;
    $table_name = $wpdb->prefix . 'photo_favorites';
    
    $results = $wpdb->get_results(
        "SELECT photo_id, favorite_count FROM $table_name WHERE favorite_count > 0",
        OBJECT_K
    );
    
    $counts = array();
    foreach ($results as $photo_id => $row) {
        $counts[$photo_id] = intval($row->favorite_count);
    }
    
    return $counts;
}

/**
 * AJAX handler to update order status
 */
function ajax_update_order_status() {
    check_ajax_referer('update_order_status', 'nonce');
    
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Permission denied');
        return;
    }
    
    $order_id = sanitize_text_field($_POST['order_id']);
    $new_status = sanitize_text_field($_POST['new_status']);
    $tracking_info = sanitize_textarea_field($_POST['tracking_info']);
    $courier = isset($_POST['courier']) ? sanitize_text_field($_POST['courier']) : '';
    $tracking_number = isset($_POST['tracking_number']) ? sanitize_text_field($_POST['tracking_number']) : '';
    
    $result = update_order_status($order_id, $new_status, $tracking_info, $courier, $tracking_number);
    
    if ($result) {
        wp_send_json_success('Order updated');
    } else {
        wp_send_json_error('Failed to update order');
    }
}
add_action('wp_ajax_update_order_status_ajax', 'ajax_update_order_status');

/**
 * Update order status
 */
function update_order_status($order_id, $new_status, $tracking_info = '', $courier = '', $tracking_number = '') {
    global $wpdb;
    $table_name = $wpdb->prefix . 'photo_orders';
    
    $order = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table_name WHERE order_id = %s", $order_id));
    
    if (!$order) {
        return false;
    }
    
    // Get current order data
    $order_data = json_decode($order->order_data, true);
    
    // Update status in order_data
    $order_data['status'] = $new_status;
    
    // If dispatched, add tracking information to order_data
    if ($new_status === 'dispatched' && $courier && $tracking_number) {
        $tracking_url = generate_tracking_url($courier, $tracking_number);
        $order_data['tracking'] = [
            'courier' => $courier,
            'tracking_number' => $tracking_number,
            'tracking_url' => $tracking_url,
            'dispatched_date' => current_time('mysql')
        ];
    }
    
    // Prepare update data
    $update_data = [
        'status' => $new_status,
        'tracking_info' => $tracking_info,
        'order_data' => json_encode($order_data)
    ];
    $update_format = ['%s', '%s', '%s'];
    
    // Set fulfilled_at timestamp when order is delivered (or fulfilled for legacy)
    if (in_array($new_status, ['delivered', 'fulfilled']) && !in_array($order->status, ['delivered', 'fulfilled'])) {
        $update_data['fulfilled_at'] = current_time('mysql');
        $update_format[] = '%s';
    }
    
    // Update database
    $wpdb->update(
        $table_name,
        $update_data,
        ['order_id' => $order_id],
        $update_format,
        ['%s']
    );
    
    // Prepare tracking data for email
    $tracking_data = null;
    if ($new_status === 'dispatched' && isset($order_data['tracking'])) {
        $tracking_data = $order_data['tracking'];
    }
    
    // Send notification email
    send_status_update_email($order, $new_status, $tracking_data);
    
    return true;
}

/**
 * Generate tracking URL based on courier
 */
function generate_tracking_url($courier, $tracking_number) {
    $courier_lower = strtolower($courier);
    
    $urls = [
        'royal mail' => 'https://www.royalmail.com/track-your-item#/tracking-results/' . $tracking_number,
        'dpd' => 'https://www.dpd.co.uk/apps/tracking/?reference=' . $tracking_number,
        'evri' => 'https://www.evri.com/track-a-parcel?parcelId=' . $tracking_number,
        'evri (hermes)' => 'https://www.evri.com/track-a-parcel?parcelId=' . $tracking_number,
        'hermes' => 'https://www.evri.com/track-a-parcel?parcelId=' . $tracking_number,
        'dhl' => 'https://www.dhl.com/gb-en/home/tracking/tracking-express.html?submit=1&tracking-id=' . $tracking_number
    ];
    
    return isset($urls[$courier_lower]) ? $urls[$courier_lower] : '';
}

/**
 * Send status update email to customer
 */
function send_status_update_email($order, $new_status, $tracking_info) {
    $order_data = json_decode($order->order_data, true);
    $customer_email = $order->customer_email;
    $customer_name = $order->customer_name;
    
    $subject = 'Order Update: ' . $order->order_id;
    
    // Build content based on status
    $content = '<p>Dear ' . esc_html($customer_name) . ',</p>';
    $emoji = '✨'; // Default emoji
    
    switch ($new_status) {
        case 'processing':
            $heading = 'Order Processing';
            $emoji = '⚙️';
            $content .= '<p>Great news! Your order <strong>' . esc_html($order->order_id) . '</strong> is now being processed.</p>';
            $content .= '<p>We\'re working on preparing your photos and will update you once they\'re ready to ship.</p>';
            break;
            
        case 'dispatched':
            $heading = 'Order Dispatched';
            $emoji = '📦';
            $content .= '<p>Excellent news! Your order <strong>' . esc_html($order->order_id) . '</strong> has been dispatched!</p>';
            
            if ($tracking_info && is_array($tracking_info)) {
                $content .= '<div style="background: rgba(102, 126, 234, 0.1); border: 2px solid #667eea; padding: 20px; border-radius: 8px; margin: 20px 0;">';
                $content .= '<h3 style="margin-top: 0; color: #667eea; display: flex; align-items: center; gap: 8px;"><span style="font-size: 24px;">📦</span> Track Your Package</h3>';
                
                if (!empty($tracking_info['courier'])) {
                    $content .= '<p style="margin: 10px 0;"><strong>Courier:</strong> ' . esc_html($tracking_info['courier']) . '</p>';
                }
                
                if (!empty($tracking_info['tracking_number'])) {
                    $content .= '<p style="margin: 10px 0;"><strong>Tracking Number:</strong> <code style="background: #f5f5f5; padding: 4px 8px; border-radius: 4px; font-family: monospace;">' . esc_html($tracking_info['tracking_number']) . '</code></p>';
                }
                
                if (!empty($tracking_info['dispatched_date'])) {
                    $content .= '<p style="margin: 10px 0;"><strong>Dispatched:</strong> ' . date('j M Y, g:ia', strtotime($tracking_info['dispatched_date'])) . '</p>';
                }
                
                if (!empty($tracking_info['tracking_url'])) {
                    $content .= '<p style="margin: 20px 0 0 0;"><a href="' . esc_url($tracking_info['tracking_url']) . '" style="display: inline-block; background: #667eea; color: white; padding: 12px 24px; text-decoration: none; border-radius: 6px; font-weight: 600;">Track Your Package</a></p>';
                }
                
                $content .= '</div>';
            } else {
                $content .= '<p>Your order is on its way to you!</p>';
            }
            break;
            
        case 'delivered':
            $heading = 'Order Delivered';
            $emoji = '✅';
            $content .= '<p>Great news! Your order <strong>' . esc_html($order->order_id) . '</strong> has been delivered!</p>';
            $content .= '<p>We hope you love your photos. If you have any questions or concerns, please don\'t hesitate to contact us.</p>';
            break;
        
        // Support legacy statuses
        case 'fulfilled':
        case 'completed':
            $heading = 'Order Delivered';
            $emoji = '✅';
            $content .= '<p>Your order <strong>' . esc_html($order->order_id) . '</strong> has been delivered!</p>';
            
            if ($order->postage > 0) {
                $content .= '<p>Your prints have been dispatched and are on their way to you.</p>';
                if ($tracking_info && is_string($tracking_info)) {
                    $content .= '<div style="background: #f5f5f5; padding: 15px; border-left: 4px solid #0073aa; margin: 20px 0;">';
                    $content .= '<h3 style="margin-top: 0;">Delivery Information:</h3>';
                    $content .= '<p>' . nl2br(esc_html($tracking_info)) . '</p>';
                    $content .= '</div>';
                }
            } else {
                $content .= '<p>Your digital downloads are ready!</p>';
                if ($tracking_info && is_string($tracking_info)) {
                    $content .= '<div style="background: #f5f5f5; padding: 15px; border-left: 4px solid #0073aa; margin: 20px 0;">';
                    $content .= '<p>' . nl2br(esc_html($tracking_info)) . '</p>';
                    $content .= '</div>';
                }
            }
            break;
            
        default:
            $heading = 'Order Status Update';
            $emoji = '📦';
            $content .= '<p>Your order <strong>' . esc_html($order->order_id) . '</strong> status has been updated.</p>';
            if ($tracking_info) {
                if (is_string($tracking_info)) {
                    $content .= '<p>' . nl2br(esc_html($tracking_info)) . '</p>';
                }
            }
    }
    
    $content .= '<p>Thank you for your order!</p>';
    $content .= '<p>If you have any questions, please don\'t hesitate to contact us.</p>';
    
    // Use branded email helper with appropriate emoji
    $message = build_branded_email($subject, $heading, $content, $emoji);
    
    $headers = ['Content-Type: text/html; charset=UTF-8'];
    wp_mail($customer_email, $subject, $message, $headers);
}

/**
 * Render order settings page
 */
function render_order_settings_page() {
    if (isset($_POST['save_order_settings'])) {
        check_admin_referer('order_settings');
        
        update_option('order_enable_bank', isset($_POST['enable_bank']) ? '1' : '0');
        update_option('order_bank_name', sanitize_text_field($_POST['bank_name']));
        update_option('order_bank_sort_code', sanitize_text_field($_POST['bank_sort_code']));
        update_option('order_bank_account', sanitize_text_field($_POST['bank_account']));
        update_option('order_enable_paypal', isset($_POST['enable_paypal']) ? '1' : '0');
        update_option('order_paypal_email', sanitize_email($_POST['paypal_email']));
        update_option('order_enable_stripe', isset($_POST['enable_stripe']) ? '1' : '0');
        update_option('order_stripe_mode', sanitize_text_field($_POST['stripe_mode']));
        update_option('order_stripe_test_publishable_key', sanitize_text_field($_POST['stripe_test_publishable_key']));
        update_option('order_stripe_test_secret_key', sanitize_text_field($_POST['stripe_test_secret_key']));
        update_option('order_stripe_live_publishable_key', sanitize_text_field($_POST['stripe_live_publishable_key']));
        update_option('order_stripe_live_secret_key', sanitize_text_field($_POST['stripe_live_secret_key']));
        update_option('order_payment_instructions', wp_kses_post($_POST['payment_instructions']));
        
        echo '<div class="notice notice-success"><p>Settings saved successfully!</p></div>';
    }
    
    $enable_bank = get_option('order_enable_bank', '1');
    $bank_name = get_option('order_bank_name', '');
    $bank_sort_code = get_option('order_bank_sort_code', '');
    $bank_account = get_option('order_bank_account', '');
    $enable_paypal = get_option('order_enable_paypal', '1');
    $paypal_email = get_option('order_paypal_email', '');
    $enable_stripe = get_option('order_enable_stripe', '0');
    $stripe_mode = get_option('order_stripe_mode', 'test');
    $stripe_test_pub = get_option('order_stripe_test_publishable_key', '');
    $stripe_test_secret = get_option('order_stripe_test_secret_key', '');
    $stripe_live_pub = get_option('order_stripe_live_publishable_key', '');
    $stripe_live_secret = get_option('order_stripe_live_secret_key', '');
    $payment_instructions = get_option('order_payment_instructions', '');
    
    ?>
    <div class="wrap">
        <h1>Order Settings</h1>
        
        <div class="notice notice-info" style="margin: 20px 0;">
            <p><strong>📧 Email Branding:</strong> Order confirmation emails automatically use your site logo and branding from <strong>Appearance → Customize → Site Identity</strong>.</p>
        </div>
        
        <form method="post" action="">
            <?php wp_nonce_field('order_settings'); ?>
            
            <h2>Bank Transfer Details</h2>
            <p>These details will be included in customer order confirmation emails.</p>
            
            <table class="form-table">
                <tr>
                    <th><label for="enable_bank">Enable Bank Transfer</label></th>
                    <td>
                        <label>
                            <input type="checkbox" id="enable_bank" name="enable_bank" value="1" <?php checked($enable_bank, '1'); ?>>
                            Show bank transfer payment option in order emails
                        </label>
                    </td>
                </tr>
                <tr>
                    <th><label for="bank_name">Account Name</label></th>
                    <td><input type="text" id="bank_name" name="bank_name" value="<?php echo esc_attr($bank_name); ?>" class="regular-text"></td>
                </tr>
                <tr>
                    <th><label for="bank_sort_code">Sort Code</label></th>
                    <td><input type="text" id="bank_sort_code" name="bank_sort_code" value="<?php echo esc_attr($bank_sort_code); ?>" class="regular-text" placeholder="12-34-56"></td>
                </tr>
                <tr>
                    <th><label for="bank_account">Account Number</label></th>
                    <td><input type="text" id="bank_account" name="bank_account" value="<?php echo esc_attr($bank_account); ?>" class="regular-text" placeholder="12345678"></td>
                </tr>
            </table>
            
            <h2>PayPal Details</h2>
            <table class="form-table">
                <tr>
                    <th><label for="enable_paypal">Enable PayPal</label></th>
                    <td>
                        <label>
                            <input type="checkbox" id="enable_paypal" name="enable_paypal" value="1" <?php checked($enable_paypal, '1'); ?>>
                            Show PayPal payment option in order emails
                        </label>
                    </td>
                </tr>
                <tr>
                    <th><label for="paypal_email">PayPal Email</label></th>
                    <td>
                        <input type="email" id="paypal_email" name="paypal_email" value="<?php echo esc_attr($paypal_email); ?>" class="regular-text">
                        <p class="description">Customers will get a direct payment link with the order amount and order number pre-filled.</p>
                    </td>
                </tr>
            </table>
            
            <h2>Stripe Payment Integration</h2>
            <div class="notice notice-info inline" style="margin: 10px 0; padding: 10px;">
                <p><strong>💳 Accept Card Payments Directly:</strong> Enable Stripe to accept instant card payments during checkout. Card data never touches your server - it's processed securely by Stripe.</p>
                <p><strong>Get your API keys:</strong> <a href="https://dashboard.stripe.com/apikeys" target="_blank">Stripe Dashboard → Developers → API Keys</a></p>
            </div>
            <table class="form-table">
                <tr>
                    <th><label for="enable_stripe">Enable Stripe</label></th>
                    <td>
                        <label>
                            <input type="checkbox" id="enable_stripe" name="enable_stripe" value="1" <?php checked($enable_stripe, '1'); ?>>
                            Accept instant card payments at checkout
                        </label>
                    </td>
                </tr>
                <tr>
                    <th><label for="stripe_mode">Stripe Mode</label></th>
                    <td>
                        <select id="stripe_mode" name="stripe_mode">
                            <option value="test" <?php selected($stripe_mode, 'test'); ?>>Test Mode (use test cards)</option>
                            <option value="live" <?php selected($stripe_mode, 'live'); ?>>Live Mode (real payments)</option>
                        </select>
                        <p class="description">Start with Test Mode to try it out with fake cards before going live.</p>
                    </td>
                </tr>
                <tr>
                    <th colspan="2"><strong>Test Mode Keys</strong> (for testing with fake cards)</th>
                </tr>
                <tr>
                    <th><label for="stripe_test_publishable_key">Test Publishable Key</label></th>
                    <td>
                        <input type="text" id="stripe_test_publishable_key" name="stripe_test_publishable_key" value="<?php echo esc_attr($stripe_test_pub); ?>" class="large-text" placeholder="pk_test_...">
                        <p class="description">Starts with <code>pk_test_</code></p>
                    </td>
                </tr>
                <tr>
                    <th><label for="stripe_test_secret_key">Test Secret Key</label></th>
                    <td>
                        <input type="password" id="stripe_test_secret_key" name="stripe_test_secret_key" value="<?php echo esc_attr($stripe_test_secret); ?>" class="large-text" placeholder="sk_test_...">
                        <p class="description">Starts with <code>sk_test_</code> - Keep this secret!</p>
                    </td>
                </tr>
                <tr>
                    <th colspan="2"><strong>Live Mode Keys</strong> (for real payments - only use when ready!)</th>
                </tr>
                <tr>
                    <th><label for="stripe_live_publishable_key">Live Publishable Key</label></th>
                    <td>
                        <input type="text" id="stripe_live_publishable_key" name="stripe_live_publishable_key" value="<?php echo esc_attr($stripe_live_pub); ?>" class="large-text" placeholder="pk_live_...">
                        <p class="description">Starts with <code>pk_live_</code></p>
                    </td>
                </tr>
                <tr>
                    <th><label for="stripe_live_secret_key">Live Secret Key</label></th>
                    <td>
                        <input type="password" id="stripe_live_secret_key" name="stripe_live_secret_key" value="<?php echo esc_attr($stripe_live_secret); ?>" class="large-text" placeholder="sk_live_...">
                        <p class="description">Starts with <code>sk_live_</code> - Keep this secret!</p>
                    </td>
                </tr>
            </table>
            
            <h2>Additional Payment Instructions</h2>
            <table class="form-table">
                <tr>
                    <th><label for="payment_instructions">Custom Instructions</label></th>
                    <td>
                        <textarea id="payment_instructions" name="payment_instructions" rows="5" class="large-text"><?php echo esc_textarea($payment_instructions); ?></textarea>
                        <p class="description">Any additional payment instructions or information for customers.</p>
                    </td>
                </tr>
            </table>
            
            <p class="submit">
                <button type="submit" name="save_order_settings" class="button button-primary">Save Settings</button>
            </p>
        </form>
    </div>
    <?php
}

/**
 * Get Stripe API instance
 */
function get_stripe_instance() {
    $enable_stripe = get_option('order_enable_stripe', '0');
    if ($enable_stripe !== '1') {
        return null;
    }
    
    $mode = get_option('order_stripe_mode', 'test');
    if ($mode === 'live') {
        $secret_key = get_option('order_stripe_live_secret_key', '');
    } else {
        $secret_key = get_option('order_stripe_test_secret_key', '');
    }
    
    if (empty($secret_key)) {
        return null;
    }
    
    \Stripe\Stripe::setApiKey($secret_key);
    return true;
}

/**
 * Get Stripe publishable key
 */
function get_stripe_publishable_key() {
    $mode = get_option('order_stripe_mode', 'test');
    if ($mode === 'live') {
        return get_option('order_stripe_live_publishable_key', '');
    } else {
        return get_option('order_stripe_test_publishable_key', '');
    }
}

/**
 * AJAX: Create Stripe Payment Intent
 */
function ajax_create_stripe_payment_intent() {
    // Log for debugging
    error_log('Stripe Payment Intent Request Received');
    error_log('POST data: ' . print_r($_POST, true));
    
    check_ajax_referer('store_checkout', 'security');
    
    if (!get_stripe_instance()) {
        error_log('Stripe is not configured');
        wp_send_json_error(['message' => 'Stripe is not properly configured.']);
        return;
    }
    
    $total = floatval($_POST['total']);
    error_log('Total amount: ' . $total);
    
    if ($total <= 0) {
        error_log('Invalid total: ' . $total);
        wp_send_json_error(['message' => 'Invalid order total.']);
        return;
    }
    
    try {
        // Create payment intent (amount in pence for GBP)
        $amount_in_pence = intval($total * 100);
        error_log('Creating Stripe Payment Intent for £' . $total . ' (' . $amount_in_pence . ' pence)');
        
        $intent = \Stripe\PaymentIntent::create([
            'amount' => $amount_in_pence,
            'currency' => 'gbp',
            'automatic_payment_methods' => [
                'enabled' => true,
            ],
            'metadata' => [
                'integration_source' => 'andykemp-photography-theme'
            ]
        ]);
        
        error_log('Payment Intent created: ' . $intent->id);
        
        wp_send_json_success([
            'clientSecret' => $intent->client_secret,
            'paymentIntentId' => $intent->id
        ]);
    } catch (Exception $e) {
        error_log('Stripe error: ' . $e->getMessage());
        wp_send_json_error(['message' => $e->getMessage()]);
    }
}
add_action('wp_ajax_create_stripe_payment_intent', 'ajax_create_stripe_payment_intent');
add_action('wp_ajax_nopriv_create_stripe_payment_intent', 'ajax_create_stripe_payment_intent');

/**
 * AJAX: Confirm Stripe Payment and Create Order
 */
function ajax_confirm_stripe_payment() {
    check_ajax_referer('store_checkout', 'security');
    
    if (!get_stripe_instance()) {
        wp_send_json_error(['message' => 'Stripe is not properly configured.']);
        return;
    }
    
    $payment_intent_id = sanitize_text_field($_POST['payment_intent_id']);
    
    // Decode JSON order data
    $order_data_json = stripslashes($_POST['order_data']);
    $order_data = json_decode($order_data_json, true);
    
    if (!$order_data) {
        error_log('Failed to decode order data: ' . $order_data_json);
        wp_send_json_error(['message' => 'Invalid order data.']);
        return;
    }
    
    try {
        // Retrieve payment intent to verify it was paid
        // DO NOT call $intent->confirm() here! The frontend already confirms the payment.
        $intent = \Stripe\PaymentIntent::retrieve($payment_intent_id);
        
        if ($intent->status !== 'succeeded') {
            wp_send_json_error(['message' => 'Payment not completed. Status: ' . $intent->status]);
            return;
        }
        
        // Verify the amount matches
        $expected_total = floatval($order_data['totals']['total']) * 100;
        if ($intent->amount !== intval($expected_total)) {
            wp_send_json_error(['message' => 'Payment amount mismatch. Expected: £' . $order_data['totals']['total'] . ', Got: £' . ($intent->amount / 100)]);
            return;
        }
        
        // Create order in database
        global $wpdb;
        $table_name = $wpdb->prefix . 'photo_orders';
        
        // Generate order ID
        $order_id = 'AKP-' . date('Ymd') . '-' . substr(uniqid(), -5);
        
        error_log('Creating order in database: ' . $order_id);
        error_log('Order data: ' . print_r($order_data, true));
        
        $insert_data = [
            'order_id' => $order_id,
            'customer_name' => sanitize_text_field($order_data['customer']['name']),
            'customer_email' => sanitize_email($order_data['customer']['email']),
            'customer_phone' => sanitize_text_field($order_data['customer']['phone'] ?? ''),
            'total' => floatval($order_data['totals']['total']),
            'subtotal' => floatval($order_data['totals']['subtotal']),
            'postage' => floatval($order_data['totals']['postage']),
            'status' => 'processing', // Paid orders start as processing
            'payment_method' => 'stripe',
            'payment_reference' => $payment_intent_id,
            'order_data' => json_encode($order_data),
            'created_at' => current_time('mysql'),
            'updated_at' => current_time('mysql')
        ];
        
        error_log('Insert data: ' . print_r($insert_data, true));
        
        $result = $wpdb->insert($table_name, $insert_data);
        
        if ($result === false) {
            error_log('Database insert failed!');
            error_log('wpdb->last_error: ' . $wpdb->last_error);
            error_log('wpdb->last_query: ' . $wpdb->last_query);
            wp_send_json_error(['message' => 'Failed to create order: ' . $wpdb->last_error]);
            return;
        }
        
        error_log('Order created successfully with ID: ' . $wpdb->insert_id);
        
        // Send confirmation email with payment receipt
        $email_sent = send_stripe_order_confirmation($order_id, $order_data, $intent);
        error_log('Stripe customer email sent: ' . ($email_sent ? 'YES' : 'NO') . ' to ' . $order_data['customer']['email']);
        
        // Send digital downloads if order contains digital items
        $digital_sent = send_digital_downloads_if_applicable($order_id, $order_data);
        if ($digital_sent) {
            error_log('Digital downloads sent for order: ' . $order_id);
        }
        
        // Send admin notification
        $admin_sent = send_stripe_admin_notification($order_id, $order_data, $intent);
        error_log('Stripe admin email sent: ' . ($admin_sent ? 'YES' : 'NO'));
        
        wp_send_json_success([
            'order_id' => $order_id,
            'message' => 'Payment successful! Order created.'
        ]);
        
    } catch (Exception $e) {
        wp_send_json_error(['message' => $e->getMessage()]);
    }
}
add_action('wp_ajax_confirm_stripe_payment', 'ajax_confirm_stripe_payment');
add_action('wp_ajax_nopriv_confirm_stripe_payment', 'ajax_confirm_stripe_payment');

/**
 * Send order confirmation email for Stripe payments
 */
function send_stripe_order_confirmation($order_id, $order_data, $payment_intent) {
    $customer_email = $order_data['customer']['email'];
    $customer_name = $order_data['customer']['name'];
    
    $subject = '✅ Payment Confirmed - Order ' . $order_id;
    
    // Build email content
    $content = '<p style="font-size: 16px; line-height: 1.6;">Dear ' . esc_html($customer_name) . ',</p>';
    $content .= '<p style="font-size: 16px; line-height: 1.6;">Thank you for your order! Your payment has been processed successfully and your order is now being prepared.</p>';
    
    // Payment Confirmation Box
    $content .= '<div style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); border-radius: 12px; padding: 25px; margin: 30px 0; text-align: center; color: white;">';
    $content .= '<div style="font-size: 48px; margin-bottom: 10px;">✅</div>';
    $content .= '<h2 style="color: white; margin: 0 0 20px 0; font-size: 24px;">Payment Confirmed</h2>';
    $content .= '<div style="background: rgba(255,255,255,0.2); border-radius: 8px; padding: 20px; backdrop-filter: blur(10px);">';
    $content .= '<p style="margin: 8px 0; font-size: 18px;"><strong>Amount Paid:</strong> £' . number_format($order_data['totals']['total'], 2) . '</p>';
    $content .= '<p style="margin: 8px 0; font-size: 14px;"><strong>Payment Method:</strong> Card payment via Stripe</p>';
    $content .= '<p style="margin: 8px 0; font-size: 12px; opacity: 0.9;"><strong>Transaction ID:</strong><br><code style="background: rgba(0,0,0,0.2); padding: 5px 10px; border-radius: 4px; font-family: monospace;">' . esc_html($payment_intent->id) . '</code></p>';
    $content .= '<p style="margin: 8px 0; font-size: 14px;"><strong>Order Number:</strong> ' . esc_html($order_id) . '</p>';
    $content .= '</div>';
    $content .= '</div>';
    
    // Order details
    $content .= '<h3 style="color: #333; margin-top: 30px;">📸 Your Order</h3>';
    $content .= '<table style="width: 100%; border-collapse: collapse; margin: 20px 0; background: white;">';
    $content .= '<thead><tr style="background: #f5f5f5;"><th style="text-align: left; padding: 12px; border: 1px solid #ddd; font-weight: 600;">Photo</th><th style="text-align: left; padding: 12px; border: 1px solid #ddd; font-weight: 600;">Details</th><th style="text-align: right; padding: 12px; border: 1px solid #ddd; font-weight: 600;">Price</th></tr></thead>';
    $content .= '<tbody>';
    
    foreach ($order_data['items'] as $item) {
        $size_info = $item['printType'] === 'digital' ? 'Digital Download' : $item['printSize'];
        $framed = ($item['printType'] === 'print-framed') ? ' (Framed)' : '';
        
        $content .= '<tr>';
        $content .= '<td style="padding: 12px; border: 1px solid #ddd;">' . esc_html($item['title']) . '<br><small style="color: #666; font-size: 11px;">ID: ' . esc_html($item['uniqueName']) . '</small></td>';
        $content .= '<td style="padding: 12px; border: 1px solid #ddd;">' . esc_html($size_info . $framed) . '</td>';
        $content .= '<td style="text-align: right; padding: 12px; border: 1px solid #ddd; font-weight: 600;">£' . number_format($item['price'], 2) . '</td>';
        $content .= '</tr>';
    }
    
    $content .= '</tbody>';
    $content .= '<tfoot>';
    $content .= '<tr><td colspan="2" style="text-align: right; padding: 12px; border: 1px solid #ddd;">Subtotal:</td><td style="text-align: right; padding: 12px; border: 1px solid #ddd;">£' . number_format($order_data['totals']['subtotal'], 2) . '</td></tr>';
    $content .= '<tr><td colspan="2" style="text-align: right; padding: 12px; border: 1px solid #ddd;">Postage:</td><td style="text-align: right; padding: 12px; border: 1px solid #ddd;">£' . number_format($order_data['totals']['postage'], 2) . '</td></tr>';
    $content .= '<tr style="background: #f5f5f5;"><td colspan="2" style="text-align: right; padding: 12px; border: 1px solid #ddd; font-size: 16px;"><strong>Total Paid:</strong></td><td style="text-align: right; padding: 12px; border: 1px solid #ddd; font-size: 18px; color: #667eea;"><strong>£' . number_format($order_data['totals']['total'], 2) . '</strong></td></tr>';
    $content .= '</tfoot>';
    $content .= '</table>';
    
    // Delivery info (if physical items)
    $has_physical = false;
    foreach ($order_data['items'] as $item) {
        if ($item['printType'] !== 'digital') {
            $has_physical = true;
            break;
        }
    }
    
    if ($has_physical && !empty($order_data['customer']['address']['line1'])) {
        $content .= '<h3 style="color: #333; margin-top: 30px;">📦 Delivery Address</h3>';
        $content .= '<div style="background: #f9f9f9; padding: 15px; border-radius: 8px; border-left: 4px solid #667eea;">';
        $content .= '<p style="margin: 5px 0;">' . esc_html($order_data['customer']['address']['line1']) . '</p>';
        if (!empty($order_data['customer']['address']['line2'])) {
            $content .= '<p style="margin: 5px 0;">' . esc_html($order_data['customer']['address']['line2']) . '</p>';
        }
        $content .= '<p style="margin: 5px 0;">' . esc_html($order_data['customer']['address']['city']) . '</p>';
        $content .= '<p style="margin: 5px 0;">' . esc_html($order_data['customer']['address']['postcode']) . '</p>';
        $content .= '<p style="margin: 5px 0;">' . esc_html($order_data['customer']['address']['country']) . '</p>';
        $content .= '</div>';
    }
    
    $content .= '<div style="margin-top: 30px; padding: 20px; background: #f0f9ff; border-radius: 8px;">';
    $content .= '<p style="margin: 0; font-size: 15px;"><strong>✨ What\'s Next?</strong></p>';
    $content .= '<p style="margin: 10px 0 5px 0;">Your order is now being processed and we\'ll send you another email when it\'s dispatched.</p>';
    $content .= '<p style="margin: 5px 0;"><a href="' . home_url('/order-status') . '" style="color: #667eea; text-decoration: none; font-weight: 600;">Track Your Order Status →</a></p>';
    $content .= '</div>';
    
    // Use branded email helper
    $message = build_branded_email($subject, '🎉 Thank You For Your Order', $content, '💳');
    
    $headers = ['Content-Type: text/html; charset=UTF-8'];
    return wp_mail($customer_email, $subject, $message, $headers);
}

/**
 * Send admin notification for Stripe orders
 */
function send_stripe_admin_notification($order_id, $order_data, $payment_intent) {
    $admin_email = get_option('admin_email');
    $site_name = get_bloginfo('name');
    
    $subject = '💳 New Paid Order - ' . $order_id . ' - ' . $site_name;
    
    $content = '<h2 style="color: #28a745;">✅ Payment Received via Stripe</h2>';
    $content .= '<p><strong>A new order has been placed and PAID via Stripe.</strong></p>';
    
    // Payment details box
    $content .= '<div style="background: #d4edda; border-left: 4px solid #28a745; padding: 20px; margin: 20px 0;">';
    $content .= '<h3 style="margin-top: 0; color: #155724;">Payment Confirmed</h3>';
    $content .= '<p style="margin: 5px 0;"><strong>Amount:</strong> £' . number_format($order_data['totals']['total'], 2) . '</p>';
    $content .= '<p style="margin: 5px 0;"><strong>Payment Method:</strong> Stripe (Card Payment)</p>';
    $content .= '<p style="margin: 5px 0;"><strong>Transaction ID:</strong> <code>' . esc_html($payment_intent->id) . '</code></p>';
    $content .= '<p style="margin: 5px 0;"><strong>Order Date:</strong> ' . date('j F Y, g:i a') . '</p>';
    $content .= '<p style="margin: 5px 0;"><strong>Order Status:</strong> Processing (Paid)</p>';
    $content .= '</div>';
    
    // Customer details
    $content .= '<h3>👤 Customer Details</h3>';
    $content .= '<div style="background: #f8f9fa; padding: 15px; border-radius: 8px; margin-bottom: 20px;">';
    $content .= '<p style="margin: 5px 0;"><strong>Name:</strong> ' . esc_html($order_data['customer']['name']) . '</p>';
    $content .= '<p style="margin: 5px 0;"><strong>Email:</strong> <a href="mailto:' . esc_attr($order_data['customer']['email']) . '">' . esc_html($order_data['customer']['email']) . '</a></p>';
    if (!empty($order_data['customer']['phone'])) {
        $content .= '<p style="margin: 5px 0;"><strong>Phone:</strong> <a href="tel:' . esc_attr($order_data['customer']['phone']) . '">' . esc_html($order_data['customer']['phone']) . '</a></p>';
    }
    $content .= '</div>';
    
    // Check for digital items
    $has_digital = false;
    $has_physical = false;
    foreach ($order_data['items'] as $item) {
        if ($item['printType'] === 'digital') {
            $has_digital = true;
        } else {
            $has_physical = true;
        }
    }
    
    // Order items with Azure links
    $content .= '<h3>📸 Order Items</h3>';
    $azure_config = get_azure_storage_config();
    $azure_photos = get_option('azure_stored_photos', array());
    
    $content .= '<table style="width: 100%; border-collapse: collapse; margin: 20px 0; background: white;">';
    $content .= '<thead><tr style="background: #f5f5f5;">';
    $content .= '<th style="text-align: left; padding: 12px; border: 1px solid #ddd;">Photo</th>';
    $content .= '<th style="text-align: left; padding: 12px; border: 1px solid #ddd;">Type</th>';
    $content .= '<th style="text-align: right; padding: 12px; border: 1px solid #ddd;">Price</th>';
    $content .= '<th style="text-align: center; padding: 12px; border: 1px solid #ddd;">Download</th>';
    $content .= '</tr></thead><tbody>';
    
    foreach ($order_data['items'] as $item) {
        $size_info = $item['printType'] === 'digital' ? '💾 Digital Download' : $item['printSize'];
        $framed = ($item['printType'] === 'print-framed') ? ' 🖼️ (Framed)' : '';
        
        $content .= '<tr>';
        $content .= '<td style="padding: 12px; border: 1px solid #ddd;">';
        $content .= '<strong>' . esc_html($item['title']) . '</strong><br>';
        $content .= '<small style="color: #666;">ID: ' . esc_html($item['uniqueName']) . '</small>';
        $content .= '</td>';
        $content .= '<td style="padding: 12px; border: 1px solid #ddd;">' . esc_html($size_info . $framed) . '</td>';
        $content .= '<td style="text-align: right; padding: 12px; border: 1px solid #ddd; font-weight: 600;">£' . number_format($item['price'], 2) . '</td>';
        
        // Add Azure download link if available
        $content .= '<td style="text-align: center; padding: 12px; border: 1px solid #ddd;">';
        if (isset($azure_photos[$item['uniqueName']]) && !empty($azure_config['account_name']) && !empty($azure_config['account_key'])) {
            $download_url = generate_azure_sas_url(
                $azure_photos[$item['uniqueName']]['blob_name'],
                $azure_config['account_name'],
                $azure_config['account_key'],
                $azure_config['container_name'],
                'r',
                72 // 72 hour expiry for admin
            );
            $content .= '<a href="' . esc_url($download_url) . '" style="display: inline-block; padding: 8px 16px; background: #0073aa; color: white; text-decoration: none; border-radius: 4px; font-size: 12px;">📥 Download Original</a>';
        } else {
            $content .= '<span style="color: #999; font-size: 12px;">Not in Azure</span>';
        }
        $content .= '</td>';
        $content .= '</tr>';
    }
    
    $content .= '</tbody><tfoot>';
    $content .= '<tr style="background: #f5f5f5;"><td colspan="2" style="text-align: right; padding: 12px; border: 1px solid #ddd;"><strong>Total Paid:</strong></td>';
    $content .= '<td style="text-align: right; padding: 12px; border: 1px solid #ddd; font-size: 16px; color: #28a745;"><strong>£' . number_format($order_data['totals']['total'], 2) . '</strong></td>';
    $content .= '<td style="border: 1px solid #ddd;"></td></tr>';
    $content .= '</tfoot></table>';
    
    // Action required section
    if ($has_digital && $has_physical) {
        $content .= '<div style="background: #fff3cd; border-left: 4px solid #ffc107; padding: 15px; margin: 20px 0;">';
        $content .= '<h4 style="margin-top: 0; color: #856404;">⚠️ Mixed Order</h4>';
        $content .= '<p style="margin: 5px 0;">This order contains both <strong>digital downloads</strong> and <strong>physical prints</strong>.</p>';
        $content .= '<p style="margin: 5px 0;">✅ Digital files have been automatically emailed to the customer.</p>';
        $content .= '<p style="margin: 5px 0;">📦 Physical prints need to be prepared and shipped.</p>';
        $content .= '</div>';
    } elseif ($has_digital) {
        $content .= '<div style="background: #d1ecf1; border-left: 4px solid #0c5460; padding: 15px; margin: 20px 0;">';
        $content .= '<h4 style="margin-top: 0; color: #0c5460;">✅ Digital Order - Auto-Fulfilled</h4>';
        $content .= '<p style="margin: 5px 0;">All items are digital downloads. Files have been automatically emailed to the customer.</p>';
        $content .= '<p style="margin: 5px 0;">✅ No further action required.</p>';
        $content .= '</div>';
    } else {
        $content .= '<div style="background: #f8d7da; border-left: 4px solid #dc3545; padding: 15px; margin: 20px 0;">';
        $content .= '<h4 style="margin-top: 0; color: #721c24;">📦 Action Required</h4>';
        $content .= '<p style="margin: 5px 0;">This order contains physical prints that need to be prepared and shipped.</p>';
        $content .= '</div>';
    }
    
    // Delivery address if physical items
    if ($has_physical && !empty($order_data['customer']['address']['line1'])) {
        $content .= '<h3>📦 Shipping Address</h3>';
        $content .= '<div style="background: #f8f9fa; padding: 15px; border-radius: 8px; border-left: 4px solid #667eea; margin-bottom: 20px;">';
        $content .= '<p style="margin: 5px 0;">' . esc_html($order_data['customer']['address']['line1']) . '</p>';
        if (!empty($order_data['customer']['address']['line2'])) {
            $content .= '<p style="margin: 5px 0;">' . esc_html($order_data['customer']['address']['line2']) . '</p>';
        }
        $content .= '<p style="margin: 5px 0;">' . esc_html($order_data['customer']['address']['city']) . '</p>';
        $content .= '<p style="margin: 5px 0;"><strong>' . esc_html($order_data['customer']['address']['postcode']) . '</strong></p>';
        $content .= '<p style="margin: 5px 0;">' . esc_html($order_data['customer']['address']['country']) . '</p>';
        $content .= '</div>';
    }
    
    // View order link
    $content .= '<p style="text-align: center; margin-top: 30px;"><a href="' . admin_url('admin.php?page=photo-orders') . '" style="display: inline-block; padding: 12px 24px; background: #667eea; color: white; text-decoration: none; border-radius: 6px; font-weight: 600; font-size: 16px;">📋 View Order in Admin →</a></p>';
    
    $message = build_branded_email($subject, '💳 New Paid Order Received', $content, '✅');
    
    $headers = ['Content-Type: text/html; charset=UTF-8'];
    return wp_mail($admin_email, $subject, $message, $headers);
}

/**
 * Send digital downloads to customer if order contains digital items
 */
function send_digital_downloads_if_applicable($order_id, $order_data) {
    // Check if order has digital items
    $digital_items = array();
    foreach ($order_data['items'] as $item) {
        if ($item['printType'] === 'digital') {
            $digital_items[] = $item;
        }
    }
    
    if (empty($digital_items)) {
        return false; // No digital items in this order
    }
    
    // Get Azure configuration
    $azure_config = get_azure_storage_config();
    $azure_photos = get_option('azure_stored_photos', array());
    
    if (empty($azure_config['account_name']) || empty($azure_config['account_key'])) {
        error_log('Cannot send digital downloads: Azure not configured');
        return false;
    }
    
    $customer_email = $order_data['customer']['email'];
    $customer_name = $order_data['customer']['name'];
    
    $subject = '📥 Your Digital Downloads - Order ' . $order_id;
    
    $content = '<p style="font-size: 16px; line-height: 1.6;">Dear ' . esc_html($customer_name) . ',</p>';
    $content .= '<p style="font-size: 16px; line-height: 1.6;">Thank you for your order! Your digital downloads are ready.</p>';
    
    $content .= '<div style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); border-radius: 12px; padding: 25px; margin: 30px 0; text-align: center; color: white;">';
    $content .= '<div style="font-size: 48px; margin-bottom: 10px;">📥</div>';
    $content .= '<h2 style="color: white; margin: 0 0 10px 0; font-size: 24px;">Digital Downloads Ready</h2>';
    $content .= '<p style="color: rgba(255,255,255,0.9); margin: 0;">Click the download buttons below to get your high-resolution images</p>';
    $content .= '</div>';
    
    $content .= '<h3 style="color: #333; margin-top: 30px;">📸 Your Digital Files</h3>';
    
    // Build download table
    $content .= '<table style="width: 100%; border-collapse: collapse; margin: 20px 0; background: white;">';
    $content .= '<thead><tr style="background: #f5f5f5;">';
    $content .= '<th style="text-align: left; padding: 12px; border: 1px solid #ddd; font-weight: 600;">Photo</th>';
    $content .= '<th style="text-align: center; padding: 12px; border: 1px solid #ddd; font-weight: 600;">Download</th>';
    $content .= '</tr></thead><tbody>';
    
    $has_downloads = false;
    foreach ($digital_items as $item) {
        $content .= '<tr>';
        $content .= '<td style="padding: 15px; border: 1px solid #ddd;">';
        $content .= '<strong style="font-size: 15px;">' . esc_html($item['title']) . '</strong><br>';
        $content .= '<small style="color: #666;">ID: ' . esc_html($item['uniqueName']) . '</small>';
        $content .= '</td>';
        
        $content .= '<td style="text-align: center; padding: 15px; border: 1px solid #ddd;">';
        
        // Generate Azure SAS URL for download (7 day expiry for customer convenience)
        if (isset($azure_photos[$item['uniqueName']])) {
            $download_url = generate_azure_sas_url(
                $azure_photos[$item['uniqueName']]['blob_name'],
                $azure_config['account_name'],
                $azure_config['account_key'],
                $azure_config['container_name'],
                'r',
                168 // 7 days (168 hours)
            );
            
            $content .= '<a href="' . esc_url($download_url) . '" style="display: inline-block; padding: 12px 24px; background: #667eea; color: white; text-decoration: none; border-radius: 8px; font-weight: 600; font-size: 14px;">⬇️ Download High-Res</a>';
            $has_downloads = true;
        } else {
            $content .= '<span style="color: #dc3545; font-size: 13px;">⚠️ File not available yet</span>';
        }
        
        $content .= '</td>';
        $content .= '</tr>';
    }
    
    $content .= '</tbody></table>';
    
    // Important notes
    $content .= '<div style="background: #fff3cd; border-left: 4px solid #ffc107; padding: 20px; margin: 30px 0; border-radius: 4px;">';
    $content .= '<h4 style="margin-top: 0; color: #856404;">📌 Important Information</h4>';
    $content .= '<ul style="margin: 10px 0; padding-left: 20px; color: #856404;">';
    $content .= '<li style="margin: 8px 0;">Download links are valid for <strong>7 days</strong></li>';
    $content .= '<li style="margin: 8px 0;">Files are high-resolution and may be large - use a stable internet connection</li>';
    $content .= '<li style="margin: 8px 0;">Right-click the download button and select "Save link as..." if direct download doesn\'t work</li>';
    $content .= '<li style="margin: 8px 0;">Please download and save your files promptly</li>';
    $content .= '</ul>';
    $content .= '</div>';
    
    $content .= '<div style="background: #d1ecf1; border-left: 4px solid #0c5460; padding: 20px; margin: 30px 0; border-radius: 4px;">';
    $content .= '<h4 style="margin-top: 0; color: #0c5460;">💡 Need Help?</h4>';
    $content .= '<p style="margin: 5px 0; color: #0c5460;">If you have any trouble downloading your files, please reply to this email and we\'ll be happy to assist you.</p>';
    $content .= '</div>';
    
    $content .= '<p style="text-align: center; margin-top: 30px;"><a href="' . home_url('/order-status') . '" style="display: inline-block; padding: 12px 24px; background: #28a745; color: white; text-decoration: none; border-radius: 8px; font-weight: 600;">📦 View Order Status</a></p>';
    
    if (!$has_downloads) {
        error_log('No Azure downloads available for digital order: ' . $order_id);
        return false;
    }
    
    $message = build_branded_email($subject, '📥 Your Digital Downloads Are Ready', $content, '💾');
    
    $headers = ['Content-Type: text/html; charset=UTF-8'];
    $result = wp_mail($customer_email, $subject, $message, $headers);
    
    if ($result) {
        error_log('Digital downloads email sent successfully to: ' . $customer_email);
    } else {
        error_log('Failed to send digital downloads email to: ' . $customer_email);
    }
    
    return $result;
}

/**
 * Render order email settings page
 */
function render_order_email_settings_page() {
    // Handle email settings update
    if (isset($_POST['update_email_settings']) && check_admin_referer('email_settings_update', 'email_settings_nonce')) {
        $email_from_name = sanitize_text_field($_POST['email_from_name']);
        $email_from_address = sanitize_email($_POST['email_from_address']);
        $order_confirmation_message = sanitize_textarea_field($_POST['order_confirmation_message']);
        
        update_option('store_email_from_name', $email_from_name);
        update_option('store_email_from_address', $email_from_address);
        update_option('store_order_confirmation_message', $order_confirmation_message);
        
        echo '<div class="notice notice-success"><p>Email settings updated successfully!</p></div>';
    }
    
    // Get current settings
    $email_from_name = get_option('store_email_from_name', get_bloginfo('name'));
    $email_from_address = get_option('store_email_from_address', get_option('admin_email'));
    $order_confirmation_message = wp_unslash(get_option('store_order_confirmation_message', 'Thank you for your order! I\'m delighted that you\'ve chosen one of my photographs.'));
    
    ?>
    <div class="wrap">
        <h1>Email Management</h1>
        <p>Configure email settings for order notifications. All emails use the site branding (logo, name, and tagline) from your site's Customizer settings.</p>
        
        <div style="background: white; padding: 20px; border: 1px solid #ddd; margin-top: 20px;">
            <h2>Email Sender Settings</h2>
            <form method="post">
                <?php wp_nonce_field('email_settings_update', 'email_settings_nonce'); ?>
                
                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="email_from_name">Email From Name</label>
                        </th>
                        <td>
                            <input type="text" id="email_from_name" name="email_from_name" value="<?php echo esc_attr($email_from_name); ?>" class="regular-text" />
                            <p class="description">Name that appears as sender in order emails (e.g., "Andy Kemp Photography")</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="email_from_address">Email From Address</label>
                        </th>
                        <td>
                            <input type="email" id="email_from_address" name="email_from_address" value="<?php echo esc_attr($email_from_address); ?>" class="regular-text" />
                            <p class="description">Email address that appears as sender (e.g., "orders@andykemp.photography")</p>
                        </td>
                    </tr>
                </table>
                
                <h3 style="margin-top: 30px; border-bottom: 1px solid #ddd; padding-bottom: 10px;">Order Confirmation Message</h3>
                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="order_confirmation_message">Opening Message</label>
                        </th>
                        <td>
                            <textarea id="order_confirmation_message" name="order_confirmation_message" rows="3" class="large-text"><?php echo esc_textarea($order_confirmation_message); ?></textarea>
                            <p class="description">The greeting message in order confirmation emails. This appears after "Dear [Customer Name]," and before the order details.</p>
                        </td>
                    </tr>
                </table>
                
                <p class="submit">
                    <input type="submit" name="update_email_settings" class="button-primary" value="Save Email Settings" />
                </p>
            </form>
        </div>
        
        <div style="background: #f0f6fc; padding: 20px; border-left: 4px solid #0073aa; margin-top: 20px;">
            <h3 style="margin-top: 0;">Email Branding</h3>
            <p>All emails automatically use your site's branding:</p>
            <ul style="list-style: disc; padding-left: 20px;">
                <li><strong>Site Logo:</strong> Set in Appearance → Customize → Site Identity</li>
                <li><strong>Site Name:</strong> <?php echo esc_html(get_bloginfo('name')); ?></li>
                <li><strong>Tagline:</strong> <?php echo esc_html(get_theme_mod('custom_tagline', get_bloginfo('description'))); ?></li>
            </ul>
            <p><a href="<?php echo admin_url('customize.php'); ?>" class="button">Customize Site Branding</a></p>
        </div>
        
        <div style="background: white; padding: 20px; border: 1px solid #ddd; margin-top: 20px;">
            <h3>Email Types</h3>
            <p>The following emails are automatically sent to customers:</p>
            <table class="widefat" style="margin-top: 15px;">
                <thead>
                    <tr>
                        <th style="padding: 10px;"><strong>Email Type</strong></th>
                        <th style="padding: 10px;"><strong>When Sent</strong></th>
                        <th style="padding: 10px;"><strong>Includes</strong></th>
                    </tr>
                </thead>
                <tbody>
                    <tr style="background: #f9f9f9;">
                        <td style="padding: 10px;"><strong>Order Confirmation</strong></td>
                        <td style="padding: 10px;">Immediately after order is placed</td>
                        <td style="padding: 10px;">Order details, payment instructions, items ordered</td>
                    </tr>
                    <tr>
                        <td style="padding: 10px;"><strong>Order Processing Update</strong></td>
                        <td style="padding: 10px;">When order status changes to "Processing"</td>
                        <td style="padding: 10px;">Status update notification</td>
                    </tr>
                    <tr style="background: #f9f9f9;">
                        <td style="padding: 10px;"><strong>Order Dispatched</strong></td>
                        <td style="padding: 10px;">When order is marked as dispatched</td>
                        <td style="padding: 10px;">Courier name, tracking number, tracking link button</td>
                    </tr>
                    <tr>
                        <td style="padding: 10px;"><strong>Order Delivered</strong></td>
                        <td style="padding: 10px;">When order is marked as delivered</td>
                        <td style="padding: 10px;">Delivery confirmation notification</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
    <?php
}

/**
 * Helper function to build branded email HTML with site branding
 * This applies the same branding used in order confirmation emails
 */
function build_branded_email($subject, $heading, $content, $emoji = '✨') {
    $site_name = get_bloginfo('name');
    $site_tagline = get_theme_mod('custom_tagline', get_bloginfo('description'));
    $site_url = home_url();
    
    // Get logo
    $logo_id = get_theme_mod('custom_logo');
    $logo_url = '';
    if ($logo_id) {
        $logo_url = wp_get_attachment_image_url($logo_id, 'full');
    }
    
    // Get hero background image (same as order confirmation)
    $hero_image = get_theme_mod('hero_background_image');
    if (!$hero_image && has_custom_header()) {
        $hero_image = get_header_image();
    } elseif (!$hero_image) {
        $hero_image = get_template_directory_uri() . '/assets/images/hero-bg.jpg';
    }
    
    // Get social media links
    $social_links = andykemp_photography_get_social_links();
    $social_html = '';
    if (!empty($social_links)) {
        $social_html = '<div style="margin-top: 15px; text-align: center;">';
        foreach ($social_links as $platform => $data) {
            $social_html .= '<a href="' . esc_url($data['url']) . '" style="display: inline-block; margin: 0 8px; width: 40px; height: 40px; background: rgba(255,255,255,0.15); backdrop-filter: blur(10px); border: 1px solid rgba(255,255,255,0.2); border-radius: 50%; text-align: center; line-height: 40px; color: #fff; text-decoration: none; font-size: 18px;">';
            $social_html .= '<i class="' . esc_attr($data['icon']) . '"></i>';
            $social_html .= '</a>';
        }
        $social_html .= '</div>';
    }
    
    // Split site title into two lines (same as order confirmation)
    $site_title_html = '';
    $parts = explode(' ', trim($site_name));
    if (count($parts) >= 3) {
        $last_word = array_pop($parts);
        $first_part = implode(' ', $parts);
        $site_title_html = '<div style="line-height: 1.1; margin: 10px 0;">';
        $site_title_html .= '<div style="font-size: 36px; font-weight: 300; letter-spacing: 3px; color: #fff;">' . esc_html($first_part) . '</div>';
        $site_title_html .= '<div style="font-size: 36px; font-weight: 300; letter-spacing: 3px; color: #fff;">' . esc_html($last_word) . '</div>';
        $site_title_html .= '</div>';
    } elseif (count($parts) == 2) {
        $site_title_html = '<div style="line-height: 1.1; margin: 10px 0;">';
        $site_title_html .= '<div style="font-size: 36px; font-weight: 300; letter-spacing: 3px; color: #fff;">' . esc_html($parts[0]) . '</div>';
        $site_title_html .= '<div style="font-size: 36px; font-weight: 300; letter-spacing: 3px; color: #fff;">' . esc_html($parts[1]) . '</div>';
        $site_title_html .= '</div>';
    } else {
        $site_title_html = '<div style="font-size: 36px; font-weight: 300; letter-spacing: 3px; line-height: 1.1; margin: 10px 0; color: #fff;">' . esc_html($site_name) . '</div>';
    }
    
    // Build email HTML
    $message = '<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light dark">
    <meta name="supported-color-schemes" content="light dark">
    <style>
        :root {
            color-scheme: light dark;
            supported-color-schemes: light dark;
        }
        body { 
            margin: 0; 
            padding: 0; 
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            background-color: #f4f4f4;
        }
        .email-container {
            max-width: 600px;
            margin: 0 auto;
            background: #ffffff;
        }
        .header {
            background-image: url(' . esc_url($hero_image) . ');
            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
            position: relative;
            padding: 60px 20px;
            text-align: center;
            color: #ffffff;
        }
        .header::before {
            content: "";
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.5);
            z-index: 1;
        }
        .site-branding {
            position: relative;
            z-index: 2;
            display: inline-block;
            text-align: center;
        }
        .logo {
            width: 120px;
            height: 120px;
            margin: 0 auto 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 3px solid rgba(255,255,255,0.3);
            border-radius: 50%;
            background: rgba(0,0,0,0.5);
            padding: 0;
            overflow: hidden;
        }
        .logo img {
            width: 80px;
            height: 80px;
            object-fit: contain;
            display: block;
        }
        .site-title {
            color: #ffffff;
            margin: 10px 0;
            font-size: 36px;
            font-weight: 300;
            letter-spacing: 3px;
            line-height: 1.1;
            text-shadow: 0 2px 10px rgba(0,0,0,0.7);
        }
        .site-tagline {
            color: #ffffff;
            font-size: 14px;
            font-weight: 300;
            letter-spacing: 2px;
            text-transform: uppercase;
            margin: 5px 0 15px;
            text-shadow: 0 2px 8px rgba(0,0,0,0.6);
        }
        .content {
            padding: 40px 30px;
            color: #333333;
            line-height: 1.6;
        }
        .content h2 {
            color: #000000;
            margin-top: 0;
        }
        .footer {
            background: #333;
            color: #ffffff;
            padding: 30px;
            text-align: center;
            font-size: 14px;
        }
        .footer a {
            color: #667eea;
            text-decoration: none;
        }
    </style>
</head>
<body>
    <div class="email-container">
        <div class="header">
            <div class="site-branding">';
    
    if ($logo_url) {
        $message .= '<div class="logo"><img src="' . esc_url($logo_url) . '" alt="' . esc_attr($site_name) . '"></div>';
    }
    
    $message .= $site_title_html;
    
    if ($site_tagline) {
        $message .= '<p class="site-tagline">' . esc_html($site_tagline) . '</p>';
    }
    
    // Add social media links if available
    if ($social_html) {
        $message .= $social_html;
    }
    
    $message .= '
            </div>
        </div>
        <div style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); background-color: #667eea; color: white; padding: 20px; text-align: center; font-size: 24px; font-weight: 600;">
            ' . esc_html($emoji) . ' ' . esc_html($heading) . '
        </div>
        <div class="content">
            ' . $content . '
        </div>
        <div class="footer">
            <p style="margin: 0 0 10px 0;"><strong>Thank you for your order!</strong></p>
            <p style="margin: 0; font-size: 13px; color: #999;">
                If you have any questions, please don\'t hesitate to contact us.
            </p>
            <p style="margin: 15px 0 0 0;">
                <a href="' . esc_url($site_url) . '" style="color: #667eea;">' . esc_html($site_name) . '</a>
            </p>
        </div>
    </div>
</body>
</html>';
    
    return $message;
}
// Privacy Policy Admin Menu
add_action('admin_menu', 'privacy_policy_admin_menu');
function privacy_policy_admin_menu() {
    add_menu_page('Privacy Policy', 'Privacy Policy', 'manage_options', 'privacy-policy-settings', 'render_privacy_policy_admin_page', 'dashicons-shield', 32);
}

// Privacy Policy Admin Page
function render_privacy_policy_admin_page() {
    if (isset($_POST['update_privacy_policy']) && wp_verify_nonce($_POST['privacy_policy_nonce'], 'privacy_policy_update')) {
        $use_template = isset($_POST['privacy_policy_use_template']) ? 1 : 0;
        $custom_content = wp_kses_post($_POST['privacy_policy_custom_content']);
        update_option('privacy_policy_use_template', $use_template);
        update_option('privacy_policy_custom_content', $custom_content);
        echo '<div class="notice notice-success"><p>Privacy Policy updated!</p></div>';
    }
    $use_template = get_option('privacy_policy_use_template', 1);
    $custom_content = get_option('privacy_policy_custom_content', '');
    ?>
    <div class="wrap">
        <h1>Privacy Policy Settings</h1>
        <form method="post">
            <?php wp_nonce_field('privacy_policy_update', 'privacy_policy_nonce'); ?>
            <table class="form-table">
                <tr>
                    <th scope="row">Content Source</th>
                    <td>
                        <label>
                            <input type="checkbox" name="privacy_policy_use_template" value="1" <?php checked($use_template, 1); ?> />
                            Use default template
                        </label>
                        <p class="description">Uncheck to use custom content below</p>
                    </td>
                </tr>
            </table>
            <h3>Custom Content</h3>
            <?php wp_editor($custom_content, 'privacy_policy_custom_content', array('textarea_rows' => 15)); ?>
            <p class="description">This content will only be used if "Use default template" is unchecked</p>
            <p class="submit"><input type="submit" name="update_privacy_policy" class="button-primary" value="Save Privacy Policy" /></p>
        </form>
    </div>
    <?php
}

// Terms & Conditions Admin Menu
add_action('admin_menu', 'terms_conditions_admin_menu');
function terms_conditions_admin_menu() {
    add_menu_page('Terms & Conditions', 'Terms & Conditions', 'manage_options', 'terms-conditions-settings', 'render_terms_conditions_admin_page', 'dashicons-media-text', 33);
}

// Terms & Conditions Admin Page
function render_terms_conditions_admin_page() {
    if (isset($_POST['update_terms_conditions']) && wp_verify_nonce($_POST['terms_conditions_nonce'], 'terms_conditions_update')) {
        $use_template = isset($_POST['terms_conditions_use_template']) ? 1 : 0;
        $custom_content = wp_kses_post($_POST['terms_conditions_custom_content']);
        update_option('terms_conditions_use_template', $use_template);
        update_option('terms_conditions_custom_content', $custom_content);
        echo '<div class="notice notice-success"><p>Terms & Conditions updated!</p></div>';
    }
    $use_template = get_option('terms_conditions_use_template', 1);
    $custom_content = get_option('terms_conditions_custom_content', '');
    ?>
    <div class="wrap">
        <h1>Terms & Conditions Settings</h1>
        <form method="post">
            <?php wp_nonce_field('terms_conditions_update', 'terms_conditions_nonce'); ?>
            <table class="form-table">
                <tr>
                    <th scope="row">Content Source</th>
                    <td>
                        <label>
                            <input type="checkbox" name="terms_conditions_use_template" value="1" <?php checked($use_template, 1); ?> />
                            Use default template
                        </label>
                        <p class="description">Uncheck to use custom content below</p>
                    </td>
                </tr>
            </table>
            <h3>Custom Content</h3>
            <?php wp_editor($custom_content, 'terms_conditions_custom_content', array('textarea_rows' => 15)); ?>
            <p class="description">This content will only be used if "Use default template" is unchecked</p>
            <p class="submit"><input type="submit" name="update_terms_conditions" class="button-primary" value="Save Terms & Conditions" /></p>
        </form>
    </div>
    <?php
}

// Get Privacy Policy Content (for page templates)
function get_privacy_policy_content() {
    $use_template = get_option('privacy_policy_use_template', 1);
    
    if ($use_template) {
        $site_name = get_bloginfo('name');
        $site_url = get_bloginfo('url');
        $contact_email = get_option('admin_email');
        
        return '<h2>Introduction</h2>
<p>Welcome to ' . esc_html($site_name) . '. We are committed to protecting your privacy and ensuring that your personal information is handled in a safe and responsible manner.</p>

<h2>Information We Collect</h2>
<h3>Personal Information</h3>
<p>When you make a purchase or interact with our website, we may collect:</p>
<ul>
    <li>Name and contact details (email address, phone number)</li>
    <li>Billing and delivery addresses</li>
    <li>Payment information (processed securely through our payment provider)</li>
    <li>Order history and preferences</li>
</ul>

<h3>Automatically Collected Information</h3>
<p>We automatically collect certain information when you visit our website:</p>
<ul>
    <li>IP address and device information</li>
    <li>Browser type and version</li>
    <li>Pages visited and time spent on our site</li>
    <li>Referring website addresses</li>
</ul>

<h2>How We Use Your Information</h2>
<p>We use your personal information to:</p>
<ul>
    <li>Process and fulfill your orders</li>
    <li>Communicate with you about your purchases</li>
    <li>Improve our website and services</li>
    <li>Send promotional emails (with your consent)</li>
    <li>Comply with legal obligations</li>
</ul>

<h2>Cookies</h2>
<p>Our website uses cookies to enhance your browsing experience. Cookies are small text files stored on your device. We use:</p>
<ul>
    <li><strong>Essential cookies:</strong> Required for the website to function properly</li>
    <li><strong>Analytics cookies:</strong> Help us understand how visitors use our site</li>
    <li><strong>Preference cookies:</strong> Remember your settings and preferences</li>
</ul>
<p>You can manage cookie preferences through your browser settings.</p>

<h2>Data Security</h2>
<p>We implement appropriate technical and organizational measures to protect your personal information against unauthorized access, alteration, disclosure, or destruction.</p>

<h2>Third-Party Services</h2>
<p>We may use third-party services for:</p>
<ul>
    <li>Payment processing</li>
    <li>Analytics (Google Analytics)</li>
    <li>Email communications</li>
    <li>Cloud storage (Microsoft Azure)</li>
</ul>
<p>These services have their own privacy policies and handle data according to their terms.</p>

<h2>Your Rights</h2>
<p>Under data protection laws, you have the right to:</p>
<ul>
    <li>Access your personal information</li>
    <li>Correct inaccurate data</li>
    <li>Request deletion of your data</li>
    <li>Object to processing of your data</li>
    <li>Withdraw consent at any time</li>
</ul>

<h2>Data Retention</h2>
<p>We retain your personal information only for as long as necessary to fulfill the purposes outlined in this policy or as required by law.</p>

<h2>Children\'s Privacy</h2>
<p>Our website is not intended for children under 13 years of age. We do not knowingly collect personal information from children.</p>

<h2>Changes to This Policy</h2>
<p>We may update this privacy policy from time to time. We will notify you of any significant changes by posting the new policy on this page.</p>

<h2>Contact Us</h2>
<p>If you have any questions about this privacy policy or our data practices, please contact us at:</p>
<p><strong>Email:</strong> <a href="mailto:' . esc_attr($contact_email) . '">' . esc_html($contact_email) . '</a><br>
<strong>Website:</strong> <a href="' . esc_url($site_url) . '">' . esc_html($site_url) . '</a></p>';
    } else {
        return get_option('privacy_policy_custom_content', '');
    }
}

// Get Terms & Conditions Content (for page templates)
function get_terms_conditions_content() {
    $use_template = get_option('terms_conditions_use_template', 1);
    
    if ($use_template) {
        $site_name = get_bloginfo('name');
        $site_url = get_bloginfo('url');
        $contact_email = get_option('admin_email');
        
        return '<h2>1. Acceptance of Terms</h2>
<p>By accessing and using ' . esc_html($site_name) . ', you accept and agree to be bound by these Terms and Conditions. If you do not agree to these terms, please do not use our website or services.</p>

<h2>2. Use of Website</h2>
<h3>2.1 Permitted Use</h3>
<p>You may use our website for lawful purposes only. You must not:</p>
<ul>
    <li>Use the website in any way that breaches applicable laws or regulations</li>
    <li>Attempt to gain unauthorized access to our systems</li>
    <li>Transmit any malicious code or harmful data</li>
    <li>Collect or harvest information from the website using automated means</li>
</ul>

<h3>2.2 Account Security</h3>
<p>If you create an account, you are responsible for maintaining the confidentiality of your login credentials and for all activities under your account.</p>

<h2>3. Intellectual Property</h2>
<p>All content on this website, including but not limited to photographs, text, graphics, logos, and software, is the property of ' . esc_html($site_name) . ' or its licensors and is protected by copyright and other intellectual property laws.</p>

<h3>3.1 Photography Copyright</h3>
<p>All photographs displayed on this website are original works and remain the exclusive property of ' . esc_html($site_name) . '. Unauthorized use, reproduction, or distribution is prohibited.</p>

<h2>4. Product Sales and Orders</h2>
<h3>4.1 Product Information</h3>
<p>We strive to display photographs and products as accurately as possible. However, colors and details may vary due to monitor settings and printing processes.</p>

<h3>4.2 Pricing</h3>
<p>All prices are displayed in GBP (£) and include VAT where applicable. We reserve the right to change prices at any time without notice.</p>

<h3>4.3 Order Acceptance</h3>
<p>Your order constitutes an offer to purchase. We reserve the right to accept or decline any order at our discretion.</p>

<h2>5. Payment</h2>
<p>Payment must be made at the time of ordering. We accept major credit cards and other payment methods as displayed during checkout. All transactions are processed securely.</p>

<h2>6. Shipping and Delivery</h2>
<h3>6.1 Shipping Times</h3>
<p>We aim to dispatch orders within 5-7 business days. Delivery times vary depending on your location and chosen shipping method.</p>

<h3>6.2 Shipping Costs</h3>
<p>Shipping costs are calculated at checkout based on your location and order value. Free delivery may be available for orders over certain amounts.</p>

<h3>6.3 Risk of Loss</h3>
<p>All items purchased are the responsibility of the purchaser once delivered. We are not responsible for lost, stolen, or damaged packages after delivery confirmation.</p>

<h2>7. Returns and Refunds</h2>
<h3>7.1 Return Policy</h3>
<p>You may return items within 30 days of receipt for a full refund, provided they are in their original condition and packaging.</p>

<h3>7.2 Damaged Items</h3>
<p>If you receive a damaged item, please contact us within 7 days of delivery with photographic evidence.</p>

<h3>7.3 Custom Orders</h3>
<p>Custom or commissioned work may not be eligible for return or refund.</p>

<h2>8. Limitation of Liability</h2>
<p>To the fullest extent permitted by law, ' . esc_html($site_name) . ' shall not be liable for any indirect, incidental, special, consequential, or punitive damages arising from your use of the website or products.</p>

<h2>9. Indemnification</h2>
<p>You agree to indemnify and hold harmless ' . esc_html($site_name) . ' from any claims, damages, or expenses arising from your breach of these terms or misuse of our website.</p>

<h2>10. Privacy</h2>
<p>Your use of our website is also governed by our Privacy Policy. Please review our Privacy Policy to understand how we collect and use your information.</p>

<h2>11. Changes to Terms</h2>
<p>We reserve the right to modify these Terms and Conditions at any time. Changes will be effective immediately upon posting to the website. Your continued use constitutes acceptance of the modified terms.</p>

<h2>12. Governing Law</h2>
<p>These Terms and Conditions are governed by and construed in accordance with the laws of England and Wales.</p>

<h2>13. Contact Information</h2>
<p>For questions about these Terms and Conditions, please contact us at:</p>
<p><strong>Email:</strong> <a href="mailto:' . esc_attr($contact_email) . '">' . esc_html($contact_email) . '</a><br>
<strong>Website:</strong> <a href="' . esc_url($site_url) . '">' . esc_html($site_url) . '</a></p>';
    } else {
        return get_option('terms_conditions_custom_content', '');
    }
}

// Social Media Admin Menu
add_action('admin_menu', 'social_media_admin_menu');
function social_media_admin_menu() {
    add_menu_page('Social Media', 'Social Media', 'manage_options', 'social-media-settings', 'render_social_media_admin_page', 'dashicons-share', 34);
}

// Social Media Admin Page
function render_social_media_admin_page() {
    if (isset($_POST['update_social_media']) && wp_verify_nonce($_POST['social_media_nonce'], 'social_media_update')) {
        $social_networks = array(
            'instagram' => 'Instagram',
            'flickr' => 'Flickr',
            'youtube' => 'YouTube',
            'facebook' => 'Facebook',
            'twitter' => 'Twitter/X',
            'linkedin' => 'LinkedIn',
            'pinterest' => 'Pinterest',
            'behance' => 'Behance',
            'vimeo' => 'Vimeo'
        );
        
        foreach ($social_networks as $network => $label) {
            $url = isset($_POST['social_' . $network]) ? esc_url_raw($_POST['social_' . $network]) : '';
            set_theme_mod('social_' . $network, $url);
        }
        
        echo '<div class="notice notice-success"><p>Social Media links updated!</p></div>';
    }
    
    $social_networks = array(
        'instagram' => 'Instagram',
        'flickr' => 'Flickr',
        'youtube' => 'YouTube',
        'facebook' => 'Facebook',
        'twitter' => 'Twitter/X',
        'linkedin' => 'LinkedIn',
        'pinterest' => 'Pinterest',
        'behance' => 'Behance',
        'vimeo' => 'Vimeo'
    );
    ?>
    <div class="wrap">
        <h1>Social Media Settings</h1>
        <p>Enter your social media profile URLs below. Leave blank to hide any social network.</p>
        <form method="post">
            <?php wp_nonce_field('social_media_update', 'social_media_nonce'); ?>
            <table class="form-table">
                <?php foreach ($social_networks as $network => $label): ?>
                <tr>
                    <th scope="row"><label for="social_<?php echo esc_attr($network); ?>"><?php echo esc_html($label); ?></label></th>
                    <td>
                        <input type="url" 
                               id="social_<?php echo esc_attr($network); ?>" 
                               name="social_<?php echo esc_attr($network); ?>" 
                               value="<?php echo esc_url(get_theme_mod('social_' . $network, '')); ?>" 
                               class="regular-text" 
                               placeholder="https://" />
                    </td>
                </tr>
                <?php endforeach; ?>
            </table>
            <p class="submit"><input type="submit" name="update_social_media" class="button-primary" value="Save Social Media Links" /></p>
        </form>
    </div>
    <?php
}

// About Page Admin Menu
add_action('admin_menu', 'about_page_admin_menu');
function about_page_admin_menu() {
    add_menu_page('About Page', 'About Page', 'manage_options', 'about-page-settings', 'render_about_page_admin_page', 'dashicons-id', 35);
}

// About Page Admin Page
function render_about_page_admin_page() {
    if (isset($_POST['update_about_page']) && wp_verify_nonce($_POST['about_page_nonce'], 'about_page_update')) {
        // Profile image
        if (isset($_POST['about_profile_image'])) {
            set_theme_mod('about_profile_image', absint($_POST['about_profile_image']));
        }
        
        // About title
        if (isset($_POST['about_title'])) {
            set_theme_mod('about_title', sanitize_text_field($_POST['about_title']));
        }
        
        // About content
        if (isset($_POST['about_content'])) {
            set_theme_mod('about_content', wp_kses_post($_POST['about_content']));
        }
        
        // About excerpt
        if (isset($_POST['about_excerpt'])) {
            set_theme_mod('about_excerpt', sanitize_textarea_field($_POST['about_excerpt']));
        }
        
        echo '<div class="notice notice-success"><p>About Page settings updated!</p></div>';
    }
    
    $profile_image = get_theme_mod('about_profile_image', '');
    $about_title = get_theme_mod('about_title', 'About Andy Kemp');
    $about_content = get_theme_mod('about_content', '');
    $about_excerpt = get_theme_mod('about_excerpt', '');
    ?>
    <div class="wrap">
        <h1>About Page Settings</h1>
        <form method="post">
            <?php wp_nonce_field('about_page_update', 'about_page_nonce'); ?>
            <table class="form-table">
                <tr>
                    <th scope="row"><label for="about_profile_image">Profile Image</label></th>
                    <td>
                        <input type="hidden" id="about_profile_image" name="about_profile_image" value="<?php echo esc_attr($profile_image); ?>" />
                        <div class="profile-image-preview">
                            <?php if ($profile_image): 
                                $image_url = wp_get_attachment_url($profile_image);
                            ?>
                                <img src="<?php echo esc_url($image_url); ?>" style="max-width: 200px; height: auto; display: block; margin-bottom: 10px;" />
                            <?php endif; ?>
                        </div>
                        <button type="button" class="button" id="upload_profile_image_button">Select Image</button>
                        <?php if ($profile_image): ?>
                            <button type="button" class="button" id="remove_profile_image_button">Remove Image</button>
                        <?php endif; ?>
                        <p class="description">Upload or select a profile image from the media library.</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="about_title">About Page Title</label></th>
                    <td>
                        <input type="text" 
                               id="about_title" 
                               name="about_title" 
                               value="<?php echo esc_attr($about_title); ?>" 
                               class="regular-text" />
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="about_excerpt">About Excerpt</label></th>
                    <td>
                        <textarea id="about_excerpt" 
                                  name="about_excerpt" 
                                  rows="4" 
                                  class="large-text"><?php echo esc_textarea($about_excerpt); ?></textarea>
                        <p class="description">Short excerpt used in homepage about block and other summaries.</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="about_content">About Content</label></th>
                    <td>
                        <?php 
                        wp_editor($about_content, 'about_content', array(
                            'textarea_rows' => 15,
                            'media_buttons' => true,
                            'teeny' => false
                        )); 
                        ?>
                        <p class="description">Main content for the about page. HTML is allowed.</p>
                    </td>
                </tr>
            </table>
            <p class="submit"><input type="submit" name="update_about_page" class="button-primary" value="Save About Page Settings" /></p>
        </form>
    </div>
    
    <script>
    jQuery(document).ready(function($){
        var mediaUploader;
        
        $('#upload_profile_image_button').click(function(e) {
            e.preventDefault();
            
            if (mediaUploader) {
                mediaUploader.open();
                return;
            }
            
            mediaUploader = wp.media({
                title: 'Select Profile Image',
                button: {
                    text: 'Use this image'
                },
                multiple: false
            });
            
            mediaUploader.on('select', function() {
                var attachment = mediaUploader.state().get('selection').first().toJSON();
                $('#about_profile_image').val(attachment.id);
                $('.profile-image-preview').html('<img src="' + attachment.url + '" style="max-width: 200px; height: auto; display: block; margin-bottom: 10px;" />');
                $('#remove_profile_image_button').show();
            });
            
            mediaUploader.open();
        });
        
        $('#remove_profile_image_button').click(function(e) {
            e.preventDefault();
            $('#about_profile_image').val('');
            $('.profile-image-preview').html('');
            $(this).hide();
        });
    });
    </script>
    <?php
}

// Handle order tracking without requiring a specific page
add_action("template_redirect", "handle_order_tracking_redirect");
function handle_order_tracking_redirect() {
    // Check if we have order tracking parameters
    if (isset($_GET["order_id"]) && isset($_GET["email"]) && isset($_GET["token"])) {
        $order_id = sanitize_text_field($_GET["order_id"]);
        $email = sanitize_email($_GET["email"]);
        $token = sanitize_text_field($_GET["token"]);
        
        // Check if there is an order-status page
        $order_status_page = get_page_by_path("order-status");
        
        // If no order-status page exists, render the template directly
        if (!$order_status_page) {
            include(get_template_directory() . "/page-order-status.php");
            exit;
        }
    }
}
