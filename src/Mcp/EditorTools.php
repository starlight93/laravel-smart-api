<?php

namespace Starlight93\LaravelSmartApi\Mcp;

use Illuminate\Contracts\Support\Renderable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Starlight93\LaravelSmartApi\Helpers\EditorFunc as Ed;
use Starlight93\LaravelSmartApi\Http\Controllers\EditorController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

// Tool MCP = pembungkus EditorController (/laradev) + code/db tools; role ikut EditorMiddleware
class EditorTools
{
    const ALL   = ['frontend', 'backend', 'owner'];
    const BACK  = ['backend', 'owner'];
    const FRONT = ['frontend', 'owner'];
    const OWNER = ['owner'];

    const MAX_TEXT = 100000; // batas output tool MCP di client ~25k token

    // pengingat di tool penulis PHP, aturan lengkapnya di instructions
    const LARAVEL_STYLE = ' Kode PHP: performa & hemat resource dulu, lalu Laravel-style; tanpa abstraksi berlebih.';

    private ?EditorController $editor = null;
    private ?array $specs = null;

    // APP_NAME sering dibiarkan default "Laravel", fallback ke nama folder project
    public static function appName(): string
    {
        $name = trim((string) config('app.name'));
        return $name === '' || strcasecmp($name, 'Laravel') === 0 ? basename(base_path()) : $name;
    }

    public static function instructions(): string
    {
        $docs = DocsTools::index();
        $list = array_map(fn($f, $t) => $t ? "$f ($t)" : $f, array_keys($docs), $docs);
        // daftar docs di akhir & dibatasi agar instructions inti tidak ikut terpotong client
        $more = count($list) > 20 ? ' +'.(count($list) - 20).' lainnya' : '';
        $docsLine = 'Rules/catatan project ada di '.DocsTools::dir().'/*.md'
            .($list ? ': '.implode(', ', array_slice($list, 0, 20)).$more : ' (belum ada)')
            .'. Baca dengan docs_read sebelum mengubah kode; setiap rule/keputusan/konvensi baru dari user catat dengan docs_write.';
        return implode("\n", [
            'MCP editor untuk project "'.self::appName().'": backend REST API berbasis Laravel + package laravel-smart-api (CRUD otomatis dari migration + CustomModel).',
            'Semua pekerjaan di project ini (tabel/migration, model, test, js/blade/core, query DB, log error) kerjakan lewat tool server ini, jangan edit file tersebut langsung atau jalankan artisan sendiri.',
            'patch_urgent hanya untuk file di luar tool editor dan WAJIB disetujui user setelah melihat preview diff.',
            'Role token: '.config('devrole').'.',
            'Laravel-style first (menulis & merekomendasikan kode): pakai fitur Laravel/smart-api yang sudah ada sebelum native PHP. Eloquent/Query Builder (bukan PDO/SQL string), Collection (bukan loop array_*), Str/Arr, Carbon/now() (bukan date/strtotime), Validator, Http (bukan curl), Storage/File, Log, Cache, DB::transaction, config() (bukan env() di luar config). Native PHP hanya bila Laravel tidak menyediakan, sebutkan alasannya.',
            'User selalu memilih kode berperforma tinggi & hemat resource daripada pattern ribet berdalih maintainable: tanpa layer abstraksi yang tidak perlu (repository/service/DTO/interface untuk satu pemakaian), kode langsung & ringkas. Bila bentrok, performa > Laravel-style: Query Builder daripada Eloquent untuk baca data besar, array native di hot loop.',
            'Query: select kolom yang dipakai saja (bukan *), cegah N+1 (eager load/join), agregasi & filter di DB bukan di PHP, manfaatkan index (cek db_schema, EXPLAIN via db_query), chunk/lazy/cursor untuk data besar, bulk insert/update daripada query per baris, hindari query di dalam loop.',
            'Lokasi: migration database/migrations/projects/0_0_0_0_{table}.php, alter database/migrations/alters/0_0_0_0_{table}.php, CustomModel app/Models/CustomModels/{table}.php, test tests/Feature/{Table}Test.php, js resources/js/projects, blade resources/views/projects, core app/Cores.',
            'Tabel baru: migration_create -> migration_write -> migrate(up) -> model_generate (sekali, buat CustomModel) -> model_read/model_write -> test_write -> test_run.',
            'Tabel berisi data: ubah lewat alter_write -> migrate(mode=alter); migrate up/down = DROP tabel.',
            'Analisa: project_overview, db_schema, db_query (read-only), code_search/code_definition/code_outline/code_read, log_errors.',
            $docsLine,
        ]);
    }

