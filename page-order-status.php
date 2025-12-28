<?php
/**
 * Template Name: Order Status
 * Description: Display order tracking information
 */

get_header();

// Handle form submission or URL parameters
$order_id = isset($_POST['order_id']) ? sanitize_text_field($_POST['order_id']) : (isset($_GET['order_id']) ? sanitize_text_field($_GET['order_id']) : '');
$email = isset($_POST['email']) ? sanitize_email($_POST['email']) : (isset($_GET['email']) ? sanitize_email($_GET['email']) : '');
$postcode = isset($_POST['postcode']) ? sanitize_text_field($_POST['postcode']) : (isset($_GET['postcode']) ? sanitize_text_field($_GET['postcode']) : '');
$telephone = isset($_POST['telephone']) ? sanitize_text_field($_POST['telephone']) : (isset($_GET['telephone']) ? sanitize_text_field($_GET['telephone']) : '');
$token = isset($_GET['token']) ? sanitize_text_field($_GET['token']) : '';

$order_found = false;
$order_data = null;
$orders_list = [];
$error_message = '';
$show_form = true;
$from_list = isset($_GET['from_list']) ? true : false;

// Check if accessing via URL with token (from email link)
if ($order_id && $email && $token) {
    // Verify token
    $stored_tracking = get_option('order_tracking_' . $order_id);
    
    if ($stored_tracking && 
        $stored_tracking['token'] === $token && 
        $stored_tracking['email'] === $email) {
        
        // Load order data from database
        global $wpdb;
        $table_name = $wpdb->prefix . 'photo_orders';
        $db_order = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table_name WHERE order_id = %s",
            $order_id
        ));
        
        if ($db_order) {
            // Convert database row to expected format
            $order_data = json_decode($db_order->order_data, true);
            $order_data['status'] = $db_order->status;
            $order_data['created_at'] = $db_order->created_at;
            $order_found = true;
            $show_form = false;
        }
    }
}
// Check if accessing via form submission OR URL parameters with verification
elseif ($email && ($postcode || $telephone)) {
    // Validate required fields
    if (empty($email)) {
        $error_message = 'Please enter your email address.';
    } elseif (empty($postcode) && empty($telephone)) {
        $error_message = 'Please enter either your postcode or telephone number for verification.';
    } else {
        // If order ID is provided, look up specific order
        if ($order_id) {
            // Load order data from database
            global $wpdb;
            $table_name = $wpdb->prefix . 'photo_orders';
            $db_order = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM $table_name WHERE order_id = %s",
                $order_id
            ));
        
        if ($db_order) {
            // Convert database row to expected format
            $order_data = json_decode($db_order->order_data, true);
            $order_data['status'] = $db_order->status;
            $order_data['created_at'] = $db_order->created_at;
            
            // Verify email matches
            $stored_email = strtolower($order_data['customer']['email']);
            $email_match = (strtolower($email) === $stored_email);
            
            // Check postcode OR telephone
            $verification_match = false;
            
            if ($postcode && !empty($order_data['customer']['address']['postcode'])) {
                $stored_postcode = strtoupper(str_replace(' ', '', $order_data['customer']['address']['postcode']));
                $input_postcode = strtoupper(str_replace(' ', '', $postcode));
                if ($input_postcode === $stored_postcode) {
                    $verification_match = true;
                }
            }
            
            if (!$verification_match && $telephone) {
                // Check both 'phone' (existing orders) and 'telephone' (new format)
                $stored_phone = !empty($order_data['customer']['phone']) ? $order_data['customer']['phone'] : 
                               (!empty($order_data['customer']['telephone']) ? $order_data['customer']['telephone'] : '');
                
                if ($stored_phone) {
                    $stored_telephone = preg_replace('/[^0-9]/', '', $stored_phone);
                    $input_telephone = preg_replace('/[^0-9]/', '', $telephone);
                    if ($input_telephone === $stored_telephone) {
                        $verification_match = true;
                    }
                }
            }
            
            if ($email_match && $verification_match) {
                $order_found = true;
                $show_form = false;
            } else {
                $error_message = 'The details you entered do not match our records. Please check your email, postcode or telephone number and try again.';
            }
        } else {
            $error_message = 'Order not found. Please check your order ID and try again.';
        }
    } else {
        // No order ID provided - find all orders for this email and verification
        global $wpdb;
        $table_name = $wpdb->prefix . 'photo_orders';
        $all_orders = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM $table_name WHERE customer_email = %s ORDER BY created_at DESC",
                $email
            ),
            ARRAY_A
        );
        
        foreach ($all_orders as $db_order) {
            // Convert database row to expected format
            $check_order_data = json_decode($db_order['order_data'], true);
            $check_order_data['status'] = $db_order['status'];
            $check_order_data['created_at'] = $db_order['created_at'];
            
            if ($check_order_data && isset($check_order_data['customer'])) {
                // Check postcode OR telephone
                $verification_match = false;
                
                if ($postcode && !empty($check_order_data['customer']['address']['postcode'])) {
                    $stored_postcode = strtoupper(str_replace(' ', '', $check_order_data['customer']['address']['postcode']));
                    $input_postcode = strtoupper(str_replace(' ', '', $postcode));
                    if ($input_postcode === $stored_postcode) {
                        $verification_match = true;
                    }
                }
                
                if (!$verification_match && $telephone) {
                    // Check phone field
                    $stored_phone = !empty($check_order_data['customer']['phone']) ? $check_order_data['customer']['phone'] : '';
                    
                    if ($stored_phone) {
                        $stored_telephone = preg_replace('/[^0-9]/', '', $stored_phone);
                        $input_telephone = preg_replace('/[^0-9]/', '', $telephone);
                        if ($input_telephone === $stored_telephone) {
                            $verification_match = true;
                        }
                    }
                }
                
                if ($verification_match) {
                    $orders_list[] = [
                        'id' => $db_order['order_id'],
                        'data' => $check_order_data
                    ];
                }
            }
        }
        
        if (count($orders_list) > 0) {
            $order_found = true;
            $show_form = false;
        } else {
            $error_message = 'No orders found for the details provided. Please check your email, postcode or telephone number and try again.';
        }
        }
    }
}
?>

