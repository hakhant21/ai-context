<?php

declare(strict_types=1);

namespace Hakhant\AiContext\Sections;

interface Section
{
    public function name(): string;

    public function generate(string $dir): void;
}
