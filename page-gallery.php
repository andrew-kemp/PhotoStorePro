<?php
/**
 * Template Name: Gallery Index
 * Shows a grid of galleries (one random thumbnail per gallery) with filter buttons
 */
get_header();

?>
<main id="primary" class="main-content">
    <div class="container">
        <header class="page-header" style="text-align: center; margin-bottom: 40px;">
            <h1 class="page-title">Gallery</h1>
            <p class="page-description">Explore my photography organized by galleries</p>
        </header>

        <?php
        $galleries = function_exists('get_all_galleries') ? get_all_galleries() : array();
        ?>

        <!-- Filter Buttons -->
        <div class="gallery-filters" style="text-align: center; margin-bottom: 40px;">
            <button class="filter-btn active" data-filter="all">All</button>
            <?php foreach ($galleries as $slug => $gallery) : ?>
                <button class="filter-btn" data-filter="<?php echo esc_attr($slug); ?>"><?php echo esc_html($gallery['name']); ?></button>
            <?php endforeach; ?>
        </div>

        <div class="store-gallery galleries-index">
            <?php
            if (!empty($galleries)) :
                foreach ($galleries as $slug => $gallery) :
                    // Get all photos for this gallery (tag based)
                    $photos = function_exists('get_gallery_photos') ? get_gallery_photos($slug) : array();
                    if (empty($photos)) continue;

                    // Pick a random photo for the thumbnail each page load
                    $rand_key = array_rand($photos);
                    $photo = $photos[$rand_key];

                    $unique = isset($photo['unique_name']) ? $photo['unique_name'] : '';
                    $photo_count = count($photos);
                    
                    // Use gallery caption instead of photo caption
                    $default_caption = 'Photography collection featuring ' . strtolower($gallery['name']) . ' images';
                    $gallery_caption = !empty($gallery['description']) ? $gallery['description'] : $default_caption;

                    // Choose thumbnails/display urls (fallbacks)
                    $thumb = isset($photo['thumbnail_url']) ? $photo['thumbnail_url'] : (isset($photo['display_url']) ? $photo['display_url'] : $photo['url']);
                    $display = isset($photo['display_url']) ? $photo['display_url'] : (isset($photo['full_url']) ? $photo['full_url'] : $photo['url']);
            ?>
                <div class="photo-item gallery-card" data-gallery="<?php echo esc_attr($slug); ?>">
                    <div class="photo-container">
                        <img src="<?php echo esc_url($thumb); ?>" alt="<?php echo esc_attr($gallery['name']); ?>" loading="lazy">

                        <div class="photo-overlay">
                            <a href="<?php echo esc_url(home_url('/galleries/' . $slug . '/')); ?>" class="view-gallery-btn">
                                <i class="fas fa-eye"></i> View Gallery
                            </a>
                        </div>
                    </div>

                    <div class="photo-info">
                        <h3><?php echo esc_html($gallery['name']); ?></h3>
                        <p style="font-size: 14px; color: #999; margin: 5px 0;"><?php echo esc_html($gallery_caption); ?></p>
                        <p style="font-size: 13px; color: #666;"><?php echo $photo_count; ?> <?php echo $photo_count === 1 ? 'photo' : 'photos'; ?></p>
                    </div>
                </div>

            <?php endforeach; else: ?>
                <div class="no-store-photos">
                    <p>No galleries available yet.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</main>

<style>
.gallery-filters {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: 10px;
}

.filter-btn {
    padding: 10px 24px;
    border: none;
    border-radius: 25px;
    background: white;
    color: #333;
    cursor: pointer;
    font-size: 14px;
    transition: all 0.3s ease;
}

.filter-btn:hover,
.filter-btn.active {
    background: #4a90e2;
    color: white;
}

.gallery-card {
    transition: opacity 0.3s ease;
}

.gallery-card.hidden {
    display: none;
}

.view-gallery-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 10px 20px;
    background: white;
    color: #333;
    border-radius: 25px;
    text-decoration: none;
    font-weight: 500;
}

.view-gallery-btn:hover {
    background: #f0f0f0;
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const filterBtns = document.querySelectorAll('.filter-btn');
    const galleryCards = document.querySelectorAll('.gallery-card');

    filterBtns.forEach(btn => {
        btn.addEventListener('click', function() {
            const filter = this.getAttribute('data-filter');

            // Update active button
            filterBtns.forEach(b => b.classList.remove('active'));
            this.classList.add('active');

            // Filter galleries
            galleryCards.forEach(card => {
                if (filter === 'all' || card.getAttribute('data-gallery') === filter) {
                    card.classList.remove('hidden');
                } else {
                    card.classList.add('hidden');
                }
            });
        });
    });
});
</script>

<?php get_footer();
