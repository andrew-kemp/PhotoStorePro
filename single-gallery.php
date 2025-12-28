<?php
// Simple gallery page template
// URL pattern: /galleries/gallery-slug/

get_header(); 

// Get gallery slug from URL
$gallery_slug = get_query_var('gallery_slug');
if (function_exists('get_all_galleries')) {
    $galleries = get_all_galleries();
} else {
    $galleries = [];
}

if (!$gallery_slug || !isset($galleries[$gallery_slug])) {
    // Gallery not found, redirect to main galleries
    wp_redirect('/galleries/');
    exit;
}

$gallery = $galleries[$gallery_slug];
$gallery_photos = function_exists('get_gallery_photos') ? get_gallery_photos($gallery_slug) : [];
?>

<main class="main-content">
    <div class="container">
        <header class="gallery-header">
            <nav class="gallery-breadcrumb">
                <a href="/galleries/">Galleries</a> → 
                <span><?php echo esc_html($gallery['name']); ?></span>
            </nav>
            
            <h1 class="gallery-title"><?php echo esc_html($gallery['name']); ?></h1>
            <?php if ($gallery['description']): ?>
                <p class="gallery-description"><?php echo esc_html($gallery['description']); ?></p>
            <?php endif; ?>
            
            <div class="gallery-meta">
                <span class="photo-count"><?php echo count($gallery_photos); ?> photo<?php echo count($gallery_photos) !== 1 ? 's' : ''; ?></span>
            </div>
            
            <!-- Filter Buttons -->
            <div class="gallery-filter-buttons" style="margin-top: 20px;">
                <button id="show-all-photos" class="filter-btn active">
                    <i class="fas fa-images"></i> All Photos
                </button>
                <button id="show-favorites" class="filter-btn">
                    <i class="fas fa-heart"></i> My Favorites <span id="favorites-count">(0)</span>
                </button>
                <button id="show-most-favorited" class="filter-btn">
                    <i class="fas fa-fire"></i> Top 10 Most Favorited
                </button>
            </div>
            
            <!-- View Size Controls -->
            <div class="view-size-controls" style="margin-top: 20px; display: flex; justify-content: center; align-items: center; gap: 10px;">
                <label style="font-size: 14px; font-weight: 500;">View:</label>
                <button class="view-size-btn" data-size="small" title="Small (4x4 grid, 16 per page)" style="padding: 10px 14px; border: 2px solid #ddd; background: white; border-radius: 6px; cursor: pointer; transition: all 0.3s;">
                    <i class="fas fa-th"></i>
                </button>
                <button class="view-size-btn active" data-size="medium" title="Medium (3x3 grid, 9 per page)" style="padding: 10px 14px; border: 2px solid #4a90e2; background: #4a90e2; color: white; border-radius: 6px; cursor: pointer; transition: all 0.3s;">
                    <i class="fas fa-th-large"></i>
                </button>
                <button class="view-size-btn" data-size="large" title="Large (2x3 grid, 6 per page)" style="padding: 10px 14px; border: 2px solid #ddd; background: white; border-radius: 6px; cursor: pointer; transition: all 0.3s;">
                    <i class="fas fa-stop"></i>
                </button>
            </div>
            
            <!-- Pagination Controls -->
            <div class="gallery-pagination-controls" style="margin-top: 20px; display: flex; justify-content: center; align-items: center; gap: 20px;">
                <div class="photos-per-page">
                    <label for="gallery-photos-per-page">Photos per page:</label>
                    <select id="gallery-photos-per-page">
                        <option value="10">10</option>
                        <option value="20" selected>20</option>
                        <option value="30">30</option>
                    </select>
                </div>
                <div class="photo-count">
                    <span id="gallery-photo-count">Showing photos</span>
                </div>
            </div>
        </header>

        <div class="gallery-content">
            <?php if (empty($gallery_photos)): ?>
                <div class="empty-gallery">
                    <h3>Gallery Coming Soon</h3>
                    <p>Photos are currently being added to this gallery. Please check back soon!</p>
                    <a href="/galleries/" class="back-to-galleries">← Back to Galleries</a>
                </div>
                
                <!-- Pagination -->
                <div class="gallery-pagination" style="margin-top: 40px; display: flex; justify-content: center; align-items: center; gap: 10px;">
                    <button id="gallery-prev-page" class="pagination-btn" style="padding: 10px 16px; background: #4a90e2; color: white; border: none; border-radius: 4px; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;" disabled>
                        <i class="fas fa-chevron-left"></i> Previous
                    </button>
                    <div id="gallery-page-numbers" style="display: flex; gap: 5px;"></div>
                    <button id="gallery-next-page" class="pagination-btn" style="padding: 10px 16px; background: #4a90e2; color: white; border: none; border-radius: 4px; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;">
                        Next <i class="fas fa-chevron-right"></i>
                    </button>
                </div>
            <?php else: ?>
                <div class="gallery-grid">
                    <?php 
                    // Get all favorite counts
                    $favorite_counts = get_all_photo_favorite_counts();
                    
                    // Sort photos by favorite count (most favorited first)
                    usort($gallery_photos, function($a, $b) use ($favorite_counts) {
                        $a_unique = isset($a['unique_name']) ? $a['unique_name'] : '';
                        $b_unique = isset($b['unique_name']) ? $b['unique_name'] : '';
                        $a_count = isset($favorite_counts[$a_unique]) ? $favorite_counts[$a_unique] : 0;
                        $b_count = isset($favorite_counts[$b_unique]) ? $favorite_counts[$b_unique] : 0;
                        return $b_count - $a_count; // Descending order
                    });
                    
                    foreach ($gallery_photos as $photo): 
                        $photo_meta = get_option('store_photo_meta', array());
                        $unique = isset($photo['unique_name']) ? $photo['unique_name'] : '';
                        $meta = isset($photo_meta[$unique]) ? $photo_meta[$unique] : array();
                        $caption = isset($meta['caption']) ? $meta['caption'] : $photo['title'];
                        $fav_count = isset($favorite_counts[$unique]) ? $favorite_counts[$unique] : 0;
                    ?>
                        <div class="gallery-item" 
                             data-image-url="<?php echo esc_url($photo['display_url']); ?>"
                             data-title="<?php echo esc_attr($caption); ?>"
                             data-unique="<?php echo esc_attr($unique); ?>">
                            <div class="gallery-item-container">
                                <img src="<?php echo esc_url($photo['display_url']); ?>" 
                                     alt="<?php echo esc_attr($caption); ?>"
                                     loading="lazy"
                                     class="gallery-image">
                                
                                <button class="favorite-btn" data-photo-id="<?php echo esc_attr($unique); ?>" title="Add to favorites">
                                    <i class="far fa-heart"></i>
                                </button>
                                
                                <div class="gallery-overlay">
                                    <button class="view-image-btn">
                                        <i class="fas fa-eye"></i> View Image
                                    </button>
                                </div>
                            </div>
                            
                            <div class="gallery-item-info">
                                <h3><?php echo esc_html($caption); ?></h3>
                                <?php if ($fav_count > 0) : ?>
                                    <div class="favorite-count">
                                        <i class="fas fa-heart"></i> <?php echo esc_html($fav_count); ?>
                                    </div>
                                <?php endif; ?>
                                <p class="photo-count"><?php echo esc_html($gallery['name']); ?></p>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                
                <!-- Pagination -->
                <div class="gallery-pagination" style="margin-top: 40px; display: flex; justify-content: center; align-items: center; gap: 10px;">
                    <button id="gallery-prev-page" class="pagination-btn" disabled>
                        <i class="fas fa-chevron-left"></i> Previous
                    </button>
                    <div id="gallery-page-numbers" style="display: flex; gap: 5px;"></div>
                    <button id="gallery-next-page" class="pagination-btn">
                        Next <i class="fas fa-chevron-right"></i>
                    </button>
                </div>
            <?php endif; ?>
        </div>
    </div>
