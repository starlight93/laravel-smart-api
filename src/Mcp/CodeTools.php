<?php

namespace Starlight93\LaravelSmartApi\Mcp;

use Illuminate\Support\Facades\File;
use Jfcherng\Diff\DiffHelper;
use Starlight93\LaravelSmartApi\Helpers\EditorFunc as Ed;

// Navigasi source (mini LSP berbasis pencarian), log error, dan patch darurat
class CodeTools
{
    // dilewati saat walk dari root; tetap bisa dicari bila path menunjuk langsung ke sana
    const HEAVY = ['vendor', 'node_modules', 'storage', '.git', 'bootstrap/cache', 'public/build', 'public/vendor'];
    const FRONT_ROOTS = ['resources', 'public'];
    const MAX_FILE = 1048576;
    const MAX_SCAN = 20000;

    public function specs(): array
    {
        $path = ['type' => 'string', 'description' => 'relatif dari root project, mis. app/Models atau vendor/starlight93/laravel-smart-api/src'];
        $ro = ['readOnlyHint' => true];

        return [
            'code_search' => [
                'roles' => EditorTools::ALL,
                'description' => 'Grep source project (default tanpa vendor/node_modules/storage). Hasil path:baris: teks. Untuk referensi simbol pakai pattern \bnama\b regex=true.',
                'props' => [
                    'pattern'     => ['type' => 'string'],
                    'regex'       => ['type' => 'boolean', 'default' => false, 'description' => 'PCRE tanpa delimiter'],
                    'ignore_case' => ['type' => 'boolean', 'default' => false],
                    'path'        => $path,
                    'include'     => ['type' => 'string', 'description' => 'glob nama file, mis. *.php atau *.blade.php'],
                    'context'     => ['type' => 'integer', 'default' => 0, 'description' => 'baris konteks (maks 5)'],
                    'max_results' => ['type' => 'integer', 'default' => 100],
                ],
                'required' => ['pattern'],
                'annotations' => $ro,
                'run' => fn($a) => $this->search($a),
            ],
            'code_definition' => [
                'roles' => EditorTools::ALL,
                'description' => 'Cari definisi class/interface/trait/enum/function/method by nama di app, routes, config, database, tests + source package smart-api.',
                'props' => ['symbol' => ['type' => 'string'], 'path' => $path],
                'required' => ['symbol'],
                'annotations' => $ro,
                'run' => function($a){
                    $symbol = (string) $a['symbol'];
                    if( !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $symbol) ) throw new ToolError('symbol tidak valid');
                    $roots = match( true ){
                        !empty($a['path'])                  => [(string) $a['path']],
                        config('devrole') === 'frontend'    => self::FRONT_ROOTS,
                        default => ['app', 'routes', 'config', 'database', 'tests', 'vendor/starlight93/laravel-smart-api/src'],
                    };
                    return $this->search([
                        'pattern' => '\b(class|interface|trait|enum|function)\s+&?'.$symbol.'\b',
                        'regex' => true, 'include' => '*.php', 'max_results' => 50,
                    ], $roots);
                },
            ],
            'code_outline' => [
                'roles' => EditorTools::ALL,
                'description' => 'Outline file: namespace, class, method/function + signature dengan nomor baris (PHP via tokenizer, js/lainnya via regex).',
                'props' => ['path' => $path],
                'required' => ['path'],
                'annotations' => $ro,
                'run' => fn($a) => $this->outline((string) $a['path']),
            ],
            'code_read' => [
                'roles' => EditorTools::ALL,
                'description' => 'Baca file dengan nomor baris. offset mulai 1.',
                'props' => [
                    'path'   => $path,
                    'offset' => ['type' => 'integer', 'default' => 1],
                    'limit'  => ['type' => 'integer', 'default' => 400],
                ],
                'required' => ['path'],
                'annotations' => $ro,
                'run' => fn($a) => $this->read((string) $a['path'], (int) ($a['offset'] ?? 1), (int) ($a['limit'] ?? 400)),
            ],
            'code_list' => [
                'roles' => EditorTools::ALL,
                'description' => 'Daftar isi folder (rekursif sampai depth).',
                'props' => ['path' => $path, 'depth' => ['type' => 'integer', 'default' => 2]],
                'annotations' => $ro,
                'run' => fn($a) => $this->listDir((string) ($a['path'] ?? ''), (int) ($a['depth'] ?? 2)),
            ],
            'log_errors' => [
                'roles' => EditorTools::BACK,
                'description' => 'Entri log Laravel terbaru (storage/logs), terbaru di atas. level: error (ERROR ke atas, default), warning, all. grep = substring filter.',
                'props' => [
                    'file'        => ['type' => 'string', 'description' => 'nama file di storage/logs, default log terbaru'],
                    'level'       => ['type' => 'string', 'enum' => ['error', 'warning', 'all'], 'default' => 'error'],
                    'grep'        => ['type' => 'string'],
                    'limit'       => ['type' => 'integer', 'default' => 10],
                    'stack_lines' => ['type' => 'integer', 'default' => 15],
                ],
                'annotations' => $ro,
                'run' => fn($a) => $this->logs($a),
            ],
            'patch_urgent' => [
                'roles' => EditorTools::BACK,
                'description' => 'Patch darurat file source di luar tool editor (controller, route, config, vendor, dll). Tahap 1 tanpa confirm_token = preview diff + token, belum ditulis. WAJIB tampilkan diff ke user dan tunggu persetujuan eksplisit; baru panggil ulang dengan argumen sama + confirm_token. Ganti old_string (harus unik kecuali replace_all) dengan new_string; old_string kosong = buat file baru. File lama di-backup, PHP dicek php -l.'.EditorTools::LARAVEL_STYLE,
                'props' => [
                    'path'          => ['type' => 'string'],
                    'old_string'    => ['type' => 'string'],
                    'new_string'    => ['type' => 'string'],
                    'replace_all'   => ['type' => 'boolean', 'default' => false],
                    'confirm_token' => ['type' => 'string', 'description' => 'dari preview, hanya setelah user setuju'],
                ],
                'required' => ['path', 'old_string', 'new_string'],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => true],
                'run' => fn($a) => $this->patch($a),
            ],
        ];
    }

    /* ------------------------------ path guard ------------------------------ */

    private function rel( string $path ): string
    {
        $rel = trim(str_replace('\\', '/', trim($path)), '/');
        if( preg_match('#(^|/)\.\.(/|$)#', $rel) || str_contains($rel, "\0") ){
            throw new ToolError("path tidak valid: $path");
        }
        if( !$this->allowed($rel) ){
            throw new ToolError("path tidak diizinkan: $path");
        }
        return $rel;
    }

    private function abs( string $rel ): string
    {
        return rtrim(base_path(), '/').($rel === '' ? '' : "/$rel");
    }

    private function allowed( string $rel ): bool
    {
        $base = basename($rel);
        if( preg_match('/\.(pem|key|p12|pfx)$/i', $base) || $base === 'auth.json' ){
            return false;
        }
        if( preg_match('#(^|/)\.git(/|$)#', $rel) ){
            return false;
        }
        if( config('devrole') === 'frontend' ){
            foreach( self::FRONT_ROOTS as $root ){
                if( $rel === $root || str_starts_with($rel, "$root/") ) return true;
            }
            // parent folder root boleh dilalui walk, isinya tetap difilter
            return $rel === '';
        }
        return true;
    }

    private function files( string $rel ): \Generator
    {
        $abs = $this->abs($rel);
        if( is_file($abs) ){
            yield $rel => $abs;
            return;
        }
        if( !is_dir($abs) ){
            throw new ToolError("path tidak ditemukan: $rel");
        }
        $prefix = $rel === '' ? '' : "$rel/";
        $filter = new \RecursiveCallbackFilterIterator(
            new \RecursiveDirectoryIterator($abs, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::FOLLOW_SYMLINKS),
            function( \SplFileInfo $cur ) use( $abs, $prefix ){
                $child = $prefix.ltrim(substr($cur->getPathname(), strlen($abs)), '/');
                if( $cur->isDir() ){
                    return !in_array($child, self::HEAVY, true)
                        && (config('devrole') !== 'frontend' || $this->allowed($child) || $this->isAncestorOfFrontRoot($child));
                }
                return $this->allowed($child);
            }
        );
        foreach( new \RecursiveIteratorIterator($filter) as $file ){
            yield $prefix.ltrim(substr($file->getPathname(), strlen($abs)), '/') => $file->getPathname();
        }
    }

    private function isAncestorOfFrontRoot( string $rel ): bool
    {
        foreach( self::FRONT_ROOTS as $root ){
            if( str_starts_with("$root/", "$rel/") ) return true;
        }
        return false;
    }

    private function isText( string $abs ): bool
    {
        $size = @filesize($abs);
        if( $size === false || $size > self::MAX_FILE ) return false;
        $head = (string) @file_get_contents($abs, false, null, 0, 4096);
        return !str_contains($head, "\0");
    }

    /* ------------------------------ search ------------------------------ */

    private function search( array $a, ?array $roots = null ): string
    {
        $pattern = (string) $a['pattern'];
        if( $pattern === '' ) throw new ToolError('pattern kosong');
        $regex = '~'.(!empty($a['regex']) ? str_replace('~', '\~', $pattern) : preg_quote($pattern, '~')).'~'.(!empty($a['ignore_case']) ? 'i' : '');
        if( @preg_match($regex, '') === false ){
            throw new ToolError('regex tidak valid: '.preg_last_error_msg());
        }
        $include = (string) ($a['include'] ?? '');
        $context = max(0, min((int) ($a['context'] ?? 0), 5));
        $max = max(1, min((int) ($a['max_results'] ?? 100), 1000));
        $roots ??= [(string) ($a['path'] ?? '')];

        $out = [];
        $hits = $scanned = 0;
        foreach( $roots as $root ){
            $root = $this->rel($root);
            if( !file_exists($this->abs($root)) ) continue;
            foreach( $this->files($root) as $rel => $abs ){
                if( ++$scanned > self::MAX_SCAN ){
                    $out[] = '... [berhenti di '.self::MAX_SCAN.' file, persempit path]';
                    break 2;
                }
                if( $include !== '' && !fnmatch($include, basename($rel)) ) continue;
                if( !$this->isText($abs) ) continue;
                $lines = @file($abs, FILE_IGNORE_NEW_LINES);
                if( !$lines ) continue;
                foreach( $lines as $i => $line ){
                    if( !preg_match($regex, $line) ) continue;
                    if( $context ){
                        $from = max(0, $i - $context);
                        $to = min(count($lines) - 1, $i + $context);
                        for( $j = $from; $j <= $to; $j++ ){
                            $out[] = $rel.($j === $i ? ':' : '-').($j + 1).': '.self::cut($lines[$j]);
                        }
                        $out[] = '--';
                    }else{
                        $out[] = "$rel:".($i + 1).': '.self::cut($line);
                    }
                    if( ++$hits >= $max ){
                        $out[] = "... [maks $max hasil]";
                        break 3;
                    }
                }
            }
        }
        return $out ? implode("\n", $out) : 'tidak ada hasil';
    }

    private static function cut( string $line, int $max = 300 ): string
    {
        $line = rtrim($line);
        return mb_strlen($line) > $max ? mb_substr($line, 0, $max).'…' : $line;
    }

    /* ------------------------------ outline / read / list ------------------------------ */

    private function outline( string $path ): string
    {
        $rel = $this->rel($path);
        $abs = $this->abs($rel);
        if( !is_file($abs) || !$this->isText($abs) ) throw new ToolError("file tidak ditemukan/bukan teks: $rel");
        $src = File::get($abs);
        $out = str_ends_with($rel, '.php') && !str_ends_with($rel, '.blade.php') ? $this->phpOutline($src) : $this->regexOutline($src);
        return $out ? "$rel\n".implode("\n", $out) : "$rel: tidak ada simbol";
    }

    private function phpOutline( string $src ): array
    {
        $tokens = token_get_all($src);
        $n = count($tokens);
        $out = [];
        $depth = 0;
        $classDepth = [];
        $pendingClass = false;
        $prev = null; // token signifikan sebelumnya

        for( $i = 0; $i < $n; $i++ ){
            $t = $tokens[$i];
            if( !is_array($t) ){
                if( $t === '{' ){
                    $depth++;
                    if( $pendingClass ){ $classDepth[] = $depth; $pendingClass = false; }
                }elseif( $t === '}' ){
                    if( $classDepth && end($classDepth) === $depth ) array_pop($classDepth);
                    $depth--;
                }
                $prev = $t;
                continue;
            }
            [$id, $text, $line] = $t;
            if( in_array($id, [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true) ){
                $depth++;
            }elseif( $id === T_NAMESPACE && $prev !== '\\' ){
                $name = '';
                for( $j = $i + 1; $j < $n && !in_array($tokens[$j], [';', '{'], true); $j++ ){
                    $name .= is_array($tokens[$j]) ? $tokens[$j][1] : $tokens[$j];
                }
                $out[] = "L$line namespace ".trim($name);
            }elseif( in_array($id, [T_CLASS, T_INTERFACE, T_TRAIT], true) || (defined('T_ENUM') && $id === T_ENUM) ){
                // Foo::class / new class {} bukan deklarasi
                if( (is_array($prev) && in_array($prev[0], [T_DOUBLE_COLON, T_NEW], true)) ) { $prev = $t; continue; }
                $name = $this->nextString($tokens, $i);
                if( $name !== null ){
                    $out[] = str_repeat('  ', count($classDepth))."L$line ".strtolower($text)." $name";
                    $pendingClass = true;
                }
            }elseif( $id === T_FUNCTION ){
                // `use function x;` bukan deklarasi
                $name = is_array($prev) && $prev[0] === T_USE ? null : $this->nextString($tokens, $i, true);
                $inClass = $classDepth && end($classDepth) === $depth;
                if( $name !== null && ($inClass || !$classDepth) ){
                    $mods = [];
                    for( $j = $i - 1; $j >= 0; $j-- ){
                        $tj = $tokens[$j];
                        if( is_array($tj) && in_array($tj[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true) ) continue;
                        if( is_array($tj) && in_array($tj[0], [T_PUBLIC, T_PROTECTED, T_PRIVATE, T_STATIC, T_ABSTRACT, T_FINAL], true) ){
                            array_unshift($mods, strtolower($tj[1]));
                            continue;
                        }
                        break;
                    }
                    $out[] = str_repeat('  ', count($classDepth))."L$line ".trim(implode(' ', $mods)." function $name".$this->signature($tokens, $i));
                }
            }
            if( !in_array($id, [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true) ) $prev = $t;
        }
        return $out;
    }

    private function nextString( array $tokens, int $i, bool $skipRef = false ): ?string
    {
        for( $j = $i + 1; $j < count($tokens); $j++ ){
            $t = $tokens[$j];
            if( is_array($t) && $t[0] === T_WHITESPACE ) continue;
            if( $skipRef && $t === '&' ) continue;
            return is_array($t) && $t[0] === T_STRING ? $t[1] : null;
        }
        return null;
    }

    private function signature( array $tokens, int $i ): string
    {
        $sig = '';
        $level = 0;
        for( $j = $i + 1; $j < count($tokens); $j++ ){
            $t = $tokens[$j];
            $s = is_array($t) ? $t[1] : $t;
            if( $s === '(' ) $level++;
            if( $level > 0 ) $sig .= $s;
            if( $s === ')' && --$level === 0 ) break;
            if( $s === '{' || $s === ';' ) break;
        }
        $sig = preg_replace('/\s+/', ' ', $sig);
        return mb_strlen($sig) > 160 ? mb_substr($sig, 0, 160).'…)' : $sig;
    }

    private function regexOutline( string $src ): array
    {
        $out = [];
        $skip = ['if', 'for', 'while', 'switch', 'catch', 'function', 'return', 'else'];
        foreach( preg_split('/\R/', $src) as $i => $line ){
            if( preg_match('/^\s*(?:export\s+)?(?:default\s+)?class\s+([A-Za-z_$][\w$]*)/', $line, $m)
                || preg_match('/^\s*(?:export\s+)?(?:default\s+)?(?:async\s+)?function\s*\*?\s*([A-Za-z_$][\w$]*)\s*\(/', $line, $m)
                || preg_match('/^\s*(?:export\s+)?(?:const|let|var)\s+([A-Za-z_$][\w$]*)\s*=\s*(?:async\s*)?(?:function\b|\([^)]*\)\s*=>|[A-Za-z_$][\w$]*\s*=>)/', $line, $m)
                || (preg_match('/^\s+(?:async\s+)?([A-Za-z_$][\w$]*)\s*\([^)]*\)\s*\{\s*$/', $line, $m) && !in_array($m[1], $skip, true))
                || preg_match('/^\s*@(section|push|component|livewire|include)\s*\(\s*[\'"]([^\'"]+)/', $line, $m) ){
                $out[] = 'L'.($i + 1).' '.self::cut(trim($line));
            }
        }
        return $out;
    }

    private function read( string $path, int $offset, int $limit ): string
    {
        $rel = $this->rel($path);
        $abs = $this->abs($rel);
        if( !is_file($abs) ) throw new ToolError("file tidak ditemukan: $rel");
        if( !$this->isText($abs) ) throw new ToolError("bukan file teks atau > 1MB: $rel");
        $lines = file($abs, FILE_IGNORE_NEW_LINES);
        $offset = max(1, $offset);
        $limit = max(1, min($limit, 2000));
        $slice = array_slice($lines, $offset - 1, $limit);
        $out = [];
        foreach( $slice as $k => $line ){
            $out[] = ($offset + $k)."\t".$line;
        }
        $total = count($lines);
        $end = $offset + count($slice) - 1;
        return "$rel (baris $offset-$end dari $total)\n".implode("\n", $out);
    }

    private function listDir( string $path, int $depth ): string
    {
        $rel = $this->rel($path);
        $abs = $this->abs($rel);
        if( !is_dir($abs) ) throw new ToolError("folder tidak ditemukan: $rel");
        $depth = max(1, min($depth, 5));
        $out = [];
        $walk = function( string $dirAbs, string $dirRel, int $level ) use( &$walk, &$out, $depth ){
            $items = @scandir($dirAbs) ?: [];
            foreach( $items as $item ){
                if( $item === '.' || $item === '..' ) continue;
                if( count($out) >= 500 ) return;
                $childRel = ltrim("$dirRel/$item", '/');
                if( !$this->allowed($childRel) && !(is_dir("$dirAbs/$item") && $this->isAncestorOfFrontRoot($childRel)) ) continue;
                $isDir = is_dir("$dirAbs/$item");
                $out[] = str_repeat('  ', $level).$item.($isDir ? '/' : '');
                if( $isDir && $level + 1 < $depth && !in_array($childRel, self::HEAVY, true) ){
                    $walk("$dirAbs/$item", $childRel, $level + 1);
                }
            }
        };
        $walk($abs, $rel, 0);
        if( count($out) >= 500 ) $out[] = '... [maks 500 entri]';
        return ($rel === '' ? '.' : $rel)."/\n".implode("\n", $out);
    }

    /* ------------------------------ logs ------------------------------ */

    private function logs( array $a ): array
    {
        $dir = storage_path('logs');
        $files = glob("$dir/*.log") ?: [];
        if( !$files ) throw new ToolError('tidak ada file log di storage/logs');
        usort($files, fn($x, $y) => filemtime($y) <=> filemtime($x));

        if( !empty($a['file']) ){
            $file = "$dir/".basename((string) $a['file']);
            if( !is_file($file) ) throw new ToolError('log tidak ditemukan: '.basename($file));
        }else{
            $file = $files[0];
        }

        $levels = match( $a['level'] ?? 'error' ){
            'all'     => null,
            'warning' => ['WARNING', 'ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY'],
            default   => ['ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY'],
        };
        $grep = (string) ($a['grep'] ?? '');
        $limit = max(1, min((int) ($a['limit'] ?? 10), 100));
        $stack = max(0, min((int) ($a['stack_lines'] ?? 15), 200));

        // baca ekor file saja; log produksi bisa ratusan MB
        $size = filesize($file);
        $chunk = 4 * 1024 * 1024;
        $fh = fopen($file, 'r');
        fseek($fh, max(0, $size - $chunk));
        $raw = stream_get_contents($fh);
        fclose($fh);

        $raw = str_replace(rtrim(base_path(), '/').'/', '', $raw); // path relatif, hemat token
        $parts = preg_split('/^(?=\[\d{4}-\d{2}-\d{2}[ T][^\]]*\]\s+\S+\.[A-Z]+:)/m', $raw);
        $entries = [];
        foreach( array_reverse($parts) as $part ){
            if( !preg_match('/^\[([^\]]+)\]\s+(\S+)\.([A-Z]+):\s?(.*)/s', $part, $m) ) continue;
            if( $levels && !in_array($m[3], $levels, true) ) continue;
            if( $grep !== '' && stripos($part, $grep) === false ) continue;
            $lines = preg_split('/\R/', rtrim($m[4]));
            $entries[] = [
                'time'    => $m[1],
                'level'   => $m[3],
                'message' => self::cut(array_shift($lines), 1000),
                'stack'   => $stack ? array_map(fn($l) => self::cut($l), array_slice($lines, 0, $stack)) : [],
            ];
            if( count($entries) >= $limit ) break;
        }

        return [
            'file'    => basename($file),
            'size'    => $size,
            'files'   => array_map(fn($f) => basename($f), array_slice($files, 0, 10)),
            'entries' => $entries,
        ];
    }

    /* ------------------------------ patch ------------------------------ */

    private function patch( array $a ): string
    {
        $rel = $this->rel((string) $a['path']);
        if( $rel === '' ) throw new ToolError('path wajib file');
        $abs = $this->abs($rel);
        $old = (string) $a['old_string'];
        $new = (string) $a['new_string'];
        $exists = is_file($abs);

        if( $old === '' ){
            if( $exists ) throw new ToolError('file sudah ada; isi old_string dengan potongan yang diganti');
            $before = '';
            $after = $new;
        }else{
            if( !$exists ) throw new ToolError("file tidak ditemukan: $rel");
            if( !$this->isText($abs) ) throw new ToolError("bukan file teks atau > 1MB: $rel");
            $before = File::get($abs);
            $count = substr_count($before, $old);
            if( $count === 0 ) throw new ToolError('old_string tidak ditemukan (cocokkan persis termasuk indentasi)');
            if( $count > 1 && empty($a['replace_all']) ) throw new ToolError("old_string muncul $count kali; perpanjang konteks atau replace_all=true");
            $after = str_replace($old, $new, $before);
        }
        if( $before === $after ) throw new ToolError('tidak ada perubahan');

        $sign = fn(int $exp) => hash_hmac('sha256', implode('|', [$rel, sha1($before), sha1($after), $exp, config('developer')]), (string) config('app.key'));

        if( empty($a['confirm_token']) ){
            $exp = time() + 900;
            $diff = DiffHelper::calculate($before, $after, 'Unified', ['context' => 3]);
            return "PREVIEW, BELUM DITULIS: $rel".($exists ? '' : ' (file baru)')."\n"
                ."Tampilkan diff ini ke user dan minta persetujuan eksplisit. Bila disetujui, panggil ulang patch_urgent dengan argumen sama + confirm_token=\"$exp.".$sign($exp)."\" (berlaku 15 menit).\n\n"
                .$diff;
        }

        [$exp, $sig] = array_pad(explode('.', (string) $a['confirm_token'], 2), 2, '');
        if( (int) $exp < time() || !hash_equals($sign((int) $exp), $sig) ){
            throw new ToolError('confirm_token tidak valid/kedaluwarsa atau file sudah berubah; ulangi preview');
        }

        if( str_ends_with($rel, '.php') ){
            $this->lint($after);
        }

        if( $exists ){
            $backup = storage_path('app/laradev-patches/'.date('Ymd_His').'_'.str_replace('/', '__', $rel));
            File::ensureDirectoryExists(dirname($backup));
            File::copy($abs, $backup);
        }else{
            File::ensureDirectoryExists(dirname($abs));
        }
        // .env berisi secret: jangan simpan isi lama ke cache / diff ke log aktivitas (/docs/activities)
        $isEnv = (bool) preg_match('/^\.env/i', basename($rel));
        $diff = null;
        if( $isEnv ){
            File::put($abs, $after);
        }else{
            $diff = Ed::putFileDiff($abs, $after);
        }
        if( function_exists('opcache_invalidate') ){
            @opcache_invalidate($abs, true);
        }
        Ed::devTrack('Patch Urgent (mcp)', $rel, $diff);

        return "patch OK: $rel".(isset($backup) ? "\nbackup: ".substr($backup, strlen(base_path()) + 1) : '');
    }

    private function lint( string $code ): void
    {
        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
        if( in_array('exec', $disabled, true) ) return; // tanpa exec tidak bisa lint, user sudah lihat diff
        $tmp = sys_get_temp_dir().'/mcp-lint-'.bin2hex(random_bytes(6)).'.php';
        File::put($tmp, $code);
        $output = [];
        $exit = 0;
        exec(escapeshellarg(env('PHPBIN', 'php')).' -l '.escapeshellarg($tmp).' 2>&1', $output, $exit);
        @unlink($tmp);
        if( $exit !== 0 ){
            throw new ToolError("php -l gagal, tidak ditulis:\n".str_replace($tmp, 'patched.php', implode("\n", $output)));
        }
    }
}
