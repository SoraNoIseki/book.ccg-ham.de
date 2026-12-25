<?php

namespace Soranoiseki\BookGroup\Models\Bulletin;

use MongoDB\Laravel\Eloquent\Model;

class AttendenceInfoSunday extends Model
{
    protected $connection = 'mongodb-bulletin';

    protected $table = 'attendence_info_sunday';

    protected $guarded = [];
}
