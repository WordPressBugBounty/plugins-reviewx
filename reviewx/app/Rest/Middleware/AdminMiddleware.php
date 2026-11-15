<?php

namespace ReviewX\Rest\Middleware;

\defined("ABSPATH") || exit;
use WP_REST_Request;
/**
 * Support/debug routes (logs, sync dumps, manual sync).
 *
 * These used to pass when the `uid` query parameter matched the site uid. The uid is
 * public (it is part of every review id the storefront sends to the browser), so the
 * routes were open to anyone. They now need a logged-in administrator, checked at
 * request time so WordPress's REST nonce rule applies, or a valid ReviewX Cloud token.
 */
class AdminMiddleware
{
    public function handle(WP_REST_Request $request) : bool
    {
        if (\is_user_logged_in() && \current_user_can('manage_options')) {
            return \true;
        }
        return (new \ReviewX\Rest\Middleware\AuthSaasMiddleware())->handle($request);
    }
}
