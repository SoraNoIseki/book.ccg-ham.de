<?php

namespace Soranoiseki\BookGroup\Models\Bulletin;

use MongoDB\Laravel\Eloquent\Model;

class AttendenceInfoBibleStudy extends Model
{
    protected $connection = 'mongodb-bulletin';

    protected $table = 'attendence_info_bible_study';

    protected $guarded = [];
}
