<?php

namespace ReviewX\Cache;

\defined('ABSPATH') || exit;
/**
 * Keeps page caches, CDNs and reverse proxies away from ReviewX responses.
 *
 * WordPress only sends no-cache headers on REST responses for logged-in
 * users; guest responses were cacheable, so LiteSpeed Cache (REST caching on
 * by default), Cloudflare rules/APO, Varnish and host edge caches could serve
 * a stale review list after a new review or a settings change. Every
 * /reviewx/ REST response now carries an explicit no-store contract plus the
 * vendor-specific headers those layers honour.
 */
final class Headers
{
    private const NAMESPACE = '/reviewx/';
    /** Entities (Review, Product, Order…) changed in the last few seconds; read by the admin screens. */
    public const PENDING_HEADER = 'X-RVX-Sync-Pending';
    public static function boot() : void
    {
        \add_filter('rest_send_nocache_headers', [self::class, 'sendNocache'], 10, 1);
        \add_filter('rest_pre_dispatch', [self::class, 'markUncacheable'], 10, 3);
        \add_filter('rest_post_dispatch', [self::class, 'addHeaders'], 10, 3);
    }
    public static function isOurs(?\WP_REST_Request $request) : bool
    {
        return $request instanceof \WP_REST_Request && \str_starts_with($request->get_route(), self::NAMESPACE);
    }
    /** Core nocache_headers() (Cache-Control/Expires/Pragma) for our routes, guests included. */
    public static function sendNocache($send)
    {
        $route = isset($GLOBALS['wp']->query_vars['rest_route']) ? (string) $GLOBALS['wp']->query_vars['rest_route'] : '';
        return $route !== '' && \str_starts_with($route, self::NAMESPACE) ? \true : $send;
    }
    /** Page-cache plugins read these constants; define them before any output. */
    public static function markUncacheable($result, $server, $request)
    {
        if (self::isOurs($request)) {
            // Cache plugins look for these exact names, so they cannot carry our prefix.
            // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound
            \defined('DONOTCACHEPAGE') || \define('DONOTCACHEPAGE', \true);
            \defined('DONOTCACHEOBJECT') || \define('DONOTCACHEOBJECT', \true);
            \defined('DONOTCACHEDB') || \define('DONOTCACHEDB', \true);
            // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound
        }
        return $result;
    }
    public static function addHeaders($response, $server, $request)
    {
        if (!self::isOurs($request) || !$response instanceof \WP_REST_Response) {
            return $response;
        }
        foreach (self::headers() as $name => $value) {
            $response->header($name, $value);
        }
        $pending = self::pendingHeader();
        if ($pending !== '') {
            $response->header(self::PENDING_HEADER, $pending);
        }
        return $response;
    }
    /**
     * Which kinds of data were just sent to the cloud, for the admin screens: it applies them in
     * the background, so a list read in the next seconds can still be the old one, and the
     * screens read it again until this header is gone. Only for people allowed in ReviewX.
     */
    public static function pendingHeader() : string
    {
        try {
            if (!(new \ReviewX\Services\CacheServices())->currentUserCanAccessReviewx()) {
                return '';
            }
            return \implode(',', \ReviewX\Cache\Freshness::pending());
        } catch (\Throwable $e) {
            // A hint for the screens; never a reason to fail the response it rides on.
            return '';
        }
    }
    /** @return array<string,string> */
    public static function headers() : array
    {
        return ['Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0, private', 'Pragma' => 'no-cache', 'Expires' => 'Wed, 11 Jan 1984 05:00:00 GMT', 'Vary' => 'Cookie, Accept-Encoding', 'X-LiteSpeed-Cache-Control' => 'no-cache', 'X-Accel-Expires' => '0', 'CDN-Cache-Control' => 'no-store', 'Cloudflare-CDN-Cache-Control' => 'no-store', 'Surrogate-Control' => 'no-store', 'X-Cache-Enabled' => 'false'];
    }
    /** For non-REST responses we own (admin-ajax preview, dynamic templates). */
    public static function send() : void
    {
        if (\headers_sent()) {
            return;
        }
        \nocache_headers();
        foreach (self::headers() as $name => $value) {
            \header($name . ': ' . $value);
        }
    }
}
