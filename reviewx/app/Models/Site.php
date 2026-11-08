<?php

namespace ReviewX\Models;

\defined("ABSPATH") || exit;
use ReviewX\WPDrill\Models\Model;
#[\AllowDynamicProperties]
class Site extends Model
{
    protected static $table = 'rvx_sites';
}
