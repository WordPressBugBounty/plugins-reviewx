/*
 * Storefront colour mode: puts data-rvx-mode="light" or "dark" on every ReviewX root
 * (.rvx-storefront). The dark tokens in widget.css and the dark colours from
 * Appearance → Customize → ReviewX apply to roots marked "dark".
 *
 * window.rvxColorMode (app/Appearance/ColorMode.php) – the widget settings:
 *   mode          "light" / "dark" – fixed; "auto" – follow the theme
 *   darkSelector  merchant's own CSS selector(s) that mean "the theme is dark"
 *   lightSelector merchant's own CSS selector(s) that mean "the theme is light"
 *   types         the same per post type, for types that differ from the default (product)
 *
 * Per root: a shortcode's theme="…" (data-rvx-color-mode) wins, then the set of the root's
 * post type (data-rvx-post-type), then the default.
 *
 * In auto mode the strongest signal decides (data-rvx-mode-reason records which):
 *   1. the merchant's selectors – a match anywhere on the page;
 *   2. dark/light markers themes and dark-mode plugins set (classes such as "dark",
 *      "night-mode", "wp-dark-mode-active"; attributes such as data-theme="dark",
 *      data-bs-theme, data-color-scheme), on the widget's ancestors up to <html>,
 *      nearest first, so a dark section of a light page counts too;
 *   3. the page declaring only a dark color-scheme (CSS property or <meta>);
 *   4. the background behind the widget: dark when its luminance is low.
 *
 * Theme switches are followed live: class, id and attribute changes anywhere on the page
 * (every attribute when the merchant set selectors), the OS preference, background
 * transitions, saved choices applied from another tab. New roots (AJAX, pop-ups, page
 * builders) are marked as they appear. window.rvxApplyColorMode(mode?) re-applies,
 * optionally forcing a mode (Customizer preview).
 */
