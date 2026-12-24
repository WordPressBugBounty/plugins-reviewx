<?php

namespace ReviewX\Sync\Bulk;

\defined('ABSPATH') || exit;
use ReviewX\Services\DataSyncService;
use ReviewX\Utilities\Helper;
/**
 * Keeps the sync moving from one request to the next.
 *
 * No single way of getting the next request works on every host, so there are several and any
 * one of them is enough:
 *  - the request that did a slice calls this site again (loopback), which is the fastest,
 *  - a WP-Cron event a minute ahead, always there while work is left, catches a loopback that
 *    is blocked and a process that was killed; WP-CLI and server cron run it too,
 *  - the ReviewX screens that show the progress do a short slice when nobody else is working,
 *  - any wp-admin page calls the site again when the sync stands still,
 *  - ReviewX Cloud calls `data/sync/nudge` when a connected store stays silent.
 */
final class Ticker
{
    /** Cron event and admin-ajax action. */
    public const HOOK = 'reviewx_sync_tick';
    private const WATCHDOG = 60;
    /** While the cloud works on a run: how often to ask, in case its report does not get through. */
    private const RECONCILE = 300;
    private const ASSIST_SECONDS = 8;
    /** `wp cron event run` has no visitor waiting and no web server timeout. */
    private const CLI_SECONDS = 300;
    public static function boot() : void
    {
        \add_action(self::HOOK, [self::class, 'cron']);
        \add_action('wp_ajax_' . self::HOOK, [self::class, 'ajax']);
        \add_action('wp_ajax_nopriv_' . self::HOOK, [self::class, 'ajax']);
        \add_action('admin_init', [self::class, 'admin']);
    }
    /** New work is waiting: start on it now, in another request. */
    public static function start(int $delay = 0) : void
    {
        self::arm($delay > 0 ? $delay : self::WATCHDOG);
        if ($delay <= 0) {
            self::kick();
        }
    }
    /* ---- drivers ---------------------------------------------------------- */
    public static function cron() : void
    {
        self::arm(self::WATCHDOG);
        // stays if this process is killed
        $until = \time() + (\PHP_SAPI === 'cli' ? self::CLI_SECONDS : 0);
        do {
            $wait = (new \ReviewX\Sync\Bulk\Runner())->tick();
        } while ($wait === 0 && \time() < $until);
        if ($wait === null) {
            (new DataSyncService())->reconcileLog();
        }
        self::after($wait);
    }
    public static function ajax() : void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- called by this site itself without a user; the token below takes the nonce's place
        $token = isset($_POST['token']) ? \sanitize_text_field(\wp_unslash($_POST['token'])) : '';
        if (!\hash_equals(self::token(0), $token) && !\hash_equals(self::token(-1), $token)) {
            \wp_die('', '', ['response' => 403]);
        }
        self::endResponse();
        self::after((new \ReviewX\Sync\Bulk\Runner())->tick());
        \wp_die('', '', ['response' => 200]);
    }
    /** A screen is waiting for the sync: lend it a few seconds if nobody else is working. */
    public static function assist() : void
    {
        if (\ReviewX\Sync\Bulk\JobStore::active() && !\ReviewX\Sync\Bulk\JobStore::claimed()) {
            self::after((new \ReviewX\Sync\Bulk\Runner())->tick(self::ASSIST_SECONDS));
        }
    }
    public static function admin() : void
    {
        if (\wp_doing_ajax() || !\ReviewX\Sync\Bulk\JobStore::active() || \get_transient('rvx_sync_kicked')) {
            return;
        }
        \set_transient('rvx_sync_kicked', 1, self::WATCHDOG);
        if (!\ReviewX\Sync\Bulk\JobStore::claimed()) {
            self::start();
        }
    }
    /* ---- next request ----------------------------------------------------- */
    /** @param int|null $wait what Runner::tick() returned */
    private static function after(?int $wait) : void
    {
        if ($wait === \ReviewX\Sync\Bulk\Runner::BUSY) {
            return;
            // whoever is working takes care of the next request
        }
        if ($wait === null) {
            if (\ReviewX\Sync\Bulk\Reporter::hasOpen()) {
                self::arm(self::RECONCILE);
            } else {
                \wp_clear_scheduled_hook(self::HOOK);
            }
            return;
        }
        if ($wait === 0) {
            self::arm(self::WATCHDOG);
            self::kick();
            return;
        }
        self::arm($wait);
    }
    /** One cron event, at the given time or earlier. */
    public static function arm(int $delay) : void
    {
        $at = \time() + \max(1, $delay);
        $next = \wp_next_scheduled(self::HOOK);
        // An event long past its time means cron is not running or lost it; put it back in the queue.
        if ($next && $next <= $at && $next > \time() - self::RECONCILE) {
            return;
        }
        if ($next) {
            \wp_clear_scheduled_hook(self::HOOK);
            // WordPress refuses a second one within ten minutes
        }
        \wp_schedule_single_event($at, self::HOOK);
    }
    /** Call this site without waiting for the answer. */
    public static function kick() : void
    {
        \wp_remote_post(\admin_url('admin-ajax.php'), [
            'blocking' => \false,
            'timeout' => 0.01,
            'body' => ['action' => self::HOOK, 'token' => self::token(0)],
            // This site calling itself: same filter WordPress uses for its own cron request.
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter
            'sslverify' => \apply_filters('https_local_ssl_verify', \false),
        ]);
    }
    private static function token(int $hour) : string
    {
        return \hash_hmac('sha256', self::HOOK . '|' . ((int) \floor(\time() / \HOUR_IN_SECONDS) + $hour), \wp_salt('auth'));
    }
    /** Let the caller go; the work continues without a connection a proxy could time out. */
    private static function endResponse() : void
    {
        if (\function_exists('ignore_user_abort')) {
            @\ignore_user_abort(\true);
        }
        if (\function_exists('fastcgi_finish_request')) {
            \fastcgi_finish_request();
        } elseif (\function_exists('litespeed_finish_request')) {
            litespeed_finish_request();
        }
    }
}
