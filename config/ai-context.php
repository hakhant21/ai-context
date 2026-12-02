<?php

declare(strict_types=1);

use Hakhant\AiContext\Sections\ClassesSection;
use Hakhant\AiContext\Sections\CommandsSection;
use Hakhant\AiContext\Sections\ConfigSection;
use Hakhant\AiContext\Sections\EventsSection;
use Hakhant\AiContext\Sections\HashesSection;
use Hakhant\AiContext\Sections\JobsSection;
use Hakhant\AiContext\Sections\ModelsSection;
use Hakhant\AiContext\Sections\RoutesSection;
use Hakhant\AiContext\Sections\TreeSection;

return [
    'output_path' => base_path('.ai/generated'),
    'baselines_path' => base_path('.ai/baselines'),
    'scan_roots' => ['app', 'routes', 'config', 'database', 'tests'],
    'skip_path_prefixes' => ['storage/', 'bootstrap/cache/'],
    'sections' => [
        'routes' => RoutesSection::class,
        'commands' => CommandsSection::class,
        'events' => EventsSection::class,
        'jobs' => JobsSection::class,
        'tree' => TreeSection::class,
        'tree-hashes' => HashesSection::class,
        'classes' => ClassesSection::class,
        'config' => ConfigSection::class,
        'models' => ModelsSection::class,
    ],
    'strict_diff_defaults' => ['routes', 'jobs', 'events'],
    'fix' => [
        'overlap_threshold' => 0.6,
        'lint_command' => [PHP_BINARY, '-l'],
    ],
];
