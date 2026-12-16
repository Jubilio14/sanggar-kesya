<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function actingAs(\Illuminate\Contracts\Auth\Authenticatable $user, $guard = null)
    {
        parent::actingAs($user, $guard);
        if ($user instanceof \App\Models\User) {
            $this->withSession([\App\Support\SessionLifecycle::KEY => \App\Support\SessionLifecycle::state($user)]);
        }

        return $this;
    }

    public function createApplication()
    {
        $app = parent::createApplication();
        $config = $app->make('config');

        if (! $app->environment('testing')
            || $config->get('database.default') !== 'mysql'
            || $config->get('database.connections.mysql.database') !== 'kesya_test'
            || $config->get('database.connections.mysql.host') !== '127.0.0.1'
            || (string) $config->get('database.connections.mysql.port') !== '3309'
            || $config->get('database.connections.mysql.username') !== 'kesya_test_user'
            || $config->get('database.connections.mysql.url')
            || $config->get('database.connections.mysql.unix_socket')) {
            throw new RuntimeException('Tests must use the isolated kesya_test MySQL database on port 3309.');
        }

        return $app;
    }
}
