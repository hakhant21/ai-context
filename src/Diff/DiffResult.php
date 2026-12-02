<?php

declare(strict_types=1);

namespace Hakhant\AiContext\Diff;

final class DiffResult
{
    /**
     * @param  array<string, array{added: array<int, string>, removed: array<int, string>, changed: array<string, mixed>}>  $sections
     */
    public function __construct(private readonly array $sections) {}

    /**
     * @return array{added: array<int, string>, removed: array<int, string>, changed: array<string, mixed>}
     */
    public function changesFor(string $name): array
    {
        return $this->sections[$name] ?? ['added' => [], 'removed' => [], 'changed' => []];
    }

    public function toArray(): array
    {
        return $this->sections;
    }

    public function summary(): array
    {
        $summary = [];

        foreach ($this->sections as $name => $diff) {
            $summary[$name] = [
                'added' => count($diff['added']),
                'removed' => count($diff['removed']),
                'changed' => count($diff['changed']),
            ];
        }

        return $summary;
    }

    /**
     * @param  array<int, string>  $riskFlags
     */
    public function toMarkdown(array $riskFlags = []): string
    {
        $md = ['# Context Diff Report', ''];

        foreach ($this->sections as $name => $diff) {
            $md[] = '## '.$name;
            $md[] = '';
            $md[] = sprintf('- Added: %d', count($diff['added']));
            $md[] = sprintf('- Removed: %d', count($diff['removed']));
            $md[] = sprintf('- Changed: %d', count($diff['changed']));
            $md[] = '';

            foreach ($diff['removed'] as $item) {
                $md[] = sprintf('- Removed `%s`', $this->display($item));
            }

            foreach ($diff['added'] as $item) {
                $md[] = sprintf('- Added `%s`', $this->display($item));
            }

            foreach ($diff['changed'] as $key => $change) {
                $fields = array_keys(is_array($change) ? ($change['fields'] ?? []) : []);
                $md[] = sprintf('- Changed `%s` (%s)', $this->display($key), implode(', ', $fields));
            }

            $md[] = '';
        }

        if ($riskFlags !== []) {
            $md[] = '## Risk flags';
            $md[] = '';

            foreach ($riskFlags as $flag) {
                $md[] = $flag;
            }

            $md[] = '';
        }

        return implode("\n", $md)."\n";
    }

    private function display(mixed $key): string
    {
        return is_string($key) ? $key : json_encode($key);
    }
}