    public function definitions(): array
    {
        $out = [];
        foreach( $this->specs() as $name => $spec ){
            if( !in_array(config('devrole'), $spec['roles'], true) ) continue;
            $out[] = [
                'name'        => $name,
                'description' => $spec['description'],
                'inputSchema' => [
                    'type'       => 'object',
                    'properties' => (object) ($spec['props'] ?? []),
                    'required'   => $spec['required'] ?? [],
                ],
                'annotations' => ($spec['annotations'] ?? []) + ['openWorldHint' => false],
            ];
        }
        return $out;
    }

    public function call( string $name, array $args ): array
    {
        $spec = $this->specs()[$name] ?? null;
        if( !$spec ){
            throw new RpcError("Unknown tool: $name", -32602);
        }
        try{
            if( !in_array(config('devrole'), $spec['roles'], true) ){
                throw new ToolError("tool $name tidak tersedia untuk role ".config('devrole'));
            }
            foreach( $spec['required'] ?? [] as $key ){
                if( !array_key_exists($key, $args) || $args[$key] === null ){
                    throw new ToolError("argumen '$key' wajib diisi");
                }
            }
            return $this->toResult($spec['run']($args));
        }catch( ToolError $e ){
            return $this->text($e->getMessage(), true);
        }catch( HttpExceptionInterface $e ){
            return $this->text("HTTP {$e->getStatusCode()}: ".$e->getMessage(), true);
        }catch( \Throwable $e ){
            report($e);
            return $this->text(class_basename($e).': '.$e->getMessage().' @ '.basename($e->getFile()).':'.$e->getLine(), true);
        }
    }

    private function toResult( $out ): array
    {
        $isError = false;
        if( $out instanceof Response ){
            $isError = $out->getStatusCode() >= 400;
            $out = $out instanceof JsonResponse ? $out->getData(true) : $out->getContent();
        }elseif( $out instanceof Renderable ){
            $out = $out->render();
        }
        if( !is_string($out) ){
            $out = json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        }
        return $this->text((string) $out, $isError);
    }

    private function text( string $text, bool $isError = false ): array
    {
        if( strlen($text) > self::MAX_TEXT ){
            $text = mb_strcut($text, 0, self::MAX_TEXT)."\n... [terpotong, ".strlen($text)." byte; persempit argumen]";
        }
        return ['content' => [['type' => 'text', 'text' => $text]], 'isError' => $isError];
    }

    private function editor(): EditorController
    {
        return $this->editor ??= app(EditorController::class);
    }

    private function req( array $data = [] ): Request
    {
        return Request::create('/laradev/mcp', 'POST', $data);
    }

    // nama file/tabel dipakai langsung di path oleh EditorController
    public static function name( $value, string $label = 'nama' ): string
    {
        $value = trim((string) $value);
        if( !preg_match('/^[A-Za-z0-9_][A-Za-z0-9_.\-]*$/', $value) || str_contains($value, '..') ){
            throw new ToolError("$label tidak valid: $value");
        }
        return $value;
    }

    private function assertConfirm( array $a, string $table ): void
    {
        if( ($a['confirm'] ?? null) !== $table ){
            throw new ToolError("aksi destruktif: isi confirm=\"$table\" setelah user setuju");
        }
    }

    private function realTable( string $table ): string
    {
        return Ed::getBasic($table)?->getTable() ?? $table;
    }

    private function hasRows( string $table ): bool
    {
        try{
            $real = $this->realTable($table);
            return Schema::hasTable($real) && DB::table($real)->limit(1)->exists();
        }catch( \Throwable $e ){
            return false;
        }
    }

    private function fileKind( array $a ): string
    {
        $kind = (string) ($a['kind'] ?? '');
        $roles = ['js' => self::FRONT, 'blade' => self::FRONT, 'core' => self::OWNER];
        if( !isset($roles[$kind]) ){
            throw new ToolError('kind harus js|blade|core');
        }
        if( !in_array(config('devrole'), $roles[$kind], true) ){
            throw new ToolError("kind $kind tidak tersedia untuk role ".config('devrole'));
        }
        return $kind;
    }

