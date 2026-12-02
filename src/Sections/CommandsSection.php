<?php

declare(strict_types=1);

namespace Hakhant\AiContext\Sections;

use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Artisan;

final class CommandsSection implements Section
{
    use WritesFiles;

    public function __construct(private readonly Container $app) {}

    public function name(): string
    {
        return 'commands';
    }

    public function generate(string $dir): void
    {
        Artisan::call('list', ['--format' => 'json']);

        $decoded = json_decode(Artisan::output(), true);

        $this->putJson($dir.'/commands.json', is_array($decoded) ? $decoded : []);
    }
}
