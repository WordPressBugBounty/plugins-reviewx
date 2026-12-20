<?php

namespace ReviewX\Qa;

\defined('ABSPATH') || exit;
use WP_REST_Response;
/** The cloud's reason codes as sentences, for the shop page and the admin screen. */
final class Messages
{
    public static function text(string $reason, int $status = 422) : string
    {
        $messages = [
            'qa_unavailable' => \__('Questions are closed at the moment.', 'reviewx'),
            'post_type_off' => \__('Questions are closed at the moment.', 'reviewx'),
            'not_found' => \__('This question is no longer available.', 'reviewx'),
            'login_required' => \__('Please log in to ask a question.', 'reviewx'),
            'contact_missing' => \__('Please enter your name and a valid email address.', 'reviewx'),
            'question_length' => \__('A question needs 10 to 500 characters.', 'reviewx'),
            'details_length' => \__('The details can be up to 2000 characters long.', 'reviewx'),
            'reply_length' => \__('A reply needs 2 to 5000 characters.', 'reviewx'),
            'duplicate' => \__('This was already sent.', 'reviewx'),
            'answer_not_allowed' => \__('Only customers who bought this product can answer.', 'reviewx'),
            'not_allowed' => \__('Only the person who asked can do this.', 'reviewx'),
            'own_reply' => \__('You cannot vote for your own answer.', 'reviewx'),
            'too_many' => \__('That was a lot at once. Please wait a few minutes and try again.', 'reviewx'),
            'captcha_failed' => \__('The spam check failed. Please try again.', 'reviewx'),
            'consent_missing' => \__('Please accept the terms first.', 'reviewx'),
            'offline' => \__('Questions cannot be reached right now. Please try again later.', 'reviewx'),
            // The admin screen only.
            'feature_unavailable' => \__('This needs a paid ReviewX plan.', 'reviewx'),
            'reply_hidden' => \__('Publish this reply before you pick it as the best answer.', 'reviewx'),
            'post_missing' => \__('Choose a published product or post first.', 'reviewx'),
            'forbidden' => \__('You are not allowed to do this.', 'reviewx'),
        ];
        return $messages[$reason] ?? ($status >= 500 ? $messages['offline'] : \__('Something went wrong. Please try again.', 'reviewx'));
    }
    public static function error(string $reason, int $status, array $extra = []) : WP_REST_Response
    {
        return new WP_REST_Response(['reason' => $reason, 'message' => self::text($reason, $status)] + $extra, $status);
    }
    /** A call the cloud refused, or did not answer. */
    public static function refused($response) : WP_REST_Response
    {
        $body = \json_decode((string) $response, \true);
        $errors = \is_array($body) ? (array) ($body['data']['errors'] ?? []) : [];
        $reason = \ReviewX\Qa\Snapshots::reason($response);
        if ($reason === 'qa_unavailable') {
            \ReviewX\Qa\Settings::unavailable();
        }
        $status = (int) $response->getStatusCode();
        return self::error($reason, $status >= 400 && $status < 500 && $status !== 426 ? $status : 503, empty($errors['uid']) ? [] : ['uid' => (string) $errors['uid']]);
    }
}
