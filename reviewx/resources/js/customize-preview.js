/*
 * Customizer live preview for Appearance → Customize → ReviewX.
 *
 * Mirrors app/Appearance/Output.php: every setting change recompiles the
 * <style id="reviewx-customizer-css"> block from the current values, per
 * scope (default = every `.rvx-storefront`, a post type that opted out of
 * inheriting = `.rvx-storefront[data-rvx-post-type="…"]`). Colours are per mode: light
 * ones apply to roots that are not dark, `dark_` twins to `[data-rvx-mode="dark"]` roots.
 * While editing, the roots show the mode picked in "Edit colours for". No refresh needed.
 */
(function (api) {
    'use strict';
    if (!api || !window.rvxAppearance) return;

    var cfg = window.rvxAppearance;
    var schema = cfg.schema;
    var controls = [];
    schema.sections.forEach(function (s) { s.controls.forEach(function (c) { controls.push(c); }); });

    function settingId(scope, id) {
        return scope === 'product' || scope === 'default'
            ? cfg.option + '[default][' + id + ']'
            : cfg.option + '[post_types][' + scope + '][' + id + ']';
    }
    function get(scope, id) {
        var s = api(settingId(scope, id));
        return s ? String(s.get() == null ? '' : s.get()).trim() : '';
    }
    function inherits(scope) {
        if (scope === 'product' || scope === 'default') return false;
        var s = api(cfg.option + '[post_types][' + scope + '][inherit]');
        if (!s) return true;
        var v = s.get();
        return v === true || v === '1' || v === 1 || v === 'true';
    }

    function isColor(v) { return /^#([0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/i.test(v) || /^rgba?\([\d\s.,%]+\)$/i.test(v); }
    function resolve(template, control, value) {
        if (value === '') return null;
        var repl = { '{v}': value };
        if (control.type === 'select') {
            if (template.indexOf('{font}') !== -1) repl['{font}'] = cfg.schema.fonts[value] || 'inherit';
            if (template.indexOf('{shadow}') !== -1) repl['{shadow}'] = cfg.schema.shadows[value] || 'none';
            if (template.indexOf('{avatar') !== -1) {
                repl['{avatar}'] = { rounded: '10px', square: '0', hidden: '9999px' }[value] || '9999px';
                repl['{avatar_display}'] = value === 'hidden' ? 'none' : 'grid';
            }
        } else if (control.type === 'color') {
            if (!isColor(value)) return null;
        } else if (control.type === 'range') {
            if (isNaN(parseFloat(value))) return null;
        }
        var out = template;
        Object.keys(repl).forEach(function (k) { out = out.split(k).join(repl[k]); });
        return out.indexOf('{') === -1 ? out : null;
    }
    function scopeSelector(root, selector) {
        selector = selector.trim();
        if (!selector) return root;
        return selector.split(',').map(function (p) { return root + ' ' + p.trim(); }).join(', ');
    }
    function modeRoot(root, mode) {
        if (mode === 'dark') return root + '[data-rvx-mode="dark"]';
        if (mode === 'light') return root + ':not([data-rvx-mode="dark"])';
        return root;
    }
    function compileScope(scope, root) {
        var blocks = {};
        controls.forEach(function (control) {
            var value = get(scope, control.id);
            if (value === '') return;
            var controlRoot = modeRoot(root, control.mode);
            control.rules.forEach(function (rule) {
                var v = resolve(rule[2], control, value);
                if (v === null) return;
                var sel = scopeSelector(controlRoot, rule[0]);
                (blocks[sel] = blocks[sel] || {})[rule[1]] = v;
            });
        });
        var css = '';
        Object.keys(blocks).forEach(function (sel) {
            css += sel + ' {\n';
            Object.keys(blocks[sel]).forEach(function (prop) {
                css += '  ' + prop + ': ' + String(blocks[sel][prop]).replace(/[<>};]/g, '') + ' !important;\n';
            });
            css += '}\n';
        });
        return css;
    }
    function compile() {
        var css = compileScope('default', '.rvx-storefront');
        Object.keys(cfg.scopes).forEach(function (scope) {
            if (scope === 'product' || inherits(scope)) return;
            css += compileScope(scope, '.rvx-storefront[data-rvx-post-type="' + scope + '"]');
        });
        return css;
    }

    var styleEl = null;
    function render() {
        if (!styleEl) {
            styleEl = document.getElementById(cfg.styleId);
            if (!styleEl) {
                styleEl = document.createElement('style');
                styleEl.id = cfg.styleId;
                document.head.appendChild(styleEl);
            }
        }
        styleEl.textContent = compile();
        loadFonts();
    }

    var loadedFonts = {};
    function loadFonts() {
        var families = [];
        ['default'].concat(Object.keys(cfg.scopes)).forEach(function (scope) {
            if (scope !== 'default' && (scope === 'product' || inherits(scope))) return;
            var f = get(scope, 'font_family');
            var g = f && cfg.schema.googleFonts[f];
            if (g && !loadedFonts[g]) { loadedFonts[g] = true; families.push(g); }
        });
        if (!families.length) return;
        var link = document.createElement('link');
        link.rel = 'stylesheet';
        link.href = 'https://fonts.googleapis.com/css2?' + families.map(function (f) { return 'family=' + f; }).join('&') + '&display=swap';
        document.head.appendChild(link);
    }

    var timer = null;
    var editMode = null;
    function schedule() {
        clearTimeout(timer);
        timer = setTimeout(function () {
            render();
            // Roots that appeared since (AJAX, pop-ups) get the edited mode too.
            if (editMode && window.rvxApplyColorMode) window.rvxApplyColorMode(editMode);
        }, 30);
    }

    // Bring the reviews into view: WooCommerce hides them behind a tab.
    function revealReviews() {
        var tab = document.querySelector('#tab-title-reviews a, .wc-tabs a[href="#tab-reviews"]');
        if (tab && !/active/.test(tab.parentNode.className || '')) {
            // WooCommerce binds the tabs with jQuery; a native click also reaches it, but
            // trigger both so themes with their own tab scripts open too.
            try { if (window.jQuery) window.jQuery(tab).trigger('click'); else tab.click(); } catch (e) { /* ignore */ }
        }
        var root = document.querySelector('.rvx-storefront');
        if (root) setTimeout(function () { root.scrollIntoView({ block: 'start', behavior: 'smooth' }); }, 400);
    }

    // Bind every appearance setting (any scope) once they exist.
    api.bind('ready', function () {
        api.each(function (setting) {
            if (setting.id.indexOf(cfg.option + '[') === 0) setting.bind(schedule);
        });
        render();
    });
    // Independent of the Customizer handshake: once the page (and WooCommerce's tab
    // script) has loaded, open the reviews tab and scroll to the widget.
    if (document.readyState === 'complete') setTimeout(revealReviews, 1200);
    else window.addEventListener('load', function () { setTimeout(revealReviews, 1200); });
    // Settings added later (rare) – keep in sync.
    api.bind('add', function (setting) {
        if (setting.id.indexOf(cfg.option + '[') === 0) setting.bind(schedule);
    });

    // Mark the roots the selected scope covers (api.preview exists once the frame is ready).
    api.bind('preview-ready', function () {
        if (!api.preview || !api.preview.bind) return;
        // Show the mode whose colours are being edited (resources/js/color-mode.js).
        api.preview.bind('rvx-edit-mode', function (mode) {
            editMode = mode === 'dark' ? 'dark' : 'light';
            if (window.rvxApplyColorMode) window.rvxApplyColorMode(editMode);
        });
        api.preview.bind('rvx-scope', function (scope) {
            document.querySelectorAll('.rvx-storefront').forEach(function (el) {
                var type = el.getAttribute('data-rvx-post-type') || 'product';
                var covered = scope === 'product' ? (type === 'product' || inherits(type)) : type === scope;
                el.classList.toggle('rvx-cz-covered', covered);
            });
        });
    });
})(window.wp && window.wp.customize);
