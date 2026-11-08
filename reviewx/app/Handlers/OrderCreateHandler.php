<?php

namespace ReviewX\Handlers;

use ReviewX\Api\UserApi;
use ReviewX\Api\OrderApi;
use ReviewX\Utilities\TransactionManager;
use ReviewX\WPDrill\Response;
use ReviewX\Utilities\Helper;
use ReviewX\Utilities\Auth\Client;
use Exception;
class OrderCreateHandler
{
    public function __invoke($order_id)
    {
        // Sync\Dispatcher owns this change when the cloud serves the live sync of
        // API v2; this handler keeps its API v1 call for clouds that do not.
        if (\ReviewX\Sync\Dispatcher::handlesLive()) {
            return;
        }
        try {
            $order = \wc_get_order($order_id);
            if (!$order) {
                return \false;
            }
            // WP Operation: Mark as new order. This MUST happen regardless of SaaS success.
            \update_post_meta($order_id, '_rvx_is_new_order', \true);
            // SaaS Operation: Attempt sync, but don't roll back WP if it fails.
            // customerPayload() returns [] when the buyer has no identity yet — blocks /
            // Store-API checkout creates the order as a draft BEFORE the billing email is
            // filled in. The order-update handler syncs the customer once the email exists.
            $customers = $this->customerPayload($order);
            if (!empty($customers)) {
                $customerResponse = (new UserApi())->create($customers);
                // Log instead of discarding the result: a rejected customer used to fail
                // silently and leave the order pointing at a customer never created.
                if ($customerResponse->getStatusCode() !== Response::HTTP_OK) {
                    Helper::rvxLog('ReviewX: customer sync failed on order create. Order ' . $order_id . ' status ' . $customerResponse->getStatusCode(), 'warning');
                }
            }
            $payload = $this->prepareData($order);
            $orderResponse = (new OrderApi())->create($payload);
            return \true;
        } catch (Exception $e) {
            return \false;
        }
    }
    public function prepareData($order)
    {
        $date_paid = $order->get_date_paid();
        $paid_at = $date_paid ? \wp_date('Y-m-d H:i:s', $date_paid->getTimestamp()) : null;
        $date_created = $order->get_date_created();
        $created_at = $date_created ? \wp_date('Y-m-d H:i:s', $date_created->getTimestamp()) : \wp_date('Y-m-d H:i:s');
        $date_modified = $order->get_date_modified();
        $updated_at = $date_modified ? \wp_date('Y-m-d H:i:s', $date_modified->getTimestamp()) : \wp_date('Y-m-d H:i:s');
        $customer_id = (int) $order->get_customer_id();
        $user = $order->get_user();
        $email = $user ? $user->user_email : $order->get_billing_email();
        // NULL when the buyer has no identity yet — SaaS then resolves/creates the customer
        // from customer_email on the next order update instead of linking a bogus "uid-0".
        $customer_wp_unique_id = Helper::customerWpUniqueId($customer_id, $email);
        return ['order' => ["wp_id" => (int) $order->get_id(), "customer_wp_unique_id" => $customer_wp_unique_id, "customer_email" => $email, "subtotal" => (float) $order->get_subtotal(), "tax" => (float) $order->get_total_tax(), "total" => (float) $order->get_total(), "status" => Helper::orderStatus($order->get_status()), "delivered_at" => null, "review_request_email_sent_at" => null, "review_reminder_email_sent_at" => null, "photo_review_email_sent_at" => null, "paid_at" => $paid_at, "created_at" => $created_at, "updated_at" => $updated_at], 'order_items' => $this->orderItems($order)];
    }
    public function orderItems($order)
    {
        $items_data = [];
        $order_items = $order->get_items();
        $fulfillment_status = Helper::orderItemStatus($order->get_status()) ?? null;
        $date_completed = $order->get_date_completed();
        $fulfilled_at = $date_completed ? \wp_date('Y-m-d H:i:s', $date_completed->getTimestamp()) : null;
        foreach ($order_items as $order_item) {
            $product = $order_item->get_product();
            $item_data = ["wp_id" => (int) $order_item->get_id(), "wp_unique_id" => Client::getUid() . '-' . (int) $order_item->get_id(), "product_wp_unique_id" => Client::getUid() . '-' . (int) $product->get_id(), "review_id" => null, "site_id" => Client::getSiteId(), "name" => $product->get_name(), "quantity" => $order_item->get_quantity(), "price" => (float) $product->get_price(), "reviewed_at" => null, "fulfillment_status" => $fulfillment_status, "fulfilled_at" => $fulfilled_at];
            $items_data[] = $item_data;
        }
        return $items_data;
    }
    public function customerPayload($order)
    {
        $customer_id = (int) $order->get_customer_id();
        $user = $order->get_user();
        $email = $user ? $user->user_email : $order->get_billing_email();
        $wp_unique_id = Helper::customerWpUniqueId($customer_id, $email);
        // No identity (guest with no billing email yet) or no email at all: there is nothing
        // to create — SaaS requires an email, and a placeholder record would either be
        // rejected or, worse, merge unrelated buyers into one row.
        if ($wp_unique_id === null || empty($email)) {
            return [];
        }
        $name = \trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
        return [
            'wp_id' => $customer_id,
            'wp_unique_id' => $wp_unique_id,
            // SaaS requires a non-empty name; guests checking out without a billing name
            // would otherwise fail validation and never be created.
            'name' => $name !== '' ? $name : ($user ? $user->display_name : 'Guest User'),
            'email' => $email,
            'city' => $order->get_billing_city() ?? '',
            'phone' => $order->get_billing_phone() ?? '',
            'address' => $order->get_billing_address_1() ?? '',
            'country' => $order->get_billing_country() ?? '',
            'status' => 1,
        ];
    }
}
