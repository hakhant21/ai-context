<?php

declare(strict_types=1);

namespace Hakhant\AiContext\Sections;

use Illuminate\Contracts\Container\Container;

final class JobsSection implements Section
{
    use WritesFiles;

    public function __construct(private readonly Container $app) {}

    public function name(): string
    {
        return 'jobs';
    }

    public function generate(string $dir): void
    {
        $jobs = [];

        foreach ($this->phpFiles($this->app->basePath('app/Jobs')) as $file) {
            $code = (string) file_get_contents($file);

            if (! preg_match('/\bclass\s+(\w+)/', $code, $m)) {
                continue;
            }

            $jobs[$this->fqcnFrom($code, $m[1])] = [
                'file' => $this->relativePath($file),
                'traits' => $this->traits($code),
                'payload' => $this->payload($code),
                'queue' => $this->stringProp($code, 'queue') ?? $this->chainCall($code, 'onQueue'),
                'connection' => $this->stringProp($code, 'connection') ?? $this->chainCall($code, 'onConnection'),
                'tries' => $this->stringProp($code, 'tries'),
                'timeout' => $this->stringProp($code, 'timeout'),
            ];
        }

        $this->putJson($dir.'/jobs.json', $jobs);
    }

    /**
     * @return array<int, string>
     */
    private function traits(string $code): array
    {
        preg_match_all('/^    use\s+([\\\\\w]+);/m', $code, $m);

        return array_values(array_unique($m[1]));
    }

    /**
     * @return array<int, string>
     */
    private function payload(string $code): array
    {
        if (! preg_match('/function\s+__construct\s*\((.*?)\)/s', $code, $m)) {
            return [];
        }

        preg_match_all('/(?<type>[\\\\\w|?]+)\s+\$(?<name>\w+)/', $m[1], $found, PREG_SET_ORDER);

        return array_values(array_map(
            fn (array $p) => trim($p['type']).' $'.$p['name'],
            $found
        ));
    }

    private function stringProp(string $code, string $prop): ?string
    {
        if (preg_match('/public\s+\$'.$prop.'\s*=\s*([^;]+);/', $code, $m)) {
            $value = trim($m[1]);

            if (preg_match('/^[\'"](.*)[\'"]$/s', $value, $q)) {
                return $q[1];
            }

            return $value;
        }

        return null;
    }

    private function chainCall(string $code, string $method): ?string
    {
        if (preg_match('/->'.$method.'\(\s*[\'"]([^\'"]+)[\'"]\s*\)/', $code, $m)) {
            return $m[1];
        }

        return null;
    }
}
