<?php

namespace ReviewX\Sync\Bulk;

\defined('ABSPATH') || exit;
/** A query failed. wpdb only returns an empty result, which reads as "there is nothing to export". */
final class DbError extends \RuntimeException
{
}
