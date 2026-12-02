<?php

declare(strict_types=1);

namespace Hakhant\AiContext\Fix;

use Hakhant\AiContext\Diff\Differ;
use Symfony\Component\Process\Process;

final class ReferenceFixer
{
    /**
     * Build a patch (and report) that rewrites dangling references to removed classes.
     *
     * @param  array<int, array{class: string, short: string, files: array<int, string>}>  $dangling
     * @param  array<string, string>  $manualMap
     * @return array{patch: string, report: string, files: array<int, string>, mapping: array<string, string>, unresolved: array<int, string>}
     */
    public function build(string $baselineDir, string $currentDir, array $dangling, array $manualMap): array
    {
        $diff = (new Differ())->compare($baselineDir, $currentDir);
        $addedClasses = $diff->changesFor('classes')['added'];

        $mapping = $manualMap;
        $unresolved = [];

        foreach ($dangling as $entry) {
            $oldFqcn = $entry['class'];

            if (isset($mapping[$oldFqcn])) {
                continue;
            }

            $guess = $this->guessReplacement($entry['short'], $oldFqcn, $addedClasses, $baselineDir, $currentDir);

            if ($guess !== null) {
                $mapping[$oldFqcn] = $guess;
            } else {
                $unresolved[] = $oldFqcn;
            }
        }

        $changedFiles = [];

        foreach ($mapping as $oldFqcn => $newFqcn) {
            $oldShort = $this->shortName($oldFqcn);
            $newShort = $this->shortName($newFqcn);

            $files = $this->filesFor($oldFqcn, $dangling);

            if ($files === []) {
                $files = $this->grepFiles($oldShort);
            }

            foreach ($files as $file) {
                $abs = getcwd().'/'.$file;

                if (! is_file($abs)) {
                    continue;
                }

                $original = (string) file_get_contents($abs);
                $updated = $this->rewrite($original, $oldFqcn, $newFqcn, $oldShort, $newShort);

                if ($updated !== $original) {
                    $changedFiles[$file] = $updated;
                }
            }
        }

        $patch = '';

        foreach ($changedFiles as $file => $updated) {
            $patch .= $this->unifiedDiff($file, (string) file_get_contents(getcwd().'/'.$file), $updated);
        }

        return [
            'patch' => $patch,
            'report' => $this->buildReport($mapping, $unresolved, array_keys($changedFiles)),
            'files' => array_keys($changedFiles),
            'mapping' => $mapping,
            'unresolved' => $unresolved,
        ];
    }

    /**
     * Lint PHP files; returns the list of files failing `php -l`.
     *
     * @param  array<int, string>  $files
     * @return array<int, string>
     */
    public function lint(array $files): array
    {
        $lintCommand = (array) config('ai-context.fix.lint_command', [PHP_BINARY, '-l']);
        $failing = [];

        foreach ($files as $file) {
            if (! str_ends_with($file, '.php')) {
                continue;
            }

            $process = new Process(array_merge($lintCommand, [getcwd().'/'.$file]));
            $process->run();

            if (! $process->isSuccessful()) {
                $failing[] = $file;
            }
        }

        return $failing;
    }

    /**
     * @param  array<int, string>  $addedClasses
     */
    private function guessReplacement(string $short, string $oldFqcn, array $addedClasses, string $baselineDir, string $currentDir): ?string
    {
        foreach ($addedClasses as $fqcn) {
            if ($this->shortName($fqcn) === $short) {
                return $fqcn;
            }
        }

        $before = $this->loadJson($baselineDir.'/classes.json');
        $after = $this->loadJson($currentDir.'/classes.json');
        $oldMethods = $before[$oldFqcn]['methods'] ?? [];

        if ($oldMethods === []) {
            return null;
        }

        $threshold = (float) config('ai-context.fix.overlap_threshold', 0.6);
        $best = null;
        $bestScore = 0.0;

        foreach ($addedClasses as $fqcn) {
            $newMethods = $after[$fqcn]['methods'] ?? [];

            if ($newMethods === []) {
                continue;
            }

            $intersection = count(array_intersect($oldMethods, $newMethods));
            $union = count(array_unique(array_merge($oldMethods, $newMethods)));
            $score = $union > 0 ? $intersection / $union : 0.0;

            if ($score >= $threshold && $score > $bestScore) {
                $best = $fqcn;
                $bestScore = $score;
            }
        }

        return $best;
    }

