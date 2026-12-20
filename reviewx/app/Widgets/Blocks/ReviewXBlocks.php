<?php

namespace ReviewX\Widgets\Blocks;

\defined('ABSPATH') || exit;
use ReviewX\Appearance\ColorMode;
class ReviewXBlocks
{
    /**
     * Rendered block HTML parked until the content filters have run, keyed by placeholder.
     *
     * Dynamic blocks render inside `the_content` at priority 9, before wptexturize
     * and wpautop (10). wptexturize splits on `<[^>]*>`, so any Alpine expression
     * holding a `>` (`x-if="total > 0"`) ends the "tag" early and the rest of the
     * markup is texturised: `&&` → `&#038;&#038;`, quotes → curly quotes, `<p>`
     * wrappers. Shortcodes are safe (they run at 11); blocks are not, so a block
     * returns a placeholder and the real markup is swapped in after those filters.
     */
    private static array $parked = [];
    public const RESTORE_PRIORITY = 21;
    // after wptexturize/wpautop (10), do_shortcode (11), convert_smilies (20)
    public function register() : void
    {
        if (!\function_exists('register_block_type')) {
            return;
        }
        foreach (['the_content', 'widget_block_content'] as $filter) {
            \add_filter($filter, [self::class, 'restore'], self::RESTORE_PRIORITY);
        }
        // Editor-side registration (inserter entry, inspector, server-rendered preview).
        // Without it the blocks exist for the renderer only and never show in the inserter.
        \wp_register_script('reviewx-blocks', REVIEWX_URL . 'resources/js/reviewx-blocks.js', ['wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-i18n', 'wp-server-side-render'], REVIEWX_VERSION, \true);
        \add_action('enqueue_block_editor_assets', static function () {
            \wp_enqueue_script('reviewx-blocks');
        });
        // The server-rendered preview is the real storefront markup: it needs the
        // storefront stylesheet and runtime (Alpine picks up injected DOM on its own).
        // enqueue_block_assets also reaches iframed editors.
        \add_action('enqueue_block_assets', static function () {
            if (!\is_admin()) {
                return;
            }
            $ver = static fn(string $file) => \file_exists(REVIEWX_DIR_PATH . $file) ? (string) \filemtime(REVIEWX_DIR_PATH . $file) : REVIEWX_VERSION;
            \wp_enqueue_style('reviewx-store-front-font-css', REVIEWX_URL . 'resources/assets/font.css', [], $ver('resources/assets/font.css'));
            \wp_enqueue_style('reviewx-store-front-css', REVIEWX_URL . 'resources/assets/widget.css', [], $ver('resources/assets/widget.css'));
            \wp_enqueue_script('reviewx-helper', REVIEWX_URL . 'resources/js/helper.js', [], $ver('resources/js/helper.js'), \true);
            \wp_enqueue_script('reviewx-storefront', REVIEWX_URL . 'resources/js/reviewx-storefront.js', ['reviewx-helper'], $ver('resources/js/reviewx-storefront.js'), \true);
            \wp_enqueue_script('alpine-js', REVIEWX_URL . 'resources/js/alpine.js', ['reviewx-storefront'], $ver('resources/js/alpine.js'), \true);
            // Light / dark detection for the server-rendered previews (it marks injected roots too).
            \wp_add_inline_script('reviewx-storefront', ColorMode::script());
        });
        // Register ReviewX Review List Block
        \register_block_type('reviewx/review-list', ['title' => \__('ReviewX Review List', 'reviewx'), 'description' => \__('Display product or post review lists with customizable controls.', 'reviewx'), 'category' => 'widgets', 'icon' => 'star-filled', 'keywords' => ['reviewx', 'reviews', 'ratings', 'list'], 'attributes' => ['title' => ['type' => 'string', 'default' => ''], 'productId' => ['type' => 'string', 'default' => ''], 'postId' => ['type' => 'string', 'default' => ''], 'postType' => ['type' => 'string', 'default' => ''], 'graph' => ['type' => 'string', 'default' => 'on'], 'list' => ['type' => 'string', 'default' => 'on'], 'product' => ['type' => 'string', 'default' => 'on'], 'filter' => ['type' => 'string', 'default' => 'on'], 'sortBy' => ['type' => 'string', 'default' => 'on'], 'rating' => ['type' => 'string', 'default' => 'on'], 'attachment' => ['type' => 'string', 'default' => 'on'], 'perPage' => ['type' => 'number', 'default' => 10], 'theme' => ['type' => 'string', 'default' => '']], 'render_callback' => [$this, 'renderReviewListBlock']]);
        // Register ReviewX Review Form & List Block
        \register_block_type('reviewx/review-form', ['title' => \__('ReviewX Review Form & List', 'reviewx'), 'description' => \__('Display complete review form, criteria graph, and review list.', 'reviewx'), 'category' => 'widgets', 'icon' => 'edit', 'keywords' => ['reviewx', 'reviews', 'form', 'graph'], 'attributes' => ['title' => ['type' => 'string', 'default' => ''], 'productId' => ['type' => 'string', 'default' => ''], 'postId' => ['type' => 'string', 'default' => ''], 'graph' => ['type' => 'string', 'default' => 'on'], 'filter' => ['type' => 'string', 'default' => 'on'], 'list' => ['type' => 'string', 'default' => 'on'], 'form' => ['type' => 'string', 'default' => 'on'], 'sortBy' => ['type' => 'string', 'default' => 'on'], 'rating' => ['type' => 'string', 'default' => 'on'], 'attachment' => ['type' => 'string', 'default' => 'on'], 'perPage' => ['type' => 'number', 'default' => 10], 'theme' => ['type' => 'string', 'default' => '']], 'render_callback' => [$this, 'renderReviewFormBlock']]);
        // Register ReviewX Criteria Graph Block
        \register_block_type('reviewx/criteria-graph', ['title' => \__('ReviewX Criteria Graph', 'reviewx'), 'description' => \__('Display criteria rating breakdown graph.', 'reviewx'), 'category' => 'widgets', 'icon' => 'chart-bar', 'keywords' => ['reviewx', 'graph', 'criteria', 'ratings'], 'attributes' => [
            'title' => ['type' => 'string', 'default' => ''],
            'productId' => ['type' => 'string', 'default' => ''],
            'postId' => ['type' => 'string', 'default' => ''],
            'postType' => ['type' => 'string', 'default' => ''],
            // 'all' or a post type → site-wide
            'theme' => ['type' => 'string', 'default' => ''],
        ], 'render_callback' => [$this, 'renderCriteriaGraphBlock']]);
        // Register ReviewX Review Summary Block
        \register_block_type('reviewx/summary', ['title' => \__('ReviewX Rating Summary', 'reviewx'), 'description' => \__('Display overall rating score and summary breakdown.', 'reviewx'), 'category' => 'widgets', 'icon' => 'dashboard', 'keywords' => ['reviewx', 'summary', 'ratings', 'score'], 'attributes' => ['title' => ['type' => 'string', 'default' => ''], 'productId' => ['type' => 'string', 'default' => ''], 'postId' => ['type' => 'string', 'default' => ''], 'theme' => ['type' => 'string', 'default' => '']], 'render_callback' => [$this, 'renderSummaryBlock']]);
        // Register ReviewX Review Stats Block
        \register_block_type('reviewx/stats', ['title' => \__('ReviewX Review Statistics', 'reviewx'), 'description' => \__('Display detailed star rating breakdown statistics.', 'reviewx'), 'category' => 'widgets', 'icon' => 'chart-pie', 'keywords' => ['reviewx', 'stats', 'ratings', 'distribution'], 'attributes' => [
            'title' => ['type' => 'string', 'default' => ''],
            'productId' => ['type' => 'string', 'default' => ''],
            'postId' => ['type' => 'string', 'default' => ''],
            'postType' => ['type' => 'string', 'default' => ''],
            // 'all' or a post type → site-wide
            'theme' => ['type' => 'string', 'default' => ''],
        ], 'render_callback' => [$this, 'renderStatsBlock']]);
        // Register ReviewX Star Count Block
        \register_block_type('reviewx/star-count', ['title' => \__('ReviewX Star Rating Count', 'reviewx'), 'description' => \__('Display compact star rating and review count badge.', 'reviewx'), 'category' => 'widgets', 'icon' => 'star-half', 'keywords' => ['reviewx', 'star', 'count', 'badge'], 'attributes' => [
            'title' => ['type' => 'string', 'default' => ''],
            'productId' => ['type' => 'string', 'default' => ''],
            'postId' => ['type' => 'string', 'default' => ''],
            'postType' => ['type' => 'string', 'default' => ''],
            // 'all' or a post type → site-wide
            'theme' => ['type' => 'string', 'default' => ''],
        ], 'render_callback' => [$this, 'renderStarCountBlock']]);
        // Register ReviewX Google Reviews Block
        \register_block_type('reviewx/google-reviews', ['title' => \__('ReviewX Google Reviews', 'reviewx'), 'description' => \__('Display Google Place reviews in a grid layout.', 'reviewx'), 'category' => 'widgets', 'icon' => 'google', 'keywords' => ['reviewx', 'google', 'reviews', 'place'], 'attributes' => ['title' => ['type' => 'string', 'default' => ''], 'id' => ['type' => 'string', 'default' => ''], 'limit' => ['type' => 'number', 'default' => 3], 'truncate' => ['type' => 'number', 'default' => 300], 'loadmore' => ['type' => 'string', 'default' => 'true'], 'cache' => ['type' => 'number', 'default' => 86400], 'theme' => ['type' => 'string', 'default' => '']], 'render_callback' => [$this, 'renderGoogleReviewsBlock']]);
        // Register ReviewX Selected Reviews with IDs Block
        \register_block_type('reviewx/reviews-with-ids', ['title' => \__('ReviewX Selected Reviews', 'reviewx'), 'description' => \__('Display specific selected reviews by ID.', 'reviewx'), 'category' => 'widgets', 'icon' => 'format-status', 'keywords' => ['reviewx', 'selected', 'reviews', 'ids'], 'attributes' => ['title' => ['type' => 'string', 'default' => ''], 'reviewIds' => ['type' => 'string', 'default' => ''], 'product' => ['type' => 'string', 'default' => 'on'], 'theme' => ['type' => 'string', 'default' => '']], 'render_callback' => [$this, 'renderReviewsWithIdsBlock']]);
        // Questions & answers of one post
        \register_block_type('reviewx/questions', ['title' => \__('ReviewX Questions', 'reviewx'), 'description' => \__('Questions and answers with an ask form.', 'reviewx'), 'category' => 'widgets', 'icon' => 'format-chat', 'keywords' => ['reviewx', 'questions', 'answers', 'faq'], 'attributes' => [
            'title' => ['type' => 'string', 'default' => ''],
            'postId' => ['type' => 'string', 'default' => ''],
            'form' => ['type' => 'string', 'default' => 'on'],
            'sort' => ['type' => 'string', 'default' => ''],
            'perPage' => ['type' => 'number', 'default' => 0],
            // 0 = the number in the settings
            'theme' => ['type' => 'string', 'default' => ''],
        ], 'render_callback' => [$this, 'renderQuestionsBlock']]);
    }
    public function renderQuestionsBlock(array $attributes) : string
    {
        return self::park((new \ReviewX\Shortcodes\Questions\QuestionsShortcode())->render(['title' => (string) ($attributes['title'] ?? ''), 'post_id' => (string) ($attributes['postId'] ?? ''), 'form' => (string) ($attributes['form'] ?? 'on'), 'sort' => (string) ($attributes['sort'] ?? ''), 'per_page' => (string) ($attributes['perPage'] ?? 0), 'theme' => (string) ($attributes['theme'] ?? '')]));
    }
    public function renderReviewListBlock(array $attributes) : string
    {
        $shortcode = '[rvx-review-list';
        if (!empty($attributes['title'])) {
            $shortcode .= ' title="' . \esc_attr($attributes['title']) . '"';
        }
        if (!empty($attributes['productId'])) {
            $shortcode .= ' product_id="' . \esc_attr($attributes['productId']) . '"';
        } elseif (!empty($attributes['postId'])) {
            $shortcode .= ' post_id="' . \esc_attr($attributes['postId']) . '"';
        } elseif (!empty($attributes['postType'])) {
            $shortcode .= ' post_type="' . \esc_attr($attributes['postType']) . '"';
        }
        $shortcode .= ' graph="' . \esc_attr($attributes['graph'] ?? 'on') . '"';
        $shortcode .= ' list="' . \esc_attr($attributes['list'] ?? 'on') . '"';
        $shortcode .= ' product="' . \esc_attr($attributes['product'] ?? 'on') . '"';
        $shortcode .= ' filter="' . \esc_attr($attributes['filter'] ?? 'on') . '"';
        $shortcode .= ' sort_by="' . \esc_attr($attributes['sortBy'] ?? 'on') . '"';
        $shortcode .= ' rating="' . \esc_attr($attributes['rating'] ?? 'on') . '"';
        $shortcode .= ' attachment="' . \esc_attr($attributes['attachment'] ?? 'on') . '"';
        $shortcode .= ' per_page="' . \absint($attributes['perPage'] ?? 10) . '"]';
        return self::park(\do_shortcode(ColorMode::withTheme($shortcode, $attributes['theme'] ?? '')));
    }
    public function renderReviewFormBlock(array $attributes) : string
    {
        $shortcode = '[rvx-review-form';
        if (!empty($attributes['title'])) {
            $shortcode .= ' title="' . \esc_attr($attributes['title']) . '"';
        }
        if (!empty($attributes['productId'])) {
            $shortcode .= ' product_id="' . \esc_attr($attributes['productId']) . '"';
        } elseif (!empty($attributes['postId'])) {
            $shortcode .= ' post_id="' . \esc_attr($attributes['postId']) . '"';
        }
        $shortcode .= ' graph="' . \esc_attr($attributes['graph'] ?? 'on') . '"';
        $shortcode .= ' filter="' . \esc_attr($attributes['filter'] ?? 'on') . '"';
        $shortcode .= ' list="' . \esc_attr($attributes['list'] ?? 'on') . '"';
        $shortcode .= ' form="' . \esc_attr($attributes['form'] ?? 'on') . '"';
        $shortcode .= ' sort_by="' . \esc_attr($attributes['sortBy'] ?? 'on') . '"';
        $shortcode .= ' rating="' . \esc_attr($attributes['rating'] ?? 'on') . '"';
        $shortcode .= ' attachment="' . \esc_attr($attributes['attachment'] ?? 'on') . '"';
        $shortcode .= ' per_page="' . \absint($attributes['perPage'] ?? 10) . '"]';
        return self::park(\do_shortcode(ColorMode::withTheme($shortcode, $attributes['theme'] ?? '')));
    }
    public function renderCriteriaGraphBlock(array $attributes) : string
    {
        $shortcode = '[rvx-criteria-graph';
        if (!empty($attributes['title'])) {
            $shortcode .= ' title="' . \esc_attr($attributes['title']) . '"';
        }
        if (!empty($attributes['productId'])) {
            $shortcode .= ' product_id="' . \esc_attr($attributes['productId']) . '"';
        } elseif (!empty($attributes['postId'])) {
            $shortcode .= ' post_id="' . \esc_attr($attributes['postId']) . '"';
        }
        if (empty($attributes['productId']) && empty($attributes['postId']) && !empty($attributes['postType'])) {
            $shortcode .= ' post_type="' . \esc_attr($attributes['postType']) . '"';
        }
        $shortcode .= ']';
        return self::park(\do_shortcode(ColorMode::withTheme($shortcode, $attributes['theme'] ?? '')));
    }
    public function renderSummaryBlock(array $attributes) : string
    {
        $shortcode = '[rvx-summary';
        if (!empty($attributes['title'])) {
            $shortcode .= ' title="' . \esc_attr($attributes['title']) . '"';
        }
        if (!empty($attributes['productId'])) {
            $shortcode .= ' product_id="' . \esc_attr($attributes['productId']) . '"';
        } elseif (!empty($attributes['postId'])) {
            $shortcode .= ' post_id="' . \esc_attr($attributes['postId']) . '"';
        }
        $shortcode .= ']';
        return self::park(\do_shortcode(ColorMode::withTheme($shortcode, $attributes['theme'] ?? '')));
    }
    public function renderStatsBlock(array $attributes) : string
    {
        $shortcode = '[rvx-stats';
        if (!empty($attributes['title'])) {
            $shortcode .= ' title="' . \esc_attr($attributes['title']) . '"';
        }
        if (!empty($attributes['productId'])) {
            $shortcode .= ' product_id="' . \esc_attr($attributes['productId']) . '"';
        } elseif (!empty($attributes['postId'])) {
            $shortcode .= ' post_id="' . \esc_attr($attributes['postId']) . '"';
        }
        if (empty($attributes['productId']) && empty($attributes['postId']) && !empty($attributes['postType'])) {
            $shortcode .= ' post_type="' . \esc_attr($attributes['postType']) . '"';
        }
        $shortcode .= ']';
        return self::park(\do_shortcode(ColorMode::withTheme($shortcode, $attributes['theme'] ?? '')));
    }
    public function renderStarCountBlock(array $attributes) : string
    {
        $shortcode = '[rvx-star-count';
        if (!empty($attributes['title'])) {
            $shortcode .= ' title="' . \esc_attr($attributes['title']) . '"';
        }
        if (!empty($attributes['productId'])) {
            $shortcode .= ' product_id="' . \esc_attr($attributes['productId']) . '"';
        } elseif (!empty($attributes['postId'])) {
            $shortcode .= ' post_id="' . \esc_attr($attributes['postId']) . '"';
        }
        if (empty($attributes['productId']) && empty($attributes['postId']) && !empty($attributes['postType'])) {
            $shortcode .= ' post_type="' . \esc_attr($attributes['postType']) . '"';
        }
        $shortcode .= ']';
        return self::park(\do_shortcode(ColorMode::withTheme($shortcode, $attributes['theme'] ?? '')));
    }
    public function renderGoogleReviewsBlock(array $attributes) : string
    {
        $title = !empty($attributes['title']) ? \esc_attr($attributes['title']) : 'false';
        $placeId = !empty($attributes['id']) ? \esc_attr($attributes['id']) : '';
        $limit = \absint($attributes['limit'] ?? 3);
        $truncate = \absint($attributes['truncate'] ?? 300);
        $loadmore = \esc_attr($attributes['loadmore'] ?? 'true');
        $cache = \absint($attributes['cache'] ?? 86400);
        return self::park(\do_shortcode(ColorMode::withTheme(\sprintf('[rvx-google-review title="%s"%s limit="%d" truncate="%d" loadmore="%s" cache="%d"]', $title, $placeId ? ' id="' . $placeId . '"' : '', $limit, $truncate, $loadmore, $cache), $attributes['theme'] ?? '')));
    }
    public function renderReviewsWithIdsBlock(array $attributes) : string
    {
        $shortcode = '[rvx-reviews';
        if (!empty($attributes['title'])) {
            $shortcode .= ' title="' . \esc_attr($attributes['title']) . '"';
        }
        if (!empty($attributes['reviewIds'])) {
            $shortcode .= ' review_ids="' . \esc_attr($attributes['reviewIds']) . '"';
        }
        $shortcode .= ' product="' . \esc_attr($attributes['product'] ?? 'on') . '"]';
        return self::park(\do_shortcode(ColorMode::withTheme($shortcode, $attributes['theme'] ?? '')));
    }
    /**
     * Park block output while `the_content` / `widget_block_content` filters run;
     * outside those filters (REST previews, builders) the markup is returned as is.
     */
    private static function park(string $html) : string
    {
        if ($html === '' || !\doing_filter('the_content') && !\doing_filter('widget_block_content')) {
            return $html;
        }
        $key = 'rvx-block-' . \wp_unique_id();
        self::$parked[$key] = $html;
        return '<div data-rvx-block="' . \esc_attr($key) . '"></div>';
    }
    /** @param string $content */
    public static function restore($content)
    {
        if (!self::$parked || !\is_string($content) || \strpos($content, 'data-rvx-block="') === \false) {
            return $content;
        }
        return \preg_replace_callback('/<div data-rvx-block="(rvx-block-[^"]+)"><\\/div>/', static function (array $m) : string {
            if (!isset(self::$parked[$m[1]])) {
                return $m[0];
            }
            $html = self::$parked[$m[1]];
            unset(self::$parked[$m[1]]);
            return $html;
        }, $content);
    }
}
