<?php

namespace ReviewX\Qa;

\defined('ABSPATH') || exit;
/** Puts the section on the page by itself: a product tab, or under the content of other post types. */
final class Placement
{
    /** After shortcodes (11) and the parked blocks (21), so nothing rewrites the markup. */
    private const CONTENT_PRIORITY = 25;
    public static function boot() : void
    {
        \add_filter('woocommerce_product_tabs', [self::class, 'tab'], 40);
        \add_filter('the_content', [self::class, 'afterContent'], self::CONTENT_PRIORITY);
    }
    /** @param array $tabs */
    public static function tab($tabs)
    {
        global $product;
        $postId = \is_object($product) && \method_exists($product, 'get_id') ? (int) $product->get_id() : (int) \get_the_ID();
        if (!\is_array($tabs) || !self::shows($postId, 'tab')) {
            return $tabs;
        }
        $count = \ReviewX\Qa\Snapshots::count($postId);
        $tabs['rvx_questions'] = [
            'title' => \ReviewX\Qa\Settings::title() . ($count ? ' (' . \number_format_i18n($count) . ')' : ''),
            'priority' => 35,
            // right after Reviews
            'callback' => static function () use($postId) : void {
                // Escaped in the templates (Twig), see Qa\View.
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                echo \ReviewX\Qa\View::section(['post_id' => $postId]);
            },
        ];
        return $tabs;
    }
    /** @param string $content */
    public static function afterContent($content)
    {
        // Only the content of the page itself: not excerpts, feeds, widgets or posts listed inside it.
        if (!\is_singular() || !\in_the_loop() || !\is_main_query() || \is_feed() || \doing_filter('get_the_excerpt') || (int) \get_the_ID() !== (int) \get_queried_object_id() || !self::shows((int) \get_the_ID(), 'after_content')) {
            return $content;
        }
        $post = \get_post();
        if ($post && (\has_shortcode($post->post_content, 'rvx-questions') || \has_block('reviewx/questions', $post))) {
            return $content;
            // the owner placed it by hand
        }
        return $content . \ReviewX\Qa\View::section(['post_id' => (int) \get_the_ID()]);
    }
    private static function shows(int $postId, string $placement) : bool
    {
        return \ReviewX\Qa\Scope::open($postId) && \ReviewX\Qa\Settings::placement((string) \get_post_type($postId)) === $placement;
    }
}
