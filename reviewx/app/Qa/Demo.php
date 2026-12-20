<?php

namespace ReviewX\Qa;

\defined('ABSPATH') || exit;
/** Sample questions for the previews in wp-admin, in the form the cloud answers with. */
final class Demo
{
    public const TOTAL = 12;
    /** While a preview is rendered, the sections show these and nobody's real questions. */
    public static function active() : bool
    {
        return \ReviewX\Handlers\ShortcodePreviewHandler::active();
    }
    public static function page(int $postId, int $perPage) : array
    {
        $person = static function (string $name, bool $verified = \false) : array {
            return ['name' => $name, 'is_store' => \false, 'is_verified_buyer' => $verified && \ReviewX\Qa\Settings::can('verified_badge')];
        };
        $store = ['name' => \get_bloginfo('name'), 'is_store' => \true, 'is_verified_buyer' => \false];
        $best = \ReviewX\Qa\Settings::can('best_answer');
        $samples = [[\__('Does this fit a 15 inch laptop?', 'reviewx'), \__('Mine is 36 cm wide and I would like to keep the sleeve on.', 'reviewx'), $person('Amelia S.'), 'solved', \true, [[\__('Yes, up to 37 cm. With a thin sleeve it still closes easily.', 'reviewx'), $store, 1, 14, $best], [\__('I use it with exactly that size, works well.', 'reviewx'), $person('Jamal W.', \true), 2, 3, \false]]], [\__('Can I wash it in the machine?', 'reviewx'), '', $person('Chandra I.'), 'answered', \false, [[\__('Hand wash is better for the coating. Cold water and a little soap are enough.', 'reviewx'), $store, 1, 6, \false]]], [\__('How long does delivery take to Norway?', 'reviewx'), '', $person('Eli N.'), 'answered', \false, [[\__('Usually 4 to 6 working days. You get a tracking link by email.', 'reviewx'), $store, 1, 2, \false]]], [\__('Is there a version with a longer strap?', 'reviewx'), '', $person('Farah H.', \true), 'open', \false, []], [\__('What is the difference to last year\'s model?', 'reviewx'), '', $person('Dara O.'), 'answered', \false, [[\__('The zips are new and there is one more pocket inside.', 'reviewx'), $store, 1, 4, \false]]]];
        $questions = [];
        for ($i = 0; $i < \min($perPage, self::TOTAL); $i++) {
            [$body, $details, $author, $progress, $pinned, $replies] = $samples[$i % \count($samples)];
            $uid = "qq-sample-{$i}";
            $questions[] = ['uid' => $uid, 'post_id' => $postId, 'body' => $body, 'details' => $details, 'author' => $author, 'progress' => $progress, 'is_pinned' => $pinned && $i === 0 && \ReviewX\Qa\Settings::can('pin'), 'created_at' => \gmdate('c', \time() - (2 + 5 * $i) * \DAY_IN_SECONDS), 'hidden_replies' => 0, 'replies' => \array_map(static function (array $reply, int $n) use($uid, $i) : array {
                return ['uid' => "{$uid}-{$n}", 'reply_to' => null, 'depth' => $reply[2], 'removed' => \false, 'body' => $reply[0], 'author' => $reply[1], 'helpful_count' => $reply[3], 'is_best' => $reply[4], 'created_at' => \gmdate('c', \time() - (1 + 5 * $i) * \DAY_IN_SECONDS)];
            }, $replies, \array_keys($replies))];
        }
        return ['questions' => $questions, 'summary' => ['total' => self::TOTAL, 'answered' => 9, 'median_hours' => 3], 'meta' => ['total' => self::TOTAL, 'page' => 1, 'per_page' => $perPage, 'last_page' => (int) \ceil(self::TOTAL / $perPage)]];
    }
}
