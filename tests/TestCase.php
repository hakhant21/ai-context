<?php

declare(strict_types=1);

namespace Hakhant\AiContext\Tests;

use Hakhant\AiContext\AiContextServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app)
    {
        return [AiContextServiceProvider::class];
    }

    protected function defineEnvironment($app)
    {
        $root = sys_get_temp_dir().'/ai-ctx-test-'.getmypid();

        $app['config']->set('ai-context.output_path', $root.'/generated');
        $app['config']->set('ai-context.baselines_path', $root.'/baselines');
    }

    protected function tearDown(): void
    {
        $root = sys_get_temp_dir().'/ai-ctx-test-'.getmypid();

        if (is_dir($root)) {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );

            foreach ($iterator as $file) {
                $file->isDir() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
            }

            @rmdir($root);
        }

        parent::tearDown();
    }
}
