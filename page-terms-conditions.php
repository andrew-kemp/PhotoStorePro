<?php
/**
 * Template Name: Terms & Conditions Template
 * Description: Displays terms & conditions content from admin settings
 */

get_header(); ?>

<main id="main" class="site-main terms-conditions-page">
    <div class="container">
        <?php
        while (have_posts()) :
            the_post();
        ?>
            
            <article id="post-<?php the_ID(); ?>" <?php post_class(); ?>>
                <header class="entry-header">
                    <h1 class="entry-title"><?php the_title(); ?></h1>
                </header>

                <div class="entry-content">
                    <?php
                    // Display terms & conditions content (template or custom)
                    if (function_exists('get_terms_conditions_content')) {
                        echo wp_kses_post(get_terms_conditions_content());
                    } else {
                        echo '<p>Terms & Conditions content is being updated. Please check back soon.</p>';
                    }
                    
                    // Also display any content added to the page itself
                    if (get_the_content()) {
                        echo '<div class="additional-content">';
                        the_content();
                        echo '</div>';
                    }
                    ?>
                </div>
            </article>

        <?php endwhile; ?>
    </div>
</main>

<style>
.terms-conditions-page {
    padding: 40px 0;
    background: #fff;
}

.terms-conditions-page .container {
    max-width: 900px;
    margin: 0 auto;
    padding: 0 20px;
}

.terms-conditions-page .entry-header {
    margin-bottom: 30px;
    border-bottom: 3px solid #333;
    padding-bottom: 20px;
}

.terms-conditions-page .entry-title {
    font-size: 2.5em;
    margin: 0;
    color: #333;
}

.terms-conditions-page .entry-content {
    line-height: 1.8;
    color: #444;
}

.legal-content {
    font-size: 16px;
}

.legal-content h2 {
    font-size: 1.8em;
    margin-top: 40px;
    margin-bottom: 20px;
    color: #333;
    border-bottom: 2px solid #ddd;
    padding-bottom: 10px;
}

.legal-content h3 {
    font-size: 1.4em;
    margin-top: 30px;
    margin-bottom: 15px;
    color: #444;
}

.legal-content p {
    margin-bottom: 20px;
}

.legal-content ul,
.legal-content ol {
    margin: 20px 0;
    padding-left: 40px;
}

.legal-content li {
    margin-bottom: 10px;
}

.legal-content a {
    color: #0066cc;
    text-decoration: none;
}

.legal-content a:hover {
    text-decoration: underline;
}

.legal-content em {
    color: #666;
    font-size: 0.9em;
}

.legal-content strong {
    color: #333;
}

.additional-content {
    margin-top: 40px;
    padding-top: 40px;
    border-top: 2px solid #eee;
}

@media (max-width: 768px) {
    .terms-conditions-page .entry-title {
        font-size: 2em;
    }
    
    .legal-content h2 {
        font-size: 1.5em;
    }
    
    .legal-content h3 {
        font-size: 1.2em;
    }
}
</style>

<?php get_footer(); ?>
