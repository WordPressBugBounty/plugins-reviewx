<?php

namespace ReviewX\Appearance;

\defined('ABSPATH') || exit;
use WP_Customize_Color_Control;
use WP_Customize_Manager;
/**
 * Appearance → Customize → ReviewX.
 *
 * One panel, the Schema's sections, and every control registered once per
 * scope (Product/default + each custom post type). The controls pane script
 * shows the scope picked in the "Post type" selector and hides the rest, so
 * the merchant edits one post type at a time; a per-type "Inherit from
 * Product" switch decides whether that type has its own look.
 *
 * Settings are plugin options (`rvx_appearance[default][id]`,
 * `rvx_appearance[post_types][type][id]`) — theme switches keep them — and use
 * postMessage transport with a real preview script, so changes show instantly.
 */
final class Customizer
{
    public const PANEL = 'rvx_appearance';
    public const SCOPE_SETTING = 'rvx_appearance_ui_scope';
    /** Which colour set the pane shows (light or dark); remembered, drives nothing on the storefront. */
    public const EDIT_MODE_SETTING = 'rvx_appearance_ui_mode';
    /** `rvx_widget_color[<post type>][mode|dark|light]`: read from and saved to the widget settings. */
    public const COLOR_SETTING = 'rvx_widget_color';
    /** @var array<string, array<string, string>> changed fields per post type, saved after publishing */
    private static array $colorQueue = [];
    /** @var string[] */
    private static array $colorErrors = [];
    public static function boot() : void
    {
        \add_action('customize_register', [self::class, 'register'], 10);
        \add_action('customize_preview_init', [self::class, 'enqueuePreview']);
        \add_action('customize_controls_enqueue_scripts', [self::class, 'enqueueControls']);
        \add_action('customize_save_after', [self::class, 'afterSave']);
        \add_filter('customize_value_' . self::COLOR_SETTING, [self::class, 'colorModeValue'], 10, 2);
        \add_action('customize_update_' . self::COLOR_SETTING, [self::class, 'queueColorMode'], 10, 2);
        \add_action('customize_save_after', [self::class, 'saveColorModes'], 5);
        \add_filter('customize_save_response', [self::class, 'colorModeSaveResponse']);
    }
    public static function register(WP_Customize_Manager $wp_customize) : void
    {
        $scopes = \ReviewX\Appearance\Values::postTypes();
        $wp_customize->add_panel(self::PANEL, ['title' => 'ReviewX', 'description' => \__('Fine-tune how reviews look on your store. Product is the default look; other post types inherit it unless you give them their own.', 'reviewx'), 'priority' => 160]);
        // Scope picker (its value is remembered but drives nothing on the storefront).
        $wp_customize->add_section('rvx_appearance_scope', ['title' => \__('Post type', 'reviewx'), 'panel' => self::PANEL, 'priority' => 1]);
        $wp_customize->add_setting(self::SCOPE_SETTING, ['type' => 'option', 'default' => 'product', 'transport' => 'postMessage', 'sanitize_callback' => static fn($v) => \array_key_exists((string) $v, \ReviewX\Appearance\Values::postTypes()) ? (string) $v : 'product']);
        $wp_customize->add_control(self::SCOPE_SETTING, ['section' => 'rvx_appearance_scope', 'label' => \__('Customise the look for', 'reviewx'), 'description' => \__('Switch post type here; every section below edits the selected one. The preview follows.', 'reviewx'), 'type' => 'select', 'choices' => $scopes]);
        // Light & dark mode: the storefront mode (shared with Widget settings) and which colour
        // set the sections below edit.
        $wp_customize->add_section('rvx_appearance_color_mode', ['title' => \__('Light & dark mode', 'reviewx'), 'description' => \__('Type, sizes and shapes are shared by both modes; colours are set per mode.', 'reviewx'), 'panel' => self::PANEL, 'priority' => 2]);
        // Mode and markers per post type. They are widget settings (stored in ReviewX Cloud,
        // see ColorMode), so a post type that inherits the Product widget settings shows the
        // Product values, locked; the controls pane script shows the selected type's set.
        foreach ($scopes as $type => $label) {
            self::registerColorMode($wp_customize, (string) $type);
        }
        $wp_customize->add_setting(self::EDIT_MODE_SETTING, ['type' => 'option', 'default' => 'light', 'transport' => 'postMessage', 'sanitize_callback' => static fn($v) => $v === 'dark' ? 'dark' : 'light']);
        $wp_customize->add_control(self::EDIT_MODE_SETTING, ['section' => 'rvx_appearance_color_mode', 'label' => \__('Edit colours for', 'reviewx'), 'description' => \__('The colour options in every section switch to this mode, and the preview shows it. Leave a dark colour empty to use the built-in dark palette.', 'reviewx'), 'type' => 'radio', 'choices' => ['light' => \__('Light mode', 'reviewx'), 'dark' => \__('Dark mode', 'reviewx')]]);
        // Inherit switches, one per custom post type.
        foreach ($scopes as $type => $label) {
            if ($type === 'product') {
                continue;
            }
            $id = self::settingId($type, 'inherit');
            $wp_customize->add_setting($id, ['type' => 'option', 'default' => \true, 'transport' => 'postMessage', 'sanitize_callback' => static fn($v) => (bool) \filter_var($v, \FILTER_VALIDATE_BOOLEAN)]);
            $wp_customize->add_control($id, [
                'section' => 'rvx_appearance_scope',
                /* translators: %s: post type label, e.g. Page. */
                'label' => \sprintf(\__('%s: inherit the Product look', 'reviewx'), $label),
                'description' => \__('Switch off to give this post type its own colours, type and shape.', 'reviewx'),
                'type' => 'checkbox',
                'input_attrs' => ['data-rvx-scope' => $type, 'data-rvx-inherit' => '1'],
            ]);
        }
        $priority = 10;
        foreach (\ReviewX\Appearance\Schema::sections() as $sectionId => $section) {
            $wpSection = 'rvx_appearance_' . $sectionId;
            $wp_customize->add_section($wpSection, ['title' => $section['title'], 'description' => $section['description'] ?? '', 'panel' => self::PANEL, 'priority' => $priority += 10]);
            foreach ($scopes as $type => $label) {
                foreach ($section['controls'] as $control) {
                    self::registerControl($wp_customize, $wpSection, $type, $control);
                }
            }
        }
    }
    private static function registerColorMode(WP_Customize_Manager $wp_customize, string $type) : void
    {
        $fields = [
            'mode' => ['label' => \__('Colour mode', 'reviewx'), 'description' => \__('Automatic follows your theme: reviews turn dark on dark pages and when visitors switch the theme to dark. Shortcodes can pick their own with theme="auto", "light" or "dark".', 'reviewx'), 'type' => 'select', 'choices' => ['auto' => \__('Automatic (match the theme)', 'reviewx'), 'light' => \__('Always light', 'reviewx'), 'dark' => \__('Always dark', 'reviewx')]],
            // The merchant's own markers, for themes whose dark mode the built-in detection misses.
            'dark' => ['label' => \__('Dark mode selector (optional)', 'reviewx'), 'description' => \__('If Automatic misses your theme\'s dark mode, enter the class, ID or attribute your theme adds when it is dark, as a CSS selector, e.g. html.night-skin, #page.is-dark or body[data-scheme="dark"]. Separate several with commas.', 'reviewx'), 'type' => 'text', 'placeholder' => 'html.night-skin'],
            'light' => ['label' => \__('Light mode selector (optional)', 'reviewx'), 'description' => \__('Only needed when the theme marks its light mode and that mark should win, e.g. body.light-skin.', 'reviewx'), 'type' => 'text', 'placeholder' => 'body.light-skin'],
        ];
        foreach ($fields as $field => $field_args) {
            $id = self::COLOR_SETTING . '[' . $type . '][' . $field . ']';
            $wp_customize->add_setting($id, ['type' => self::COLOR_SETTING, 'default' => $field === 'mode' ? 'auto' : '', 'transport' => 'postMessage', 'sanitize_callback' => $field === 'mode' ? [\ReviewX\Appearance\ColorMode::class, 'sanitize'] : [\ReviewX\Appearance\ColorMode::class, 'sanitizeSelector']]);
            $control = ['section' => 'rvx_appearance_color_mode', 'label' => $field_args['label'], 'description' => $field_args['description'], 'type' => $field_args['type'], 'input_attrs' => ['data-rvx-scope' => $type, 'data-rvx-color-field' => $field]];
            if ($field_args['type'] === 'select') {
                $control['choices'] = $field_args['choices'];
            } else {
                $control['input_attrs'] += ['placeholder' => $field_args['placeholder'], 'spellcheck' => 'false', 'autocomplete' => 'off'];
            }
            $wp_customize->add_control($id, $control);
        }
    }
    /** customize_value_rvx_widget_color: the post type's current widget setting. */
    public static function colorModeValue($default, $setting)
    {
        $keys = \is_object($setting) && \method_exists($setting, 'id_data') ? $setting->id_data()['keys'] ?? [] : [];
        if (\count($keys) !== 2) {
            return $default;
        }
        $set = \ReviewX\Appearance\ColorMode::forPostType((string) $keys[0]);
        return $set[(string) $keys[1]] ?? $default;
    }
    /** customize_update_rvx_widget_color: collect the changes, saved together once published. */
    public static function queueColorMode($value, $setting) : void
    {
        $keys = \is_object($setting) && \method_exists($setting, 'id_data') ? $setting->id_data()['keys'] ?? [] : [];
        if (\count($keys) !== 2 || !\in_array($keys[1], ['mode', 'dark', 'light'], \true)) {
            return;
        }
        $type = \sanitize_key((string) $keys[0]);
        if ($type === '' || \ReviewX\Appearance\ColorMode::inherits($type)) {
            return;
            // locked in the pane: it follows the Product widget settings
        }
        self::$colorQueue[$type][(string) $keys[1]] = (string) $value;
    }
    public static function saveColorModes() : void
    {
        foreach (self::$colorQueue as $type => $fields) {
            try {
                \ReviewX\Appearance\ColorMode::save((string) $type, $fields);
            } catch (\Throwable $e) {
                self::$colorErrors[] = $e->getMessage();
            }
        }
        self::$colorQueue = [];
    }
    /** Tell the pane when ReviewX Cloud refused the colour mode, so it is not lost silently. */
    public static function colorModeSaveResponse($response)
    {
        if (self::$colorErrors && \is_array($response)) {
            $response['rvx_color_mode_error'] = \implode(' ', \array_unique(self::$colorErrors));
        }
        return $response;
    }
    private static function registerControl(WP_Customize_Manager $wp_customize, string $section, string $scope, array $control) : void
    {
        $id = self::settingId($scope, $control['id']);
        $wp_customize->add_setting($id, ['type' => 'option', 'default' => $control['default'] ?? '', 'transport' => 'postMessage', 'sanitize_callback' => static fn($v) => self::sanitize($control, $v)]);
        $args = ['section' => $section, 'label' => $control['label'], 'input_attrs' => ['data-rvx-scope' => $scope, 'data-rvx-control' => $control['id'], 'data-rvx-mode' => $control['mode'] ?? '']];
        switch ($control['type']) {
            case 'color':
                $wp_customize->add_control(new WP_Customize_Color_Control($wp_customize, $id, $args));
                break;
            case 'range':
                $args['type'] = 'range';
                $args['input_attrs'] += ['min' => $control['min'], 'max' => $control['max'], 'step' => $control['step'] ?? 1, 'data-unit' => $control['unit'] ?? 'px'];
                $wp_customize->add_control(new \ReviewX\Appearance\RangeControl($wp_customize, $id, $args));
                break;
            default:
                $args['type'] = 'select';
                $args['choices'] = $control['choices'];
                $wp_customize->add_control($id, $args);
        }
    }
    public static function settingId(string $scope, string $controlId) : string
    {
        return $scope === 'product' || $scope === \ReviewX\Appearance\Values::DEFAULT ? \ReviewX\Appearance\Schema::OPTION . '[default][' . $controlId . ']' : \ReviewX\Appearance\Schema::OPTION . '[post_types][' . $scope . '][' . $controlId . ']';
    }
    public static function sanitize(array $control, $value) : string
    {
        $value = \is_scalar($value) ? \trim((string) $value) : '';
        if ($value === '') {
            return '';
        }
        switch ($control['type']) {
            case 'color':
                if (\preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $value)) {
                    return \strtolower($value);
                }
                if (\preg_match('/^rgba?\\(\\s*\\d{1,3}\\s*,\\s*\\d{1,3}\\s*,\\s*\\d{1,3}\\s*(,\\s*(0|1|0?\\.\\d+)\\s*)?\\)$/i', $value)) {
                    return $value;
                }
                return '';
            case 'range':
                if (!\is_numeric($value)) {
                    return '';
                }
                $n = (float) $value;
                $n = \max((float) $control['min'], \min((float) $control['max'], $n));
                return (string) (($control['step'] ?? 1) == 1 ? (int) \round($n) : $n);
            default:
                return \array_key_exists($value, $control['choices'] ?? []) ? $value : '';
        }
    }
    public static function enqueuePreview() : void
    {
        $ver = static fn(string $file) => \file_exists(REVIEWX_DIR_PATH . $file) ? (string) \filemtime(REVIEWX_DIR_PATH . $file) : REVIEWX_VERSION;
        \wp_enqueue_script('reviewx-customize-preview', REVIEWX_URL . 'resources/js/customize-preview.js', ['customize-preview'], $ver('resources/js/customize-preview.js'), \true);
        \wp_add_inline_script('reviewx-customize-preview', 'window.rvxAppearance = ' . \wp_json_encode(self::clientData()) . ';', 'before');
    }
    public static function enqueueControls() : void
    {
        $ver = static fn(string $file) => \file_exists(REVIEWX_DIR_PATH . $file) ? (string) \filemtime(REVIEWX_DIR_PATH . $file) : REVIEWX_VERSION;
        \wp_enqueue_style('reviewx-customize-controls', REVIEWX_URL . 'resources/assets/customize-controls.css', [], $ver('resources/assets/customize-controls.css'));
        \wp_enqueue_script('reviewx-customize-controls', REVIEWX_URL . 'resources/js/customize-controls.js', ['customize-controls', 'jquery'], $ver('resources/js/customize-controls.js'), \true);
        \wp_add_inline_script('reviewx-customize-controls', 'window.rvxAppearance = ' . \wp_json_encode(self::clientData()) . ';', 'before');
    }
    /** Shared by the controls pane and the preview frame. */
    public static function clientData() : array
    {
        $scopes = \ReviewX\Appearance\Values::postTypes();
        return [
            'option' => \ReviewX\Appearance\Schema::OPTION,
            'scopeSetting' => self::SCOPE_SETTING,
            'editModeSetting' => self::EDIT_MODE_SETTING,
            'colorSetting' => self::COLOR_SETTING,
            // Post types that use the Product widget settings: their mode is locked to it.
            'widgetInherit' => \array_map(static fn($type) => \ReviewX\Appearance\ColorMode::inherits((string) $type), \array_combine(\array_keys($scopes), \array_keys($scopes))),
            'scopes' => $scopes,
            'sampleUrls' => self::sampleUrls(\array_keys($scopes)),
            'styleId' => \ReviewX\Appearance\Output::STYLE_ID,
            'schema' => \ReviewX\Appearance\Schema::export(),
            'i18n' => [
                'reset' => \__('Reset to default', 'reviewx'),
                'resetHint' => \__('Clear every option in this section for the selected post type so it uses the default look again. Publish to keep the change.', 'reviewx'),
                'resetAll' => \__('Reset all sections to default', 'reviewx'),
                'resetAllHint' => \__('Clear every ReviewX appearance option for the selected post type so it uses the default look again. Publish to keep the change.', 'reviewx'),
                'inheriting' => \__('This post type inherits the Product look. Switch off "inherit" in the Post type section to customise it.', 'reviewx'),
                /* translators: %s: post type label, e.g. Product. */
                'editing' => \__('Editing: %s', 'reviewx'),
                'lightColours' => \__('light mode colours', 'reviewx'),
                'darkColours' => \__('dark mode colours', 'reviewx'),
                /* translators: %s: post type label, e.g. Page. */
                'noPreview' => \__('No published %s to preview yet.', 'reviewx'),
                'widgetInheriting' => \__('This post type uses the Product widget settings, so it follows the Product colour mode. Give it its own in ReviewX → Reviews → Widget settings.', 'reviewx'),
                'colorModeError' => \__('Light & dark mode was not saved:', 'reviewx'),
            ],
        ];
    }
    /** A representative front-end URL per post type so the preview shows what is being edited. */
    private static function sampleUrls(array $types) : array
    {
        $urls = [];
        foreach ($types as $type) {
            $args = ['post_type' => $type, 'post_status' => 'publish', 'posts_per_page' => 1, 'fields' => 'ids', 'no_found_rows' => \true, 'orderby' => 'comment_count', 'order' => 'DESC'];
            $ids = \get_posts($args);
            $urls[$type] = $ids ? (string) \get_permalink((int) $ids[0]) : '';
        }
        return $urls;
    }
    /** Publishing appearance changes every ReviewX page: drop our caches and ask page caches to rebuild. */
    public static function afterSave() : void
    {
        \ReviewX\Appearance\Values::forget();
        \ReviewX\Cache\Store::flush(\ReviewX\Cache\Store::STOREFRONT);
        \ReviewX\Cache\Store::flush(\ReviewX\Cache\Store::SITEWIDE);
        \ReviewX\Cache\Purger::all();
        self::backupToCloud();
    }
    /**
     * Best-effort copy of the values to ReviewX Cloud (v2). Lets a reinstall or
     * a second site restore the look; the storefront never depends on it.
     */
    private static function backupToCloud() : void
    {
        if (!\ReviewX\Utilities\Auth\Client::getSync()) {
            return;
        }
        try {
            $api = new \ReviewX\Api\SettingApi();
            $response = $api->saveAppearance('product', \ReviewX\Appearance\Values::scope(\ReviewX\Appearance\Values::DEFAULT));
            if (\ReviewX\Api\BaseApi::isV2Missing($response)) {
                return;
            }
            foreach (\array_keys(\ReviewX\Appearance\Values::all()['post_types']) as $type) {
                $row = \ReviewX\Appearance\Values::scope((string) $type);
                $inherit = \ReviewX\Appearance\Values::inherits((string) $type);
                unset($row['inherit']);
                $api->saveAppearance((string) $type, $row, $inherit);
            }
        } catch (\Throwable $e) {
            // Backup only; never block publishing.
        }
    }
}
