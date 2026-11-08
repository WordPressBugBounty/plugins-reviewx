<?php

namespace ReviewX\CPT\Shared;

use ReviewX\Api\ProductApi;
use ReviewX\CPT\CptHelper;
use ReviewX\Utilities\Auth\Client;
use ReviewX\Utilities\TransactionManager;
use ReviewX\WPDrill\Response;
class CptPostHandler
{
    protected $cptHelper;
    public function __construct()
    {
        $this->cptHelper = new CptHelper();
    }
    public function __invoke($post_id, $post, $update)
    {
        // Ignore if called during autosave or automatic draft
        if (\defined('DOING_AUTOSAVE') && \DOING_AUTOSAVE || \in_array($post->post_status, ['auto-draft', 'inherit'], \true)) {
            return;
        }
        // Define the target post types
        $enabled_post_types = $this->cptHelper->enabledCPT();
        $post_type = $post->post_type;
        $post_status = $post->post_status;
        if (!isset($enabled_post_types[$post_type])) {
            return;
        }
        if ($post_status === 'trash') {
            return;
        }
        // On a cloud with live sync v2, Sync\Dispatcher sends this post; only the
        // local side (comments/reviews enabled on the post) is still done here.
        if (\ReviewX\Sync\Dispatcher::handlesLive()) {
            $this->enableCommentsReviews($post_id);
            return;
        }
        // WP Independent Sync: We execute logic, but SaaS failure MUST NOT roll back WP.
        $is_new_sync = \get_post_meta($post_id, 'rvx_sync_new_status', \true);
        if (!$is_new_sync) {
            // Handle new post/product sync
            $response = $this->createHandler($post_id, $post);
            if ($response->getStatusCode() === Response::HTTP_OK) {
                $this->enableCommentsReviews($post_id);
                \update_post_meta($post_id, 'rvx_sync_new_status', 1, \true);
            } else {
                // If creation failed, try update as a fallback sync
                $response = $this->updateHandler($post_id, $post);
                if ($response->getStatusCode() === Response::HTTP_OK) {
                    $this->enableCommentsReviews($post_id);
                    \update_post_meta($post_id, 'rvx_sync_new_status', 1, \true);
                    \update_post_meta($post_id, 'rvx_sync_edit_status', 1, \true);
                } else {
                    // Sync fail handled silently for production
                }
            }
        } else {
            // Handle existing post/product update sync
            $response = $this->updateHandler($post_id, $post);
            if ($response->getStatusCode() === Response::HTTP_OK) {
                $this->enableCommentsReviews($post_id);
                \update_post_meta($post_id, 'rvx_sync_new_status', 1, \true);
                \update_post_meta($post_id, 'rvx_sync_edit_status', 1, \true);
            } else {
                // Sync fail handled silently for production
            }
        }
    }
    public function createHandler($post_id, $post)
    {
        if ($post->post_type === 'product') {
            $payload = $this->createProductData($post_id, $post);
        } else {
            // Public -> custom post type
            $payload = $this->createPostData($post_id, $post);
        }
        return (new ProductApi())->create($payload);
    }
    public function updateHandler($post_id, $post)
    {
        if ($post->post_type === 'product') {
            $payload = $this->updatedProductData($post_id, $post);
        } else {
            // Public -> custom post type
            $payload = $this->updatedPostData($post_id, $post);
        }
        $uid = Client::getUid() . '-' . $post_id;
        return (new ProductApi())->update($payload, $uid);
    }
    private function createProductData($product_id, $post)
    {
        // Get the product object
        $product = \wc_get_product($product_id);
        // Initialize variables
        $product_images = [];
        // Get the main product image
        $image_id = $product->get_image_id();
        // Featured image ID
        if ($image_id) {
            $product_images = \wp_get_attachment_image_src($image_id, 'full');
            // Full-size image URL
        }
        if (empty($product_images)) {
            $product_images = '';
        }
        // Get the regular price
        $price = $product->get_regular_price();
        if (empty($price)) {
            $price = 0.0;
        }
        // Get the sale price (if available)
        $discounted_price = $product->get_sale_price();
        // If no sale price exists, the discounted price is the regular price
        if (empty($discounted_price)) {
            $discounted_price = $price;
        }
        return ["wp_id" => $product_id, "title" => isset($post->post_title) ? \htmlspecialchars((string) $post->post_title, \ENT_QUOTES, 'UTF-8') : null, "url" => \get_permalink($product_id), "description" => isset($post->short_description) ? \htmlspecialchars((string) $post->short_description, \ENT_QUOTES, 'UTF-8') : null, "price" => $price, "discounted_price" => $discounted_price, "slug" => $post->post_name, "image" => $product_images[0] ?? (string) '', "status" => $this->postStatus($post->post_status), "post_type" => $post->post_type, "total_reviews" => (int) $this->getReviewCount($product_id), "avg_rating" => (float) $this->getAverageRating($product_id), "stars" => $this->getStarCounts($product_id), "category_wp_unique_ids" => $this->getCategoryIds($product_id)];
    }
    private function updatedProductData($product_id, $post)
    {
        // Get the product object
        $product = \wc_get_product($product_id);
        // Initialize variables
        $product_images = [];
        // Get the main product image
        $image_id = $product->get_image_id();
        // Featured image ID
        if ($image_id) {
            $product_images = \wp_get_attachment_image_src($image_id, 'full');
            // Full-size image URL
        }
        if (empty($product_images)) {
            $product_images = '';
        }
        // Get the regular price
        $price = $product->get_regular_price();
        if (empty($price)) {
            $price = 0.0;
        }
        // Get the sale price (if available)
        $discounted_price = $product->get_sale_price();
        // If no sale price exists, the discounted price is the regular price
        if (empty($discounted_price)) {
            $discounted_price = $price;
        }
        return ["wp_id" => $product_id, "title" => isset($post->post_title) ? \htmlspecialchars((string) $post->post_title, \ENT_QUOTES, 'UTF-8') : null, "url" => \get_permalink($product_id), "description" => isset($post->post_excerpt) ? \htmlspecialchars((string) $post->post_excerpt, \ENT_QUOTES, 'UTF-8') : null, "price" => (float) $price, "discounted_price" => (float) $discounted_price, "slug" => $post->post_name, "image" => $product_images[0] ?? (string) '', "status" => $this->postStatus($post->post_status), "post_type" => $post->post_type, "total_reviews" => (int) $this->getReviewCount($product_id), "avg_rating" => (float) $this->getAverageRating($product_id), "category_wp_unique_ids" => $this->getCategoryIds($product_id)];
    }
    private function createPostData($post_id, $post)
    {
        $image_url = \get_the_post_thumbnail_url($post->ID, 'full');
        if (empty($image_url)) {
            $image_url = '';
        }
        // $average_rating calculated via helper in return array
        $data = ["wp_id" => $post->ID, "title" => isset($post->post_title) ? \htmlspecialchars((string) $post->post_title, \ENT_QUOTES, 'UTF-8') : null, "url" => \get_permalink($post->ID), "description" => isset($post->post_excerpt) ? \htmlspecialchars((string) $post->post_excerpt, \ENT_QUOTES, 'UTF-8') : null, "price" => 0, "discounted_price" => 0, "slug" => $post->post_name, "image" => (string) $image_url, "status" => $this->postStatus($post->post_status), "post_type" => \get_post_type($post->ID), "total_reviews" => (int) $this->getReviewCount($post->ID), "avg_rating" => (float) $this->getAverageRating($post->ID), "stars" => $this->getStarCounts($post->ID), "category_wp_unique_ids" => $this->getCategoryIds($post_id)];
        return $data;
    }
    private function updatedPostData($post_id, $post)
    {
        $image_url = \get_the_post_thumbnail_url($post->ID, 'full');
        if (empty($image_url)) {
            $image_url = '';
        }
        // $average_rating calculated via helper in return array
        $data = ["wp_id" => $post->ID, "title" => isset($post->post_title) ? \htmlspecialchars((string) $post->post_title, \ENT_QUOTES, 'UTF-8') : null, "url" => \get_permalink($post->ID), "description" => isset($post->post_excerpt) ? \htmlspecialchars((string) $post->post_excerpt, \ENT_QUOTES, 'UTF-8') : null, "price" => 0, "discounted_price" => 0, "slug" => $post->post_name, "image" => (string) $image_url, "status" => $this->postStatus($post->post_status), "post_type" => \get_post_type($post->ID), "total_reviews" => (int) $this->getReviewCount($post->ID), "avg_rating" => (float) $this->getAverageRating($post->ID), "stars" => $this->getStarCounts($post->ID), "category_wp_unique_ids" => $this->getCategoryIds($post_id)];
        return $data;
    }
    private function postStatus($status)
    {
        switch ($status) {
            case 'publish':
                return 1;
            case 'trash':
                return 2;
            default:
                return 3;
        }
    }
    private function getCategoryIds($post_id)
    {
        // Validate the post ID
        if (empty($post_id)) {
            return [];
        }
        // Get the post type
        $post_type = \get_post_type($post_id);
        // Determine the taxonomy: 'product_cat' for products, hierarchical taxonomy for others
        $taxonomy = $post_type === 'product' ? 'product_cat' : null;
        if (!$taxonomy) {
            $taxonomies = \get_object_taxonomies($post_type, 'objects');
            foreach ($taxonomies as $key => $taxonomy_obj) {
                if ($taxonomy_obj->hierarchical) {
                    $taxonomy = $key;
                    break;
                }
            }
        }
        // Retrieve category IDs or assign default if none are found
        $category_ids = [];
        if ($taxonomy) {
            $category_ids = \wp_get_post_terms($post_id, $taxonomy, ['fields' => 'ids']);
        }
        if (empty($category_ids)) {
            $category_ids = [0];
        }
        // Append the UID prefix to each category ID
        $uid = Client::getUid();
        $parent_category_ids = [];
        foreach ($category_ids as $category_id) {
            $parent_category_ids[] = $uid . '-' . $category_id;
        }
        return $parent_category_ids;
    }
    private function getStarCounts($post_id)
    {
        $check = \get_post_meta($post_id, 'rvx_star_count_1', \true);
        // Backward compatibility: If meta doesn't exist, calculate it now.
        if ($check === '' || $check === \false) {
            \ReviewX\CPT\CptAverageRating::update_average_rating($post_id);
        }
        return ["one" => (int) \get_post_meta($post_id, 'rvx_star_count_1', \true), "two" => (int) \get_post_meta($post_id, 'rvx_star_count_2', \true), "three" => (int) \get_post_meta($post_id, 'rvx_star_count_3', \true), "four" => (int) \get_post_meta($post_id, 'rvx_star_count_4', \true), "five" => (int) \get_post_meta($post_id, 'rvx_star_count_5', \true)];
    }
    private function enableCommentsReviews($post_id)
    {
        global $wpdb;
        // Validate post ID
        $post = \get_post($post_id);
        if (!$post) {
            return \false;
        }
        // Ensure the post type supports comments
        $post_type = $post->post_type;
        $supports = \post_type_supports($post_type, 'comments');
        if (!$supports) {
            // Dynamically add comment support for the post type
            \add_post_type_support($post_type, 'comments');
        }
        // Update the comment status in the database
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Direct update on posts table to open comments for a known post ID
        $updated = $wpdb->update(
            $wpdb->posts,
            ['comment_status' => 'open'],
            // Enable comments
            ['ID' => $post_id],
            // Match post ID
            ['%s'],
            // Data format for `comment_status`
            ['%d']
        );
        if ($updated === \false) {
            return \false;
        }
        // Clear WordPress cache for this post
        \clean_post_cache($post_id);
        return \true;
    }
    private function getReviewCount($post_id)
    {
        $count = \get_post_meta($post_id, 'rvx_total_reviews', \true);
        // Backward compatibility: If meta doesn't exist, calculate it now.
        if ($count === '' || $count === \false) {
            \ReviewX\CPT\CptAverageRating::update_average_rating($post_id);
            $count = \get_post_meta($post_id, 'rvx_total_reviews', \true);
        }
        return (int) $count;
    }
    private function getAverageRating($post_id)
    {
        $rating = \get_post_meta($post_id, 'rvx_avg_rating', \true);
        // Backward compatibility: If meta doesn't exist, calculate it now.
        if ($rating === '' || $rating === \false) {
            \ReviewX\CPT\CptAverageRating::update_average_rating($post_id);
            $rating = \get_post_meta($post_id, 'rvx_avg_rating', \true);
        }
        return (float) ($rating ?: 0.0);
    }
}
