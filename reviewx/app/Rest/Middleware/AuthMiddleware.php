<?php

namespace ReviewX\Rest\Middleware;

\defined("ABSPATH") || exit;
use Exception;
use WP_REST_Request;
use ReviewX\Utilities\Auth\WpUser;
use ReviewX\Utilities\Auth\Client;
use ReviewX\Firebase\JWT\JWT;
use ReviewX\Firebase\JWT\Key;
class AuthMiddleware
{
    /**
     * Determine if the current request is authorized.
     *
     * Authorization is granted if:
     * User is logged in AND has sufficient capabilities.
     * Or if user has a valid JWT Bearer token
     *
     * @param WP_REST_Request $request
     * @return bool
     */
    public function handle(WP_REST_Request $request) : bool
    {
        // Validate by WP User
        // Checked at request time, not from the state cached at rest_api_init: by now
        // WordPress has dropped a cookie session that came without a valid REST nonce,
        // so a cross-site request can no longer act as the logged-in admin (CSRF).
        if (\is_user_logged_in() && (\current_user_can('manage_options') || \current_user_can('edit_others_posts') || \current_user_can('manage_woocommerce'))) {
            return \true;
        }
        // Validate by Bearer Token
        $clientUid = Client::getUid();
        $secret = Client::getSecret();
        if (empty($clientUid) || empty($secret)) {
            return \false;
        }
        $headers = $request->get_headers();
        $authHeader = isset($headers['authorization'][0]) ? \trim($headers['authorization'][0]) : '';
        if (!$authHeader || !\preg_match('/Bearer\\s+(.*)$/i', $authHeader, $matches)) {
            return \false;
        }
        $token = $matches[1];
        try {
            $decoded = JWT::decode($token, new Key($secret, 'HS256'));
            // Check UID binding
            if (empty($decoded->uid) || $decoded->uid !== $clientUid) {
                return \false;
            }
            return \true;
        } catch (Exception $e) {
            return \false;
        }
    }
}
