<?php

namespace ReviewX\Api;

use ReviewX\Apiz\Http\Response;
use Exception;
class AuthApi extends \ReviewX\Api\BaseApi
{
    /** Called before a store is connected, or for a store that moved; see BaseApi. */
    protected bool $requiresConnection = \false;
    /**
     * @param array $data
     * @return Response
     * @throws Exception
     */
    public function login(array $data) : Response
    {
        return $this->withJson($data)->post('login');
    }
    /**
     * @param array $data
     * @return Response
     * @throws Exception
     */
    public function register(array $data) : Response
    {
        return $this->withJson($data)->post('register');
    }
    /**
     * Ask the SaaS to verify this site is reachable from the public internet.
     *
     * @param array $data
     * @return Response
     * @throws Exception
     */
    public function reachability(array $data) : Response
    {
        return $this->withJson($data)->post('site/reachability');
    }
    /**
     * @param array $data
     * @return Response
     * @throws Exception
     */
    public function licenseLogin(array $data) : Response
    {
        return $this->withJson($data)->post('/login/key');
    }
    /**
     * @param array $data
     * @return Response
     * @throws Exception
     */
    public function forgetPassword(array $data) : Response
    {
        return $this->withJson($data)->post('forget-password');
    }
    /**
     * @param array $data
     * @return Response
     * @throws Exception
     */
    public function resetPassword(array $data) : Response
    {
        return $this->withJson($data)->post('reset-password');
    }
    public function changePluginStatus(array $data) : Response
    {
        return $this->withJson($data)->post('/plugin/change-status');
    }
}
