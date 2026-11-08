<?php

namespace ReviewX\Sync\Bulk;

\defined('ABSPATH') || exit;
/** Surfaces the last sync problem on ReviewX admin screens until it is dismissed or a clean run happens. */
final class AdminNotice
{
    public static function boot() : void
    {
        \add_action('admin_notices', [self::class, 'render']);
    }
    public static function render() : void
    {
        if (!\current_user_can('manage_options')) {
            return;
        }
        $screen = \function_exists('get_current_screen') ? \get_current_screen() : null;
        if (!$screen || \strpos((string) $screen->id, 'reviewx') === \false) {
            return;
        }
        $notice = \ReviewX\Sync\Bulk\Reporter::currentNotice();
        if (!$notice) {
            return;
        }
        $level = $notice['level'] === 'warning' ? 'notice-warning' : 'notice-error';
        // "rvx-notice inline": on ReviewX screens WordPress would move the notice next to the app's page
        // title and squeeze it into the header; "inline" keeps it where it is printed, full width
        // (the layout and dark-theme rules are in the admin stylesheet).
        \printf('<div class="notice rvx-notice inline %1$s is-dismissible" data-rvx-sync-notice="1"><p>%2$s</p></div>', \esc_attr($level), \esc_html($notice['message']));
    }
}
