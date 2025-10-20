<?php

namespace ORM;

use PDO;

abstract class Model
{
    protected string $table = '';
    protected string $primaryKey = 'id';
    protected array $fillable = [];
    protected array $hidden = [];
    protected array $attributes = [];

    protected static bool $collectingRelationDefinition = false;
    protected static ?string $currentRelationName = null;

    public function __construct(array $attributes = [])
    {
        $this->fill($attributes);
    }

    public function fill(array $attributes): void
    {
        foreach ($attributes as $key => $value) {
            if (empty($this->fillable) || in_array($key, $this->fillable, true) || $key === $this->primaryKey) {
                $this->attributes[$key] = $value;
            }
        }
    }

    public function getTable(): string
    {
        return $this->table ?: static::inferTableName();
    }

    public static function query(): QueryBuilder
    {
        $instance = new static();
        return new QueryBuilder(Database::connection(), $instance->getTable(), static::class);
    }

    public static function create(array $attributes): static
    {
        $instance = new static();
        $data = [];
        foreach ($attributes as $key => $value) {
            if (empty($instance->fillable) || in_array($key, $instance->fillable, true)) {
                $data[$key] = $value;
            }
        }
        $id = static::query()->insert($data);
        $data[$instance->primaryKey] = $id;
        return new static($data);
    }

    public static function find($id): ?static
    {
        $instance = new static();
        return static::query()->where($instance->primaryKey, '=', $id)->first();
    }

    public static function update($id, array $attributes): int
    {
        $instance = new static();
        return static::query()->where($instance->primaryKey, '=', $id)->update($attributes);
    }

    public static function delete($id): int
    {
        $instance = new static();
        return static::query()->where($instance->primaryKey, '=', $id)->delete();
    }

    public static function where(string $column, $operator = null, $value = null): QueryBuilder
    {
        return static::query()->where($column, $operator, $value);
    }

    public static function orderBy(string $column, string $direction = 'asc'): QueryBuilder
    {
        return static::query()->orderBy($column, $direction);
    }

    public static function limit(int $limit): QueryBuilder
    {
        return static::query()->limit($limit);
    }

    public static function with(string|array $relations): QueryBuilder
    {
        return static::query()->with($relations);
    }

    public function toArray(): array
    {
        $array = $this->attributes;
        foreach ($this->hidden as $hiddenKey) {
            unset($array[$hiddenKey]);
        }
        return $array;
    }

    public function toJson(int $options = 0): string
    {
        return json_encode($this->toArray(), $options | JSON_UNESCAPED_UNICODE);
    }

    public function __get(string $key)
    {
        return $this->attributes[$key] ?? null;
    }

    public function __set(string $key, $value): void
    {
        $this->attributes[$key] = $value;
    }

    // ---------------------- Relations ----------------------

    protected function belongsTo(string $relatedClass, ?string $foreignKey = null, string $ownerKey = 'id')
    {
        $relationName = static::$currentRelationName ?: $this->guessCallerName();
        $foreignKey = $foreignKey ?: $relationName . '_id';

        if (static::$collectingRelationDefinition) {
            return [
                'type' => 'belongsTo',
                'related' => $relatedClass,
                'foreignKey' => $foreignKey,
                'ownerKey' => $ownerKey,
            ];
        }

        $foreignId = $this->attributes[$foreignKey] ?? null;
        if ($foreignId === null) {
            return null;
        }
        /** @var class-string<Model> $relatedClass */
        return $relatedClass::where($ownerKey, '=', $foreignId)->first();
    }

    protected function hasOne(string $relatedClass, ?string $foreignKey = null, ?string $localKey = null)
    {
        $localKey = $localKey ?: $this->primaryKey;
        $foreignKey = $foreignKey ?: static::snake(self::classBase(static::class)) . '_id';

        if (static::$collectingRelationDefinition) {
            return [
                'type' => 'hasOne',
                'related' => $relatedClass,
                'foreignKey' => $foreignKey,
                'localKey' => $localKey,
            ];
        }

        $localId = $this->attributes[$localKey] ?? null;
        if ($localId === null) {
            return null;
        }
        /** @var class-string<Model> $relatedClass */
        return $relatedClass::where($foreignKey, '=', $localId)->first();
    }

