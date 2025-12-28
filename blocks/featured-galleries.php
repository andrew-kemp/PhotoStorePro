<?php
/**
 * Featured Galleries Block
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Register Featured Galleries Block
 */
function register_featured_galleries_block() {
    // Register the block
    register_block_type('andykemp/featured-galleries', array(
        'attributes' => array(
            'title' => array(
                'type' => 'string',
                'default' => 'Latest Galleries'
            ),
            'subtitle' => array(
                'type' => 'string',
                'default' => 'Discover my most recent photographic work'
            ),
            'numberOfGalleries' => array(
                'type' => 'number',
                'default' => 3
            ),
            'parentPage' => array(
                'type' => 'number',
                'default' => 0
            ),
            'showButton' => array(
                'type' => 'boolean',
                'default' => true
            ),
            'buttonText' => array(
                'type' => 'string',
                'default' => 'View All Galleries'
            ),
            'buttonUrl' => array(
                'type' => 'string',
                'default' => ''
            )
        ),
        'render_callback' => 'render_featured_galleries_block'
    ));
}
add_action('init', 'register_featured_galleries_block');

/**
 * Render Featured Galleries Block
 */
function render_featured_galleries_block($attributes) {
    $title = $attributes['title'] ?? 'Latest Galleries';
    $subtitle = $attributes['subtitle'] ?? 'Discover my most recent photographic work';
    $number = $attributes['numberOfGalleries'] ?? 3;
    $parent_page = $attributes['parentPage'] ?? 0;
    $show_button = $attributes['showButton'] ?? true;
    $button_text = $attributes['buttonText'] ?? 'View All Galleries';
    $button_url = $attributes['buttonUrl'] ?? home_url('/galleries/');

    ob_start();
    ?>
    
    <div style="max-width: 1200px; margin: 0 auto;">
        <header class="page-header">
            <h1 class="page-title"><?php echo esc_html($title); ?></h1>
            
            <?php if ($subtitle) : ?>
            <div class="page-intro">
                <p><?php echo esc_html($subtitle); ?></p>
            </div>
            <?php endif; ?>
        </header>

        <div class="featured-galleries" style="display: grid; grid-template-columns: repeat(3, minmax(320px, 400px)); gap: 2rem; padding: 2rem 0; justify-items: center; justify-content: center;">
    <?php
    // Simple query like page-galleries.php
    $galleries_query = new WP_Query(array(
        'post_type' => 'page',
        'post_parent' => $parent_page,
        'posts_per_page' => $number,
        'orderby' => 'menu_order title',
        'order' => 'ASC',
        'post_status' => 'publish'
    ));

    if ($galleries_query->have_posts()) :
        while ($galleries_query->have_posts()) : $galleries_query->the_post(); ?>
                <div class="gallery-card">
                    <a href="<?php the_permalink(); ?>" class="gallery-card-link">
                        <div class="gallery-card-image">
                            <?php if (has_post_thumbnail()) : ?>
                                <?php the_post_thumbnail('large', array('class' => 'gallery-thumbnail-img')); ?>
                            <?php else : ?>
                                <div class="gallery-card-placeholder">
                                    <i class="fas fa-camera"></i>
                                    <span>No Image</span>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="gallery-card-content">
                            <div class="gallery-card-title"><?php the_title(); ?></div>
                            <?php if (has_excerpt()) : ?>
                                <div class="gallery-card-description"><?php echo get_the_excerpt(); ?></div>
                            <?php else : ?>
                                <div class="gallery-card-description">Explore this collection of photographs.</div>
                            <?php endif; ?>
                        </div>
                    </a>
                </div>
            <?php endwhile;
            wp_reset_postdata();
        else : ?>
            <div class="no-galleries">
                <h3>Getting Started</h3>
                <p>To display your photo galleries here, create new pages and set this page as their parent.</p>
            </div>
        <?php endif; ?>
    </div>
    </div>
    
    <?php
    return ob_get_clean();
}

/**
 * Enqueue Block Editor Assets
 */
function featured_galleries_block_editor_assets() {
    wp_enqueue_script(
        'featured-galleries-block',
        get_template_directory_uri() . '/assets/js/featured-galleries-block.js',
        array('wp-blocks', 'wp-element', 'wp-editor', 'wp-components', 'wp-i18n'),
        '1.0.0',
        true
    );

    // Localize script with pages data for parent page selection
    $pages = get_pages(array('sort_column' => 'post_title'));
    $pages_data = array();
    $pages_data[] = array('value' => 0, 'label' => 'All pages (auto-detect galleries)');
    
    foreach ($pages as $page) {
        $pages_data[] = array(
            'value' => $page->ID,
            'label' => $page->post_title
        );
    }
    
    wp_localize_script('featured-galleries-block', 'featuredGalleriesData', array(
        'pages' => $pages_data
    ));
}
add_action('enqueue_block_editor_assets', 'featured_galleries_block_editor_assets');

/**
 * Register Latest Photos Block
 */
