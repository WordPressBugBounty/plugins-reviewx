<?php

namespace ReviewX\Appearance;

\defined('ABSPATH') || exit;
/**
 * Compiles the merchant's appearance values into storefront CSS.
 *
 * Emits a rule only for values the merchant actually set (untouched controls
 * keep the design tokens). The default scope targets every `.rvx-storefront`
 * root; a post type that opted out of inheriting gets the same rules under
 * `.rvx-storefront[data-rvx-post-type="…"]`, which out-specifies the default.
 * Colour controls exist per mode (see Schema): light colours are scoped to roots that are
 * not dark, their `dark_` twins to `[data-rvx-mode="dark"]` roots.
 * `resources/js/customize-preview.js` implements the identical algorithm for
 * the live preview.
 */
final class Output
{
    public const STYLE_ID = 'reviewx-customizer-css';
    private static bool $printed = \false;
    public static function boot() : void
    {
        \add_action('wp_head', [self::class, 'printHead'], 20);
        // Blocks/shortcodes rendered after wp_head (builders, AJAX templates): inline once.
        \add_action('reviewx_storefront_assets_ensured', [self::class, 'printLate']);
        \add_action('wp_enqueue_scripts', [self::class, 'enqueueFonts'], 30);
    }
    public static function printHead() : void
    {
        if (self::$printed) {
            return;
        }
        if (!\is_customize_preview() && !\wp_style_is('reviewx-store-front-css', 'enqueued')) {
            return;
        }
        self::print();
    }
    public static function printLate() : void
    {
        if (!self::$printed && \did_action('wp_head')) {
            self::print();
        }
    }
    private static function print() : void
    {
        self::$printed = \true;
        $css = self::compile();
        if ($css === '' && !\is_customize_preview()) {
            return;
        }
        // The preview script replaces the contents of this tag live; keep it present even when empty.
        // The CSS is assembled from values the Customizer sanitised, and an HTML escaper
        // here would break the stylesheet. On its own line: the build moves a trailing
        // comment onto the next line, where it suppresses nothing.
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo '<style id="' . \esc_attr(self::STYLE_ID) . '" data-no-optimize="1" data-noptimize="1" nowprocket>' . "\n" . $css . '</style>' . "\n";
    }
    /** Full CSS for every scope. */
    public static function compile() : string
    {
        $css = self::compileScope(\ReviewX\Appearance\Values::DEFAULT, '.rvx-storefront');
        foreach (\ReviewX\Appearance\Values::overridingPostTypes() as $type) {
            $css .= self::compileScope($type, '.rvx-storefront[data-rvx-post-type="' . \esc_attr($type) . '"]');
        }
        return $css;
    }
    /**
     * Rules for one scope. Default scope: values from the default set. Post type
     * scope: only that type's own values (inherited ones already come from the
     * default rules, which apply to every root).
     */
    public static function compileScope(string $scope, string $rootSelector) : string
    {
        $values = $scope === \ReviewX\Appearance\Values::DEFAULT ? \ReviewX\Appearance\Values::scope(\ReviewX\Appearance\Values::DEFAULT) : \ReviewX\Appearance\Values::scope($scope);
        $blocks = [];
        // selector => [property => value]
        foreach (\ReviewX\Appearance\Schema::controls() as $id => $control) {
            $value = isset($values[$id]) ? \trim((string) $values[$id]) : '';
            if ($value === '') {
                continue;
            }
            $root = self::modeRoot($rootSelector, $control['mode'] ?? null);
            foreach ($control['rules'] as [$selector, $property, $template]) {
                $resolved = \ReviewX\Appearance\Schema::resolveTemplate($template, $control, $value);
                if ($resolved === null) {
                    continue;
                }
                $full = self::scopeSelector($root, $selector);
                $blocks[$full][$property] = $resolved;
            }
        }
        $css = '';
        foreach ($blocks as $selector => $declarations) {
            $css .= $selector . " {\n";
            foreach ($declarations as $property => $value) {
                // !important everywhere: utilities are compiled with !important, and the
                // widget applies its own brand variables as inline styles on the root —
                // the Customizer must win over both.
                $css .= '  ' . $property . ': ' . self::escapeValue($value) . " !important;\n";
            }
            $css .= "}\n";
        }
        return $css;
    }
    /**
     * Colours are per mode: light ones apply to roots not in dark mode (so a root with no
     * mode yet, e.g. before the script runs, still looks as before), dark ones only to dark
     * roots. resources/js/customize-preview.js does the same.
     */
    public static function modeRoot(string $root, ?string $mode) : string
    {
        if ($mode === 'dark') {
            return $root . '[data-rvx-mode="dark"]';
        }
        if ($mode === 'light') {
            return $root . ':not([data-rvx-mode="dark"])';
        }
        return $root;
    }
    /** ".rvx-storefront" + "a, b" → ".rvx-storefront a, .rvx-storefront b"; '' → root itself; '> x' → child combinator. */
    public static function scopeSelector(string $root, string $selector) : string
    {
        $selector = \trim($selector);
        if ($selector === '') {
            return $root;
        }
        $parts = \array_map('trim', \explode(',', $selector));
        return \implode(', ', \array_map(static fn($p) => $root . (\str_starts_with($p, '>') ? ' ' . $p : ' ' . $p), $parts));
    }
    private static function escapeValue(string $value) : string
    {
        // Values are already validated by Schema::resolveTemplate (hex/rgb colours, numbers,
        // whitelisted keywords); strip anything that could close the style block.
        return \str_replace(['<', '>', '}', ';'], '', $value);
    }
    /** Google font for the chosen family, when a hosted family is selected anywhere. */
    public static function enqueueFonts() : void
    {
        if (!\wp_style_is('reviewx-store-front-css', 'enqueued') && !\is_customize_preview()) {
            return;
        }
        $families = [];
        $scopes = \array_merge([\ReviewX\Appearance\Values::DEFAULT], \ReviewX\Appearance\Values::overridingPostTypes());
        foreach ($scopes as $scope) {
            $font = \ReviewX\Appearance\Values::scope($scope)['font_family'] ?? '';
            $google = $font ? \ReviewX\Appearance\Schema::googleFont((string) $font) : null;
            if ($google) {
                $families[$google] = \true;
            }
        }
        if (!$families) {
            return;
        }
        $url = 'https://fonts.googleapis.com/css2?' . \implode('&', \array_map(static fn($f) => 'family=' . $f, \array_keys($families))) . '&display=swap';
        \wp_enqueue_style('reviewx-customizer-fonts', $url, [], null);
        // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
    }
}
