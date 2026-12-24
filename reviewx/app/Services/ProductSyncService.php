<?php

namespace ReviewX\Services;

\defined("ABSPATH") || exit;
use ReviewX\Utilities\Helper;
use ReviewX\WPDrill\Facades\DB;
use ReviewX\Services\CategorySyncService;
use ReviewX\Sync\Payload\ProductPayload;
class ProductSyncService extends \ReviewX\Services\Service
{
    protected $postMetaPriceRelation;
    protected $productCount = 0;
    protected $postMetaAverageRatingRelation;
    protected $postMetaRatingCountPercentageRelation;
    protected $postMetaReviewsCountRelation;
    protected $postMetaSalePriceRelation;
    protected $postMetaThumbnaiRelation;
    protected $postMetaAttachmentsRelation;
    protected $postMetaStarCountsRelation;
    protected $productids;
    protected $postAttachmentRelation;
    protected CategorySyncService $syncedCategories;
    protected $postTermRelation;
    public function __construct()
    {
        $this->syncedCategories = new CategorySyncService();
        $this->postTermRelation = $this->syncedCategories->getPostTermRelation();
    }
    public function getProductAttachementRalation()
    {
        return $this->postAttachmentRelation;
    }
    public function syncProductsMeta($post_type, array $productIds = [])
    {
        $this->resetProductsMetaState();
        // Base meta keys
        $dbTableKeys = ['rvx_avg_rating', 'rating', '_thumbnail_id', 'rvx_total_reviews', 'rvx_star_count_1', 'rvx_star_count_2', 'rvx_star_count_3', 'rvx_star_count_4', 'rvx_star_count_5'];
        // Add product-specific keys
        if ($post_type === 'product') {
            $dbTableKeys = \array_merge($dbTableKeys, ['_price', '_sale_price', '_wc_review_count', '_wc_average_rating', '_wc_rating_count']);
        }
        // Define relation targets by meta key
        $relationMap = ['_price' => 'postMetaPriceRelation', '_sale_price' => 'postMetaSalePriceRelation', '_wc_review_count' => 'postMetaReviewsCountRelation', '_wc_rating_count' => 'postMetaRatingCountPercentageRelation', '_thumbnail_id' => 'postMetaThumbnaiRelation', 'rvx_total_reviews' => 'postMetaReviewsCountRelation'];
        $query = DB::table('postmeta')->whereIn('meta_key', $dbTableKeys);
        if (!empty($productIds)) {
            $query->whereIn('post_id', $productIds);
        }
        $rows = $query->orderBy('meta_id')->get();
        Helper::failOnDbError();
        foreach ($rows as $meta) {
            $key = $meta->meta_key;
            $pid = $meta->post_id;
            $value = $meta->meta_value;
            // Direct assignment using map
            if (isset($relationMap[$key])) {
                $this->{$relationMap[$key]}[$pid] = $value;
                continue;
            }
            // Collect Star Counts for CPT
            if (\strpos($key, 'rvx_star_count_') === 0) {
                $starIndex = \str_replace('rvx_star_count_', '', $key);
                // 1, 2, 3...
                $this->postMetaStarCountsRelation[$pid][$starIndex] = $value;
                continue;
            }
            // --- Rating Prioritization Logic ---
            // Priority: _wc_average_rating > reviewx_avg_rating > rating
            if ($key === '_wc_average_rating' || $key === 'rvx_avg_rating' || $key === 'rating') {
                // Assign only if not already assigned by a higher-priority field
                if (!isset($this->postMetaAverageRatingRelation[$pid])) {
                    $this->postMetaAverageRatingRelation[$pid] = $value;
                }
            }
        }
    }
    private function resetProductsMetaState()
    {
        $this->postMetaPriceRelation = [];
        $this->postMetaAverageRatingRelation = [];
        $this->postMetaRatingCountPercentageRelation = [];
        $this->postMetaReviewsCountRelation = [];
        $this->postMetaSalePriceRelation = [];
        $this->postMetaThumbnaiRelation = [];
        $this->postMetaAttachmentsRelation = [];
        $this->postMetaStarCountsRelation = [];
        $this->productids = [];
        $this->syncedCategories->resetPostTermRelation();
    }
    /** @return int[] ascending */
    public static function idsAfter(string $postType, int $after, int $limit) : array
    {
        global $wpdb;
        // Never-saved editor placeholders are not products; trashed ones are sent (status 3) so the cloud hides them.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- reads the next ids of a full export, WP_Query cannot page by id
        return \array_map('intval', $wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status <> 'auto-draft' AND ID > %d ORDER BY ID LIMIT %d", $postType, $after, $limit)));
    }
    /**
     * Products (or posts of a used post type), one line each.
     *
     * @param int[] $ids
     */
    public function renderProducts(array $ids, string &$out, string $post_type) : int
    {
        $count = 0;
        _prime_post_caches($ids, \false, \true);
        // the image lookup reads post and meta per product otherwise
        $products = DB::table('posts')->select(['ID', 'post_type', 'post_title', 'post_name', 'post_status', 'post_modified_gmt', 'comment_count'])->whereIn('ID', $ids)->orderBy('ID')->get();
        Helper::failOnDbError();
        $this->syncProductsMeta($post_type, $ids);
        $this->syncedCategories->syncTermTaxonomyRelation($ids);
        $this->postTermRelation = $this->syncedCategories->getPostTermRelation();
        foreach ($products as $product) {
            if ($product->post_type !== 'product') {
                $this->postMetaReviewsCountRelation[$product->ID] = $product->comment_count;
            }
            $image = \get_the_post_thumbnail_url($product->ID, 'full') ?: null;
            if (Helper::appendToJsonl($out, $this->processProduct($product, $image))) {
                $count++;
            }
        }
        return $count;
    }
    public function processProduct($product, $productImage) : array
    {
        $reviewsCount = isset($this->postMetaReviewsCountRelation[$product->ID]) ? (int) $this->postMetaReviewsCountRelation[$product->ID] : 0;
        $ratingCount = $this->postMetaRatingCountPercentageRelation[$product->ID] ?? [];
        // Handle CPT Star Counts (from reviewx_ meta)
        if ($product->post_type !== 'product') {
            // Self-Healing: If star data is missing, calculate it NOW.
            if (!isset($this->postMetaStarCountsRelation[$product->ID])) {
                \ReviewX\CPT\CptAverageRating::update_average_rating($product->ID);
                // Fetch fresh data immediately
                $freshStars = [];
                for ($i = 1; $i <= 5; $i++) {
                    $freshStars[$i] = (int) \get_post_meta($product->ID, "rvx_star_count_{$i}", \true);
                }
                $this->postMetaStarCountsRelation[$product->ID] = $freshStars;
                $freshTotal = (int) \get_post_meta($product->ID, 'rvx_total_reviews', \true);
                $this->postMetaReviewsCountRelation[$product->ID] = $freshTotal;
                $freshAvg = (float) \get_post_meta($product->ID, 'rvx_avg_rating', \true);
                $this->postMetaAverageRatingRelation[$product->ID] = $freshAvg;
            }
            $cptStars = $this->postMetaStarCountsRelation[$product->ID];
            // Format to match what ratingCountsConverter expects or construct directly
            $ratingCounts = ["one" => (int) ($cptStars[1] ?? 0), "two" => (int) ($cptStars[2] ?? 0), "three" => (int) ($cptStars[3] ?? 0), "four" => (int) ($cptStars[4] ?? 0), "five" => (int) ($cptStars[5] ?? 0)];
            // Refresh total reviews count from relation if it was updated
            $reviewsCount = isset($this->postMetaReviewsCountRelation[$product->ID]) ? (int) $this->postMetaReviewsCountRelation[$product->ID] : $reviewsCount;
        } else {
            // Default WooCommerce logic
            // Ensure WooCommerce serialized rating count is converted to array
            if (\is_string($ratingCount)) {
                $decoded = @\unserialize($ratingCount);
                $ratingCount = \is_array($decoded) ? $decoded : [];
            }
            $ratingCounts = $this->ratingCountsConverter($ratingCount);
        }
        return ProductPayload::build(['wp_id' => (int) $product->ID, 'post_type' => $product->post_type ?? 'product', 'title' => $product->post_title ?? '', 'slug' => $product->post_name ?? '', 'url' => (string) \get_permalink((int) $product->ID), 'image' => $productImage, 'post_status' => $product->post_status ?? '', 'price' => $this->postMetaPriceRelation[$product->ID] ?? 0, 'discounted_price' => $this->postMetaSalePriceRelation[$product->ID] ?? 0, 'avg_rating' => $this->postMetaAverageRatingRelation[$product->ID] ?? 0, 'total_reviews' => $reviewsCount, 'stars' => $ratingCounts, 'modified_at' => $product->post_modified_gmt ?? null]);
    }
    private function ratingCountsConverter(array $ratingCount) : array
    {
        // Final output initialized to 0
        $stars = ["one" => 0, "two" => 0, "three" => 0, "four" => 0, "five" => 0];
        // Empty OR invalid input → return default immediately
        if (empty($ratingCount)) {
            return $stars;
        }
        foreach ($ratingCount as $rawKey => $value) {
            // Convert numeric strings
            $value = \is_numeric($value) ? (float) $value : 0;
            // Convert key to float (handles "3.5", 5, "4", etc.)
            $key = \is_numeric($rawKey) ? (float) $rawKey : null;
            if ($key === null) {
                continue;
            }
            // Round decimals down (3.5 => 3)
            $bucket = (int) \floor($key);
            switch ($bucket) {
                case 1:
                    $stars["one"] += $value;
                    break;
                case 2:
                    $stars["two"] += $value;
                    break;
                case 3:
                    $stars["three"] += $value;
                    break;
                case 4:
                    $stars["four"] += $value;
                    break;
                case 5:
                    $stars["five"] += $value;
                    break;
            }
        }
        return $stars;
    }
    public function productStatus($status) : int
    {
        switch ($status) {
            case 'publish':
                return 1;
            case 'private':
                return 2;
            default:
                return 3;
        }
    }
}
