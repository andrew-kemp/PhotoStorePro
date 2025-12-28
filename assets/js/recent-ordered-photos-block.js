(function(blocks, element, editor, components, i18n) {
    var el = element.createElement;
    var InspectorControls = editor.InspectorControls;
    var TextControl = components.TextControl;
    var RangeControl = components.RangeControl;
    var PanelBody = components.PanelBody;
    var __ = i18n.__;

    blocks.registerBlockType('andykemp/recent-ordered-photos', {
        title: __('Recent Ordered Photos', 'andykemp-photography'),
        icon: 'cart',
        category: 'common',
        attributes: {
            title: {
                type: 'string',
                default: 'Recently Ordered'
            },
            subtitle: {
                type: 'string',
                default: 'Photos that customers love'
            },
            numberOfPhotos: {
                type: 'number',
                default: 3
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
                            min: 1,
                            max: 5
                        })
                    )
                ),
                el('div', { 
                    key: 'preview',
                    className: 'recent-ordered-photos-block-preview',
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
                            gridTemplateColumns: 'repeat(' + Math.min(attributes.numberOfPhotos, 3) + ', 1fr)', 
                            gap: '20px',
                            marginBottom: '20px'
                        } 
                    },
                        Array(attributes.numberOfPhotos).fill(null).map(function(_, i) {
                            return el('div', {
                                key: i,
                                style: {
                                    aspectRatio: '4/3',
                                    background: '#ddd',
                                    borderRadius: '8px',
                                    display: 'flex',
                                    alignItems: 'center',
                                    justifyContent: 'center',
                                    flexDirection: 'column',
                                    gap: '10px'
                                }
                            }, 
                            el('span', { style: { fontSize: '40px' } }, '🛒'),
                            el('span', { style: { fontSize: '12px', color: '#666' } }, 'Ordered'));
                        })
                    ),
                    el('p', { style: { fontSize: '14px', color: '#666' } }, 
                        __('Showing ' + attributes.numberOfPhotos + ' recently ordered photos', 'andykemp-photography')
                    )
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