    protected function hasMany(string $relatedClass, ?string $foreignKey = null, ?string $localKey = null): array
    {
        $localKey = $localKey ?: $this->primaryKey;
        $foreignKey = $foreignKey ?: static::snake(self::classBase(static::class)) . '_id';

        if (static::$collectingRelationDefinition) {
            return [
                'type' => 'hasMany',
                'related' => $relatedClass,
                'foreignKey' => $foreignKey,
                'localKey' => $localKey,
            ];
        }

        $localId = $this->attributes[$localKey] ?? null;
        if ($localId === null) {
            return [];
        }
       
        return $relatedClass::where($foreignKey, '=', $localId)->get();
    }

    

    public static function eagerLoad(array $models, array $relations): array
    {
        if (empty($models)) {
            return $models;
        }

        $instance = new static();
        foreach ((array)$relations as $relation) {
            $definition = $instance->getRelationDefinition($relation);
            if (!$definition) {
                continue;
            }

            switch ($definition['type']) {
                case 'belongsTo':
                    self::eagerLoadBelongsTo($models, $relation, $definition);
                    break;
                case 'hasMany':
                    self::eagerLoadHasMany($models, $relation, $definition);
                    break;
                case 'hasOne':
                    self::eagerLoadHasOne($models, $relation, $definition);
                    break;
                default:
                    
                    break;
            }
        }
        return $models;
    }

    private function getRelationDefinition(string $relation): ?array
    {
        if (!method_exists($this, $relation)) {
            return null;
        }
        static::$collectingRelationDefinition = true;
        static::$currentRelationName = $relation;
        $definition = $this->{$relation}();
        static::$collectingRelationDefinition = false;
        static::$currentRelationName = null;
        return is_array($definition) ? $definition : null;
    }

    private static function eagerLoadBelongsTo(array $models, string $relation, array $def): void
    {
        
        $related = $def['related'];
        $ownerKey = $def['ownerKey'];
        $foreignKey = $def['foreignKey'];

        $ids = [];
        foreach ($models as $m) {
            if ($m instanceof Model && isset($m->attributes[$foreignKey])) {
                $ids[] = $m->attributes[$foreignKey];
            }
        }
        $ids = array_values(array_unique(array_filter($ids, fn($v) => $v !== null)));
        if (empty($ids)) {
            return;
        }
        $placeholders = implode(', ', array_map(fn($i) => '?', $ids));
        $table = (new $related())->getTable();
        $pdo = Database::connection();
        $stmt = $pdo->prepare("SELECT * FROM `{$table}` WHERE `{$ownerKey}` IN ({$placeholders})");
        $stmt->execute($ids);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $map = [];
        foreach ($rows as $row) {
            $key = $row[$ownerKey];
            $map[$key] = new $related($row);
        }
        foreach ($models as $m) {
            if ($m instanceof Model) {
                $fk = $m->attributes[$foreignKey] ?? null;
                $m->{$relation} = $fk !== null && isset($map[$fk]) ? $map[$fk] : null;
            }
        }
    }

    private static function eagerLoadHasMany(array $models, string $relation, array $def): void
    {
        
        $related = $def['related'];
        $foreignKey = $def['foreignKey'];
        $localKey = $def['localKey'];

        $ids = [];
        foreach ($models as $m) {
            if ($m instanceof Model && isset($m->attributes[$localKey])) {
                $ids[] = $m->attributes[$localKey];
            }
        }
        $ids = array_values(array_unique(array_filter($ids, fn($v) => $v !== null)));
        if (empty($ids)) {
            return;
        }
        $placeholders = implode(', ', array_map(fn($i) => '?', $ids));
        $table = (new $related())->getTable();
        $pdo = Database::connection();
        $stmt = $pdo->prepare("SELECT * FROM `{$table}` WHERE `{$foreignKey}` IN ({$placeholders})");
        $stmt->execute($ids);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $grouped = [];
        foreach ($rows as $row) {
            $grouped[$row[$foreignKey]][] = new $related($row);
        }
        foreach ($models as $m) {
            if ($m instanceof Model) {
                $lk = $m->attributes[$localKey] ?? null;
                $m->{$relation} = $lk !== null && isset($grouped[$lk]) ? $grouped[$lk] : [];
            }
        }
    }

