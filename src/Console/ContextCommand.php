<?php

declare(strict_types=1);

namespace Hakhant\AiContext\Console;

use Hakhant\AiContext\Sections\SectionRegistry;
use Hakhant\AiContext\Support\Manifest;
use Illuminate\Console\Command;
use InvalidArgumentException;
use Symfony\Component\Process\Process;

final class ContextCommand extends Command
{
    protected $signature = 'ai:context
        {--only= : Comma-separated list of sections to generate}
        {--check : Fail if the generated context is out of date}';

    protected $description = 'Generate machine-readable AI context for this codebase';

    public function handle(SectionRegistry $registry, Manifest $manifest): int
    {
        $outputPath = (string) config('ai-context.output_path');

        if ($this->option('check')) {
            return $this->check($outputPath);
        }

        $sections = $this->resolveSections($registry);

        if (! is_dir($outputPath)) {
            mkdir($outputPath, 0755, true);
        }

        // A full generation is authoritative: remove files left by an earlier
        // generation before writing the current set of sections.
        if (! $this->option('only')) {
            $this->clearOutputDirectory($outputPath);
        }

        foreach ($sections as $name => $section) {
            $section->generate($outputPath);
            $this->info("Generated section [{$name}]");
        }

        $manifest->write($outputPath, $registry);

        $this->info("Context written to {$outputPath}");

        return self::SUCCESS;
    }

    private function clearOutputDirectory(string $outputPath): void
    {
        foreach (glob($outputPath.'/*') ?: [] as $path) {
            if (is_dir($path)) {
                $this->removeDirectory($path);
                continue;
            }

            unlink($path);
        }
    }

    private function removeDirectory(string $directory): void
    {
        foreach (glob($directory.'/*') ?: [] as $path) {
            is_dir($path) ? $this->removeDirectory($path) : unlink($path);
        }

        rmdir($directory);
    }

    /**
     * @return array<string, \Hakhant\AiContext\Sections\Section>
     */
    private function resolveSections(SectionRegistry $registry): array
    {
        $only = $this->option('only');

        if (! is_string($only) || trim($only) === '') {
            return $registry->all();
        }

        $names = array_values(array_filter(array_map('trim', explode(',', $only))));

        try {
            return $registry->only($names);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            exit(self::FAILURE);
        }
    }

    private function check(string $outputPath): int
    {
        if (! is_dir($outputPath)) {
            $this->error('Generated context is missing. Run ai:context.');

            return self::FAILURE;
        }

        $base = rtrim((string) base_path(), '/');
        $relative = str_starts_with($outputPath, $base.'/')
            ? substr($outputPath, strlen($base) + 1)
            : $outputPath;

        $process = new Process(['git', 'status', '--porcelain', $relative]);
        $process->run();

        if ($process->isSuccessful()) {
            if (trim($process->getOutput()) !== '') {
                $this->error('Generated context is stale. Run ai:context.');

                return self::FAILURE;
            }

            $this->info('Generated context is up to date.');

            return self::SUCCESS;
        }

        return $this->checkAgainstManifest($outputPath);
    }

    /**
     * Fallback drift check for directories that are not inside a git repo.
     */
    private function checkAgainstManifest(string $outputPath): int
    {
        $manifestPath = $outputPath.'/manifest.json';

        if (! is_file($manifestPath)) {
            $this->error('Generated context is missing a manifest. Run ai:context.');

            return self::FAILURE;
        }

        $manifest = json_decode((string) file_get_contents($manifestPath), true);
        $expected = $manifest['files'] ?? null;

        if (! is_array($expected)) {
            $this->error('Manifest is corrupt. Run ai:context.');

            return self::FAILURE;
        }

        $actual = [];

        foreach (glob($outputPath.'/*') ?: [] as $file) {
            $actual[] = basename($file);
        }

        sort($expected);
        sort($actual);

        if ($expected !== $actual) {
            $this->error('Generated context is stale. Run ai:context.');

            return self::FAILURE;
        }

        $this->info('Generated context is up to date.');

        return self::SUCCESS;
    }
}
