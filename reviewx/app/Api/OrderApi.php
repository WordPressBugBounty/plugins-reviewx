<?php

namespace ReviewX\Api;

use ReviewX\Apiz\Http\Response;
use Exception;
class OrderApi extends \ReviewX\Api\BaseApi
{
    /**
     * Paginated orders list (with review-request status) for the Orders tab.
     *
     * @param array $params
     * @return Response
     * @throws Exception
     */
    public function getOrders(array $params = []) : Response
    {
        $query = !empty($params) ? '?' . \http_build_query($params) : '';
        return $this->get('orders' . $query);
    }
    /**
     * @param array $data
     * @return Response
     * @throws Exception
     */
    public function create(array $data) : Response
    {
        return $this->withJson($data)->post('orders/store');
    }
    /**
     * @param array $data
     * @param $uid
     * @return Response
     * @throws Exception
     */
    public function update(array $data, $uid) : Response
    {
        return $this->withJson($data)->put('orders/' . $uid . '/update');
    }
    /**
     * @param array $data
     * @param $uid
     * @return Response
     * @throws Exception
     */
    public function changeStatus(array $data, $uid) : Response
    {
        return $this->withJson($data)->put('orders/' . $uid . '/change/status');
    }
    /**
     * @param array $data
     * @param $uid
     * @return Response
     * @throws Exception
     */
    public function changeBulkStatus(array $data) : Response
    {
        return $this->withJson($data)->post('orders/bulk/change/status');
    }
    /**
     * @param $uid
     * @return Response
     * @throws Exception
     */
    public function delete($uid) : Response
    {
        // parent::, not $this->: this method shadows the HTTP verb, so calling
        // $this->delete() here recursed until PHP ran out of stack — deleting an order
        // on a cloud without live sync v2 crashed the request.
        return parent::delete('orders/' . $uid);
    }
}
