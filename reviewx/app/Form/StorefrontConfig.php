<?php

namespace ReviewX\Form;

\defined('ABSPATH') || exit;
use ReviewX\Services\StorefrontSubmissionGuard;
use ReviewX\Utilities\Helper;
/**
 * Builds the JSON configuration every storefront root hands to Alpine through
 * `data-rvx-config` (see resources/js/reviewx-storefront.js for the shape).
 * All surfaces — product tab, shortcodes, blocks, widgets, My Account — go
 * through here so they agree on user info, labels, eligibility and strings.
 */
class StorefrontConfig
{
    /**
     * @param array $overrides keys: mode, product, show, params, ids, forceFilters
     */
    public static function build(array $overrides = []) : array
    {
        $mode = $overrides['mode'] ?? 'widget';
        $product = $overrides['product'] ?? null;
        $postId = (int) ($product['id'] ?? 0);
        $user = Helper::getWpCurrentUser();
        $formHelper = new \ReviewX\Form\ReviewFormHelper();
        $labels = \json_decode($formHelper->builderCustomizedFormTextsData(), \true);
        $eligibility = null;
        if ($postId > 0 && \in_array($mode, ['widget', 'product'], \true)) {
            $eligibility = (new StorefrontSubmissionGuard())->eligibility($postId);
        }
        $product = $product ?: ['id' => null, 'postType' => 'product', 'postTitle' => ''];
        // JSON → Alpine x-text: titles must be plain text, not the entity-encoded
        // form get_the_title()/wptexturize produce ("Shirt &#8211; Cream").
        $product['postTitle'] = \ReviewX\Sync\Text::plain($product['postTitle'] ?? '');
        $config = [
            'mode' => $mode,
            'product' => $product,
            'userInfo' => ['isLoggedIn' => \is_user_logged_in(), 'id' => $user ? (int) $user->ID : 0, 'name' => $user && $user->display_name ? $user->display_name : '', 'email' => $user && $user->user_email ? $user->user_email : ''],
            'domain' => ['baseRestUrl' => Helper::getRestAPIurl(), 'ajaxUrl' => \admin_url('admin-ajax.php')],
            // No nonce in the markup: this HTML may sit in a page cache for days (some
            // caches also cache logged-in users) and a stale nonce makes every REST
            // call fail with rest_cookie_invalid_nonce. Members fetch a fresh one at
            // runtime (core admin-ajax `rest-nonce`) and refresh it on 403.
            'cacheVersion' => \ReviewX\Cache\Store::version(\ReviewX\Cache\Store::STOREFRONT) . '.' . \ReviewX\Cache\Store::version(\ReviewX\Cache\Store::SITEWIDE),
            'formLevelData' => \is_array($labels) ? $labels : [],
            'canReview' => $eligibility ? (bool) $eligibility['can_review'] : $mode === 'my-account',
            'show' => $overrides['show'] ?? [],
            'params' => $overrides['params'] ?? [],
            'ids' => \array_values($overrides['ids'] ?? []),
            'forceFilters' => !empty($overrides['forceFilters']),
            'i18n' => self::strings(),
        ];
        return \apply_filters('reviewx_storefront_config', $config, $overrides);
    }
    public static function eligibility(int $postId) : array
    {
        // The Shortcodes preview shows the form as a shopper who may review sees it.
        if (\ReviewX\Handlers\ShortcodePreviewHandler::active()) {
            return ['can_review' => \true, 'reason' => null];
        }
        return (new StorefrontSubmissionGuard())->eligibility($postId);
    }
    /** Strings the JavaScript needs at runtime (everything else is in Twig). */
    public static function strings() : array
    {
        return [
            'anonymous' => \__('Anonymous', 'reviewx'),
            'shopper' => \__('Shopper', 'reviewx'),
            'login_to_vote' => \__('Please log in to rate reviews.', 'reviewx'),
            'generic_error' => \__('Something went wrong. Please try again.', 'reviewx'),
            'copied' => \__('Link copied to clipboard.', 'reviewx'),
            'copy_failed' => \__('Could not copy the link.', 'reviewx'),
            'submit_failed' => \__('Your review could not be submitted. Please try again.', 'reviewx'),
            /* translators: %d: number of files a shopper may attach. */
            'too_many_files' => \__('You can attach up to %d files.', 'reviewx'),
            'file_type' => \__('That file type is not accepted.', 'reviewx'),
            /* translators: %d: maximum size of one file, in MB. */
            'file_too_big' => \__('Each file must be under %d MB.', 'reviewx'),
            'upload_photo_video' => \__('Add photos or videos', 'reviewx'),
            'upload_video' => \__('Add videos', 'reviewx'),
            'upload_photo' => \__('Add photos', 'reviewx'),
            'sort' => \__('Sort', 'reviewx'),
            'sort_newest' => \__('Newest first', 'reviewx'),
            'sort_oldest' => \__('Oldest first', 'reviewx'),
            'sort_highest' => \__('Highest rated', 'reviewx'),
            'sort_lowest' => \__('Lowest rated', 'reviewx'),
            'rating_1' => \__('Poor', 'reviewx'),
            'rating_2' => \__('Fair', 'reviewx'),
            'rating_3' => \__('Good', 'reviewx'),
            'rating_4' => \__('Very good', 'reviewx'),
            'rating_5' => \__('Excellent', 'reviewx'),
        ];
    }
}
