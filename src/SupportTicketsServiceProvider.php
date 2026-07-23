<?php

namespace Rasmuscnielsen\LaravelSupportTickets;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Rasmuscnielsen\LaravelSupportTickets\Console\Commands\CloseResolvedTicketsCommand;
use Rasmuscnielsen\LaravelSupportTickets\Console\Commands\SendScheduledDraftsCommand;
use Rasmuscnielsen\LaravelSupportTickets\Console\Commands\SyncInboxCommand;
use Rasmuscnielsen\LaravelSupportTickets\Console\Commands\VectorizeMissingTicketConversationsCommand;
use Rasmuscnielsen\LaravelSupportTickets\Contracts\RedactsSupportTicketContent;
use Rasmuscnielsen\LaravelSupportTickets\Contracts\ResolvesTicketReplySignature;

class SupportTicketsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/support-tickets.php', 'support-tickets');

        $this->app->singleton(RedactsSupportTicketContent::class, fn ($app) => $app->make(config('support-tickets.vectorization.redactor')));
        $this->app->singleton(ResolvesTicketReplySignature::class, fn ($app) => $app->make(config('support-tickets.replies.signature_resolver')));
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'support-tickets');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'support-tickets');

        foreach (config('support-tickets.listeners', []) as $event => $listeners) {
            foreach ($listeners as $listener) {
                Event::listen($event, $listener);
            }
        }

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/support-tickets.php' => config_path('support-tickets.php'),
            ], 'support-tickets-config');

            $this->publishesMigrations([
                __DIR__.'/../database/migrations' => database_path('migrations'),
            ], 'support-tickets-migrations');

            $this->publishes([
                __DIR__.'/../lang' => $this->app->langPath('vendor/support-tickets'),
            ], 'support-tickets-lang');

            $this->publishes([
                __DIR__.'/../resources/views' => resource_path('views/vendor/support-tickets'),
            ], 'support-tickets-views');

            $this->commands([
                CloseResolvedTicketsCommand::class,
                SyncInboxCommand::class,
                SendScheduledDraftsCommand::class,
                VectorizeMissingTicketConversationsCommand::class,
            ]);
        }
    }
}
