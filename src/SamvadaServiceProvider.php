<?php

namespace Bale\Samvada;

use Bale\Samvada\Commands\InstallCommand;
use Bale\Samvada\Commands\LinkContextsCommand;
use Bale\Samvada\Commands\PublishMigrationCommand;
use Bale\Samvada\Listeners\HandleIncomingMessage;
use Bale\Samvada\Listeners\UpdateMessageStatus;
use Bale\Samvada\Services\ContextRegistry;
use Bale\Wara\Events\WaraIncomingMessage;
use Bale\Wara\Events\WaraMessageAck;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Livewire\Component as LivewireComponent;
use Livewire\Livewire;
use Symfony\Component\Finder\Finder;

class SamvadaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/samvada.php', 'samvada');

        $this->app->singleton(ContextRegistry::class);

        $this->commands([
            InstallCommand::class,
            LinkContextsCommand::class,
            PublishMigrationCommand::class,
        ]);
    }

    public function boot(): void
    {
        Event::listen(WaraIncomingMessage::class, HandleIncomingMessage::class);
        Event::listen(WaraMessageAck::class, UpdateMessageStatus::class);

        $this->loadViewsFrom(__DIR__.'/../resources/views', 'samvada');

        $this->registerLivewireComponents();

        $this->app->booted(function () {
            $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        });

        $this->offerPublishing();
    }

    protected function registerLivewireComponents(): void
    {
        $basePath = __DIR__.'/Livewire';

        if (! is_dir($basePath)) {
            return;
        }

        $finder = new Finder;
        $finder->files()->in($basePath)->name('*.php');

        foreach ($finder as $file) {
            $relative = $file->getRelativePathname();
            $nsPath = str_replace(['/', '\\'], '\\', $relative);
            $class = 'Bale\\Samvada\\Livewire\\'.Str::beforeLast($nsPath, '.php');

            if (! class_exists($class) || ! is_subclass_of($class, LivewireComponent::class)) {
                continue;
            }

            $segments = preg_split('#[\\/\\\\]#', Str::replaceLast('.php', '', $relative));
            $kebab = array_map(fn ($s) => Str::kebab($s), $segments);

            Livewire::component('samvada.'.implode('.', $kebab), $class);
        }
    }

    protected function offerPublishing(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            __DIR__.'/../config/samvada.php' => config_path('samvada.php'),
        ], 'samvada:config');

        $this->publishes($this->getMigrations(), 'samvada:migrations');
    }

    /** @return array<string, string> */
    protected function getMigrations(): array
    {
        $sourcePath = __DIR__.'/../database/migrations/';

        if (! is_dir($sourcePath)) {
            return [];
        }

        $migrations = [];

        foreach (glob($sourcePath.'*.php.stub') as $file) {
            $filename = basename($file);
            $existing = PublishMigrationCommand::existingTarget(
                PublishMigrationCommand::logicalName($filename)
            );

            $migrations[$file] = $existing
                ?? database_path('migrations/'.basename($filename, '.php.stub').'.php');
        }

        return $migrations;
    }
}
