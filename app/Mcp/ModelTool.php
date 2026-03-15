<?php

namespace App\Mcp;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations;
use Illuminate\Support\Facades\File;
use PhpMcp\Server\Attributes\McpTool;
use ReflectionClass;
use ReflectionMethod;

class ModelTool
{
    /**
     * List all Eloquent models in the application with their table names,
     * fillable fields, guarded fields, hidden fields, casts, and relationships.
     */
    #[McpTool(name: 'list_models')]
    public function listModels(): array
    {
        $modelsPath = app_path('Models');
        if (!is_dir($modelsPath)) {
            return ['models' => [], 'count' => 0];
        }

        $models = [];
        $files = File::allFiles($modelsPath);

        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $className = 'App\\Models\\' . str_replace(
                ['/', '.php'],
                ['\\', ''],
                $file->getRelativePathname()
            );

            if (!class_exists($className)) {
                continue;
            }

            $reflection = new ReflectionClass($className);
            if ($reflection->isAbstract() || !$reflection->isSubclassOf(Model::class)) {
                continue;
            }

            $instance = new $className;
            $models[] = $this->introspectModel($instance, $reflection);
        }

        return [
            'count' => count($models),
            'models' => $models,
        ];
    }

    /**
     * Get detailed information about a specific Eloquent model by class name.
     * Pass just the model name (e.g. "User") or full class (e.g. "App\\Models\\User").
     */
    #[McpTool(name: 'get_model_details')]
    public function getModelDetails(string $model): array
    {
        // Normalize class name
        if (!str_contains($model, '\\')) {
            $model = 'App\\Models\\' . $model;
        }

        if (!class_exists($model)) {
            return ['error' => "Model class '{$model}' not found."];
        }

        $reflection = new ReflectionClass($model);
        if (!$reflection->isSubclassOf(Model::class)) {
            return ['error' => "'{$model}' is not an Eloquent model."];
        }

        $instance = new $model;
        $info = $this->introspectModel($instance, $reflection);

        // Add column schema from the database
        try {
            $columns = \Illuminate\Support\Facades\DB::select(
                "DESCRIBE `{$instance->getTable()}`"
            );
            $info['columns'] = array_map(fn($col) => (array) $col, $columns);
        } catch (\Throwable $e) {
            $info['columns_error'] = $e->getMessage();
        }

        return $info;
    }

    /**
     * Introspect a model instance and return its metadata.
     */
    private function introspectModel(Model $instance, ReflectionClass $reflection): array
    {
        return [
            'class' => $reflection->getName(),
            'table' => $instance->getTable(),
            'primary_key' => $instance->getKeyName(),
            'incrementing' => $instance->getIncrementing(),
            'timestamps' => $instance->usesTimestamps(),
            'fillable' => $instance->getFillable(),
            'guarded' => $instance->getGuarded(),
            'hidden' => $instance->getHidden(),
            'casts' => $instance->getCasts(),
            'relationships' => $this->getRelationships($reflection),
        ];
    }

    /**
     * Discover relationship methods on a model via reflection.
     */
    private function getRelationships(ReflectionClass $reflection): array
    {
        $relationships = [];
        $relationTypes = [
            Relations\HasOne::class,
            Relations\HasMany::class,
            Relations\BelongsTo::class,
            Relations\BelongsToMany::class,
            Relations\HasOneThrough::class,
            Relations\HasManyThrough::class,
            Relations\MorphOne::class,
            Relations\MorphMany::class,
            Relations\MorphTo::class,
            Relations\MorphToMany::class,
        ];

        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->class !== $reflection->getName()) {
                continue;
            }
            if ($method->getNumberOfRequiredParameters() > 0) {
                continue;
            }

            $returnType = $method->getReturnType();
            if (!$returnType) {
                continue;
            }

            $typeName = $returnType instanceof \ReflectionNamedType ? $returnType->getName() : null;
            if ($typeName && in_array($typeName, $relationTypes)) {
                $shortType = class_basename($typeName);
                $relationships[] = [
                    'method' => $method->getName(),
                    'type' => $shortType,
                ];
            }
        }

        return $relationships;
    }
}
