<?php

namespace ReviewX\Api;

\defined('ABSPATH') || exit;
/**
 * Questions & answers. The cloud holds the only copy; everything here is a live call.
 * Reads made while a shopper waits get a short limit (see Qa\Snapshots for what is shown
 * when the cloud does not answer in time).
 */
class QaApi extends \ReviewX\Api\BaseApi
{
    public const QUICK = 2.0;
    public function __construct(float $timeout = 15.0)
    {
        $this->config['timeout'] = $timeout;
        $this->config['connect_timeout'] = \min(5.0, $timeout);
        parent::__construct();
    }
    public function fetch(string $path, array $query = [])
    {
        return $this->v2()->get('qa/' . $path . ($query ? '?' . \http_build_query($query) : ''));
    }
    public function send(string $path, array $data = [])
    {
        return $this->v2()->withJson($data)->post('qa/' . $path);
    }
    public function change(string $path, array $data)
    {
        return $this->v2()->withJson($data)->put('qa/' . $path);
    }
}