function register_latest_photos_block() {
    register_block_type('andykemp/latest-photos', array(
        'attributes' => array(
            'title' => array(
                'type' => 'string',
                'default' => 'Latest Photos'
            ),
            'subtitle' => array(
                'type' => 'string',
                'default' => 'Explore my most recent photography'
            ),
            'numberOfPhotos' => array(
                'type' => 'number',
                'default' => 6
            ),
            'showButton' => array(
                'type' => 'boolean',
                'default' => true
            ),
            'buttonText' => array(
                'type' => 'string',
                'default' => 'View All Photos'
            ),
            'buttonUrl' => array(
                'type' => 'string',
                'default' => ''
            )
        ),
        'render_callback' => 'render_latest_photos_block'
    ));
}
add_action('init', 'register_latest_photos_block');

/**
 * Render Latest Photos Block
 */
function render_latest_photos_block($attributes) {
    $title = $attributes['title'] ?? 'Latest Photos';
    $subtitle = $attributes['subtitle'] ?? 'Explore my most recent photography';
    $number = max(3, intval($attributes['numberOfPhotos'] ?? 6));
    $show_button = $attributes['showButton'] ?? true;
    $button_text = $attributes['buttonText'] ?? 'View All Photos';
    $button_url = $attributes['buttonUrl'] ?? home_url('/portfolio/');

    // Get photos from filesystem using existing function
    $all_photos = get_store_photos();
    
    // Sort by upload time (most recent first) and limit
    usort($all_photos, function($a, $b) {
        return $b['upload_time'] - $a['upload_time'];
    });
    
    $photos = array_slice($all_photos, 0, $number);

    ob_start();
    $unique_id = 'carousel-' . uniqid();
    ?>
    
    <div class="latest-photos-block" style="max-width: 1400px; margin: 0 auto; padding: 3rem 1rem;">
        <header class="page-header" style="text-align: center; margin-bottom: 3rem;">
            <h1 class="page-title" style="font-size: 2.5rem; color: var(--text-primary); margin-bottom: 1rem;"><?php echo esc_html($title); ?></h1>
            
            <?php if ($subtitle) : ?>
            <div class="page-intro" style="max-width: 600px; margin: 0 auto; color: var(--text-secondary); font-size: 1.1rem;">
                <p><?php echo esc_html($subtitle); ?></p>
            </div>
            <?php endif; ?>
        </header>

        <div class="photos-carousel-wrapper" style="position: relative; margin-bottom: 2rem;">
            <div class="photos-carousel" id="<?php echo $unique_id; ?>" style="display: flex; overflow-x: auto; scroll-behavior: smooth; gap: 2rem; padding: 1rem 0; scroll-snap-type: x mandatory; -webkit-overflow-scrolling: touch; scrollbar-width: none; -ms-overflow-style: none;">
            <?php if (!empty($photos)) :
                foreach ($photos as $index => $photo) : 
                    $thumbnail_url = esc_url($photo['thumbnail_url']);
                    $display_url = esc_url($photo['display_url']); // Watermarked version
                    $title_text = esc_html($photo['title']);
                    $unique_name = esc_attr($photo['unique_name']);
                    
                    // Get caption from photo meta
                    $photo_meta = get_option('store_photo_meta', array());
                    $caption = isset($photo_meta[$unique_name]['caption']) ? wp_unslash($photo_meta[$unique_name]['caption']) : $title_text;
                    ?>
                    <div class="photo-item" data-index="<?php echo $index; ?>" data-image-id="<?php echo $unique_name; ?>" data-caption="<?php echo esc_attr($caption); ?>" style="flex: 0 0 350px; scroll-snap-align: start;">
                        <div class="photo-container" style="position: relative; overflow: hidden;">
                            <img src="<?php echo $thumbnail_url; ?>" 
                                 alt="<?php echo $title_text; ?>" 
                                 data-display="<?php echo $display_url; ?>"
                                 loading="lazy" 
                                 style="width: 100%; aspect-ratio: 4/3; object-fit: cover; display: block; margin: 0;">
                            
                            <div class="photo-overlay" style="position: absolute; inset: 0; background: rgba(0,0,0,0.7); display: flex; align-items: center; justify-content: center; gap: 1rem; opacity: 0; transition: opacity 0.3s ease;">
                                <button class="view-photo" data-image="<?php echo $display_url; ?>" data-title="<?php echo esc_attr($caption); ?>" style="background: #4a90e2; color: white; border: none; padding: 10px 15px; border-radius: 25px; cursor: pointer; font-size: 14px; font-weight: 500; display: flex; align-items: center; gap: 8px; transition: all 0.3s ease;">
                                    <i class="fas fa-eye"></i> View
                                </button>
                            </div>
                        </div>
                        
                        <div class="photo-info" style="padding: 1rem 0; text-align: center;">
                            <h4 style="color: var(--text-primary); margin: 0; font-size: 1.1rem;"><?php echo esc_html($caption); ?></h4>
                        </div>
                    </div>
                <?php endforeach;
        else : ?>
                <div style="flex: 0 0 100%; text-align: center; padding: 3rem;">
                    <p style="color: var(--text-secondary);">No photos available yet.</p>
                </div>
        <?php endif; ?>
            </div>
            
            <?php if (!empty($photos) && count($photos) > 1) : ?>
            <!-- Carousel Navigation -->
            <button class="carousel-prev" onclick="document.getElementById('<?php echo $unique_id; ?>').scrollBy({left: -370, behavior: 'smooth'})" style="position: absolute; left: -20px; top: 50%; transform: translateY(-50%); background: var(--surface-color); border: 2px solid var(--border-color); border-radius: 50%; width: 50px; height: 50px; cursor: pointer; font-size: 24px; color: var(--text-primary); display: flex; align-items: center; justify-content: center; z-index: 10; transition: all 0.3s;">‹</button>
            <button class="carousel-next" onclick="document.getElementById('<?php echo $unique_id; ?>').scrollBy({left: 370, behavior: 'smooth'})" style="position: absolute; right: -20px; top: 50%; transform: translateY(-50%); background: var(--surface-color); border: 2px solid var(--border-color); border-radius: 50%; width: 50px; height: 50px; cursor: pointer; font-size: 24px; color: var(--text-primary); display: flex; align-items: center; justify-content: center; z-index: 10; transition: all 0.3s;">›</button>
            <?php endif; ?>
        </div>

        <?php if ($show_button && $button_url) : ?>
        <div style="text-align: center; margin-top: 2rem;">
            <a href="<?php echo esc_url($button_url); ?>" class="button primary-button" style="display: inline-block; padding: 1rem 2rem; background: var(--accent-color); color: white; text-decoration: none; border-radius: 4px; font-weight: 600; transition: all 0.3s ease;"><?php echo esc_html($button_text); ?></a>
        </div>
        <?php endif; ?>
    </div>
    
    <style>
    /* Hide scrollbar */
    .photos-carousel::-webkit-scrollbar {
        display: none;
    }
    
    /* Hover effect for photo overlay */
    .photo-item:hover .photo-overlay {
        opacity: 1 !important;
    }
    
    .photo-container {
        position: relative;
    }
    
    .view-photo:hover {
        background: var(--signature-hover) !important;
        transform: translateY(-2px);
    }
    </style>
    
    <script>
    (function() {
        const carouselId = '<?php echo $unique_id; ?>';
        const carousel = document.getElementById(carouselId);
        if (!carousel) return;
        
        const items = carousel.querySelectorAll('.photo-item');
        if (!items.length) return;
        
        // Create lightbox (same structure as store page)
        const modal = document.createElement('div');
        modal.id = 'image-modal';
        modal.className = 'image-modal';
        modal.style.cssText = 'display:none;position:fixed;inset:0;background:rgba(0,0,0,0.95);z-index:10000;align-items:center;justify-content:center;';
        
        const modalContent = document.createElement('div');
        modalContent.className = 'modal-content';
        modalContent.style.cssText = 'position:relative;background:#fff;border-radius:12px;padding:30px;max-width:90vw;max-height:95vh;display:flex;flex-direction:column;';
        
        const closeBtn = document.createElement('span');
        closeBtn.className = 'modal-close';
        closeBtn.textContent = '×';
        closeBtn.style.cssText = 'position:absolute;top:10px;right:15px;background:rgba(0,0,0,0.5);border:none;color:white;font-size:30px;cursor:pointer;z-index:3;width:40px;height:40px;border-radius:50%;display:flex;align-items:center;justify-content:center;';
        
        const navContainer = document.createElement('div');
        navContainer.className = 'modal-nav-container';
        navContainer.style.cssText = 'position:absolute;top:50%;left:0;right:0;transform:translateY(-50%);display:flex;justify-content:space-between;z-index:2;pointer-events:none;';
        
        const prevBtn = document.createElement('button');
        prevBtn.className = 'modal-nav-btn prev-btn';
        prevBtn.innerHTML = '<i class="fas fa-chevron-left"></i>';
        prevBtn.style.cssText = 'background:rgba(0,0,0,0.7);color:white;border:2px solid rgba(255,255,255,0.3);width:60px;height:60px;border-radius:50%;cursor:pointer;display:flex;align-items:center;justify-content:center;font-size:24px;margin-left:15px;pointer-events:auto;transition:all 0.3s;';
        
        const nextBtn = document.createElement('button');
        nextBtn.className = 'modal-nav-btn next-btn';
        nextBtn.innerHTML = '<i class="fas fa-chevron-right"></i>';
        nextBtn.style.cssText = 'background:rgba(0,0,0,0.7);color:white;border:2px solid rgba(255,255,255,0.3);width:60px;height:60px;border-radius:50%;cursor:pointer;display:flex;align-items:center;justify-content:center;font-size:24px;margin-right:15px;pointer-events:auto;transition:all 0.3s;';
        
        navContainer.appendChild(prevBtn);
        navContainer.appendChild(nextBtn);
        
        const imageContainer = document.createElement('div');
        imageContainer.className = 'modal-image-container';
        imageContainer.style.cssText = 'display:flex;align-items:center;justify-content:center;flex:1;min-height:0;width:100%;';
        
        const img = document.createElement('img');
        img.id = 'modal-image';
        img.style.cssText = 'max-width:100%;max-height:calc(95vh - 120px);width:auto;height:auto;display:block;box-shadow:0 4px 20px rgba(0,0,0,0.1);border:4px solid #fff;background:#fff;padding:2px;object-fit:contain;';
        
        const modalActions = document.createElement('div');
        modalActions.className = 'modal-actions';
        modalActions.style.cssText = 'margin-top:15px;text-align:center;padding:0 10px;flex-shrink:0;';
        
        const titleDiv = document.createElement('div');
        titleDiv.className = 'modal-title';
        titleDiv.style.cssText = 'color:#333;font-size:18px;font-weight:600;margin-bottom:10px;';
        
        imageContainer.appendChild(img);
        modalActions.appendChild(titleDiv);
        modalContent.appendChild(closeBtn);
        modalContent.appendChild(navContainer);
        modalContent.appendChild(imageContainer);
        modalContent.appendChild(modalActions);
        modal.appendChild(modalContent);
        document.body.appendChild(modal);
        
        let currentIndex = 0;
        
        function showModal(index) {
            if (index < 0 || index >= items.length) return;
            const item = items[index];
            const imgEl = item.querySelector('img');
            const displayUrl = imgEl.getAttribute('data-display');
            const caption = item.getAttribute('data-caption');
            img.src = displayUrl;
            titleDiv.textContent = caption;
            modal.style.display = 'flex';
            currentIndex = index;
            document.body.style.overflow = 'hidden';
        }
        
        function hideModal() {
            modal.style.display = 'none';
            document.body.style.overflow = '';
        }
        
        // View button click
        items.forEach((item, idx) => {
            const viewBtn = item.querySelector('.view-photo');
            if (viewBtn) {
                viewBtn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    showModal(idx);
                });
            }
        });
        
        closeBtn.addEventListener('click', hideModal);
        modal.addEventListener('click', (e) => { if (e.target === modal) hideModal(); });
        prevBtn.addEventListener('click', () => showModal(currentIndex - 1));
        nextBtn.addEventListener('click', () => showModal(currentIndex + 1));
        
        document.addEventListener('keydown', (e) => {
            if (modal.style.display !== 'flex') return;
            if (e.key === 'Escape') hideModal();
            if (e.key === 'ArrowLeft') showModal(currentIndex - 1);
            if (e.key === 'ArrowRight') showModal(currentIndex + 1);
        });
    })();
    </script>
    
    <?php
    return ob_get_clean();
}

