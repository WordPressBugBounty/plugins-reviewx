<?php

namespace ReviewX\Api;

use ReviewX\Apiz\Http\Response;
use Exception;
class CptApi extends \ReviewX\Api\BaseApi
{
    /**
     * @param $id
     * @return Response
     * @throws Exception
     */
    public function cptGet() : Response
    {
        return $this->get('custom-post-type');
    }
    /**
     * @param array $data
     * @return Response
     * @throws Exception
     */
    public function cptStore(array $data) : Response
    {
        return $this->withJson($data)->post('custom-post-type/store');
    }
    /**
     * @param $id
     * @return mixed
     * @throws Exception
     */
    public function cptDelete($id)
    {
        return $this->delete('custom-post-type/' . $id['uid']);
    }
    /**
     * @param array $data
     * @param $uid
     * @return Response
     * @throws Exception
     */
    public function cptUpdate(array $data, $uid) : Response
    {
        $url = 'custom-post-type/' . $uid . '/update';
        return $this->withJson($data)->put($url);
    }
    /**
     * @param array $data
     * @param $uid
     * @return Response
     * @throws Exception
     */
    /** v2 index: includes the synthetic built-in "product" row. 404 on an old SaaS. */
    public function cptGetV2() : Response
    {
        return $this->v2()->get('custom-post-type');
    }
    /** v2: enable/disable product reviews (sites.product_reviews_enabled). */
    public function productStatusChange(array $data) : Response
    {
        return $this->v2()->withJson($data)->put('custom-post-type/product/status-change');
    }
    public function cptStatusChange(array $data, $uid) : Response
    {
        $url = 'custom-post-type/' . $uid . '/status-change';
        return $this->withJson($data)->put($url);
    }
}
