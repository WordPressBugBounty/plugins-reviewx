<?php

namespace ReviewX\Api;

use ReviewX\Apiz\AbstractApi;
use ReviewX\Services\ReachabilityService;
use ReviewX\Utilities\Auth\Client;
use ReviewX\Utilities\Helper;
class BaseApi extends AbstractApi
{
    protected $response = \ReviewX\Api\ApiResponse::class;
    protected array $config = ['http_errors' => \false, 'timeout' => 60.0, 'connect_timeout' => 15.0];
    public function __construct($request = null)
    {
        $verify = \true;
        if (\defined('ABSPATH') && \defined('WPINC') && \file_exists(\ABSPATH . WPINC . '/certificates/ca-bundle.crt')) {
            $verify = \ABSPATH . WPINC . '/certificates/ca-bundle.crt';
        }
        $this->config['verify'] = \apply_filters('reviewx_saas_ssl_verify', $verify);
        parent::__construct($request);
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
     * @return array
     */
    public function getDefaultHeaders() : array
    {
        return ['Accept' => 'application/json', 'Authorization' => 'Bearer ' . Helper::getAuthToken(), 'X-Reachability-Pass' => (new ReachabilityService())->getPass(), 'X-url' => \home_url(), 'X-Domain' => Helper::getWpDomainNameOnly(), 'X-Theme' => \wp_get_theme()->get('Name'), 'X-Site-Locale' => \get_locale(), 'X-Request-Id' => \sha1(\time() . Client::getUid()), 'X-Wp-Version' => \get_bloginfo("version"), 'X-Reviewx-Version' => REVIEWX_VERSION, 'X-Environment' => Helper::plugin()->isProduction() ? 'production' : 'development'];
    }
}