/**
 * Enqueue Latest Photos Block Editor Assets
 */
function latest_photos_block_editor_assets() {
    wp_enqueue_script(
        'latest-photos-block',
        get_template_directory_uri() . '/assets/js/latest-photos-block.js',
        array('wp-blocks', 'wp-element', 'wp-editor', 'wp-components', 'wp-i18n'),
        '1.0.0',
        true
    );
}
add_action('enqueue_block_editor_assets', 'latest_photos_block_editor_assets');

/**
 * Register Recent Ordered Photos Block
 */
function register_recent_ordered_photos_block() {
    register_block_type('andykemp/recent-ordered-photos', array(
        'attributes' => array(
            'title' => array(
                'type' => 'string',
                'default' => 'Recently Ordered'
            ),
            'subtitle' => array(
                'type' => 'string',
                'default' => 'Photos that customers love'
            ),
            'numberOfPhotos' => array(
                'type' => 'number',
                'default' => 3
            )
        ),
        'render_callback' => 'render_recent_ordered_photos_block'
    ));
}
add_action('init', 'register_recent_ordered_photos_block');

/**
 * Render Recent Ordered Photos Block
 */
function render_recent_ordered_photos_block($attributes) {
    global $wpdb;
    
    $title = $attributes['title'] ?? 'Recently Ordered';
    $subtitle = $attributes['subtitle'] ?? 'Photos that customers love';
    $number = max(1, min(5, intval($attributes['numberOfPhotos'] ?? 3)));

    // Get unique photo IDs from recent orders
    $table_name = $wpdb->prefix . 'photo_orders';
    $recent_orders = $wpdb->get_results(
        "SELECT order_data FROM $table_name 
         WHERE status != 'cancelled' 
         AND deleted = 0 
         ORDER BY created_at DESC 
         LIMIT 50"
    );

    $photo_ids = array();
    foreach ($recent_orders as $order) {
        $order_data = json_decode($order->order_data, true);
        if (isset($order_data['items']) && is_array($order_data['items'])) {
            foreach ($order_data['items'] as $item) {
                // Check for uniqueName field (the actual photo ID)
                if (isset($item['uniqueName'])) {
                    $photo_ids[] = $item['uniqueName'];
                }
            }
        }
    }

    // Remove duplicates, preserve order
    $photo_ids = array_values(array_unique($photo_ids));
    $photo_ids = array_slice($photo_ids, 0, $number);

    // Get all photos
    $all_photos = get_store_photos();
    $photos_map = array();
    foreach ($all_photos as $photo) {
        $photos_map[$photo['unique_name']] = $photo;
    }

    // Build the selected photos array
    $photos = array();
    foreach ($photo_ids as $photo_id) {
        if (isset($photos_map[$photo_id])) {
            $photos[] = $photos_map[$photo_id];
        }
    }

    if (empty($photos)) {
        return '<div style="padding: 2rem; text-align: center; color: #999;"><p>No ordered photos yet.</p></div>';
    }

    ob_start();
    $unique_id = 'recent-ordered-' . uniqid();
    ?>
    
    <div class="recent-ordered-photos-block" style="max-width: 1400px; margin: 0 auto; padding: 3rem 1rem;">
        <header class="page-header" style="text-align: center; margin-bottom: 3rem;">
            <h2 class="page-title" style="font-size: 2.5rem; color: var(--text-primary); margin-bottom: 1rem;"><?php echo esc_html($title); ?></h2>
            
            <?php if ($subtitle) : ?>
            <div class="page-intro" style="max-width: 600px; margin: 0 auto; color: var(--text-secondary); font-size: 1.1rem;">
                <p><?php echo esc_html($subtitle); ?></p>
            </div>
            <?php endif; ?>
        </header>

        <div class="photos-carousel-wrapper" style="position: relative; margin-bottom: 2rem;">
            <div class="photos-carousel" id="<?php echo $unique_id; ?>" style="display: flex; overflow-x: auto; scroll-behavior: smooth; gap: 2rem; padding: 1rem 0; scroll-snap-type: x mandatory; -webkit-overflow-scrolling: touch; scrollbar-width: none; -ms-overflow-style: none;">
        <?php if (!empty($photos)) :
                foreach ($photos as $index => $photo) : 
                    $thumbnail_url = esc_url($photo['thumbnail_url']);
                    $display_url = esc_url($photo['display_url']);
                    $title_text = esc_html($photo['title']);
                    $unique_name = esc_attr($photo['unique_name']);
                    
                    $photo_meta = get_option('store_photo_meta', array());
                    $caption = isset($photo_meta[$unique_name]['caption']) ? wp_unslash($photo_meta[$unique_name]['caption']) : $title_text;
                    ?>
                    <div class="photo-item" data-index="<?php echo $index; ?>" data-image-id="<?php echo $unique_name; ?>" data-caption="<?php echo esc_attr($caption); ?>" style="flex: 0 0 350px; scroll-snap-align: start;">
                        <div class="photo-container" style="position: relative; overflow: hidden;">
                            <img src="<?php echo $thumbnail_url; ?>" 
                                 alt="<?php echo $title_text; ?>" 
                                 data-display="<?php echo $display_url; ?>"
                                 loading="lazy" 
                                 style="width: 100%; aspect-ratio: 4/3; object-fit: cover; display: block; margin: 0;">
                            
                            <div class="photo-overlay" style="position: absolute; inset: 0; background: rgba(0,0,0,0.7); display: flex; align-items: center; justify-content: center; gap: 1rem; opacity: 0; transition: opacity 0.3s ease;">
                                <button class="view-photo" data-image="<?php echo $display_url; ?>" data-title="<?php echo esc_attr($caption); ?>" style="background: #4a90e2; color: white; border: none; padding: 10px 15px; border-radius: 25px; cursor: pointer; font-size: 14px; font-weight: 500; display: flex; align-items: center; gap: 8px; transition: all 0.3s ease;">
                                    <i class="fas fa-eye"></i> View
                                </button>
                            </div>
                        </div>
                        
                        <div class="photo-info" style="padding: 1rem 0; text-align: center;">
                            <h4 style="color: var(--text-primary); margin: 0; font-size: 1.1rem;"><?php echo esc_html($caption); ?></h4>
                        </div>
                    </div>
                <?php endforeach;
            else : ?>
                <div style="flex: 0 0 100%; text-align: center; padding: 3rem;">
                    <p style="color: var(--text-secondary);">No photos available yet.</p>
                </div>
            <?php endif; ?>
            </div>
            
            <?php if (!empty($photos) && count($photos) > 1) : ?>
            <!-- Carousel Navigation -->
            <button class="carousel-prev" onclick="document.getElementById('<?php echo $unique_id; ?>').scrollBy({left: -370, behavior: 'smooth'})" style="position: absolute; left: -20px; top: 50%; transform: translateY(-50%); background: var(--surface-color); border: 2px solid var(--border-color); border-radius: 50%; width: 50px; height: 50px; cursor: pointer; font-size: 24px; color: var(--text-primary); display: flex; align-items: center; justify-content: center; z-index: 10; transition: all 0.3s;">‹</button>
            <button class="carousel-next" onclick="document.getElementById('<?php echo $unique_id; ?>').scrollBy({left: 370, behavior: 'smooth'})" style="position: absolute; right: -20px; top: 50%; transform: translateY(-50%); background: var(--surface-color); border: 2px solid var(--border-color); border-radius: 50%; width: 50px; height: 50px; cursor: pointer; font-size: 24px; color: var(--text-primary); display: flex; align-items: center; justify-content: center; z-index: 10; transition: all 0.3s;">›</button>
            <?php endif; ?>
        </div>
    </div>
    
    <style>
    /* Hide scrollbar */
    .photos-carousel::-webkit-scrollbar {
        display: none;
    }
    
    /* Hover effect for photo overlay */
    .photo-item:hover .photo-overlay {
        opacity: 1 !important;
    }
    
    .view-photo:hover {
        background: var(--signature-hover) !important;
        transform: translateY(-2px);
    }
    
    .photo-container:hover {
        transform: translateY(-5px);
    }
    </style>
    
    <script>
    (function() {
        const blockId = '<?php echo $unique_id; ?>';
        const items = document.querySelectorAll('.recent-ordered-photos-block .photo-item');
        if (!items.length) return;
        
        // Create lightbox
        const modal = document.createElement('div');
        modal.id = 'image-modal-' + blockId;
        modal.className = 'image-modal';
        modal.style.cssText = 'display:none;position:fixed;inset:0;background:rgba(0,0,0,0.95);z-index:10000;align-items:center;justify-content:center;';
        
        const modalContent = document.createElement('div');
        modalContent.style.cssText = 'position:relative;background:#fff;border-radius:12px;padding:30px;max-width:90vw;max-height:95vh;display:flex;flex-direction:column;';
        
        const closeBtn = document.createElement('span');
        closeBtn.textContent = '×';
        closeBtn.style.cssText = 'position:absolute;top:10px;right:15px;background:rgba(0,0,0,0.5);color:white;font-size:30px;cursor:pointer;z-index:3;width:40px;height:40px;border-radius:50%;display:flex;align-items:center;justify-content:center;';
        
        const img = document.createElement('img');
        img.style.cssText = 'max-width:100%;max-height:calc(95vh - 120px);width:auto;height:auto;display:block;box-shadow:0 4px 20px rgba(0,0,0,0.1);border:4px solid #fff;object-fit:contain;';
        
        const titleDiv = document.createElement('div');
        titleDiv.style.cssText = 'color:#333;font-size:18px;font-weight:600;margin-top:15px;text-align:center;';
        
        modalContent.appendChild(closeBtn);
        modalContent.appendChild(img);
        modalContent.appendChild(titleDiv);
        modal.appendChild(modalContent);
        document.body.appendChild(modal);
        
        function showModal(item) {
            const imgEl = item.querySelector('img');
            const displayUrl = imgEl.getAttribute('data-display');
            const caption = item.getAttribute('data-caption');
            img.src = displayUrl;
            titleDiv.textContent = caption;
            modal.style.display = 'flex';
            document.body.style.overflow = 'hidden';
        }
        
        function hideModal() {
            modal.style.display = 'none';
            document.body.style.overflow = '';
        }
        
        items.forEach((item) => {
            const viewBtn = item.querySelector('.view-photo');
            if (viewBtn) {
                viewBtn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    showModal(item);
                });
            }
        });
        
        closeBtn.addEventListener('click', hideModal);
        modal.addEventListener('click', (e) => { if (e.target === modal) hideModal(); });
        document.addEventListener('keydown', (e) => {
            if (modal.style.display === 'flex' && e.key === 'Escape') hideModal();
        });
    })();
    </script>
    
    <?php
    return ob_get_clean();
}

