<?php

namespace ReviewX\Rest\Controllers;

\defined("ABSPATH") || exit;
use ReviewX\Services\UserServices;
use ReviewX\Utilities\Helper;
use ReviewX\WPDrill\Contracts\InvokableContract;
use ReviewX\WPDrill\Response;
class UserController implements InvokableContract
{
    protected UserServices $userServices;
    /**
     *
     */
    public function __construct()
    {
        $this->userServices = new UserServices();
    }
    /**
     * @return void
     */
    public function __invoke()
    {
    }
    /**
     * @return Response
     */
    public function getUser()
    {
        return $this->userServices->getUser();
    }
    /**
     * Live customer search, sourced from the SaaS customer database
     * (includes guest checkouts, not just WP user accounts).
     *
     * @return Response
     */
    public function selectable($request)
    {
        $resp = $this->userServices->getSelectableCustomers($request->get_params());
        return Helper::getApiResponse($resp);
    }
}
