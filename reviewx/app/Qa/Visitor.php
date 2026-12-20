<?php

namespace ReviewX\Qa;

\defined('ABSPATH') || exit;
use ReviewX\Services\CacheServices;
use ReviewX\Services\GoogleReviewService;
use ReviewX\Services\SettingService;
use ReviewX\Services\StorefrontSubmissionGuard;
/** The person in front of the page: who they are, and what they may do before the cloud decides. */
final class Visitor
{
    public static function isStaff() : bool
    {
        return (new CacheServices())->currentUserCanAccessReviewx();
    }
    /**
     * Who this is, for spam limits and votes. Members by account, guests by a hash of address and
     * browser. The address itself never leaves the shop.
     */
    public static function key() : string
    {
        $user = \get_current_user_id();
        if ($user > 0) {
            return 'u' . $user;
        }
        $server = static function (string $name) : string {
            return isset($_SERVER[$name]) ? \sanitize_text_field(\wp_unslash($_SERVER[$name])) : '';
        };
        // Behind a proxy or CDN every shopper arrives from the same address, so the one it forwards counts too.
        $address = \implode('|', [$server('REMOTE_ADDR'), $server('HTTP_CF_CONNECTING_IP'), \trim(\explode(',', $server('HTTP_X_FORWARDED_FOR'))[0])]);
        return \hash_hmac('sha256', (string) \apply_filters('reviewx_questions_visitor', $address) . '|' . $server('HTTP_USER_AGENT'), \wp_salt('nonce'));
    }
    /** The `actor` the cloud expects. A signed-in person cannot pass on another name or address. */
    public static function actor(int $postId, bool $asStore, string $name = '', string $email = '') : array
    {
        $user = \wp_get_current_user();
        if ($user->ID > 0) {
            $first = \trim($user->first_name . ' ' . $user->last_name);
            $name = $first !== '' ? $first : (string) $user->display_name;
            $email = (string) $user->user_email;
        }
        return ['type' => $user->ID > 0 ? $asStore ? 'store' : 'customer' : 'guest', 'name' => $name, 'email' => $email, 'wp_user_id' => (int) $user->ID, 'verified_buyer' => !$asStore && self::bought($postId), 'visitor' => self::key()];
    }
    /** Bought this product, by the rule reviews use. Remembered 10 minutes: it reads all their orders. */
    public static function bought(int $postId) : bool
    {
        $user = \get_current_user_id();
        if ($user <= 0 || \get_post_type($postId) !== 'product' || !\ReviewX\Qa\Settings::can('advanced')) {
            return \false;
        }
        $key = "rvx_qa_bought_{$user}_{$postId}";
        $known = \get_transient($key);
        if ($known === \false) {
            $known = (new StorefrontSubmissionGuard())->purchaseVerified($postId, $user) ? 'yes' : 'no';
            \set_transient($key, $known, 10 * \MINUTE_IN_SECONDS);
        }
        return $known === 'yes';
    }
    public static function mayAsk() : bool
    {
        return \is_user_logged_in() || \ReviewX\Qa\Settings::get('who_can_ask') !== 'customers';
    }
    /** Answer somebody else's question. The asker may always reply under an answer; the cloud checks that. */
    public static function mayAnswer(int $postId) : bool
    {
        if (self::isStaff()) {
            return \true;
        }
        switch (\ReviewX\Qa\Settings::get('who_can_answer')) {
            case 'everyone':
                return \true;
            case 'verified':
                return self::bought($postId);
            default:
                return \false;
        }
    }
    /** True while this visitor is under the limit. Protects the cloud calls behind search and similar. */
    public static function within(string $what, int $max, int $seconds) : bool
    {
        $key = 'rvx_qa_' . $what . '_' . \substr(\md5(self::key()), 0, 20);
        $used = \get_transient($key);
        $used = \is_array($used) && $used['until'] > \time() ? $used : ['count' => 0, 'until' => \time() + $seconds];
        if ($used['count'] >= $max) {
            return \false;
        }
        $used['count']++;
        \set_transient($key, $used, \max(1, $used['until'] - \time()));
        return \true;
    }
    /** Captcha and consent of the review form (Review settings), used for questions and replies too. */
    public static function checks(string $postType) : array
    {
        $settings = new SettingService();
        $reviews = $settings->getReviewSettings($postType)['reviews'] ?? $settings->getReviewSettings('product')['reviews'] ?? [];
        $captcha = $reviews['recaptcha'] ?? [];
        $consent = $reviews['show_consent_checkbox'] ?? [];
        $checks = ['captcha' => empty($captcha['enabled']) ? '' : (string) ($captcha['type'] ?? 'math'), 'version' => '', 'key' => '', 'consent' => empty($consent['enabled']) ? '' : (string) ($consent['content'] ?? '')];
        if ($checks['consent'] === '' && !empty($consent['enabled'])) {
            $checks['consent'] = \__('I agree to the terms.', 'reviewx');
        }
        if ($checks['captcha'] === 'google') {
            $google = $settings->getSecuritySettings()['google_recaptcha'] ?? [];
            $checks['version'] = (string) ($google['version'] ?? 'v3');
            $checks['key'] = (string) ($google['site_key'] ?? '');
        }
        return $checks;
    }
    /** @return string|null reason code of the first check that failed */
    public static function failedCheck(\WP_REST_Request $request, string $postType) : ?string
    {
        if ((string) $request->get_param('website') !== '') {
            // honeypot
            return 'spam';
        }
        $checks = self::checks($postType);
        if ($checks['consent'] !== '' && !\filter_var($request->get_param('consent'), \FILTER_VALIDATE_BOOLEAN)) {
            return 'consent_missing';
        }
        if ($checks['captcha'] === 'google') {
            $result = (new GoogleReviewService())->googleRecaptchaVerify(['token' => (string) $request->get_param('captcha')]);
            if (empty($result['result'])) {
                return 'captcha_failed';
            }
        }
        return null;
    }
}
