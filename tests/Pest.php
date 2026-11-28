<?php

use Said\ChangeRequests\Tests\TestCase;

require_once __DIR__ . '/Helpers/ChangeRequestsDatabase.php';
require_once __DIR__ . '/Helpers/ChangeRequestsHttp.php';

uses(TestCase::class)->in('Feature', 'Unit');
