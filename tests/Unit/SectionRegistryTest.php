<?php

declare(strict_types=1);

namespace Hakhant\AiContext\Tests\Unit;

use Hakhant\AiContext\Sections\RoutesSection;
use Hakhant\AiContext\Sections\SectionRegistry;
use Hakhant\AiContext\Sections\TreeSection;
use Hakhant\AiContext\Tests\TestCase;
use InvalidArgumentException;

final class SectionRegistryTest extends TestCase
{
    public function test_all_returns_nine_sections(): void
    {
        $registry = $this->app->make(SectionRegistry::class);

        $this->assertCount(9, $registry->all());
        $this->assertCount(9, $registry->names());
    }

    public function test_only_filters_correctly(): void
    {
        $registry = $this->app->make(SectionRegistry::class);

        $only = $registry->only(['routes', 'tree']);

        $this->assertCount(2, $only);
        $this->assertInstanceOf(RoutesSection::class, $only['routes']);
        $this->assertInstanceOf(TreeSection::class, $only['tree']);
    }

    public function test_only_rejects_unknown_sections(): void
    {
        $registry = $this->app->make(SectionRegistry::class);

        $this->expectException(InvalidArgumentException::class);

        $registry->only(['nope']);
    }
}
