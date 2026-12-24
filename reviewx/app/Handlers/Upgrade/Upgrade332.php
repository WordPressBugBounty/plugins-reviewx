<?php

namespace ReviewX\Handlers\Upgrade;

\defined('ABSPATH') || exit;
use ReviewX\Services\DataSyncService;
use ReviewX\Sync\Bulk\ExportFile;
use ReviewX\Sync\Bulk\Transport;
use ReviewX\Utilities\Auth\Client;
/**
 * 3.3.2: stores whose first sync never got through.
 *
 * Up to 3.3.1 the export had to fit in one request. On a large store it died without a trace and
 * the store stayed connected and empty. Those stores are still marked as not synced: start again.
 * The half-written exports (customer and order data) left on disk are removed.
 */
class Upgrade332
{
    /** Seconds before the sync starts, so it does not run inside the request that updated the plugin. */
    private const DELAY = 60;
    public function run() : void
    {
        ExportFile::deleteLeftovers();
        if (Client::has() && !Client::getSyncFlag()) {
            Transport::forgetProbe();
            (new DataSyncService())->scheduleInitialDataSync('upgrade', 'upgrade', self::DELAY);
        }
    }
}
