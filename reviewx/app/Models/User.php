<?php

namespace ReviewX\Models;

\defined("ABSPATH") || exit;
use ReviewX\WPDrill\Models\Model;
#[\AllowDynamicProperties]
class User extends Model
{
    protected static $table = 'users';
}
