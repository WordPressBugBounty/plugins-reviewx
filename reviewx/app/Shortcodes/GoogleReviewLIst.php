<?php

namespace ReviewX\Shortcodes;

use ReviewX\Api\GoogleReviewApi;
use ReviewX\Utilities\Auth\Client;
use ReviewX\WPDrill\Contracts\ShortcodeContract;
use ReviewX\WPDrill\Facades\View;
use ReviewX\Services\GoogleReviewService;
class GoogleReviewLIst implements ShortcodeContract
{
    protected $googleReview;
    protected $googleReviewService;
    public function __construct()
    {
        $this->googleReview = new GoogleReviewApi();
        $this->googleReviewService = new GoogleReviewService();
    }
    public function render(array $attrs, ?string $content = null) : string
    {
        $attrs = shortcode_atts(['title' => null, 'id' => null, 'truncate' => '300', 'limit' => '3', 'loadmore' => 'false', 'cache' => null], $attrs);
        // Check if both product_id and post_id are provided.
        if (!Client::getSync()) {
            return '<div class="warning">Error: Please complete the synchronization process of ReviewX.</div>';
        }
        // Fetch cached/validated API credentials
        $credentials = $this->getGoogleApiCredentials();
        // Bail out early if invalid
        if (empty($credentials['google_api_key']) || empty($credentials['google_place_id_or_url'])) {
            return '<div class="warning">Error: Please configure your Google API Key and Place ID/URL in ReviewX.</div>';
        }
        // Fetch reviews
        $reviews = $this->reviews($attrs['cache'], $credentials);
        $title = isset($attrs['title']) && $attrs['title'] === 'false' ? 'false' : ($attrs['title'] === 'true' || empty($attrs['title']) ? 'Google Reviews' : \esc_html($attrs['title']));
        return View::render('storefront/shortcode/googleReviewList', ['title' => $title, 'content' => $reviews, 'reviewLimit' => (int) $attrs['limit'] ?: 3, 'loadMore' => !empty($attrs['loadmore']) ? $attrs['loadmore'] : \true, 'truncateLimit' => !empty($attrs['truncate']) ? $attrs['truncate'] : 300]);
    }
    protected function reviews($cache_time, array $credentials)
    {
        $place_id = $credentials['google_place_id_or_url'];
        $cache_key = 'rvx_google_reviews_cache_' . \md5($place_id);
        $cached_reviews = \get_transient($cache_key);
        if (\is_array($cached_reviews) && isset($cached_reviews['reviews'])) {
            return $cached_reviews;
        }
        $rawReviews = $this->googleReview->googleReviewGet();
        $reviews = \is_string($rawReviews) ? \json_decode($rawReviews, \true) : (\is_array($rawReviews) ? $rawReviews : []);
        if (empty($reviews['data']['reviews']) || !\is_array($reviews['data']['reviews'])) {
            return ['reviews' => []];
        }
        $cache_duration = (int) $cache_time ?: DAY_IN_SECONDS;
        \set_transient($cache_key, $reviews['data'], $cache_duration);
        return $reviews['data'];
    }
    /**
     * Get and cache Google API credentials for 1 hour.
     *
     * @return array
     */
    protected function getGoogleApiCredentials() : array
    {
        $cached = \get_transient('rvx_google_api_settings');
        if (\is_array($cached)) {
            return $cached;
        }
        $rawResponse = $this->googleReviewService->googleReviewPlaceApi();
        $decoded = \is_string($rawResponse) ? \json_decode($rawResponse, \true) : (\is_array($rawResponse) ? $rawResponse : []);
        $googlePlace = $decoded['data']['creadential']['google_place'] ?? $decoded['data']['credential']['google_place'] ?? [];
        if (empty($googlePlace['google_api_key']) || empty($googlePlace['google_place_id_or_url'])) {
            return [];
        }
        \set_transient('rvx_google_api_settings', $googlePlace, HOUR_IN_SECONDS);
        return $googlePlace;
    }
}
