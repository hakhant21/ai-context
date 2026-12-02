<?php

declare(strict_types=1);

namespace Hakhant\AiContext\Sections;

use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

final class SectionRegistry
{
    /**
     * @param  array<string, class-string<Section>>  $sections
     */
    public function __construct(
        private readonly Container $app,
        private readonly array $sections,
    ) {}

    /**
     * @return array<string>
     */
    public function names(): array
    {
        return array_keys($this->sections);
    }

    /**
     * @param  array<string>  $only
     * @return array<string, Section>
     */
    public function only(array $only): array
    {
        $resolved = [];

        foreach ($only as $name) {
            $resolved[$name] = $this->get($name);
        }

        return $resolved;
    }

    /**
     * @return array<string, Section>
     */
    public function all(): array
    {
        return $this->only($this->names());
    }

    public function get(string $name): Section
    {
        if (! isset($this->sections[$name])) {
            throw new InvalidArgumentException("Unknown AI context section [{$name}].");
        }

        $class = $this->sections[$name];

        return new $class($this->app);
    }
}
