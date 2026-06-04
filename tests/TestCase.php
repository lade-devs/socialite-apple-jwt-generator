<?php

namespace LadeDevs\Apple\Tests;

use LadeDevs\Apple\AppleHelperServiceProvider;
use Orchestra\Testbench\TestCase as OrchestraTestCase;

abstract class TestCase extends OrchestraTestCase
{
    protected function getPackageProviders($app): array
    {
        return [
            AppleHelperServiceProvider::class,
        ];
    }

    protected function getEnvironmentSetUp($app): void
    {
        // Default Apple config used by tests that don't override it
        $app['config']->set('services.apple', [
            'client_id'                   => 'com.example.test',
            'client_secret'               => '',
            'redirect'                    => 'https://example.com/socialite/apple/callback',
            'key_id'                      => 'TESTKEY123',
            'team_id'                     => 'TESTTEAM01',
            'auth_key'                    => 'AuthKey_TESTKEY123.p8',
            'client_secret_updated_at'    => time() - 86400,
            'refresh_token_interval_days' => 180,
        ]);
    }
}
