<?php 
/*
Template Name: Contact Page
*/
get_header(); ?>

<style>
/* Hide page title */
.page-template-page-contact .page-title,
.page-template-page-contact .entry-title,
.page-template-page-contact header.page-header {
    display: none !important;
}
</style>

<main class="main-content">
    <div class="container">
        <div class="contact-page-content">
            <div class="contact-info">
                <div class="contact-intro">
                    <h2>Let's Work Together</h2>
                    <p>Whether you're interested in prints from my portfolio, need coverage for a special event, or want to commission a custom outdoor portrait session, I'd love to hear from you.</p>
                    
                    <div class="contact-services">
                        <h3>Services Available</h3>
                        <ul>
                            <li><strong>Print Sales:</strong> High-quality prints from my landscape and nature portfolio</li>
                            <li><strong>Event Coverage:</strong> Capturing your special moments with a natural, documentary style</li>
                            <li><strong>Outdoor Portraits:</strong> Personal and family sessions in beautiful natural settings</li>
                            <li><strong>Commercial Work:</strong> Professional photography for businesses and organizations</li>
                        </ul>
                    </div>
                    
                    <div class="response-time">
                        <p><strong>Response Time:</strong> I typically respond to all inquiries within 24 hours. For urgent requests, please mention it in your message.</p>
                    </div>
                </div>
            </div>
            
            <div class="contact-form-section">
                <?php echo display_custom_contact_form(); ?>
            </div>
        </div>
    </div>
</main>

<style>
.contact-page-content {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 60px;
    margin-top: 40px;
    align-items: start;
}

.contact-info {
    padding-right: 20px;
}

.contact-intro h2 {
    color: #333;
    margin-bottom: 20px;
    font-size: 1.8em;
}

.contact-intro p {
    color: #666;
    line-height: 1.6;
    margin-bottom: 25px;
    font-size: 1.1em;
}

.contact-services {
    margin: 30px 0;
}

.contact-services h3 {
    color: #333;
    margin-bottom: 15px;
    font-size: 1.3em;
}

.contact-services ul {
    list-style: none;
    padding: 0;
}

.contact-services li {
    margin-bottom: 12px;
    padding-left: 20px;
    position: relative;
    color: #666;
    line-height: 1.5;
}

.contact-services li::before {
    content: "→";
    position: absolute;
    left: 0;
    color: #0073aa;
    font-weight: bold;
}

.contact-services strong {
    color: #333;
}

.response-time {
    background: #f8f8f8;
    padding: 20px;
    border-radius: 8px;
    border-left: 4px solid #0073aa;
    margin-top: 30px;
}

.response-time p {
    margin: 0;
    color: #555;
    font-size: 0.95em;
}

.page-header {
    text-align: center;
    margin-bottom: 40px;
}

.page-title {
    font-size: 2.5em;
    margin: 0 0 10px 0;
    color: #333;
}

.page-description {
    color: #666;
    font-size: 1.1em;
    margin: 0;
}

@media (max-width: 968px) {
    .contact-page-content {
        grid-template-columns: 1fr;
        gap: 40px;
    }
    
    .contact-info {
        padding-right: 0;
    }
}

@media (max-width: 768px) {
    .contact-intro h2 {
        font-size: 1.5em;
    }
    
    .contact-services h3 {
        font-size: 1.2em;
    }
}
</style>

<?php get_footer(); ?>