    private function specs(): array
    {
        if( $this->specs !== null ) return $this->specs;

        $table = ['type' => 'string', 'description' => 'nama model/tabel (nama file migration tanpa 0_0_0_0_ dan .php)'];
        $text = ['type' => 'string', 'description' => 'isi file lengkap'];
        $confirm = ['type' => 'string', 'description' => 'ketik ulang nama tabel, hanya setelah user setuju'];
        $ro = ['readOnlyHint' => true];
        $write = ['readOnlyHint' => false, 'destructiveHint' => false];
        $danger = ['readOnlyHint' => false, 'destructiveHint' => true];
        $code = new CodeTools();
        $db = new DbTools();

        return $this->specs = [
            /* ------------------------------ overview ------------------------------ */
            'project_overview' => [
                'roles' => self::ALL,
                'description' => 'Ringkasan project: app, DB, role, daftar model/migration (status table/model/alias/view), file js/blade/core.',
                'annotations' => $ro,
                'run' => function(){
                    $list = $this->editor()->readMigrationsOrCache($this->req());
                    if( $list instanceof Response ) return $list;
                    return [
                        'app'        => config('app.name'),
                        'env'        => app()->environment(),
                        'laravel'    => app()->version(),
                        'php'        => PHP_VERSION,
                        'db'         => DB::connection()->getDriverName().':'.DB::connection()->getDatabaseName(),
                        'api_prefix' => config('api.route_prefix'),
                        'role'       => config('devrole'),
                    ] + $list;
                },
            ],

            /* ------------------------------ migration ------------------------------ */
            'migration_read' => [
                'roles' => self::BACK,
                'description' => 'Baca file migration project sebuah tabel/view/trigger.',
                'props' => ['table' => $table],
                'required' => ['table'],
                'annotations' => $ro,
                'run' => fn($a) => $this->editor()->readMigrations($this->req(), self::name($a['table'])),
            ],
            'migration_write' => [
                'roles' => self::BACK,
                'description' => 'Tulis ulang isi file migration (belum dijalankan; lanjut migrate).',
                'props' => ['table' => $table, 'text' => $text],
                'required' => ['table', 'text'],
                'annotations' => $write,
                'run' => fn($a) => $this->editor()->editMigrations($this->req(['text' => (string) $a['text']]), self::name($a['table'])),
            ],
            'migration_create' => [
                'roles' => self::BACK,
                'description' => 'Buat file migration dari template. Format modul: "nama_tabel" | "view nama_view" | "alias tabel_sumber nama_alias" | "trigger tabel after|before insert|update|delete".',
                'props' => ['modul' => ['type' => 'string']],
                'required' => ['modul'],
                'annotations' => $write,
                'run' => function($a){
                    $modul = trim((string) $a['modul']);
                    if( preg_match('/\.(php|js|blade|frontend)$/', $modul) ){
                        throw new ToolError('file js/blade/core: pakai file_create');
                    }
                    foreach( explode(' ', $modul) as $part ) self::name($part, 'modul');
                    return $this->editor()->editMigrations($this->req(['modul' => $modul]), null);
                },
            ],
            'migrate' => [
                'roles' => self::BACK,
                'description' => 'Jalankan migration tabel lalu generate ulang model. mode: up (migrate:refresh = DROP+CREATE, data hilang), down (DROP), alter (jalankan file alter, data aman). up/down pada tabel berisi data wajib confirm.',
                'props' => [
                    'table'   => $table,
                    'mode'    => ['type' => 'string', 'enum' => ['up', 'down', 'alter'], 'default' => 'up'],
                    'confirm' => $confirm,
                ],
                'required' => ['table'],
                'annotations' => $danger,
                'run' => function($a){
                    $t = self::name($a['table']);
                    $mode = $a['mode'] ?? 'up';
                    if( !in_array($mode, ['up', 'down', 'alter'], true) ) throw new ToolError('mode harus up|down|alter');
                    if( $mode !== 'alter' && $this->hasRows($t) ) $this->assertConfirm($a, $t);
                    $flags = $mode === 'up' ? [] : [$mode => 1];
                    return $this->editor()->doMigrate($this->req($flags), $t);
                },
            ],

            /* ------------------------------ model ------------------------------ */
            'model_read' => [
                'roles' => self::BACK,
                'description' => 'Baca CustomModel (app/Models/CustomModels). part: custom (default, + meta kolom), basic (GeneratedModel), both (script custom+basic).',
                'props' => [
                    'table'    => $table,
                    'part'     => ['type' => 'string', 'enum' => ['custom', 'basic', 'both'], 'default' => 'custom'],
                    'password' => ['type' => 'string', 'description' => 'bila model punya $password'],
                ],
                'required' => ['table'],
                'annotations' => $ro,
                'run' => function($a){
                    $flags = match( $a['part'] ?? 'custom' ){
                        'basic' => ['basic' => 1],
                        'both'  => ['script_only' => 1],
                        default => [],
                    };
                    if( isset($a['password']) ) $flags['password'] = (string) $a['password'];
                    return $this->editor()->readModelsOne($this->req($flags), self::name($a['table']));
                },
            ],
            'model_generate' => [
                'roles' => self::BACK,
                'description' => 'Generate GeneratedModel + CustomModel tabel dari DB (CustomModel lama tidak ditimpa kecuali rewrite_custom). Tanpa table: regenerate semua GeneratedModel yang punya CustomModel.',
                'props' => [
                    'table'          => $table,
                    'rewrite_custom' => ['type' => 'boolean', 'default' => false, 'description' => 'timpa CustomModel dengan template (wajib confirm)'],
                    'confirm'        => $confirm,
                ],
                'annotations' => $write,
                'run' => function($a){
                    $t = empty($a['table']) ? null : self::name($a['table']);
                    $flags = [];
                    if( !empty($a['rewrite_custom']) ){
                        if( !$t ) throw new ToolError('rewrite_custom hanya per tabel');
                        $this->assertConfirm($a, $t);
                        $flags['rewrite_custom'] = 'true';
                    }
                    return $this->editor()->createModels($this->req($flags), $t);
                },
            ],
            'model_write' => [
                'roles' => self::BACK,
                'description' => 'Simpan CustomModel (dicek php -l dulu, gagal = tidak tersimpan).'.self::LARAVEL_STYLE,
                'props' => ['table' => $table, 'text' => $text],
                'required' => ['table', 'text'],
                'annotations' => $write,
                'run' => fn($a) => $this->editor()->updateModelsOne($this->req(['text' => (string) $a['text']]), self::name($a['table'])),
            ],

            /* ------------------------------ alter & test ------------------------------ */
            'alter_read' => [
                'roles' => self::BACK,
                'description' => 'Baca file alter tabel (template baru bila belum ada).',
                'props' => ['table' => $table],
                'required' => ['table'],
                'annotations' => $ro,
                'run' => fn($a) => $this->editor()->readAlter($this->req(), self::name($a['table'])),
            ],
            'alter_write' => [
                'roles' => self::BACK,
                'description' => 'Simpan file alter (jalankan via migrate mode=alter).'.self::LARAVEL_STYLE,
                'props' => ['table' => $table, 'text' => $text],
                'required' => ['table', 'text'],
                'annotations' => $write,
                'run' => fn($a) => $this->editor()->editAlter($this->req(['text' => (string) $a['text']]), self::name($a['table'])),
            ],
            'test_read' => [
                'roles' => self::BACK,
                'description' => 'Baca feature test tabel (template + payload dari skema bila belum ada).',
                'props' => ['table' => $table],
                'required' => ['table'],
                'annotations' => $ro,
                'run' => fn($a) => $this->editor()->readTest($this->req(), self::name($a['table'])),
            ],
            'test_write' => [
                'roles' => self::BACK,
                'description' => 'Simpan feature test tabel.'.self::LARAVEL_STYLE,
                'props' => ['table' => $table, 'text' => $text],
                'required' => ['table', 'text'],
                'annotations' => $write,
                'run' => fn($a) => $this->editor()->editTest($this->req(['text' => (string) $a['text']]), self::name($a['table'])),
            ],
            'test_run' => [
                'roles' => self::BACK,
                'description' => 'Jalankan phpunit untuk {Table}Test (testsuite Feature).',
                'props' => ['table' => $table],
                'required' => ['table'],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false],
                'run' => function($a){
                    $res = $this->editor()->doTest($this->req(), self::name($a['table']));
                    if( !is_array($res) ) return $res;
                    $plain = fn($s) => html_entity_decode(strip_tags(str_replace('<br>', "\n", (string) $s)));
                    return ['failed' => $res['failed'], 'output' => $plain($res['output']), 'testdox' => $plain($res['text'])];
                },
            ],

            /* ------------------------------ data ------------------------------ */
            'data_preview' => [
                'roles' => self::BACK,
                'description' => '10 baris terakhir tabel/view (order id desc). fresh=true untuk baca ulang meta kolom.',
                'props' => ['table' => $table, 'fresh' => ['type' => 'boolean']],
                'required' => ['table'],
                'annotations' => $ro,
                'run' => fn($a) => $this->editor()->queries10rows($this->req(['json' => 1, 'fresh' => !empty($a['fresh']) ? 1 : 0]), self::name($a['table'])),
            ],
            'run_query' => [
                'roles' => self::BACK,
                'description' => 'Jalankan SQL bebas (boleh multi statement dipisah ;). INSERT/UPDATE/DELETE di-rollback kecuali commit=true. Untuk analisa read-only pakai db_query.',
                'props' => ['statement' => ['type' => 'string'], 'commit' => ['type' => 'boolean', 'default' => false]],
                'required' => ['statement'],
                'annotations' => $danger,
                'run' => function($a){
                    $sql = str_ireplace(':commit', '', (string) $a['statement']);
                    return $this->editor()->runQuery($this->req(['statement' => !empty($a['commit']) ? "$sql :commit" : $sql]));
                },
            ],
            'truncate' => [
                'roles' => self::OWNER,
                'description' => 'Kosongkan tabel (hanya model $truncatable=true).',
                'props' => ['table' => $table, 'confirm' => $confirm],
                'required' => ['table', 'confirm'],
                'annotations' => $danger,
                'run' => function($a){
                    $t = self::name($a['table']);
                    $this->assertConfirm($a, $t);
                    return $this->editor()->truncate($this->req(), $t);
                },
            ],
            'delete_all' => [
                'roles' => self::OWNER,
                'description' => 'Hapus total: drop tabel/view/trigger + GeneratedModel + CustomModel + migration + alter.',
                'props' => ['table' => $table, 'confirm' => $confirm],
                'required' => ['table', 'confirm'],
                'annotations' => $danger,
                'run' => function($a){
                    $t = self::name($a['table']);
                    $this->assertConfirm($a, $t);
                    return $this->editor()->deleteAll($this->req(), $t);
                },
            ],

            /* ------------------------------ js / blade / core ------------------------------ */
            'file_read' => [
                'roles' => self::FRONT,
                'description' => 'Baca file editor. kind: js (resources/js/projects), blade (resources/views/projects), core (app/Cores, owner). name tanpa ekstensi.',
                'props' => ['kind' => ['type' => 'string', 'enum' => ['js', 'blade', 'core']], 'name' => ['type' => 'string']],
                'required' => ['kind', 'name'],
                'annotations' => $ro,
                'run' => fn($a) => match( $this->fileKind($a) ){
                    'js'    => $this->editor()->getJsFile($this->req(), self::name($a['name'])),
                    'blade' => $this->editor()->getBladeFile($this->req(), self::name($a['name'])),
                    'core'  => $this->editor()->getCoreFile($this->req(), self::name($a['name'])),
                },
            ],
            'file_write' => [
                'roles' => self::FRONT,
                'description' => 'Simpan file editor js/blade/core (isi lengkap). Daftar file ada di project_overview.'.self::LARAVEL_STYLE,
                'props' => ['kind' => ['type' => 'string', 'enum' => ['js', 'blade', 'core']], 'name' => ['type' => 'string'], 'text' => $text],
                'required' => ['kind', 'name', 'text'],
                'annotations' => $write,
                'run' => function($a){
                    $r = $this->req(['text' => (string) $a['text']]);
                    return match( $this->fileKind($a) ){
                        'js'    => $this->editor()->saveJsFile($r, self::name($a['name'])),
                        'blade' => $this->editor()->saveBladeFile($r, self::name($a['name'])),
                        'core'  => $this->editor()->saveCoreFile($r, self::name($a['name'])),
                    };
                },
            ],
            'file_create' => [
                'roles' => self::FRONT,
                'description' => 'Buat file editor kosong. kind js|blade|core, atau frontend (blade + js sekaligus).',
                'props' => ['kind' => ['type' => 'string', 'enum' => ['js', 'blade', 'core', 'frontend']], 'name' => ['type' => 'string']],
                'required' => ['kind', 'name'],
                'annotations' => $write,
                'run' => function($a){
                    $kind = ($a['kind'] ?? '') === 'frontend' ? 'frontend' : $this->fileKind($a);
                    $ext = ['js' => 'js', 'blade' => 'blade', 'core' => 'php', 'frontend' => 'frontend'][$kind];
                    return $this->editor()->editMigrations($this->req(['modul' => self::name($a['name']).".$ext"]), null);
                },
            ],
            'file_delete' => [
                'roles' => self::FRONT,
                'description' => 'Hapus file editor js/blade/core.',
                'props' => ['kind' => ['type' => 'string', 'enum' => ['js', 'blade', 'core']], 'name' => ['type' => 'string']],
                'required' => ['kind', 'name'],
                'annotations' => $danger,
                'run' => fn($a) => match( $this->fileKind($a) ){
                    'js'    => $this->editor()->deleteJsFile($this->req(), self::name($a['name'])),
                    'blade' => $this->editor()->deleteBladeFile($this->req(), self::name($a['name'])),
                    'core'  => $this->editor()->deleteCoreFile($this->req(), self::name($a['name'])),
                },
            ],
        ] + $db->specs() + $code->specs() + (new DocsTools())->specs();
    }
}
