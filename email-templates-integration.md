# Email Templates Integration Guide

## Changes Made:

### 1. Added to functions.php after line 8082 (after first email settings handler):

```php
// Handle email template settings update
if (isset($_POST['update_email_templates']) && wp_verify_nonce($_POST['email_templates_nonce'], 'email_templates_update')) {
    // Email branding
    $email_header_text = sanitize_text_field($_POST['email_header_text']);
    $email_header_color = sanitize_hex_color($_POST['email_header_color']);
    $email_footer_text = wp_kses_post($_POST['email_footer_text']);
    $email_logo_id = intval($_POST['email_logo_id']);
    
    // Email templates
    $email_order_confirmation_subject = sanitize_text_field($_POST['email_order_confirmation_subject']);
    $email_order_confirmation_body = wp_kses_post($_POST['email_order_confirmation_body']);
    
    $email_order_update_subject = sanitize_text_field($_POST['email_order_update_subject']);
    $email_order_update_body = wp_kses_post($_POST['email_order_update_body']);
    
    $email_order_dispatched_subject = sanitize_text_field($_POST['email_order_dispatched_subject']);
    $email_order_dispatched_body = wp_kses_post($_POST['email_order_dispatched_body']);
    
    // Save branding options
    update_option('store_email_header_text', $email_header_text);
    update_option('store_email_header_color', $email_header_color);
    update_option('store_email_footer_text', $email_footer_text);
    update_option('store_email_logo_id', $email_logo_id);
    
    // Save template options
    update_option('store_email_order_confirmation_subject', $email_order_confirmation_subject);
    update_option('store_email_order_confirmation_body', $email_order_confirmation_body);
    
    update_option('store_email_order_update_subject', $email_order_update_subject);
    update_option('store_email_order_update_body', $email_order_update_body);
    
    update_option('store_email_order_dispatched_subject', $email_order_dispatched_subject);
    update_option('store_email_order_dispatched_body', $email_order_dispatched_body);
    
    add_action('admin_notices', function() {
        echo '<div class="notice notice-success"><p>Email templates updated successfully!</p></div>';
    });
}
```

### 2. Remove duplicate email settings handler at lines 8083-8094

### 3. Add after line 8640 (after email settings form):

See full code in next section...

### 4. Add helper functions at end of functions.php

See email template functions section...

## Variables Available in Templates:

- `{customer_name}` - Customer's name
- `{order_id}` - Order ID
- `{order_date}` - Order date
- `{order_items}` - List of ordered items
- `{order_total}` - Total amount
- `{tracking_number}` - Tracking number (for dispatched emails)

