<?php

namespace ReviewX\Qa;

\defined('ABSPATH') || exit;
use ReviewX\Utilities\Helper;
use ReviewX\Utilities\StorefrontAssets;
/**
 * The shared storefront stylesheet plus one small script of its own. The review widget's scripts
 * (Alpine) are not needed for questions and are not loaded for them.
 */
final class Assets
{
    public const SCRIPT = 'reviewx-questions';
    private static bool $ensured = \false;
    /**
     * Whether this page is going to show questions. Decides if the styles go into <head>; a section
     * printed somewhere unexpected still gets them, at the bottom of the page.
     */
    public static function predicted() : bool
    {
        if (!\ReviewX\Qa\Settings::active() || !\is_singular()) {
            return \false;
        }
        $post = \get_post(\get_queried_object_id());
        if (!$post) {
            return \false;
        }
        return \ReviewX\Qa\Scope::open($post->ID) && \ReviewX\Qa\Settings::placement($post->post_type) !== 'manual' || \strpos($post->post_content, '[rvx-question') !== \false || \strpos($post->post_content, '<!-- wp:reviewx/questions') !== \false;
    }
    public static function ensure() : void
    {
        if (self::$ensured || \is_admin()) {
            return;
        }
        self::$ensured = \true;
        foreach (StorefrontAssets::STYLES as $handle) {
            if (\wp_style_is($handle, 'registered')) {
                \wp_enqueue_style($handle);
            }
        }
        $file = 'resources/js/reviewx-questions.js';
        \wp_enqueue_script(self::SCRIPT, REVIEWX_URL . $file, [], (string) @\filemtime(REVIEWX_DIR_PATH . $file), \true);
        \wp_add_inline_script(self::SCRIPT, self::config(), 'before');
        // Customizer colours for a page whose <head> was printed without them.
        \do_action('reviewx_storefront_assets_ensured');
    }
    /** @param bool $preview a preview in wp-admin: the script sends nothing */
    public static function config(bool $preview = \false) : string
    {
        return 'window.rvxQuestions = ' . \wp_json_encode(['api' => Helper::getRestAPIurl() . '/api/v1/storefront/questions', 'ajax' => \admin_url('admin-ajax.php'), 'preview' => $preview ? \__('This is a preview. Nothing is sent.', 'reviewx') : '', 'text' => self::strings()], \JSON_HEX_TAG | \JSON_HEX_AMP) . ';';
    }
    private static function strings() : array
    {
        return ['error' => \__('Something went wrong. Please try again.', 'reviewx'), 'captcha' => \__('That answer is not right. Please try again.', 'reviewx'), 'recaptcha' => \__('Please complete the reCAPTCHA.', 'reviewx'), 'consent' => \__('Please accept the terms first.', 'reviewx'), 'name' => \__('Please enter your name.', 'reviewx'), 'email' => \__('Please enter a valid email address.', 'reviewx'), 'question' => \__('Please write at least 10 characters.', 'reviewx'), 'reply' => \__('Please write your reply.', 'reviewx'), 'cannot_answer' => \__('Only customers who bought this product can answer.', 'reviewx')];
    }
}
