<?php

namespace Starlight93\LaravelSmartApi\Mcp;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Analisa struktur/data langsung ke DB, tanpa lewat GeneratedModel
class DbTools
{
    public function specs(): array
    {
        return [
            'db_schema' => [
                'roles' => EditorTools::ALL,
                'description' => 'Struktur DB live. Tanpa table: daftar tabel & view (filter opsional). Dengan table: kolom (tipe, null, default, comment smart-api), index, FK keluar; incoming=true untuk FK yang merefer tabel ini; view menyertakan definisi.',
                'props' => [
                    'table'    => ['type' => 'string', 'description' => 'nama tabel/view, boleh schema.table'],
                    'filter'   => ['type' => 'string', 'description' => 'substring nama tabel (mode daftar)'],
                    'incoming' => ['type' => 'boolean', 'default' => false],
                ],
                'annotations' => ['readOnlyHint' => true],
                'run' => fn($a) => empty($a['table'])
                    ? $this->listTables((string) ($a['filter'] ?? ''))
                    : $this->describe(EditorTools::name($a['table'], 'table'), !empty($a['incoming'])),
            ],
            'db_query' => [
                'roles' => EditorTools::BACK,
                'description' => 'Query analisa read-only (SELECT/WITH/EXPLAIN/SHOW), satu statement, transaksi READ ONLY lalu rollback. Pakai bindings untuk nilai.',
                'props' => [
                    'sql'      => ['type' => 'string'],
                    'bindings' => ['type' => 'array', 'items' => new \stdClass],
                    'max_rows' => ['type' => 'integer', 'default' => 200],
                ],
                'required' => ['sql'],
                'annotations' => ['readOnlyHint' => true],
                'run' => fn($a) => $this->query((string) $a['sql'], (array) ($a['bindings'] ?? []), (int) ($a['max_rows'] ?? 200)),
            ],
        ];
    }

    private function listTables( string $filter ): array
    {
        $match = fn($n) => $filter === '' || stripos($n, $filter) !== false;
        // schema default ditulis tanpa prefix, sama seperti nama di editor
        $name = fn($t) => isset($t['schema']) && !in_array($t['schema'], ['public', DB::connection()->getDatabaseName()], true) ? "{$t['schema']}.{$t['name']}" : $t['name'];

        $tables = [];
        foreach( Schema::getTables() as $t ){
            if( !$match($t['name']) ) continue;
            $tables[] = array_filter([
                'name'    => $name($t),
                'size'    => $t['size'] ?? null,
                'comment' => $t['comment'] ?? null,
            ], fn($v) => $v !== null && $v !== '');
        }
        $views = [];
        foreach( Schema::getViews() as $v ){
            if( $match($v['name']) ) $views[] = $name($v);
        }
        return ['driver' => DB::connection()->getDriverName(), 'tables' => $tables, 'views' => $views];
    }

    private function describe( string $table, bool $incoming ): array
    {
        $columns = Schema::getColumns($table);
        $view = null;
        $short = str_contains($table, '.') ? substr($table, strrpos($table, '.') + 1) : $table;
        if( !$columns ){
            throw new ToolError("tabel/view [$table] tidak ditemukan");
        }
        foreach( Schema::getViews() as $v ){
            if( $v['name'] === $short ){
                $view = $v['definition'] ?? '';
                break;
            }
        }

        $out = [
            'table'   => $table,
            'type'    => $view === null ? 'table' : 'view',
            'columns' => array_map(fn($c) => array_filter([
                'name'     => $c['name'],
                'type'     => $c['type'],
                'nullable' => $c['nullable'],
                'default'  => $c['default'],
                'auto'     => $c['auto_increment'] ?: null,
                'comment'  => $c['comment'],
            ], fn($v) => $v !== null && $v !== ''), $columns),
        ];

        if( $view !== null ){
            $out['definition'] = $view;
            return $out;
        }

        $out['indexes'] = array_map(fn($i) => [
            'name'    => $i['name'],
            'columns' => $i['columns'],
            'unique'  => $i['unique'],
            'primary' => $i['primary'],
        ], Schema::getIndexes($table));
        $out['foreign_keys'] = array_map(fn($f) => [
            'columns'   => $f['columns'],
            'ref'       => ($f['foreign_schema'] ? "{$f['foreign_schema']}." : '').$f['foreign_table'].'('.implode(',', $f['foreign_columns']).')',
            'on_delete' => $f['on_delete'],
        ], Schema::getForeignKeys($table));

        if( $incoming ){
            $out['referenced_by'] = [];
            foreach( Schema::getTables() as $t ){
                $other = $t['schema_qualified_name'] ?? $t['name'];
                foreach( Schema::getForeignKeys($other) as $f ){
                    if( $f['foreign_table'] === $short ){
                        $out['referenced_by'][] = $t['name'].'('.implode(',', $f['columns']).')';
                    }
                }
            }
        }
        return $out;
    }

    private function query( string $sql, array $bindings, int $maxRows ): array
    {
        $sql = trim(rtrim(trim($sql), ';'));
        if( str_contains($sql, ';') ){
            throw new ToolError('satu statement saja (tanpa ;)');
        }
        if( !preg_match('/^\(*\s*(select|with|explain|show|describe|desc|values|table|pragma)\b/i', $sql) ){
            throw new ToolError('db_query hanya untuk SELECT/WITH/EXPLAIN/SHOW; perubahan data pakai run_query');
        }
        $maxRows = max(1, min($maxRows, 2000));

        $conn = DB::connection();
        $driver = $conn->getDriverName();
        // lapis kedua selain whitelist prefix: CTE/fungsi yg menulis ditolak DB
        if( in_array($driver, ['mysql', 'mariadb'], true) ){
            $conn->statement('SET TRANSACTION READ ONLY');
        }elseif( $driver === 'sqlite' ){
            $conn->statement('PRAGMA query_only = ON');
        }
        $conn->beginTransaction();
        try{
            if( $driver === 'pgsql' ){
                $conn->statement('SET TRANSACTION READ ONLY');
            }
            $start = microtime(true);
            $rows = $conn->select($sql, array_values($bindings));
            $ms = round((microtime(true) - $start) * 1000, 1);
        }finally{
            $conn->rollBack();
            if( $driver === 'sqlite' ){
                $conn->statement('PRAGMA query_only = OFF');
            }
        }

        return [
            'rows'      => array_slice($rows, 0, $maxRows),
            'count'     => count($rows),
            'truncated' => count($rows) > $maxRows,
            'ms'        => $ms,
        ];
    }
}
