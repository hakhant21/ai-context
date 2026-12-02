<?php

declare(strict_types=1);

namespace Hakhant\AiContext\Sections;

use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Artisan;

final class RoutesSection implements Section
{
    use WritesFiles;

    public function __construct(private readonly Container $app) {}

    public function name(): string
    {
        return 'routes';
    }

    public function generate(string $dir): void
    {
        Artisan::call('route:list', ['--json' => true]);
        $decoded = json_decode(Artisan::output(), true);

        $routes = [];

        foreach (is_array($decoded) ? $decoded : [] as $route) {
            $method = $route['method'] ?? '';

            $routes[] = [
                'method' => is_array($method) ? implode('|', $method) : (string) $method,
                'uri' => (string) ($route['uri'] ?? ''),
                'name' => (string) ($route['name'] ?? ''),
                'action' => (string) ($route['action'] ?? ''),
                'middleware' => array_values((array) ($route['middleware'] ?? [])),
            ];
        }

        $this->putJson($dir.'/routes.json', $routes);
        $this->putFile($dir.'/routes.md', $this->toMarkdown($routes));
    }

    /**
     * @param  array<int, array<string, mixed>>  $routes
     */
    private function toMarkdown(array $routes): string
    {
        $md = [
            '# Routes',
            '',
            '| Method | URI | Name | Action | Middleware |',
            '| --- | --- | --- | --- | --- |',
        ];

        foreach ($routes as $route) {
            $middleware = implode(', ', (array) $route['middleware']);
            $md[] = sprintf(
                '| %s | `%s` | %s | `%s` | %s |',
                $route['method'],
                $route['uri'],
                $route['name'],
                $route['action'],
                $middleware
            );
        }

        return implode("\n", $md)."\n";
    }
}
