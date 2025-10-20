<?php

namespace ORM;

use PDO;
use PDOStatement;

class QueryBuilder
{
    private PDO $pdo;
    private string $table;
    private ?string $modelClass = null;

    private array $columns = ['*'];
    private array $wheres = [];
    private array $orderBys = [];
    private ?int $limit = null;
    private ?int $offset = null;
    private array $bindings = [];
    private int $paramIndex = 0;
    private array $withRelations = [];

    public function __construct(PDO $pdo, string $table, ?string $modelClass = null)
    {
        $this->pdo = $pdo;
        $this->table = $table;
        $this->modelClass = $modelClass;
    }

    public function select(string ...$columns): self
    {
        if (!empty($columns)) {
            $this->columns = $columns;
        }
        return $this;
    }

    public function where(string $column, $operator = null, $value = null, string $boolean = 'AND'): self
    {

        $opGiven = func_num_args() >= 3; 
        if (!$opGiven || ($value === null && !in_array(strtoupper((string)$operator), ['=', '>', '<', '>=', '<=', '!=', '<>', 'LIKE', 'IN'], true))) {
            $value = $operator;
            $operator = '=';
        }


        if (strtoupper((string)$operator) === 'IN') {
            $placeholders = [];
            $vals = is_array($value) ? $value : [$value];
            foreach ($vals as $v) {
                $p = $this->makeParamName($column);
                $placeholders[] = $p;
                $this->bindings[$p] = $v;
            }
            $this->wheres[] = [
                'boolean' => strtoupper($boolean),
                'sql' => sprintf('%s IN (%s)', $this->wrap($column), implode(', ', $placeholders)),
            ];
            return $this;
        }

        $param = $this->makeParamName($column);
        $this->wheres[] = [
            'boolean' => strtoupper($boolean),
            'sql' => sprintf('%s %s %s', $this->wrap($column), $operator, $param),
        ];
        $this->bindings[$param] = $value;
        return $this;
    }

    public function orWhere(string $column, $operator = null, $value = null): self
    {
        return $this->where($column, $operator, $value, 'OR');
    }

    public function orderBy(string $column, string $direction = 'asc'): self
    {
        $dir = strtoupper($direction) === 'DESC' ? 'DESC' : 'ASC';
        $this->orderBys[] = $this->wrap($column) . ' ' . $dir;
        return $this;
    }

    public function limit(int $limit): self
    {
        $this->limit = $limit;
        return $this;
    }

    public function offset(int $offset): self
    {
        $this->offset = $offset;
        return $this;
    }

    public function with(string|array $relations): self
    {
        $this->withRelations = array_unique(array_merge($this->withRelations, (array)$relations));
        return $this;
    }

    public function get(): array
    {
        $sql = $this->toSelectSql();
        $stmt = $this->execute($sql, $this->bindings);
        $rows = $stmt->fetchAll();
        $result = $this->mapRows($rows);

        if (!empty($this->withRelations) && $this->modelClass && is_subclass_of($this->modelClass, Model::class)) {
            
            $modelClass = $this->modelClass;
            $result = $modelClass::eagerLoad($result, $this->withRelations);
        }

        return $result;
    }

    public function first(): mixed
    {
        $this->limit(1);
        $rows = $this->get();
        return $rows[0] ?? null;
    }

    public function count(): int
    {
        $sql = 'SELECT COUNT(*) as aggregate FROM ' . $this->wrap($this->table);
        if (!empty($this->wheres)) {
            $sql .= ' WHERE ' . $this->compileWheres();
        }
        $stmt = $this->execute($sql, $this->bindings);
        $row = $stmt->fetch();
        return (int)($row['aggregate'] ?? 0);
    }

    public function exists(): bool
    {
        return $this->count() > 0;
    }

    public function insert(array $data): int
    {

        $columns = array_keys($data);
        $params = [];
        $bindings = [];
        foreach ($columns as $col) {
            $param = $this->makeParamName($col);
            $params[] = $param;
            $bindings[$param] = $data[$col];
        }
        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            $this->wrap($this->table),
            implode(', ', array_map(fn($c) => $this->wrap($c), $columns)),
            implode(', ', $params)
        );
        $this->execute($sql, $bindings);
        return (int)$this->pdo->lastInsertId();
    }

    public function update(array $data): int
    {
        $sets = [];
        $bindings = $this->bindings; 
        foreach ($data as $col => $val) {
            $param = $this->makeParamName($col);
            $sets[] = $this->wrap($col) . ' = ' . $param;
            $bindings[$param] = $val;
        }

        $sql = 'UPDATE ' . $this->wrap($this->table) . ' SET ' . implode(', ', $sets);
        if (!empty($this->wheres)) {
            $sql .= ' WHERE ' . $this->compileWheres();
        }
        $stmt = $this->execute($sql, $bindings);
        return $stmt->rowCount();
    }

    public function delete(): int
    {
        $sql = 'DELETE FROM ' . $this->wrap($this->table);
        if (!empty($this->wheres)) {
            $sql .= ' WHERE ' . $this->compileWheres();
        }
        $stmt = $this->execute($sql, $this->bindings);
        return $stmt->rowCount();
    }

    public function toSql(): string
    {
        return $this->toSelectSql();
    }

    public function setModelClass(?string $modelClass): self
    {
        $this->modelClass = $modelClass;
        return $this;
    }

    private function toSelectSql(): string
    {
        $sql = 'SELECT ' . implode(', ', $this->columns) . ' FROM ' . $this->wrap($this->table);
        if (!empty($this->wheres)) {
            $sql .= ' WHERE ' . $this->compileWheres();
        }
        if (!empty($this->orderBys)) {
            $sql .= ' ORDER BY ' . implode(', ', $this->orderBys);
        }
        if (isset($this->limit)) {
            $sql .= ' LIMIT ' . (int)$this->limit;
        }
        if (isset($this->offset)) {
            $sql .= ' OFFSET ' . (int)$this->offset;
        }
        return $sql;
    }

    private function compileWheres(): string
    {
        $parts = [];
        foreach ($this->wheres as $index => $where) {
            $prefix = $index === 0 ? '' : ' ' . $where['boolean'] . ' ';
            $parts[] = $prefix . $where['sql'];
        }
        return implode('', $parts);
    }

    private function execute(string $sql, array $bindings): PDOStatement
    {
        $stmt = $this->pdo->prepare($sql);
        foreach ($bindings as $param => $value) {
            $stmt->bindValue($param, $value);
        }
        $stmt->execute();
        return $stmt;
    }

    private function wrap(string $identifier): string
    {
        
        return '`' . str_replace('`', '``', $identifier) . '`';
    }

    private function makeParamName(string $seed): string
    {
        $this->paramIndex++;
        $clean = preg_replace('/[^a-zA-Z0-9_]/', '_', $seed) ?: 'p';
        return ':' . strtolower($clean) . '_' . $this->paramIndex;
    }

    private function mapRows(array $rows): array
    {
        if ($this->modelClass && is_subclass_of($this->modelClass, Model::class)) {
            return array_map(function ($row) {
                /** @var class-string<Model> $cls */
                $cls = $this->modelClass;
                return new $cls($row);
            }, $rows);
        }
        return $rows;
    }
}


