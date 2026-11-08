<?php

namespace ReviewX\Models;

\defined("ABSPATH") || exit;
use ReviewX\WPDrill\Models\Model;
#[\AllowDynamicProperties]
class Category extends Model
{
    protected static $table = 'terms';
}
