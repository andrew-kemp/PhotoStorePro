<?php
/**
 * Template Name: Photography Store
 * Template for displaying the photo ordering store
 */

get_header(); ?>

<main id="primary" class="main-content">
    
    <?php while (have_posts()) : the_post(); ?>
    
    <article id="page-<?php the_ID(); ?>" <?php post_class('content-section store-page'); ?>>
        <div class="page-content" style="padding: 60px 40px;">
            
            <header class="page-header">
                <h1 class="page-title"><?php the_title(); ?></h1>
                
                <?php if (has_excerpt()) : ?>
                <div class="page-excerpt">
                    <?php the_excerpt(); ?>
                </div>
                <?php endif; ?>
            </header>

            <div class="store-content">
                
                <!-- Store Controls -->
                <div class="store-controls">
                    <div class="search-filter-row">
                        <div class="search-box-container">
                            <i class="fas fa-search search-icon"></i>
                            <input type="text" id="photo-search" placeholder="Search photos..." class="photo-search-input">
                            <button id="clear-search" class="clear-search-btn" style="display: none;" title="Clear search">
                                <i class="fas fa-times"></i>
                            </button>
                            <span class="search-shortcut-hint">Press / to search</span>
                        </div>
                    </div>
                    
                    <div class="filter-buttons">
                        <button id="show-all-photos" class="filter-btn active">
                            <i class="fas fa-images"></i> All Photos
                        </button>
                        <button id="show-favorites" class="filter-btn">
                            <i class="fas fa-heart"></i> My Favorites <span id="favorites-count" style="display: none;">(0)</span>
                        </button>
                        <button id="show-most-favorited" class="filter-btn">
                            <i class="fas fa-fire"></i> Top 10 Most Favorited
                        </button>
                    </div>
                    
                    <div class="view-size-controls">
                        <label>View:</label>
                        <button class="view-size-btn" data-size="small" title="Small (4x4 grid, 16 per page)">
                            <i class="fas fa-th"></i>
                        </button>
                        <button class="view-size-btn active" data-size="medium" title="Medium (3x3 grid, 9 per page)">
                            <i class="fas fa-th-large"></i>
                        </button>
                        <button class="view-size-btn" data-size="large" title="Large (2x3 grid, 6 per page)">
                            <i class="fas fa-stop"></i>
                        </button>
                    </div>

                    <div class="photos-per-page-enhanced">
                        <label for="photos-per-page">Show:</label>
                        <select id="photos-per-page" class="photos-per-page-select">
                            <option value="10" selected>10</option>
                            <option value="20">20</option>
                            <option value="30">30</option>
                        </select>
                        <span class="per-page-label">per page</span>
                    </div>
                    <div class="photo-count">
                        <span id="photo-count-display">Showing photos</span>
                    </div>
                </div>
                
                <!-- Basket Summary -->
                <div id="basket-summary" class="basket-summary" style="display: none;">
                    <div class="basket-header">
                        <h3>Shopping Basket</h3>
                        <button id="close-basket" class="close-basket">×</button>
                    </div>
                    <div id="basket-items" class="basket-items"></div>
                    <div class="basket-total">
                        <div class="subtotal">
                            <span>Subtotal: £<span id="subtotal-amount">0.00</span></span>
                        </div>
                        <div class="postage">
                            <span>Postage: £<span id="postage-amount">0.00</span></span>
                        </div>
                        <div class="total">
                            <strong>Total: £<span id="total-amount">0.00</span></strong>
                        </div>
                    </div>
                    <div class="basket-actions">
                        <button id="clear-basket" class="clear-basket">Clear Basket</button>
                        <button id="checkout-btn" class="checkout-btn">Proceed to Checkout</button>
                    </div>
                </div>

                <!-- Floating basket button -->
                <button id="view-basket" class="view-basket-btn" style="display: none;">
                    <i class="fas fa-shopping-basket"></i>
                    <span id="basket-count">0</span>
                </button>

                <!-- Photo Gallery -->
                <div class="store-gallery">
                    <?php
                    // Get store photos from dedicated folder
                    $store_photos = get_store_photos();
                    
                    // Debug: Check what's in the database
                    global $wpdb;
                    $table_name = $wpdb->prefix . 'photo_favorites';
                    $all_records = $wpdb->get_results("SELECT * FROM $table_name");
                    echo '<!-- ALL Database records: '; var_dump($all_records); echo ' -->';
                    
                    // Get all favorite counts
                    $favorite_counts = get_all_photo_favorite_counts();
                    // Debug: Show favorite counts
                    echo '<!-- Favorite counts: '; var_dump($favorite_counts); echo ' -->';
                    
                    if (!empty($store_photos)) :
                        foreach ($store_photos as $photo) :
                                $unique_name = $photo['unique_name'];
                                    $image_title = $photo['title'];
                                    $photo_meta = get_option('store_photo_meta', array());
                                    $fav_count = isset($favorite_counts[$unique_name]) ? $favorite_counts[$unique_name] : 0;
                                    $image_caption = isset($photo_meta[$unique_name]['caption']) ? wp_unslash($photo_meta[$unique_name]['caption']) : '';
                            $image_url = $photo['url'];
                            $thumbnail_url = $photo['thumbnail_url'];
                            $full_url = $photo['full_url'];
                            $display_url = isset($photo['display_url']) ? $photo['display_url'] : $photo['full_url'];
                            ?>
                            
                            <div class="photo-item" data-image-id="<?php echo esc_attr($unique_name); ?>" data-unique-name="<?php echo esc_attr($unique_name); ?>" data-caption="<?php echo esc_attr($image_caption); ?>">
                                <div class="photo-container">
                                    <button class="favorite-btn" data-photo-id="<?php echo esc_attr($unique_name); ?>" title="Add to favorites">
                                        <i class="far fa-heart"></i>
                                    </button>
                                    <img src="<?php echo esc_url($thumbnail_url); ?>" 
                                         alt="<?php echo esc_attr($image_title); ?>" 
                                         data-full="<?php echo esc_url($full_url); ?>"
                                         data-display="<?php echo esc_url($display_url); ?>"
                                         loading="lazy">
                                    
                                    <div class="photo-overlay">
                                        <button class="view-photo" data-image="<?php echo esc_url($display_url); ?>" data-title="<?php echo esc_attr($image_title); ?>">
                                            <i class="fas fa-eye"></i> View
                                        </button>
                                        <button class="order-photo" data-image-id="<?php echo esc_attr($unique_name); ?>">
                                            <i class="fas fa-shopping-cart"></i> Order
                                        </button>
                                    </div>
                                </div>
                                
                                <div class="photo-info">
                                    <?php $display_label = !empty($image_caption) ? $image_caption : $image_title; ?>
                                    <h4><?php echo esc_html($display_label); ?></h4>
                                    <div class="favorite-count" title="<?php echo esc_attr($fav_count . ' ' . ($fav_count === 1 ? 'person has' : 'people have') . ' favorited this photo'); ?>" style="<?php echo $fav_count > 0 ? '' : 'display:none;'; ?>">
                                        <i class="fas fa-heart"></i> <?php echo esc_html($fav_count); ?>
                                    </div>
                                </div>
                            </div>
                            
                        <?php endforeach;
                    else : ?>
                        <div class="no-store-photos">
                            <p>No photos available in the store yet.</p>
                            <p><em>To add photos to your store, upload them to the <strong>/wp-content/uploads/store-photos/</strong> folder.</em></p>
                            <p><em>Supported formats: JPG, JPEG, PNG, GIF. Filename will be used as the unique photo ID.</em></p>
                        </div>
                    <?php endif; ?>
                </div>
                
                <!-- Loading Overlay -->
                <div id="gallery-loading" class="gallery-loading" style="display: none;">
                    <div class="loading-spinner">
                        <i class="fas fa-circle-notch fa-spin"></i>
                        <p>Loading photos...</p>
                    </div>
                </div>

                <!-- Pagination -->
                <div class="store-pagination">
                    <div class="pagination-info">
                        <span id="pagination-info">Showing 0 of 0 photos</span>
                    </div>
                    <div class="pagination-controls">
                        <button id="prev-page" class="pagination-btn" disabled>&laquo; Previous</button>
                        <span id="page-numbers" class="page-numbers"></span>
                        <button id="next-page" class="pagination-btn" disabled>Next &raquo;</button>
                    </div>
                </div>

                <!-- Image Modal -->
                <div id="image-modal" class="image-modal" style="display: none;">
                    <div class="modal-content">
                        <div class="modal-image-container">
                            <div class="modal-image-wrapper">
                                <img id="modal-image" src="" alt="">
                                <button class="modal-close">&times;</button>
                                <button class="modal-nav-btn prev-btn" id="modal-prev-btn">
                                    <i class="fas fa-chevron-left"></i>
                                </button>
                                <button class="modal-nav-btn next-btn" id="modal-next-btn">
                                    <i class="fas fa-chevron-right"></i>
                                </button>
                            </div>
                        </div>
                        <div class="modal-actions">
                            <div class="modal-title"></div>
                            <div class="modal-action-buttons">
                                <button id="modal-favorite-btn" class="modal-action-btn favorite-action-btn" title="Add to favorites">
                                    <i class="far fa-heart"></i> Favorite
                                </button>
                                <button id="modal-add-to-basket" class="modal-action-btn add-to-basket-btn">
                                    <i class="fas fa-shopping-cart"></i> Add to Basket
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Order Modal -->
                <div id="order-modal" class="order-modal" style="display: none;">
                    <div class="modal-content">
                        <span class="modal-close">&times;</span>
                        <h3>Order This Photo</h3>
                        
                        <div class="order-form">
                            <div class="selected-photo">
                                <img id="order-photo-preview" src="" alt="">
                                <div class="photo-details">
                                    <h4 id="order-photo-title"></h4>
                                    <p id="order-photo-id"></p>
                                </div>
                            </div>
                            
                            <div class="order-options">
                                <div class="option-group panoramic-checkbox-group" style="display: none;">
                                    <label>
                                        <input type="checkbox" id="panoramic-checkbox" name="panoramic-checkbox">
                                        This is a panoramic photo
                                    </label>
                                </div>
                                
                                <div class="option-group">
                                    <label>Print Type:</label>
                                    <select id="print-type" name="print-type">
                                        <?php 
                                        $pricing = get_store_pricing_settings();
                                        $currency = get_currency_symbol($pricing['currency']);
                                        ?>
                                        <option value="digital">Digital Download - <?php echo $currency . number_format($pricing['price_digital'], 2); ?></option>
                                        <option value="print-unframed">Print (Unframed) - <?php echo $currency . number_format($pricing['price_print_unframed'], 2); ?></option>
                                        <option value="print-framed">Print (Framed) - <?php echo $currency . number_format($pricing['price_print_unframed'] + $pricing['price_frame_addon'], 2); ?></option>
                                    </select>
                                </div>
                                
                                <div class="option-group" id="size-group">
                                    <label>Print Size:</label>
                                    <select id="print-size" name="print-size">
                                        <option value="6x4" class="standard-size">6" x 4" - <?php echo $pricing['size_6x4'] > 0 ? '+' . $currency . number_format($pricing['size_6x4'], 2) : 'No extra charge'; ?></option>
                                        <option value="8x6" class="standard-size">8" x 6" - +<?php echo $currency . number_format($pricing['size_8x6'], 2); ?></option>
                                        <option value="10x8" class="standard-size">10" x 8" - +<?php echo $currency . number_format($pricing['size_10x8'], 2); ?></option>
                                        <option value="12x8" class="standard-size">12" x 8" - +<?php echo $currency . number_format($pricing['size_12x8'], 2); ?></option>
                                        <option value="16x12" class="standard-size">16" x 12" - +<?php echo $currency . number_format($pricing['size_16x12'], 2); ?></option>
                                        <option value="20x16" class="standard-size">20" x 16" - +<?php echo $currency . number_format($pricing['size_20x16'], 2); ?></option>
                                        
                                        <!-- Panoramic sizes (hidden by default) -->
                                        <option value="12x4" class="panoramic-size" style="display:none;">12" x 4" - <?php echo $pricing['pano_size_12x4'] > 0 ? '+' . $currency . number_format($pricing['pano_size_12x4'], 2) : 'No extra charge'; ?></option>
                                        <option value="18x6" class="panoramic-size" style="display:none;">18" x 6" - +<?php echo $currency . number_format($pricing['pano_size_18x6'], 2); ?></option>
                                        <option value="24x8" class="panoramic-size" style="display:none;">24" x 8" - +<?php echo $currency . number_format($pricing['pano_size_24x8'], 2); ?></option>
                                        <option value="36x12" class="panoramic-size" style="display:none;">36" x 12" - +<?php echo $currency . number_format($pricing['pano_size_36x12'], 2); ?></option>
                                        <option value="48x16" class="panoramic-size" style="display:none;">48" x 16" - +<?php echo $currency . number_format($pricing['pano_size_48x16'], 2); ?></option>
                                    </select>
                                </div>
                                
                                <div class="price-display">
                                    <strong>Price: <?php echo $currency; ?><span id="item-price"><?php echo number_format($pricing['price_digital'], 2); ?></span></strong>
                                </div>
                                
                                <button id="add-to-basket" class="add-to-basket">Add to Basket</button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Checkout Modal -->
                <div id="checkout-modal" class="checkout-modal" style="display: none;">
                    <div class="modal-content">
                        <span class="modal-close">&times;</span>
                        <h3>Checkout</h3>
                        
                        <div class="checkout-form">
                            <div class="order-summary">
                                <h4>Order Summary</h4>
                                <div id="checkout-items"></div>
                                <div class="checkout-totals">
                                    <div>Subtotal: £<span id="checkout-subtotal">0.00</span></div>
                                    <div>Postage: £<span id="checkout-postage">0.00</span></div>
                                    <div class="checkout-total"><strong>Total: £<span id="checkout-total">0.00</span></strong></div>
                                </div>
                            </div>
                            
                            <div class="customer-details">
                                <h4>Your Details</h4>
                                <form id="checkout-form">
                                    <div class="form-row">
                                        <div class="form-group">
                                            <label for="customer-name">Full Name *</label>
                                            <input type="text" id="customer-name" name="customer-name" required>
                                        </div>
                                        <div class="form-group">
                                            <label for="customer-email">Email *</label>
                                            <input type="email" id="customer-email" name="customer-email" required>
                                        </div>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="customer-phone">Phone Number</label>
                                        <input type="tel" id="customer-phone" name="customer-phone">
                                    </div>
                                    
                                    <div id="address-section" class="address-section">
                                        <h4>Delivery Address</h4>
                                        <div class="form-group">
                                            <label for="address-line1">Address Line 1 *</label>
                                            <input type="text" id="address-line1" name="address-line1" required>
                                        </div>
                                        <div class="form-group">
                                            <label for="address-line2">Address Line 2</label>
                                            <input type="text" id="address-line2" name="address-line2">
                                        </div>
                                        <div class="form-row">
                                            <div class="form-group">
                                                <label for="address-city">City *</label>
                                                <input type="text" id="address-city" name="address-city" required>
                                            </div>
                                            <div class="form-group">
                                                <label for="address-postcode">Postcode *</label>
                                                <input type="text" id="address-postcode" name="address-postcode" required>
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label for="address-country">Country *</label>
                                            <input type="text" id="address-country" name="address-country" value="United Kingdom" required>
                                        </div>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="special-instructions">Special Instructions</label>
                                        <textarea id="special-instructions" name="special-instructions" rows="3"></textarea>
                                    </div>
                                    
                                    <div class="payment-info">
                                        <h4>Payment Information</h4>
                                        <?php 
                                        $enable_bank = get_option('order_enable_bank', '1');
                                        $enable_paypal = get_option('order_enable_paypal', '1');
                                        $enable_stripe = get_option('order_enable_stripe', '0');
                                        $stripe_pub_key = get_stripe_publishable_key();
                                        
                                        // Show Stripe payment form if enabled and configured
                                        if ($enable_stripe === '1' && !empty($stripe_pub_key)): ?>
                                            <p><strong>Payment Method:</strong> Card Payment (Secure via Stripe)</p>
                                            <p style="font-size: 14px; color: #666; margin-bottom: 20px;">💳 Your payment will be processed securely. We never see your card details.</p>
                                            
                                            <!-- Stripe Payment Element -->
                                            <div id="stripe-payment-element" style="margin: 20px 0; padding: 15px; border: 1px solid #ddd; border-radius: 6px; background: #f9f9f9; min-height: 100px;">
                                                <div style="text-align: center; padding: 20px; color: #666;">
                                                    <div class="stripe-loading">Loading payment form...</div>
                                                </div>
                                            </div>
                                            
                                            <div id="stripe-error-message" style="color: #dc3545; margin: 10px 0; display: none;"></div>
                                            
                                            <input type="hidden" id="stripe-payment-intent-id" name="stripe_payment_intent_id">
                                            <input type="hidden" id="payment-method" name="payment_method" value="stripe">
                                            
                                        <?php else: ?>
                                            <p><strong>Payment Method:</strong> 
                                            <?php 
                                            $payment_methods = array();
                                            if ($enable_bank === '1') {
                                                $payment_methods[] = 'Bank Transfer';
                                            }
                                            if ($enable_paypal === '1') {
                                                $payment_methods[] = 'PayPal';
                                            }
                                            
                                            if (count($payment_methods) > 0) {
                                                echo implode(' or ', $payment_methods);
                                            } else {
                                                echo 'Contact for payment details';
                                            }
                                            ?>
                                            </p>
                                            <p>Payment details will be provided via email after you submit this order.</p>
                                            <input type="hidden" id="payment-method" name="payment_method" value="manual">
                                        <?php endif; ?>
                                    </div>
                                    
                                    <button type="submit" id="submit-order" class="submit-order">
                                        <?php echo ($enable_stripe === '1' && !empty($stripe_pub_key)) ? 'Pay Now & Submit Order' : 'Submit Order'; ?>
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>

            </div>
            
            <div class="page-body">
                <?php 
                the_content();
                ?>
            </div>
            
        </div>
    </article>

    <?php endwhile; ?>
    
