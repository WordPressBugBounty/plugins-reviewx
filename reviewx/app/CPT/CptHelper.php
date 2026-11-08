<?php

namespace ReviewX\CPT;

use ReviewX\Rest\Controllers\CptController;
use ReviewX\Utilities\Auth\Client;
class CptHelper
{
    public const PRODUCT_FLAG_OPTION = 'rvx_product_reviews_enabled';
    /** WooCommerce is loaded and registers the product post type. */
    public static function woocommerceActive() : bool
    {
        return \class_exists('WooCommerce') && \post_type_exists('product');
    }
    /**
     * Product reviews (the WooCommerce "product" post type) can be switched off
     * from Reviews → Custom post types like any other type — never deleted.
     * Off = ReviewX stops rendering/intercepting on product pages and My
     * Account; data sync and moderation keep working (same contract as a
     * disabled CPT). Requires WooCommerce; without it the answer is always no.
     */
    public static function productReviewsEnabled() : bool
    {
        if (!self::woocommerceActive()) {
            return \false;
        }
        // Stored as '1'/'0': update_option() treats a boolean false like a missing
        // option and never writes it, so the flag could not be switched off.
        return \get_option(self::PRODUCT_FLAG_OPTION, '1') !== '0';
    }
    public static function setProductReviewsEnabled(bool $enabled) : void
    {
        \update_option(self::PRODUCT_FLAG_OPTION, $enabled ? '1' : '0', \true);
    }
    public function enabledCPT() : array
    {
        if (!Client::getSync()) {
            return [];
        }
        // Retrieve settings
        $data = \get_option('_rvx_cpt_settings');
        // Product is the built-in type; only enabled while WooCommerce is active
        // and the merchant has not switched product reviews off.
        $enabled_post_types = self::productReviewsEnabled() ? ['product' => 'product'] : [];
        // Validate data before processing
        if (\is_array($data) && isset($data['reviews']) && \is_array($data['reviews'])) {
            foreach ($data['reviews'] as $review) {
                if (isset($review['status'], $review['post_type']) && $review['status'] === 'Enabled' && $review['post_type'] !== 'product' && \post_type_exists($review['post_type']) && $review['post_type'] !== 'page') {
                    $enabled_post_types[\strtolower($review['post_type'])] = \strtolower($review['post_type']);
                }
            }
        }
        return \array_unique($enabled_post_types);
    }
    public function usedCPT($param = 'all')
    {
        if (!Client::getSync()) {
            return [];
        }
        $data = (new CptController())->customPostTypes($param);
        if (!isset($data) || !\is_array($data)) {
            return [];
        }
        // Transform the data
        $formattedData = [];
        foreach ($data as $item) {
            if (isset($item['slug'])) {
                $formattedData[$item['slug']] = $item['slug'];
            }
        }
        return $formattedData;
    }
    public function usedCPTOnSync($param = 'all')
    {
        $data = (new CptController())->customPostTypesOnSync($param);
        if (!isset($data) || !\is_array($data)) {
            return [];
        }
        // Transform the data
        $formattedData = [];
        foreach ($data as $item) {
            if (isset($item['slug'])) {
                $formattedData[$item['slug']] = $item['slug'];
            }
        }
        return $formattedData;
    }
    public function cptSettings() : array
    {
        if (!Client::getSync()) {
            return [];
        }
        // Retrieve settings with default as an empty array
        $data = \get_option('_rvx_cpt_settings', []);
        // Ensure the data is always an array
        return \is_array($data) ? $data : [];
    }
    public function cptSettingsOnSync() : array
    {
        // Retrieve settings with default as an empty array
        $data = \get_option('_rvx_cpt_settings', []);
        // Ensure the data is always an array
        return \is_array($data) ? $data : [];
    }
    public function getPublicCptList()
    {
        $args = array('public' => \true, '_builtin' => \false);
        $post_types = \get_post_types($args, 'objects');
        $result = array();
        if (!empty($post_types)) {
            foreach ($post_types as $post_type) {
                if ($post_type->name !== 'product') {
                    $result[] = array('name' => \ucfirst((string) ($post_type->labels->name ?? '')), 'slug' => \strtolower((string) ($post_type->name ?? '')));
                }
            }
        }
        // Add post type
        $result[] = array('name' => 'Post', 'slug' => 'post');
        return $result;
    }
}
