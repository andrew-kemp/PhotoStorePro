<?php 
/**
 * Template Name: Portfolio Page
 * Template for displaying portfolio galleries
 */
get_header(); ?>

<main class="main-content">
    <div class="container">
        <header class="page-header">
            <h1 class="page-title">Galleries</h1>
            <p class="page-description">Explore my photography organized by galleries</p>
        </header>
        
        <!-- Portfolio Filters -->
        <div class="portfolio-filters">
            <button class="filter-btn active" data-filter="all">All</button>
            <button class="filter-btn" data-filter="landscape">Landscape</button>
            <button class="filter-btn" data-filter="portrait">Portrait</button>
            <button class="filter-btn" data-filter="street">Street</button>
            <button class="filter-btn" data-filter="nature">Nature</button>
        </div>
        
        <div class="portfolio-galleries">
            <?php
            $galleries = get_all_galleries();
            
            if (!empty($galleries)): ?>
                <div class="gallery-grid">
                    <?php foreach ($galleries as $slug => $gallery): 
                        $gallery_photos = get_gallery_photos($slug);
                        $photo_count = count($gallery_photos);
                        $thumbnail = get_gallery_thumbnail($slug);
                        $gallery_url = home_url('/galleries/' . $slug . '/');
                    ?>
                        <div class="gallery-card">
                            <a href="<?php echo esc_url($gallery_url); ?>" class="gallery-link">
                                <div class="gallery-image-container">
                                    <?php if ($thumbnail): ?>
                                        <img src="<?php echo esc_url($thumbnail['display_url']); ?>" 
                                             alt="<?php echo esc_attr($gallery['name']); ?>"
                                             loading="lazy"
                                             class="gallery-image">
                                    <?php else: ?>
                                        <div class="gallery-placeholder">
                                            <div class="placeholder-icon">📷</div>
                                            <div class="placeholder-text">No photos yet</div>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <div class="gallery-overlay">
                                        <div class="gallery-info">
                                            <h3 class="gallery-title"><?php echo esc_html($gallery['name']); ?></h3>
                                            <?php if ($gallery['description']): ?>
                                                <p class="gallery-description"><?php echo esc_html($gallery['description']); ?></p>
                                            <?php endif; ?>
                                            <div class="gallery-meta">
                                                <span class="photo-count"><?php echo $photo_count; ?> photo<?php echo $photo_count !== 1 ? 's' : ''; ?></span>
                                                <span class="view-gallery">View Gallery →</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </a>
                        </div>
                    <?php endforeach; ?>
                </div>
                
                <!-- Individual Photo Grid -->
                <div class="portfolio-grid">
                    <?php
                    // Get all photos from store 
                    $store_photos = get_store_photos();
                    $portfolio_photos = array();
                    
                    // Process store photos for portfolio display
                    foreach ($store_photos as $photo) {
                        // Check if photo is marked for portfolio or show all if none are specifically marked
                        $photo_meta = get_option('store_photo_meta', array());
                        $meta = isset($photo_meta[$photo['unique_name']]) ? $photo_meta[$photo['unique_name']] : array();
                        
                        $show_in_portfolio = isset($meta['show_in_portfolio']) ? $meta['show_in_portfolio'] : true; // Default to show all
                        $tags = isset($meta['tags']) ? $meta['tags'] : array();
                        $caption = isset($meta['caption']) ? $meta['caption'] : '';
                        $orientation = isset($meta['orientation']) ? $meta['orientation'] : 'normal';
                        
                        if ($show_in_portfolio) {
                            $portfolio_photos[] = array_merge($photo, array(
                                'tags' => $tags,
                                'caption' => $caption,
                                'orientation' => $orientation,
                                'show_in_portfolio' => $show_in_portfolio
                            ));
                        }
                    }
                    
                    foreach ($portfolio_photos as $photo) {
                        $tags = $photo['tags'];
                        $tag_string = implode(' ', array_map('strtolower', $tags));
                        ?>
                        <div class="portfolio-item" data-tags="<?php echo esc_attr($tag_string); ?>">
                            <div class="portfolio-image-container <?php echo $photo['orientation'] === 'panoramic' ? 'panoramic' : ''; ?>">
                                <img src="<?php echo esc_url($photo['display_url']); ?>" 
                                     alt="<?php echo esc_attr($photo['title']); ?>"
                                     class="portfolio-image"
                                     loading="lazy">
                                
                                <div class="portfolio-overlay">
                                    <div class="portfolio-info">
                                        <h3 class="portfolio-title"><?php echo esc_html($photo['title']); ?></h3>
                                        <?php if (!empty($photo['caption'])): ?>
                                            <p class="portfolio-caption"><?php echo esc_html($photo['caption']); ?></p>
                                        <?php endif; ?>
                                        <?php if (!empty($tags)): ?>
                                            <div class="portfolio-tags">
                                                <?php foreach ($tags as $tag): ?>
                                                    <span class="tag"><?php echo esc_html($tag); ?></span>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>
                                        <a href="/store?photo=<?php echo esc_attr($photo['unique_name']); ?>" class="view-in-store">View in Store</a>
                                    </div>
                                    </div>
                                </div>
                            </div>
                            <?php
                        }
                    }
                    ?>
                </div>
            <?php else: ?>
                <div class="no-galleries">
                    <div class="no-galleries-content">
                        <div class="no-galleries-icon">🎨</div>
                        <h3>Portfolio Coming Soon</h3>
                        <p>Photography galleries are currently being organized. Please check back soon to explore my latest work!</p>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</main>

