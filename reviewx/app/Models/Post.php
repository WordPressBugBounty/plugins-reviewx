<?php

namespace ReviewX\Models;

\defined("ABSPATH") || exit;
use ReviewX\WPDrill\Models\Model;
#[\AllowDynamicProperties]
class Post extends Model
{
    protected static $table = 'posts';
}
