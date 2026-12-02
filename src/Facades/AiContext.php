<?php

declare(strict_types=1);

namespace Hakhant\AiContext\Facades;

use Hakhant\AiContext\Sections\SectionRegistry;
use Illuminate\Support\Facades\Facade;

/**
 * @method static array<string> names()
 * @method static array<string, \Hakhant\AiContext\Sections\Section> only(array $only)
 * @method static array<string, \Hakhant\AiContext\Sections\Section> all()
 * @method static \Hakhant\AiContext\Sections\Section get(string $name)
 *
 * @see SectionRegistry
 */
final class AiContext extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return SectionRegistry::class;
    }
}
