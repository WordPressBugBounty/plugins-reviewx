<?php

namespace ReviewX\Api;

use ReviewX\Apiz\Http\Response;
use ReviewX\Utilities\Auth\Client;
class SettingApi extends \ReviewX\Api\BaseApi
{
    public function getApiReviewSettings($data) : Response
    {
        $url = 'reviews/settings/get';
        if (isset($data['cpt_type'])) {
            return $this->get($url . '?cpt_type=' . $data['cpt_type']);
        }
        return $this->get($url);
    }
    public function getApiWidgetSettings() : Response
    {
        return $this->get('settings/widget/get');
    }
    public function userCurrentPlan() : Response
    {
        return $this->get('user/current/plan');
    }
    public function getLocalSettings($post_type = null) : Response
    {
        $uid = Client::getUid();
        if ($post_type === null) {
            $post_type = 'product';
        }
        return $this->get('storefront/' . $uid . '/widgets/settings?cpt_type=' . $post_type);
    }
    public function getApiGeneralSettings() : Response
    {
        return $this->get('settings/general/get');
    }
    public function saveApiGeneralSettings($data) : Response
    {
        $url = 'settings/general/save';
        if (isset($data['is_default'])) {
            return $this->withJson($data)->post($url . '?is_default=' . $data['is_default']);
        }
        return $this->withJson($data)->post($url);
    }
    public function getApiSecuritySettings() : Response
    {
        return $this->get('settings/security/get');
    }
    public function saveApiSecuritySettings($data) : Response
    {
        $url = 'settings/security/save';
        if (isset($data['is_default'])) {
            return $this->withJson($data)->post($url . '?is_default=' . $data['is_default']);
        }
        return $this->withJson($data)->post($url);
    }
    public function saveApiReviewSettings($data)
    {
        $url = 'reviews/settings/save';
        if (isset($data['is_default'])) {
            return $this->withJson($data)->post($url . '?is_default=' . $data['is_default']);
        }
        return $this->withJson($data)->post($url);
    }
    /** v2: widget settings for one post type (effective + default + inherit state). 404 on an old SaaS. */
    public function getWidgetSettingsForPostType(string $postType) : Response
    {
        return $this->v2()->get('settings/widget?post_type=' . \rawurlencode($postType));
    }
    /** v2: save an override (or `inherit: true` to reset) for one post type. */
    public function saveWidgetSettingsForPostType(array $data) : Response
    {
        return $this->v2()->withJson($data)->post('settings/widget');
    }
    /** v2: back up Appearance → Customize values for one post type (opaque to the cloud). 404 on an old SaaS. */
    public function saveAppearance(string $postType, array $appearance, ?bool $inherit = null) : Response
    {
        $payload = ['post_type' => $postType, 'appearance' => $appearance];
        if ($inherit !== null) {
            $payload['inherit'] = $inherit;
        }
        return $this->v2()->withJson($payload)->post('settings/appearance');
    }
    public function saveApiWidgetSettings($data) : Response
    {
        $url = 'settings/widget/save';
        if (isset($data['is_default'])) {
            return $this->withJson($data)->post($url . '?is_default=' . $data['is_default']);
        }
        return $this->withJson($data)->post($url);
    }
    public function getSmtpSettings() : Response
    {
        return $this->get('settings/smtp');
    }
    public function saveSmtpSettings($data) : Response
    {
        return $this->withJson($data)->post('settings/smtp/save');
    }
    public function testSmtpSettings($data) : Response
    {
        return $this->withJson($data)->post('settings/smtp/test');
    }
}
