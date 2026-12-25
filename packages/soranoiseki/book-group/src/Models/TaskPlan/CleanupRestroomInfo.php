<?php

namespace Soranoiseki\BookGroup\Models\TaskPlan;

class CleanupRestroomInfo extends TaskInfo
{
    protected $connection = 'mongodb-task';

    protected $table = 'cleanup_restroom_info';

}
