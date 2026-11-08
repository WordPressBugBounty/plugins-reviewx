<?php

namespace ReviewX\Rest\Controllers;

\defined("ABSPATH") || exit;
use ReviewX\Services\DashboardServices;
use ReviewX\Utilities\Helper;
use Throwable;
use ReviewX\WPDrill\Contracts\InvokableContract;
use ReviewX\WPDrill\Response;
class DashboardController implements InvokableContract
{
    protected $dashboardServices;
    /**
     *
     */
    public function __construct(DashboardServices $dashboardServices)
    {
        $this->dashboardServices = $dashboardServices;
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
    public function insight()
    {
        $resp = $this->dashboardServices->insight();
        // Keep the WordPress dashboard widget showing the same totals as this screen.
        if (\is_object($resp) && $resp->getStatusCode() >= 200 && $resp->getStatusCode() < 300) {
            $data = $resp->getApiData();
            \ReviewX\Handlers\Dashboard\AdminDashboardWidget::rememberInsight(\is_array($data) ? $data['aggregations'] ?? null : null);
        }
        return Helper::getApiResponse($resp);
    }
    /**
     * @return Response
     */
    public function requestEmail()
    {
        $resp = $this->dashboardServices->requestEmail();
        return Helper::getApiResponse($resp);
    }
    /**
     * Orders list (with review-request status) for the Review Reminder "Orders" tab.
     *
     * @param $request
     * @return Response
     */
    public function orders($request)
    {
        $resp = $this->dashboardServices->orders($request->get_params());
        return Helper::getApiResponse($resp);
    }
    /**
     * @return \WPDrill\Response
     */
    public function requestUserData()
    {
        try {
            $response = $this->dashboardServices->requestUserData();
            return Helper::rvxApi($response)->success('Site data Retrieved Successfully');
        } catch (Throwable $e) {
            return Helper::rvxApi(['error' => $e->getMessage()])->fails('Site data Retrieval Failed', $e->getCode());
        }
    }
    /**
     * @param $request
     * @return Response
     */
    public function chart($request)
    {
        $resp = $this->dashboardServices->chart($request->get_params());
        return Helper::getApiResponse($resp);
    }
}
