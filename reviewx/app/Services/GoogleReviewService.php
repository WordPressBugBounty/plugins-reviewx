<?php

namespace ReviewX\Services;

\defined("ABSPATH") || exit;
use ReviewX\Apiz\Http\Response;
use ReviewX\Api\GoogleReviewApi;
class GoogleReviewService extends \ReviewX\Services\Service
{
    /** Must match the `action` the storefront passes to grecaptcha.execute(). */
    public const RECAPTCHA_ACTION = 'submit_review';
    /**
     * @return Response
     */
    public function googleReviewGet()
    {
        return (new GoogleReviewApi())->googleReviewGet();
    }
    /**
     * @return Response
     */
    public function googleReviewPlaceApi()
    {
        return (new GoogleReviewApi())->googleReviewPlaceApi();
    }
    /**
     * Verify a reCAPTCHA token with Google.
     *
     * Works for both v2 (checkbox) and v3 (score). For v3 the token also has
     * to carry our action and clear the score threshold, otherwise any token
     * minted on the page would pass.
     *
     * @return array{result: bool, reason?: string}
     */
    public function googleRecaptchaVerify($data) : array
    {
        $security_settings = (new \ReviewX\Services\SettingService())->getSecuritySettings();
        $recaptcha = $security_settings['google_recaptcha'] ?? [];
        $secret = (string) ($recaptcha['secret_key'] ?? '');
        $version = (string) ($recaptcha['version'] ?? 'v3');
        $token = (string) ($data['token'] ?? '');
        if ($secret === '' || $token === '') {
            return ['result' => \false, 'reason' => $secret === '' ? 'missing_secret' : 'missing_token'];
        }
        $response = \wp_remote_post('https://www.google.com/recaptcha/api/siteverify', ['timeout' => 10, 'body' => ['secret' => $secret, 'response' => $token, 'remoteip' => isset($_SERVER['REMOTE_ADDR']) ? \sanitize_text_field(\wp_unslash($_SERVER['REMOTE_ADDR'])) : '']]);
        if (\is_wp_error($response)) {
            return ['result' => \false, 'reason' => 'request_failed'];
        }
        $result = \json_decode((string) \wp_remote_retrieve_body($response), \true);
        if (!\is_array($result) || empty($result['success'])) {
            return ['result' => \false, 'reason' => \implode(',', (array) ($result['error-codes'] ?? ['invalid']))];
        }
        if ($version === 'v3') {
            $threshold = (float) \apply_filters('reviewx_recaptcha_v3_threshold', 0.5);
            $score = (float) ($result['score'] ?? 0);
            $action = (string) ($result['action'] ?? '');
            if ($action !== self::RECAPTCHA_ACTION || $score < $threshold) {
                return ['result' => \false, 'reason' => 'low_score'];
            }
        }
        return ['result' => \true];
    }
    public function googleReviewKey($request)
    {
        return (new GoogleReviewApi())->googleReviewKey($request);
    }
    public function googleReviewSetting($request)
    {
        return (new GoogleReviewApi())->googleReviewSetting($request);
    }
}
