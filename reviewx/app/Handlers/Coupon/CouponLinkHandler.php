<?php

namespace ReviewX\Handlers\Coupon;

\defined('ABSPATH') || exit;
/**
 * Applies the coupon from the "reward" email to the shopper's own cart.
 *
 * The email button opens `https://store.example/?rvx_coupon=CODE`. This runs in the shopper's browser
 * session on the store itself, so the cart session cookie is theirs (a call made from another site
 * could never set it). A coupon that cannot be applied yet, because the cart is empty, is kept in the
 * session and applied as soon as something is added to the cart.
 *
 * Only a coupon that already exists in WooCommerce is ever touched, WooCommerce does all the
 * validation (dates, limits, minimum spend) and shows its usual messages, and the redirect only
 * ever goes back to the same site.
 */
class CouponLinkHandler
{
    public const PARAM = 'rvx_coupon';
    public const SESSION_KEY = 'rvx_pending_coupon';
    public function register() : void
    {
        \add_action('wp_loaded', [$this, 'capture'], 20);
        \add_action('woocommerce_add_to_cart', [$this, 'applyPending'], 20);
    }
    /** Read the code from the link, apply or remember it, then drop it from the address. */
    public function capture() : void
    {
        // A coupon link from a review email: no form, so no nonce. The code is only ever
        // applied if it names an existing coupon, and WooCommerce checks its own rules.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if (!isset($_GET[self::PARAM]) || \is_admin() || \wp_doing_ajax() || \defined('REST_REQUEST') && \REST_REQUEST) {
            return;
        }
        if (!$this->woocommerceReady()) {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $raw = \is_string($_GET[self::PARAM]) ? \sanitize_text_field(\wp_unslash($_GET[self::PARAM])) : '';
        $code = $this->cleanCode($raw);
        if ($code !== '' && $this->couponExists($code)) {
            // Make sure the visitor has a cart session cookie before anything is stored in it
            if (!WC()->session->has_session()) {
                WC()->session->set_customer_session_cookie(\true);
            }
            if (!WC()->cart->is_empty()) {
                $this->apply($code);
            } else {
                WC()->session->set(self::SESSION_KEY, $code);
                \wc_add_notice(\sprintf(
                    /* translators: %s: coupon code */
                    \__('Your coupon %s is saved. It is applied when you add something to your cart.', 'reviewx'),
                    '"' . \esc_html($code) . '"'
                ), 'success');
            }
        }
        // Back to the same page without the code (same site only)
        \wp_safe_redirect(\remove_query_arg(self::PARAM));
        exit;
    }
    /** Apply a coupon that was waiting for the cart to have something in it. */
    public function applyPending() : void
    {
        if (!$this->woocommerceReady() || !WC()->session) {
            return;
        }
        $code = WC()->session->get(self::SESSION_KEY);
        if (!$code || WC()->cart->is_empty()) {
            return;
        }
        WC()->session->__unset(self::SESSION_KEY);
        $this->apply((string) $code);
    }
    private function apply(string $code) : void
    {
        if (!WC()->cart->has_discount($code)) {
            // WooCommerce checks the coupon and adds its own success or error message
            WC()->cart->apply_coupon($code);
        }
    }
    private function couponExists(string $code) : bool
    {
        return \function_exists('wc_get_coupon_id_by_code') && \wc_get_coupon_id_by_code($code) > 0;
    }
    private function cleanCode($value) : string
    {
        if (!\is_string($value)) {
            return '';
        }
        $code = \function_exists('wc_format_coupon_code') ? \wc_format_coupon_code(\sanitize_text_field($value)) : '';
        return \strlen($code) <= 64 ? $code : '';
    }
    private function woocommerceReady() : bool
    {
        if (!\function_exists('WC') || !\class_exists('WooCommerce')) {
            return \false;
        }
        if (!WC()->cart && \function_exists('wc_load_cart')) {
            \wc_load_cart();
        }
        return (bool) (WC()->cart && WC()->session);
    }
}
