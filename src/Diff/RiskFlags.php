<?php

declare(strict_types=1);

namespace Hakhant\AiContext\Diff;

final class RiskFlags
{
    /**
     * @return array<int, string>
     */
    public static function fromDiff(DiffResult $diff): array
    {
        $flags = [];

        foreach ($diff->changesFor('routes')['removed'] as $route) {
            $flags[] = "- ⚠️ Route removed: `{$route}`";
        }

        foreach ($diff->changesFor('jobs')['removed'] as $job) {
            $flags[] = "- ⚠️ Job removed: `{$job}`";
        }

        foreach ($diff->changesFor('jobs')['changed'] as $job => $change) {
            if (isset($change['fields']['payload'])) {
                $flags[] = "- ⚠️ Job payload changed: `{$job}`";
            }
        }

        foreach ($diff->changesFor('events')['changed'] as $event => $_) {
            $flags[] = "- ⚠️ Event changed: `{$event}`";
        }

        foreach ($diff->changesFor('models')['changed'] as $model => $change) {
            if (isset($change['fields']['fillable'])) {
                $flags[] = "- ⚠️ Model fillable changed: `{$model}`";
            }
        }

        return $flags;
    }
}
