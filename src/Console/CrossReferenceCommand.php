<?php

declare(strict_types=1);

namespace Hakhant\AiContext\Console;

use Hakhant\AiContext\CrossReference\CrossReference;
use Illuminate\Console\Command;

final class CrossReferenceCommand extends Command
{
    protected $signature = 'ai:cross-ref
        {baseline : Baseline name}
        {--report : Print the markdown report to stdout}';

    protected $description = 'Cross-reference a baseline against the current context';

    public function handle(): int
    {
        $baseline = (string) $this->argument('baseline');
        $baselineDir = rtrim((string) config('ai-context.baselines_path'), '/').'/'.$baseline;
        $currentDir = (string) config('ai-context.output_path');

        if (! is_dir($baselineDir)) {
            $this->error("Baseline [{$baseline}] not found at {$baselineDir}");

            return self::FAILURE;
        }

        $analyzer = new CrossReference();
        $analysis = $analyzer->analyze($baselineDir, $currentDir);

        file_put_contents(
            $baselineDir.'/cross-ref.json',
            json_encode($analysis, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n"
        );
        file_put_contents($baselineDir.'/cross-ref.md', $analyzer->toMarkdown($analysis));

        $this->info("Cross-reference written to {$baselineDir}/cross-ref.md");

        if ($this->option('report')) {
            $this->line($analyzer->toMarkdown($analysis));
        }

        if ($analysis['dangling_references'] !== []) {
            fwrite(STDERR, 'Warning: dangling references detected (see cross-ref report).'."\n");
        }

        return self::SUCCESS;
    }
}
