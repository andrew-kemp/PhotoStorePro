    </div><!-- #content -->

    <footer id="colophon" class="site-footer">
        <div class="footer-content">
            <?php if (is_active_sidebar('footer-widgets')) : ?>
            <div class="footer-widgets">
                <?php dynamic_sidebar('footer-widgets'); ?>
            </div>
            <?php endif; ?>
            
            <div class="footer-main">
                <div class="footer-info">
                    <p class="footer-copyright">&copy; <?php echo date('Y'); ?> <?php bloginfo('name'); ?>. <?php _e('All rights reserved.', 'andykemp-photography'); ?></p>
                    <p class="footer-tagline"><?php _e('Exploring nature, one frame at a time.', 'andykemp-photography'); ?></p>
                </div>
                
                <?php 
                $social_links = andykemp_photography_get_social_links();
                if (!empty($social_links)) : ?>
                <div class="footer-social">
                    <?php foreach ($social_links as $network => $data) : ?>
                    <a href="<?php echo esc_url($data['url']); ?>" 
                       class="footer-social-link" 
                       target="_blank" 
                       rel="noopener noreferrer" 
                       aria-label="<?php echo esc_attr($data['label']); ?>">
                        <i class="<?php echo esc_attr($data['icon']); ?>"></i>
                    </a>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
            
            <div class="footer-links">
                <nav class="footer-navigation" aria-label="<?php _e('Footer Navigation', 'andykemp-photography'); ?>">
                    <?php
                    // Check if pages exist, otherwise show placeholder links
                    $privacy_page = get_page_by_path('privacy-policy');
                    $terms_page = get_page_by_path('terms-and-conditions');
                    $about_page = get_page_by_path('about');
                    $contact_page = get_page_by_path('contact');
                    ?>
                    <a href="<?php echo $about_page ? get_permalink($about_page) : home_url('/about'); ?>"><?php _e('About', 'andykemp-photography'); ?></a>
                    <span class="separator">•</span>
                    <a href="<?php echo $contact_page ? get_permalink($contact_page) : home_url('/contact'); ?>"><?php _e('Contact', 'andykemp-photography'); ?></a>
                    <span class="separator">•</span>
                    <a href="<?php echo $privacy_page ? get_permalink($privacy_page) : home_url('/privacy-policy'); ?>"><?php _e('Privacy Policy', 'andykemp-photography'); ?></a>
                    <span class="separator">•</span>
                    <a href="<?php echo $terms_page ? get_permalink($terms_page) : home_url('/terms-and-conditions'); ?>"><?php _e('Terms & Conditions', 'andykemp-photography'); ?></a>
                    <span class="separator">•</span>
                    <a href="<?php echo home_url('/store'); ?>"><?php _e('Store', 'andykemp-photography'); ?></a>
                    <span class="separator">•</span>
                    <a href="<?php echo home_url('/order-status'); ?>"><?php _e('Order Status', 'andykemp-photography'); ?></a>
                </nav>
            </div>
            
            <div class="footer-meta">
                <p>Website hosted by <a href="https://www.andykemp.com" target="_blank" rel="noopener noreferrer">Andy Kemp Cloud</a> • Theme by <a href="https://www.andykemp.com" target="_blank" rel="noopener noreferrer">www.andykemp.com</a></p>
            </div>
        </div>
    </footer><!-- #colophon -->
</div><!-- #page -->

<?php wp_footer(); ?>

<style>
/* Footer Styles */
.site-footer {
    background: var(--secondary-bg);
    color: var(--text-secondary);
    text-align: center;
    padding: 50px 20px 30px;
    border-top: 1px solid var(--border-color);
    margin-top: 60px;
}

.footer-content {
    max-width: 1200px;
    margin: 0 auto;
}

.footer-widgets {
    margin-bottom: 40px;
}

.footer-main {
    margin-bottom: 30px;
}

.footer-info p {
    margin: 8px 0;
    font-size: 14px;
}

.footer-copyright {
    font-weight: 600;
    color: var(--text-primary);
}

.footer-tagline {
    font-style: italic;
    color: var(--text-secondary);
    font-size: 13px;
}

.footer-social {
    margin-top: 20px;
    display: flex;
    justify-content: center;
    gap: 15px;
    flex-wrap: wrap;
}

.footer-links {
    margin: 25px 0;
    padding: 20px 0;
    border-top: 1px solid var(--border-color);
    border-bottom: 1px solid var(--border-color);
}

.footer-navigation {
    display: flex;
    justify-content: center;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
    font-size: 13px;
}

.footer-navigation a {
    color: var(--text-secondary);
    text-decoration: none;
    transition: color 0.3s ease;
    padding: 5px;
}

.footer-navigation a:hover {
    color: var(--accent-color);
}

.footer-navigation .separator {
    color: var(--border-color);
    font-size: 10px;
}

.footer-meta {
    margin-top: 20px;
    font-size: 12px;
    color: var(--text-secondary);
}

.footer-meta a {
    color: var(--text-secondary);
    text-decoration: none;
}

.footer-meta a:hover {
    color: var(--accent-color);
}

.footer-social-link {
    width: 40px;
    height: 40px;
    background: var(--menu-bg);
    border: 1px solid var(--border-color);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    text-decoration: none;
    color: var(--text-primary);
    transition: all 0.3s ease;
}

.footer-social-link:hover {
    background: var(--accent-color);
    color: var(--primary-bg);
    transform: translateY(-2px);
}

@media (max-width: 768px) {
    .site-footer {
        padding: 40px 15px 25px;
    }
    
    .footer-navigation {
        flex-direction: column;
        gap: 12px;
    }
    
    .footer-navigation .separator {
        display: none;
    }
    
    .footer-social {
        gap: 12px;
    }
    
    .footer-info p {
        font-size: 13px;
    }
}
</style>

</body>
</html>