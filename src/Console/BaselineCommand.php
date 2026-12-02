<?php

declare(strict_types=1);

namespace Hakhant\AiContext\Console;

use Hakhant\AiContext\Sections\SectionRegistry;
use Hakhant\AiContext\Support\Manifest;
use Illuminate\Console\Command;

final class BaselineCommand extends Command
{
    protected $signature = 'ai:baseline
        {name : Name of the baseline}
        {--force : Overwrite the baseline if it already exists}';

    protected $description = 'Snapshot the current AI context as a named baseline';

    public function handle(SectionRegistry $registry, Manifest $manifest): int
    {
        $name = (string) $this->argument('name');

        if ($name === '' || str_contains($name, '/') || str_contains($name, '\\') || str_starts_with($name, '.')) {
            $this->error('Baseline name must be a simple directory name.');

            return self::FAILURE;
        }

        $dir = rtrim((string) config('ai-context.baselines_path'), '/').'/'.$name;

        if (is_dir($dir) && ! $this->option('force') && ! $this->confirm("Baseline [{$name}] already exists. Overwrite?")) {
            $this->warn('Aborted.');

            return self::FAILURE;
        }

        if (is_dir($dir)) {
            foreach (glob($dir.'/*') ?: [] as $file) {
                unlink($file);
            }
        } else {
            mkdir($dir, 0755, true);
        }

        foreach ($registry->all() as $sectionName => $section) {
            $section->generate($dir);
            $this->info("Generated section [{$sectionName}]");
        }

        $manifest->write($dir, $registry);

        $this->info("Baseline [{$name}] written to {$dir}");

        return self::SUCCESS;
    }
}