/**
 * Enqueue Recent Ordered Photos Block Editor Assets
 */
function recent_ordered_photos_block_editor_assets() {
    wp_enqueue_script(
        'recent-ordered-photos-block',
        get_template_directory_uri() . '/assets/js/recent-ordered-photos-block.js',
        array('wp-blocks', 'wp-element', 'wp-editor', 'wp-components', 'wp-i18n'),
        '1.0.0',
        true
    );
}
add_action('enqueue_block_editor_assets', 'recent_ordered_photos_block_editor_assets');

/**
 * Register Most Popular Photos Block
 */
function register_popular_photos_block() {
    register_block_type('andykemp/popular-photos', array(
        'attributes' => array(
            'title' => array(
                'type' => 'string',
                'default' => 'Most Popular'
            ),
            'subtitle' => array(
                'type' => 'string',
                'default' => 'Fan favorites from the collection'
            ),
            'numberOfPhotos' => array(
                'type' => 'number',
                'default' => 3
            )
        ),
        'render_callback' => 'render_popular_photos_block'
    ));
}
add_action('init', 'register_popular_photos_block');

/**
 * Render Most Popular Photos Block
 */
function render_popular_photos_block($attributes) {
    global $wpdb;
    
    $title = $attributes['title'] ?? 'Most Popular';
    $subtitle = $attributes['subtitle'] ?? 'Fan favorites from the collection';
    $number = max(1, min(5, intval($attributes['numberOfPhotos'] ?? 3)));

    // Get most favorited photos
    $favorites_table = $wpdb->prefix . 'photo_favorites';
    $popular_photos = $wpdb->get_results($wpdb->prepare(
        "SELECT photo_id, favorite_count FROM $favorites_table 
         WHERE favorite_count > 0 
         ORDER BY favorite_count DESC 
         LIMIT %d",
        $number
    ));

    if (empty($popular_photos)) {
        return '<div style="padding: 2rem; text-align: center; color: #999;"><p>No popular photos yet.</p></div>';
    }

    // Get all photos
    $all_photos = get_store_photos();
    $photos_map = array();
    foreach ($all_photos as $photo) {
        $photos_map[$photo['unique_name']] = $photo;
    }

    // Build the selected photos array with favorite counts
    $photos = array();
    foreach ($popular_photos as $fav) {
        if (isset($photos_map[$fav->photo_id])) {
            $photo = $photos_map[$fav->photo_id];
            $photo['favorite_count'] = $fav->favorite_count;
            $photos[] = $photo;
        }
    }

    if (empty($photos)) {
        return '<div style="padding: 2rem; text-align: center; color: #999;"><p>No popular photos available.</p></div>';
    }

    ob_start();
    $unique_id = 'popular-' . uniqid();
    ?>
    
    <div class="popular-photos-block" style="max-width: 1400px; margin: 0 auto; padding: 3rem 1rem;">
        <header class="page-header" style="text-align: center; margin-bottom: 3rem;">
            <h2 class="page-title" style="font-size: 2.5rem; color: var(--text-primary); margin-bottom: 1rem;"><?php echo esc_html($title); ?></h2>
            
            <?php if ($subtitle) : ?>
            <div class="page-intro" style="max-width: 600px; margin: 0 auto; color: var(--text-secondary); font-size: 1.1rem;">
                <p><?php echo esc_html($subtitle); ?></p>
            </div>
            <?php endif; ?>
        </header>

        <div class="photos-carousel-wrapper" style="position: relative; margin-bottom: 2rem;">
            <div class="photos-carousel" id="<?php echo $unique_id; ?>" style="display: flex; overflow-x: auto; scroll-behavior: smooth; gap: 2rem; padding: 1rem 0; scroll-snap-type: x mandatory; -webkit-overflow-scrolling: touch; scrollbar-width: none; -ms-overflow-style: none;">
        <?php if (!empty($photos)) :
                foreach ($photos as $index => $photo) : 
                    $thumbnail_url = esc_url($photo['thumbnail_url']);
                    $display_url = esc_url($photo['display_url']);
                    $title_text = esc_html($photo['title']);
                    $unique_name = esc_attr($photo['unique_name']);
                    $fav_count = isset($photo['favorite_count']) ? intval($photo['favorite_count']) : 0;
                    
                    $photo_meta = get_option('store_photo_meta', array());
                    $caption = isset($photo_meta[$unique_name]['caption']) ? wp_unslash($photo_meta[$unique_name]['caption']) : $title_text;
                    ?>
                    <div class="photo-item" data-index="<?php echo $index; ?>" data-image-id="<?php echo $unique_name; ?>" data-caption="<?php echo esc_attr($caption); ?>" style="flex: 0 0 350px; scroll-snap-align: start;">
                        <div class="photo-container" style="position: relative; overflow: hidden;">
                            <img src="<?php echo $thumbnail_url; ?>" 
                                 alt="<?php echo $title_text; ?>" 
                                 data-display="<?php echo $display_url; ?>"
                                 loading="lazy" 
                                 style="width: 100%; aspect-ratio: 4/3; object-fit: cover; display: block; margin: 0;">
                            
                            <?php if ($fav_count > 0) : ?>
                            <div class="favorite-badge" style="position: absolute; top: 10px; right: 10px; background: rgba(255,255,255,0.95); color: #e74c3c; padding: 5px 12px; border-radius: 20px; font-size: 14px; font-weight: 600; box-shadow: 0 2px 8px rgba(0,0,0,0.15); display: flex; align-items: center; gap: 5px;">
                                <i class="fas fa-heart"></i> <?php echo $fav_count; ?>
                            </div>
                            <?php endif; ?>
                            
                            <div class="photo-overlay" style="position: absolute; inset: 0; background: rgba(0,0,0,0.7); display: flex; align-items: center; justify-content: center; gap: 1rem; opacity: 0; transition: opacity 0.3s ease;">
                                <button class="view-photo" data-image="<?php echo $display_url; ?>" data-title="<?php echo esc_attr($caption); ?>" style="background: #4a90e2; color: white; border: none; padding: 10px 15px; border-radius: 25px; cursor: pointer; font-size: 14px; font-weight: 500; display: flex; align-items: center; gap: 8px; transition: all 0.3s ease;">
                                    <i class="fas fa-eye"></i> View
                                </button>
                            </div>
                        </div>
                        
                        <div class="photo-info" style="padding: 1rem 0; text-align: center;">
                            <h4 style="color: var(--text-primary); margin: 0; font-size: 1.1rem;"><?php echo esc_html($caption); ?></h4>
                        </div>
                    </div>
                <?php endforeach;
            else : ?>
                <div style="flex: 0 0 100%; text-align: center; padding: 3rem;">
                    <p style="color: var(--text-secondary);">No photos available yet.</p>
                </div>
            <?php endif; ?>
            </div>
            
            <?php if (!empty($photos) && count($photos) > 1) : ?>
            <!-- Carousel Navigation -->
            <button class="carousel-prev" onclick="document.getElementById('<?php echo $unique_id; ?>').scrollBy({left: -370, behavior: 'smooth'})" style="position: absolute; left: -20px; top: 50%; transform: translateY(-50%); background: var(--surface-color); border: 2px solid var(--border-color); border-radius: 50%; width: 50px; height: 50px; cursor: pointer; font-size: 24px; color: var(--text-primary); display: flex; align-items: center; justify-content: center; z-index: 10; transition: all 0.3s;">‹</button>
            <button class="carousel-next" onclick="document.getElementById('<?php echo $unique_id; ?>').scrollBy({left: 370, behavior: 'smooth'})" style="position: absolute; right: -20px; top: 50%; transform: translateY(-50%); background: var(--surface-color); border: 2px solid var(--border-color); border-radius: 50%; width: 50px; height: 50px; cursor: pointer; font-size: 24px; color: var(--text-primary); display: flex; align-items: center; justify-content: center; z-index: 10; transition: all 0.3s;">›</button>
            <?php endif; ?>
        </div>
    </div>
    
    <style>
    /* Hide scrollbar */
    .photos-carousel::-webkit-scrollbar {
        display: none;
    }
    
    /* Hover effect for photo overlay */
    .photo-item:hover .photo-overlay {
        opacity: 1 !important;
    }
    
    .view-photo:hover {
        background: var(--signature-hover) !important;
        transform: translateY(-2px);
    }
    
    .photo-container:hover {
        transform: translateY(-5px);
    }
    </style>
    
    <script>
    (function() {
        const blockId = '<?php echo $unique_id; ?>';
        const items = document.querySelectorAll('.popular-photos-block .photo-item');
        if (!items.length) return;
        
        // Create lightbox
        const modal = document.createElement('div');
        modal.id = 'image-modal-' + blockId;
        modal.className = 'image-modal';
        modal.style.cssText = 'display:none;position:fixed;inset:0;background:rgba(0,0,0,0.95);z-index:10000;align-items:center;justify-content:center;';
        
        const modalContent = document.createElement('div');
        modalContent.style.cssText = 'position:relative;background:#fff;border-radius:12px;padding:30px;max-width:90vw;max-height:95vh;display:flex;flex-direction:column;';
        
        const closeBtn = document.createElement('span');
        closeBtn.textContent = '×';
        closeBtn.style.cssText = 'position:absolute;top:10px;right:15px;background:rgba(0,0,0,0.5);color:white;font-size:30px;cursor:pointer;z-index:3;width:40px;height:40px;border-radius:50%;display:flex;align-items:center;justify-content:center;';
        
        const img = document.createElement('img');
        img.style.cssText = 'max-width:100%;max-height:calc(95vh - 120px);width:auto;height:auto;display:block;box-shadow:0 4px 20px rgba(0,0,0,0.1);border:4px solid #fff;object-fit:contain;';
        
        const titleDiv = document.createElement('div');
        titleDiv.style.cssText = 'color:#333;font-size:18px;font-weight:600;margin-top:15px;text-align:center;';
        
        modalContent.appendChild(closeBtn);
        modalContent.appendChild(img);
        modalContent.appendChild(titleDiv);
        modal.appendChild(modalContent);
        document.body.appendChild(modal);
        
        function showModal(item) {
            const imgEl = item.querySelector('img');
            const displayUrl = imgEl.getAttribute('data-display');
            const caption = item.getAttribute('data-caption');
            img.src = displayUrl;
            titleDiv.textContent = caption;
            modal.style.display = 'flex';
            document.body.style.overflow = 'hidden';
        }
        
        function hideModal() {
            modal.style.display = 'none';
            document.body.style.overflow = '';
        }
        
        items.forEach((item) => {
            const viewBtn = item.querySelector('.view-photo');
            if (viewBtn) {
                viewBtn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    showModal(item);
                });
            }
        });
        
        closeBtn.addEventListener('click', hideModal);
        modal.addEventListener('click', (e) => { if (e.target === modal) hideModal(); });
        document.addEventListener('keydown', (e) => {
            if (modal.style.display === 'flex' && e.key === 'Escape') hideModal();
        });
    })();
    </script>
    
    <?php
    return ob_get_clean();
}

/**
 * Enqueue Popular Photos Block Editor Assets
 */
function popular_photos_block_editor_assets() {
    wp_enqueue_script(
        'popular-photos-block',
        get_template_directory_uri() . '/assets/js/popular-photos-block.js',
        array('wp-blocks', 'wp-element', 'wp-editor', 'wp-components', 'wp-i18n'),
        '1.0.0',
        true
    );
}
add_action('enqueue_block_editor_assets', 'popular_photos_block_editor_assets');