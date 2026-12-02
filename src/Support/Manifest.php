<?php

declare(strict_types=1);

namespace Hakhant\AiContext\Support;

use Hakhant\AiContext\Sections\SectionRegistry;
use Illuminate\Foundation\Application;
use Symfony\Component\Process\Process;

final class Manifest
{
    public function __construct(private readonly Application $app) {}

    public function write(string $dir, SectionRegistry $registry): void
    {
        $files = [];

        foreach (glob($dir.'/*') ?: [] as $file) {
            $files[] = basename($file);
        }

        $files[] = 'manifest.json';
        sort($files);

        $payload = [
            'generated_at' => date(DATE_ATOM),
            'git_commit' => $this->gitCommit(),
            'php' => PHP_VERSION,
            'laravel' => $this->app->version(),
            'sections' => $registry->names(),
            'files' => $files,
        ];

        file_put_contents(
            $dir.'/manifest.json',
            json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n"
        );
    }

    private function gitCommit(): ?string
    {
        $process = new Process(['git', 'rev-parse', 'HEAD']);
        $process->run();

        return $process->isSuccessful() ? trim($process->getOutput()) : null;
    }
}
