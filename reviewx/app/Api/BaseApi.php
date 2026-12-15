<?php

namespace ReviewX\Api;

use ReviewX\Apiz\AbstractApi;
use ReviewX\Services\ReachabilityService;
use ReviewX\Utilities\Auth\Client;
use ReviewX\Utilities\Helper;
#[\AllowDynamicProperties]
class BaseApi extends AbstractApi
{
    protected $response = \ReviewX\Api\ApiResponse::class;
    protected array $config = ['http_errors' => \false, 'timeout' => 60.0, 'connect_timeout' => 15.0];
    /**
     * Whether this client's calls need the store's token. AuthApi and SiteApi turn it off:
     * connecting, the reachability check and the move report run before a store is connected
     * (or after it was disconnected) and the cloud answers them without one.
     */
    protected bool $requiresConnection = \true;
    public function __construct($request = null)
    {
        $verify = \true;
        if (\defined('ABSPATH') && \defined('WPINC') && \file_exists(\ABSPATH . \WPINC . '/certificates/ca-bundle.crt')) {
            $verify = \ABSPATH . \WPINC . '/certificates/ca-bundle.crt';
        }
        $this->config['verify'] = \apply_filters('reviewx_saas_ssl_verify', $verify);
        parent::__construct($request);
    }
    /*
     * Transport failures (DNS, connect or TLS timeout, reset) arrive as exceptions:
     * `http_errors => false` only covers responses the cloud actually sent. Left
     * uncaught, one slow handshake fataled whatever called the API — a REST request,
     * a cron job, a page load — even where the caller already handled a failed
     * status. Every verb now turns them into a 503 response instead, so the
     * existing `getStatusCode()` checks throughout the plugin see an ordinary failure.
     */
    protected function get(string $uri)
    {
        return $this->guard('GET', $uri, fn() => parent::get($uri));
    }
    protected function post(string $uri)
    {
        return $this->guard('POST', $uri, fn() => parent::post($uri));
    }
    protected function put(string $uri)
    {
        return $this->guard('PUT', $uri, fn() => parent::put($uri));
    }
    protected function patch(string $uri)
    {
        return $this->guard('PATCH', $uri, fn() => parent::patch($uri));
    }
    protected function delete(string $uri)
    {
        return $this->guard('DELETE', $uri, fn() => parent::delete($uri));
    }
    /**
     * @param callable $send
     * @return mixed
     */
    private function guard(string $method, string $uri, callable $send)
    {
        // A site copied to another domain still holds the old site's credentials. Nothing
        // may reach the old cloud site from here except the move report and the resync.
        if (\ReviewX\Utilities\SiteMove::isMoved() && !\ReviewX\Utilities\SiteMove::allowsUri($uri)) {
            return $this->siteMovedResponse();
        }
        // A store that is not connected has no token to send (Helper::getAuthToken() is empty
        // on the same check), and the cloud refuses every such call with 426. Sync hooks fired
        // those refused calls on each order, customer and product change. The same 426 is
        // answered here instead, so callers behave exactly as before, without the request.
        // Storefront endpoints are public and keep going out.
        if ($this->requiresConnection && !Client::has() && !self::isPublicUri($uri)) {
            return $this->notConnectedResponse();
        }
        try {
            $response = $send();
            self::noteSiteKeyState($response);
            return $response;
        } catch (\ReviewX\GuzzleHttp\Exception\TransferException $e) {
            // TransferException covers ConnectException and a RequestException that
            // never received a response. A response-bearing error cannot reach here
            // because http_errors is off.
            return $this->unreachableResponse($method, $uri, $e);
        }
    }
    /**
     * The cloud answers 401 `site_key_missing` when it no longer holds this store's key
     * (older clouds wiped it on uninstall). Remember it, so wp-admin can ask the merchant
     * to reconnect; clear it again on the next successful call.
     */
    private static function noteSiteKeyState($response) : void
    {
        if (!\is_object($response) || !\method_exists($response, 'getStatusCode')) {
            return;
        }
        $code = (int) $response->getStatusCode();
        if ($code === 401) {
            $body = \json_decode((string) $response, \true);
            if (($body['data']['error'] ?? null) === 'site_key_missing') {
                \update_option('rvx_site_key_missing', 1, \false);
            }
        } elseif ($code >= 200 && $code < 300 && \get_option('rvx_site_key_missing')) {
            \delete_option('rvx_site_key_missing');
        }
    }
    /**
     * One line per outage, not per request: the admin app polls every few seconds, so
     * a cloud blip used to write a line for every poll. The logged path comes from the
     * failed request itself — getPrefix() always says v1, even for calls made through
     * v2(), and dropped the slash between prefix and path.
     */
    private function logUnreachable(string $method, string $uri, \Throwable $e) : void
    {
        if (!\function_exists('error_log') || \get_transient('rvx_cloud_unreachable_logged')) {
            return;
        }
        \set_transient('rvx_cloud_unreachable_logged', 1, \MINUTE_IN_SECONDS);
        $path = $this->getPrefix() . '/' . \ltrim($uri, '/');
        if (\method_exists($e, 'getRequest')) {
            $requestUri = $e->getRequest()->getUri();
            $path = $requestUri->getPath() . ($requestUri->getQuery() !== '' ? '?' . $requestUri->getQuery() : '');
        }
        // No stack trace: this is an outage signal, not a bug.
        \ReviewX\Utilities\Helper::rvxLog(\sprintf('ReviewX Cloud unreachable (%s %s): %s - further failures in the next minute are not logged.', $method, $path, $e->getMessage()));
    }
    private function siteMovedResponse()
    {
        $body = (string) \wp_json_encode(['status' => 'ERROR', 'code' => 409, 'message' => \__('ReviewX is paused because this site moved to a new domain. Resync it from the ReviewX dashboard.', 'reviewx'), 'data' => ['reason' => 'site_moved']]);
        $responseClass = $this->response;
        return new $responseClass($this->request, new \ReviewX\GuzzleHttp\Psr7\Response(409, ['Content-Type' => 'application/json', 'X-Reviewx-Site-Moved' => '1'], $body));
    }
    /** Storefront endpoints are served without a store token. */
    private static function isPublicUri(string $uri) : bool
    {
        return \strpos(\ltrim($uri, '/'), 'storefront/') === 0;
    }
    /** The cloud's own answer to a call without a token (JwtAuthMiddleware), made locally. */
    private function notConnectedResponse()
    {
        $message = 'Please update ReviewX plugin to the latest version to continue.';
        $body = (string) \wp_json_encode(['error' => $message, 'message' => $message, 'data' => ['error' => $message, 'message' => $message]]);
        $responseClass = $this->response;
        return new $responseClass($this->request, new \ReviewX\GuzzleHttp\Psr7\Response(426, ['Content-Type' => 'application/json', 'X-Reviewx-Not-Connected' => '1'], $body));
    }
    private function unreachableResponse(string $method, string $uri, \Throwable $e)
    {
        $reason = $e instanceof \ReviewX\GuzzleHttp\Exception\ConnectException ? 'network' : 'transport';
        $this->logUnreachable($method, $uri, $e);
        $body = (string) \wp_json_encode(['status' => 'ERROR', 'code' => 503, 'message' => \__('ReviewX Cloud could not be reached. Please try again in a moment.', 'reviewx'), 'data' => ['reason' => $reason]]);
        $responseClass = $this->response;
        return new $responseClass($this->request, new \ReviewX\GuzzleHttp\Psr7\Response(503, ['Content-Type' => 'application/json', 'X-Reviewx-Offline' => '1'], $body));
    }
    /**
     * @return string
     */
    public function getBaseUrl() : string
    {
        if (Helper::plugin()->isProduction()) {
            return "https://api.reviewx.io";
        }
        return "https://api-dev.reviewx.io";
    }
    /**
     * @return string
     */
    public function getPrefix() : string
    {
        return '/admin/api/v1';
    }
    /**
     * Switch API prefix to /admin/api/v2 for v2 endpoints.
     *
     * @return self
     */
    public function v2() : self
    {
        $clone = clone $this;
        if ($this->request) {
            $clone->request = clone $this->request;
        }
        $clone->setPrefix('/admin/api/v2');
        return $clone;
    }
    /**
     * Check if a v2 endpoint is missing on the SaaS backend (returns 404).
     *
     * @param mixed $response
     * @return bool
     */
    public static function isV2Missing($response) : bool
    {
        if (!$response) {
            return \false;
        }
        if (\is_object($response) && \method_exists($response, 'getStatusCode')) {
            return (int) $response->getStatusCode() === 404;
        }
        return \false;
    }
    /**
     * @return array
     */
    public function getDefaultHeaders() : array
    {
        return ['Accept' => 'application/json', 'Authorization' => 'Bearer ' . Helper::getAuthToken(), 'X-Reachability-Pass' => (new ReachabilityService())->getPass(), 'X-url' => \home_url(), 'X-Domain' => Helper::getWpDomainNameOnly(), 'X-Theme' => \wp_get_theme()->get('Name'), 'X-Site-Locale' => \get_locale(), 'X-Request-Id' => \sha1(\time() . Client::getUid()), 'X-Wp-Version' => \get_bloginfo("version"), 'X-Reviewx-Version' => REVIEWX_VERSION, 'X-Environment' => Helper::plugin()->isProduction() ? 'production' : 'development'];
    }
}
