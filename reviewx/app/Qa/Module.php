<?php

namespace ReviewX\Qa;

\defined('ABSPATH') || exit;
/** Questions & answers on the WordPress side. See dev-docs/QUESTIONS.md. */
final class Module
{
    public static function boot() : void
    {
        \ReviewX\Qa\Settings::boot();
        \ReviewX\Qa\Counts::boot();
        \ReviewX\Qa\PostSwitch::boot();
        \ReviewX\Qa\Placement::boot();
        \ReviewX\Qa\Privacy::boot();
        \add_action('deleted_post', [\ReviewX\Qa\Snapshots::class, 'forget']);
        \add_filter('reviewx_storefront_styles_needed', static function ($needed) {
            return $needed || \ReviewX\Qa\Assets::predicted();
        });
    }
}