</main>

<style>
.gallery-header {
    text-align: center;
    margin-bottom: 40px;
    padding: 40px 20px;
}

.gallery-breadcrumb {
    margin-bottom: 20px;
    font-size: 0.9em;
    color: #666;
}

.gallery-breadcrumb a {
    color: #0073aa;
    text-decoration: none;
}

.gallery-title {
    font-size: 2.5em;
    margin: 0 0 15px 0;
    color: #333;
}

.gallery-description {
    font-size: 1.2em;
    color: #666;
    max-width: 600px;
    margin: 0 auto 20px auto;
}

.gallery-meta {
    display: flex;
    justify-content: center;
    align-items: center;
}

.photo-count {
    background: #f0f0f0;
    padding: 8px 16px;
    border-radius: 20px;
    font-weight: 500;
    color: #333;
}

.gallery-filter-buttons {
    display: flex;
    justify-content: center;
    gap: 10px;
    flex-wrap: wrap;
}

.filter-btn {
    padding: 10px 20px;
    border: none;
    border-radius: 25px;
    background: #f0f0f0;
    color: #333;
    cursor: pointer;
    font-size: 14px;
    font-weight: 500;
    transition: all 0.3s ease;
    display: inline-flex;
    align-items: center;
    gap: 8px;
}

.filter-btn:hover {
    background: #e0e0e0;
    transform: translateY(-2px);
}

.filter-btn.active {
    background: #4a90e2;
    color: white;
}

.filter-btn i {
    font-size: 16px;
}

#favorites-count {
    font-size: 12px;
    opacity: 0.9;
}

.gallery-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 20px;
    margin-top: 20px;
}

/* Gallery view size variations */
.gallery-grid.view-small {
    grid-template-columns: repeat(4, 1fr);
    gap: 15px;
}

.gallery-grid.view-medium {
    grid-template-columns: repeat(3, 1fr);
    gap: 20px;
}

.gallery-grid.view-large {
    grid-template-columns: repeat(2, 1fr);
    gap: 30px;
}

/* Adjust image heights for different view sizes */
.gallery-grid.view-small .gallery-image {
    height: 200px;
}

.gallery-grid.view-medium .gallery-image {
    height: 250px;
}

.gallery-grid.view-large .gallery-image {
    height: 350px;
}

.view-size-btn {
    padding: 10px 14px;
    border: 2px solid #ddd;
    background: white;
    color: #333;
    border-radius: 6px;
    cursor: pointer;
    transition: all 0.3s;
    font-size: 16px;
}

.view-size-btn:hover {
    border-color: #4a90e2;
    background: #f0f8ff;
}

.view-size-btn.active {
    border-color: #4a90e2;
    background: #4a90e2;
    color: white;
}

.gallery-item {
    background: white;
    border-radius: 12px;
    overflow: hidden;
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
    transition: transform 0.3s ease, box-shadow 0.3s ease;
}

.gallery-item:hover {
    transform: translateY(-5px);
    box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
}

.gallery-item-container {
    position: relative;
    overflow: hidden;
}

.gallery-image {
    width: 100%;
    height: 250px;
    object-fit: cover;
    display: block;
    transition: transform 0.3s ease;
}

.gallery-item:hover .gallery-image {
    transform: scale(1.05);
}