<style>
.page-header {
    text-align: center;
    margin-bottom: 50px;
    padding: 40px 20px;
}

.page-title {
    font-size: 3em;
    margin: 0 0 15px 0;
    color: #333;
}

.page-description {
    font-size: 1.3em;
    color: #666;
    margin: 0;
}

.portfolio-filters {
    text-align: center;
    margin: 40px 0;
    flex-wrap: wrap;
    gap: 10px;
    display: flex;
    justify-content: center;
}

.filter-btn {
    background: #f8f8f8;
    border: 2px solid #ddd;
    padding: 10px 20px;
    border-radius: 25px;
    cursor: pointer;
    transition: all 0.3s ease;
    font-weight: 500;
    color: #666;
}

.filter-btn:hover,
.filter-btn.active {
    background: #333;
    color: white;
    border-color: #333;
}

.gallery-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
    gap: 30px;
    margin-bottom: 60px;
}

.gallery-card {
    background: white;
    border-radius: 15px;
    overflow: hidden;
    box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
    transition: all 0.4s ease;
    position: relative;
}

.gallery-card:hover {
    transform: translateY(-10px);
    box-shadow: 0 15px 40px rgba(0, 0, 0, 0.2);
}

.gallery-link {
    display: block;
    text-decoration: none;
    color: inherit;
}

.gallery-image-container {
    position: relative;
    height: 280px;
    overflow: hidden;
}

.gallery-image {
    width: 100%;
    height: 100%;
    object-fit: cover;
    transition: transform 0.4s ease;
}

.gallery-card:hover .gallery-image {
    transform: scale(1.05);
}

