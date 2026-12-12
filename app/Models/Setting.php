<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** ค่าตั้งค่าแบบ key/value อ่านผ่าน App\Support\FerrySettings เท่านั้น (มี cache และค่า fallback) */
class Setting extends Model
{
    protected $guarded = [];
}
