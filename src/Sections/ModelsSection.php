<?php

declare(strict_types=1);

namespace Hakhant\AiContext\Sections;

use Illuminate\Contracts\Container\Container;

final class ModelsSection implements Section
{
    use WritesFiles;

    public function __construct(private readonly Container $app) {}

    public function name(): string
    {
        return 'models';
    }

    public function generate(string $dir): void
    {
        $models = [];

        foreach ($this->phpFiles($this->app->basePath('app/Models')) as $file) {
            $code = (string) file_get_contents($file);

            if (! preg_match('/\bclass\s+(\w+)/', $code, $m)) {
                continue;
            }

            $methods = [];

            if (preg_match_all('/public\s+(?:static\s+)?function\s+(\w+)/', $code, $found)) {
                $methods = array_values(array_unique($found[1]));
            }

            $relationshipKinds = [];

            if (preg_match_all(
                '/->(hasOne|hasMany|belongsTo|belongsToMany|morphOne|morphMany|morphTo|morphToMany|hasManyThrough)\s*\(/',
                $code,
                $found
            )) {
                $relationshipKinds = array_values(array_unique($found[1]));
            }

            $models[$m[1]] = [
                'table' => $this->table($code),
                'fillable' => $this->fillable($code),
                'methods' => $methods,
                'relationship_kinds' => $relationshipKinds,
            ];
        }

        ksort($models);

        $this->putJson($dir.'/models.json', $models);
    }

    private function table(string $code): ?string
    {
        if (preg_match('/\$table\s*=\s*[\'"]([^\'"]+)[\'"]/', $code, $m)) {
            return $m[1];
        }

        return null;
    }

    /**
     * @return array<int, string>
     */
    private function fillable(string $code): array
    {
        if (! preg_match('/\$fillable\s*=\s*\[(.*?)\]/s', $code, $m)) {
            return [];
        }

        preg_match_all('/[\'"]([^\'"]+)[\'"]/', $m[1], $found);

        return $found[1];
    }
}
