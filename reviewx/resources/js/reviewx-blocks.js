/*
 * Gutenberg editor registration for the ReviewX blocks.
 *
 * The blocks are rendered server-side (see Widgets\Blocks\ReviewXBlocks, which
 * proxies to the shortcodes), so the editor only needs to know they exist, expose
 * their attributes in the inspector and show a live server-rendered preview.
 * Written against the wp.* globals so it ships without a build step.
 */
(function (wp) {
    if (!wp || !wp.blocks || !wp.element || !wp.components || !wp.blockEditor) return;

    var el = wp.element.createElement;
    var Fragment = wp.element.Fragment;
    var __ = wp.i18n.__;
    var InspectorControls = wp.blockEditor.InspectorControls;
    var ServerSideRender = wp.serverSideRender;
    var PanelBody = wp.components.PanelBody;
    var TextControl = wp.components.TextControl;
    var ToggleControl = wp.components.ToggleControl;
    var RangeControl = wp.components.RangeControl;
    var SelectControl = wp.components.SelectControl;
    var Placeholder = wp.components.Placeholder;

    var onOff = function (v) { return v === 'on'; };
    var toOnOff = function (v) { return v ? 'on' : 'off'; };

    /** Shared inspector fields. `fields` = list of attribute descriptors. */
    function inspector(props, fields) {
        var a = props.attributes;
        return el(InspectorControls, {},
            el(PanelBody, { title: __('Settings', 'reviewx'), initialOpen: true },
                fields.map(function (f) {
                    if (f.type === 'toggle') {
                        return el(ToggleControl, { key: f.key, label: f.label, checked: onOff(a[f.key]), onChange: function (v) { var o = {}; o[f.key] = toOnOff(v); props.setAttributes(o); } });
                    }
                    if (f.type === 'select') {
                        return el(SelectControl, { key: f.key, label: f.label, help: f.help, value: a[f.key] || '', options: f.options, onChange: function (v) { var o = {}; o[f.key] = v; props.setAttributes(o); } });
                    }
                    if (f.type === 'range') {
                        return el(RangeControl, { key: f.key, label: f.label, value: Number(a[f.key]) || f.min, min: f.min, max: f.max, onChange: function (v) { var o = {}; o[f.key] = v; props.setAttributes(o); } });
                    }
                    return el(TextControl, { key: f.key, label: f.label, help: f.help, value: a[f.key] || '', onChange: function (v) { var o = {}; o[f.key] = v; props.setAttributes(o); } });
                })
            )
        );
    }

    var target = [
        { key: 'title', label: __('Title', 'reviewx'), help: __('Leave empty for the post title, or "false" to hide.', 'reviewx') },
        { key: 'productId', label: __('Product ID', 'reviewx'), help: __('Empty = current product/post.', 'reviewx') },
        { key: 'postId', label: __('Post ID (custom post type)', 'reviewx') },
    ];
    var toggles = [
        { key: 'filter', label: __('Filter bar', 'reviewx'), type: 'toggle' },
        { key: 'sortBy', label: __('Sort options', 'reviewx'), type: 'toggle' },
        { key: 'rating', label: __('Rating filter', 'reviewx'), type: 'toggle' },
        { key: 'attachment', label: __('Media filter', 'reviewx'), type: 'toggle' },
        { key: 'perPage', label: __('Reviews per page', 'reviewx'), type: 'range', min: 1, max: 50 },
    ];

    var blocks = {
        'reviewx/review-list': { title: __('ReviewX: Review list', 'reviewx'), icon: 'star-filled', fields: target.concat([{ key: 'postType', label: __('Post type (site-wide list; "all" = every type)', 'reviewx') }, { key: 'graph', label: __('Rating summary & graph', 'reviewx'), type: 'toggle' }, { key: 'list', label: __('Review cards', 'reviewx'), type: 'toggle' }, { key: 'product', label: __('Show reviewed product (link)', 'reviewx'), type: 'toggle' }], toggles) },
        'reviewx/review-form': { title: __('ReviewX: Reviews & form', 'reviewx'), icon: 'edit', fields: target.concat([
            { key: 'graph', label: __('Rating summary', 'reviewx'), type: 'toggle' },
            { key: 'list', label: __('Review list', 'reviewx'), type: 'toggle' },
            { key: 'form', label: __('Review form', 'reviewx'), type: 'toggle' },
        ], toggles) },
        'reviewx/criteria-graph': { title: __('ReviewX: Criteria graph', 'reviewx'), icon: 'chart-bar', fields: target.concat([{ key: 'postType', label: __('Site-wide: post type ("all" = every type)', 'reviewx') }]) },
        'reviewx/summary': { title: __('ReviewX: Rating summary', 'reviewx'), icon: 'awards', fields: target },
        'reviewx/stats': { title: __('ReviewX: Rating stats', 'reviewx'), icon: 'star-half', fields: target.concat([{ key: 'postType', label: __('Site-wide: post type ("all" = every type)', 'reviewx') }]) },
        'reviewx/star-count': { title: __('ReviewX: Star count', 'reviewx'), icon: 'star-empty', fields: target.concat([{ key: 'postType', label: __('Site-wide: post type ("all" = every type)', 'reviewx') }]) },
        'reviewx/google-reviews': { title: __('ReviewX: Google reviews', 'reviewx'), icon: 'google', fields: [
            { key: 'title', label: __('Title', 'reviewx') },
            { key: 'limit', label: __('Reviews to show', 'reviewx'), type: 'range', min: 1, max: 30 },
            { key: 'truncate', label: __('Truncate text after (characters)', 'reviewx'), type: 'range', min: 0, max: 1000 },
            { key: 'loadmore', label: __('Load more button', 'reviewx') },
        ] },
        'reviewx/reviews-with-ids': { title: __('ReviewX: Hand-picked reviews', 'reviewx'), icon: 'format-quote', fields: [
            { key: 'title', label: __('Title', 'reviewx') },
            { key: 'reviewIds', label: __('Review IDs (comma separated)', 'reviewx') },
            { key: 'product', label: __('Show reviewed product (link)', 'reviewx'), type: 'toggle' },
        ] },
        'reviewx/questions': { title: __('ReviewX: Questions', 'reviewx'), icon: 'format-chat', fields: [
            { key: 'title', label: __('Title', 'reviewx'), help: __('Leave empty for the title in the settings, or "false" to hide.', 'reviewx') },
            { key: 'postId', label: __('Post ID', 'reviewx'), help: __('Empty = this post.', 'reviewx') },
            { key: 'form', label: __('Ask form', 'reviewx'), type: 'toggle' },
            { key: 'sort', label: __('Sort by', 'reviewx'), type: 'select', options: [
                { value: '', label: __('Latest activity', 'reviewx') },
                { value: 'newest', label: __('Newest first', 'reviewx') },
                { value: 'oldest', label: __('Oldest first', 'reviewx') },
                { value: 'helpful', label: __('Most helpful', 'reviewx') },
                { value: 'replies', label: __('Most replies', 'reviewx') },
            ] },
            { key: 'perPage', label: __('Questions per page (0 = settings)', 'reviewx'), type: 'range', min: 0, max: 50 },
        ] },
    };

    // Light / dark mode, on every block (theme="…" on the shortcode). Empty = the post type's setting.
    var theme = {
        key: 'theme', type: 'select', label: __('Light / dark mode', 'reviewx'),
        help: __('Automatic matches your theme, including its dark mode switch (or uses the mode set for this post type in Widget settings).', 'reviewx'),
        options: [
            { value: '', label: __('Automatic (match the theme)', 'reviewx') },
            { value: 'light', label: __('Always light', 'reviewx') },
            { value: 'dark', label: __('Always dark', 'reviewx') },
        ],
    };

    Object.keys(blocks).forEach(function (name) {
        var def = blocks[name];
        def.fields = def.fields.concat([theme]);
        wp.blocks.registerBlockType(name, {
            title: def.title,
            icon: def.icon,
            category: 'widgets',
            edit: function (props) {
                var preview = ServerSideRender
                    ? el(ServerSideRender, { block: name, attributes: props.attributes, LoadingResponsePlaceholder: function () { return el(Placeholder, { label: def.title }, __('Loading preview…', 'reviewx')); } })
                    : el(Placeholder, { label: def.title }, __('Preview available on the front end.', 'reviewx'));
                return el(Fragment, {}, inspector(props, def.fields), el('div', { className: 'rvx-block-preview', style: { pointerEvents: 'none' } }, preview));
            },
            save: function () { return null; },
        });
    });
})(window.wp);
