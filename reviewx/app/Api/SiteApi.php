<?php

namespace ReviewX\Api;

use ReviewX\Apiz\Http\Response;
/**
 * Site-level v2 calls (plugin 3.0+). Old SaaS builds answer 404; callers
 * treat that as "not supported yet" and carry on.
 */
class SiteApi extends \ReviewX\Api\BaseApi
{
    /** @param array{woocommerce_active?: bool, product_reviews_enabled?: bool} $data */
    public function capabilities(array $data) : Response
    {
        return $this->v2()->withJson($data)->post('site/capabilities');
    }
}
