<?php

namespace ReviewX\Services;

\defined('ABSPATH') || exit;
/**
 * Single source of truth for "may this visitor review this post?".
 *
 * Used twice so the template and the REST endpoint can never disagree:
 *  - {@see eligibility()} decides what the storefront renders (form, login
 *    prompt, "only purchasers" notice, "already reviewed" notice);
 *  - {@see validate()} re-checks the same rules on POST /storefront/reviews,
 *    because the browser-side gate alone is bypassable.
 *
 * Rules read from the SaaS review settings stored locally:
 *  - review_submission_policy.verified_customer  → must have bought THIS product
 *    in an order whose status is enabled under review_eligibility;
 *  - allow_multiple_reviews                       → one review per person per post;
 *  - photo_reviews_allowed / video_reviews_allowed / attachment count;
 *  - allow_review_titles / allow_recommendations  → fields dropped when off.
 * WordPress' own "users must be registered and logged in to comment" option
 * (comment_registration) is honoured as the sign-in requirement.
 */
class StorefrontSubmissionGuard
{
    public const MAX_ATTACHMENTS = 5;
    /** review_eligibility keys → WooCommerce order status slugs (without the wc- prefix). */
    private const ELIGIBILITY_STATUS_MAP = ['pending_payment' => 'pending', 'processing' => 'processing', 'on_hold' => 'on-hold', 'completed_payment' => 'completed', 'cancelled' => 'cancelled', 'refunded' => 'refunded', 'failed' => 'failed', 'draft' => 'checkout-draft'];
    protected \ReviewX\Services\SettingService $settings;
    public function __construct(?\ReviewX\Services\SettingService $settings = null)
    {
        $this->settings = $settings ?: new \ReviewX\Services\SettingService();
    }
    /**
     * What the storefront should render for the current visitor on a post.
     *
     * @return array{
     *   can_review: bool,
     *   reason: string|null,
     *   requires_login: bool,
     *   verified_only: bool,
     *   is_verified: bool,
     *   allow_multiple: bool,
     *   already_reviewed: bool
     * }
     */
    /**
     * Eligibility for a customer who arrived from a review email (Rest\ReviewLinkController):
     * identified by the order's email, not by a login. Same rules as eligibility(); the
     * "verified buyers only" setting is met by the order behind the link.
     *
     * @return array{can_review: bool, reason: string|null}
     */
    public function eligibilityForEmail(int $postId, string $email) : array
    {
        $postType = $postId > 0 ? (string) \get_post_type($postId) : 'product';
        $reviews = $this->reviewSettings($postType);
        $userId = \get_current_user_id();
        $reason = null;
        if ($postId <= 0 || !$this->postTypeEnabled($postType)) {
            $reason = 'post_type_disabled';
        } elseif ((bool) \get_option('comment_registration') && $userId <= 0) {
            $reason = 'login_required';
        } elseif ($this->verifiedOnly($reviews, $postType) && !$this->purchaseVerified($postId, $userId, $userId > 0 ? '' : $email, $reviews)) {
            $reason = 'purchase_required';
        } elseif (empty($reviews['allow_multiple_reviews']) && $this->hasExistingReview($postId, $userId, $email)) {
            $reason = 'already_reviewed';
        }
        return ['can_review' => $reason === null, 'reason' => $reason];
    }
    public function eligibility(int $postId, ?int $userId = null) : array
    {
        $userId = $userId ?? \get_current_user_id();
        $user = $userId > 0 ? \get_user_by('id', $userId) : null;
        $email = $user ? (string) $user->user_email : '';
        $postType = $postId > 0 ? (string) \get_post_type($postId) : 'product';
        $reviews = $this->reviewSettings($postType);
        $requiresLogin = (bool) \get_option('comment_registration');
        $verifiedOnly = $this->verifiedOnly($reviews, $postType);
        $allowMultiple = !empty($reviews['allow_multiple_reviews']);
        $isVerified = $userId > 0 && $postType === 'product' ? $this->purchaseVerified($postId, $userId, $email, $reviews) : \false;
        $alreadyReviewed = ($userId > 0 || $email !== '') && $this->hasExistingReview($postId, $userId, $email);
        $reason = null;
        if ($postId > 0 && !$this->postTypeEnabled($postType)) {
            $reason = 'post_type_disabled';
        } elseif ($requiresLogin && $userId <= 0) {
            $reason = 'login_required';
        } elseif ($verifiedOnly && !$isVerified) {
            $reason = $userId > 0 ? 'purchase_required' : 'login_required';
        } elseif ($alreadyReviewed && !$allowMultiple) {
            $reason = 'already_reviewed';
        }
        return ['can_review' => $reason === null, 'reason' => $reason, 'requires_login' => $requiresLogin, 'verified_only' => $verifiedOnly, 'is_verified' => $isVerified, 'allow_multiple' => $allowMultiple, 'already_reviewed' => $alreadyReviewed];
    }
    /**
     * Validate a storefront submission. Returns null when it may proceed,
     * otherwise ['code' => …, 'message' => …, 'status' => int].
     *
     * @param \WP_REST_Request $request
     */
    public function validate($request) : ?array
    {
        if ((string) $request->get_param('honeypot') !== '') {
            return $this->reject('spam_detected', \__('Your review could not be submitted.', 'reviewx'), 422);
        }
        $postId = \absint($request->get_param('wp_post_id'));
        if ($postId <= 0 || !\get_post($postId)) {
            return $this->reject('invalid_post', \__('This product could not be found.', 'reviewx'), 404);
        }
        $postType = (string) \get_post_type($postId);
        if (!$this->postTypeEnabled($postType)) {
            // Merchant switched reviews off for this post type (product toggle or a
            // disabled CPT): the form is not rendered, so only direct posts get here.
            return $this->reject('post_type_disabled', \__('Reviews are not accepted for this item.', 'reviewx'), 403);
        }
        $reviews = $this->reviewSettings($postType);
        $userId = \is_user_logged_in() ? \get_current_user_id() : 0;
        $email = $userId > 0 ? (string) \wp_get_current_user()->user_email : \sanitize_email((string) $request->get_param('reviewer_email'));
        if ((bool) \get_option('comment_registration') && $userId <= 0) {
            return $this->reject('login_required', \__('Please log in to submit a review.', 'reviewx'), 401);
        }
        if ($userId <= 0) {
            if ($email === '' || !\is_email($email)) {
                return $this->reject('invalid_email', \__('Please enter a valid email address.', 'reviewx'), 422);
            }
            if (\trim((string) $request->get_param('reviewer_name')) === '') {
                return $this->reject('invalid_name', \__('Please enter your name.', 'reviewx'), 422);
            }
        }
        if (\trim((string) $request->get_param('feedback')) === '') {
            return $this->reject('invalid_feedback', \__('Please write your review.', 'reviewx'), 422);
        }
        if ($this->verifiedOnly($reviews, $postType)) {
            if ($userId <= 0 && !$this->reviewLinkAllows($request, $postId, $email)) {
                return $this->reject('login_required', \__('Please log in to submit a review.', 'reviewx'), 401);
            }
            if (!$this->purchaseVerified($postId, $userId, $email, $reviews)) {
                return $this->reject('purchase_required', \__('Only customers who have purchased this product can leave a review.', 'reviewx'), 403);
            }
        }
        if (empty($reviews['allow_multiple_reviews']) && $this->hasExistingReview($postId, $userId, $email)) {
            return $this->reject('already_reviewed', \__('You have already reviewed this product.', 'reviewx'), 409);
        }
        if (!empty($reviews['show_consent_checkbox']['enabled'])) {
            $consent = $request->get_param('consent');
            if (!\in_array($consent, [\true, 'true', 1, '1'], \true)) {
                return $this->reject('consent_required', \__('Please accept the terms before submitting your review.', 'reviewx'), 422);
            }
        }
        if ($error = $this->validateAttachments($request->get_file_params(), $reviews)) {
            return $error;
        }
        return null;
    }
    /**
     * Strip fields the merchant has switched off so they can't be smuggled in.
     *
     * @param \WP_REST_Request $request
     */
    public function normalize($request) : void
    {
        $postType = (string) \get_post_type(\absint($request->get_param('wp_post_id')));
        $reviews = $this->reviewSettings($postType);
        if (empty($reviews['allow_review_titles'])) {
            $request->set_param('title', '');
        }
        if (empty($reviews['allow_recommendations'])) {
            $request->set_param('is_recommended', 'false');
        }
        if (empty($reviews['anonymous_reviews_allowed'])) {
            $request->set_param('is_anonymous', 'false');
        }
    }
    /**
     * Has this person bought this product in an order whose status the merchant
     * accepts for reviews (review_eligibility)? Matches parent and variation ids.
     */
    public function purchaseVerified(int $postId, int $userId, string $email = '', ?array $reviews = null) : bool
    {
        if ($postId <= 0 || !\function_exists('wc_get_orders')) {
            return \false;
        }
        if ($userId <= 0 && $email === '') {
            return \false;
        }
        $reviews = $reviews ?? $this->reviewSettings('product');
        $statuses = $this->eligibleOrderStatuses($reviews);
        if ($statuses === []) {
            return \false;
        }
        // Custom statuses (shipped, delivered...) count as the core status they mean, so query
        // them too and compare each order's meaning (OrderStatus) with the eligible ones.
        $query = \array_values(\array_unique(\array_merge(\ReviewX\Utilities\OrderStatus::queryStatuses(), \array_map(static fn($s) => 'wc-' . $s, $statuses))));
        // The account's orders, plus orders placed with its email as a guest before it was
        // created (the same rule as WooCommerce's wc_customer_bought_product()).
        // A signed-in shopper is matched by their account email only, never by an address
        // typed into the form (that would let anyone claim another buyer's orders).
        $emails = [];
        $user = $userId > 0 ? \get_userdata($userId) : null;
        if ($userId > 0) {
            if ($user && !empty($user->user_email)) {
                $emails[] = \strtolower((string) $user->user_email);
            }
        } elseif ($email !== '') {
            $emails[] = \strtolower($email);
        }
        $orderIds = [];
        if ($userId > 0) {
            $orderIds = (array) \wc_get_orders(['status' => $query, 'limit' => -1, 'return' => 'ids', 'customer_id' => $userId]);
        }
        foreach (\array_unique($emails) as $address) {
            $orderIds = \array_merge($orderIds, (array) \wc_get_orders(['status' => $query, 'limit' => -1, 'return' => 'ids', 'billing_email' => $address]));
        }
        if ($orderIds === []) {
            return \false;
        }
        foreach (\array_unique(\array_map('intval', $orderIds)) as $orderId) {
            $order = \wc_get_order($orderId);
            if (!$order instanceof \WC_Order) {
                continue;
            }
            $meaning = \ReviewX\Utilities\OrderStatus::normalize($order) ?? \ReviewX\Utilities\OrderStatus::slug((string) $order->get_status());
            if (!\in_array($meaning, $statuses, \true)) {
                continue;
            }
            if ($this->orderContainsProduct($order, $postId)) {
                return \true;
            }
        }
        return \false;
    }
    /**
     * Existing (approved or pending) top-level review on the post by this user
     * or email. Spam/trash are ignored so a rejected review does not block a retry.
     */
    public function hasExistingReview(int $postId, int $userId, string $email = '') : bool
    {
        if ($postId <= 0 || $userId <= 0 && $email === '') {
            return \false;
        }
        $base = ['post_id' => $postId, 'parent' => 0, 'status' => ['approve', 'hold'], 'type__in' => ['comment', 'review'], 'count' => \true, 'no_found_rows' => \true, 'update_comment_meta_cache' => \false, 'update_comment_post_cache' => \false];
        if ($userId > 0 && (int) \get_comments($base + ['user_id' => $userId]) > 0) {
            return \true;
        }
        return $email !== '' && (int) \get_comments($base + ['author_email' => $email]) > 0;
    }
    /** WooCommerce status slugs enabled under review_eligibility (default: completed only). */
    public function eligibleOrderStatuses(?array $reviews = null) : array
    {
        $reviews = $reviews ?? $this->reviewSettings('product');
        $eligibility = $reviews['review_eligibility'] ?? null;
        if (!\is_array($eligibility) || $eligibility === []) {
            return ['completed'];
        }
        $statuses = [];
        foreach (self::ELIGIBILITY_STATUS_MAP as $key => $status) {
            if (!empty($eligibility[$key])) {
                $statuses[] = $status;
            }
        }
        return $statuses;
    }
    /**
     * A guest who arrived from a review email may submit on a "verified buyers only" store
     * without logging in, as eligibilityForEmail() already lets them see the form. The link
     * must still resolve for this product and the email must be the order's, so the purchase
     * check that follows runs against the buyer behind the link.
     *
     * @param \WP_REST_Request $request
     */
    private function reviewLinkAllows($request, int $postId, string $email) : bool
    {
        $token = (string) $request->get_param('review_link_token');
        $item = (string) $request->get_param('order_item_wp_unique_id');
        if ($token === '' || $item === '' || $email === '') {
            return \false;
        }
        $link = (new \ReviewX\Services\ReviewLinkResolver())->resolve($token, $item, $postId);
        return $link['valid'] && \strtolower((string) $link['email']) === \strtolower($email);
    }
    private function verifiedOnly(array $reviews, string $postType) : bool
    {
        return $postType === 'product' && \class_exists('WooCommerce') && !empty($reviews['review_submission_policy']['options']['verified_customer']);
    }
    private function orderContainsProduct(\WC_Order $order, int $postId) : bool
    {
        foreach ($order->get_items() as $item) {
            if (!\method_exists($item, 'get_product_id')) {
                continue;
            }
            if ((int) $item->get_product_id() === $postId || (int) $item->get_variation_id() === $postId) {
                return \true;
            }
        }
        return \false;
    }
    /** ReviewX renders/accepts reviews only for enabled post types (product toggle, enabled CPTs). */
    private function postTypeEnabled(string $postType) : bool
    {
        if ($postType === '') {
            return \false;
        }
        return isset((new \ReviewX\CPT\CptHelper())->enabledCPT()[$postType]);
    }
    private function validateAttachments(array $files, array $reviews) : ?array
    {
        $names = $files['attachments']['name'] ?? null;
        if (empty($names) || !\is_array($names)) {
            return null;
        }
        $photos = !empty($reviews['photo_reviews_allowed']);
        $videos = !empty($reviews['video_reviews_allowed']);
        if (!$photos && !$videos) {
            return $this->reject('attachments_disabled', \__('Attachments are not accepted for this product.', 'reviewx'), 422);
        }
        if (\count($names) > self::MAX_ATTACHMENTS) {
            return $this->reject('too_many_attachments', \sprintf(
                /* translators: %d: maximum number of files */
                \__('You can attach up to %d files.', 'reviewx'),
                self::MAX_ATTACHMENTS
            ), 422);
        }
        foreach ($names as $index => $name) {
            $tmp = $files['attachments']['tmp_name'][$index] ?? '';
            $declared = (string) ($files['attachments']['type'][$index] ?? '');
            // Visitors may only send raster images and videos: never SVG (XML, scriptable).
            if (!\ReviewX\Utilities\UploadMimeSupport::isAllowedAttachmentFile((string) $name, $declared)) {
                return $this->reject('attachment_type', \__('One of the attached files is not an accepted type.', 'reviewx'), 422);
            }
            // The type WordPress detects from the file decides; the client-declared type is not trusted.
            $check = $tmp && \is_readable($tmp) ? \ReviewX\Utilities\UploadMimeSupport::withAllowedUploads(function () use($tmp, $name) {
                return \wp_check_filetype_and_ext($tmp, (string) $name, \ReviewX\Utilities\UploadMimeSupport::getAllowedUploadMimes());
            }) : ['type' => \false];
            $mime = (string) ($check['type'] ?? '');
            $isImage = \strpos($mime, 'image/') === 0 && \stripos($mime, 'svg') === \false;
            $isVideo = \strpos($mime, 'video/') === 0;
            if ($isImage && !$photos || $isVideo && !$videos || !$isImage && !$isVideo) {
                return $this->reject('attachment_type', \__('One of the attached files is not an accepted type.', 'reviewx'), 422);
            }
        }
        return null;
    }
    private function reviewSettings(string $postType) : array
    {
        $settings = $this->settings->getReviewSettings($postType !== '' ? $postType : 'product');
        return $settings['reviews'] ?? [];
    }
    private function reject(string $code, string $message, int $status) : array
    {
        return ['code' => $code, 'message' => $message, 'status' => $status];
    }
}