</main>

<?php 
// Load Stripe.js if Stripe is enabled
$enable_stripe = get_option('order_enable_stripe', '0');
$stripe_pub_key = get_stripe_publishable_key();

if ($enable_stripe === '1' && !empty($stripe_pub_key)): ?>
<script src="https://js.stripe.com/v3/"></script>
<script>
// Initialize Stripe
const stripe = Stripe('<?php echo esc_js($stripe_pub_key); ?>');
let elements, paymentElement, clientSecret, paymentIntentId;
let stripeInitialized = false;

console.log('Stripe script loaded, publishable key present:', '<?php echo esc_js(substr($stripe_pub_key, 0, 10)); ?>...');

// Initialize Stripe Elements when checkout modal opens
document.addEventListener('DOMContentLoaded', function() {
    console.log('DOM Content Loaded - Setting up Stripe listeners');
    
    // Method 1: Watch for checkout button click
    const checkoutBtn = document.getElementById('checkout-btn');
    if (checkoutBtn) {
        console.log('Found checkout button, adding click listener');
        checkoutBtn.addEventListener('click', function() {
            console.log('Checkout button clicked - will initialize Stripe after modal opens');
            // Wait a bit for modal to render
            setTimeout(function() {
                if (!stripeInitialized) {
                    console.log('Initializing Stripe from checkout button click');
                    initializeStripeElements();
                }
            }, 500);
        });
    } else {
        console.warn('Checkout button not found');
    }
    
    // Method 2: Watch for modal visibility using MutationObserver
    const checkoutModal = document.getElementById('checkout-modal');
    if (checkoutModal) {
        console.log('Found checkout modal, setting up observer');
        const observer = new MutationObserver(function(mutations) {
            mutations.forEach(function(mutation) {
                if (mutation.attributeName === 'style') {
                    const isVisible = checkoutModal.style.display === 'block' || 
                                     checkoutModal.style.display === '' || 
                                     window.getComputedStyle(checkoutModal).display === 'block';
                    
                    if (isVisible) {
                        console.log('Modal became visible - checking Stripe state');
                        // Reset Stripe if no active client secret (e.g., after successful payment)
                        if (!clientSecret) {
                            console.log('No active payment session, resetting Stripe state');
                            stripeInitialized = false;
                            elements = null;
                            paymentElement = null;
                        }
                        
                        if (!stripeInitialized) {
                            console.log('Initializing Stripe');
                            setTimeout(function() {
                                initializeStripeElements();
                            }, 300);
                        }
                    }
                }
            });
        });
        observer.observe(checkoutModal, { attributes: true, attributeFilter: ['style'] });
    } else {
        console.warn('Checkout modal not found');
    }
    
    // Method 3: Also try to initialize if stripe payment element already exists
    setTimeout(function() {
        const paymentContainer = document.getElementById('stripe-payment-element');
        if (paymentContainer && window.getComputedStyle(paymentContainer).display !== 'none' && !stripeInitialized) {
            console.log('Payment element is visible, initializing Stripe');
            initializeStripeElements();
        }
    }, 1000);
});

