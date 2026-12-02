<?php

declare(strict_types=1);

namespace Hakhant\AiContext\Sections;

use Illuminate\Contracts\Container\Container;

final class TreeSection implements Section
{
    use WritesFiles;

    public function __construct(private readonly Container $app) {}

    public function name(): string
    {
        return 'tree';
    }

    public function generate(string $dir): void
    {
        $files = [];
        $root = $this->app->basePath();

        foreach ((array) config('ai-context.scan_roots', ['app', 'routes', 'config', 'database', 'tests']) as $rel) {
            $abs = $root.'/'.$rel;

            if (! is_dir($abs)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($abs, \FilesystemIterator::SKIP_DOTS)
            );

            foreach ($iterator as $file) {
                if (! $file->isFile()) {
                    continue;
                }

                $files[] = str_replace('\\', '/', $rel.'/'.$iterator->getSubPathName());
            }
        }

        sort($files);

        $this->putFile($dir.'/tree.txt', implode("\n", $files)."\n");
    }
}
