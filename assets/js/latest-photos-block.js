(function(blocks, element, editor, components, i18n) {
    var el = element.createElement;
    var InspectorControls = editor.InspectorControls;
    var TextControl = components.TextControl;
    var RangeControl = components.RangeControl;
    var ToggleControl = components.ToggleControl;
    var PanelBody = components.PanelBody;
    var __ = i18n.__;

    blocks.registerBlockType('andykemp/latest-photos', {
        title: __('Latest Photos', 'andykemp-photography'),
        icon: 'camera',
        category: 'common',
        attributes: {
            title: {
                type: 'string',
                default: 'Latest Photos'
            },
            subtitle: {
                type: 'string',
                default: 'Explore my most recent photography'
            },
            numberOfPhotos: {
                type: 'number',
                default: 6
            },
            showButton: {
                type: 'boolean',
                default: true
            },
            buttonText: {
                type: 'string',
                default: 'View All Photos'
            },
            buttonUrl: {
                type: 'string',
                default: ''
            }
        },

        edit: function(props) {
            var attributes = props.attributes;
            var setAttributes = props.setAttributes;

            function onChangeTitle(newTitle) {
                setAttributes({ title: newTitle });
            }

            function onChangeSubtitle(newSubtitle) {
                setAttributes({ subtitle: newSubtitle });
            }

            function onChangeNumberOfPhotos(newNumber) {
                setAttributes({ numberOfPhotos: parseInt(newNumber) });
            }

            function onChangeShowButton(newValue) {
                setAttributes({ showButton: newValue });
            }

            function onChangeButtonText(newText) {
                setAttributes({ buttonText: newText });
            }

            function onChangeButtonUrl(newUrl) {
                setAttributes({ buttonUrl: newUrl });
            }

            return [
                el(InspectorControls, { key: 'inspector' },
                    el(PanelBody, { title: __('Settings', 'andykemp-photography'), initialOpen: true },
                        el(TextControl, {
                            label: __('Title', 'andykemp-photography'),
                            value: attributes.title,
                            onChange: onChangeTitle
                        }),
                        el(TextControl, {
                            label: __('Subtitle', 'andykemp-photography'),
                            value: attributes.subtitle,
                            onChange: onChangeSubtitle
                        }),
                        el(RangeControl, {
                            label: __('Number of Photos', 'andykemp-photography'),
                            value: attributes.numberOfPhotos,
                            onChange: onChangeNumberOfPhotos,
                            min: 3,
                            max: 12
                        })
                    ),
                    el(PanelBody, { title: __('Button Settings', 'andykemp-photography'), initialOpen: false },
                        el(ToggleControl, {
                            label: __('Show Button', 'andykemp-photography'),
                            checked: attributes.showButton,
                            onChange: onChangeShowButton
                        }),
                        attributes.showButton && el(TextControl, {
                            label: __('Button Text', 'andykemp-photography'),
                            value: attributes.buttonText,
                            onChange: onChangeButtonText
                        }),
                        attributes.showButton && el(TextControl, {
                            label: __('Button URL', 'andykemp-photography'),
                            value: attributes.buttonUrl,
                            onChange: onChangeButtonUrl,
                            placeholder: '/portfolio/'
                        })
                    )
                ),
                el('div', { 
                    key: 'preview',
                    className: 'latest-photos-block-preview',
                    style: {
                        padding: '20px',
                        background: '#f5f5f5',
                        borderRadius: '4px',
                        textAlign: 'center'
                    }
                },
                    el('h2', { style: { marginBottom: '10px' } }, attributes.title),
                    attributes.subtitle && el('p', { style: { color: '#666', marginBottom: '20px' } }, attributes.subtitle),
                    el('div', { 
                        style: { 
                            display: 'grid', 
                            gridTemplateColumns: 'repeat(3, 1fr)', 
                            gap: '20px',
                            marginBottom: '20px'
                        } 
                    },
                        Array(Math.min(attributes.numberOfPhotos, 6)).fill(null).map(function(_, i) {
                            return el('div', {
                                key: i,
                                style: {
                                    aspectRatio: '4/3',
                                    background: '#ddd',
                                    borderRadius: '8px',
                                    display: 'flex',
                                    alignItems: 'center',
                                    justifyContent: 'center'
                                }
                            }, el('span', { style: { fontSize: '40px' } }, '📷'));
                        })
                    ),
                    el('p', { style: { fontSize: '14px', color: '#666' } }, 
                        __('Showing ' + attributes.numberOfPhotos + ' latest uploaded photos', 'andykemp-photography')
                    ),
                    attributes.showButton && el('button', {
                        style: {
                            padding: '10px 20px',
                            background: '#0073aa',
                            color: 'white',
                            border: 'none',
                            borderRadius: '4px',
                            cursor: 'pointer'
                        }
                    }, attributes.buttonText)
                )
            ];
        },

        save: function() {
            return null; // Rendered via PHP
        }
    });
})(
    window.wp.blocks,
    window.wp.element,
    window.wp.editor || window.wp.blockEditor,
    window.wp.components,
    window.wp.i18n
);
