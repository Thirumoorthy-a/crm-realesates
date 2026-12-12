<?php

namespace App\Services;

use Illuminate\Database\Connection;
use RuntimeException;

class DatabaseTransferService
{
    public const TRANSIENT = ['cache', 'cache_locks', 'sessions', 'password_reset_tokens', 'jobs', 'failed_jobs', 'job_batches'];

    private const SEEDED = ['migrations', 'roles', 'permissions', 'role_permissions', 'lead_sources'];

    public function copy(Connection $source, Connection $target): array
    {
        if ($source === $target) {
            throw new RuntimeException('Source and destination must be separate connections.');
        }
        $tables = $this->tables($source);
        $targetTables = $this->tables($target);
        sort($tables);
        sort($targetTables);
        if ($tables !== $targetTables) {
            throw new RuntimeException('Source and destination schemas differ. Missing: '.implode(', ', array_diff($tables, $targetTables)).'. Extra: '.implode(', ', array_diff($targetTables, $tables)));
        }
        foreach ($tables as $table) {
            $from = $source->getSchemaBuilder()->getColumnListing($table);
            $to = $target->getSchemaBuilder()->getColumnListing($table);
            sort($from);
            sort($to);
            if ($from !== $to) {
                throw new RuntimeException('Column mismatch in '.$table);
            }
            if (! in_array($table, self::SEEDED, true) && $target->table($table)->exists()) {
                throw new RuntimeException('Destination is not empty: '.$table.'. Existing data will not be overwritten.');
            }
        }

        $target->getSchemaBuilder()->disableForeignKeyConstraints();
        try {
            $target->transaction(function () use ($tables, $source, $target) {
                foreach ($tables as $table) {
                    $target->table($table)->delete();
                    if (in_array($table, self::TRANSIENT, true)) {
                        continue;
                    }
                    // SQLite NUMERIC values are read as text, avoiding an intermediate PHP float.
                    $query = $source->table($table);
                    if ($source->getDriverName() === 'sqlite') {
                        $query->select(array_map(fn ($name) => $source->raw('CAST('.$source->getQueryGrammar()->wrap($name).' AS TEXT) AS '.$source->getQueryGrammar()->wrap($name)), $source->getSchemaBuilder()->getColumnListing($table)));
                    }
                    $batch = [];
                    foreach ($query->cursor() as $row) {
                        $row = (array) $row;
                        if ($table === 'users') {
                            $row['remember_token'] = null;
                        }
                        $batch[] = $row;
                        if (count($batch) >= 100) {
                            $target->table($table)->insert($batch);
                            $batch = [];
                        }
                    }
                    if ($batch) {
                        $target->table($table)->insert($batch);
                    }
                }
                $this->verifyForeignKeys($target, $tables);
                $this->verify($source, $target);
            });
        } finally {
            $target->getSchemaBuilder()->enableForeignKeyConstraints();
        }
        if ($source->getDriverName() === 'sqlite' && $target->getDriverName() === 'mysql') {
            foreach ($source->select('SELECT name, seq FROM sqlite_sequence') as $sequence) {
                if (! in_array($sequence->name, $tables, true) || in_array($sequence->name, self::TRANSIENT, true)) {
                    continue;
                }
                $increment = collect($target->getSchemaBuilder()->getColumns($sequence->name))->firstWhere('auto_increment', true);
                if (! $increment) {
                    continue;
                }
                $last = max((int) $sequence->seq, (int) $target->table($sequence->name)->max($increment['name']));
                if ($last === PHP_INT_MAX) {
                    throw new RuntimeException('ID sequence exhausted in '.$sequence->name);
                }
                $target->statement('ALTER TABLE '.$target->getQueryGrammar()->wrapTable($sequence->name).' AUTO_INCREMENT = '.($last + 1));
            }
        }

        return $this->verify($source, $target);
    }

    public function verify(Connection $source, Connection $target): array
    {
        $report = [];
        foreach ($this->tables($source) as $table) {
            if (in_array($table, self::TRANSIENT, true)) {
                if ($target->table($table)->count() !== 0) {
                    throw new RuntimeException('Transient destination table is not empty: '.$table);
                }

                continue;
            }
            $columns = $target->getSchemaBuilder()->getColumns($table);
            $primary = collect($target->getSchemaBuilder()->getIndexes($table))->firstWhere('primary', true)['columns'] ?? array_column($columns, 'name');
            $left = $this->fingerprint($source, $table, $columns, $primary);
            $right = $this->fingerprint($target, $table, $columns, $primary);
            if ($left !== $right) {
                throw new RuntimeException('Data verification failed for '.$table);
            }
            $report[$table] = $right;
        }

        return $report;
    }

    private function fingerprint(Connection $connection, string $table, array $columns, array $primary): array
    {
        $query = $connection->table($table);
        if ($connection->getDriverName() === 'sqlite') {
            $query->select(array_map(fn ($column) => $connection->raw('CAST('.$connection->getQueryGrammar()->wrap($column['name']).' AS TEXT) AS '.$connection->getQueryGrammar()->wrap($column['name'])), $columns));
        }
        foreach ($primary as $key) {
            $query->orderBy($table.'.'.$key);
        }
        $hash = hash_init('sha256');
        $count = 0;
        foreach ($query->cursor() as $row) {
            $row = (array) $row;
            $values = [];
            foreach ($columns as $column) {
                $value = $row[$column['name']];
                if ($table === 'users' && $column['name'] === 'remember_token') {
                    $value = null;
                }
                if ($value !== null) {
                    $value = (string) $value;
                    if (preg_match('/decimal\(\d+,\s*(\d+)\)/i', $column['type'], $match)) {
                        $value = bcadd($value, '0', (int) $match[1]);
                    } elseif (in_array(substr($value, 0, 1), ['{', '['], true)) {
                        $json = json_decode($value, true);
                        if (json_last_error() === JSON_ERROR_NONE) {
                            $value = json_encode($this->sortJson($json), JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
                        }
                    }
                }
                $values[$column['name']] = $value;
            }
            ksort($values);
            hash_update($hash, json_encode($values, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n");
            $count++;
        }

        return ['rows' => $count, 'sha256' => hash_final($hash)];
    }

    private function sortJson(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        foreach ($value as &$child) {
            $child = $this->sortJson($child);
        }
        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }

    private function tables(Connection $connection): array
    {
        // Laravel can list every MySQL schema when null is passed; always scope explicitly.
        $schema = $connection->getDriverName() === 'sqlite' ? 'main' : $connection->getDatabaseName();

        return $connection->getSchemaBuilder()->getTableListing($schema, false);
    }

    private function verifyForeignKeys(Connection $target, array $tables): void
    {
        foreach ($tables as $table) {
            foreach ($target->getSchemaBuilder()->getForeignKeys($table) as $foreign) {
                $query = $target->table($table.' as child')->leftJoin($foreign['foreign_table'].' as parent', function ($join) use ($foreign) {
                    foreach ($foreign['columns'] as $index => $column) {
                        $join->on('child.'.$column, '=', 'parent.'.$foreign['foreign_columns'][$index]);
                    }
                });
                foreach ($foreign['columns'] as $column) {
                    $query->whereNotNull('child.'.$column);
                }
                if ($query->whereNull('parent.'.$foreign['foreign_columns'][0])->exists()) {
                    throw new RuntimeException('Invalid foreign key in '.$table);
                }
            }
        }
    }
}