async function initializeStripeElements() {
    if (stripeInitialized) {
        console.log('Stripe already initialized, skipping');
        return;
    }
    
    stripeInitialized = true;
    console.log('=== STRIPE INITIALIZATION START ===');
    console.log('Stripe object:', stripe);
    console.log('Admin AJAX URL:', '<?php echo admin_url('admin-ajax.php'); ?>');
    
    try {
        // Show loading state
        const loadingElement = document.querySelector('.stripe-loading');
        if (loadingElement) {
            loadingElement.textContent = 'Calculating order total...';
        }
        
        // Calculate total from basket
        const totalElement = document.getElementById('checkout-total');
        console.log('Total element:', totalElement);
        
        if (!totalElement) {
            console.error('Total element not found!');
            showStripeError('Cannot find order total. Please refresh and try again.');
            return;
        }
        
        const totalText = totalElement.textContent;
        const total = parseFloat(totalText);
        
        console.log('Total text:', totalText);
        console.log('Total parsed:', total);
        
        if (total <= 0 || isNaN(total)) {
            console.error('Invalid total:', total);
            showStripeError('Invalid order total: £' + totalText);
            return;
        }
        
        if (loadingElement) {
            loadingElement.textContent = 'Creating payment session...';
        }
        
        // Create Payment Intent
        console.log('Making AJAX request to create payment intent...');
        console.log('Request data:', {
            action: 'create_stripe_payment_intent',
            security: '<?php echo wp_create_nonce('store_checkout'); ?>',
            total: total
        });
        
        const response = await fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: new URLSearchParams({
                action: 'create_stripe_payment_intent',
                security: '<?php echo wp_create_nonce('store_checkout'); ?>',
                total: total
            })
        });
        
        console.log('Response status:', response.status);
        
        if (!response.ok) {
            console.error('HTTP error! status:', response.status);
            const errorText = await response.text();
            console.error('Error response:', errorText);
            showStripeError('Server error: Unable to create payment session (HTTP ' + response.status + ')');
            stripeInitialized = false;
            return;
        }
        
        const data = await response.json();
        console.log('Payment Intent response:', data);
        
        if (!data.success) {
            console.error('Payment Intent creation failed:', data.data);
            showStripeError(data.data?.message || 'Failed to create payment session. Please try again.');
            stripeInitialized = false;
            return;
        }
        
        clientSecret = data.data.clientSecret;
        paymentIntentId = data.data.paymentIntentId;
        console.log('Client secret obtained:', clientSecret ? 'YES' : 'NO');
        console.log('Payment Intent ID:', paymentIntentId);
        
        if (!clientSecret) {
            console.error('No client secret in response');
            showStripeError('Failed to initialize payment session');
            stripeInitialized = false;
            return;
        }
        
        document.getElementById('stripe-payment-intent-id').value = paymentIntentId;
        
        console.log('Payment intent created successfully');
        console.log('Payment intent ID:', paymentIntentId);
        console.log('Client secret:', clientSecret ? 'Present' : 'Missing');
        
        if (loadingElement) {
            loadingElement.textContent = 'Loading payment form...';
        }
        
        // Create Stripe Elements
        console.log('Creating Stripe Elements...');
        elements = stripe.elements({
            clientSecret: clientSecret,
            appearance: {
                theme: 'stripe',
                variables: {
                    colorPrimary: '#667eea',
                }
            }
        });
        
        // Create and mount Payment Element
        console.log('Creating payment element...');
        paymentElement = elements.create('payment');
        
        // Clear loading message
        const container = document.getElementById('stripe-payment-element');
        container.innerHTML = '';
        
        console.log('Mounting payment element...');
        paymentElement.mount('#stripe-payment-element');
        console.log('Payment element mounted');
        
        paymentElement.on('ready', function() {
            console.log('Payment element ready - form is now visible');
            document.getElementById('stripe-payment-element').style.background = 'white';
        });
        
        paymentElement.on('change', function(event) {
            if (event.error) {
                showStripeError(event.error.message);
            } else {
                hideStripeError();
            }
        });
        
        console.log('=== STRIPE INITIALIZATION COMPLETE ===');
        
    } catch (error) {
        console.error('=== STRIPE INITIALIZATION ERROR ===');
        console.error('Error type:', error.name);
        console.error('Error message:', error.message);
        console.error('Error stack:', error.stack);
        showStripeError('Failed to load payment form: ' + error.message);
    }
}

