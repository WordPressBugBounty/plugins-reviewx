<?php

namespace ReviewX\Cache;

\defined('ABSPATH') || exit;
/**
 * Remembers which pages/posts embed site-wide ReviewX output (shortcodes,
 * blocks, widgets) so their cached HTML can be purged when reviews change.
 * Product pages are purged by product id; these are the other places a
 * review shows up.
 */
final class ShortcodePages
{
    public const OPTION = 'rvx_shortcode_pages';
    public static function boot() : void
    {
        \add_action('save_post', [self::class, 'onSavePost'], 20, 2);
        \add_action('deleted_post', [self::class, 'forgetPost']);
    }
    public static function onSavePost(int $postId, $post) : void
    {
        if (!$post instanceof \WP_Post || \wp_is_post_revision($postId) || \wp_is_post_autosave($postId)) {
            return;
        }
        $content = (string) $post->post_content;
        $embeds = $content !== '' && (\str_contains($content, '[rvx-') || \str_contains($content, '[reviewx') || \str_contains($content, 'wp:reviewx/') || \str_contains($content, 'rvx_review'));
        $ids = self::ids();
        $has = \in_array($postId, $ids, \true);
        if ($embeds && !$has) {
            $ids[] = $postId;
        } elseif (!$embeds && $has) {
            $ids = \array_values(\array_diff($ids, [$postId]));
        } else {
            return;
        }
        \update_option(self::OPTION, $ids, \false);
    }
    public static function forgetPost(int $postId) : void
    {
        $ids = self::ids();
        if (\in_array($postId, $ids, \true)) {
            \update_option(self::OPTION, \array_values(\array_diff($ids, [$postId])), \false);
        }
    }
    /** @return int[] */
    public static function ids() : array
    {
        $ids = \get_option(self::OPTION, []);
        $ids = \is_array($ids) ? \array_map('intval', $ids) : [];
        // WooCommerce My Account (review form + "Reviewed" badges live there).
        if (\function_exists('wc_get_page_id')) {
            $account = (int) \wc_get_page_id('myaccount');
            if ($account > 0) {
                $ids[] = $account;
            }
        }
        return \array_values(\array_unique(\array_filter($ids)));
    }
    /**
     * Purge the pages whose content holds one of these tags, except the posts already purged.
     *
     * @param string[] $tags
     * @param int[] $done
     */
    public static function purgeWith(array $tags, array $done = []) : void
    {
        foreach (\array_diff(self::ids(), $done) as $id) {
            $content = (string) \get_post_field('post_content', $id);
            foreach ($tags as $tag) {
                if (\strpos($content, $tag) !== \false) {
                    \ReviewX\Cache\Purger::post($id);
                    break;
                }
            }
        }
    }
    /** Purge the cached HTML of every page that shows reviews besides the product itself. */
    public static function purge() : void
    {
        foreach (self::ids() as $id) {
            \ReviewX\Cache\Purger::post($id);
        }
    }
}
