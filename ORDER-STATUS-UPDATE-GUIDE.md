# Order Status Update Implementation Guide

## Overview
Updating the order status flow to: **Pending** → **Processing** → **Dispatched** → **Delivered**

This replaces the old flow that used "shipped" and "completed/fulfilled" with clearer status names.

## Changes Required

### 1. Database - Order Data Structure

When you mark an order as "Dispatched", store this tracking information in the `order_data` JSON column of the `wp_photo_orders` table:

```json
{
  "status": "dispatched",
  "tracking": {
    "courier": "Royal Mail",
    "tracking_number": "AB123456789GB",
    "tracking_url": "https://www.royalmail.com/track-your-item#/tracking-results/AB123456789GB",
    "dispatched_date": "2025-12-27 14:30:00"
  },
  ...rest of order data...
}
```

### 2. Tracking URL Formats by Courier

```php
// Royal Mail
$tracking_url = 'https://www.royalmail.com/track-your-item#/tracking-results/' . $tracking_number;

// DPD
$tracking_url = 'https://www.dpd.co.uk/apps/tracking/?reference=' . $tracking_number;

// Evri (formerly Hermes)
$tracking_url = 'https://www.evri.com/track-a-parcel?parcelId=' . $tracking_number;

// DHL
$tracking_url = 'https://www.dhl.com/gb-en/home/tracking/tracking-express.html?submit=1&tracking-id=' . $tracking_number;
```

### 3. page-order-status.php Updates

**Location:** Around line 388-410 (in the order list cards)

Find this code block:
```php
$status_colors = [
    'pending' => '#ffc107',
    'processing' => '#17a2b8',
    'shipped' => '#667eea',
    'completed' => '#28a745'
];
$status_labels = [
    'pending' => 'Pending',
    'processing' => 'Processing',
    'shipped' => 'Shipped',
    'completed' => 'Delivered'
];
```

Replace with:
```php
$status_colors = [
    'pending' => '#ffc107',
    'processing' => '#17a2b8',
    'dispatched' => '#667eea',
    'delivered' => '#28a745',
    // Legacy status support
    'shipped' => '#667eea',
    'completed' => '#28a745',
    'fulfilled' => '#28a745'
];
$status_labels = [
    'pending' => 'Pending',
    'processing' => 'Processing',
    'dispatched' => 'Dispatched',
    'delivered' => 'Delivered',
    // Legacy status support
    'shipped' => 'Dispatched',
    'completed' => 'Delivered',
    'fulfilled' => 'Delivered'
];
```

**Location:** Around line 531-543 (order progress timeline)

Find this code block:
```php
$status = isset($order_data['status']) ? $order_data['status'] : 'pending';
$status_messages = [
    'pending' => ['icon' => '⏳', 'title' => 'Order Received', 'desc' => 'Your order has been received and is awaiting payment confirmation.'],
    'processing' => ['icon' => '⚙️', 'title' => 'Processing', 'desc' => 'Payment confirmed! Your order is being prepared.'],
    'shipped' => ['icon' => '📮', 'title' => 'Shipped', 'desc' => 'Your order has been dispatched and is on its way!'],
    'completed' => ['icon' => '✅', 'title' => 'Delivered', 'desc' => 'Your order has been delivered. Thank you!']
];

$status_order = ['pending', 'processing', 'shipped', 'completed'];
```

Replace with:
```php
$status = isset($order_data['status']) ? $order_data['status'] : 'pending';
// Map legacy statuses to new ones
$status_map = [
    'shipped' => 'dispatched',
    'completed' => 'delivered',
    'fulfilled' => 'delivered'
];
if (isset($status_map[$status])) {
    $status = $status_map[$status];
}

$status_messages = [
    'pending' => ['icon' => '⏳', 'title' => 'Order Received', 'desc' => 'Your order has been received and is awaiting payment confirmation.'],
    'processing' => ['icon' => '⚙️', 'title' => 'Processing', 'desc' => 'Payment confirmed! Your order is being prepared.'],
    'dispatched' => ['icon' => '📮', 'title' => 'Dispatched', 'desc' => 'Your order has been dispatched and is on its way!'],
    'delivered' => ['icon' => '✅', 'title' => 'Delivered', 'desc' => 'Your order has been delivered. Thank you!']
];

$status_order = ['pending', 'processing', 'dispatched', 'delivered'];
```

**Location:** After the order progress timeline (around line 570)

Find this line:
```php
<?php endforeach; ?>
</div>

<!-- Order Items Table -->
```

