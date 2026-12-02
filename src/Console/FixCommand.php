<?php

declare(strict_types=1);

namespace Hakhant\AiContext\Console;

use Hakhant\AiContext\CrossReference\CrossReference;
use Hakhant\AiContext\Fix\ReferenceFixer;
use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

final class FixCommand extends Command
{
    protected $signature = 'ai:fix
        {baseline : Baseline name}
        {--apply : Actually apply the patch (default is dry-run)}
        {--map= : Manual mappings, e.g. "Old\\Fqcn=>New\\Fqcn,Other=>Newer"}';

    protected $description = 'Suggest or apply fixes for dangling class references';

    public function handle(): int
    {
        $baseline = (string) $this->argument('baseline');
        $baselineDir = rtrim((string) config('ai-context.baselines_path'), '/').'/'.$baseline;
        $currentDir = (string) config('ai-context.output_path');

        if (! is_dir($baselineDir)) {
            $this->error("Baseline [{$baseline}] not found at {$baselineDir}");

            return self::FAILURE;
        }

        $dangling = (new CrossReference())->analyze($baselineDir, $currentDir)['dangling_references'];
        $manualMap = $this->parseMap((string) $this->option('map'));

        $result = (new ReferenceFixer())->build($baselineDir, $currentDir, $dangling, $manualMap);

        file_put_contents($baselineDir.'/fix.patch', $result['patch']);
        file_put_contents($baselineDir.'/fix-report.md', $result['report']);

        $this->info("Fix report written to {$baselineDir}/fix-report.md");

        foreach ($result['mapping'] as $old => $new) {
            $this->line("  {$old} → {$new}");
        }

        foreach ($result['unresolved'] as $fqcn) {
            $this->warn("Unresolved: {$fqcn} (pass --map)");
        }

        if (! $this->option('apply')) {
            $this->info('Dry-run only. Re-run with --apply to apply the patch.');

            return self::SUCCESS;
        }

        if (trim($result['patch']) === '') {
            $this->info('Nothing to apply.');

            return self::SUCCESS;
        }

        $apply = new Process(['git', 'apply', '--recount', $baselineDir.'/fix.patch']);
        $apply->run();

        if (! $apply->isSuccessful()) {
            $this->error('git apply failed:'."\n".$apply->getErrorOutput().$apply->getOutput());

            return self::FAILURE;
        }

        $failing = (new ReferenceFixer())->lint($result['files']);

        if ($failing !== []) {
            $revert = new Process(array_merge(['git', 'checkout', '--'], $failing));
            $revert->run();

            foreach ($failing as $file) {
                $this->error("Lint failed after patch, reverted: {$file}");
            }

            return self::FAILURE;
        }

        $this->info('Patch applied and linted successfully.');

        return self::SUCCESS;
    }

    /**
     * @return array<string, string>
     */
    private function parseMap(string $map): array
    {
        $result = [];

        foreach (explode(',', $map) as $pair) {
            $pair = trim($pair);

            if ($pair === '' || ! str_contains($pair, '=>')) {
                continue;
            }

            [$old, $new] = array_map('trim', explode('=>', $pair, 2));

            if ($old !== '' && $new !== '') {
                $result[$old] = $new;
            }
        }

        return $result;
    }
}
