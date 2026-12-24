<?php

namespace ReviewX\Utilities;

\defined('ABSPATH') || exit;
use ReviewX\Api\SiteApi;
use ReviewX\Models\Site;
use ReviewX\Services\CacheServices;
use ReviewX\Services\DataSyncService;
use ReviewX\Sync\Dispatcher;
use ReviewX\Utilities\Auth\Client;
use ReviewX\WPDrill\Response;
/**
 * A WordPress site copied to another domain (staging to production, a migration)
 * carries the old site's ReviewX Cloud credentials in its database. Without a check,
 * the copy keeps writing into the old site's cloud data.
 *
 * Detection is local and free: the domain ReviewX Cloud saved when the site connected
 * (`rvx_sites.domain`) is compared with this site's own `home` option. No API call.
 *
 * While moved:
 *  - every ReviewX Cloud call is refused locally except the two below (BaseApi),
 *  - live and bulk sync stop, the storefront falls back to WooCommerce reviews
 *    (Client::getSync() is false), editors see a notice there,
 *  - every ReviewX admin page is covered by the resync panel (UISyncOverlay).
 *
 * The cloud hears about it once per move (`site/moved`), for the portal notice. The
 * admin's consent then calls `site/relocate`: a new cloud site and license key for
 * the new domain, the old one marked duplicate and deleted, and a fresh full sync.
 */
