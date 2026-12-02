<?php

declare(strict_types=1);

namespace Hakhant\AiContext\Sections;

use Illuminate\Contracts\Container\Container;

final class ConfigSection implements Section
{
    use WritesFiles;

    public function __construct(private readonly Container $app) {}

    public function name(): string
    {
        return 'config';
    }

    public function generate(string $dir): void
    {
        $keys = array_keys($this->app['config']->all());

        sort($keys);

        $this->putFile($dir.'/config-keys.txt', implode("\n", $keys)."\n");
    }
}
