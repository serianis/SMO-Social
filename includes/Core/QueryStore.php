<?php
namespace SMO_Social\Core;

defined('ABSPATH') || exit;

/**
 * SQL boundary for plugin tables. Bind values through WordPress, independently
 * of identifiers (WordPress 5.9–6.1 do not implement the %i placeholder).
 * Only schema introspection is cached. Queue and permission reads must stay fresh.
 */
final class QueryStore {
    private static ?\WeakMap $instances = null;
    private array $schema = [];

    private function __construct(private \wpdb $connection) {}

    public static function on(\wpdb $connection): self {
        self::$instances ??= new \WeakMap();
        return self::$instances[$connection] ??= new self($connection);
    }

    private function identifier(string $name): string {
        if (!preg_match('/\A[A-Za-z0-9_]+\z/', $name)) {
            throw new \InvalidArgumentException('Invalid SQL identifier.');
        }
        return $name;
    }

    /** Templates and SQL clauses belong to the plugin, never to a request. */
    public function bind(string $template, array $names, ...$values): string {
        $parts = explode('{{id}}', $template);
        if (count($parts) !== count($names) + 1) {
            throw new \InvalidArgumentException('Incorrect number of SQL identifiers.');
        }
        $sql = array_shift($parts);
        foreach ($names as $i => $name) {
            $sql .= '`' . $this->identifier($name) . '`' . $parts[$i];
        }
        if (count($values) === 1 && is_array($values[0])) {
            $values = $values[0];
        }
        if (!$values) {
            if (preg_match('/(?<!%)%[sdfi]\b/', $sql)) {
                throw new \InvalidArgumentException('Missing SQL parameters.');
            }
            return $sql;
        }
        $prepared = $this->connection->prepare($sql, $values);
        if (!is_string($prepared) || $prepared === '') {
            throw new \InvalidArgumentException('Invalid SQL parameters.');
        }
        return $prepared;
    }

    public function rowBound(string $template, array $names, ...$values) {
        return $this->row($this->bind($template, $names, ...$values));
    }

    public function rowsBound(string $template, array $names, ...$values) {
        return $this->rows($this->bind($template, $names, ...$values));
    }

    public function columnBound(string $template, array $names, ...$values) {
        return $this->column($this->bind($template, $names, ...$values));
    }

    public function scalarBound(string $template, array $names, ...$values) {
        return $this->scalar($this->bind($template, $names, ...$values));
    }

    public function executeBound(string $template, array $names, ...$values) {
        return $this->execute($this->bind($template, $names, ...$values));
    }

    /** An empty list cannot match any row, even on strict MySQL. */
    public function strings(array $items): string {
        if (!$items) {
            return 'NULL';
        }
        return $this->bind(implode(', ', array_fill(0, count($items), '%s')), [], array_values($items));
    }

    public function scalar(string $sql, int $column = 0, int $row = 0) {
        if ($row || $column || !preg_match('/^\s*SHOW\s+(TABLES|COLUMNS|INDEX)\b/i', $sql)) {
            return $this->connection->get_var($sql, $column, $row);
        }
        if (isset($this->schema[$sql])) {
            return $this->schema[$sql];
        }
        $result = $this->connection->get_var($sql);
        if ($result !== null && !$this->connection->last_error && count($this->schema) < 128) {
            $this->schema[$sql] = $result;
        }
        return $result;
    }

    public function rows(string $sql, $output = OBJECT) {
        return $this->connection->get_results($sql, $output);
    }

    public function row(string $sql, $output = OBJECT, int $offset = 0) {
        return $this->connection->get_row($sql, $output, $offset);
    }

    public function column(string $sql, int $index = 0) {
        return $this->connection->get_col($sql, $index);
    }

    public function execute(string $sql) {
        $this->schema = [];
        return $this->connection->query($sql);
    }

    private function fields(array $fields): array {
        foreach (array_keys($fields) as $column) {
            $this->identifier($column);
        }
        return $fields;
    }

    public function insert(string $table, array $data, $format = null) {
        return $this->connection->insert($this->identifier($table), $this->fields($data), $format);
    }

    public function replace(string $table, array $data, $format = null) {
        return $this->connection->replace($this->identifier($table), $this->fields($data), $format);
    }

    public function update(string $table, array $data, array $where, $format = null, $whereFormat = null) {
        if (!$where) {
            return false;
        }
        return $this->connection->update($this->identifier($table), $this->fields($data), $this->fields($where), $format, $whereFormat);
    }

    public function delete(string $table, array $where, $format = null) {
        if (!$where) {
            return false;
        }
        return $this->connection->delete($this->identifier($table), $this->fields($where), $format);
    }
}
