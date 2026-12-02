<?php

declare(strict_types=1);

namespace Hakhant\AiContext\Console;

use Hakhant\AiContext\Diff\Differ;
use Hakhant\AiContext\Diff\RiskFlags;
use Illuminate\Console\Command;

final class DiffCommand extends Command
{
    protected $signature = 'ai:diff
        {baseline : Baseline name to diff against}
        {--strict= : Comma-separated sections that must not have removed/changed entries}
        {--allow-change= : Comma-separated sections exempted from --strict}
        {--report : Print the markdown report to stdout}';

    protected $description = 'Diff the current AI context against a baseline';

    public function handle(): int
    {
        $baseline = (string) $this->argument('baseline');
        $baselineDir = rtrim((string) config('ai-context.baselines_path'), '/').'/'.$baseline;
        $currentDir = (string) config('ai-context.output_path');

        if (! is_dir($baselineDir)) {
            $this->error("Baseline [{$baseline}] not found at {$baselineDir}");

            return self::FAILURE;
        }

        if (! is_dir($currentDir)) {
            $this->error('Generated context missing. Run ai:context first.');

            return self::FAILURE;
        }

        $diff = (new Differ())->compare($baselineDir, $currentDir);
        $flags = RiskFlags::fromDiff($diff);

        file_put_contents(
            $baselineDir.'/diff-report.json',
            json_encode($diff->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n"
        );
        file_put_contents($baselineDir.'/diff-report.md', $diff->toMarkdown($flags));

        $this->info("Diff report written to {$baselineDir}/diff-report.md");

        if ($this->option('report')) {
            $this->line($diff->toMarkdown($flags));
        }

        return $this->guardStrict($diff) ? self::FAILURE : self::SUCCESS;
    }

    private function guardStrict(\Hakhant\AiContext\Diff\DiffResult $diff): bool
    {
        $strict = $this->option('strict');

        if (is_string($strict) && trim($strict) !== '') {
            $strict = array_values(array_filter(array_map('trim', explode(',', $strict))));
        } else {
            $strict = (array) config('ai-context.strict_diff_defaults', []);
        }

        $allow = $this->option('allow-change');
        $allow = is_string($allow) && trim($allow) !== ''
            ? array_values(array_filter(array_map('trim', explode(',', $allow))))
            : [];

        $failed = false;

        foreach ($strict as $section) {
            if (in_array($section, $allow, true)) {
                continue;
            }

            $changes = $diff->changesFor($section);

            if ($changes['removed'] !== [] || $changes['changed'] !== []) {
                $this->error("Strict check failed for section [{$section}]: removed or changed entries detected.");
                $failed = true;
            }
        }

        return $failed;
    }
}