<style>
@media (max-width: 768px) {
    .order-status-page .container {
        padding: 20px 15px !important;
    }
    
    .order-status-page h1 {
        font-size: 24px !important;
    }
    
    .order-status-page .emoji-large {
        font-size: 48px !important;
    }
    
    .order-form-container {
        padding: 25px 20px !important;
    }
    
    .order-card {
        padding: 20px !important;
    }
    
    .order-header {
        flex-direction: column !important;
        align-items: flex-start !important;
        gap: 15px !important;
    }
    
    .order-date-badge {
        font-size: 13px !important;
        padding: 8px 12px !important;
    }
    
    .photo-thumbnails {
        gap: 8px !important;
    }
    
    .thumbnail-item {
        width: 60px !important;
        height: 60px !important;
    }
    
    .order-footer {
        flex-direction: column !important;
        gap: 15px !important;
        align-items: stretch !important;
    }
    
    .order-footer a {
        text-align: center;
    }
}

@media (max-width: 480px) {
    .verification-info-box {
        padding: 12px !important;
        font-size: 12px !important;
    }
    
    .thumbnail-item {
        width: 50px !important;
        height: 50px !important;
    }
}
</style>

<main id="main" class="site-main order-status-page">
    <div class="container" style="max-width: 800px; margin: 0 auto; padding: 40px 20px;">
        
        <?php if ($show_form): ?>
            
            <!-- Order Tracking Form -->
            <div style="text-align: center; margin-bottom: 30px;">
                <div class="emoji-large" style="font-size: 64px; margin-bottom: 20px;">🔍</div>
                <h1 style="font-size: 32px; margin-bottom: 10px;">Track Your Order</h1>
                <p style="font-size: 16px; color: #999;">Enter your order details to check the status</p>
            </div>
            
            <?php if ($error_message): ?>
                <div style="background: #fff3cd; border: 1px solid #ffc107; border-radius: 8px; padding: 15px; margin-bottom: 20px; color: #856404;">
                    <strong>⚠️ Error:</strong> <?php echo esc_html($error_message); ?>
                </div>
            <?php endif; ?>
            
            <div class="order-form-container" style="background: var(--secondary-bg); border-radius: 12px; padding: 40px; box-shadow: 0 4px 6px rgba(0,0,0,0.3);">
                <form method="POST" action="" id="order-tracking-form" style="max-width: 500px; margin: 0 auto;">
                    <div style="margin-bottom: 20px;">
                        <label for="order_id" style="display: block; margin-bottom: 8px; font-weight: 600; color: var(--text-primary);">
                            Order ID <span style="color: #999; font-weight: normal;">(optional)</span>
                        </label>
                        <input 
                            type="text" 
                            id="order_id" 
                            name="order_id" 
                            value="<?php echo esc_attr($order_id); ?>"
                            placeholder="e.g., AKP-20231215-1234"
                            style="width: 100%; padding: 12px; border: 1px solid var(--border-color); border-radius: 6px; font-size: 16px; background: var(--primary-bg); color: var(--text-primary);">
                        <small style="color: #999; font-size: 13px; display: flex; align-items: center; gap: 5px; margin-top: 5px;">
                            <i class="fas fa-info-circle"></i> Leave blank to view all your orders
                        </small>
                    </div>
                    
                    <div style="margin-bottom: 20px;">
                        <label for="email" style="display: block; margin-bottom: 8px; font-weight: 600; color: var(--text-primary);">
                            Email Address <span style="color: #e74c3c;">*</span>
                        </label>
                        <input 
                            type="email" 
                            id="email" 
                            name="email" 
                            value="<?php echo esc_attr($email); ?>"
                            required
                            placeholder="your@email.com"
                            style="width: 100%; padding: 12px; border: 2px solid var(--border-color); border-radius: 6px; font-size: 16px; background: var(--primary-bg); color: var(--text-primary); transition: border-color 0.3s ease;">
                        <small style="color: #999; font-size: 13px; display: flex; align-items: center; gap: 5px; margin-top: 5px;">
                            <i class="fas fa-envelope"></i> Email used when placing the order
                        </small>
                        <div id="email-error" class="validation-error" style="display: none; color: #e74c3c; font-size: 13px; margin-top: 5px; display: flex; align-items: center; gap: 5px;">
                            <i class="fas fa-exclamation-circle"></i> <span>Please enter a valid email address</span>
                        </div>
                    </div>
                    
                    <div class="verification-info-box" style="background: rgba(74, 144, 226, 0.1); border: 1px solid rgba(74, 144, 226, 0.3); border-radius: 8px; padding: 15px; margin-bottom: 20px;">
                        <p style="margin: 0 0 10px 0; color: var(--text-primary); font-weight: 600; font-size: 14px;">
                            <i class="fas fa-shield-alt" style="color: var(--signature-color);"></i> Verification Required
                        </p>
                        <p style="margin: 0; color: var(--text-secondary); font-size: 13px;">
                            Please provide either your <strong>postcode</strong> (for physical orders) OR <strong>telephone number</strong> (for digital orders) to verify your identity.
                        </p>
                    </div>
                    
                    <div style="margin-bottom: 20px;">
                        <label for="postcode" style="display: block; margin-bottom: 8px; font-weight: 600; color: var(--text-primary);">
                            Postcode
                        </label>
                        <input 
                            type="text" 
                            id="postcode" 
                            name="postcode" 
                            value="<?php echo esc_attr($postcode); ?>"
                            placeholder="e.g., SW1A 1AA"
                            style="width: 100%; padding: 12px; border: 2px solid var(--border-color); border-radius: 6px; font-size: 16px; background: var(--primary-bg); color: var(--text-primary); text-transform: uppercase; transition: border-color 0.3s ease;">
                        <small style="color: #999; font-size: 13px; display: flex; align-items: center; gap: 5px; margin-top: 5px;">
                            <i class="fas fa-map-marker-alt"></i> For orders with physical prints
                        </small>
                    </div>
                    
                    <div style="text-align: center; margin: 15px 0; color: var(--text-secondary); font-weight: 600; font-size: 14px;">
                        <span style="background: var(--secondary-bg); padding: 0 10px; position: relative; z-index: 1;">OR</span>
                        <div style="height: 1px; background: var(--border-color); margin-top: -12px; position: relative; z-index: 0;"></div>
                    </div>
                    
                    <div style="margin-bottom: 30px;">
                        <label for="telephone" style="display: block; margin-bottom: 8px; font-weight: 600; color: var(--text-primary);">
                            Telephone Number
                        </label>
                        <input 
                            type="tel" 
                            id="telephone" 
                            name="telephone" 
                            value="<?php echo esc_attr($telephone); ?>"
                            placeholder="e.g., 07123 456789"
                            style="width: 100%; padding: 12px; border: 2px solid var(--border-color); border-radius: 6px; font-size: 16px; background: var(--primary-bg); color: var(--text-primary); transition: border-color 0.3s ease;">
                        <small style="color: #999; font-size: 13px; display: flex; align-items: center; gap: 5px; margin-top: 5px;">
                            <i class="fas fa-phone"></i> For orders with digital downloads
                        </small>
                    </div>
                    
                    <div id="verification-error" class="validation-error" style="display: none; background: rgba(231, 76, 60, 0.1); border: 1px solid #e74c3c; border-radius: 8px; padding: 12px; margin-bottom: 20px; color: #e74c3c; font-size: 13px;">
                        <i class="fas fa-exclamation-triangle"></i> <strong>Verification Required:</strong> Please provide either your postcode or telephone number.
                    </div>
                    
                    <button 
                        type="submit" 
                        name="track_order"
                        class="btn-primary"
                        style="width: 100%; padding: 14px; font-size: 16px; font-weight: 600; cursor: pointer;">
                        <i class="fas fa-search"></i> Track Order
                    </button>
                </form>
                
                <div style="margin-top: 30px; padding-top: 30px; border-top: 1px solid var(--border-color); text-align: center;">
                    <p style="color: #999; font-size: 14px; margin-bottom: 10px;">
                        💡 <strong>Tip:</strong> You can also track your order using the link in your confirmation email
                    </p>
                    <p style="color: #999; font-size: 14px;">
                        Need help? <a href="<?php echo esc_url(home_url('/contact')); ?>" style="color: var(--signature-color); text-decoration: none;">Contact us</a>
                    </p>
                </div>
            </div>
            
        <?php elseif ($order_found): ?>
            
            <?php if (count($orders_list) > 1): ?>
                <!-- Multiple Orders Found -->
                <div style="text-align: center; margin-bottom: 40px;">
                    <h1 style="font-size: 32px; margin-bottom: 10px;">Your Orders</h1>
                    <p style="font-size: 16px; color: var(--text-secondary);">Found <?php echo count($orders_list); ?> orders for your email</p>
                </div>
                
                <?php foreach ($orders_list as $order): ?>
                    <div class="order-card" style="background: var(--secondary-bg); border: 1px solid var(--border-color); border-radius: 12px; padding: 30px; margin-bottom: 20px;">
                        <div class="order-header" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 10px;">
                            <div>
                                <h2 style="margin: 0 0 10px 0; font-size: 20px; color: var(--text-primary);">
                                    Order #<?php echo esc_html($order['id']); ?>
                                </h2>
                                <div class="order-date-badge" style="display: inline-flex; align-items: center; gap: 6px; background: rgba(74, 144, 226, 0.1); border: 1px solid rgba(74, 144, 226, 0.3); padding: 6px 12px; border-radius: 6px; font-size: 14px; font-weight: 600; color: var(--signature-color);">
                                    <i class="fas fa-calendar-alt"></i>
                                    <span><?php echo date('j M Y, g:ia', strtotime($order['data']['created_at'])); ?></span>
                                </div>
                            </div>
                            <div>
                                <?php
                                $status = isset($order['data']['status']) ? $order['data']['status'] : 'pending';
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
                                ?>
                                <span style="background: <?php echo $status_colors[$status]; ?>; color: white; padding: 8px 16px; border-radius: 20px; font-size: 14px; font-weight: 600;">
                                    <?php echo $status_labels[$status]; ?>
                                </span>
                            </div>
                        </div>
                        
                        <!-- Photo Thumbnails Preview -->
                        <div style="margin-bottom: 20px;">
                            <strong style="color: var(--text-primary); display: block; margin-bottom: 10px;">Order Preview:</strong>
                            <div class="photo-thumbnails" style="display: flex; gap: 10px; flex-wrap: wrap;">
                                <?php 
                                $upload_dir = wp_upload_dir();
                                $store_url = $upload_dir['baseurl'] . '/store-photos';
                                $store_folder = $upload_dir['basedir'] . '/store-photos';
                                $display_count = 0;
                                $max_display = 4; // Show max 4 thumbnails
                                
                                foreach ($order['data']['items'] as $item): 
                                    if ($display_count >= $max_display) break;
                                    
                                    // Try to find the thumbnail
                                    $thumbnail_url = '';
                                    if (!empty($item['uniqueName'])) {
                                        // Try different extensions
                                        $extensions = ['jpg', 'jpeg', 'png', 'gif'];
                                        
                                        foreach ($extensions as $ext) {
                                            // Check for thumbnail file in thumbs folder
                                            $thumb_path = $store_folder . '/thumbs/' . $item['uniqueName'] . '-thumb.' . $ext;
                                            if (file_exists($thumb_path)) {
                                                $thumbnail_url = $store_url . '/thumbs/' . $item['uniqueName'] . '-thumb.' . $ext;
                                                break;
                                            }
                                            
                                            // Check display folder as fallback
                                            $display_path = $store_folder . '/display/' . $item['uniqueName'] . '-display.' . $ext;
                                            if (file_exists($display_path)) {
                                                $thumbnail_url = $store_url . '/display/' . $item['uniqueName'] . '-display.' . $ext;
                                                break;
                                            }
                                            
                                            // Check original as last resort
                                            $original_path = $store_folder . '/' . $item['uniqueName'] . '.' . $ext;
                                            if (file_exists($original_path)) {
                                                $thumbnail_url = $store_url . '/' . $item['uniqueName'] . '.' . $ext;
                                                break;
                                            }
                                        }
                                    }
                                    
                                    if ($thumbnail_url):
                                        $display_count++;
                                ?>
                                    <div class="thumbnail-item" style="position: relative; width: 80px; height: 80px; border-radius: 8px; overflow: hidden; border: 2px solid var(--border-color); background: var(--primary-bg);">
                                        <img src="<?php echo esc_url($thumbnail_url); ?>" 
                                             alt="<?php echo esc_attr($item['title']); ?>"
                                             style="width: 100%; height: 100%; object-fit: cover;"
                                             loading="lazy">
                                    </div>
                                <?php 
                                    endif;
                                endforeach; 
                                
                                // Show +X more indicator if there are more items
                                $remaining = count($order['data']['items']) - $display_count;
                                if ($remaining > 0):
                                ?>
                                    <div style="width: 80px; height: 80px; border-radius: 8px; background: var(--primary-bg); border: 2px dashed var(--border-color); display: flex; align-items: center; justify-content: center;">
                                        <span style="color: var(--text-secondary); font-size: 14px; font-weight: 600;">+<?php echo $remaining; ?> more</span>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <div style="margin-bottom: 15px;">
                            <strong style="color: var(--text-primary);">Items:</strong>
                            <ul style="margin: 5px 0; padding-left: 20px; color: var(--text-secondary);">
                                <?php foreach ($order['data']['items'] as $item): ?>
                                    <li><?php echo esc_html($item['title']); ?> - <?php echo $item['printType'] === 'digital' ? 'Digital' : esc_html($item['printSize']); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                        
                        <div class="order-footer" style="display: flex; justify-content: space-between; align-items: center; margin-top: 20px; padding-top: 20px; border-top: 1px solid var(--border-color);">
                            <div>
                                <strong style="font-size: 18px; color: var(--text-primary);">
                                    Total: £<?php echo number_format($order['data']['totals']['total'], 2); ?>
                                </strong>
                            </div>
                            <a href="?order_id=<?php echo urlencode($order['id']); ?>&email=<?php echo urlencode($email); ?>&postcode=<?php echo urlencode($postcode); ?>&telephone=<?php echo urlencode($telephone); ?>&from_list=1" 
                               style="background: var(--signature-color); color: white; padding: 10px 20px; text-decoration: none; border-radius: 6px; font-weight: 600; display: inline-block;">
                                View Details
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
                
                <div style="text-align: center; margin-top: 30px;">
                    <a href="<?php echo esc_url(get_permalink()); ?>" style="color: var(--signature-color); text-decoration: none; font-weight: 600;">
                        ← Track Another Order
                    </a>
                </div>
                
            <?php elseif (count($orders_list) === 1): ?>
                <?php 
                // Single order from list - display full details
                $order_id = $orders_list[0]['id'];
                $order_data = $orders_list[0]['data'];
                ?>
            
            <div style="text-align: center; margin-bottom: 40px;">
                <h1 style="font-size: 32px; margin-bottom: 10px;">Order Status</h1>
                <p style="font-size: 18px; color: var(--text-secondary); margin-bottom: 5px;">Order #<?php echo esc_html($order_id); ?></p>
                <div style="display: inline-flex; align-items: center; gap: 8px; background: rgba(74, 144, 226, 0.1); border: 1px solid rgba(74, 144, 226, 0.3); padding: 8px 16px; border-radius: 8px; font-size: 15px; font-weight: 600; color: var(--signature-color); margin-top: 10px;">
                    <i class="fas fa-calendar-alt"></i>
                    <span>Placed: <?php echo date('j M Y, g:ia', strtotime($order_data['created_at'])); ?></span>
                </div>
            </div>
            
            <!-- Order Status Timeline -->
            <div style="background: var(--secondary-bg); border-radius: 12px; padding: 30px; margin-bottom: 30px;">
                <h2 style="margin-top: 0; color: var(--text-primary);">📦 Order Progress</h2>
                
                <?php
                $status = isset($order_data['status']) ? $order_data['status'] : 'pending';
                $status_messages = [
                    'pending' => ['icon' => '⏳', 'title' => 'Order Received', 'desc' => 'Your order has been received and is awaiting payment confirmation.'],
                    'processing' => ['icon' => '⚙️', 'title' => 'Processing', 'desc' => 'Payment confirmed! Your order is being prepared.'],
                    'shipped' => ['icon' => '📮', 'title' => 'Shipped', 'desc' => 'Your order has been dispatched and is on its way!'],
                    'completed' => ['icon' => '✅', 'title' => 'Delivered', 'desc' => 'Your order has been delivered. Thank you!']
                ];
                
                $status_order = ['pending', 'processing', 'shipped', 'completed'];
                $current_index = array_search($status, $status_order);
                
                foreach ($status_order as $index => $status_key):
                    $is_active = ($index <= $current_index);
                    $is_current = ($status_key === $status);
                    $info = $status_messages[$status_key];
                ?>
                    <div style="display: flex; align-items: center; margin: 20px 0; <?php echo $is_active ? 'opacity: 1;' : 'opacity: 0.4;'; ?>">
                        <div style="font-size: 32px; margin-right: 15px;">
                            <?php echo $info['icon']; ?>
                        </div>
                        <div style="flex: 1;">
                            <h3 style="margin: 0 0 5px 0; font-size: 18px; color: <?php echo $is_current ? 'var(--signature-color)' : 'var(--text-primary)'; ?>;">
                                <?php echo esc_html($info['title']); ?>
                                <?php if ($is_current): ?>
                                    <span style="background: var(--signature-color); color: white; padding: 3px 10px; border-radius: 12px; font-size: 12px; margin-left: 10px;">Current</span>
                                <?php endif; ?>
                            </h3>
                            <p style="margin: 0; color: var(--text-secondary); font-size: 14px;">
                                <?php echo esc_html($info['desc']); ?>
                            </p>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            
            <!-- Order Details -->
            <div style="background: var(--secondary-bg); border: 1px solid var(--border-color); border-radius: 12px; padding: 30px; margin-bottom: 30px; overflow-x: auto;">
                <h2 style="margin-top: 0; color: var(--text-primary);">📸 Order Details</h2>
                
                <table style="width: 100%; border-collapse: collapse; min-width: 300px;">
                    <thead>
                        <tr style="border-bottom: 2px solid var(--border-color);">
                            <th style="text-align: left; padding: 12px 8px; color: var(--text-secondary); font-size: 14px;">Photo</th>
                            <th style="text-align: left; padding: 12px 8px; color: var(--text-secondary); font-size: 14px;">Details</th>
                            <th style="text-align: right; padding: 12px 8px; color: var(--text-secondary); font-size: 14px;">Price</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($order_data['items'] as $item): 
                            $size_info = $item['printType'] === 'digital' ? 'Digital Download' : $item['printSize'];
                            $framed = ($item['printType'] === 'print-framed') ? ' (Framed)' : '';
                        ?>
                        <tr style="border-bottom: 1px solid var(--border-color);">
                            <td style="padding: 15px 8px; font-size: 14px;">
                                <strong style="display: block; margin-bottom: 4px; color: var(--text-primary);"><?php echo esc_html($item['title']); ?></strong>
                                <span style="font-size: 10px; color: var(--text-secondary); font-family: monospace; word-break: break-all;">
                                    ID: <?php echo esc_html($item['uniqueName']); ?>
                                </span>
                            </td>
                            <td style="padding: 15px 8px; color: var(--text-secondary); font-size: 13px;">
                                <?php echo esc_html($size_info . $framed); ?>
                            </td>
                            <td style="padding: 15px 8px; text-align: right; font-weight: 600; font-size: 14px; white-space: nowrap; color: var(--text-primary);">
                                £<?php echo number_format($item['price'], 2); ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="2" style="padding: 12px 8px; text-align: right; font-size: 14px; color: var(--text-primary);"><strong>Subtotal:</strong></td>
                            <td style="padding: 12px 8px; text-align: right; font-size: 14px; white-space: nowrap; color: var(--text-primary);">£<?php echo number_format($order_data['totals']['subtotal'], 2); ?></td>
                        </tr>
                        <tr>
                            <td colspan="2" style="padding: 12px 8px; text-align: right; font-size: 14px; color: var(--text-primary);"><strong>Postage:</strong></td>
                            <td style="padding: 12px 8px; text-align: right; font-size: 14px; white-space: nowrap; color: var(--text-primary);">£<?php echo number_format($order_data['totals']['postage'], 2); ?></td>
                        </tr>
                        <tr style="border-top: 2px solid var(--border-color);">
                            <td colspan="2" style="padding: 12px 8px; text-align: right; font-size: 14px; color: var(--text-primary);"><strong>Total:</strong></td>
                            <td style="padding: 12px 8px; text-align: right; font-size: 16px; font-weight: 600; color: var(--signature-color); white-space: nowrap;">
                                £<?php echo number_format($order_data['totals']['total'], 2); ?>
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            
            <!-- Customer Info -->
            <div style="background: var(--secondary-bg); border-radius: 12px; padding: 25px;">
                <h3 style="margin-top: 0; color: var(--text-primary);">📧 Contact Information</h3>
                <p style="margin: 5px 0; color: var(--text-secondary);">
                    <strong style="color: var(--text-primary);">Name:</strong> <?php echo esc_html($order_data['customer']['name']); ?><br>
                    <strong style="color: var(--text-primary);">Email:</strong> <?php echo esc_html($order_data['customer']['email']); ?>
                    <?php if (!empty($order_data['customer']['phone']) || !empty($order_data['customer']['telephone'])): ?>
                        <br><strong style="color: var(--text-primary);">Phone:</strong> <?php echo esc_html($order_data['customer']['phone'] ?? $order_data['customer']['telephone']); ?>
                    <?php endif; ?>
                </p>
                
                <?php if (!empty($order_data['customer']['address']['line1'])): ?>
                    <h3 style="margin: 20px 0 10px 0; color: var(--text-primary);">📦 Delivery Address</h3>
                    <p style="margin: 5px 0; color: var(--text-secondary);">
                        <?php echo esc_html($order_data['customer']['address']['line1']); ?><br>
                        <?php if (!empty($order_data['customer']['address']['line2'])) echo esc_html($order_data['customer']['address']['line2']) . '<br>'; ?>
                        <?php echo esc_html($order_data['customer']['address']['city']); ?><br>
                        <?php echo esc_html($order_data['customer']['address']['postcode']); ?><br>
                        <?php echo esc_html($order_data['customer']['address']['country']); ?>
                    </p>
                <?php endif; ?>
            </div>
            
            <div style="text-align: center; margin-top: 40px;">
                <?php if ($from_list): ?>
                    <a href="?email=<?php echo urlencode($email); ?>&postcode=<?php echo urlencode($postcode); ?>&telephone=<?php echo urlencode($telephone); ?>" 
                       style="display: inline-block; background: var(--secondary-bg); color: var(--text-primary); padding: 12px 24px; text-decoration: none; border-radius: 6px; font-weight: 600; border: 2px solid var(--border-color); margin-right: 10px;">
                        ← Back to All Orders
                    </a>
                <?php endif; ?>
                <a href="<?php echo esc_url(get_permalink()); ?>" style="display: inline-block; color: var(--signature-color); padding: 12px 24px; text-decoration: none; font-weight: 600;">
                    Track Another Order
                </a>
            </div>
            
            <div style="text-align: center; margin-top: 20px; padding: 30px; background: var(--secondary-bg); border: 1px solid var(--signature-color); border-radius: 12px;">
                <p style="margin: 0; color: var(--text-primary); font-size: 16px;">
                    💡 <strong>Need help?</strong> Contact us if you have any questions about your order.
                </p>
                <p style="margin: 10px 0 0 0;">
                    <a href="<?php echo esc_url(home_url('/contact')); ?>" style="color: var(--signature-color); text-decoration: none; font-weight: 600;">
                        Get in Touch →
                    </a>
                </p>
            </div>
            
            <?php else: ?>
                <?php 
                // Single order with order_data already set - display full details
                ?>
            
            <div style="text-align: center; margin-bottom: 40px;">
                <h1 style="font-size: 32px; margin-bottom: 10px;">Order Status</h1>
                <p style="font-size: 18px; color: var(--text-secondary);">Order #<?php echo esc_html($order_id); ?></p>
            </div>
            
            <!-- Order Status Timeline -->
            <div style="background: var(--secondary-bg); border-radius: 12px; padding: 30px; margin-bottom: 30px;">
                <h2 style="margin-top: 0; color: var(--text-primary);">📦 Order Progress</h2>
                
                <?php
                $status = isset($order_data['status']) ? $order_data['status'] : 'pending';
                $status_messages = [
                    'pending' => ['icon' => '⏳', 'title' => 'Order Received', 'desc' => 'Your order has been received and is awaiting payment confirmation.'],
                    'processing' => ['icon' => '⚙️', 'title' => 'Processing', 'desc' => 'Payment confirmed! Your order is being prepared.'],
                    'dispatched' => ['icon' => '📮', 'title' => 'Dispatched', 'desc' => 'Your order has been dispatched and is on its way!'],
                    'delivered' => ['icon' => '✅', 'title' => 'Delivered', 'desc' => 'Your order has been delivered. Thank you!'],
                    'shipped' => ['icon' => '📮', 'title' => 'Dispatched', 'desc' => 'Your order has been dispatched and is on its way!'], // Legacy
                    'completed' => ['icon' => '✅', 'title' => 'Delivered', 'desc' => 'Your order has been delivered. Thank you!'], // Legacy
                    'fulfilled' => ['icon' => '✅', 'title' => 'Delivered', 'desc' => 'Your order has been delivered. Thank you!'] // Legacy
                ];
                
                $status_order = ['pending', 'processing', 'dispatched', 'delivered'];
                // Map legacy statuses
                $display_status = $status;
                if ($status === 'shipped') $display_status = 'dispatched';
                if (in_array($status, ['completed', 'fulfilled'])) $display_status = 'delivered';
                
                $current_index = array_search($display_status, $status_order);
                
                foreach ($status_order as $index => $status_key):
                    $is_active = ($index <= $current_index);
                    $is_current = ($status_key === $display_status);
                    $info = $status_messages[$status_key];
                ?>
                    <div style="display: flex; align-items: center; margin: 20px 0; <?php echo $is_active ? 'opacity: 1;' : 'opacity: 0.4;'; ?>">
                        <div style="font-size: 32px; margin-right: 15px;">
                            <?php echo $info['icon']; ?>
                        </div>
                        <div style="flex: 1;">
                            <h3 style="margin: 0 0 5px 0; font-size: 18px; color: <?php echo $is_current ? 'var(--signature-color)' : 'var(--text-primary)'; ?>;">
                                <?php echo esc_html($info['title']); ?>
                                <?php if ($is_current): ?>
                                    <span style="background: var(--signature-color); color: white; padding: 3px 10px; border-radius: 12px; font-size: 12px; margin-left: 10px;">Current</span>
                                <?php endif; ?>
                            </h3>
                            <p style="margin: 0; color: var(--text-secondary); font-size: 14px;">
                                <?php echo esc_html($info['desc']); ?>
                            </p>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            
            <?php
            // Display tracking information if order is dispatched or delivered
            if (isset($order_data['tracking']) && !empty($order_data['tracking']['tracking_number']) && in_array($status, ['dispatched', 'delivered', 'shipped', 'completed', 'fulfilled'])):
                $tracking = $order_data['tracking'];
            ?>
            <!-- Tracking Information -->
            <div style="background: linear-gradient(135deg, rgba(102, 126, 234, 0.1) 0%, rgba(118, 75, 162, 0.1) 100%); border: 2px solid var(--signature-color); border-radius: 12px; padding: 30px; margin-bottom: 30px;">
                <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 20px;">
                    <span style="font-size: 36px;">📦</span>
                    <h2 style="margin: 0; color: var(--text-primary);">Track Your Package</h2>
                </div>
                
                <div style="background: white; border-radius: 8px; padding: 20px; margin-bottom: 20px;">
                    <?php if (!empty($tracking['courier'])): ?>
                        <div style="margin-bottom: 15px;">
                            <span style="color: var(--text-secondary); font-size: 14px; display: block; margin-bottom: 5px;">Courier</span>
                            <span style="color: var(--text-primary); font-size: 18px; font-weight: 600;">
                                <?php echo esc_html($tracking['courier']); ?>
                            </span>
                        </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($tracking['tracking_number'])): ?>
                        <div style="margin-bottom: 15px;">
                            <span style="color: var(--text-secondary); font-size: 14px; display: block; margin-bottom: 5px;">Tracking Number</span>
                            <code style="background: #f5f5f5; padding: 8px 12px; border-radius: 6px; font-family: monospace; font-size: 16px; color: var(--text-primary); display: inline-block;">
                                <?php echo esc_html($tracking['tracking_number']); ?>
                            </code>
                        </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($tracking['dispatched_date'])): ?>
                        <div style="margin-bottom: 15px;">
                            <span style="color: var(--text-secondary); font-size: 14px; display: block; margin-bottom: 5px;">Dispatched</span>
                            <span style="color: var(--text-primary); font-size: 16px;">
                                <?php echo date('j M Y, g:ia', strtotime($tracking['dispatched_date'])); ?>
                            </span>
                        </div>
                    <?php endif; ?>
                </div>
                
                <?php if (!empty($tracking['tracking_url'])): ?>
                    <div style="text-align: center;">
                        <a href="<?php echo esc_url($tracking['tracking_url']); ?>" 
                           target="_blank" 
                           rel="noopener noreferrer"
                           style="display: inline-block; background: var(--signature-color); color: white; padding: 16px 32px; text-decoration: none; border-radius: 8px; font-weight: 600; font-size: 16px; transition: transform 0.2s; box-shadow: 0 4px 6px rgba(0,0,0,0.1);"
                           onmouseover="this.style.transform='translateY(-2px)'; this.style.boxShadow='0 6px 8px rgba(0,0,0,0.15)';"
                           onmouseout="this.style.transform='translateY(0)'; this.style.boxShadow='0 4px 6px rgba(0,0,0,0.1)';">
                            🚚 Track Your Package
                        </a>
                    </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            
            <!-- Order Details -->
            <div style="background: var(--secondary-bg); border: 1px solid var(--border-color); border-radius: 12px; padding: 30px; margin-bottom: 30px; overflow-x: auto;">
                <h2 style="margin-top: 0; color: var(--text-primary);">📸 Order Details</h2>
                
                <table style="width: 100%; border-collapse: collapse; min-width: 300px;">
                    <thead>
                        <tr style="border-bottom: 2px solid var(--border-color);">
                            <th style="text-align: left; padding: 12px 8px; color: var(--text-secondary); font-size: 14px;">Photo</th>
                            <th style="text-align: left; padding: 12px 8px; color: var(--text-secondary); font-size: 14px;">Details</th>
                            <th style="text-align: right; padding: 12px 8px; color: var(--text-secondary); font-size: 14px;">Price</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($order_data['items'] as $item): 
                            $size_info = $item['printType'] === 'digital' ? 'Digital Download' : $item['printSize'];
                            $framed = ($item['printType'] === 'print-framed') ? ' (Framed)' : '';
                        ?>
                        <tr style="border-bottom: 1px solid var(--border-color);">
                            <td style="padding: 15px 8px; font-size: 14px;">
                                <strong style="display: block; margin-bottom: 4px; color: var(--text-primary);"><?php echo esc_html($item['title']); ?></strong>
                                <span style="font-size: 10px; color: var(--text-secondary); font-family: monospace; word-break: break-all;">
                                    ID: <?php echo esc_html($item['uniqueName']); ?>
                                </span>
                            </td>
                            <td style="padding: 15px 8px; color: var(--text-secondary); font-size: 13px;">
                                <?php echo esc_html($size_info . $framed); ?>
                            </td>
                            <td style="padding: 15px 8px; text-align: right; font-weight: 600; font-size: 14px; white-space: nowrap; color: var(--text-primary);">
                                £<?php echo number_format($item['price'], 2); ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="2" style="padding: 12px 8px; text-align: right; font-size: 14px; color: var(--text-primary);"><strong>Subtotal:</strong></td>
                            <td style="padding: 12px 8px; text-align: right; font-size: 14px; white-space: nowrap; color: var(--text-primary);">£<?php echo number_format($order_data['totals']['subtotal'], 2); ?></td>
                        </tr>
                        <tr>
                            <td colspan="2" style="padding: 12px 8px; text-align: right; font-size: 14px; color: var(--text-primary);"><strong>Postage:</strong></td>
                            <td style="padding: 12px 8px; text-align: right; font-size: 14px; white-space: nowrap; color: var(--text-primary);">£<?php echo number_format($order_data['totals']['postage'], 2); ?></td>
                        </tr>
                        <tr style="border-top: 2px solid var(--border-color);">
                            <td colspan="2" style="padding: 12px 8px; text-align: right; font-size: 14px; color: var(--text-primary);"><strong>Total:</strong></td>
                            <td style="padding: 12px 8px; text-align: right; font-size: 16px; font-weight: 600; color: var(--signature-color); white-space: nowrap;">
                                £<?php echo number_format($order_data['totals']['total'], 2); ?>
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            
            <!-- Customer Info -->
            <div style="background: var(--secondary-bg); border-radius: 12px; padding: 25px;">
                <h3 style="margin-top: 0; color: var(--text-primary);">📧 Contact Information</h3>
                <p style="margin: 5px 0; color: var(--text-secondary);">
                    <strong style="color: var(--text-primary);">Name:</strong> <?php echo esc_html($order_data['customer']['name']); ?><br>
                    <strong style="color: var(--text-primary);">Email:</strong> <?php echo esc_html($order_data['customer']['email']); ?>
                    <?php if (!empty($order_data['customer']['phone']) || !empty($order_data['customer']['telephone'])): ?>
                        <br><strong style="color: var(--text-primary);">Phone:</strong> <?php echo esc_html($order_data['customer']['phone'] ?? $order_data['customer']['telephone']); ?>
                    <?php endif; ?>
                </p>
                
                <?php if (!empty($order_data['customer']['address']['line1'])): ?>
                    <h3 style="margin: 20px 0 10px 0; color: var(--text-primary);">📦 Delivery Address</h3>
                    <p style="margin: 5px 0; color: var(--text-secondary);">
                        <?php echo esc_html($order_data['customer']['address']['line1']); ?><br>
                        <?php if (!empty($order_data['customer']['address']['line2'])) echo esc_html($order_data['customer']['address']['line2']) . '<br>'; ?>
                        <?php echo esc_html($order_data['customer']['address']['city']); ?><br>
                        <?php echo esc_html($order_data['customer']['address']['postcode']); ?><br>
                        <?php echo esc_html($order_data['customer']['address']['country']); ?>
                    </p>
                <?php endif; ?>
            </div>
            
            <div style="text-align: center; margin-top: 40px;">
                <?php if ($from_list): ?>
                    <a href="?email=<?php echo urlencode($email); ?>&postcode=<?php echo urlencode($postcode); ?>&telephone=<?php echo urlencode($telephone); ?>" 
                       style="display: inline-block; background: var(--secondary-bg); color: var(--text-primary); padding: 12px 24px; text-decoration: none; border-radius: 6px; font-weight: 600; border: 2px solid var(--border-color); margin-right: 10px;">
                        ← Back to All Orders
                    </a>
                <?php endif; ?>
                <a href="<?php echo esc_url(get_permalink()); ?>" style="display: inline-block; color: var(--signature-color); padding: 12px 24px; text-decoration: none; font-weight: 600;">
                    Track Another Order
                </a>
            </div>
            
            <div style="text-align: center; margin-top: 20px; padding: 30px; background: var(--secondary-bg); border: 1px solid var(--signature-color); border-radius: 12px;">
                <p style="margin: 0; color: var(--text-primary); font-size: 16px;">
                    💡 <strong>Need help?</strong> Contact us if you have any questions about your order.
                </p>
                <p style="margin: 10px 0 0 0;">
                    <a href="<?php echo esc_url(home_url('/contact')); ?>" style="color: var(--signature-color); text-decoration: none; font-weight: 600;">
                        Get in Touch →
                    </a>
                </p>
            </div>
            
            <?php endif; ?>
            
        <?php else: ?>
            
            <!-- Order Not Found -->
            <div style="text-align: center; padding: 60px 20px;">
                <div style="font-size: 64px; margin-bottom: 20px;">🔍</div>
                <h1 style="font-size: 28px; color: #333; margin-bottom: 15px;">Order Not Found</h1>
                <p style="font-size: 16px; color: #666; margin-bottom: 30px;">
                    We couldn't find an order matching the provided details.<br>
                    Please check your email for the correct order tracking link.
                </p>
                <a href="<?php echo esc_url(home_url()); ?>" style="display: inline-block; background: #667eea; color: white; padding: 12px 30px; text-decoration: none; border-radius: 25px; font-weight: 600;">
                    Return Home
                </a>
            </div>
            
        <?php endif; ?>
        
    </div>
