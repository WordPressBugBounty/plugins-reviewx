<?php

namespace ReviewX\Utilities;

\defined("ABSPATH") || exit;
/**
 * Marks the request scope in which WordPress is applying a change that ORIGINATED in SaaS.
 *
 * Review mutations normally travel WP -> SaaS: editing a comment fires hooks
 * (transition_comment_status, deleted_comment, ...) that push the change up. When SaaS is
 * the origin, those hooks would immediately push the change straight back, producing a
 * pointless round trip and — with concurrent edits — a chance of resurrecting stale values.
 *
 * Handlers consult isApplying() and skip their SaaS calls while this is active. Local work
 * (average ratings, cache busting) still runs, because WordPress state genuinely changed.
 */
class SaasApplyContext
{
    /**
     * Nesting depth, so overlapping scopes cannot switch the guard off early.
     *
     * @var int
     */
    private static int $depth = 0;
    /**
     * Run $callback with SaaS-origin mode enabled.
     *
     * @param callable $callback
     * @return mixed
     */
    public static function run(callable $callback)
    {
        self::$depth++;
        try {
            return $callback();
        } finally {
            self::$depth = \max(0, self::$depth - 1);
        }
    }
    /**
     * @return bool true while a SaaS-originated change is being applied
     */
    public static function isApplying() : bool
    {
        return self::$depth > 0;
    }
}
