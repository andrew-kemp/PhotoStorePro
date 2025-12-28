<?php
/**
 * Privacy Policy and Terms & Conditions Admin Integration
 * 
 * Add this file to your theme and include it from functions.php with:
 * require_once get_template_directory() . '/inc/privacy-terms-admin.php';
 */

// Add Privacy Policy admin menu
function privacy_policy_admin_menu() {
    add_menu_page(
        'Privacy Policy',
        'Privacy Policy',
        'manage_options',
        'privacy-policy-settings',
        'render_privacy_policy_admin_page',
        'dashicons-shield',
        32
    );
}
add_action('admin_menu', 'privacy_policy_admin_menu');

// Add Terms & Conditions admin menu
function terms_conditions_admin_menu() {
    add_menu_page(
        'Terms & Conditions',
        'Terms & Conditions',
        'manage_options',
        'terms-conditions-settings',
        'render_terms_conditions_admin_page',
        'dashicons-media-text',
        33
    );
}
add_action('admin_menu', 'terms_conditions_admin_menu');

// Privacy Policy Admin Page Render Function
function render_privacy_policy_admin_page() {
    // Handle form submission
    if (isset($_POST['update_privacy_policy']) && wp_verify_nonce($_POST['privacy_policy_nonce'], 'privacy_policy_update')) {
        $use_template = isset($_POST['privacy_policy_use_template']) ? 1 : 0;
        $custom_content = wp_kses_post($_POST['privacy_policy_custom_content']);
        
        update_option('privacy_policy_use_template', $use_template);
        update_option('privacy_policy_custom_content', $custom_content);
        
        echo '<div class="notice notice-success"><p>Privacy Policy settings updated successfully!</p></div>';
    }
    
    $use_template = get_option('privacy_policy_use_template', 1);
    $custom_content = get_option('privacy_policy_custom_content', '');
    ?>
    <div class="wrap">
        <h1>Privacy Policy Settings</h1>
        
        <div style="background: white; padding: 20px; border: 1px solid #ddd; border-radius: 4px; margin-top: 20px;">
            <form method="post">
                <?php wp_nonce_field('privacy_policy_update', 'privacy_policy_nonce'); ?>
                
                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="privacy_policy_use_template">Content Source</label>
                        </th>
                        <td>
                            <label>
                                <input type="checkbox" id="privacy_policy_use_template" name="privacy_policy_use_template" value="1" <?php checked($use_template, 1); ?> />
                                Use default template (recommended)
                            </label>
                            <p class="description">Uncheck to use custom content below</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="privacy_policy_custom_content">Custom Content</label>
                        </th>
                        <td>
                            <?php 
                            wp_editor($custom_content, 'privacy_policy_custom_content', array(
                                'textarea_rows' => 15,
                                'media_buttons' => false,
                                'teeny' => false,
                                'quicktags' => true
                            ));
                            ?>
                            <p class="description">This content will only be used if the template option is unchecked</p>
                        </td>
                    </tr>
                </table>
                
                <p class="submit">
                    <input type="submit" name="update_privacy_policy" class="button-primary" value="Save Privacy Policy Settings" />
                </p>
            </form>
        </div>
    </div>
    <?php
}

// Terms & Conditions Admin Page Render Function
function render_terms_conditions_admin_page() {
    // Handle form submission
    if (isset($_POST['update_terms_conditions']) && wp_verify_nonce($_POST['terms_conditions_nonce'], 'terms_conditions_update')) {
        $use_template = isset($_POST['terms_conditions_use_template']) ? 1 : 0;
        $custom_content = wp_kses_post($_POST['terms_conditions_custom_content']);
        
        update_option('terms_conditions_use_template', $use_template);
        update_option('terms_conditions_custom_content', $custom_content);
        
        echo '<div class="notice notice-success"><p>Terms & Conditions settings updated successfully!</p></div>';
    }
    
    $use_template = get_option('terms_conditions_use_template', 1);
    $custom_content = get_option('terms_conditions_custom_content', '');
    ?>
    <div class="wrap">
        <h1>Terms & Conditions Settings</h1>
        
        <div style="background: white; padding: 20px; border: 1px solid #ddd; border-radius: 4px; margin-top: 20px;">
            <form method="post">
                <?php wp_nonce_field('terms_conditions_update', 'terms_conditions_nonce'); ?>
                
                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="terms_conditions_use_template">Content Source</label>
                        </th>
                        <td>
                            <label>
                                <input type="checkbox" id="terms_conditions_use_template" name="terms_conditions_use_template" value="1" <?php checked($use_template, 1); ?> />
                                Use default template (recommended)
                            </label>
                            <p class="description">Uncheck to use custom content below</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="terms_conditions_custom_content">Custom Content</label>
                        </th>
                        <td>
                            <?php 
                            wp_editor($custom_content, 'terms_conditions_custom_content', array(
                                'textarea_rows' => 15,
                                'media_buttons' => false,
                                'teeny' => false,
                                'quicktags' => true
                            ));
                            ?>
                            <p class="description">This content will only be used if the template option is unchecked</p>
                        </td>
                    </tr>
                </table>
                
                <p class="submit">
                    <input type="submit" name="update_terms_conditions" class="button-primary" value="Save Terms & Conditions Settings" />
                </p>
            </form>
        </div>
    </div>
    <?php
}

// Get Privacy Policy Template Content
function get_privacy_policy_template() {
    ob_start();
    include get_template_directory() . '/template-parts/privacy-policy-default.php';
    return ob_get_clean();
}

// Get Terms & Conditions Template Content
function get_terms_conditions_template() {
    ob_start();
    include get_template_directory() . '/template-parts/terms-conditions-default.php';
    return ob_get_clean();
}