    private static function eagerLoadHasOne(array $models, string $relation, array $def): void
    {
        self::eagerLoadHasMany($models, $relation, $def);
        foreach ($models as $m) {
            if ($m instanceof Model && isset($m->{$relation}) && is_array($m->{$relation})) {
                $m->{$relation} = $m->{$relation}[0] ?? null;
            }
        }
    }

    protected static function inferTableName(): string
    {
        return static::snake(self::classBase(static::class)) . 's';
    }

    protected static function classBase(string $fqcn): string
    {
        $parts = explode('\\', $fqcn);
        return end($parts) ?: $fqcn;
    }

    protected static function snake(string $value): string
    {
        $value = preg_replace('/(?<!^)[A-Z]/', '_$0', $value);
        return strtolower($value ?? '');
    }

    private function guessCallerName(): string
    {
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 3);
        // index 2 for PHP 8 may hold the caller method, fallback to 1
        $method = $trace[1]['function'] ?? ($trace[2]['function'] ?? '');
        return $method ?: '';
    }

    protected function belongsToMany(
        string $relatedClass,
        ?string $pivotTable = null,
        ?string $foreignPivotKey = null,
        ?string $relatedPivotKey = null,
        ?string $parentKey = null,
        ?string $relatedKey = null
    ): array {
        $parentTable = $this->getTable();
        $relatedInstance = new $relatedClass();
        $relatedTable = $relatedInstance->getTable();

        $pivotTable = $pivotTable ?: self::defaultPivotTable($parentTable, $relatedTable);
        $parentSingular = rtrim($parentTable, 's');
        $relatedSingular = rtrim($relatedTable, 's');
        $foreignPivotKey = $foreignPivotKey ?: $parentSingular . '_id';
        $relatedPivotKey = $relatedPivotKey ?: $relatedSingular . '_id';
        $parentKey = $parentKey ?: $this->primaryKey;
        $relatedKey = $relatedKey ?: 'id';

        if (static::$collectingRelationDefinition) {
            return [
                'type' => 'belongsToMany',
                'related' => $relatedClass,
                'pivotTable' => $pivotTable,
                'foreignPivotKey' => $foreignPivotKey,
                'relatedPivotKey' => $relatedPivotKey,
                'parentKey' => $parentKey,
                'relatedKey' => $relatedKey,
            ];
        }

        $parentId = $this->attributes[$parentKey] ?? null;
        if ($parentId === null) {
            return [];
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare("SELECT `{$relatedPivotKey}` AS rid FROM `{$pivotTable}` WHERE `{$foreignPivotKey}` = ?");
        $stmt->execute([$parentId]);
        $ids = array_map(fn($r) => $r['rid'], $stmt->fetchAll(PDO::FETCH_ASSOC));
        if (empty($ids)) {
            return [];
        }
        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        $stmt2 = $pdo->prepare("SELECT * FROM `{$relatedTable}` WHERE `{$relatedKey}` IN ({$placeholders})");
        $stmt2->execute($ids);
        $rows = $stmt2->fetchAll(PDO::FETCH_ASSOC);
        return array_map(fn($row) => new $relatedClass($row), $rows);
    }

    private static function defaultPivotTable(string $a, string $b): string
    {
        $pair = [self::snake(rtrim($a, 's')), self::snake(rtrim($b, 's'))];
        sort($pair);
        return implode('_', $pair);
    }
}