/* Favorite button styling - ensure it's visible and clickable */
.gallery-item .favorite-btn {
    position: absolute;
    top: 10px;
    right: 10px;
    background: rgba(0, 0, 0, 0.6);
    border: none;
    outline: none;
    border-radius: 50%;
    width: 40px;
    height: 40px;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    z-index: 15;
    transition: all 0.3s ease;
    color: white;
    pointer-events: auto;
}

.gallery-item .favorite-btn:hover {
    background: rgba(0, 0, 0, 0.8);
    transform: scale(1.1);
}

.gallery-item .favorite-btn.is-favorite {
    background: #e74c3c;
}

.gallery-item .favorite-btn.is-favorite:hover {
    background: #c0392b;
}

.gallery-item .favorite-btn i {
    font-size: 18px;
    pointer-events: none;
}

.gallery-overlay {
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0, 0, 0, 0.6);
    display: flex;
    align-items: center;
    justify-content: center;
    opacity: 0;
    transition: opacity 0.3s ease;
    pointer-events: none;
    z-index: 1;
}

.gallery-item:hover .gallery-overlay {
    opacity: 1;
}

.view-image-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 12px 24px;
    background: white;
    color: #333;
    border: none;
    border-radius: 25px;
    font-size: 15px;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.3s ease;
    pointer-events: auto;
    z-index: 5;
}

.view-image-btn:hover {
    background: #f0f0f0;
    transform: scale(1.05);
}

.gallery-item-info {
    padding: 15px;
}

.gallery-item-info h3 {
    margin: 0 0 5px 0;
    font-size: 1.1em;
    color: #333;
}

.gallery-item-info .favorite-count {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 4px 10px;
    background: #ffe6e6;
    color: #e74c3c;
    border-radius: 12px;
    font-size: 0.85em;
    font-weight: 500;
    margin: 5px 0;
}

.gallery-item-info .favorite-count i {
    font-size: 12px;
}

.gallery-item-info .photo-count {
    margin: 0;
    font-size: 0.85em;
    color: #999;
    background: transparent;
    padding: 0;
}

.gallery-info h3 {
    margin: 0 0 10px 0;
    font-size: 1.2em;
}
.gallery-caption {
    margin: 0 0 12px 0;
    color: rgba(255,255,255,0.9);
    font-size: 0.9em;
    line-height: 1.4;
    font-style: italic;
}
.gallery-actions {
    display: flex;
    gap: 10px;
}

.view-btn, .order-btn {
    padding: 8px 15px;
    border-radius: 4px;
    text-decoration: none;
    font-size: 0.9em;
    transition: background 0.3s ease;
}

.view-btn {
    background: rgba(255,255,255,0.2);
    color: white;
    border: 1px solid rgba(255,255,255,0.3);
}

.view-btn:hover {
    background: rgba(255,255,255,0.3);
    color: white;
}

.order-btn {
    background: #0073aa;
    color: white;
}

.order-btn:hover {
    background: #005177;
    color: white;
}

.empty-gallery {
    text-align: center;
    padding: 60px 20px;
    background: #f8f9fa;
    border-radius: 12px;
}

.no-favorites-message {
    text-align: center;
    padding: 60px 20px;
    color: #999;
}

.pagination-hidden {
    display: none !important;
}

.pagination-btn:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

.gallery-page-number,
.page-number {
    padding: 8px 12px;
    border: 1px solid #ddd;
    background: white;
    color: #333;
    border-radius: 4px;
    cursor: pointer;
    font-size: 14px;
    transition: all 0.3s ease;
}

.gallery-page-number:hover:not(.active),
.page-number:hover:not(.active) {
    background: #f0f0f0;
}

.gallery-page-number.active,
.page-number.active {
    background: #4a90e2;
    color: white;
    border-color: #4a90e2;
}

.page-ellipsis {
    padding: 8px;
    color: #999;
}

.back-to-portfolio {
    display: inline-block;
    margin-top: 20px;
    background: #0073aa;
    color: white;
    padding: 10px 20px;
    text-decoration: none;
    border-radius: 6px;
    transition: background 0.3s ease;
}

.back-to-portfolio:hover {
    background: #005177;
    color: white;
}

@media (max-width: 768px) {
    .gallery-grid {
        grid-template-columns: 1fr !important;
        gap: 15px;
    }
    
    /* Override view sizes on mobile - always 1 column */
    .gallery-grid.view-small,
    .gallery-grid.view-medium,
    .gallery-grid.view-large {
        grid-template-columns: 1fr !important;
    }
    
    .gallery-grid.view-small .gallery-image,
    .gallery-grid.view-medium .gallery-image,
    .gallery-grid.view-large .gallery-image {
        height: 250px;
    }
    
    /* Hide view size controls on mobile */
    .view-size-controls {
        display: none !important;
    }
    
    .gallery-overlay {
        opacity: 1;
        background: rgba(0,0,0,0.3);
    }
}

/* Image Modal Styles - Override global styles */
#image-modal {
    position: fixed !important;
    top: 0 !important;
    left: 0 !important;
    right: 0 !important;
    bottom: 0 !important;
    z-index: 10000 !important;
    display: none;
    align-items: center !important;
    justify-content: center !important;
    background: rgba(0, 0, 0, 0.95) !important;
    padding: 0 !important;
}

#image-modal .modal-overlay {
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0, 0, 0, 0.95);
}

#image-modal .modal-content {
    position: relative !important;
    max-width: 95vw !important;
    max-height: 95vh !important;
    z-index: 10001 !important;
    display: flex !important;
    flex-direction: column !important;
    align-items: center !important;
    justify-content: center !important;
    background: transparent !important;
    padding: 0 !important;
    border-radius: 0 !important;
    overflow: visible !important;
}

