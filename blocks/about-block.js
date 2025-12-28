(function(blocks, i18n, element, components, data) {
    var el = element.createElement;
    var __ = i18n.__;
    var Fragment = element.Fragment;
    var InspectorControls = wp.blockEditor.InspectorControls;
    var PanelBody = components.PanelBody;
    var ToggleControl = components.ToggleControl;
    var SelectControl = components.SelectControl;
    var Placeholder = components.Placeholder;
    var useSelect = data.useSelect;

    blocks.registerBlockType('andykemp/about-section', {
        title: __('About Section'),
        description: __('Display your about information with profile photo and excerpt.'),
        icon: 'admin-users',
        category: 'widgets',
        attributes: {
            showImage: {
                type: 'boolean',
                default: true
            },
            showExcerpt: {
                type: 'boolean',
                default: true
            },
            alignment: {
                type: 'string',
                default: 'left'
            }
        },

        edit: function(props) {
            var attributes = props.attributes;
            var setAttributes = props.setAttributes;

            // Get customizer data (this would normally come from a REST API endpoint)
            var aboutData = useSelect(function(select) {
                // In a real implementation, you'd fetch this from customizer
                return {
                    hasImage: true, // Placeholder - would check if profile image is set
                    hasExcerpt: true, // Placeholder - would check if excerpt is set
                    title: 'About Andy Kemp',
                    excerpt: 'Professional photographer specializing in landscapes and portraits...'
                };
            }, []);

            var inspectorControls = el(InspectorControls, {},
                el(PanelBody, { title: __('Block Settings'), initialOpen: true },
                    el(ToggleControl, {
                        label: __('Show Profile Image'),
                        checked: attributes.showImage,
                        onChange: function(value) {
                            setAttributes({ showImage: value });
                        }
                    }),
                    el(ToggleControl, {
                        label: __('Show Excerpt'),
                        checked: attributes.showExcerpt,
                        onChange: function(value) {
                            setAttributes({ showExcerpt: value });
                        }
                    }),
                    el(SelectControl, {
                        label: __('Image Alignment'),
                        value: attributes.alignment,
                        onChange: function(value) {
                            setAttributes({ alignment: value });
                        },
                        options: [
                            { label: __('Left'), value: 'left' },
                            { label: __('Right'), value: 'right' }
                        ]
                    })
                )
            );

            var blockContent;

            if (!aboutData.hasImage && !aboutData.hasExcerpt) {
                blockContent = el(Placeholder, {
                    icon: 'admin-users',
                    label: __('About Section'),
                    instructions: __('Please configure your about content in Appearance > Customize > About Page Settings.')
                });
            } else {
                var imageElement = null;
                if (attributes.showImage && aboutData.hasImage) {
                    imageElement = el('div', { className: 'about-image-placeholder' },
                        el('div', { 
                            className: 'profile-photo-placeholder',
                            style: {
                                width: '150px',
                                height: '150px',
                                borderRadius: '50%',
                                background: '#ddd',
                                display: 'flex',
                                alignItems: 'center',
                                justifyContent: 'center',
                                color: '#666',
                                fontSize: '14px'
                            }
                        }, 'Profile Image')
                    );
                }

                var textElement = el('div', { className: 'about-content-placeholder' },
                    el('h3', { style: { margin: '0 0 10px 0' } }, aboutData.title),
                    attributes.showExcerpt && aboutData.hasExcerpt ? 
                        el('p', { style: { color: '#666', lineHeight: '1.5' } }, 
                            aboutData.excerpt.length > 100 ? aboutData.excerpt.substring(0, 100) + '...' : aboutData.excerpt
                        ) : null,
                    el('a', { 
                        href: '#', 
                        style: { 
                            color: '#0073aa', 
                            textDecoration: 'none',
                            fontWeight: '500'
                        }
                    }, 'Learn More About Andy →')
                );

                var flexDirection = attributes.alignment === 'right' ? 'row-reverse' : 'row';

                blockContent = el('div', {
                    className: 'about-section-preview',
                    style: {
                        display: 'flex',
                        flexDirection: flexDirection,
                        gap: '30px',
                        alignItems: 'center',
                        padding: '30px',
                        background: '#f9f9f9',
                        borderRadius: '8px',
                        border: '2px dashed #ddd'
                    }
                }, imageElement, textElement);
            }

            return el(Fragment, {},
                inspectorControls,
                blockContent
            );
        },

        save: function() {
            // Return null to use PHP render callback
            return null;
        }
    });

})(
    window.wp.blocks,
    window.wp.i18n,
    window.wp.element,
    window.wp.components,
    window.wp.data
);