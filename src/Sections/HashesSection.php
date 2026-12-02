<?php

declare(strict_types=1);

namespace Hakhant\AiContext\Sections;

use Illuminate\Contracts\Container\Container;

final class HashesSection implements Section
{
    use WritesFiles;

    public function __construct(private readonly Container $app) {}

    public function name(): string
    {
        return 'tree-hashes';
    }

    public function generate(string $dir): void
    {
        $hashes = [];
        $root = $this->app->basePath();
        $skip = (array) config('ai-context.skip_path_prefixes', []);

        foreach ((array) config('ai-context.scan_roots', []) as $rel) {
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

                $path = str_replace('\\', '/', $rel.'/'.$iterator->getSubPathName());

                foreach ($skip as $prefix) {
                    if (str_starts_with($path, $prefix)) {
                        continue 2;
                    }
                }

                $hashes[$path] = sha1_file($file->getPathname());
            }
        }

        ksort($hashes);

        $this->putJson($dir.'/tree-hashes.json', $hashes);
    }
}
