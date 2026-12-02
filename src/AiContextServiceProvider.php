<?php

declare(strict_types=1);

namespace Hakhant\AiContext;

use Hakhant\AiContext\Console\BaselineCommand;
use Hakhant\AiContext\Console\ContextCommand;
use Hakhant\AiContext\Console\CrossReferenceCommand;
use Hakhant\AiContext\Console\DiffCommand;
use Hakhant\AiContext\Console\FixCommand;
use Hakhant\AiContext\Sections\SectionRegistry;
use Hakhant\AiContext\Support\Manifest;
use Illuminate\Support\ServiceProvider;

final class AiContextServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/ai-context.php', 'ai-context');

        $this->app->singleton(SectionRegistry::class, function ($app) {
            return new SectionRegistry($app, (array) config('ai-context.sections', []));
        });

        $this->app->singleton(Manifest::class, function ($app) {
            return new Manifest($app);
        });
    }

    public function boot(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->commands([
            ContextCommand::class,
            BaselineCommand::class,
            DiffCommand::class,
            CrossReferenceCommand::class,
            FixCommand::class,
        ]);

        $stubDir = __DIR__.'/../stubs';

        $this->publishes([
            __DIR__.'/../config/ai-context.php' => config_path('ai-context.php'),
        ], 'ai-context-config');

        $this->publishes([
            $stubDir.'/architecture.md.stub' => base_path('.ai/docs/architecture.md'),
            $stubDir.'/refactor-guide.md.stub' => base_path('.ai/docs/refactor-guide.md'),
            $stubDir.'/duplicates.md.stub' => base_path('.ai/docs/duplicates.md'),
            $stubDir.'/testing.md.stub' => base_path('.ai/docs/testing.md'),
        ], 'ai-context-docs');

        $this->publishes([
            $stubDir.'/CLAUDE.md.stub' => base_path('CLAUDE.md'),
            $stubDir.'/AGENTS.md.stub' => base_path('AGENTS.md'),
            $stubDir.'/cursor-rule.mdc.stub' => base_path('.cursor/rules/ai-context.mdc'),
            $stubDir.'/copilot-instructions.md.stub' => base_path('.github/copilot-instructions.md'),
        ], 'ai-context-assistants');
    }
}