</main>

<script>
jQuery(document).ready(function($) {
    const form = $('#order-tracking-form');
    const emailInput = $('#email');
    const postcodeInput = $('#postcode');
    const telephoneInput = $('#telephone');
    const verificationError = $('#verification-error');
    const emailError = $('#email-error');
    
    // Real-time email validation
    emailInput.on('blur', function() {
        const email = $(this).val().trim();
        if (email && !isValidEmail(email)) {
            $(this).css('border-color', '#e74c3c');
            emailError.show();
        } else {
            $(this).css('border-color', 'var(--border-color)');
            emailError.hide();
        }
    });
    
    // Clear error styling on focus
    emailInput.on('focus', function() {
        $(this).css('border-color', 'var(--signature-color)');
        emailError.hide();
    });
    
    // Real-time verification field feedback
    function updateVerificationStatus() {
        const hasPostcode = postcodeInput.val().trim().length > 0;
        const hasTelephone = telephoneInput.val().trim().length > 0;
        
        if (hasPostcode) {
            postcodeInput.css('border-color', '#27ae60');
            telephoneInput.css('border-color', 'var(--border-color)');
        } else if (hasTelephone) {
            telephoneInput.css('border-color', '#27ae60');
            postcodeInput.css('border-color', 'var(--border-color)');
        } else {
            postcodeInput.css('border-color', 'var(--border-color)');
            telephoneInput.css('border-color', 'var(--border-color)');
        }
    }
    
    postcodeInput.on('input', updateVerificationStatus);
    telephoneInput.on('input', updateVerificationStatus);
    
    postcodeInput.on('focus', function() {
        $(this).css('border-color', 'var(--signature-color)');
    });
    
    telephoneInput.on('focus', function() {
        $(this).css('border-color', 'var(--signature-color)');
    });
    
    // Form validation on submit
    form.on('submit', function(e) {
        const email = emailInput.val().trim();
        const postcode = postcodeInput.val().trim();
        const telephone = telephoneInput.val().trim();
        
        // Validate email
        if (!email || !isValidEmail(email)) {
            e.preventDefault();
            emailInput.css('border-color', '#e74c3c');
            emailError.show();
            emailInput.focus();
            $('html, body').animate({
                scrollTop: emailInput.offset().top - 100
            }, 300);
            return false;
        }
        
        // Validate verification (postcode OR telephone)
        if (!postcode && !telephone) {
            e.preventDefault();
            verificationError.show();
            postcodeInput.css('border-color', '#e74c3c');
            telephoneInput.css('border-color', '#e74c3c');
            postcodeInput.focus();
            $('html, body').animate({
                scrollTop: postcodeInput.offset().top - 100
            }, 300);
            return false;
        }
        
        verificationError.hide();
    });
    
    function isValidEmail(email) {
        const re = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        return re.test(email);
    }
});
</script>

<?php get_footer(); ?>