.gallery-placeholder {
    width: 100%;
    height: 100%;
    background: linear-gradient(135deg, #f8f9fa, #e9ecef);
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    color: #6c757d;
}

.placeholder-icon {
    font-size: 48px;
    margin-bottom: 10px;
    opacity: 0.6;
}

.placeholder-text {
    font-size: 1.1em;
    font-weight: 500;
}

.gallery-overlay {
    position: absolute;
    bottom: 0;
    left: 0;
    right: 0;
    background: linear-gradient(transparent, rgba(0,0,0,0.9));
    color: white;
    padding: 30px 25px 25px;
    transform: translateY(20px);
    opacity: 0;
    transition: all 0.4s ease;
}

.gallery-card:hover .gallery-overlay {
    transform: translateY(0);
    opacity: 1;
}

.gallery-title {
    font-size: 1.5em;
    margin: 0 0 8px 0;
    font-weight: 600;
}

.gallery-description {
    margin: 0 0 15px 0;
    color: rgba(255,255,255,0.9);
    line-height: 1.4;
    font-size: 0.95em;
}

.gallery-meta {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.photo-count {
    background: rgba(255,255,255,0.2);
    padding: 6px 12px;
    border-radius: 15px;
    font-size: 0.85em;
    font-weight: 500;
}

.view-gallery {
    color: #4dd0e1;
    font-weight: 500;
    font-size: 0.9em;
}

.portfolio-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
    gap: 20px;
    margin-top: 40px;
}

.portfolio-item {
    transition: all 0.3s ease;
    opacity: 1;
}

.portfolio-item.hidden {
    opacity: 0;
    transform: scale(0.8);
    pointer-events: none;
}

.portfolio-image-container {
    position: relative;
    overflow: hidden;
    border-radius: 8px;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
    cursor: pointer;
    aspect-ratio: 4/3;
}

.portfolio-image-container.panoramic {
    aspect-ratio: 3/1;
    grid-column: span 2;
}

.portfolio-image {
    width: 100%;
    height: 100%;
    object-fit: cover;
    transition: transform 0.3s ease;
}

.portfolio-item:hover .portfolio-image {
    transform: scale(1.05);
}

.portfolio-overlay {
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: linear-gradient(to top, rgba(0,0,0,0.8) 0%, transparent 50%);
    opacity: 0;
    transition: opacity 0.3s ease;
    display: flex;
    align-items: flex-end;
    padding: 20px;
}

.portfolio-item:hover .portfolio-overlay {
    opacity: 1;
}

.portfolio-info {
    color: white;
}

.portfolio-title {
    margin: 0 0 8px 0;
    font-size: 1.2em;
    font-weight: 600;
}

.portfolio-caption {
    margin: 0 0 8px 0;
    font-size: 0.95em;
    color: rgba(255,255,255,0.9);
    line-height: 1.4;
    font-style: italic;
}

.portfolio-tags {
    margin: 8px 0;
}

.tag {
    display: inline-block;
    background: rgba(255,255,255,0.2);
    padding: 2px 8px;
    border-radius: 12px;
    font-size: 0.85em;
    margin-right: 5px;
    margin-bottom: 3px;
}

.view-in-store {
    display: inline-block;
    background: #0073aa;
    color: white;
    padding: 6px 12px;
    text-decoration: none;
    border-radius: 4px;
    font-size: 0.9em;
    margin-top: 8px;
    transition: background 0.3s ease;
}

.view-in-store:hover {
    background: #005177;
    color: white;
}

.no-galleries {
    text-align: center;
    padding: 80px 20px;
    background: #f8f9fa;
    border-radius: 20px;
}

.no-galleries-icon {
    font-size: 64px;
    margin-bottom: 20px;
    opacity: 0.7;
}

.no-galleries h3 {
    font-size: 2em;
    margin: 0 0 15px 0;
    color: #333;
}

.no-galleries p {
    font-size: 1.1em;
    color: #666;
    margin: 0;
    max-width: 500px;
    margin-left: auto;
    margin-right: auto;
    line-height: 1.6;
}

@media (max-width: 768px) {
    .gallery-grid {
        grid-template-columns: 1fr;
        gap: 20px;
    }
    
    .gallery-overlay {
        transform: translateY(0);
        opacity: 1;
        background: rgba(0,0,0,0.7);
    }
    
    .portfolio-grid {
        grid-template-columns: 1fr;
    }
    
    .portfolio-image-container.panoramic {
        grid-column: span 1;
        aspect-ratio: 2/1;
    }
    
    .filter-btn {
        padding: 8px 16px;
        font-size: 0.9em;
    }
}

@media (max-width: 480px) {
    .portfolio-image-container.panoramic {
        aspect-ratio: 4/3;
    }
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const filterBtns = document.querySelectorAll('.filter-btn');
    const portfolioItems = document.querySelectorAll('.portfolio-item');
    
    filterBtns.forEach(btn => {
        btn.addEventListener('click', function() {
            // Update active button
            filterBtns.forEach(b => b.classList.remove('active'));
            this.classList.add('active');
            
            const filter = this.dataset.filter;
            
            portfolioItems.forEach(item => {
                const tags = item.dataset.tags.toLowerCase();
                const shouldShow = filter === 'all' || tags.includes(filter);
                
                if (shouldShow) {
                    item.classList.remove('hidden');
                } else {
                    item.classList.add('hidden');
                }
            });
        });
    });
});
</script>

<?php get_footer(); ?>