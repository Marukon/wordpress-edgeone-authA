(function(wp) {
    var addFilter = wp.hooks.addFilter;
    var el = wp.element.createElement;
    var InspectorControls = wp.blockEditor.InspectorControls;
    var PanelBody = wp.components.PanelBody;
    var ToggleControl = wp.components.ToggleControl;
    var TextControl = wp.components.TextControl;
    var createHigherOrderComponent = wp.compose.createHigherOrderComponent;

    function addEdgeOneAttributes(settings, name) {
        if (name === 'core/image' || name === 'core/video') {
            if (!settings.attributes) settings.attributes = {};
            settings.attributes.edgeoneAuth = { type: 'boolean', default: false };
            settings.attributes.edgeoneWidth = { type: 'string', default: '' };
            settings.attributes.edgeoneHeight = { type: 'string', default: '' };
        }
        return settings;
    }
    addFilter('blocks.registerBlockType', 'edgeone/add-attributes', addEdgeOneAttributes);

    var withEdgeOneControls = createHigherOrderComponent(function(BlockEdit) {
        return function(props) {
            var name = props.name;
            if (name !== 'core/image' && name !== 'core/video') return el(BlockEdit, props);

            var attributes = props.attributes;
            var setAttributes = props.setAttributes;

            return el(
                wp.element.Fragment, {},
                el(BlockEdit, props),
                el(InspectorControls, {},
                    el(PanelBody, { title: 'EdgeOne & 尺寸设置', initialOpen: true },
                        el(ToggleControl, {
                            label: '启用 EdgeOne 鉴权',
                            checked: attributes.edgeoneAuth || false,
                            help: '前端按需批量获取实时签名 URL（兼容页面缓存）',
                            onChange: function(val) { setAttributes({ edgeoneAuth: val }); }
                        }),
                        el('hr', {}),
                        el('p', { style: { fontSize: '12px', color: '#666', marginBottom: '10px' } },
                            '强制尺寸 (覆盖主题 CSS)'
                        ),
                        el(TextControl, {
                            label: '宽度 (Width)',
                            value: attributes.edgeoneWidth || '',
                            placeholder: '如: 500 或 100%',
                            help: '自动补齐 px',
                            onChange: function(val) { setAttributes({ edgeoneWidth: val }); }
                        }),
                        el(TextControl, {
                            label: '高度 (Height)',
                            value: attributes.edgeoneHeight || '',
                            placeholder: '如: 300 或 auto',
                            onChange: function(val) { setAttributes({ edgeoneHeight: val }); }
                        })
                    )
                )
            );
        };
    }, 'withEdgeOneControls');

    addFilter('editor.BlockEdit', 'edgeone/with-inspector-controls', withEdgeOneControls);
})(window.wp);
