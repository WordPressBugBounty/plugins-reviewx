<?php

namespace ReviewX\Appearance;

\defined('ABSPATH') || exit;
use ReviewX\Services\SettingService;
use RuntimeException;
/**
 * Light / dark mode of the storefront widgets.
 *
 * A widget setting, so it is stored in ReviewX Cloud per post type and mirrored in the
 * WordPress widget settings cache like every other one: product is the default, other post
 * types inherit it or carry their own. Edited in ReviewX → Reviews → Widget settings and in
 * Appearance → Customize → ReviewX → Light & dark mode.
 *
 *   color_mode           auto – follow the theme (default) · light – always light · dark – always dark
 *   dark_mode_selector   the merchant's own CSS selector(s) meaning "the theme is dark"
 *   light_mode_selector  the same for light
 *
 * Shortcodes take theme="auto|light|dark", which wins over the post type's setting for that
 * one block. resources/js/color-mode.js marks every root with data-rvx-mode; it is printed
 * inline in the footer of pages that load the storefront styles, so it needs no extra request.
 */
final class ColorMode
{
    public const MODES = ['auto', 'light', 'dark'];
    public const KEY_MODE = 'color_mode';
    public const KEY_DARK = 'dark_mode_selector';
    public const KEY_LIGHT = 'light_mode_selector';
    private const SELECTOR_MAX = 500;
    private static bool $printed = \false;
    /** theme="…" of the builder widget being rendered (see scope()). */
    private static string $scoped = '';
    public static function boot() : void
    {
        \add_action('wp_footer', [self::class, 'printScript'], 5);
    }
    public static function sanitize($mode) : string
    {
        $mode = \is_string($mode) ? \strtolower(\trim($mode)) : '';
        return \in_array($mode, self::MODES, \true) ? $mode : 'auto';
    }
    /** A shortcode's theme="…": the mode, or '' when it is left out (follow the post type). */
    public static function sanitizeTheme($theme) : string
    {
        $theme = \is_string($theme) ? \strtolower(\trim($theme)) : '';
        return \in_array($theme, self::MODES, \true) ? $theme : '';
    }
    /** ` theme="dark"` for a shortcode that hands over to another one; '' when not set. */
    public static function themeAttribute($theme) : string
    {
        $theme = self::sanitizeTheme($theme);
        return $theme === '' ? '' : ' theme="' . $theme . '"';
    }
    /**
     * Add theme="…" to a shortcode built by a block or widget, before its closing bracket.
     * Nothing changes when the theme is left out.
     */
    public static function withTheme(string $shortcode, $theme) : string
    {
        $attribute = self::themeAttribute($theme);
        $end = \strrpos($shortcode, ']');
        if ($attribute === '' || $end === \false) {
            return $shortcode;
        }
        return \substr_replace($shortcode, $attribute, $end, 0);
    }
    /**
     * Run a render (the reviews tab of an Elementor widget) with a widget-level theme, which
     * the reviews root picks up through scopedTheme().
     */
    public static function scope($theme, callable $render)
    {
        $previous = self::$scoped;
        self::$scoped = self::sanitizeTheme($theme);
        try {
            return $render();
        } finally {
            self::$scoped = $previous;
        }
    }
    public static function scopedTheme() : string
    {
        return self::$scoped;
    }
    /** The choices builders offer: left out = the post type's widget setting. */
    public static function themeChoices() : array
    {
        return ['' => \__('Automatic (match the theme)', 'reviewx'), 'light' => \__('Always light', 'reviewx'), 'dark' => \__('Always dark', 'reviewx')];
    }
    /**
     * A CSS selector list as typed by the merchant. A pasted rule keeps only its selector;
     * markup and characters that could end the inline script are removed. The script also
     * catches selectors the browser rejects, so an odd entry never breaks the page.
     */
    public static function sanitizeSelector($selector) : string
    {
        $selector = \is_string($selector) ? \wp_strip_all_tags($selector) : '';
        $selector = \explode('{', $selector, 2)[0];
        $selector = \str_replace(['<', '}', ';', '\\', '`'], '', $selector);
        $selector = \trim(\preg_replace('/\\s+/', ' ', $selector) ?? '');
        $selector = \trim($selector, " \t,");
        return \mb_substr($selector, 0, self::SELECTOR_MAX);
    }
    /** @return array{mode: string, dark: string, light: string} */
    public static function forPostType(?string $postType = null) : array
    {
        return self::fromWidget((new SettingService())->getWidgetSettings($postType));
    }
    /** @return array{mode: string, dark: string, light: string} */
    public static function fromWidget(array $widget) : array
    {
        return ['mode' => self::sanitize($widget[self::KEY_MODE] ?? 'auto'), 'dark' => self::sanitizeSelector($widget[self::KEY_DARK] ?? ''), 'light' => self::sanitizeSelector($widget[self::KEY_LIGHT] ?? '')];
    }
    /** Whether a post type uses the product (default) widget settings. */
    public static function inherits(string $postType) : bool
    {
        return $postType !== 'product' && (new SettingService())->getWidgetOverrideState($postType)['inherit'];
    }
    /**
     * Save a post type's mode and selectors to ReviewX Cloud with the rest of its widget
     * settings, then mirror the answer locally. Only the given fields change.
     *
     * @param array{mode?: string, dark?: string, light?: string} $fields
     * @return array{mode: string, dark: string, light: string}
     */
    public static function save(string $postType, array $fields) : array
    {
        $postType = \sanitize_key($postType) ?: 'product';
        $service = new SettingService();
        $widget = $service->getWidgetSettings($postType);
        if (empty($widget['brand_color_code'])) {
            throw new RuntimeException(\esc_html__('Open ReviewX → Reviews → Widget settings once, then try again.', 'reviewx'));
        }
        if (\array_key_exists('mode', $fields)) {
            $widget[self::KEY_MODE] = self::sanitize($fields['mode']);
        }
        if (\array_key_exists('dark', $fields)) {
            $widget[self::KEY_DARK] = self::sanitizeSelector($fields['dark']);
        }
        if (\array_key_exists('light', $fields)) {
            $widget[self::KEY_LIGHT] = self::sanitizeSelector($fields['light']);
        }
        $api = new \ReviewX\Api\SettingApi();
        $response = $postType === 'product' ? $service->saveWidgetSettings($widget) : $api->saveWidgetSettingsForPostType($widget + ['post_type' => $postType, 'inherit' => \false]);
        if (!\is_object($response) || $response->getStatusCode() !== 200) {
            throw new RuntimeException(\esc_html__('ReviewX Cloud did not save the colour mode. Please try again.', 'reviewx'));
        }
        $saved = $response->getApiData()['widget_settings'] ?? $widget;
        $service->updateWidgetSettingsForPostType($postType, \is_array($saved) ? $saved : $widget, \false);
        return self::fromWidget(\is_array($saved) ? $saved : $widget);
    }
    /**
     * window.rvxColorMode: the default (product) set plus every post type that differs from it,
     * looked up by the roots' data-rvx-post-type.
     */
    public static function clientConfig() : array
    {
        $default = self::forPostType('product');
        $types = [];
        foreach (\array_keys(\ReviewX\Appearance\Values::postTypes()) as $type) {
            $type = (string) $type;
            if ($type === 'product') {
                continue;
            }
            $own = self::forPostType($type);
            if ($own !== $default) {
                $types[$type] = self::toClient($own);
            }
        }
        return self::toClient($default) + ['types' => (object) $types];
    }
    private static function toClient(array $set) : array
    {
        return ['mode' => $set['mode'], 'darkSelector' => $set['dark'], 'lightSelector' => $set['light']];
    }
    /** The detection script with its config, for the storefront footer and the admin previews. */
    public static function script(?array $config = null) : string
    {
        $file = REVIEWX_DIR_PATH . 'resources/js/color-mode.js';
        if (!\is_readable($file)) {
            return '';
        }
        $config = $config ?? self::clientConfig();
        return 'window.rvxColorMode = ' . \wp_json_encode($config, \JSON_HEX_TAG | \JSON_HEX_AMP) . ";\n" . (string) \file_get_contents($file);
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin file
    }
    public static function printScript() : void
    {
        if (self::$printed || !\is_customize_preview() && !\wp_style_is('reviewx-store-front-css', 'enqueued')) {
            return;
        }
        $js = self::script();
        if ($js === '') {
            return;
        }
        self::$printed = \true;
        \wp_print_inline_script_tag($js, [
            'id' => 'reviewx-color-mode',
            // Optimisers must not delay it: the roots would stay light until the shopper interacts.
            'data-no-optimize' => '1',
            'data-no-defer' => '1',
            'data-cfasync' => 'false',
            'nowprocket' => \true,
        ]);
    }
}
