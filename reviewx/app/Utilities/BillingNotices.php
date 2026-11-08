<?php

namespace ReviewX\Utilities;

\defined('ABSPATH') || exit;
/**
 * Billing notices from ReviewX Cloud (RVX-NOTICES): renewal reminders, a failed payment, a card that
 * expires before the renewal, a plan or trial ending, too many stores, and announcements from the
 * ReviewX team. The cloud decides what to show (same rules as the customer portal and the e-mails);
 * this class only caches the list and renders it as WordPress admin notices.
 *
 * The list arrives with the plan (see Plan): it is stored whenever the admin app or the plan cron
 * fetches the plan, so rendering never waits on the network.
 *
 * Problems that need action (not dismissible, or warning / danger) show on every admin page;
 * reminders and announcements only on the dashboard and ReviewX screens. Each admin user's
 * dismissals are kept per notice key, and a key changes with the date it is about, so a closed
 * reminder comes back at its next step.
 */
final class BillingNotices
{
    public const TRANSIENT = 'rvx_billing_notices';
    public const DISMISSED_META = 'rvx_dismissed_billing_notices';
    public const AJAX_ACTION = 'rvx_dismiss_billing_notice';
    // Longer than the hourly refresh, so a late WP-Cron run never leaves a gap
    private const TTL = 3 * \HOUR_IN_SECONDS;
    private const LEVELS = ['info' => 'notice-info', 'success' => 'notice-success', 'warning' => 'notice-warning', 'danger' => 'notice-error'];
    public static function boot() : void
    {
        \add_action('admin_notices', [self::class, 'render']);
        \add_action('wp_ajax_' . self::AJAX_ACTION, [self::class, 'dismiss']);
    }
    /** Store the list the cloud just sent (null: the cloud did not send one, keep what we have). */
    public static function remember($notices) : void
    {
        if (!\is_array($notices)) {
            return;
        }
        \set_transient(self::TRANSIENT, \array_values(\array_filter(\array_map([self::class, 'clean'], $notices))), self::TTL);
    }
    /** @return array<int, array{key: string, type: string, level: string, title: string, message: string, action: ?array, dismissible: bool}> */
    public static function get() : array
    {
        $notices = \get_transient(self::TRANSIENT);
        if (!\is_array($notices)) {
            // Expired or never fetched: ask for the plan (and notices) in the background
            if (\ReviewX\Utilities\Auth\Client::has() && !\wp_next_scheduled(\ReviewX\Utilities\Plan::REFRESH_HOOK)) {
                \wp_schedule_single_event(\time() + 30, \ReviewX\Utilities\Plan::REFRESH_HOOK);
            }
            return [];
        }
        return $notices;
    }
    /**
     * The notices this admin should see on this screen.
     *
     * @param string[] $dismissed keys this user closed
     */
    public static function visible(array $notices, string $screenId, array $dismissed) : array
    {
        $reviewxScreen = $screenId === 'dashboard' || \strpos($screenId, 'reviewx') !== \false;
        return \array_values(\array_filter($notices, static function (array $n) use($reviewxScreen, $dismissed) {
            if ($n['dismissible'] && \in_array($n['key'], $dismissed, \true)) {
                return \false;
            }
            $needsAction = !$n['dismissible'] || \in_array($n['level'], ['warning', 'danger'], \true);
            return $needsAction || $reviewxScreen;
        }));
    }
    public static function render() : void
    {
        if (!\current_user_can('manage_options')) {
            return;
        }
        $notices = self::get();
        if (!$notices) {
            return;
        }
        $screen = \function_exists('get_current_screen') ? \get_current_screen() : null;
        $screenId = $screen ? (string) $screen->id : '';
        $dismissed = self::dismissed(\get_current_user_id());
        $visible = self::visible($notices, $screenId, $dismissed);
        if (!$visible) {
            return;
        }
        // On ReviewX's own screens the notices sit full width above the ReviewX app. "inline" stops
        // WordPress from moving them next to the app's page title (it moves notices after the first
        // heading), where they were squeezed into the header. The spacing and the dark-theme colours
        // are in the admin stylesheet (rvx-notice).
        $inline = \strpos($screenId, 'reviewx') !== \false;
        foreach ($visible as $n) {
            $action = '';
            if (!empty($n['action']['url'])) {
                $action = \sprintf(' <a class="button button-small" href="%1$s" target="_blank" rel="noopener">%2$s</a>', \esc_url($n['action']['url']), \esc_html($n['action']['label'] ?: \__('Open', 'reviewx')));
            }
            \printf('<div class="notice rvx-notice rvx-billing-notice %1$s%2$s" data-rvx-billing-notice="%3$s"><p><strong>%4$s</strong> %5$s%6$s</p></div>', \esc_attr((self::LEVELS[$n['level']] ?? 'notice-info') . ($inline ? ' inline' : '')), $n['dismissible'] ? ' is-dismissible' : '', \esc_attr($n['key']), \esc_html($n['title']), \esc_html($n['message']), $action);
        }
        if (!\array_filter($visible, static fn($n) => $n['dismissible'])) {
            return;
            // nothing can be closed: no script, no nonce
        }
        // Closing a notice remembers it for this user (ajaxurl: WordPress's relative admin-ajax path)
        \printf('<script>document.addEventListener("click",function(e){var b=e.target.closest(".notice[data-rvx-billing-notice] .notice-dismiss");if(!b)return;var d=new FormData();d.append("action",%1$s);d.append("nonce",%2$s);d.append("key",b.closest(".notice").getAttribute("data-rvx-billing-notice"));fetch(window.ajaxurl||%3$s,{method:"POST",credentials:"same-origin",body:d});});</script>', \wp_json_encode(self::AJAX_ACTION), \wp_json_encode(\wp_create_nonce(self::AJAX_ACTION)), \wp_json_encode(\admin_url('admin-ajax.php')));
    }
    public static function dismiss() : void
    {
        if (!\current_user_can('manage_options') || !isset($_POST['nonce']) || !\wp_verify_nonce(\sanitize_text_field(\wp_unslash($_POST['nonce'])), self::AJAX_ACTION)) {
            \wp_send_json_error(['message' => 'Not allowed.'], 403);
        }
        $key = isset($_POST['key']) ? \sanitize_text_field(\wp_unslash($_POST['key'])) : '';
        if ($key === '') {
            \wp_send_json_error(['message' => 'Missing notice.'], 422);
        }
        $userId = \get_current_user_id();
        $dismissed = \array_values(\array_unique(\array_merge(self::dismissed($userId), [$key])));
        \update_user_meta($userId, self::DISMISSED_META, \array_slice($dismissed, -100));
        \wp_send_json_success();
    }
    public static function forget() : void
    {
        \delete_transient(self::TRANSIENT);
    }
    /** Uninstall: the cache and every admin's dismissals. */
    public static function uninstall() : void
    {
        self::forget();
        \delete_metadata('user', 0, self::DISMISSED_META, '', \true);
    }
    /** @return string[] keys this user closed */
    private static function dismissed(int $userId) : array
    {
        return \array_values(\array_filter((array) \get_user_meta($userId, self::DISMISSED_META, \true), static fn($k) => \is_string($k) && $k !== ''));
    }
    /** Keep only well-formed notices with known fields. */
    private static function clean($n) : ?array
    {
        if (!\is_array($n) || empty($n['key']) || empty($n['title'])) {
            return null;
        }
        $action = null;
        if (!empty($n['action']['url']) && \is_string($n['action']['url'])) {
            $action = ['label' => (string) ($n['action']['label'] ?? ''), 'url' => (string) $n['action']['url']];
        }
        return ['key' => (string) $n['key'], 'type' => (string) ($n['type'] ?? ''), 'level' => isset(self::LEVELS[$n['level'] ?? '']) ? (string) $n['level'] : 'info', 'title' => (string) $n['title'], 'message' => (string) ($n['message'] ?? ''), 'action' => $action, 'dismissible' => (bool) ($n['dismissible'] ?? \true)];
    }
}
