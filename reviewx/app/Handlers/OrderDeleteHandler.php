<?php

namespace ReviewX\Handlers;

use ReviewX\Api\OrderApi;
use ReviewX\Utilities\Auth\Client;
use ReviewX\WPDrill\Response;
class OrderDeleteHandler
{
    public function __construct()
    {
    }
    public function __invoke($order_id)
    {
        // Sync\Dispatcher owns this change when the cloud serves the live sync of
        // API v2; this handler keeps its API v1 call for clouds that do not.
        if (\ReviewX\Sync\Dispatcher::handlesLive()) {
            return;
        }
        $order = \wc_get_order($order_id);
        if (!$order) {
            return;
        }
        $uid = Client::getUid() . '-' . $order_id;
        $response = (new OrderApi())->delete($uid);
        if ($response->getStatusCode() !== Response::HTTP_OK) {
            return \false;
        }
    }
}
