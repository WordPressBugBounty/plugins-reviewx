<?php

namespace ReviewX\Api;

\defined('ABSPATH') || exit;
/** Questions and settings of the owner's earlier stores, offered to this store (see StoreTransfers). */
class StoreTransferApi extends \ReviewX\Api\BaseApi
{
    public function __construct(float $timeout = 6.0)
    {
        $this->config['timeout'] = $timeout;
        $this->config['connect_timeout'] = \min(4.0, $timeout);
        parent::__construct();
    }
    public function list()
    {
        return $this->get('site/transfers');
    }
    /** @param array{decision: string, include_settings?: bool} $data */
    public function decide(string $uid, array $data)
    {
        return $this->withJson($data)->post('site/transfers/' . \rawurlencode($uid));
    }
}
