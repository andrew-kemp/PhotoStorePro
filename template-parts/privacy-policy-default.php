<?php
/**
 * Default Privacy Policy Template Content
 */

$site_name = get_bloginfo('name');
$site_url = get_bloginfo('url');
$contact_email = get_option('admin_email');
?>

<h2>Introduction</h2>
<p>Welcome to <?php echo esc_html($site_name); ?>. We are committed to protecting your privacy and ensuring that your personal information is handled in a safe and responsible manner.</p>

<h2>Information We Collect</h2>
<h3>Personal Information</h3>
<p>When you make a purchase or interact with our website, we may collect:</p>
<ul>
    <li>Name and contact details (email address, phone number)</li>
    <li>Billing and delivery addresses</li>
    <li>Payment information (processed securely through our payment provider)</li>
    <li>Order history and preferences</li>
</ul>

<h3>Automatically Collected Information</h3>
<p>We automatically collect certain information when you visit our website:</p>
<ul>
    <li>IP address and device information</li>
    <li>Browser type and version</li>
    <li>Pages visited and time spent on our site</li>
    <li>Referring website addresses</li>
</ul>

<h2>How We Use Your Information</h2>
<p>We use your personal information to:</p>
<ul>
    <li>Process and fulfill your orders</li>
    <li>Communicate with you about your purchases</li>
    <li>Improve our website and services</li>
    <li>Send promotional emails (with your consent)</li>
    <li>Comply with legal obligations</li>
</ul>

<h2>Cookies</h2>
<p>Our website uses cookies to enhance your browsing experience. Cookies are small text files stored on your device. We use:</p>
<ul>
    <li><strong>Essential cookies:</strong> Required for the website to function properly</li>
    <li><strong>Analytics cookies:</strong> Help us understand how visitors use our site</li>
    <li><strong>Preference cookies:</strong> Remember your settings and preferences</li>
</ul>
<p>You can manage cookie preferences through your browser settings.</p>

<h2>Data Security</h2>
<p>We implement appropriate technical and organizational measures to protect your personal information against unauthorized access, alteration, disclosure, or destruction.</p>

<h2>Third-Party Services</h2>
<p>We may use third-party services for:</p>
<ul>
    <li>Payment processing</li>
    <li>Analytics (Google Analytics)</li>
    <li>Email communications</li>
    <li>Cloud storage (Microsoft Azure)</li>
</ul>
<p>These services have their own privacy policies and handle data according to their terms.</p>

<h2>Your Rights</h2>
<p>Under data protection laws, you have the right to:</p>
<ul>
    <li>Access your personal information</li>
    <li>Correct inaccurate data</li>
    <li>Request deletion of your data</li>
    <li>Object to processing of your data</li>
    <li>Withdraw consent at any time</li>
</ul>

<h2>Data Retention</h2>
<p>We retain your personal information only for as long as necessary to fulfill the purposes outlined in this policy or as required by law.</p>

<h2>Children's Privacy</h2>
<p>Our website is not intended for children under 13 years of age. We do not knowingly collect personal information from children.</p>

<h2>Changes to This Policy</h2>
<p>We may update this privacy policy from time to time. We will notify you of any significant changes by posting the new policy on this page.</p>

<h2>Contact Us</h2>
<p>If you have any questions about this privacy policy or our data practices, please contact us at:</p>
<p>
    <strong>Email:</strong> <a href="mailto:<?php echo esc_attr($contact_email); ?>"><?php echo esc_html($contact_email); ?></a><br>
    <strong>Website:</strong> <a href="<?php echo esc_url($site_url); ?>"><?php echo esc_html($site_url); ?></a>
</p>
