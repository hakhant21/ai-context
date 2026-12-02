<?php

declare(strict_types=1);

namespace Hakhant\AiContext\CrossReference;

use Hakhant\AiContext\Diff\Differ;

final class CrossReference
{
    public function analyze(string $baselineDir, string $currentDir): array
    {
        $diff = (new Differ())->compare($baselineDir, $currentDir);

        $touchedTestFiles = $this->touchedTestFiles($baselineDir, $currentDir);
        $removedClasses = $diff->changesFor('classes')['removed'];
        $addedClasses = $diff->changesFor('classes')['added'];

        $dangling = [];

        foreach ($removedClasses as $fqcn) {
            $short = $this->shortName($fqcn);
            $hits = $this->grep($short);

            if ($hits !== []) {
                $dangling[] = [
                    'class' => $fqcn,
                    'short' => $short,
                    'files' => $hits,
                ];
            }
        }

        $orphaned = [];

        foreach ($addedClasses as $fqcn) {
            $short = $this->shortName($fqcn);
            $selfFile = null;

            $currentClasses = $this->loadJson($currentDir.'/classes.json');
            $selfFile = $currentClasses[$fqcn]['file'] ?? null;
            $refs = $this->grep($short, $selfFile);

            if ($refs === []) {
                $orphaned[] = ['class' => $fqcn, 'short' => $short];
            }
        }

        $untestedChanges = [];

        if ($touchedTestFiles === []) {
            foreach (['routes', 'jobs', 'events', 'classes', 'models'] as $section) {
                $changes = $diff->changesFor($section);

                if ($changes['added'] !== [] || $changes['removed'] !== [] || $changes['changed'] !== []) {
                    $untestedChanges[] = $section;
                }
            }
        }

        $missingTestUpdates = [];

        foreach (array_keys($diff->changesFor('classes')['changed']) as $fqcn) {
            $expectedTest = 'tests/'.str_replace('\\', '/', $fqcn).'Test.php';

            if (! in_array($expectedTest, $touchedTestFiles, true)) {
                $missingTestUpdates[] = $fqcn;
            }
        }

        return [
            'untested_changes' => $untestedChanges,
            'orphaned_additions' => $orphaned,
            'dangling_references' => $dangling,
            'missing_test_updates' => $missingTestUpdates,
            'test_files_touched' => $touchedTestFiles,
        ];
    }

    public function toMarkdown(array $analysis): string
    {
        $md = ['# Cross Reference Report', ''];

        $md[] = '## Untested changes';
        $md[] = '';

        if ($analysis['untested_changes'] === []) {
            $md[] = 'None.';
        } else {
            foreach ($analysis['untested_changes'] as $section) {
                $md[] = sprintf('- %s changed without any test file being touched', $section);
            }
        }

        $md[] = '';
        $md[] = '## Orphaned additions';
        $md[] = '';

        if ($analysis['orphaned_additions'] === []) {
            $md[] = 'None.';
        } else {
            foreach ($analysis['orphaned_additions'] as $item) {
                $md[] = sprintf('- `%s` added but never referenced', $item['class']);
            }
        }

        $md[] = '';
        $md[] = '## Dangling references';
        $md[] = '';

        if ($analysis['dangling_references'] === []) {
            $md[] = 'None.';
        } else {
            $md[] = sprintf('❌ Dangling references: %d', count($analysis['dangling_references']));
            $md[] = '';

            foreach ($analysis['dangling_references'] as $item) {
                $md[] = sprintf('- `%s` removed but still referenced in:', $item['class']);
                $md[] = sprintf('  - %s', implode(', ', $item['files']));
            }
        }

        $md[] = '';
        $md[] = '## Missing test updates';
        $md[] = '';

        if ($analysis['missing_test_updates'] === []) {
            $md[] = 'None.';
        } else {
            foreach ($analysis['missing_test_updates'] as $fqcn) {
                $md[] = sprintf('- `%s` changed without a matching test update', $fqcn);
            }
        }

        return implode("\n", $md)."\n";
    }

    /**
     * Test files whose hashes changed between baseline and current.
     *
     * @return array<int, string>
     */
    private function touchedTestFiles(string $baselineDir, string $currentDir): array
    {
        $before = $this->loadJson($baselineDir.'/tree-hashes.json');
        $after = $this->loadJson($currentDir.'/tree-hashes.json');

        if ($before === null || $after === null) {
            return [];
        }

        $touched = [];

        foreach ($after as $path => $hash) {
            if (! str_starts_with($path, 'tests/')) {
                continue;
            }

            if (! array_key_exists($path, $before) || $before[$path] !== $hash) {
                $touched[] = $path;
            }
        }

        sort($touched);

        return $touched;
    }

    /**
     * Grep the app/ tree for a class short name.
     *
     * @return array<int, string>
     */
    private function grep(string $shortName, ?string $excludeFile = null): array
    {
        $appDir = getcwd().'/app';

        if (! is_dir($appDir)) {
            return [];
        }

        $hits = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($appDir, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.php')) {
                continue;
            }

            $rel = 'app/'.str_replace('\\', '/', $iterator->getSubPathName());

            if ($excludeFile !== null && $rel === $excludeFile) {
                continue;
            }

            $code = (string) file_get_contents($file->getPathname());

            if (preg_match('/\b'.preg_quote($shortName, '/').'\b/', $code)) {
                $hits[] = $rel;
            }
        }

        return $hits;
    }

    private function shortName(string $fqcn): string
    {
        $pos = strrpos($fqcn, '\\');

        return $pos === false ? $fqcn : substr($fqcn, $pos + 1);
    }

    private function loadJson(string $path): ?array
    {
        if (! is_file($path)) {
            return null;
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        return is_array($decoded) ? $decoded : [];
    }
}