Add this tracking section BEFORE "Order Items Table":
```php
<?php endforeach; ?>
</div>

<!-- Tracking Information -->
<?php if (($status === 'dispatched' || $status === 'delivered') && !empty($order_data['tracking'])): ?>
    <div style="background: rgba(102, 126, 234, 0.1); border: 2px solid var(--signature-color); border-radius: 12px; padding: 25px; margin: 30px 0;">
        <h3 style="margin-top: 0; color: var(--text-primary); display: flex; align-items: center; gap: 10px;">
            <span style="font-size: 24px;">📦</span> Track Your Package
        </h3>
        
        <?php if (!empty($order_data['tracking']['courier'])): ?>
            <p style="margin: 10px 0; color: var(--text-secondary);">
                <strong>Courier:</strong> <?php echo esc_html($order_data['tracking']['courier']); ?>
            </p>
        <?php endif; ?>
        
        <?php if (!empty($order_data['tracking']['tracking_number'])): ?>
            <p style="margin: 10px 0; color: var(--text-secondary);">
                <strong>Tracking Number:</strong> 
                <code style="background: var(--primary-bg); padding: 4px 8px; border-radius: 4px; font-family: monospace;">
                    <?php echo esc_html($order_data['tracking']['tracking_number']); ?>
                </code>
            </p>
        <?php endif; ?>
        
        <?php if (!empty($order_data['tracking']['dispatched_date'])): ?>
            <p style="margin: 10px 0; color: var(--text-secondary);">
                <strong>Dispatched:</strong> <?php echo date('j M Y, g:ia', strtotime($order_data['tracking']['dispatched_date'])); ?>
            </p>
        <?php endif; ?>
        
        <?php if (!empty($order_data['tracking']['tracking_url'])): ?>
            <p style="margin: 20px 0 0 0;">
                <a href="<?php echo esc_url($order_data['tracking']['tracking_url']); ?>" 
                   target="_blank" 
                   rel="noopener noreferrer"
                   style="display: inline-block; background: var(--signature-color); color: white; padding: 12px 24px; text-decoration: none; border-radius: 6px; font-weight: 600; transition: opacity 0.3s ease;"
                   onmouseover="this.style.opacity='0.9'"
                   onmouseout="this.style.opacity='1'">
                    <i class="fas fa-external-link-alt"></i> Track Package
                </a>
            </p>
        <?php endif; ?>
    </div>
<?php endif; ?>

<!-- Order Items Table -->
```

### 4. functions.php - Email Template Update

**Location:** Around line 11422 in `send_status_update_email()` function

Find the switch statement and update:

```php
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
            $content .= '<div style="background: #f5f5f5; padding: 20px; border-left: 4px solid #667eea; margin: 20px 0; border-radius: 4px;">';
            $content .= '<h3 style="margin-top: 0; color: #667eea;">📦 Tracking Information</h3>';
            
            if (!empty($tracking_info['courier'])) {
                $content .= '<p style="margin: 8px 0;"><strong>Courier:</strong> ' . esc_html($tracking_info['courier']) . '</p>';
            }
            
            if (!empty($tracking_info['tracking_number'])) {
                $content .= '<p style="margin: 8px 0;"><strong>Tracking Number:</strong> <code style="background: #fff; padding: 4px 8px; border-radius: 4px; font-family: monospace;">' . esc_html($tracking_info['tracking_number']) . '</code></p>';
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
        break;
        
    default:
        $heading = 'Order Status Update';
        $emoji = '📦';
        $content .= '<p>Your order <strong>' . esc_html($order->order_id) . '</strong> status has been updated.</p>';
}
```

### 5. Admin Order Management (where you update statuses)

When marking an order as "Dispatched", you'll need to collect this info:
- Courier name (Royal Mail, DPD, Evri, DHL, etc.)
- Tracking number
- Generate tracking URL based on courier

Example PHP for saving:

```php
// When marking order as dispatched
$order_data = json_decode($order->order_data, true);
$order_data['status'] = 'dispatched';
$order_data['tracking'] = [
    'courier' => $_POST['courier'],
    'tracking_number' => $_POST['tracking_number'],
    'tracking_url' => generate_tracking_url($_POST['courier'], $_POST['tracking_number']),
    'dispatched_date' => current_time('mysql')
];

// Update database
global $wpdb;
$wpdb->update(
    $wpdb->prefix . 'photo_orders',
    [
        'status' => 'dispatched',
        'order_data' => json_encode($order_data)
    ],
    ['order_id' => $order_id]
);

// Send email with tracking
send_status_update_email($order, 'dispatched', $order_data['tracking']);
```

Helper function for generating tracking URLs:

```php
function generate_tracking_url($courier, $tracking_number) {
    $courier = strtolower($courier);
    
    $urls = [
        'royal mail' => 'https://www.royalmail.com/track-your-item#/tracking-results/' . $tracking_number,
        'dpd' => 'https://www.dpd.co.uk/apps/tracking/?reference=' . $tracking_number,
        'evri' => 'https://www.evri.com/track-a-parcel?parcelId=' . $tracking_number,
        'hermes' => 'https://www.evri.com/track-a-parcel?parcelId=' . $tracking_number,
        'dhl' => 'https://www.dhl.com/gb-en/home/tracking/tracking-express.html?submit=1&tracking-id=' . $tracking_number
    ];
    
    return isset($urls[$courier]) ? $urls[$courier] : '';
}
```

## Testing

1. Create a test order
2. Update it to "Processing" - verify email sent
3. Update to "Dispatched" with tracking info - verify:
   - Email shows tracking button
   - Order status page shows tracking section
   - Tracking URL works
4. Update to "Delivered" - verify email sent
5. Test with old orders (shipped/completed status) - should still display correctly

## Summary

- ✅ Status labels updated: pending → processing → **dispatched** → **delivered**
- ✅ Legacy status support (shipped → dispatched, completed/fulfilled → delivered)  
- ✅ Tracking information stored in order_data JSON
- ✅ Tracking display on order status page
- ✅ Dispatched email with tracking button
- ✅ Support for multiple couriers with auto-generated tracking URLs