#image-modal .modal-wrapper {
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
    gap: 0;
    width: 100%;
    max-width: 95vw;
    position: relative !important;
}

#image-modal .modal-close {
    position: absolute !important;
    top: -25px !important;
    right: -25px !important;
    background: rgba(0, 0, 0, 0.7) !important;
    border: 2px solid rgba(255, 255, 255, 0.3) !important;
    color: white !important;
    font-size: 28px !important;
    cursor: pointer !important;
    line-height: 1 !important;
    padding: 0 !important;
    width: 45px !important;
    height: 45px !important;
    min-width: 45px !important;
    min-height: 45px !important;
    transition: all 0.3s !important;
    border-radius: 50% !important;
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
    z-index: 10004 !important;
    flex-shrink: 0 !important;
}

#image-modal .modal-close:hover {
    background: rgba(0, 0, 0, 0.9) !important;
    transform: scale(1.1) !important;
    border-color: rgba(255, 255, 255, 0.5) !important;
}

#image-modal .modal-image-wrapper {
    flex: 1;
    max-width: 90vw;
    max-height: 90vh;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    position: relative;
}

/* Modal Favorite Button - bottom right corner of image */
#image-modal .modal-favorite-btn {
    position: absolute !important;
    bottom: 8px !important;
    right: 8px !important;
    background: rgba(0, 0, 0, 0.7) !important;
    border: 2px solid rgba(255, 255, 255, 0.3) !important;
    outline: none !important;
    border-radius: 50% !important;
    width: 45px !important;
    height: 45px !important;
    min-width: 45px !important;
    min-height: 45px !important;
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
    cursor: pointer !important;
    z-index: 10004 !important;
    transition: all 0.3s ease !important;
    color: white !important;
    padding: 0 !important;
    flex-shrink: 0 !important;
}

#image-modal .modal-favorite-btn:hover {
    background: rgba(0, 0, 0, 0.9) !important;
    transform: scale(1.1) !important;
}

#image-modal .modal-favorite-btn.is-favorite {
    background: #e74c3c !important;
}

#image-modal .modal-favorite-btn.is-favorite:hover {
    background: #c0392b !important;
}

#image-modal .modal-favorite-btn i {
    font-size: 20px !important;
}

#image-modal .modal-info {
    text-align: center !important;
    color: #ccc !important;
    padding: 10px 20px !important;
    width: 100% !important;
    margin-top: 10px !important;
    display: block !important;
}

#image-modal .modal-info h3 {
    margin: 0 !important;
    font-size: 16px !important;
    font-weight: 400 !important;
    color: #ccc !important;
    text-shadow: 0 2px 4px rgba(0, 0, 0, 0.5) !important;
}

.modal-navigation {
    display: contents;
}

/* Modal Navigation Buttons */
#image-modal .modal-nav-btn {
    position: absolute !important;
    background: rgba(0, 0, 0, 0.7) !important;
    border: 2px solid rgba(255, 255, 255, 0.3) !important;
    color: white !important;
    font-size: 20px !important;
    width: 45px !important;
    height: 45px !important;
    min-width: 45px !important;
    min-height: 45px !important;
    cursor: pointer !important;
    top: 50% !important;
    transform: translateY(-50%) !important;
    z-index: 10004 !important;
    transition: all 0.3s ease !important;
    border-radius: 50% !important;
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
    flex-shrink: 0 !important;
    opacity: 1 !important;
    visibility: visible !important;
    pointer-events: auto !important;
    padding: 0 !important;
}

#image-modal .modal-nav-btn:hover {
    background: rgba(0, 0, 0, 0.9) !important;
    transform: translateY(-50%) scale(1.1) !important;
}

#image-modal .modal-prev {
    left: -30px !important;
}

#image-modal .modal-next {
    right: -30px !important;
}

#image-modal .modal-nav-btn:hover {
    background: rgba(0, 0, 0, 0.9) !important;
    transform: translateY(-50%) scale(1.1) !important;
    border-color: rgba(255, 255, 255, 0.5) !important;
}
</style>

