<?php

namespace ReviewX\Handlers\Upgrade;

\defined('ABSPATH') || exit;
use ReviewX\Services\DataSyncService;
use ReviewX\Sync\Bulk\Transport;
use ReviewX\Utilities\Auth\Client;
/**
 * 3.0.1
 *
 * One full sync after upgrading from any earlier version (2.5.x or 3.0.0).
 *
 * Several fixes in this release change what the cloud holds for data it already
 * has, and none of them reach existing records until those records are synced
 * again:
 * - reviews migrated from ReviewX 1.x synced with rating 0 and no criteria;
 * - reviewers had no country, so no flag was shown;
 * - customers were stored without a country;
 * - on shops using WooCommerce's legacy order storage, 2.5.x synced no orders.
 * Shop owners have no way to know a re-sync is needed, so the upgrade does it.
 *
 * Runs once. The runner only reaches this step while `rvx_db_version` is below
 * 3.0.1, and the step keeps its own done-flag too, so a downgrade followed by a
 * re-upgrade does not sync again. A site that is not connected, or whose first
 * sync has not completed, is skipped: onboarding performs that first sync.
 */
class Upgrade301
{
    public const DONE_OPTION = 'rvx_upgrade_301_resync';
    /** Seconds before the sync starts, so it does not run inside the request that updated the plugin. */
    private const DELAY = 60;
    public function run() : void
    {
        if (\get_option(self::DONE_OPTION)) {
            return;
        }
        if (!Client::has() || !Client::getSync()) {
            // Nothing to re-sync yet; still mark the step done so it never fires later.
            \update_option(self::DONE_OPTION, ['at' => \time(), 'scheduled' => \false, 'reason' => 'not_connected'], \false);
            return;
        }
        // A plugin update does not fire the activation hook, which is what normally
        // forgets the cached "does the cloud serve sync v2" answer.
        Transport::forgetProbe();
        $scheduled = (new DataSyncService())->scheduleInitialDataSync('upgrade', 'upgrade', self::DELAY);
        \update_option(self::DONE_OPTION, ['at' => \time(), 'scheduled' => (bool) $scheduled], \false);
    }
}
