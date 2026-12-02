<?php

declare(strict_types=1);

namespace Hakhant\AiContext\Tests\Unit;

use Hakhant\AiContext\Diff\Differ;
use Hakhant\AiContext\Diff\DiffResult;
use Hakhant\AiContext\Diff\RiskFlags;
use Hakhant\AiContext\Tests\TestCase;

final class DifferTest extends TestCase
{
    private string $beforeDir;
    private string $afterDir;

    protected function setUp(): void
    {
        parent::setUp();

        $root = sys_get_temp_dir().'/ai-ctx-differ-'.uniqid();
        $this->beforeDir = $root.'/before';
        $this->afterDir = $root.'/after';

        mkdir($this->beforeDir, 0755, true);
        mkdir($this->afterDir, 0755, true);

        file_put_contents($this->beforeDir.'/routes.json', json_encode([
            ['method' => 'GET', 'uri' => 'a', 'name' => 'a', 'action' => 'A', 'middleware' => []],
            ['method' => 'GET', 'uri' => 'b', 'name' => 'b', 'action' => 'B', 'middleware' => []],
        ]));

        file_put_contents($this->afterDir.'/routes.json', json_encode([
            ['method' => 'GET', 'uri' => 'a', 'name' => 'a', 'action' => 'A2', 'middleware' => []],
            ['method' => 'GET', 'uri' => 'c', 'name' => 'c', 'action' => 'C', 'middleware' => []],
        ]));

        file_put_contents($this->beforeDir.'/jobs.json', json_encode([
            'App\\Jobs\\OldJob' => ['file' => 'app/Jobs/OldJob.php', 'payload' => ['int $x']],
        ]));

        file_put_contents($this->afterDir.'/jobs.json', json_encode([
            'App\\Jobs\\OldJob' => ['file' => 'app/Jobs/OldJob.php', 'payload' => ['int $x', 'string $y']],
        ]));

        file_put_contents($this->beforeDir.'/tree.txt', "a.php\nb.php\n");
        file_put_contents($this->afterDir.'/tree.txt', "a.php\nc.php\n");
    }

    public function test_compare_detects_added_removed_changed(): void
    {
        $diff = (new Differ())->compare($this->beforeDir, $this->afterDir);

        $this->assertInstanceOf(DiffResult::class, $diff);

        $routes = $diff->changesFor('routes');
        $this->assertSame(['GET c'], $routes['added']);
        $this->assertSame(['GET b'], $routes['removed']);
        $this->assertCount(1, $routes['changed']);

        $jobs = $diff->changesFor('jobs');
        $this->assertCount(1, $jobs['changed']);
        $this->assertArrayHasKey('payload', $jobs['changed']['App\\Jobs\\OldJob']['fields']);
    }

    public function test_summary_and_markdown(): void
    {
        $diff = (new Differ())->compare($this->beforeDir, $this->afterDir);

        $summary = $diff->summary();
        $this->assertSame(1, $summary['routes']['added']);
        $this->assertSame(1, $summary['routes']['removed']);

        $flags = RiskFlags::fromDiff($diff);
        $this->assertNotEmpty($flags);
        $this->assertStringContainsString('Job payload changed', implode("\n", $flags));

        $markdown = $diff->toMarkdown($flags);
        $this->assertStringContainsString('# Context Diff Report', $markdown);
        $this->assertStringContainsString('## routes', $markdown);
    }

    public function test_tree_line_diff(): void
    {
        $diff = (new Differ())->compare($this->beforeDir, $this->afterDir);
        $tree = $diff->changesFor('tree');

        $this->assertSame(['c.php'], $tree['added']);
        $this->assertSame(['b.php'], $tree['removed']);
    }
}
