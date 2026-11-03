<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use LogicException;

abstract class TestCase extends BaseTestCase
{
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        // Tests reuse the container; real PHP requests start with a fresh JWT instance.
        $this->app['tymon.jwt']->unsetToken();

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }

    public function createApplication(): Application
    {
        $app = require __DIR__.'/../bootstrap/app.php';
        // Never read the Live intake gate, Recovery state, JWT cache or uploads in tests.
        $testStorage = sys_get_temp_dir().'/hp-test-storage-'.getmypid().'-'.bin2hex(random_bytes(6));
        foreach (['app/private', 'framework/cache/data', 'framework/views', 'framework/sessions', 'logs'] as $folder) {
            mkdir($testStorage.'/'.$folder, 0777, true);
        }
        $app->useStoragePath($testStorage);
        $this->traitsUsedByTest = array_flip(class_uses_recursive(static::class));

        // Replace all database connections BEFORE providers boot; never use .env's DB.
        $app->afterBootstrapping(LoadConfiguration::class, function (Application $app) {
            if ($app['config']->get('app.env') !== 'testing') {
                throw new LogicException('Tests require APP_ENV=testing and an uncached testing configuration.');
            }

            $app['config']->set([
                'database.default' => 'sqlite',
                'database.connections' => [
                    'sqlite' => [
                        'driver' => 'sqlite',
                        'database' => ':memory:',
                        'prefix' => '',
                        'foreign_key_constraints' => true,
                    ],
                ],
                'app.key' => 'base64:'.base64_encode(str_repeat('t', 32)),
                'cache.default' => 'array',
                'jwt.secret' => str_repeat('j', 64),
                'jwt.ttl' => 1440,
                'jwt.cache_store' => 'array',
                'session.driver' => 'array',
                'queue.default' => 'sync',
                'mail.default' => 'array',
            ]);
        });

        $app->make(Kernel::class)->bootstrap();

        return $app;
    }
}