(function () {
    'use strict';
    if (window.rvxApplyColorMode) {
        window.rvxApplyColorMode();
        return;
    }

    var config = window.rvxColorMode || {};
    var ROOT = '.rvx-storefront';

    function modeOf(value) {
        value = String(value || '').toLowerCase().trim();
        return value === 'light' || value === 'dark' || value === 'auto' ? value : '';
    }
    function setOf(c) {
        return {
            mode: modeOf(c && c.mode) || 'auto',
            dark: String((c && c.darkSelector) || '').trim(),
            light: String((c && c.lightSelector) || '').trim(),
        };
    }
    var base = setOf(config);
    var sets = {};
    var anySelector = !!(base.dark || base.light);
    Object.keys(config.types || {}).forEach(function (type) {
        sets[type] = setOf(config.types[type]);
        if (sets[type].dark || sets[type].light) anySelector = true;
    });
    function setFor(root) {
        var type = root.getAttribute('data-rvx-post-type');
        return (type && sets[type]) || base;
    }

    // Class names themes and dark-mode plugins use, compared as whole class tokens.
    var DARK_CLASSES = [
        'dark', 'dark-mode', 'darkmode', 'dark-theme', 'theme-dark', 'is-dark', 'is-dark-theme',
        'is-dark-mode', 'has-dark-mode', 'mode-dark', 'night', 'night-mode', 'nightmode', 'is-night',
        'color-scheme-dark', 'scheme-dark', 'skin-dark', 'dark-skin', 'dark-version', 'dark-layout',
        'theme--dark', 'dark_mode', 'color-mode-dark', 'colour-mode-dark', 'dark-scheme',
        'wp-dark-mode-active', 'darkmode--activated', 'drdt-dark-mode', 'darklup-dark-mode',
        'color-switch-dark', 'site-dark-mode', 'body-dark',
    ];
    var LIGHT_CLASSES = [
        'light', 'light-mode', 'lightmode', 'light-theme', 'theme-light', 'is-light', 'is-light-theme',
        'is-light-mode', 'mode-light', 'day', 'day-mode', 'color-scheme-light', 'scheme-light',
        'skin-light', 'light-skin', 'theme--light', 'color-mode-light', 'colour-mode-light',
        'color-switch-light', 'light-scheme',
    ];
    // Attributes whose value names the mode ("dark", "night", "light", "dark-blue" …).
    var VALUE_ATTRS = [
        'data-theme', 'data-bs-theme', 'data-color-scheme', 'data-colour-scheme', 'data-color-mode',
        'data-colour-mode', 'data-mode', 'data-scheme', 'data-appearance', 'data-skin', 'data-theme-mode',
        'data-site-theme', 'data-neve-theme', 'data-ui-theme', 'data-palette', 'theme', 'color-scheme',
    ];
    // Attributes that switch dark mode on by being present or "true".
    var FLAG_ATTRS = ['data-dark-mode', 'data-darkmode', 'data-wp-dark-mode-active', 'data-dark', 'data-night-mode'];

    var darkClassSet = {};
    var lightClassSet = {};
    DARK_CLASSES.forEach(function (c) { darkClassSet[c] = true; });
    LIGHT_CLASSES.forEach(function (c) { lightClassSet[c] = true; });

    function parseColor(value) {
        var m = /rgba?\(([^)]+)\)/i.exec(String(value || ''));
        if (!m) return null;
        var parts = m[1].split(/[\s,/]+/).filter(Boolean).map(parseFloat);
        if (parts.length < 3 || parts.some(isNaN)) return null;
        return { r: parts[0], g: parts[1], b: parts[2], a: parts.length > 3 ? parts[3] : 1 };
    }

    // WCAG relative luminance, 0 (black) … 1 (white).
    function luminance(c) {
        var ch = function (v) {
            v /= 255;
            return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4);
        };
        return 0.2126 * ch(c.r) + 0.7152 * ch(c.g) + 0.0722 * ch(c.b);
    }

    function matches(selector, root) {
        if (!selector) return false;
        try {
            return !!(root.closest(selector) || document.querySelector(selector));
        } catch (e) {
            return false; // an invalid selector entered by the merchant must not break the page
        }
    }

    function describe(el) {
        if (el === document.documentElement) return 'html';
        if (el === document.body) return 'body';
        return el.tagName.toLowerCase() + (el.id ? '#' + el.id : '');
    }

    // ["dark"|"light", what matched] or null, for one element's classes and attributes.
    function markerOf(el) {
        for (var i = 0; i < FLAG_ATTRS.length; i++) {
            if (!el.hasAttribute(FLAG_ATTRS[i])) continue;
            var flag = (el.getAttribute(FLAG_ATTRS[i]) || '').toLowerCase();
            if (flag === '' || flag === 'true' || flag === '1' || flag === 'on' || flag === 'yes' || flag === 'dark') return ['dark', '[' + FLAG_ATTRS[i] + ']'];
            if (flag === 'false' || flag === '0' || flag === 'off' || flag === 'no' || flag === 'light') return ['light', '[' + FLAG_ATTRS[i] + ']'];
        }
        for (var j = 0; j < VALUE_ATTRS.length; j++) {
            var value = (el.getAttribute(VALUE_ATTRS[j]) || '').toLowerCase();
            if (!value) continue;
            if (/(^|[^a-z])(dark|night)([^a-z]|$)/.test(value)) return ['dark', '[' + VALUE_ATTRS[j] + '="' + value + '"]'];
            if (/(^|[^a-z])(light|day)([^a-z]|$)/.test(value)) return ['light', '[' + VALUE_ATTRS[j] + '="' + value + '"]'];
        }
        var list = el.classList;
        for (var k = 0; list && k < list.length; k++) {
            var token = list[k].toLowerCase();
            if (darkClassSet[token]) return ['dark', '.' + list[k]];
            if (lightClassSet[token]) return ['light', '.' + list[k]];
        }
        return null;
    }

    // Nearest marker on the root's ancestors (ReviewX roots skipped), up to <html>.
    function nearestMarker(root) {
        for (var el = root.parentElement; el; el = el.parentElement) {
            if (el.matches && el.matches(ROOT)) continue;
            var found = markerOf(el);
            if (found) return [found[0], describe(el) + found[1]];
        }
        return null;
    }

    function declaredDarkScheme() {
        var css = (window.getComputedStyle(document.documentElement).colorScheme || '').toLowerCase().trim();
        if (css === 'dark' || css === 'only dark') return true;
        var meta = document.querySelector('meta[name="color-scheme"]');
        var content = meta ? (meta.getAttribute('content') || '').toLowerCase().trim() : '';
        return content === 'dark' || content === 'only dark';
    }

    // First mostly-opaque background behind the root, ReviewX's own roots skipped.
    function backdrop(root) {
        for (var el = root.parentElement; el; el = el.parentElement) {
            if (el.matches && el.matches(ROOT)) continue;
            var color = parseColor(window.getComputedStyle(el).backgroundColor);
            if (color && color.a >= 0.5) return color;
        }
        return null;
    }

    // [mode, reason]
    function detect(root, set) {
        if (matches(set.dark, root)) return ['dark', 'selector'];
        if (matches(set.light, root)) return ['light', 'selector'];
        var marker = nearestMarker(root);
        if (marker) return [marker[0], 'marker ' + marker[1]];
        if (declaredDarkScheme()) return ['dark', 'color-scheme'];
        var color = backdrop(root);
        if (color) return [luminance(color) < 0.2 ? 'dark' : 'light', 'background'];
        return ['light', 'default'];
    }

    var forcedMode = null;
    function resolve(root) {
        if (forcedMode && forcedMode !== 'auto') return [forcedMode, 'preview'];
        var set = setFor(root);
        var own = modeOf(root.getAttribute('data-rvx-color-mode'));
        var mode = forcedMode === 'auto' ? 'auto' : own || set.mode;
        if (mode === 'auto') return detect(root, set);
        // A fixed mode against the page's own (dark reviews on a light page) needs a backdrop.
        return [mode, own ? 'theme="' + own + '"' : 'fixed', detect(root, set)[0] !== mode];
    }

    function apply(scope) {
        var roots = [];
        if (scope && scope.matches && scope.matches(ROOT)) roots.push(scope);
        if (scope && scope.querySelectorAll) roots = roots.concat([].slice.call(scope.querySelectorAll(ROOT)));
        roots.forEach(function (root) {
            var result = resolve(root);
            if (root.getAttribute('data-rvx-mode') !== result[0]) root.setAttribute('data-rvx-mode', result[0]);
            if (root.getAttribute('data-rvx-mode-reason') !== result[1]) root.setAttribute('data-rvx-mode-reason', result[1]);
            if (result[2]) {
                if (!root.hasAttribute('data-rvx-backdrop')) root.setAttribute('data-rvx-backdrop', '');
            } else if (root.hasAttribute('data-rvx-backdrop')) {
                root.removeAttribute('data-rvx-backdrop');
            }
        });
    }

    var frame = 0;
    var settleTimer = 0;
    function schedule() {
        if (frame) window.cancelAnimationFrame(frame);
        frame = window.requestAnimationFrame(function () {
            frame = 0;
            apply(document);
        });
        // A theme switch often fades the background; read it again once it has settled.
        clearTimeout(settleTimer);
        settleTimer = setTimeout(function () { apply(document); }, 450);
    }

    window.rvxApplyColorMode = function (force) {
        forcedMode = force === 'light' || force === 'dark' || force === 'auto' ? force : null;
        apply(document);
    };

    apply(document);

    if (!window.MutationObserver) return;

    // Any root may follow the theme (its post type or a shortcode's theme="auto"), so theme
    // changes are always watched; with merchant selectors, every attribute can matter.
    var options = { childList: true, subtree: true, attributes: true };
    if (!anySelector) options.attributeFilter = ['class', 'id', 'style', 'data-rvx-color-mode'].concat(VALUE_ATTRS, FLAG_ATTRS);
    new MutationObserver(function (mutations) {
        var themeChanged = false;
        for (var i = 0; i < mutations.length; i++) {
            var mutation = mutations[i];
            if (mutation.type === 'childList') {
                for (var j = 0; j < mutation.addedNodes.length; j++) {
                    if (mutation.addedNodes[j].nodeType === 1) apply(mutation.addedNodes[j]);
                }
                // A theme can also switch by swapping a stylesheet in <head>.
                if (mutation.target && /^(HEAD|HTML|BODY)$/.test(mutation.target.nodeName)) themeChanged = true;
            } else {
                var name = mutation.attributeName || '';
                // Our own attributes are not a theme change; inline styles only count on
                // <html>/<body> (sliders and animations rewrite them on every frame elsewhere).
                var own = /^data-rvx-(mode|mode-reason|backdrop)$/.test(name) && mutation.target.matches && mutation.target.matches(ROOT);
                var animated = name === 'style' && mutation.target !== document.documentElement && mutation.target !== document.body;
                if (!own && !animated) themeChanged = true;
            }
        }
        if (themeChanged) schedule();
    }).observe(document.documentElement, options);

    if (window.matchMedia) {
        var media = window.matchMedia('(prefers-color-scheme: dark)');
        if (media.addEventListener) media.addEventListener('change', schedule);
        else if (media.addListener) media.addListener(schedule);
    }
    document.addEventListener('transitionend', function (event) {
        if (event.propertyName === 'background-color' || event.propertyName === 'background') schedule();
    }, true);
    window.addEventListener('load', schedule);
    // Theme scripts that apply a choice saved in another tab, or restore a cached page.
    window.addEventListener('storage', schedule);
    window.addEventListener('pageshow', schedule);
})();
