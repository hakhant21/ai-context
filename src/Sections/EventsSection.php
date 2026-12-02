<?php

declare(strict_types=1);

namespace Hakhant\AiContext\Sections;

use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Artisan;
use Throwable;

final class EventsSection implements Section
{
    use WritesFiles;

    public function __construct(private readonly Container $app) {}

    public function name(): string
    {
        return 'events';
    }

    public function generate(string $dir): void
    {
        $data = $this->fromArtisan() ?? $this->fromFilesystem();

        $this->putJson($dir.'/events.json', $data);
    }

    /**
     * @return array{events: array<string, array{listeners: array<int, string>}>, listeners: array<int, string>}|null
     */
    private function fromArtisan(): ?array
    {
        try {
            Artisan::call('event:list', ['--json' => true]);
        } catch (Throwable) {
            return null;
        }

        $decoded = json_decode(Artisan::output(), true);

        if (! is_array($decoded)) {
            return null;
        }

        $events = [];

        foreach ($decoded as $row) {
            if (! is_array($row)) {
                continue;
            }

            $event = (string) ($row['event'] ?? '');
            $listeners = array_values(array_filter(array_map('strval', (array) ($row['listeners'] ?? []))));

            if ($event === '') {
                continue;
            }

            $events[ltrim($event, '\\')] = ['listeners' => $listeners];
        }

        return [
            'events' => $events,
            'listeners' => array_values(array_unique(array_merge(...array_map(
                fn (array $e) => $e['listeners'],
                $events !== [] ? array_values($events) : [[]]
            )))),
        ];
    }

    /**
     * @return array{events: array<string, array{listeners: array<int, string>}>, listeners: array<int, string>}
     */
    private function fromFilesystem(): array
    {
        $events = [];

        foreach ($this->phpFiles($this->app->basePath('app/Events')) as $file) {
            $code = (string) file_get_contents($file);

            if (! preg_match('/\bclass\s+(\w+)/', $code, $m)) {
                continue;
            }

            $events[$this->fqcnFrom($code, $m[1])] = ['listeners' => []];
        }

        $provider = $this->app->basePath('app/Providers/EventServiceProvider.php');

        if (is_file($provider)) {
            $code = (string) file_get_contents($provider);

            if (preg_match('/\$listen\s*=\s*\[(.*?)\];/s', $code, $block)) {
                preg_match_all('/([\\\\\w]+::class)\s*=>\s*\[(.*?)\]/s', $block[1], $pairs, PREG_SET_ORDER);

                foreach ($pairs as $pair) {
                    preg_match_all('/([\\\\\w]+::class)/', $pair[2], $found);

                    $event = ltrim($pair[1], '\\');
                    $events[$event] = [
                        'listeners' => array_values(array_map(fn (string $l) => ltrim($l, '\\'), $found[1])),
                    ];
                }
            }
        }

        $listeners = [];

        foreach ($events as $event) {
            foreach ($event['listeners'] as $listener) {
                $listeners[$listener] = true;
            }
        }

        return [
            'events' => $events,
            'listeners' => array_keys($listeners),
        ];
    }
}
