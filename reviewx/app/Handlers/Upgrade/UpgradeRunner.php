<?php

namespace ReviewX\Handlers\Upgrade;

\defined('ABSPATH') || exit;
/**
 * Versioned, idempotent upgrade steps keyed on the `rvx_db_version` option.
 *
 * Runs on `init` (not just admin_init) so a site that only ever receives
 * front-end/cron traffic still upgrades. Each step runs once per site; a
 * failed step is retried on the next request because the version is only
 * bumped after every step succeeded. Steps must be safe to re-run.
 */
class UpgradeRunner
{
    public const OPTION = 'rvx_db_version';
    private const LOCK = 'rvx_db_upgrade_lock';
    /** @var array<string, class-string> version => step class (ascending) */
    private const STEPS = ['3.0.0' => \ReviewX\Handlers\Upgrade\Upgrade300::class, '3.0.1' => \ReviewX\Handlers\Upgrade\Upgrade301::class, '3.0.3' => \ReviewX\Handlers\Upgrade\Upgrade303::class, '3.3.2' => \ReviewX\Handlers\Upgrade\Upgrade332::class];
    public static function boot() : void
    {
        \add_action('init', [new self(), 'run'], 5);
    }
    public function run() : void
    {
        $current = (string) \get_option(self::OPTION, '0.0.0');
        if (\version_compare($current, REVIEWX_VERSION, '>=')) {
            return;
        }
        // Concurrent requests during a deploy: one runs, the rest skip.
        if (\get_transient(self::LOCK)) {
            return;
        }
        \set_transient(self::LOCK, 1, 5 * \MINUTE_IN_SECONDS);
        try {
            foreach (self::STEPS as $version => $class) {
                if (\version_compare($current, $version, '>=')) {
                    continue;
                }
                (new $class())->run();
                $current = $version;
                \update_option(self::OPTION, $version, \false);
            }
            \update_option(self::OPTION, REVIEWX_VERSION, \false);
        } catch (\Throwable $e) {
            \ReviewX\Utilities\Helper::rvxLog('ReviewX upgrade to ' . REVIEWX_VERSION . ' failed: ' . $e->getMessage());
        } finally {
            \delete_transient(self::LOCK);
        }
    }
}
