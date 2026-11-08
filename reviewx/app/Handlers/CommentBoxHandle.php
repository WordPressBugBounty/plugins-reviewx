<?php

namespace ReviewX\Handlers;

use ReviewX\Form\StorefrontConfig;
use ReviewX\Form\ReviewFormHelper;
use ReviewX\Utilities\StorefrontAssets;
use ReviewX\WPDrill\Facades\View;
/**
 * Renders the ReviewX reviews tab in place of the theme's comments template on
 * enabled post types (see Form\ReviewForm::comments_template_init).
 */
class CommentBoxHandle
{
    public function __invoke() : void
    {
        StorefrontAssets::ensure();
        $postId = (int) \get_the_ID();
        $rawPostType = \get_post_type();
        $postType = \is_string($rawPostType) ? \strtolower($rawPostType) : 'product';
        $requestUri = isset($_SERVER['REQUEST_URI']) ? \sanitize_text_field(\wp_unslash($_SERVER['REQUEST_URI'])) : '';
        $config = StorefrontConfig::build(['mode' => 'widget', 'product' => ['id' => $postId, 'postType' => $postType, 'postTitle' => \wp_strip_all_tags(\get_the_title($postId))]]);
        View::output('storefront/widget/index', [
            'config' => $config,
            // An Elementor widget's "Light / dark mode" (ColorMode::scope()).
            'color_mode' => \ReviewX\Appearance\ColorMode::scopedTheme(),
            'eligibility' => StorefrontConfig::eligibility($postId),
            'login_url' => \wp_login_url(\esc_url_raw(\add_query_arg([], $requestUri))),
            'register_url' => \wp_registration_url(),
            'registration_enabled' => (bool) \get_option('users_can_register'),
        ]);
    }
    /** @deprecated kept for third-party callers; use StorefrontConfig::build(). */
    public function setRvxAttributes() : array
    {
        return StorefrontConfig::build(['mode' => 'widget', 'product' => ['id' => (int) \get_the_ID(), 'postType' => (string) \get_post_type()]]);
    }
}
