<?php

declare(strict_types=1);

namespace Hakhant\AiContext\Sections;

use Illuminate\Contracts\Container\Container;

final class ClassesSection implements Section
{
    use WritesFiles;

    public function __construct(private readonly Container $app) {}

    public function name(): string
    {
        return 'classes';
    }

    public function generate(string $dir): void
    {
        $classes = [];

        foreach ($this->phpFiles($this->app->basePath('app')) as $file) {
            $code = (string) file_get_contents($file);

            if (! preg_match('/\b(class|interface|trait|enum)\s+(\w+)/', $code, $m)) {
                continue;
            }

            $methods = [];

            if (preg_match_all('/public\s+(?:static\s+)?function\s+(\w+)/', $code, $found)) {
                $methods = array_values(array_unique($found[1]));
            }

            $classes[$this->fqcnFrom($code, $m[2])] = [
                'kind' => $m[1],
                'file' => $this->relativePath($file),
                'methods' => $methods,
            ];
        }

        ksort($classes);

        $this->putJson($dir.'/classes.json', $classes);
    }
}
