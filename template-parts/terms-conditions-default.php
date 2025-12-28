<?php
/**
 * Default Terms & Conditions Template Content
 */

$site_name = get_bloginfo('name');
$site_url = get_bloginfo('url');
$contact_email = get_option('admin_email');
?>

<h2>1. Introduction</h2>
<p>Welcome to <?php echo esc_html($site_name); ?>. These terms and conditions govern your use of our website and purchase of our products.</p>

<h2>2. Acceptance of Terms</h2>
<p>By accessing or using our website, you agree to be bound by these terms and conditions. If you do not agree with any part of these terms, please do not use our website.</p>

<h2>3. Products and Services</h2>
<h3>3.1 Photography Prints</h3>
<p>We offer high-quality photography prints in various sizes and formats:</p>
<ul>
    <li>A3, A4, and 8×10 print sizes</li>
    <li>Optional framing services</li>
    <li>Digital downloads</li>
</ul>

<h3>3.2 Product Descriptions</h3>
<p>We strive to provide accurate descriptions and images of our products. However, colors may vary slightly due to monitor settings and printing processes.</p>

<h2>4. Ordering and Payment</h2>
<h3>4.1 Order Process</h3>
<p>To place an order:</p>
<ul>
    <li>Select your desired product and options</li>
    <li>Add items to your basket</li>
    <li>Proceed to checkout</li>
    <li>Provide required information</li>
    <li>Complete payment</li>
</ul>

<h3>4.2 Pricing</h3>
<p>All prices are displayed in GBP (£) and include VAT where applicable. Postage costs are calculated at checkout.</p>

<h3>4.3 Payment</h3>
<p>We accept payment via credit/debit cards and other methods displayed at checkout. Payment is processed securely through our payment provider.</p>

<h2>5. Delivery</h2>
<h3>5.1 Postage Rates</h3>
<ul>
    <li>1-3 items: £3.50</li>
    <li>4+ items: £7.00</li>
    <li>Digital downloads: Free (instant delivery)</li>
</ul>

<h3>5.2 Delivery Times</h3>
<p>Physical prints typically arrive within 5-7 business days. Digital downloads are available immediately after purchase.</p>

<h3>5.3 International Shipping</h3>
<p>International shipping rates and times vary. Please contact us for specific information.</p>

<h2>6. Returns and Refunds</h2>
<h3>6.1 Return Policy</h3>
<p>Physical prints may be returned within 14 days of receipt if they are damaged or defective. Digital downloads cannot be returned.</p>

<h3>6.2 Refund Process</h3>
<p>To request a refund, contact us with your order number and reason for return. Refunds are processed within 7-10 business days.</p>

<h2>7. Intellectual Property</h2>
<h3>7.1 Copyright</h3>
<p>All photographs and content on this website are protected by copyright and owned by <?php echo esc_html($site_name); ?>.</p>

<h3>7.2 Usage Rights</h3>
<ul>
    <li><strong>Physical prints:</strong> For personal use only. Commercial use prohibited.</li>
    <li><strong>Digital downloads:</strong> Limited to personal, non-commercial use.</li>
    <li>Reproduction, distribution, or resale is strictly prohibited.</li>
</ul>

<h2>8. Limitation of Liability</h2>
<p>To the fullest extent permitted by law, <?php echo esc_html($site_name); ?> shall not be liable for any indirect, incidental, or consequential damages arising from use of our website or products.</p>

<h2>9. Privacy</h2>
<p>Your privacy is important to us. Please review our <a href="<?php echo esc_url($site_url); ?>/privacy-policy">Privacy Policy</a> to understand how we collect and use your information.</p>

<h2>10. Changes to Terms</h2>
<p>We reserve the right to modify these terms at any time. Changes will be effective immediately upon posting to the website.</p>

<h2>11. Governing Law</h2>
<p>These terms are governed by the laws of England and Wales. Any disputes shall be subject to the exclusive jurisdiction of the courts of England and Wales.</p>

<h2>12. Contact Information</h2>
<p>For questions about these terms and conditions, please contact us:</p>
<p>
    <strong>Email:</strong> <a href="mailto:<?php echo esc_attr($contact_email); ?>"><?php echo esc_html($contact_email); ?></a><br>
    <strong>Website:</strong> <a href="<?php echo esc_url($site_url); ?>"><?php echo esc_html($site_url); ?></a>
</p>
