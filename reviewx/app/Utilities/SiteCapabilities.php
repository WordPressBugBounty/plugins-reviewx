<?php

namespace ReviewX\Utilities;

\defined('ABSPATH') || exit;
use ReviewX\Api\BaseApi;
use ReviewX\Api\SiteApi;
use ReviewX\CPT\CptHelper;
use ReviewX\Utilities\Auth\Client;
/**
 * What this site can do, and telling the SaaS about it.
 *
 * Review reminders and Discount for Review are built on WooCommerce orders.
 * The SaaS has no way to see whether WooCommerce is active or whether the
 * merchant switched product reviews off, so the plugin reports both and the
 * SaaS pauses those pipelines. Pushed on plugin/WooCommerce (de)activation,
 * on the product toggle, and at most once a day when the value drifts.
 */
class SiteCapabilities
{
    private const LAST_PUSH_OPTION = 'rvx_capabilities_last_push';
    public static function boot() : void
    {
        $self = new self();
        \add_action('activated_plugin', [$self, 'onPluginToggle']);
        \add_action('deactivated_plugin', [$self, 'onPluginToggle']);
        \add_action('init', [$self, 'pushIfDrifted'], 30);
    }
    public function woocommerceActive() : bool
    {
        return CptHelper::woocommerceActive();
    }
    public function productReviewsEnabled() : bool
    {
        return CptHelper::productReviewsEnabled();
    }
    public function orderEmailsAvailable() : bool
    {
        return $this->woocommerceActive() && $this->productReviewsEnabled();
    }
    /** null | 'woocommerce_inactive' | 'product_disabled' */
    public function reason() : ?string
    {
        if (!$this->woocommerceActive()) {
            return 'woocommerce_inactive';
        }
        if (!$this->productReviewsEnabled()) {
            return 'product_disabled';
        }
        return null;
    }
    /** Snapshot for the admin apps (first paint) and the REST endpoint. */
    public function toArray() : array
    {
        return ['woocommerce_active' => $this->woocommerceActive(), 'product_reviews_enabled' => $this->productReviewsEnabled(), 'order_emails_available' => $this->orderEmailsAvailable(), 'reason' => $this->reason()];
    }
    public function onPluginToggle($plugin) : void
    {
        if (\is_string($plugin) && \str_ends_with($plugin, 'woocommerce/woocommerce.php')) {
            // WooCommerce's classes may not be (un)loaded yet in this request; report on the next one.
            \delete_option(self::LAST_PUSH_OPTION);
        }
    }
    /** Daily drift check: cheap option compare, one request when something changed. */
    public function pushIfDrifted() : void
    {
        if (!Client::getSync() || \wp_doing_ajax() || \defined('REST_REQUEST') && \REST_REQUEST) {
            return;
        }
        $last = \get_option(self::LAST_PUSH_OPTION, []);
        $now = ['woocommerce_active' => $this->woocommerceActive(), 'product_reviews_enabled' => $this->productReviewsEnabled()];
        $fresh = \is_array($last) && isset($last['at']) && \time() - (int) $last['at'] < \DAY_IN_SECONDS;
        if ($fresh && ($last['value'] ?? null) === $now) {
            return;
        }
        $this->push();
    }
    /** Report to the SaaS (v2). A 404 means the SaaS is not upgraded yet — remembered as pushed to avoid hammering. */
    public function push() : bool
    {
        if (!Client::getSync()) {
            return \false;
        }
        $value = ['woocommerce_active' => $this->woocommerceActive(), 'product_reviews_enabled' => $this->productReviewsEnabled()];
        $code = 0;
        try {
            $response = (new SiteApi())->capabilities($value);
            $code = (int) $response->getStatusCode();
            $ok = BaseApi::isV2Missing($response) || $code === 200;
        } catch (\Throwable $e) {
            $ok = \false;
        }
        // A failed push is retried later, not on the next page view: pushIfDrifted() runs on
        // every front-end request, and a store the cloud refuses (inactive store, deactivated
        // plugin, rejected key) posted again on each one. 'at' is set back so the daily check
        // falls due after the retry delay; a changed value is still pushed straight away.
        $at = $ok ? \time() : \time() - \DAY_IN_SECONDS + self::retryDelay($code);
        \update_option(self::LAST_PUSH_OPTION, ['at' => $at, 'value' => $value], \false);
        return $ok;
    }
    /** Seconds until a failed push is tried again. */
    public static function retryDelay(int $code) : int
    {
        // Refused (inactive store, deactivated plugin, rejected key or payload): it will not
        // change by itself within minutes.
        if ($code >= 400 && $code < 500 && $code !== 408 && $code !== 429) {
            return \HOUR_IN_SECONDS;
        }
        // Unreachable, timed out, rate limited or a cloud error.
        return 15 * \MINUTE_IN_SECONDS;
    }
}
