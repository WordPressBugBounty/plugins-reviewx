<?php

namespace ReviewX\Widgets\Blocks;

\defined('ABSPATH') || exit;
class ReviewXBlocks
{
    public function register() : void
    {
        if (!\function_exists('ReviewX\\register_block_type')) {
            return;
        }
        // Register ReviewX Review List Block
        register_block_type('reviewx/review-list', ['title' => \__('ReviewX Review List', 'reviewx'), 'description' => \__('Display product or post review lists with customizable controls.', 'reviewx'), 'category' => 'widgets', 'icon' => 'star-filled', 'keywords' => ['reviewx', 'reviews', 'ratings', 'list'], 'attributes' => ['title' => ['type' => 'string', 'default' => ''], 'productId' => ['type' => 'string', 'default' => ''], 'postId' => ['type' => 'string', 'default' => ''], 'postType' => ['type' => 'string', 'default' => ''], 'filter' => ['type' => 'string', 'default' => 'on'], 'sortBy' => ['type' => 'string', 'default' => 'on'], 'rating' => ['type' => 'string', 'default' => 'on'], 'attachment' => ['type' => 'string', 'default' => 'on'], 'perPage' => ['type' => 'number', 'default' => 10]], 'render_callback' => [$this, 'renderReviewListBlock']]);
        // Register ReviewX Review Form & List Block
        register_block_type('reviewx/review-form', ['title' => \__('ReviewX Review Form & List', 'reviewx'), 'description' => \__('Display complete review form, criteria graph, and review list.', 'reviewx'), 'category' => 'widgets', 'icon' => 'edit', 'keywords' => ['reviewx', 'reviews', 'form', 'graph'], 'attributes' => ['title' => ['type' => 'string', 'default' => ''], 'productId' => ['type' => 'string', 'default' => ''], 'postId' => ['type' => 'string', 'default' => ''], 'graph' => ['type' => 'string', 'default' => 'on'], 'filter' => ['type' => 'string', 'default' => 'on'], 'list' => ['type' => 'string', 'default' => 'on'], 'form' => ['type' => 'string', 'default' => 'on'], 'sortBy' => ['type' => 'string', 'default' => 'on'], 'rating' => ['type' => 'string', 'default' => 'on'], 'attachment' => ['type' => 'string', 'default' => 'on'], 'perPage' => ['type' => 'number', 'default' => 10]], 'render_callback' => [$this, 'renderReviewFormBlock']]);
        // Register ReviewX Criteria Graph Block
        register_block_type('reviewx/criteria-graph', ['title' => \__('ReviewX Criteria Graph', 'reviewx'), 'description' => \__('Display criteria rating breakdown graph.', 'reviewx'), 'category' => 'widgets', 'icon' => 'chart-bar', 'keywords' => ['reviewx', 'graph', 'criteria', 'ratings'], 'attributes' => ['title' => ['type' => 'string', 'default' => ''], 'productId' => ['type' => 'string', 'default' => ''], 'postId' => ['type' => 'string', 'default' => '']], 'render_callback' => [$this, 'renderCriteriaGraphBlock']]);
        // Register ReviewX Review Summary Block
        register_block_type('reviewx/summary', ['title' => \__('ReviewX Rating Summary', 'reviewx'), 'description' => \__('Display overall rating score and summary breakdown.', 'reviewx'), 'category' => 'widgets', 'icon' => 'dashboard', 'keywords' => ['reviewx', 'summary', 'ratings', 'score'], 'attributes' => ['title' => ['type' => 'string', 'default' => ''], 'productId' => ['type' => 'string', 'default' => ''], 'postId' => ['type' => 'string', 'default' => '']], 'render_callback' => [$this, 'renderSummaryBlock']]);
        // Register ReviewX Review Stats Block
        register_block_type('reviewx/stats', ['title' => \__('ReviewX Review Statistics', 'reviewx'), 'description' => \__('Display detailed star rating breakdown statistics.', 'reviewx'), 'category' => 'widgets', 'icon' => 'chart-pie', 'keywords' => ['reviewx', 'stats', 'ratings', 'distribution'], 'attributes' => ['title' => ['type' => 'string', 'default' => ''], 'productId' => ['type' => 'string', 'default' => ''], 'postId' => ['type' => 'string', 'default' => '']], 'render_callback' => [$this, 'renderStatsBlock']]);
        // Register ReviewX Star Count Block
        register_block_type('reviewx/star-count', ['title' => \__('ReviewX Star Rating Count', 'reviewx'), 'description' => \__('Display compact star rating and review count badge.', 'reviewx'), 'category' => 'widgets', 'icon' => 'star-half', 'keywords' => ['reviewx', 'star', 'count', 'badge'], 'attributes' => ['title' => ['type' => 'string', 'default' => ''], 'productId' => ['type' => 'string', 'default' => ''], 'postId' => ['type' => 'string', 'default' => '']], 'render_callback' => [$this, 'renderStarCountBlock']]);
        // Register ReviewX Google Reviews Block
        register_block_type('reviewx/google-reviews', ['title' => \__('ReviewX Google Reviews', 'reviewx'), 'description' => \__('Display Google Place reviews in a grid layout.', 'reviewx'), 'category' => 'widgets', 'icon' => 'google', 'keywords' => ['reviewx', 'google', 'reviews', 'place'], 'attributes' => ['title' => ['type' => 'string', 'default' => ''], 'id' => ['type' => 'string', 'default' => ''], 'limit' => ['type' => 'number', 'default' => 3], 'truncate' => ['type' => 'number', 'default' => 300], 'loadmore' => ['type' => 'string', 'default' => 'true'], 'cache' => ['type' => 'number', 'default' => 86400]], 'render_callback' => [$this, 'renderGoogleReviewsBlock']]);
        // Register ReviewX Selected Reviews with IDs Block
        register_block_type('reviewx/reviews-with-ids', ['title' => \__('ReviewX Selected Reviews', 'reviewx'), 'description' => \__('Display specific selected reviews by ID.', 'reviewx'), 'category' => 'widgets', 'icon' => 'format-status', 'keywords' => ['reviewx', 'selected', 'reviews', 'ids'], 'attributes' => ['title' => ['type' => 'string', 'default' => ''], 'reviewIds' => ['type' => 'string', 'default' => '']], 'render_callback' => [$this, 'renderReviewsWithIdsBlock']]);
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
        $shortcode .= ' filter="' . \esc_attr($attributes['filter'] ?? 'on') . '"';
        $shortcode .= ' sort_by="' . \esc_attr($attributes['sortBy'] ?? 'on') . '"';
        $shortcode .= ' rating="' . \esc_attr($attributes['rating'] ?? 'on') . '"';
        $shortcode .= ' attachment="' . \esc_attr($attributes['attachment'] ?? 'on') . '"';
        $shortcode .= ' per_page="' . \absint($attributes['perPage'] ?? 10) . '"]';
        return do_shortcode($shortcode);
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
        return do_shortcode($shortcode);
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
        $shortcode .= ']';
        return do_shortcode($shortcode);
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
        return do_shortcode($shortcode);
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
        $shortcode .= ']';
        return do_shortcode($shortcode);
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
        $shortcode .= ']';
        return do_shortcode($shortcode);
    }
    public function renderGoogleReviewsBlock(array $attributes) : string
    {
        $title = !empty($attributes['title']) ? \esc_attr($attributes['title']) : 'false';
        $placeId = !empty($attributes['id']) ? \esc_attr($attributes['id']) : '';
        $limit = \absint($attributes['limit'] ?? 3);
        $truncate = \absint($attributes['truncate'] ?? 300);
        $loadmore = \esc_attr($attributes['loadmore'] ?? 'true');
        $cache = \absint($attributes['cache'] ?? 86400);
        return do_shortcode(\sprintf('[rvx-google-review title="%s"%s limit="%d" truncate="%d" loadmore="%s" cache="%d"]', $title, $placeId ? ' id="' . $placeId . '"' : '', $limit, $truncate, $loadmore, $cache));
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
        $shortcode .= ']';
        return do_shortcode($shortcode);
    }
}