<!-- Image Modal (like store page) -->
<div id="image-modal" class="image-modal" style="display: none;">
    <div style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.9); z-index: 10000; display: flex; align-items: center; justify-content: center;">
        <div style="position: relative; max-width: 90vw; max-height: 90vh; background: white; padding: 20px; display: flex; flex-direction: column; align-items: center; border-radius: 8px; overflow: visible;">
            
            <div style="position: relative; display: inline-block;">
                <div style="position: relative; max-width: 80vw; max-height: 80vh; display: flex; flex-direction: column; align-items: center;">
                    <img id="modal-image" src="" alt="" style="max-width: 100%; max-height: 70vh; display: block; object-fit: contain; border: 4px solid white;">
                    
                    <button class="modal-close">&times;</button>
                    <button class="modal-nav-btn modal-prev" title="Previous image">‹</button>
                    <button class="modal-nav-btn modal-next" title="Next image">›</button>
                    
                    <button class="favorite-btn modal-favorite-btn" id="modal-favorite-btn" data-photo-id="" title="Add to favorites">
                        <i class="far fa-heart"></i>
                    </button>
                </div>
                
                <div class="modal-info" style="text-align: center; padding: 15px 20px; width: 100%;">
                    <h3 id="modal-title" style="margin: 0; font-size: 16px; font-weight: 500; color: #333;"></h3>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const galleryItems = document.querySelectorAll('.gallery-item');
    const modal = document.getElementById('image-modal');
    const modalImage = document.getElementById('modal-image');
    const modalTitle = document.getElementById('modal-title');
    const modalFavoriteBtn = document.getElementById('modal-favorite-btn');
    const closeBtn = document.querySelector('.modal-close');
    const prevBtn = document.querySelector('.modal-prev');
    const nextBtn = document.querySelector('.modal-next');
    let currentIndex = 0;
    
    // Create array of images with all necessary data
    const images = Array.from(galleryItems).map(item => ({
        url: item.dataset.imageUrl,
        title: item.dataset.title,
        uniqueName: item.dataset.unique
    }));
    
    // Open modal on button click
    galleryItems.forEach((item, index) => {
        const btn = item.querySelector('.view-image-btn');
        
        // Click on view button
        if (btn) {
            btn.addEventListener('click', function(e) {
                e.preventDefault();
                e.stopPropagation();
                currentIndex = index;
                openModal(images[currentIndex]);
            });
        }
    });
    
    function openModal(image) {
        modalImage.src = image.url;
        modalTitle.textContent = image.title;
        modalFavoriteBtn.setAttribute('data-photo-id', image.uniqueName);
        
        // Update favorite button state
        updateModalFavoriteButton();
        
        document.getElementById('image-modal').style.display = 'block';
        document.body.style.overflow = 'hidden';
    }
    
    function closeModal() {
        document.getElementById('image-modal').style.display = 'none';
        document.body.style.overflow = '';
    }
    
    function updateModalFavoriteButton() {
        const photoId = modalFavoriteBtn.getAttribute('data-photo-id');
        if (!photoId) return;
        
        // Check if this photo is in favorites
        let favorites = [];
        try {
            const stored = localStorage.getItem('photoFavorites');
            favorites = stored ? JSON.parse(stored) : [];
        } catch (e) {
            favorites = [];
        }
        
        const isFavorite = favorites.includes(photoId);
        const icon = modalFavoriteBtn.querySelector('i');
        
        if (isFavorite) {
            icon.classList.remove('far');
            icon.classList.add('fas');
            modalFavoriteBtn.classList.add('is-favorite');
            modalFavoriteBtn.style.background = '#e74c3c';
            modalFavoriteBtn.setAttribute('title', 'Remove from favorites');
        } else {
            icon.classList.remove('fas');
            icon.classList.add('far');
            modalFavoriteBtn.classList.remove('is-favorite');
            modalFavoriteBtn.style.background = 'rgba(0,0,0,0.6)';
            modalFavoriteBtn.setAttribute('title', 'Add to favorites');
        }
    }
    
    // Listen for storage changes to update modal button when favorites change
    window.addEventListener('storage', function(e) {
        if (e.key === 'photoFavorites') {
            updateModalFavoriteButton();
        }
    });
    
    // Custom event listener for favorite changes within the same page
    document.addEventListener('favoritesChanged', function() {
        updateModalFavoriteButton();
        updateThumbnailFavorites();
    });
    
    // Modal favorite button click handler - WITH AJAX TRACKING
    modalFavoriteBtn.addEventListener('click', function(e) {
        e.preventDefault();
        e.stopPropagation();
        const photoId = this.getAttribute('data-photo-id');
        if (!photoId) return;
        
        // Toggle favorite
        let favorites = [];
        try {
            const stored = localStorage.getItem('photoFavorites');
            favorites = stored ? JSON.parse(stored) : [];
        } catch (e) {
            favorites = [];
        }
        
        const index = favorites.indexOf(photoId);
        const isFavorite = index === -1;
        
        if (index > -1) {
            favorites.splice(index, 1);
        } else {
            favorites.push(photoId);
        }
        
        localStorage.setItem('photoFavorites', JSON.stringify(favorites));
        updateModalFavoriteButton();
        updateThumbnailFavorites();
        updateFavoritesCount();
        
        // Track globally via AJAX
        if (typeof jQuery !== 'undefined' && typeof ajaxData !== 'undefined' && ajaxData.ajaxurl) {
            jQuery.post(ajaxData.ajaxurl, {
                action: 'track_photo_favorite',
                photo_id: photoId,
                is_favorite: isFavorite
            }, function(response) {
                console.log('[GALLERY MODAL FAV] AJAX response:', response);
                if (response.success && response.data && response.data.count !== undefined) {
                    console.log('[GALLERY MODAL FAV] New count:', response.data.count);
                    
                    // Update the badge display in real-time
                    const galleryItem = jQuery('.gallery-item[data-unique="' + photoId + '"]');
                    const existingBadge = galleryItem.find('.favorite-count');
                    const newCount = response.data.count;
                    
                    if (newCount > 0) {
                        if (existingBadge.length) {
                            existingBadge.html('<i class="fas fa-heart"></i> ' + newCount);
                        } else {
                            const badge = jQuery('<div class="favorite-count"><i class="fas fa-heart"></i> ' + newCount + '</div>');
                            galleryItem.find('.gallery-item-info h3').after(badge);
                        }
                    } else {
                        existingBadge.remove();
                    }
                }
            }).fail(function(xhr, status, error) {
                console.error('[GALLERY MODAL FAV] AJAX failed:', status, error);
            });
        }
        
        // Dispatch event for cross-tab updates
        window.dispatchEvent(new StorageEvent('storage', {
            key: 'photoFavorites',
            newValue: JSON.stringify(favorites)
        }));
    });
    
    // Thumbnail favorite buttons
    function updateThumbnailFavorites() {
        let favorites = [];
        try {
            const stored = localStorage.getItem('photoFavorites');
            favorites = stored ? JSON.parse(stored) : [];
        } catch (e) {
            favorites = [];
        }
        
        document.querySelectorAll('.gallery-item .favorite-btn').forEach(btn => {
            const photoId = btn.getAttribute('data-photo-id');
            const icon = btn.querySelector('i');
            
            if (favorites.includes(photoId)) {
                icon.classList.remove('far');
                icon.classList.add('fas');
                btn.classList.add('is-favorite');
            } else {
                icon.classList.remove('fas');
                icon.classList.add('far');
                btn.classList.remove('is-favorite');
            }
        });
    }
    
    // Initialize thumbnail favorites on load
    updateThumbnailFavorites();
    
    // Thumbnail favorite button clicks - WITH AJAX TRACKING
    document.querySelectorAll('.gallery-item .favorite-btn').forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            const photoId = this.getAttribute('data-photo-id');
            if (!photoId) return;
            
            // Toggle favorite
            let favorites = [];
            try {
                const stored = localStorage.getItem('photoFavorites');
                favorites = stored ? JSON.parse(stored) : [];
            } catch (e) {
                favorites = [];
            }
            
            const index = favorites.indexOf(photoId);
            const isFavorite = index === -1;
            
            if (index > -1) {
                favorites.splice(index, 1);
            } else {
                favorites.push(photoId);
            }
            
            localStorage.setItem('photoFavorites', JSON.stringify(favorites));
            updateThumbnailFavorites();
            updateFavoritesCount();
            
            // Track globally via AJAX
            if (typeof jQuery !== 'undefined' && typeof ajaxData !== 'undefined' && ajaxData.ajaxurl) {
                jQuery.post(ajaxData.ajaxurl, {
                    action: 'track_photo_favorite',
                    photo_id: photoId,
                    is_favorite: isFavorite
                }, function(response) {
                    console.log('[GALLERY FAV] AJAX response:', response);
                    if (response.success && response.data && response.data.count !== undefined) {
                        console.log('[GALLERY FAV] New count:', response.data.count);
                        
                        // Update the badge display in real-time
                        const galleryItem = jQuery('.gallery-item[data-unique="' + photoId + '"]');
                        const existingBadge = galleryItem.find('.favorite-count');
                        const newCount = response.data.count;
                        
                        if (newCount > 0) {
                            if (existingBadge.length) {
                                existingBadge.html('<i class="fas fa-heart"></i> ' + newCount);
                            } else {
                                const badge = jQuery('<div class="favorite-count"><i class="fas fa-heart"></i> ' + newCount + '</div>');
                                galleryItem.find('.gallery-item-info h3').after(badge);
                            }
                        } else {
                            existingBadge.remove();
                        }
                    }
                }).fail(function(xhr, status, error) {
                    console.error('[GALLERY FAV] AJAX failed:', status, error);
                });
            }
            
            // Dispatch event for cross-tab updates
            window.dispatchEvent(new StorageEvent('storage', {
                key: 'photoFavorites',
                newValue: JSON.stringify(favorites)
            }));
        });
    });
    
    // Close button
    closeBtn.addEventListener('click', function(e) {
        e.preventDefault();
        e.stopPropagation();
        closeModal();
    });
    
    // Click outside to close (on dark background)
    const modalEl = document.getElementById('image-modal');
    modalEl.addEventListener('click', function(e) {
        if (e.target === this) {
            closeModal();
        }
    });
    
    // Navigation
    prevBtn.addEventListener('click', function(e) {
        e.preventDefault();
        e.stopPropagation();
        currentIndex = (currentIndex - 1 + images.length) % images.length;
        openModal(images[currentIndex]);
    });
    
    nextBtn.addEventListener('click', function(e) {
        e.preventDefault();
        e.stopPropagation();
        currentIndex = (currentIndex + 1) % images.length;
        openModal(images[currentIndex]);
    });
    
    // Keyboard navigation
    document.addEventListener('keydown', function(e) {
        if (modalEl.style.display === 'block') {
            if (e.key === 'Escape') closeModal();
            if (e.key === 'ArrowLeft') {
                currentIndex = (currentIndex - 1 + images.length) % images.length;
                openModal(images[currentIndex]);
            }
            if (e.key === 'ArrowRight') {
                currentIndex = (currentIndex + 1) % images.length;
                openModal(images[currentIndex]);
            }
        }
    });
    
    // Filter button functionality
    function updateFavoritesCount() {
        let favorites = [];
        try {
            const stored = localStorage.getItem('photoFavorites');
            favorites = stored ? JSON.parse(stored) : [];
        } catch (e) {
            favorites = [];
        }
        const countEl = document.getElementById('favorites-count');
        if (countEl) {
            countEl.textContent = '(' + favorites.length + ')';
        }
    }
    
    // Initialize favorites count
    updateFavoritesCount();
    
    // Show all photos
    document.getElementById('show-all-photos').addEventListener('click', function() {
        document.querySelectorAll('.filter-btn').forEach(btn => btn.classList.remove('active'));
        this.classList.add('active');
        document.querySelectorAll('.gallery-item').forEach(item => item.style.display = '');
        document.querySelector('.no-favorites-message')?.remove();
    });
    
    // Show only user's favorites
    document.getElementById('show-favorites').addEventListener('click', function() {
        document.querySelectorAll('.filter-btn').forEach(btn => btn.classList.remove('active'));
        this.classList.add('active');
        
        let favorites = [];
        try {
            const stored = localStorage.getItem('photoFavorites');
            favorites = stored ? JSON.parse(stored) : [];
        } catch (e) {
            favorites = [];
        }
        
        document.querySelector('.no-favorites-message')?.remove();
        
        if (favorites.length === 0) {
            document.querySelectorAll('.gallery-item').forEach(item => item.style.display = 'none');
            const grid = document.querySelector('.gallery-grid');
            if (grid && !grid.querySelector('.no-favorites-message')) {
                const msg = document.createElement('div');
                msg.className = 'no-favorites-message';
                msg.style.cssText = 'grid-column: 1 / -1; text-align: center; padding: 60px 20px; color: #999;';
                msg.innerHTML = '<i class="fas fa-heart" style="font-size: 64px; margin-bottom: 20px; display: block; color: #e74c3c;"></i>' +
                    '<p style="font-size: 18px;">You haven\'t favorited any photos yet!</p>' +
                    '<p>Click the <i class="fas fa-heart"></i> button on any photo to add it to your favorites.</p>';
                grid.appendChild(msg);
            }
        } else {
            document.querySelectorAll('.gallery-item').forEach(item => {
                const photoId = item.dataset.unique;
                item.style.display = favorites.includes(photoId) ? '' : 'none';
            });
        }
        
        // Update favorite button states
        updateThumbnailFavorites();
    });
    
    // Show most favorited by everyone
    document.getElementById('show-most-favorited').addEventListener('click', function() {
        document.querySelectorAll('.filter-btn').forEach(btn => btn.classList.remove('active'));
        this.classList.add('active');
        
        if (typeof jQuery !== 'undefined' && typeof ajaxData !== 'undefined' && ajaxData.ajaxurl) {
            jQuery.post(ajaxData.ajaxurl, {
                action: 'get_most_favorited'
            }, function(response) {
                document.querySelector('.no-favorites-message')?.remove();
                
                if (response.success && response.data.length > 0) {
                    // Hide all photos first
                    document.querySelectorAll('.gallery-item').forEach(item => item.style.display = 'none');
                    
                    // Server returns photos sorted by favorite_count DESC
                    // Display them in that exact order
                    const grid = document.querySelector('.gallery-grid');
                    
                    response.data.forEach(item => {
                        const photoEl = document.querySelector('.gallery-item[data-unique="' + item.photo_id + '"]');
                        if (photoEl) {
                            // Move to end of grid to maintain order
                            grid.appendChild(photoEl);
                            photoEl.style.display = '';
                        }
                    });
                } else {
                    document.querySelectorAll('.gallery-item').forEach(item => item.style.display = 'none');
                    const grid = document.querySelector('.gallery-grid');
                    if (grid && !grid.querySelector('.no-favorites-message')) {
                        const msg = document.createElement('div');
                        msg.className = 'no-favorites-message';
                        msg.style.cssText = 'grid-column: 1 / -1; text-align: center; padding: 60px 20px; color: #999;';
                        msg.innerHTML = '<i class="fas fa-fire" style="font-size: 64px; margin-bottom: 20px; display: block; color: #ff6b6b;"></i>' +
                            '<p style="font-size: 18px">No photos have been favorited yet!</p>' +
                            '<p>Be the first to favorite photos and help create the Top 10.</p>';
                        grid.appendChild(msg);
                    }
                }
            });
        }
    });
    
    // ===== PAGINATION FUNCTIONALITY =====
    let galleryCurrentPage = 1;
    let galleryPhotosPerPage = 20;
    let allGalleryPhotos = [];
    
    function initGalleryPagination() {
        allGalleryPhotos = Array.from(document.querySelectorAll('.gallery-item'));
        
        // Load saved view preference or default to medium
        const savedView = localStorage.getItem('preferredViewSize') || 'medium';
        loadGalleryViewPreference(savedView);
        
        generateGalleryPaginationOptions(allGalleryPhotos.length);
        updateGalleryPagination();
    }
    
    function loadGalleryViewPreference(size) {
        const grid = document.querySelector('.gallery-grid');
        
        // Update active button
        document.querySelectorAll('.view-size-btn').forEach(btn => {
            btn.classList.remove('active');
            btn.style.borderColor = '#ddd';
            btn.style.background = 'white';
            btn.style.color = '#333';
        });
        
        const activeBtn = document.querySelector('.view-size-btn[data-size="' + size + '"]');
        if (activeBtn) {
            activeBtn.classList.add('active');
            activeBtn.style.borderColor = '#4a90e2';
            activeBtn.style.background = '#4a90e2';
            activeBtn.style.color = 'white';
        }
        
        // Update grid class
        if (grid) {
            grid.classList.remove('view-small', 'view-medium', 'view-large');
            grid.classList.add('view-' + size);
        }
        
        // Set photos per page based on size
        switch(size) {
            case 'small':
                galleryPhotosPerPage = 16;
                break;
            case 'medium':
                galleryPhotosPerPage = 9;
                break;
            case 'large':
                galleryPhotosPerPage = 6;
                break;
            default:
                galleryPhotosPerPage = 9;
        }
    }
    
    function generateGalleryPaginationOptions(totalPhotos) {
        // Determine block size based on current view
        const grid = document.querySelector('.gallery-grid');
        let blockSize = 9; // default medium
        if (grid.classList.contains('view-small')) blockSize = 16;
        else if (grid.classList.contains('view-large')) blockSize = 6;
        
        const options = [];
        
        // Generate options in multiples of block size
        for (let i = blockSize; i < totalPhotos; i += blockSize) {
            options.push(i);
            if (options.length >= 5) break; // Limit to 5 options
        }
        
        // Always add "All" option
        options.push(totalPhotos);
        
        const select = document.getElementById('gallery-photos-per-page');
        select.innerHTML = '';
        
        options.forEach(value => {
            const isAll = value === totalPhotos;
            const text = isAll ? `All (${value})` : value;
            const option = document.createElement('option');
            option.value = value;
            option.textContent = text;
            if (value === galleryPhotosPerPage) option.selected = true;
            select.appendChild(option);
        });
    }
    
    function updateGalleryPagination() {
        const visiblePhotos = allGalleryPhotos.filter(photo => photo.style.display !== 'none');
        const totalPhotos = visiblePhotos.length;
        const totalPages = Math.ceil(totalPhotos / galleryPhotosPerPage);
        
        // Hide all visible photos first
        visiblePhotos.forEach(photo => photo.classList.add('pagination-hidden'));
        
        // Show photos for current page
        const startIndex = (galleryCurrentPage - 1) * galleryPhotosPerPage;
        const endIndex = Math.min(startIndex + galleryPhotosPerPage, totalPhotos);
        
        for (let i = startIndex; i < endIndex; i++) {
            visiblePhotos[i].classList.remove('pagination-hidden');
        }
        
        // Update count display
        const countEl = document.getElementById('gallery-photo-count');
        if (countEl) {
            countEl.textContent = `Showing ${startIndex + 1}-${endIndex} of ${totalPhotos} photos`;
        }
        
        // Update pagination controls
        const prevBtn = document.getElementById('gallery-prev-page');
        const nextBtn = document.getElementById('gallery-next-page');
        if (prevBtn) prevBtn.disabled = galleryCurrentPage <= 1;
        if (nextBtn) nextBtn.disabled = galleryCurrentPage >= totalPages;
        
        // Generate page numbers
        generateGalleryPageNumbers(totalPages);
    }
    
    function generateGalleryPageNumbers(totalPages) {
        let pageNumbersHtml = '';
        
        let startPage = Math.max(1, galleryCurrentPage - 2);
        let endPage = Math.min(totalPages, startPage + 4);
        
        if (endPage - startPage < 4) {
            startPage = Math.max(1, endPage - 4);
        }
        
        // First page
        if (startPage > 1) {
            pageNumbersHtml += '<button class=\"gallery-page-number\" data-page=\"1\">1</button>';
            if (startPage > 2) {
                pageNumbersHtml += '<span class=\"page-ellipsis\">...</span>';
            }
        }
        
        // Page range
        for (let i = startPage; i <= endPage; i++) {
            const isActive = i === galleryCurrentPage ? ' active' : '';
            pageNumbersHtml += `<button class=\"gallery-page-number${isActive}\" data-page=\"${i}\">${i}</button>`;
        }
        
        // Last page
        if (endPage < totalPages) {
            if (endPage < totalPages - 1) {
                pageNumbersHtml += '<span class=\"page-ellipsis\">...</span>';
            }
            pageNumbersHtml += `<button class=\"gallery-page-number\" data-page=\"${totalPages}\">${totalPages}</button>`;
        }
        
        const pageNumbersEl = document.getElementById('gallery-page-numbers');
        if (pageNumbersEl) {
            pageNumbersEl.innerHTML = pageNumbersHtml;
        }
    }
    
    // Pagination event listeners
    document.getElementById('gallery-photos-per-page').addEventListener('change', function() {
        galleryPhotosPerPage = parseInt(this.value);
        galleryCurrentPage = 1;
        updateGalleryPagination();
    });
    
    document.getElementById('gallery-prev-page').addEventListener('click', function() {
        if (galleryCurrentPage > 1) {
            galleryCurrentPage--;
            updateGalleryPagination();
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
    });
    
    document.getElementById('gallery-next-page').addEventListener('click', function() {
        const visiblePhotos = allGalleryPhotos.filter(photo => photo.style.display !== 'none');
        const totalPages = Math.ceil(visiblePhotos.length / galleryPhotosPerPage);
        if (galleryCurrentPage < totalPages) {
            galleryCurrentPage++;
            updateGalleryPagination();
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
    });
    
    document.addEventListener('click', function(e) {
        if (e.target.classList.contains('gallery-page-number')) {
            galleryCurrentPage = parseInt(e.target.dataset.page);
            updateGalleryPagination();
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
    });
    
    // Initialize pagination
    initGalleryPagination();
    
    // ===== VIEW SIZE CONTROLS =====
    document.querySelectorAll('.view-size-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            const size = this.dataset.size;
            const grid = document.querySelector('.gallery-grid');
            
            // Save preference to localStorage
            localStorage.setItem('preferredViewSize', size);
            
            // Update active button
            document.querySelectorAll('.view-size-btn').forEach(b => {
                b.classList.remove('active');
                b.style.borderColor = '#ddd';
                b.style.background = 'white';
                b.style.color = '#333';
            });
            this.classList.add('active');
            this.style.borderColor = '#4a90e2';
            this.style.background = '#4a90e2';
            this.style.color = 'white';
            
            // Update grid class
            grid.classList.remove('view-small', 'view-medium', 'view-large');
            grid.classList.add('view-' + size);
            
            // Set appropriate photos per page based on size (in logical blocks)
            let newPhotosPerPage;
            switch(size) {
                case 'small':
                    newPhotosPerPage = 16; // 4x4 grid
                    break;
                case 'medium':
                    newPhotosPerPage = 9; // 3x3 grid
                    break;
                case 'large':
                    newPhotosPerPage = 6; // 2x3 grid
                    break;
                default:
                    newPhotosPerPage = 9;
            }
            
            galleryPhotosPerPage = newPhotosPerPage;
            document.getElementById('gallery-photos-per-page').value = newPhotosPerPage;
            galleryCurrentPage = 1;
            
            // Regenerate options and update pagination
            const visiblePhotos = allGalleryPhotos.filter(p => p.style.display !== 'none');
            if (visiblePhotos.length > 0) {
                generateGalleryPaginationOptions(visiblePhotos.length);
            }
            updateGalleryPagination();
        });
    });
});
</script>

<?php get_footer(); ?>