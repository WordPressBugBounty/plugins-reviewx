<?php

namespace ReviewX\Sync\Bulk;

\defined('ABSPATH') || exit;
/** Another process took over the export; this one must stop without saving anything. */
final class ClaimLost extends \RuntimeException
{
}