function showStripeError(message) {
    const errorDiv = document.getElementById('stripe-error-message');
    errorDiv.textContent = message;
    errorDiv.style.display = 'block';
}

function hideStripeError() {
    const errorDiv = document.getElementById('stripe-error-message');
    errorDiv.style.display = 'none';
}

// Override form submission to handle Stripe payment - use capture phase to run FIRST
document.addEventListener('DOMContentLoaded', function() {
    const checkoutForm = document.getElementById('checkout-form');
    if (checkoutForm) {
        checkoutForm.addEventListener('submit', async function(event) {
            const paymentMethod = document.getElementById('payment-method').value;
            
            // Only handle Stripe payments here
            if (paymentMethod !== 'stripe') {
                console.log('Not Stripe payment, allowing store.js to handle');
                return; // Let the store.js handler process it
            }
            
            // Handle Stripe payment
            event.preventDefault();
            event.stopPropagation();
            event.stopImmediatePropagation();
            
            console.log('Processing Stripe payment...');
            if (!elements || !paymentElement) {
                showStripeError('Payment form not initialized. Please refresh the page and try again.');
                return;
            }
            
            hideStripeError();
            const submitButton = document.getElementById('submit-order');
            const originalButtonText = submitButton.textContent;
            submitButton.disabled = true;
            submitButton.textContent = 'Processing Payment...';
            
            try {
                // Confirm the payment
                const { error: submitError } = await elements.submit();
                if (submitError) {
                    showStripeError(submitError.message);
                    submitButton.disabled = false;
                    submitButton.textContent = originalButtonText;
                    return;
                }
                
                console.log('Confirming payment...');
                const { error, paymentIntent } = await stripe.confirmPayment({
                    elements,
                    clientSecret,
                    confirmParams: {
                        return_url: window.location.href,
                    },
                    redirect: 'if_required'
                });
                
                if (error) {
                    console.error('Payment confirmation error:', error);
                    console.error('Error type:', error.type);
                    console.error('Error code:', error.code);
                    console.error('Error message:', error.message);
                    console.error('Error decline code:', error.decline_code);
                    
                    let errorMessage = error.message;
                    if (error.type === 'card_error') {
                        errorMessage = 'Card Error: ' + error.message;
                    } else if (error.type === 'validation_error') {
                        errorMessage = 'Please check your payment details: ' + error.message;
                    }
                    
                    showStripeError(errorMessage);
                    submitButton.disabled = false;
                    submitButton.textContent = originalButtonText;
                    return;
                }
                
                console.log('Payment status:', paymentIntent.status);
                if (paymentIntent.status === 'succeeded') {
                    // Payment successful! Now create the order
                    submitButton.textContent = 'Creating Order...';
                    
                    // Collect order data
                    const orderData = collectOrderData();
                    
                    console.log('Confirming payment on server with Payment Intent ID:', paymentIntent.id);
                    // Confirm payment and create order
                    const response = await fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                        },
                        body: new URLSearchParams({
                            action: 'confirm_stripe_payment',
                            security: '<?php echo wp_create_nonce('store_checkout'); ?>',
                            payment_intent_id: paymentIntent.id,
                            order_data: JSON.stringify(orderData)
                        })
                    });
                    
                    const result = await response.json();
                    console.log('Order creation result:', result);
                    
                    if (result.success) {
                        // Clear basket and all related state
                        localStorage.removeItem('photoBasket');
                        localStorage.removeItem('basketUpdateTimestamp');
                        
                        // Clear payment intent
                        clientSecret = null;
                        paymentIntentId = null;
                        
                        // Update basket count display using store.js function
                        if (typeof window.storeUpdateBasketDisplay === 'function') {
                            window.storeUpdateBasketDisplay();
                        }
                        
                        // Show success modal
                        showPaymentSuccessModal(result.data.order_id, orderData.customer.email);
                    } else {
                        showStripeError(result.data.message || 'Failed to create order');
                        submitButton.disabled = false;
                        submitButton.textContent = originalButtonText;
                    }
                }
                
            } catch (error) {
                console.error('Payment error:', error);
                showStripeError('An error occurred processing your payment. Please try again.');
                submitButton.disabled = false;
                submitButton.textContent = originalButtonText;
            }
        }, true); // Use capture phase to ensure we intercept before other handlers
    }
});

