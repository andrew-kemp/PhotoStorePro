<?php get_header(); ?>

<main class="main-content">
    <div class="container">
        <article class="about-page">
            <?php
            $about_title = get_theme_mod('about_title', 'About Andy Kemp');
            $about_content = get_theme_mod('about_content', '');
            $profile_image_id = get_theme_mod('about_profile_image', '');
            ?>
            
            <header class="page-header">
                <h1 class="page-title"><?php echo esc_html($about_title); ?></h1>
            </header>
            
            <div class="about-content">
                <?php if ($profile_image_id): ?>
                    <div class="profile-image-container">
                        <?php echo wp_get_attachment_image($profile_image_id, 'medium', false, array('class' => 'profile-image')); ?>
                    </div>
                <?php endif; ?>
                
                <div class="about-text">
                    <?php if ($about_content): ?>
                        <?php echo wp_kses_post($about_content); ?>
                    <?php else: ?>
                        <?php
                        // Fallback to page content if no customizer content is set
                        if (have_posts()) : while (have_posts()) : the_post();
                            the_content();
                        endwhile; endif;
                        ?>
                    <?php endif; ?>
                </div>
            </div>
        </article>
    </div>
</main>

<style>
.about-page {
    max-width: 800px;
    margin: 0 auto;
    padding: 40px 20px;
}

.page-header {
    text-align: center;
    margin-bottom: 40px;
}

.page-title {
    font-size: 2.5em;
    margin: 0;
    color: #333;
}

.about-content {
    line-height: 1.6;
    color: #666;
    font-size: 1.1em;
}

.profile-image-container {
    float: left;
    margin: 0 30px 20px 0;
}

.profile-image {
    border-radius: 8px;
    box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
    max-width: 300px;
    width: 100%;
    height: auto;
}

.about-text {
    font-size: 1.1em;
    line-height: 1.6;
    color: #666;
}

.about-text p {
    margin-bottom: 1.5em;
}

.about-text p:last-child {
    margin-bottom: 0;
}

/* Mobile responsiveness */
@media (max-width: 768px) {
    .profile-image-container {
        float: none;
        text-align: center;
        margin: 0 0 20px 0;
    }
    
    .profile-image {
        max-width: 250px;
        margin: 0 auto;
    }
    
    .about-content {
        text-align: center;
    }
}
</style>

<?php get_footer(); ?>