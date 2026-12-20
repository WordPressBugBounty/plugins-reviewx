<?php

namespace ReviewX\Qa;

\defined('ABSPATH') || exit;
/** Where questions are shown: the post's own switch first, then its post type. */
final class Scope
{
    /** @var array<int, bool> */
    private static array $open = [];
    /** Whether shoppers see and ask questions on this post. Never for drafts and protected posts. */
    public static function open(int $postId) : bool
    {
        if (!isset(self::$open[$postId])) {
            self::$open[$postId] = self::decide($postId);
        }
        return self::$open[$postId];
    }
    private static function decide(int $postId) : bool
    {
        $post = $postId > 0 ? \get_post($postId) : null;
        if (!$post || !\ReviewX\Qa\Settings::active() || $post->post_status !== 'publish' || $post->post_password !== '' || !\in_array($post->post_type, self::types(), \true)) {
            return \false;
        }
        $switch = \ReviewX\Qa\PostSwitch::get($postId);
        if ($switch !== '') {
            return $switch === 'on';
        }
        // Cart, checkout and account are pages too, but nobody asks questions about them.
        if ($post->post_type === 'page' && \function_exists('wc_get_page_id') && \in_array($postId, \array_map('wc_get_page_id', ['cart', 'checkout', 'myaccount']), \true)) {
            return \false;
        }
        return \ReviewX\Qa\Settings::typeEnabled($post->post_type);
    }
    /** Every post type visitors can open. */
    public static function types() : array
    {
        return \array_values(\array_diff(\get_post_types(['public' => \true]), ['attachment']));
    }
    /** @return array<string, string> post type => its name, products first */
    public static function labels() : array
    {
        $labels = [];
        foreach (self::types() as $type) {
            $object = \get_post_type_object($type);
            $labels[$type] = $object ? (string) $object->labels->singular_name : $type;
        }
        return isset($labels['product']) ? ['product' => $labels['product']] + $labels : $labels;
    }
    public static function reset() : void
    {
        self::$open = [];
    }
}