function showPaymentSuccessModal(orderId, customerEmail) {
    // Create modal overlay
    const modal = document.createElement('div');
    modal.id = 'payment-success-modal';
    modal.style.cssText = 'position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.7); display: flex; align-items: center; justify-content: center; z-index: 10000; animation: fadeIn 0.3s;';
    
    const modalContent = document.createElement('div');
    modalContent.style.cssText = 'background: white; padding: 40px; border-radius: 16px; max-width: 500px; width: 90%; text-align: center; box-shadow: 0 10px 50px rgba(0,0,0,0.3); animation: slideUp 0.3s;';
    
    modalContent.innerHTML = `
        <style>
            @keyframes fadeIn {
                from { opacity: 0; }
                to { opacity: 1; }
            }
            @keyframes slideUp {
                from { transform: translateY(50px); opacity: 0; }
                to { transform: translateY(0); opacity: 1; }
            }
            @keyframes checkmark {
                0% { transform: scale(0) rotate(45deg); }
                50% { transform: scale(1.2) rotate(45deg); }
                100% { transform: scale(1) rotate(45deg); }
            }
            .success-checkmark {
                width: 80px;
                height: 80px;
                margin: 0 auto 20px;
                border-radius: 50%;
                display: block;
                stroke-width: 3;
                stroke: #4CAF50;
                stroke-miterlimit: 10;
                box-shadow: inset 0 0 0 #4CAF50;
                animation: checkmark 0.6s cubic-bezier(0.65, 0, 0.45, 1) forwards;
            }
            .success-checkmark circle {
                stroke-dasharray: 166;
                stroke-dashoffset: 166;
                stroke-width: 3;
                stroke-miterlimit: 10;
                stroke: #4CAF50;
                fill: #f0f9ff;
                animation: stroke 0.6s cubic-bezier(0.65, 0, 0.45, 1) forwards;
            }
            .success-checkmark path {
                transform-origin: 50% 50%;
                stroke-dasharray: 48;
                stroke-dashoffset: 48;
                animation: stroke 0.3s cubic-bezier(0.65, 0, 0.45, 1) 0.3s forwards;
            }
            @keyframes stroke {
                100% { stroke-dashoffset: 0; }
            }
            .success-button {
                display: inline-block;
                padding: 14px 28px;
                margin: 10px 5px;
                border: none;
                border-radius: 8px;
                font-size: 16px;
                font-weight: 600;
                cursor: pointer;
                transition: all 0.3s;
                text-decoration: none;
            }
            .btn-primary {
                background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                color: white;
            }
            .btn-primary:hover {
                transform: translateY(-2px);
                box-shadow: 0 5px 20px rgba(102, 126, 234, 0.4);
            }
            .btn-secondary {
                background: #f5f5f5;
                color: #333;
            }
            .btn-secondary:hover {
                background: #e0e0e0;
            }
        </style>
        <svg class="success-checkmark" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 52 52">
            <circle cx="26" cy="26" r="25" fill="none"/>
            <path fill="none" d="M14.1 27.2l7.1 7.2 16.7-16.8"/>
        </svg>
        <h2 style="color: #28a745; margin: 0 0 10px 0; font-size: 28px;">✅ Payment Successful!</h2>
        <p style="color: #666; font-size: 16px; margin: 0 0 10px 0;">Thank you for your order!</p>
        <div style="background: #f0f9ff; padding: 20px; border-radius: 10px; margin: 20px 0;">
            <p style="margin: 5px 0; font-size: 18px; color: #333;"><strong>Order Number:</strong></p>
            <p style="margin: 5px 0; font-size: 24px; color: #667eea; font-weight: bold; font-family: monospace;">${orderId}</p>
        </div>
        <p style="color: #666; font-size: 14px; line-height: 1.6;">📧 A confirmation email has been sent to<br><strong>${customerEmail}</strong></p>
        <p style="color: #666; font-size: 14px; margin: 20px 0;">Your order is now being processed and you'll receive another email when it's dispatched.</p>
        <div style="margin-top: 30px;">
            <a href="<?php echo home_url('/order-status'); ?>?email=${encodeURIComponent(customerEmail)}" class="success-button btn-primary">📦 Track My Order</a>
            <a href="<?php echo home_url('/buy-prints'); ?>" class="success-button btn-secondary">🛍️ Return to Store</a>
        </div>
    `;
    
    modal.appendChild(modalContent);
    document.body.appendChild(modal);
    
    // Prevent background scrolling
    document.body.style.overflow = 'hidden';
    
    // Close checkout modal if open
    const checkoutModal = document.getElementById('checkout-modal');
    if (checkoutModal) {
        checkoutModal.style.display = 'none';
    }
}

function collectOrderData() {
    // Get basket data
    const basket = JSON.parse(localStorage.getItem('photoBasket') || '[]');
    
    // Get form data
    const form = document.getElementById('checkout-form');
    const formData = new FormData(form);
    
    // Calculate totals
    const subtotal = parseFloat(document.getElementById('checkout-subtotal').textContent);
    const postage = parseFloat(document.getElementById('checkout-postage').textContent);
    const total = parseFloat(document.getElementById('checkout-total').textContent);
    
    return {
        items: basket,
        customer: {
            name: formData.get('customer-name'),
            email: formData.get('customer-email'),
            phone: formData.get('customer-phone'),
            address: {
                line1: formData.get('address-line1'),
                line2: formData.get('address-line2'),
                city: formData.get('address-city'),
                postcode: formData.get('address-postcode'),
                country: formData.get('address-country')
            }
        },
        specialInstructions: formData.get('special-instructions'),
        totals: {
            subtotal: subtotal,
            postage: postage,
            total: total
        },
        status: 'processing'
    };
}
</script>
<?php endif; ?>

<?php get_footer(); ?>