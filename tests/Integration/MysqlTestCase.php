<?php

namespace Tests\Integration;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

abstract class MysqlTestCase extends TestCase
{
    protected function setUpTraits(): void
    {
        config([
            'database.default' => 'mysql',
            'database.connections.mysql.url' => null,
            'database.connections.mysql.host' => '127.0.0.1',
            'database.connections.mysql.port' => (int) (getenv('BW_CONCURRENCY_PORT') ?: 33317),
            'database.connections.mysql.database' => 'black_white_concurrency',
            'database.connections.mysql.username' => 'root',
            'database.connections.mysql.password' => '',
            'cache.default' => 'array',
            'session.driver' => 'array',
            'queue.default' => 'sync',
        ]);
        DB::purge('mysql');

        parent::setUpTraits();
    }
}
