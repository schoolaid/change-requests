<?php

namespace Said\ChangeRequests\Tests;

use Orchestra\Testbench\TestCase as Orchestra;
use Said\ChangeRequests\ChangeRequestsServiceProvider;

abstract class TestCase extends Orchestra
{
    /**
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [ChangeRequestsServiceProvider::class];
    }

    /**
     * Las rutas van con el grupo `web`, que cifra la cookie de sesión: sin llave no arranca.
     */
    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:' . base64_encode(str_repeat('k', 32)));
    }
}
