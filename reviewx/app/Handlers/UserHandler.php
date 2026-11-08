<?php

namespace ReviewX\Handlers;

use ReviewX\Api\UserApi;
use ReviewX\Utilities\Helper;
use ReviewX\WPDrill\Response;
class UserHandler
{
    public function __construct()
    {
    }
    public function __invoke($user_id)
    {
        // Sync\Dispatcher owns this change when the cloud serves the live sync of
        // API v2; this handler keeps its API v1 call for clouds that do not.
        if (\ReviewX\Sync\Dispatcher::handlesLive()) {
            return;
        }
        $user = \get_userdata($user_id);
        if (!$user || empty($user->user_email)) {
            return \false;
        }
        // A plain WP registration has neither first nor last name, which produced a name of
        // " " (a single space) — non-empty, so it passed SaaS validation and showed up as a
        // blank customer everywhere. Fall back through display_name to the login.
        $name = \trim($user->first_name . ' ' . $user->last_name);
        if ($name === '') {
            $name = $user->display_name ?: $user->user_login;
        }
        $data = [
            'wp_id' => $user->ID,
            'wp_unique_id' => Helper::customerWpUniqueId($user->ID, $user->user_email),
            'name' => $name,
            'email' => $user->user_email,
            // 'display_name' => $user->display_name,
            // 'role' => $user->roles,
            'avatar' => \get_avatar_url($user->ID),
            'city' => \get_user_meta($user->ID, 'billing_city', \true) ?? '',
            'phone' => \get_user_meta($user->ID, 'billing_phone', \true) ?? '',
            'address' => \get_user_meta($user->ID, 'billing_address_1', \true) ?? '',
            'country' => \get_user_meta($user->ID, 'billing_country', \true) ?? '',
            'status' => 1,
        ];
        $response = (new UserApi())->create($data);
        if ($response->getStatusCode() !== Response::HTTP_OK) {
            return \false;
        }
    }
}
