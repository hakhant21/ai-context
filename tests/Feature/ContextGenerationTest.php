<?php

declare(strict_types=1);

namespace Hakhant\AiContext\Tests\Feature;

use Hakhant\AiContext\Tests\TestCase;

final class ContextGenerationTest extends TestCase
{
    public function test_context_command_succeeds_and_writes_manifest(): void
    {
        $this->artisan('ai:context')->assertExitCode(0);

        $outputPath = config('ai-context.output_path');

        $this->assertFileExists($outputPath.'/manifest.json');
        $this->assertFileExists($outputPath.'/tree.txt');
        $this->assertFileExists($outputPath.'/routes.json');
    }

    public function test_check_fails_when_stale_file_present(): void
    {
        $this->artisan('ai:context')->assertExitCode(0);

        file_put_contents(config('ai-context.output_path').'/stale.txt', 'stale');

        $this->artisan('ai:context', ['--check' => true])->assertExitCode(1);
    }

    public function test_check_passes_after_regeneration(): void
    {
        $this->artisan('ai:context')->assertExitCode(0);

        $this->artisan('ai:context', ['--check' => true])->assertExitCode(0);
    }

    public function test_baseline_command_writes_baseline(): void
    {
        $this->artisan('ai:baseline', ['name' => 'test-base', '--force' => true])->assertExitCode(0);

        $dir = config('ai-context.baselines_path').'/test-base';

        $this->assertFileExists($dir.'/manifest.json');
        $this->assertFileExists($dir.'/classes.json');
    }

    public function test_diff_command_writes_reports(): void
    {
        $this->artisan('ai:context')->assertExitCode(0);
        $this->artisan('ai:baseline', ['name' => 'diff-base', '--force' => true])->assertExitCode(0);
        $this->artisan('ai:diff', ['baseline' => 'diff-base'])->assertExitCode(0);

        $dir = config('ai-context.baselines_path').'/diff-base';

        $this->assertFileExists($dir.'/diff-report.md');
        $this->assertFileExists($dir.'/diff-report.json');
    }
}
