<?php

namespace Soranoiseki\BookGroup\Models\Bulletin;

use MongoDB\Laravel\Eloquent\Model;

class YearScripture extends Model
{
    protected $connection = 'mongodb-bulletin';

    protected $table = 'year_scripture';

    protected $guarded = [];
}
