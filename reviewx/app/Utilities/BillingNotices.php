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
    /** Tags the notice fragments are built from, for wp_kses on output. */
    private const ALLOWED_HTML = ['a' => ['class' => \true, 'href' => \true, 'target' => \true, 'rel' => \true, 'tabindex' => \true], 'img' => ['src' => \true, 'alt' => \true, 'loading' => \true, 'decoding' => \true, 'referrerpolicy' => \true], 'div' => ['class' => \true], 'p' => ['class' => \true], 'span' => ['class' => \true, 'data-rvx-ends' => \true, 'data-rvx-label' => \true, 'hidden' => \true]];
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
    /** @return array<int, array{key: string, type: string, level: string, title: string, message: string, action: ?array, dismissible: bool, image: ?array, ends_at: ?string}> */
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
        $now = \time();
        return \array_values(\array_filter($notices, static function (array $n) use($reviewxScreen, $dismissed, $now) {
            if ($n['dismissible'] && \in_array($n['key'], $dismissed, \true)) {
                return \false;
            }
            // A campaign ends on time even when the cached list is up to an hour old
            if (!empty($n['ends_at']) && \strtotime($n['ends_at']) <= $now) {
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
        if (\array_filter($visible, static fn($n) => $n['type'] === 'announcement')) {
            self::printStyles();
        }
        foreach ($visible as $n) {
            if ($n['type'] === 'announcement') {
                self::renderAnnouncement($n, $inline);
                continue;
            }
            $action = '';
            if (!empty($n['action']['url'])) {
                $action = \sprintf(' <a class="button button-small" href="%1$s" target="_blank" rel="noopener">%2$s</a>', \esc_url($n['action']['url']), \esc_html($n['action']['label'] ?: \__('Open', 'reviewx')));
            }
            \printf('<div class="notice rvx-notice rvx-billing-notice %1$s%2$s" data-rvx-billing-notice="%3$s"><p><strong>%4$s</strong> %5$s%6$s</p></div>', \esc_attr((self::LEVELS[$n['level']] ?? 'notice-info') . ($inline ? ' inline' : '')), $n['dismissible'] ? ' is-dismissible' : '', \esc_attr($n['key']), \esc_html($n['title']), \esc_html($n['message']), \wp_kses($action, self::ALLOWED_HTML));
        }
        if (\array_filter($visible, static fn($n) => !empty($n['ends_at']))) {
            self::printCountdownScript();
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
        $image = null;
        if (!empty($n['image']['url']) && \is_string($n['image']['url']) && \strpos($n['image']['url'], 'https://') === 0) {
            $image = ['url' => $n['image']['url'], 'alt' => (string) ($n['image']['alt'] ?? '')];
        }
        $endsAt = !empty($n['ends_at']) && \is_string($n['ends_at']) && \strtotime($n['ends_at']) ? $n['ends_at'] : null;
        return ['key' => (string) $n['key'], 'type' => (string) ($n['type'] ?? ''), 'level' => isset(self::LEVELS[$n['level'] ?? '']) ? (string) $n['level'] : 'info', 'title' => (string) $n['title'], 'message' => (string) ($n['message'] ?? ''), 'action' => $action, 'dismissible' => (bool) ($n['dismissible'] ?? \true), 'image' => $image, 'ends_at' => $endsAt];
    }
    /**
     * An announcement from the ReviewX team as a card: an optional banner image, the title and
     * text, a countdown when it has an end time, and its button.
     */
    private static function renderAnnouncement(array $n, bool $inline) : void
    {
        $url = $n['action']['url'] ?? '';
        $label = $n['action'] ? $n['action']['label'] ?: \__('Learn more', 'reviewx') : '';
        $banner = '';
        if ($n['image']) {
            $img = \sprintf('<img src="%1$s" alt="%2$s" loading="lazy" decoding="async" referrerpolicy="no-referrer">', \esc_url($n['image']['url']), \esc_attr($n['image']['alt'] ?: $n['title']));
            $banner = $url ? \sprintf('<a class="rvx-ann__banner" href="%1$s" target="_blank" rel="noopener" tabindex="-1">%2$s</a>', \esc_url($url), $img) : '<div class="rvx-ann__banner">' . $img . '</div>';
        }
        $countdown = '';
        if ($n['ends_at']) {
            $countdown = \sprintf(
                '<span class="rvx-ann__countdown" data-rvx-ends="%1$s" data-rvx-label="%2$s" hidden></span>',
                \esc_attr((string) \strtotime($n['ends_at'])),
                /* translators: %s: time left, such as "3d 04h 12m" */
                \esc_attr__('Ends in %s', 'reviewx')
            );
        }
        $button = $url ? \sprintf('<a class="button button-primary rvx-ann__cta" href="%1$s" target="_blank" rel="noopener">%2$s</a>', \esc_url($url), \esc_html($label)) : '';
        \printf('<div class="notice rvx-notice rvx-billing-notice rvx-ann rvx-ann--%1$s%2$s%3$s%4$s" data-rvx-billing-notice="%5$s">%6$s' . '<div class="rvx-ann__body"><span class="rvx-ann__mark dashicons dashicons-megaphone" aria-hidden="true"></span>' . '<div class="rvx-ann__text"><p class="rvx-ann__title">%7$s</p>%8$s</div>' . '%9$s</div></div>', \esc_attr($n['level']), $inline ? ' inline' : '', $n['dismissible'] ? ' is-dismissible' : '', $banner ? ' rvx-ann--has-banner' : '', \esc_attr($n['key']), \wp_kses($banner, self::ALLOWED_HTML), \esc_html($n['title']), \wp_kses($n['message'] !== '' ? '<p class="rvx-ann__msg">' . \esc_html($n['message']) . '</p>' : '', self::ALLOWED_HTML), \wp_kses($countdown || $button ? '<div class="rvx-ann__actions">' . $countdown . $button . '</div>' : '', self::ALLOWED_HTML));
    }
    /** The card's look, printed once: it shows on the WordPress dashboard too, where no ReviewX stylesheet loads. */
    private static function printStyles() : void
    {
        static $printed = \false;
        if ($printed) {
            return;
        }
        $printed = \true;
        echo '<style id="rvx-ann-css">' . '.notice.rvx-ann{--rvx-ann-accent:#0043dd;--rvx-ann-soft:#eef3ff;padding:0;border:1px solid #dcdcde;border-left:4px solid var(--rvx-ann-accent);border-radius:8px;overflow:hidden;background:#fff;box-shadow:0 1px 3px rgba(0,0,0,.06)}' . '.notice.rvx-ann.is-dismissible{padding-right:0}' . '.notice.rvx-ann--success{--rvx-ann-accent:#008a20;--rvx-ann-soft:#edfaef}' . '.notice.rvx-ann--warning{--rvx-ann-accent:#996800;--rvx-ann-soft:#fcf9e8}' . '.notice.rvx-ann--danger{--rvx-ann-accent:#d63638;--rvx-ann-soft:#fcf0f1}' . '.rvx-ann__banner{display:block;line-height:0;background:var(--rvx-ann-soft)}' . '.rvx-ann__banner img{display:block;width:100%;height:auto}' . '.rvx-ann__body{display:flex;align-items:center;flex-wrap:wrap;gap:12px 16px;padding:14px 44px 14px 16px}' . '.rvx-ann__mark{flex:none;width:36px;height:36px;border-radius:8px;background:var(--rvx-ann-soft);color:var(--rvx-ann-accent);font-size:20px;line-height:36px;text-align:center}' . '.rvx-ann--has-banner .rvx-ann__mark{display:none}' . '.rvx-ann__text{flex:1 1 260px;min-width:0}' . '.notice.rvx-ann p.rvx-ann__title{margin:0;padding:0;font-size:14px;font-weight:600;line-height:1.4;color:#1d2327}' . '.notice.rvx-ann p.rvx-ann__msg{margin:2px 0 0;padding:0;font-size:13px;line-height:1.5;color:#50575e}' . '.rvx-ann__actions{display:flex;align-items:center;flex-wrap:wrap;gap:10px;flex:none}' . '.rvx-ann__countdown{padding:4px 10px;border-radius:999px;background:var(--rvx-ann-soft);color:var(--rvx-ann-accent);font-size:12px;font-weight:600;font-variant-numeric:tabular-nums;white-space:nowrap}' . '.notice.rvx-ann .button.rvx-ann__cta{background:var(--rvx-ann-accent);border-color:var(--rvx-ann-accent);color:#fff;border-radius:6px;padding:2px 14px;min-height:32px;line-height:28px;font-weight:600}' . '.notice.rvx-ann .button.rvx-ann__cta:hover,.notice.rvx-ann .button.rvx-ann__cta:focus{filter:brightness(.92);color:#fff}' . '.rvx-ann--has-banner .notice-dismiss{top:8px;right:8px;padding:6px;border-radius:999px;background:rgba(255,255,255,.9)}' . '@media (max-width:782px){.rvx-ann__actions{flex-basis:100%}}' . "html[data-rvx-theme='dark'] #wpbody-content .notice.rvx-ann{background:rgb(var(--rvx-c-surface));border-color:rgb(var(--rvx-c-line));border-left-color:var(--rvx-ann-accent)}" . "html[data-rvx-theme='dark'] #wpbody-content .notice.rvx-ann p.rvx-ann__title{color:rgb(var(--rvx-c-fg))}" . "html[data-rvx-theme='dark'] #wpbody-content .rvx-ann__countdown,html[data-rvx-theme='dark'] #wpbody-content .rvx-ann__mark{background:rgba(255,255,255,.08);color:rgb(var(--rvx-c-fg))}" . "html[data-rvx-theme='dark'] #wpbody-content .notice.rvx-ann p.rvx-ann__msg{color:rgb(var(--rvx-c-fg-muted,var(--rvx-c-fg)))}" . '</style>';
    }
    /** "Ends in 3d 04h 12m", counting down live; the card closes itself when the time is up. */
    private static function printCountdownScript() : void
    {
        static $printed = \false;
        if ($printed) {
            return;
        }
        $printed = \true;
        echo '<script>(function(){var p=function(n){return(n<10?"0":"")+n};function tick(){var now=Date.now()/1000;document.querySelectorAll("[data-rvx-ends]").forEach(function(el){var left=Math.floor(+el.getAttribute("data-rvx-ends")-now);if(left<=0){var card=el.closest(".notice");if(card)card.remove();return}var d=Math.floor(left/86400),h=Math.floor(left%86400/3600),m=Math.floor(left%3600/60),s=left%60;el.textContent=el.getAttribute("data-rvx-label").replace("%s",d>0?d+"d "+p(h)+"h "+p(m)+"m":p(h)+"h "+p(m)+"m "+p(s)+"s");el.hidden=false})}tick();setInterval(tick,1000)})();</script>';
    }
}
