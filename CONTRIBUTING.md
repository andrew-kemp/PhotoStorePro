# Contributing to PhotoStore Pro

Thank you for your interest in contributing to PhotoStore Pro! This document provides guidelines for contributing to this WordPress photography theme.

## 🚀 Getting Started

### Prerequisites

Before contributing, ensure you have:
- WordPress development environment (Local, MAMP, XAMPP, etc.)
- PHP 7.4 or higher
- Composer installed
- Git installed
- Code editor (VS Code, PHPStorm, etc.)

### Setting Up Development Environment

1. **Clone the repository**
```bash
git clone https://github.com/yourusername/PhotoStorePro.git
cd PhotoStorePro
```

2. **Install dependencies**
```bash
composer install
```

3. **Create a WordPress site**
- Set up a local WordPress installation
- Place theme in `wp-content/themes/PhotoStorePro`
- Activate the theme

4. **Enable debugging**
Add to your `wp-config.php`:
```php
define('WP_DEBUG', true);
define('WP_DEBUG_LOG', true);
define('WP_DEBUG_DISPLAY', false);
```

## 📋 Development Guidelines

### Code Standards

#### PHP
- Follow [WordPress PHP Coding Standards](https://developer.wordpress.org/coding-standards/wordpress-coding-standards/php/)
- Use meaningful variable and function names
- Add PHPDoc comments for all functions
- Sanitize all inputs
- Escape all outputs

Example:
```php
/**
 * Get all store photos with metadata
 *
 * @return array Array of photo objects with metadata
 */
function get_store_photos() {
    // Implementation
}
```

#### JavaScript
- Use ES5 for compatibility (or transpile ES6+)
- Follow [WordPress JavaScript Coding Standards](https://developer.wordpress.org/coding-standards/wordpress-coding-standards/javascript/)
- Use jQuery for DOM manipulation
- Always use strict mode
- Comment complex logic

#### CSS
- Follow [WordPress CSS Coding Standards](https://developer.wordpress.org/coding-standards/wordpress-coding-standards/css/)
- Use CSS custom properties for theming
- Mobile-first responsive design
- Support modern browsers (last 2 versions)

### File Organization

```
PhotoStorePro/
├── assets/
│   ├── css/           # Stylesheets
│   ├── js/            # JavaScript files
│   └── images/        # Theme images
├── blocks/            # Gutenberg block registrations
├── inc/               # Include files
├── template-parts/    # Reusable template parts
├── *.php             # Template files
└── functions.php     # Main functions file
```

### Naming Conventions

- **Functions**: `prefix_function_name()` (e.g., `photostore_get_photos()`)
- **Classes**: `PascalCase` (e.g., `PhotoStore_Order_Manager`)
- **Files**: `lowercase-with-hyphens.php`
- **CSS Classes**: `kebab-case` (e.g., `.photo-gallery`)
- **JavaScript**: `camelCase` for functions and variables

## 🔄 Contribution Process

### 1. Fork the Repository

Click the "Fork" button on GitHub to create your own copy.

### 2. Create a Feature Branch

```bash
git checkout -b feature/your-feature-name
```

Branch naming conventions:
- `feature/description` - New features
- `bugfix/description` - Bug fixes
- `enhancement/description` - Improvements to existing features
- `docs/description` - Documentation updates

### 3. Make Your Changes

- Write clean, well-documented code
- Follow the code standards above
- Test thoroughly in multiple browsers
- Ensure no PHP/JavaScript errors

### 4. Test Your Changes

- Test on latest WordPress version
- Test on PHP 7.4 and 8.0+
- Test responsive design on mobile/tablet
- Test with Azure enabled and disabled
- Test with Stripe test mode
- Check browser console for errors

### 5. Commit Your Changes

Write clear, descriptive commit messages:

```bash
git commit -m "Add feature: User profile photo upload"
```

Good commit message format:
```
[Type] Short description (50 chars or less)

Longer explanation if needed (wrap at 72 chars)

- Bullet points for multiple changes
- Reference issue numbers: Fixes #123
```

Types:
- `feat`: New feature
- `fix`: Bug fix
- `docs`: Documentation changes
- `style`: Code style changes (formatting)
- `refactor`: Code refactoring
- `test`: Adding tests
- `chore`: Build process or tooling changes

### 6. Push to Your Fork

```bash
git push origin feature/your-feature-name
```

### 7. Create a Pull Request

1. Go to the original repository
2. Click "New Pull Request"
3. Select your fork and branch
4. Fill out the PR template:
   - Description of changes
   - Testing performed
   - Screenshots (if UI changes)
   - Related issues

## 🐛 Reporting Bugs

### Before Reporting

1. Check existing issues
2. Test on latest version
3. Test with default WordPress theme
4. Disable other plugins to check for conflicts

### Bug Report Format

```markdown
**Describe the bug**
Clear description of what the bug is.

**To Reproduce**
1. Go to '...'
2. Click on '...'
3. See error

**Expected behavior**
What you expected to happen.

**Screenshots**
If applicable, add screenshots.

**Environment:**
- WordPress version:
- PHP version:
- Theme version:
- Browser:
- Azure enabled: Yes/No
```

## 💡 Feature Requests

Feature requests are welcome! Please:

1. Search existing feature requests first
2. Clearly describe the feature
3. Explain the use case
4. Provide examples if possible

## 🧪 Testing Checklist

Before submitting a PR, verify:

- [ ] No PHP errors or warnings
- [ ] No JavaScript console errors
- [ ] Works on WordPress 5.8+
- [ ] Works on PHP 7.4 and 8.0+
- [ ] Responsive design works on mobile/tablet
- [ ] No conflicts with popular plugins
- [ ] Azure integration still works (if applicable)
- [ ] Stripe integration still works (if applicable)
- [ ] Email system sends correctly
- [ ] Order management functions properly
- [ ] Follows WordPress coding standards
- [ ] Code is documented
- [ ] No security vulnerabilities introduced

## 📚 Resources

### WordPress Development
- [WordPress Developer Handbook](https://developer.wordpress.org/)
- [WordPress Coding Standards](https://developer.wordpress.org/coding-standards/)
- [Theme Handbook](https://developer.wordpress.org/themes/)
- [Plugin Handbook](https://developer.wordpress.org/plugins/)

### APIs Used
- [Stripe PHP SDK](https://stripe.com/docs/api/php)
- [Azure Blob Storage PHP SDK](https://docs.microsoft.com/en-us/azure/storage/blobs/storage-quickstart-blobs-php)
- [WordPress AJAX](https://codex.wordpress.org/AJAX_in_Plugins)

## 🚫 What Not to Contribute

Please avoid:

- Changing pricing logic without discussion
- Removing core features
- Adding heavy dependencies without justification
- Code that doesn't follow WordPress standards
- Untested code
- Breaking changes without migration path
- Features that only benefit one specific use case

## 📄 License

By contributing, you agree that your contributions will be licensed under the same license as the project.

## ❓ Questions?

If you have questions about contributing:
- Open a GitHub Discussion
- Contact: andy@andykemp.photography

## 🙏 Thank You!

Your contributions help make PhotoStore Pro better for photographers worldwide!
