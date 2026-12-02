<?php

declare(strict_types=1);

namespace Hakhant\AiContext\Sections;

trait WritesFiles
{
    /**
     * @return array<int, string>
     */
    protected function phpFiles(string $dir): array
    {
        if (! is_dir($dir)) {
            return [];
        }

        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.php')) {
                $files[] = $file->getPathname();
            }
        }

        sort($files);

        return $files;
    }

    protected function putJson(string $path, mixed $data): void
    {
        file_put_contents(
            $path,
            json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n"
        );
    }

    protected function putFile(string $path, string $contents): void
    {
        file_put_contents($path, $contents);
    }

    protected function relativePath(string $path): string
    {
        $base = rtrim($this->app->basePath(), '/').'/';

        if (str_starts_with($path, $base)) {
            return str_replace('\\', '/', substr($path, strlen($base)));
        }

        return str_replace('\\', '/', $path);
    }

    protected function fqcnFrom(string $code, string $shortName): string
    {
        $namespace = preg_match('/^namespace\s+([^;]+);/m', $code, $m) ? trim($m[1]) : '';

        return ($namespace !== '' ? $namespace.'\\' : '').$shortName;
    }
}
