<?php

namespace ReviewX\Sync\Bulk;

\defined('ABSPATH') || exit;
/** The half-written export on disk is not what the saved position says; it has to start over. */
final class ExportLost extends \RuntimeException
{
}
