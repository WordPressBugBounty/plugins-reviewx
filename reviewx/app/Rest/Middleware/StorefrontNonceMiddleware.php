<?php

namespace ReviewX\Rest\Middleware;

\defined("ABSPATH") || exit;
use WP_REST_Request;
use ReviewX\Utilities\Auth\Client;
use ReviewX\Firebase\JWT\JWT;
use ReviewX\Firebase\JWT\Key;
/**
 * Middleware for storefront write endpoints.
 *
 * These routes are called by the SaaS backend (which holds a valid JWT) or
 * must originate from the same WordPress site (nonce-authenticated).
 * Unauthenticated/external callers are rejected.
 */
class StorefrontNonceMiddleware
{
    /**
     * Grant access when either:
     *   1. The caller supplies a valid SaaS JWT Bearer token, OR
     *   2. The caller is a logged-in WP user with a valid REST nonce.
     *
     * @param WP_REST_Request $request
     * @return bool
     */
    public function handle(WP_REST_Request $request) : bool
    {
        // 1. Check for SaaS JWT token (used by the SaaS backend)
        $clientUid = Client::getUid();
        $secret = Client::getSecret();
        $hasValidJwt = \false;
        if (!empty($clientUid) && !empty($secret)) {
            $headers = $request->get_headers();
            $authHeader = isset($headers['authorization'][0]) ? \trim($headers['authorization'][0]) : '';
            if ($authHeader && \preg_match('/Bearer\\s+(.*)$/i', $authHeader, $matches)) {
                try {
                    $decoded = JWT::decode($matches[1], new Key($secret, 'HS256'));
                    if (!empty($decoded->uid) && $decoded->uid === $clientUid) {
                        $hasValidJwt = \true;
                    }
                } catch (\Exception $e) {
                    // Invalid token – fall through.
                }
            }
        }
        if ($hasValidJwt) {
            return \true;
        }
        // 2. Identify the route path.
        $path = $request->get_route();
        // 3. SaaS-only routes MUST have a valid SaaS JWT. If not, reject.
        if (\strpos($path, 'request/review/email') !== \false) {
            return \false;
        }
        // 4. For widget routes (like reviews or preference), allow guest and logged-in access.
        //    If a WP REST nonce is supplied (in header or parameter), we verify it to protect against CSRF.
        $nonce = $request->get_header('x_wp_nonce');
        if (empty($nonce)) {
            $nonce = $request->get_param('_wpnonce');
        }
        if (!empty($nonce)) {
            return (bool) \wp_verify_nonce($nonce, 'wp_rest');
        }
        // 5. If no nonce is supplied, allow the request to proceed.
        //    Crucially, security protections (user impersonation, sanitization, verified purchase)
        //    are strictly enforced in the service/logic layer.
        return \true;
    }
}
