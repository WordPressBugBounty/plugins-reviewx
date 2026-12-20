<?php

namespace ReviewX\Qa;

\defined('ABSPATH') || exit;
use ReviewX\Api\QaApi;
use ReviewX\Utilities\Auth\Client;
/** Tools > Export / Erase Personal Data. The questions live in the cloud, so both ask the cloud. */
final class Privacy
{
    public static function boot() : void
    {
        \add_filter('wp_privacy_personal_data_exporters', static function ($exporters) {
            $exporters['reviewx-questions'] = ['exporter_friendly_name' => \__('ReviewX questions and replies', 'reviewx'), 'callback' => [self::class, 'export']];
            return $exporters;
        });
        \add_filter('wp_privacy_personal_data_erasers', static function ($erasers) {
            $erasers['reviewx-questions'] = ['eraser_friendly_name' => \__('ReviewX questions and replies', 'reviewx'), 'callback' => [self::class, 'erase']];
            return $erasers;
        });
    }
    /** @return array|\WP_Error */
    public static function export($email, $page = 1)
    {
        if (!Client::has()) {
            return ['data' => [], 'done' => \true];
        }
        $response = (new QaApi())->fetch('personal-data', ['email' => (string) $email]);
        if ((int) $response->getStatusCode() === 404) {
            return ['data' => [], 'done' => \true];
            // a cloud without Q&A has nothing
        }
        if ((int) $response->getStatusCode() !== 200) {
            return new \WP_Error('reviewx_questions', \__('ReviewX Cloud could not be reached, so questions and replies are missing from this export. Please try again.', 'reviewx'));
        }
        $items = [];
        foreach ((array) ($response->getApiData()['items'] ?? []) as $item) {
            $items[] = ['group_id' => 'reviewx-questions', 'group_label' => \__('Questions and replies', 'reviewx'), 'item_id' => 'reviewx-' . $item['uid'], 'data' => [['name' => \__('Type', 'reviewx'), 'value' => $item['type'] === 'question' ? \__('Question', 'reviewx') : \__('Reply', 'reviewx')], ['name' => \__('Name', 'reviewx'), 'value' => (string) $item['name']], ['name' => \__('Email', 'reviewx'), 'value' => (string) $item['email']], ['name' => \__('Text', 'reviewx'), 'value' => \nl2br(\esc_html((string) $item['text']))], ['name' => \__('Page', 'reviewx'), 'value' => (string) ($item['url'] ?? '')], ['name' => \__('Date', 'reviewx'), 'value' => (string) ($item['created_at'] ?? '')]]];
        }
        return ['data' => $items, 'done' => \true];
    }
    public static function erase($email, $page = 1) : array
    {
        $result = ['items_removed' => \false, 'items_retained' => \false, 'messages' => [], 'done' => \true];
        if (!Client::has()) {
            return $result;
        }
        $response = (new QaApi())->send('personal-data/erase', ['email' => (string) $email]);
        $status = (int) $response->getStatusCode();
        if ($status === 200) {
            $result['items_removed'] = (int) ($response->getApiData()['erased'] ?? 0) > 0;
            if ($result['items_removed']) {
                \ReviewX\Qa\Snapshots::flush();
                // the copies may still hold the name
                \ReviewX\Cache\Purger::all();
            }
        } elseif ($status !== 404) {
            $result['items_retained'] = \true;
            $result['messages'][] = \__('ReviewX Cloud could not be reached, so questions and replies were not erased. Please run this again.', 'reviewx');
        }
        return $result;
    }
}
