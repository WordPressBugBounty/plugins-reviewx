<?php

namespace ReviewX\Handlers;

use ReviewX\Api\UserApi;
use ReviewX\Utilities\Auth\Client;
use ReviewX\WPDrill\Response;
class UserDeleteHandler
{
    public function __construct()
    {
    }
    public function __invoke($user_id)
    {
        // Sync\Dispatcher owns this change when the cloud serves the live sync of
        // API v2; this handler keeps its API v1 call for clouds that do not.
        if (\ReviewX\Sync\Dispatcher::handlesLive()) {
            return;
        }
        $id = Client::getUid() . '-' . $user_id;
        $response = (new UserApi())->remove($id);
        if ($response->getStatusCode() !== Response::HTTP_OK) {
            return \false;
        }
    }
}
