<?php

namespace ReviewX\Services;

\defined("ABSPATH") || exit;
use ReviewX\Apiz\Http\Response;
use ReviewX\Api\CptApi;
use ReviewX\Utilities\Auth\Client;
class CptService
{
    /**
     * @return Response
     */
    /** v2 index (synthetic product row + toggle) with v1 fallback on an old SaaS. */
    public function cptGet()
    {
        $response = (new CptApi())->cptGetV2();
        if (\ReviewX\Api\BaseApi::isV2Missing($response)) {
            return (new CptApi())->cptGet();
        }
        return $response;
    }
    public function productStatusChange(array $data)
    {
        return (new CptApi())->productStatusChange($data);
    }
    public function cptStore($request)
    {
        $uid = ['wp_unique_id' => Client::getUid()];
        $data = \array_merge($request, $uid);
        return (new CptApi())->cptStore($data);
    }
    public function cptUpdate($data)
    {
        $uid = $data['uid'];
        return (new CptApi())->cptUpdate($data, $uid);
    }
    public function cptDelete($data)
    {
        return (new CptApi())->cptDelete($data);
    }
    public function cptStatusChange($data)
    {
        $uid = $data['uid'];
        return (new CptApi())->cptStatusChange($data, $uid);
    }
}
