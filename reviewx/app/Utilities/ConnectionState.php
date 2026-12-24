<?php

namespace ReviewX\Utilities;

\defined("ABSPATH") || exit;
use ReviewX\Api\AuthApi;
use ReviewX\Utilities\Auth\Client;
/**
 * What the cloud's refusals say about this store's connection, and what can be done here.
 */
class ConnectionState
{
    public const KEY_MISSING = 'rvx_site_key_missing';
    public const TOKEN_REFUSED_SINCE = 'rvx_token_refused_since';
    public const REACTIVATE_HOOK = 'rvx_report_plugin_active';
    private const REACTIVATE_GUARD = 'rvx_report_plugin_active_sent';
    public static function register() : void
    {
        \add_action(self::REACTIVATE_HOOK, [self::class, 'reportActive']);
    }
    /** Calls the cloud answers without checking this store's key. */
    private const UNAUTHENTICATED = ['storefront/', 'site/reachability', 'forget-password', 'reset-password'];
    /**
     * @param array|null $body decoded body of a refused call
     * @param string     $uri  the cloud route that was called
     */
    public static function note(int $code, ?array $body, string $uri = '') : void
    {
        if ($code >= 200 && $code < 300) {
            // A success that needed no key says nothing about the connection.
            foreach (self::UNAUTHENTICATED as $route) {
                if (\strpos(\ltrim($uri, '/'), $route) === 0) {
                    return;
                }
            }
            foreach ([self::KEY_MISSING, self::TOKEN_REFUSED_SINCE] as $option) {
                if (\get_option($option)) {
                    \delete_option($option);
                }
            }
            return;
        }
        $error = $body['data']['error'] ?? null;
        if ($code === 401 && $error === 'site_key_missing') {
            \update_option(self::KEY_MISSING, 1, \false);
        } elseif ($code === 401 && $error === 'invalid_token' && !\get_option(self::TOKEN_REFUSED_SINCE)) {
            \update_option(self::TOKEN_REFUSED_SINCE, \time(), \false);
        } elseif ($code === 403 && $error === 'plugin_not_activated' && !\get_transient(self::REACTIVATE_GUARD)) {
            // The cloud missed the activation. This code is running, so say it again.
            \set_transient(self::REACTIVATE_GUARD, 1, \HOUR_IN_SECONDS);
            \wp_schedule_single_event(\time() + 30, self::REACTIVATE_HOOK);
        }
    }
    public static function reportActive() : void
    {
        if (!Client::has()) {
            return;
        }
        try {
            (new AuthApi())->changePluginStatus(['site_uid' => Client::getUid(), 'status' => 1, 'plugin_version' => REVIEWX_VERSION, 'wp_version' => \get_bloginfo('version')]);
        } catch (\Throwable $e) {
            \ReviewX\Utilities\Helper::rvxLog('ReviewX: could not report the plugin as active: ' . $e->getMessage());
        }
    }
    /**
     * Whether the merchant has to reconnect. One refused token can be a clock that is off for a
     * moment; a day of them is a key that no longer matches.
     */
    public static function needsReconnect() : bool
    {
        if (\get_option(self::KEY_MISSING)) {
            return \true;
        }
        $since = (int) \get_option(self::TOKEN_REFUSED_SINCE);
        return $since > 0 && \time() - $since > \DAY_IN_SECONDS;
    }
}
