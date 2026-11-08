<?php

namespace ReviewX\Cache;

\defined('ABSPATH') || exit;
/**
 * A JavaScript-readable "you are logged in" marker.
 *
 * Storefront markup no longer embeds a REST nonce (it would go stale in page
 * caches), so the script has to know whether to fetch one. WordPress's own
 * auth cookies are httpOnly and invisible to scripts; this cookie carries no
 * identity, only the fact that a session exists. Set alongside the auth
 * cookie, cleared with it.
 */
final class MemberCookie
{
    public const NAME = 'rvx_member';
    public static function boot() : void
    {
        \add_action('set_logged_in_cookie', [self::class, 'set'], 10, 4);
        \add_action('clear_auth_cookie', [self::class, 'clear']);
    }
    public static function set($cookie, $expire, $expiration, $userId) : void
    {
        if (\headers_sent()) {
            return;
        }
        \setcookie(self::NAME, '1', ['expires' => (int) $expire, 'path' => \COOKIEPATH ?: '/', 'domain' => \COOKIE_DOMAIN ?: '', 'secure' => \is_ssl(), 'httponly' => \false, 'samesite' => 'Lax']);
    }
    public static function clear() : void
    {
        if (\headers_sent()) {
            return;
        }
        \setcookie(self::NAME, '', ['expires' => \time() - \YEAR_IN_SECONDS, 'path' => \COOKIEPATH ?: '/', 'domain' => \COOKIE_DOMAIN ?: '', 'secure' => \is_ssl(), 'httponly' => \false, 'samesite' => 'Lax']);
    }
}
