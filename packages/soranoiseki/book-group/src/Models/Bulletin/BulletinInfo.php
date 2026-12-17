<?php

namespace Soranoiseki\BookGroup\Models\Bulletin;

use MongoDB\Laravel\Eloquent\Model;

class BulletinInfo extends Model
{
    protected $connection = 'mongodb-bulletin';

    protected $table = 'bulletin_info';

    protected $guarded = [];
}
