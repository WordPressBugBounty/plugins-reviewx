/*
 * Controls pane for Appearance → Customize → ReviewX.
 *
 * - Shows only the controls of the post type picked in the "Post type" selector, and
 *   only the colour controls of the mode picked in "Edit colours for" (light / dark).
 *   The preview shows that mode while editing.
 * - Greys the sections out while that type inherits the Product look, and locks its
 *   light & dark mode while it uses the Product widget settings.
 * - Navigates the preview to a page of the selected post type.
 * - Adds "Reset to default" buttons (per section, and all sections from the
 *   Post type section) and per-control clear buttons.
 */
(function (api, $) {
    'use strict';
    if (!api || !window.rvxAppearance) return;

    var cfg = window.rvxAppearance;
    var option = cfg.option;
    var scopeSetting = cfg.scopeSetting;
    var editModeSetting = cfg.editModeSetting;
    var MODE_SECTION = 'rvx_appearance_color_mode';

    // Colour controls exist per mode (Schema: "dark_<id>" twins); other controls have none.
    var modeById = {};
    cfg.schema.sections.forEach(function (section) {
        section.controls.forEach(function (c) { if (c.mode) modeById[c.id] = c.mode; });
    });
    function currentEditMode() {
        var s = editModeSetting ? api(editModeSetting) : null;
        return s && s.get() === 'dark' ? 'dark' : 'light';
    }
    function inEditMode(key) {
        return !modeById[key] || modeById[key] === currentEditMode();
    }

    function scopeOf(control) {
        var m = control.id.match(/^rvx_appearance\[(default|post_types)\](?:\[([^\]]+)\])?\[([^\]]+)\]$/);
        if (!m) return null;
        return { scope: m[1] === 'default' ? 'product' : m[2], key: m[3] };
    }
    // Light & dark mode controls: rvx_widget_color[<type>][mode|dark|light] (widget settings).
    function colorScopeOf(control) {
        var m = control.id.match(/^rvx_widget_color\[([^\]]+)\]\[([^\]]+)\]$/);
        return m ? { scope: m[1], key: m[2] } : null;
    }
    function inheritSetting(scope) {
        return scope === 'product' ? null : api(option + '[post_types][' + scope + '][inherit]');
    }
    function inherits(scope) {
        var s = inheritSetting(scope);
        if (!s) return false;
        var v = s.get();
        return v === true || v === '1' || v === 1 || v === 'true';
    }
    function currentScope() {
        var s = api(scopeSetting);
        var v = s ? s.get() : 'product';
        return cfg.scopes[v] ? v : 'product';
    }

    function applyScope() {
        var scope = currentScope();
        var locked = inherits(scope);
        var widgetLocked = !!(cfg.widgetInherit || {})[scope];
        api.control.each(function (control) {
            var color = colorScopeOf(control);
            if (color) {
                var shown = color.scope === scope;
                control.container.toggle(shown);
                control.container.toggleClass('rvx-cz-locked', shown && widgetLocked);
                control.container.find('select, input').prop('disabled', shown && widgetLocked);
                return;
            }
            var info = scopeOf(control);
            if (!info) return;
            if (info.key === 'inherit') {
                // Inherit switches: show only the one for the selected type.
                control.container.toggle(info.scope === scope);
                return;
            }
            var visible = info.scope === scope && inEditMode(info.key);
            control.container.toggle(visible);
            control.container.toggleClass('rvx-cz-locked', visible && locked);
        });
        var modeSection = api.section(MODE_SECTION);
        if (modeSection) {
            var $modeNote = modeSection.container.find('.rvx-cz-widget-inherit-note');
            if (!$modeNote.length) {
                $modeNote = $('<p class="rvx-cz-inherit-note rvx-cz-widget-inherit-note description"></p>').text(cfg.i18n.widgetInheriting);
                modeSection.container.find('.customize-section-title').after($modeNote);
            }
            $modeNote.toggle(widgetLocked);
        }
        api.section.each(function (section) {
            if (section.id.indexOf('rvx_appearance_') !== 0 || section.id === 'rvx_appearance_scope' || section.id === MODE_SECTION) return;
            var $el = section.container;
            $el.toggleClass('rvx-cz-section--locked', locked);
            var $note = $el.find('.rvx-cz-inherit-note');
            if (!$note.length) {
                $note = $('<p class="rvx-cz-inherit-note description"></p>').text(cfg.i18n.inheriting);
                $el.find('.customize-section-title').after($note);
            }
            $note.toggle(locked);
            var $editing = $el.find('.rvx-cz-editing');
            if (!$editing.length) {
                $editing = $('<span class="rvx-cz-editing"></span>');
                $el.find('.customize-section-title h3').append($editing);
            }
            var colours = currentEditMode() === 'dark' ? cfg.i18n.darkColours : cfg.i18n.lightColours;
            $editing.text(cfg.i18n.editing.replace('%s', (cfg.scopes[scope] || scope) + ' · ' + colours));
        });
        refreshResetState();
        // Tell the preview which roots are covered by the current scope, and which mode to show.
        api.previewer.send('rvx-scope', scope);
        api.previewer.send('rvx-edit-mode', currentEditMode());
    }

    function navigatePreview(scope) {
        var url = cfg.sampleUrls[scope];
        if (!url) return;
        var current = api.previewer.previewUrl.get() || '';
        if (current.indexOf(url) === 0) return;
        api.previewer.previewUrl.set(url);
    }

    function isSet(value) {
        return !(value === '' || value === null || value === undefined);
    }

    // The scope's own controls, optionally only those of one section. A section reset keeps
    // the other mode's colours; "reset all" (no section) clears both modes.
    function controlsOf(scope, sectionId) {
        var list = [];
        api.control.each(function (control) {
            var info = scopeOf(control);
            if (!info || info.scope !== scope || info.key === 'inherit') return;
            if (sectionId && !inEditMode(info.key)) return;
            var section = control.section();
            if (sectionId ? section !== sectionId : section.indexOf('rvx_appearance_') !== 0) return;
            list.push(control);
        });
        return list;
    }

    // Empty = "use the default look". Colour pickers keep their own swatch, and
    // only core's Clear button empties input, swatch and setting together.
    function resetControl(control) {
        control.container.find('.wp-picker-clear').trigger('click');
        control.setting.set('');
        control.container.find('input[type="range"]').each(function () { this.value = this.min; });
    }

    function resetButton(label, hint) {
        var $btn = $('<button type="button" class="button rvx-cz-reset"><span class="dashicons dashicons-image-rotate" aria-hidden="true"></span><span class="rvx-cz-reset__label"></span></button>');
        $btn.attr('title', hint).find('.rvx-cz-reset__label').text(label);
        return $btn;
    }

    // A button is live only when there is something to reset: the section (or,
    // for "reset all", the post type) has a value set and does not inherit.
    function refreshResetState() {
        var scope = currentScope();
        var locked = inherits(scope);
        api.section.each(function (section) {
            var $btn = section.container.find('.customize-section-title .rvx-cz-reset');
            if (!$btn.length) return;
            var controls = section.id === 'rvx_appearance_scope' ? controlsOf(scope) : controlsOf(scope, section.id);
            var dirty = controls.some(function (control) { return isSet(control.setting.get()); });
            $btn.prop('disabled', locked || !dirty);
        });
    }

    var refreshQueued = false;
    function queueRefresh() {
        if (refreshQueued) return;
        refreshQueued = true;
        setTimeout(function () { refreshQueued = false; refreshResetState(); }, 30);
    }

    function addResetButtons() {
        api.section.each(function (section) {
            if (section.id.indexOf('rvx_appearance_') !== 0 || section.id === MODE_SECTION) return;
            var $title = section.container.find('.customize-section-title');
            if ($title.find('.rvx-cz-reset').length) return;
            var all = section.id === 'rvx_appearance_scope';
            var $btn = all ? resetButton(cfg.i18n.resetAll, cfg.i18n.resetAllHint) : resetButton(cfg.i18n.reset, cfg.i18n.resetHint);
            $btn.on('click', function () {
                var scope = currentScope();
                (all ? controlsOf(scope) : controlsOf(scope, section.id)).forEach(resetControl);
                refreshResetState();
            });
            $title.append($btn);
        });
        api.control.each(function (control) {
            if (scopeOf(control)) control.setting.bind(queueRefresh);
        });
    }

    // An empty setting means "use the theme default"; browsers park an empty range
    // input at its midpoint, which reads as a value. Keep it at the minimum and dim it.
    function syncRangeVisuals() {
        api.control.each(function (control) {
            var $range = control.container.find('input[type="range"].rvx-cz-range__slider');
            if (!$range.length) return;
            var sync = function () {
                var v = control.setting.get();
                var unset = v === '' || v === null || v === undefined;
                if (unset) $range.val($range.attr('min'));
                control.container.toggleClass('rvx-cz-unset', unset);
            };
            control.setting.bind(sync);
            sync();
        });
    }

    function bindClearButtons() {
        $(document).on('click', '.rvx-cz-clear', function () {
            var $wrap = $(this).closest('li.customize-control');
            api.control.each(function (control) {
                if (control.container[0] === $wrap[0]) resetControl(control);
            });
        });
    }

    api.bind('ready', function () {
        addResetButtons();
        bindClearButtons();
        syncRangeVisuals();
        applyScope();

        api(scopeSetting, function (setting) {
            setting.bind(function (scope) {
                applyScope();
                navigatePreview(scope);
            });
        });
        Object.keys(cfg.scopes).forEach(function (scope) {
            var s = inheritSetting(scope);
            if (s) s.bind(applyScope);
        });
        if (editModeSetting) api(editModeSetting, function (setting) { setting.bind(applyScope); });
        // ReviewX Cloud stores the colour mode; say so when it refused it (Customizer::colorModeSaveResponse).
        api.bind('saved', function (response) {
            if (!api.notifications) return;
            if (response && response.rvx_color_mode_error) {
                api.notifications.add(new api.Notification('rvx_color_mode_error', {
                    type: 'error',
                    dismissible: true,
                    message: cfg.i18n.colorModeError + ' ' + response.rvx_color_mode_error,
                }));
            } else {
                api.notifications.remove('rvx_color_mode_error');
            }
        });
        // Re-apply after the preview reloads (sections re-render).
        api.previewer.bind('ready', function () { setTimeout(applyScope, 50); });
    });
})(window.wp && window.wp.customize, window.jQuery);
