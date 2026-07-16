<?php

namespace ReviewX\Api;

use ReviewX\Apiz\Http\Response;
class DiscountApi extends \ReviewX\Api\BaseApi
{
    /**
     * @return Response
     * @throws \Exception
     */
    public function getDiscount() : Response
    {
        return $this->get('discount');
    }
    public function couponCodes() : Response
    {
        return $this->get('discount/coupon-codes');
    }
    /**
     * @return Response
     * @throws \Exception
     */
    public function discountSetting() : Response
    {
        return $this->get('discount/settings');
    }
    /**
     * @return Response
     * @throws \Exception
     */
    public function discountSettingsSave($data) : Response
    {
        return $this->withJson($data)->post('discount/settings');
    }
    public function saveDiscount($data) : Response
    {
        return $this->withJson($data)->post('discount');
    }
    public function couponSync($data) : Response
    {
        return $this->withJson($data)->post('discount/coupon-sync');
    }
    public function deleteCouponCode($data) : Response
    {
        return $this->withJson($data)->post('discount/coupon-codes/delete');
    }
    public function deleteDiscountSync($data) : Response
    {
        return $this->withJson($data)->post('discount/delete');
    }
    public function discountTemplateGet() : Response
    {
        return $this->get('discount/template');
    }
    public function discountTemplatePost($data) : Response
    {
        return $this->withJson($data)->post('discount/template');
    }
    public function discountMessage($data) : Response
    {
        return $this->withJson($data)->post('discount/message');
    }
    public function discountEmails(array $params = []) : Response
    {
        $url = 'discount/emails';
        if (!empty($params)) {
            $url .= '?' . \http_build_query($params);
        }
        return $this->get($url);
    }
    public function manualSendDiscountEmail(array $data) : Response
    {
        return $this->withJson($data)->post('discount/manual-send');
    }
}
