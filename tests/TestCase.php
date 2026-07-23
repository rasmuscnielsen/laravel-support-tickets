<?php

namespace Tests;

use DirectoryTree\ImapEngine\Laravel\ImapServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Ai\AiServiceProvider;
use Orchestra\Testbench\TestCase as OrchestraTestCase;
use Rasmuscnielsen\LaravelSupportTickets\SupportTicketsServiceProvider;

abstract class TestCase extends OrchestraTestCase
{
    use RefreshDatabase;

    protected function getPackageProviders($app): array
    {
        return [
            AiServiceProvider::class,
            ImapServiceProvider::class,
            SupportTicketsServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('mail.default', 'array');
        $app['config']->set('cache.default', 'array');
        $app['config']->set('ai.caching.embeddings.store', 'array');
        $app['config']->set('ai.providers.openai.key', 'test-openai-key');
    }
}
