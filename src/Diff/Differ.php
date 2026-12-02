<?php

declare(strict_types=1);

namespace Hakhant\AiContext\Diff;

final class Differ
{
    private const JSON_SECTIONS = ['routes', 'jobs', 'events', 'classes', 'models'];

    public function compare(string $beforeDir, string $afterDir): DiffResult
    {
        $sections = [];

        foreach (self::JSON_SECTIONS as $name) {
            $before = $this->loadJson($beforeDir.'/'.$name.'.json');
            $after = $this->loadJson($afterDir.'/'.$name.'.json');

            if ($before === null || $after === null) {
                continue;
            }

            if ($name === 'events') {
                $before = $before['events'] ?? [];
                $after = $after['events'] ?? [];
            }

            if ($name === 'routes') {
                $before = $this->keyRoutes($before);
                $after = $this->keyRoutes($after);
            }

            $sections[$name] = $this->diffKeyed($before, $after);
        }

        $treeBefore = $this->loadLines($beforeDir.'/tree.txt');
        $treeAfter = $this->loadLines($afterDir.'/tree.txt');

        if ($treeBefore !== null && $treeAfter !== null) {
            $sections['tree'] = [
                'added' => array_values(array_diff($treeAfter, $treeBefore)),
                'removed' => array_values(array_diff($treeBefore, $treeAfter)),
                'changed' => [],
            ];
        }

        $hashesBefore = $this->loadJson($beforeDir.'/tree-hashes.json');
        $hashesAfter = $this->loadJson($afterDir.'/tree-hashes.json');

        if ($hashesBefore !== null && $hashesAfter !== null) {
            $changed = [];

            foreach ($hashesBefore as $path => $beforeHash) {
                if (array_key_exists($path, $hashesAfter) && $hashesAfter[$path] !== $beforeHash) {
                    $changed[$path] = [
                        'fields' => ['sha1' => ['before' => $beforeHash, 'after' => $hashesAfter[$path]]],
                        'before' => $beforeHash,
                        'after' => $hashesAfter[$path],
                    ];
                }
            }

            $sections['tree-hashes'] = [
                'added' => array_values(array_diff(array_keys($hashesAfter), array_keys($hashesBefore))),
                'removed' => array_values(array_diff(array_keys($hashesBefore), array_keys($hashesAfter))),
                'changed' => $changed,
            ];
        }

        return new DiffResult($sections);
    }

    /**
     * @param  array<int, array<string, mixed>>  $routes
     * @return array<string, array<string, mixed>>
     */
    private function keyRoutes(array $routes): array
    {
        $keyed = [];

        foreach ($routes as $route) {
            $key = (is_array($route['method'] ?? null) ? implode('|', $route['method']) : (string) ($route['method'] ?? ''))
                .' '.(string) ($route['uri'] ?? '');

            $keyed[$key] = $route;
        }

        return $keyed;
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    private function diffKeyed(array $before, array $after): array
    {
        $added = array_values(array_diff(array_keys($after), array_keys($before)));
        $removed = array_values(array_diff(array_keys($before), array_keys($after)));
        $changed = [];

        foreach ($before as $key => $oldValue) {
            if (! array_key_exists($key, $after)) {
                continue;
            }

            $newValue = $after[$key];

            if ($oldValue === $newValue) {
                continue;
            }

            $fields = [];

            foreach ((array) $newValue as $field => $newFieldValue) {
                $oldFieldValue = is_array($oldValue) && array_key_exists($field, $oldValue)
                    ? $oldValue[$field]
                    : null;

                if ($oldFieldValue !== $newFieldValue) {
                    $fields[$field] = ['before' => $oldFieldValue, 'after' => $newFieldValue];
                }
            }

            $changed[$key] = [
                'fields' => $fields,
                'before' => $oldValue,
                'after' => $newValue,
            ];
        }

        return ['added' => $added, 'removed' => $removed, 'changed' => $changed];
    }

    private function loadJson(string $path): ?array
    {
        if (! is_file($path)) {
            return null;
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @return array<int, string>|null
     */
    private function loadLines(string $path): ?array
    {
        if (! is_file($path)) {
            return null;
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        return $lines === false ? [] : array_values($lines);
    }
}