final class SiteMove
{
    /** ['to' => host, 'at' => timestamp, 'ok' => bool] of the last report to the cloud. */
    public const REPORTED_OPTION = 'rvx_site_moved_reported';
    /** Network-wide list of moved subsites, for the network admin notice. */
    public const NETWORK_OPTION = 'rvx_moved_sites';
    /** Cloud calls a moved site may still make. */
    private const ALLOWED_URIS = ['site/moved', 'site/relocate'];
    /** A failed report is retried after this long, not on every admin request. */
    private const RETRY_AFTER = 6 * \HOUR_IN_SECONDS;
    private static bool $computed = \false;
    private static ?array $state = null;
    public static function boot() : void
    {
        \add_action('admin_init', [self::class, 'maybeReport'], 20);
        \add_action('admin_notices', [self::class, 'adminNotice']);
        \add_action('network_admin_notices', [self::class, 'networkNotice']);
        \add_filter('comments_template', [self::class, 'storefrontNotice'], 1);
    }
    /* ---- detection ------------------------------------------------------ */
    public static function normalizeHost(string $value) : string
    {
        $value = \strtolower(\trim($value));
        if ($value === '') {
            return '';
        }
        if (\strpos($value, '://') === \false) {
            $value = 'http://' . \ltrim($value, '/');
        }
        $host = \rtrim((string) \wp_parse_url($value, \PHP_URL_HOST), '.');
        if (\strpos($host, 'www.') === 0) {
            $host = \substr($host, 4);
        }
        return $host;
    }
    /**
     * The raw `home` option, not home_url(): multilingual plugins filter home_url()
     * per language domain on the storefront, which is not a move.
     */
    public static function currentUrl() : string
    {
        return untrailingslashit((string) \get_option('home'));
    }
    public static function currentHost() : string
    {
        return self::normalizeHost(self::currentUrl());
    }
    /** The domain ReviewX Cloud has on file for this site. */
    public static function connectedHost() : string
    {
        $domain = Client::getDomain();
        return self::normalizeHost($domain !== '' ? $domain : Client::getUrl());
    }
    /** @return array{from: string, to: string, from_url: string, to_url: string}|null */
    public static function state() : ?array
    {
        if (self::$computed) {
            return self::$state;
        }
        self::$computed = \true;
        self::$state = null;
        if (!Client::has()) {
            return null;
        }
        $from = self::connectedHost();
        $to = self::currentHost();
        $moved = $from !== '' && $to !== '' && $from !== $to;
        /**
         * Filter: whether this site counts as moved to another domain.
         *
         * @param bool   $moved
         * @param string $from Domain ReviewX Cloud has on file.
         * @param string $to   Domain of this site's `home` option.
         */
        if (!\apply_filters('reviewx_site_moved', $moved, $from, $to)) {
            return null;
        }
        $fromUrl = Client::getUrl();
        self::$state = ['from' => $from, 'to' => $to, 'from_url' => self::normalizeHost($fromUrl) === $from ? untrailingslashit($fromUrl) : 'https://' . $from, 'to_url' => self::currentUrl()];
        return self::$state;
    }
    public static function isMoved() : bool
    {
        return self::state() !== null;
    }
    public static function reset() : void
    {
        self::$computed = \false;
        self::$state = null;
    }
    public static function allowsUri(string $uri) : bool
    {
        return \in_array(\trim($uri, '/'), self::ALLOWED_URIS, \true);
    }
    /** What the admin apps need to draw the resync panel. */
    public static function forScript() : ?array
    {
        $state = self::state();
        if ($state === null) {
            return null;
        }
        return $state + ['can_resync' => \current_user_can('manage_options')];
    }
    /* ---- tell the cloud, once per move ------------------------------------ */
    public static function maybeReport() : void
    {
        if (\wp_doing_ajax() || !\current_user_can('manage_options') || !Client::has()) {
            return;
        }
        $state = self::state();
        $last = \get_option(self::REPORTED_OPTION);
        $last = \is_array($last) ? $last : null;
        self::rememberNetwork($state);
        if ($state === null) {
            // Back on the connected domain: clear the portal notice once.
            if ($last !== null && self::due($last)) {
                if (self::send(self::connectedHost(), untrailingslashit(Client::getUrl()))) {
                    \delete_option(self::REPORTED_OPTION);
                } else {
                    \update_option(self::REPORTED_OPTION, ['to' => '', 'at' => \time(), 'ok' => \false], \false);
                }
            }
            return;
        }
        if ($last !== null && ($last['to'] ?? '') === $state['to'] && (!empty($last['ok']) || !self::due($last))) {
            return;
        }
        $ok = self::send($state['to'], $state['to_url']);
        \update_option(self::REPORTED_OPTION, ['to' => $state['to'], 'at' => \time(), 'ok' => $ok], \false);
    }
    private static function due(array $last) : bool
    {
        return empty($last['ok']) ? \time() - (int) ($last['at'] ?? 0) >= self::RETRY_AFTER : \true;
    }
    private static function send(string $domain, string $url) : bool
    {
        try {
            $response = (new SiteApi())->moved(['domain' => $domain, 'url' => $url]);
            return (int) $response->getStatusCode() === Response::HTTP_OK;
        } catch (\Throwable $e) {
            \ReviewX\Utilities\Helper::rvxLog('ReviewX: could not report the site move: ' . $e->getMessage());
            return \false;
        }
    }
    private static function rememberNetwork(?array $state) : void
    {
        if (!\is_multisite()) {
            return;
        }
        $blogId = get_current_blog_id();
        $list = get_site_option(self::NETWORK_OPTION, []);
        $list = \is_array($list) ? $list : [];
        $entry = $state === null ? null : ['from' => $state['from'], 'to' => $state['to'], 'admin_url' => \admin_url('admin.php?page=reviewx')];
        if (($list[$blogId] ?? null) === $entry) {
            return;
        }
        if ($entry === null) {
            unset($list[$blogId]);
        } else {
            $list[$blogId] = $entry;
        }
        update_site_option(self::NETWORK_OPTION, $list);
    }
    /* ---- the admin's choice ------------------------------------------------ */
    /**
     * Start over on the new domain: the cloud creates a new site and license key for it
     * and deletes the old site. This site then stores only the new credentials and syncs
     * everything again.
     *
     * @return array{ok: bool, message: string, reason?: string, status?: int}
     */
    public static function relocate() : array
    {
        $state = self::state();
        if ($state === null) {
            return ['ok' => \false, 'reason' => 'not_moved', 'status' => 409, 'message' => \__('This site is on its connected domain. There is nothing to resync.', 'reviewx')];
        }
        try {
            $response = (new SiteApi())->relocate(['domain' => $state['to'], 'url' => $state['to_url'], 'site_locale' => \get_locale(), 'confirm' => \true]);
        } catch (\Throwable $e) {
            \ReviewX\Utilities\Helper::rvxLog('ReviewX: site relocation failed: ' . $e->getMessage());
            return ['ok' => \false, 'reason' => 'unreachable', 'status' => 503, 'message' => \__('ReviewX Cloud could not be reached. Please try again in a moment.', 'reviewx')];
        }
        $status = (int) $response->getStatusCode();
        $body = \json_decode((string) $response, \true);
        $body = \is_array($body) ? $body : [];
        if ($status !== Response::HTTP_OK) {
            return ['ok' => \false, 'reason' => (string) ($body['data']['errors']['reason'] ?? 'failed'), 'status' => $status >= 400 ? $status : 500, 'message' => (string) ($body['message'] ?? \__('The resync could not be started.', 'reviewx'))];
        }
        $site = $body['data'] ?? [];
        if (empty($site['uid']) || empty($site['key']) || empty($site['id'])) {
            return ['ok' => \false, 'reason' => 'invalid_response', 'status' => 502, 'message' => \__('ReviewX Cloud sent an incomplete answer. Please try again.', 'reviewx')];
        }
        self::storeNewSite($site);
        return ['ok' => \true, 'message' => \__('This site is now connected on its new domain. The sync has started.', 'reviewx')];
    }
    /**
     * For a staging or test copy: forget the copied credentials on this site only. The
     * cloud site of the original domain is not touched; the admin can connect this copy
     * to another (for example free) ReviewX account.
     */
    public static function disconnectCopy() : void
    {
        global $wpdb;
        $table = \esc_sql($wpdb->prefix . 'rvx_sites');
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin-owned table, emptied on an admin action
        $wpdb->query('DELETE FROM `' . $table . '`');
        self::clearLocalState();
        Client::set(null);
        self::reset();
    }
    private static function storeNewSite(array $site) : void
    {
        global $wpdb;
        $table = \esc_sql($wpdb->prefix . 'rvx_sites');
        // One row only: the client loads the first row, so a second one would be ignored.
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin-owned table, replaced on an admin action
        $wpdb->query('DELETE FROM `' . $table . '`');
        Site::insert(['site_id' => (int) $site['id'], 'uid' => \sanitize_text_field((string) $site['uid']), 'name' => \sanitize_text_field((string) ($site['name'] ?? '')), 'domain' => \sanitize_text_field((string) ($site['domain'] ?? self::currentHost())), 'url' => \esc_url_raw((string) ($site['url'] ?? self::currentUrl())), 'locale' => \sanitize_text_field((string) ($site['locale'] ?? \get_locale())), 'email' => \sanitize_email((string) ($site['email'] ?? '')), 'secret' => (string) $site['key'], 'is_saas_sync' => 0, 'created_at' => \wp_date('Y-m-d H:i:s'), 'updated_at' => \wp_date('Y-m-d H:i:s')]);
        self::clearLocalState();
        Client::set(Site::where('uid', \sanitize_text_field((string) $site['uid']))->first());
        self::reset();
        // The same steps as a fresh connect.
        (new DataSyncService())->scheduleInitialDataSync('login', 'default');
        (new \ReviewX\Services\Api\LoginService())->resetPostMeta();
        (new CacheServices())->refreshPendingReviewNoticeSummary();
        \set_transient('rvx_reset_sync_flag', \true);
    }
    /** Everything tied to the old cloud site. */
    private static function clearLocalState() : void
    {
        Dispatcher::clearQueue();
        \ReviewX\Sync\Bulk\Runner::abandon();
        \delete_option(self::REPORTED_OPTION);
        \delete_option('rvx_site_key_missing');
        \delete_option(\ReviewX\Utilities\ConnectionState::TOKEN_REFUSED_SINCE);
        self::rememberNetwork(null);
        (new CacheServices())->removeCache();
        \ReviewX\Utilities\Plan::forgetAll();
        \wp_cache_delete('rvx_sites_table_exists', 'reviewx');
    }
    /* ---- notices ----------------------------------------------------------- */
    /** Every wp-admin page except ReviewX's own, which show the resync panel instead. */
    public static function adminNotice() : void
    {
        $state = self::state();
        if ($state === null || !\current_user_can('manage_options')) {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen check
        $page = isset($_GET['page']) ? \sanitize_key(\wp_unslash($_GET['page'])) : '';
        if (\strpos($page, 'reviewx') === 0) {
            return;
        }
        \printf('<div class="notice notice-error"><p><strong>%1$s</strong> %2$s</p><p><a class="button button-primary" href="%3$s">%4$s</a></p></div>', \esc_html__('ReviewX is paused: this site moved to a new domain.', 'reviewx'), \esc_html(\sprintf(
            /* translators: 1: domain ReviewX is connected to, 2: this site's domain */
            \__('ReviewX is connected to %1$s, but this site now runs on %2$s. Your storefront shows the standard WooCommerce reviews until you resync.', 'reviewx'),
            $state['from'],
            $state['to']
        )), \esc_url(\admin_url('admin.php?page=reviewx')), \esc_html__('Review and resync', 'reviewx'));
    }
    public static function networkNotice() : void
    {
        if (!\current_user_can('manage_network_options')) {
            return;
        }
        $list = get_site_option(self::NETWORK_OPTION, []);
        if (!\is_array($list) || $list === []) {
            return;
        }
        $items = '';
        foreach ($list as $entry) {
            if (!\is_array($entry) || empty($entry['to'])) {
                continue;
            }
            $items .= \sprintf('<li><a href="%1$s">%2$s</a> %3$s</li>', \esc_url((string) ($entry['admin_url'] ?? '')), \esc_html((string) $entry['to']), \esc_html(\sprintf(
                /* translators: %s: domain ReviewX is connected to */
                \__('(was %s)', 'reviewx'),
                (string) ($entry['from'] ?? '')
            )));
        }
        if ($items === '') {
            return;
        }
        \printf('<div class="notice notice-warning"><p><strong>%1$s</strong> %2$s</p><ul style="list-style:disc;padding-inline-start:20px">%3$s</ul></div>', \esc_html__('ReviewX needs a resync on these sites.', 'reviewx'), \esc_html__('They moved to a new domain. An administrator of each site can resync it from its ReviewX dashboard.', 'reviewx'), \wp_kses($items, ['li' => [], 'a' => ['href' => \true]]));
    }
    public static function storefrontMessage() : string
    {
        return \__('ReviewX is paused because this site moved to a new domain. Shoppers see the standard WooCommerce reviews. An administrator can resync ReviewX from its dashboard to turn it back on.', 'reviewx');
    }
    /** Above the WooCommerce reviews, for editors only. */
    public static function storefrontNotice($template)
    {
        static $shown = \false;
        if ($shown || !self::isMoved() || !\current_user_can('edit_others_posts') || !\is_singular()) {
            return $template;
        }
        $shown = \true;
        \ReviewX\Utilities\StorefrontAssets::ensure();
        echo '<div class="rvx-storefront rvx-shortcode-notice"><div class="rvx-flex rvx-items-start rvx-gap-space12 rvx-rounded-card rvx-border rvx-border-warning-line rvx-bg-warning-soft rvx-px-space16 rvx-py-space12 rvx-text-warning" role="note">' . '<div class="rvx-min-w-0 rvx-text-base"><p class="rvx-font-semibold">' . \esc_html__('ReviewX needs a resync', 'reviewx') . '</p>' . '<p>' . \esc_html(self::storefrontMessage()) . '</p>' . (\current_user_can('manage_options') ? '<p><a href="' . \esc_url(\admin_url('admin.php?page=reviewx')) . '">' . \esc_html__('Open ReviewX', 'reviewx') . '</a></p>' : '') . '<p class="rvx-text-xs rvx-text-fg-subtle rvx-mt-[4px]">' . \esc_html__('Only visible to editors and administrators.', 'reviewx') . '</p></div>' . '</div></div>';
        return $template;
    }
}
