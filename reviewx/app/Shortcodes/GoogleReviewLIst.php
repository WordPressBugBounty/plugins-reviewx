<?php

namespace ReviewX\Shortcodes;

use ReviewX\Cache\Store;
use ReviewX\Utilities\StorefrontAssets;
use ReviewX\Api\GoogleReviewApi;
use ReviewX\WPDrill\Contracts\ShortcodeContract;
use ReviewX\WPDrill\Facades\View;
use ReviewX\Services\GoogleReviewService;
class GoogleReviewLIst implements ShortcodeContract
{
    use \ReviewX\Shortcodes\ShortcodeNotice;
    protected $googleReview;
    protected $googleReviewService;
    public function __construct()
    {
        $this->googleReview = new GoogleReviewApi();
        $this->googleReviewService = new GoogleReviewService();
    }
    public function render(array $attrs, ?string $content = null) : string
    {
        StorefrontAssets::ensure();
        $attrs = \shortcode_atts([
            'title' => null,
            'theme' => null,
            // auto | light | dark; left out = the post type's widget setting
            'id' => null,
            'truncate' => '300',
            'limit' => '3',
            'loadmore' => 'false',
            'cache' => null,
        ], $attrs);
        // Check if both product_id and post_id are provided.
        if (!$this->synced()) {
            return $this->notice(\__('Please complete the synchronization process of ReviewX.', 'reviewx'));
        }
        // Fetch cached/validated API credentials
        $credentials = $this->getGoogleApiCredentials();
        // The Shortcodes preview shows sample reviews, with or without a connected place.
        $preview = \ReviewX\Handlers\ShortcodePreviewHandler::active();
        // Bail out early if invalid
        if (!$preview && (empty($credentials['google_api_key']) || empty($credentials['google_place_id_or_url']))) {
            return $this->notice(\__('Please configure your Google API Key and Place ID/URL in ReviewX.', 'reviewx'));
        }
        // Fetch reviews
        $reviews = $preview ? \ReviewX\Handlers\ShortcodePreviewHandler::demoGoogleReviews() : $this->reviews($attrs['cache'], $credentials);
        $title = isset($attrs['title']) && $attrs['title'] === 'false' ? 'false' : ($attrs['title'] === 'true' || empty($attrs['title']) ? 'Google Reviews' : \esc_html($attrs['title']));
        return View::render('storefront/shortcode/googleReviewList', ['color_mode' => \ReviewX\Appearance\ColorMode::sanitizeTheme($attrs['theme'] ?? ''), 'title' => $title, 'google_reviews' => $reviews, 'reviewLimit' => \max(1, (int) $attrs['limit'] ?: 3), 'loadMore' => !\in_array(\strtolower((string) $attrs['loadmore']), ['false', '0', 'off', 'no'], \true), 'truncateLimit' => \strtolower((string) $attrs['truncate']) === 'false' ? 0 : \max(0, (int) ($attrs['truncate'] ?: 300)), 'style' => (int) ($credentials['widget_style'] ?? 1)]);
    }
    protected function reviews($cache_time, array $credentials)
    {
        $place_id = $credentials['google_place_id_or_url'];
        $cache_key = 'google_reviews_' . \md5($place_id);
        $cached_reviews = Store::get($cache_key, Store::GOOGLE);
        if (\is_array($cached_reviews) && isset($cached_reviews['reviews'])) {
            return $cached_reviews;
        }
        $rawReviews = $this->googleReview->googleReviewGet();
        $reviews = \is_string($rawReviews) ? \json_decode($rawReviews, \true) : (\is_array($rawReviews) ? $rawReviews : []);
        if (empty($reviews['data']['reviews']) || !\is_array($reviews['data']['reviews'])) {
            return ['reviews' => []];
        }
        $cache_duration = (int) $cache_time ?: \DAY_IN_SECONDS;
        Store::set($cache_key, $reviews['data'], $cache_duration, Store::GOOGLE);
        return $reviews['data'];
    }
    /**
     * Get and cache Google API credentials for 1 hour.
     *
     * @return array
     */
    protected function getGoogleApiCredentials() : array
    {
        $cached = Store::get('google_api_settings', Store::GOOGLE);
        if (\is_array($cached)) {
            return $cached;
        }
        $rawResponse = $this->googleReviewService->googleReviewPlaceApi();
        $decoded = \is_string($rawResponse) ? \json_decode($rawResponse, \true) : (\is_array($rawResponse) ? $rawResponse : []);
        $credential = $decoded['data']['creadential'] ?? $decoded['data']['credential'] ?? [];
        $googlePlace = $credential['google_place'] ?? [];
        if (empty($googlePlace['google_api_key']) || empty($googlePlace['google_place_id_or_url'])) {
            return [];
        }
        // Card style chosen under Integrations → Google reviews (1 border, 2 tinted, 3 dark).
        $googlePlace['widget_style'] = (int) ($credential['google_widget']['style'] ?? 1);
        Store::set('google_api_settings', $googlePlace, \HOUR_IN_SECONDS, Store::GOOGLE);
        return $googlePlace;
    }
}
