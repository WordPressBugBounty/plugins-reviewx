<?php

namespace ReviewX\Utilities;

\defined('ABSPATH') || exit;
/**
 * Private on-disk storage for sync exports.
 *
 * Sync files hold customer names, emails, orders and coupon codes. They used to be
 * written to `uploads/reviewx/shop-bulk-data.jsonl`, a fixed public URL anyone could
 * download. They now live in a directory whose name carries a random per-site secret,
 * with deny rules for Apache/LiteSpeed/IIS and an empty index, and are only ever
 * served through the authenticated `synced/data` REST route.
 */
class PrivateStorage
{
    private const OPTION_KEY = 'rvx_private_storage_key';
    /**
     * Absolute path of the private directory (created and protected on first use).
     */
    public static function dir() : string
    {
        $dir = \WP_CONTENT_DIR . '/uploads/reviewx-private-' . self::key();
        if (!\is_dir($dir)) {
            \wp_mkdir_p($dir);
        }
        self::protect($dir);
        return $dir;
    }
    /**
     * Delete the files older versions wrote to fixed, public locations.
     *
     * Checked on every load, not once: a store that goes back to an older version (a rollback
     * plugin, a restored backup) writes a public export again, and a one-time flag would leave it
     * there after the next update. When nothing is there this costs a handful of file checks.
     */
    public static function purgeLegacyFiles() : void
    {
        $legacyDir = \WP_CONTENT_DIR . '/uploads/reviewx';
        if (\is_dir($legacyDir)) {
            foreach ((array) \glob($legacyDir . '/*.jsonl*') as $file) {
                if (\is_string($file) && \is_file($file)) {
                    \wp_delete_file($file);
                }
            }
        }
        foreach (['sync.jsonl', 'product_sync.jsonl', 'imported_product.jsonl'] as $name) {
            $file = REVIEWX_DIR_PATH . $name;
            if (\is_file($file)) {
                \wp_delete_file($file);
            }
        }
    }
    private static function key() : string
    {
        $key = \get_option(self::OPTION_KEY);
        if (!\is_string($key) || !\preg_match('/^[a-z0-9]{32}$/', $key)) {
            $key = \strtolower(\wp_generate_password(32, \false, \false));
            \update_option(self::OPTION_KEY, $key, \false);
        }
        return $key;
    }
    private static function protect(string $dir) : void
    {
        $files = ['index.php' => "<?php\n// Silence is golden.\n", '.htaccess' => "# ReviewX private sync storage\n<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\nOptions -Indexes\n", 'web.config' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n"];
        foreach ($files as $name => $contents) {
            $path = $dir . '/' . $name;
            if (!\file_exists($path)) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- tiny static guard files
                @\file_put_contents($path, $contents);
            }
        }
    }
}
