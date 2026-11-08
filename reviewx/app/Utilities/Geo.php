<?php

namespace ReviewX\Utilities;

\defined('ABSPATH') || exit;
/**
 * Two-letter country for a reviewer, resolved on the shop's own server.
 *
 * Deliberately layered, because no single source covers every ReviewX install:
 * a WooCommerce shop has billing addresses and a local GeoLite2 database, a
 * custom-post-type site behind a CDN has neither but does have a country header,
 * and a plain WordPress site has only the visitor's address. Each source is tried
 * in order of how much it can be trusted, and the first answer wins.
 *
 * Resolving here rather than in the cloud means a bulk sync makes no outbound
 * geo requests at all, no third-party rate limit applies, and the visitor's IP
 * never leaves the shop — only a country code travels.
 */
final class Geo
{
    /**
     * Country headers set by the CDN in front of the shop. These are decided at the
     * edge from the real client address, so they survive proxies that rewrite
     * REMOTE_ADDR and cost nothing to read.
     */
    private const CDN_HEADERS = [
        'HTTP_CF_IPCOUNTRY',
        // Cloudflare
        'HTTP_CLOUDFRONT_VIEWER_COUNTRY',
        // AWS CloudFront
        'HTTP_X_VERCEL_IP_COUNTRY',
        // Vercel
        'HTTP_X_COUNTRY_CODE',
        // Fastly / common proxy convention
        'HTTP_GEOIP_COUNTRY_CODE',
    ];
    /**
     * Best available country code for a review.
     *
     * @param string|null $ip Reviewer's address, when one was recorded.
     * @param array{order_id?: int, user_id?: int, email?: string, reviewer_request?: bool} $ctx
     *        Identity hints. `reviewer_request` must be true only while handling the
     *        reviewer's own HTTP request (the storefront submit): a CDN country header
     *        describes whoever made the current request, so in a bulk sync, a cron run
     *        or an admin editing a review it would name the admin, not the reviewer.
     * @return string|null Uppercase ISO 3166-1 alpha-2, or null when nothing resolves.
     */
    public static function countryCode(?string $ip = null, array $ctx = []) : ?string
    {
        $code = self::fromOrder($ctx['order_id'] ?? 0) ?? self::fromCustomer($ctx['user_id'] ?? 0, $ctx['email'] ?? '') ?? (!empty($ctx['reviewer_request']) ? self::fromCdnHeader() : null) ?? self::fromWooGeolocation($ip);
        /**
         * Last word on the reviewer's country, for installs with their own
         * geolocation (a membership plugin, a bespoke CDN header, a fixed market).
         *
         * @param string|null $code Resolved ISO 3166-1 alpha-2 code, or null.
         * @param string|null $ip   Reviewer's IP address, when known.
         * @param array       $ctx  Identity hints passed by the caller.
         */
        $code = \apply_filters('reviewx_reviewer_country', $code, $ip, $ctx);
        return self::normalise($code);
    }
    /**
     * The address the shopper actually gave. A stated country beats any inference
     * from an IP, which VPNs, mobile carriers and corporate proxies all distort.
     */
    private static function fromOrder(int $orderId) : ?string
    {
        if ($orderId < 1 || !\function_exists('wc_get_order')) {
            return null;
        }
        $order = \wc_get_order($orderId);
        if (!$order) {
            return null;
        }
        return self::normalise($order->get_billing_country() ?: $order->get_shipping_country());
    }
    /** A registered customer's saved billing country, or a guest's from WooCommerce analytics. */
    private static function fromCustomer(int $userId, string $email) : ?string
    {
        if ($userId > 0) {
            $code = self::normalise((string) \get_user_meta($userId, 'billing_country', \true));
            if ($code !== null) {
                return $code;
            }
        }
        return $email !== '' ? self::guestCountry($email) : null;
    }
    /** WooCommerce analytics keeps a country against each guest customer it has seen. */
    public static function guestCountry(string $email) : ?string
    {
        if ($email === '' || !\ReviewX\Utilities\Helper::tableExists('wc_customer_lookup')) {
            return null;
        }
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- single lookup, cached by the caller's payload build
        $code = $wpdb->get_var($wpdb->prepare("SELECT country FROM {$wpdb->prefix}wc_customer_lookup WHERE email = %s AND country <> '' LIMIT 1", \strtolower($email)));
        return self::normalise($code);
    }
    /** Country decided by the CDN in front of the shop, when the review arrives over HTTP. */
    private static function fromCdnHeader() : ?string
    {
        foreach (self::CDN_HEADERS as $header) {
            if (empty($_SERVER[$header])) {
                continue;
            }
            // Cloudflare answers XX for addresses it cannot place, and T1 for Tor.
            $code = self::normalise(\sanitize_text_field(\wp_unslash((string) $_SERVER[$header])));
            if ($code !== null && $code !== 'XX' && $code !== 'T1') {
                return $code;
            }
        }
        return null;
    }
    /**
     * WooCommerce ships MaxMind GeoLite2 and keeps it on the shop's own disk, so this
     * is a local database read. `$api_fallback` stays false: WooCommerce's fallback
     * calls a third party, which is the dependency this whole chain exists to avoid.
     */
    private static function fromWooGeolocation(?string $ip) : ?string
    {
        if (!self::isPublicIp($ip) || !\class_exists('ReviewX\\WC_Geolocation')) {
            return null;
        }
        try {
            $geo = \ReviewX\WC_Geolocation::geolocate_ip($ip, \false, \false);
        } catch (\Throwable $e) {
            return null;
        }
        return self::normalise($geo['country'] ?? null);
    }
    public static function isPublicIp(?string $ip) : bool
    {
        return $ip !== null && $ip !== '' && \filter_var($ip, \FILTER_VALIDATE_IP, \FILTER_FLAG_NO_PRIV_RANGE | \FILTER_FLAG_NO_RES_RANGE) !== \false;
    }
    /** @param mixed $code */
    private static function normalise($code) : ?string
    {
        $code = \strtoupper(\trim((string) $code));
        return \preg_match('/^[A-Z]{2}$/', $code) === 1 ? $code : null;
    }
}
