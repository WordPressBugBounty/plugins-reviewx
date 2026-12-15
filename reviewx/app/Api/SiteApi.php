<?php

namespace ReviewX\Api;

use ReviewX\Apiz\Http\Response;
/**
 * Site-level v2 calls (plugin 3.0+). Old SaaS builds answer 404; callers
 * treat that as "not supported yet" and carry on.
 */
class SiteApi extends \ReviewX\Api\BaseApi
{
    /** Called before a store is connected, or for a store that moved; see BaseApi. */
    protected bool $requiresConnection = \false;
    /** @param array{woocommerce_active?: bool, product_reviews_enabled?: bool} $data */
    public function capabilities(array $data) : Response
    {
        return $this->v2()->withJson($data)->post('site/capabilities');
    }
    /**
     * This site now runs on another domain (see SiteMove). Sent once per move, so the
     * portal can show it on the store.
     *
     * @param array{domain: string, url: string} $data
     */
    public function moved(array $data) : Response
    {
        return $this->withJson($data)->post('site/moved');
    }
    /**
     * The admin agreed to start over on the new domain: new cloud site and license key,
     * old site marked duplicate and deleted.
     *
     * @param array{domain: string, url: string, site_locale?: string, confirm: bool} $data
     */
    public function relocate(array $data) : Response
    {
        return $this->withJson($data)->post('site/relocate');
    }
}