    /**
     * @param  array<int, array{class: string, short: string, files: array<int, string>}>  $dangling
     * @return array<int, string>
     */
    private function filesFor(string $oldFqcn, array $dangling): array
    {
        foreach ($dangling as $entry) {
            if ($entry['class'] === $oldFqcn) {
                return $entry['files'];
            }
        }

        return [];
    }

    /**
     * @return array<int, string>
     */
    private function grepFiles(string $short): array
    {
        $appDir = getcwd().'/app';

        if (! is_dir($appDir)) {
            return [];
        }

        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($appDir, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.php')) {
                $rel = 'app/'.str_replace('\\', '/', $iterator->getSubPathName());
                $code = (string) file_get_contents($file->getPathname());

                if (preg_match('/\b'.preg_quote($short, '/').'\b/', $code)) {
                    $files[] = $rel;
                }
            }
        }

        return $files;
    }

    private function rewrite(string $code, string $oldFqcn, string $newFqcn, string $oldShort, string $newShort): string
    {
        $oldQuoted = preg_quote($oldFqcn, '/');

        $code = (string) preg_replace_callback(
            '/^use\s+'.$oldQuoted.'\s+as\s+(\w+)\s*;/m',
            fn (array $m) => 'use '.$newFqcn.' as '.$m[1].';',
            $code
        );

        $code = (string) preg_replace_callback(
            '/^use\s+'.$oldQuoted.'\s*;/m',
            fn (array $m) => 'use '.$newFqcn.';',
            $code
        );

        $oldShortQuoted = preg_quote($oldShort, '/');

        $code = (string) preg_replace('/\bnew\s+'.$oldShortQuoted.'\s*\(/', 'new '.$newShort.'(', $code);
        $code = (string) preg_replace('/\b'.$oldShortQuoted.'::/', $newShort.'::', $code);
        $code = (string) preg_replace('/instanceof\s+'.$oldShortQuoted.'\b/', 'instanceof '.$newShort, $code);
        $code = (string) preg_replace('/([(\s,])'.$oldShortQuoted.'\s+\$/', '$1'.$newShort.' $', $code);

        return $code;
    }

    private function unifiedDiff(string $file, string $before, string $after): string
    {
        $tmpDir = sys_get_temp_dir().'/ai-ctx-'.uniqid();
        mkdir($tmpDir, 0755, true);

        $oldFile = $tmpDir.'/old';
        $newFile = $tmpDir.'/new';

        file_put_contents($oldFile, $before);
        file_put_contents($newFile, $after);

        $process = new Process(['diff', '-u', '--label', 'a/'.$file, '--label', 'b/'.$file, $oldFile, $newFile]);
        $process->run();

        @unlink($oldFile);
        @unlink($newFile);
        @rmdir($tmpDir);

        return $process->getOutput();
    }

    /**
     * @param  array<string, string>  $mapping
     * @param  array<int, string>  $unresolved
     * @param  array<int, string>  $files
     */
    private function buildReport(array $mapping, array $unresolved, array $files): string
    {
        $md = ['# Fix Report', ''];

        $md[] = '## Replacements';
        $md[] = '';

        if ($mapping === []) {
            $md[] = 'None.';
        } else {
            foreach ($mapping as $old => $new) {
                $md[] = sprintf('- `%s` → `%s`', $old, $new);
            }
        }

        $md[] = '';
        $md[] = '## Files to change';
        $md[] = '';

        if ($files === []) {
            $md[] = 'None.';
        } else {
            foreach ($files as $file) {
                $md[] = sprintf('- `%s`', $file);
            }
        }

        $md[] = '';
        $md[] = '## Unresolved';
        $md[] = '';

        if ($unresolved === []) {
            $md[] = 'None.';
        } else {
            foreach ($unresolved as $fqcn) {
                $md[] = sprintf('- `%s` — supply a manual mapping with --map', $fqcn);
            }
        }

        return implode("\n", $md)."\n";
    }

    private function shortName(string $fqcn): string
    {
        $pos = strrpos($fqcn, '\\');

        return $pos === false ? $fqcn : substr($fqcn, $pos + 1);
    }

    private function loadJson(string $path): array
    {
        if (! is_file($path)) {
            return [];
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        return is_array($decoded) ? $decoded : [];
    }
}
