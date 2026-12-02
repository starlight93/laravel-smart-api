<?php

namespace Starlight93\LaravelSmartApi\Mcp;

use Illuminate\Support\Facades\File;
use Starlight93\LaravelSmartApi\Helpers\EditorFunc as Ed;

// Catatan/rules project (default DOCS/*.md) agar keputusan dari user tidak hilang antar sesi agent
class DocsTools
{
    public static function dir(): string
    {
        return trim((string) config('editor.mcp_docs', 'DOCS'), '/') ?: 'DOCS';
    }

    // daftar singkat untuk instructions MCP
    public static function index(): array
    {
        $base = base_path(self::dir());
        if( !is_dir($base) ) return [];
        $out = [];
        foreach( File::allFiles($base) as $f ){
            if( strtolower($f->getExtension()) !== 'md' ) continue;
            $title = '';
            foreach( (@file($f->getPathname(), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) as $line ){
                $title = trim(ltrim($line, '# '));
                break;
            }
            $out[$f->getRelativePathname()] = mb_substr($title, 0, 100);
        }
        ksort($out);
        return $out;
    }

    public function specs(): array
    {
        $dir = self::dir();
        $name = ['type' => 'string', 'description' => "nama file di $dir/, mis. rules.md atau modul/penjualan.md"];

        return [
            'docs_read' => [
                'roles' => EditorTools::ALL,
                'description' => "Baca catatan/rules project di $dir/*.md. Tanpa name: daftar file + judul. Baca dulu sebelum mengubah kode.",
                'props' => ['name' => $name],
                'annotations' => ['readOnlyHint' => true],
                'run' => function($a){
                    if( empty($a['name']) ){
                        return self::index() ?: "belum ada catatan di ".self::dir()."/";
                    }
                    $abs = $this->path((string) $a['name']);
                    if( !is_file($abs) ) throw new ToolError('catatan tidak ditemukan: '.$a['name']);
                    return File::get($abs);
                },
            ],
            'docs_write' => [
                'roles' => EditorTools::ALL,
                'description' => "Catat rule/keputusan/konvensi baru dari user ke $dir/*.md. mode append (default) menambah di akhir, replace menimpa seluruh isi (baca dulu). Tulis ringkas, satu poin per rule.",
                'props' => [
                    'name' => $name,
                    'text' => ['type' => 'string', 'description' => 'markdown'],
                    'mode' => ['type' => 'string', 'enum' => ['append', 'replace'], 'default' => 'append'],
                ],
                'required' => ['name', 'text'],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false],
                'run' => function($a){
                    $abs = $this->path((string) $a['name']);
                    $text = rtrim((string) $a['text'])."\n";
                    $old = is_file($abs) ? File::get($abs) : '';
                    if( ($a['mode'] ?? 'append') !== 'replace' && $old !== '' ){
                        $text = rtrim($old)."\n\n".$text;
                    }
                    File::ensureDirectoryExists(dirname($abs));
                    $rel = substr($abs, strlen(base_path()) + 1);
                    Ed::devTrack('Docs (mcp)', $rel, Ed::putFileDiff($abs, $text));
                    return "tersimpan: $rel";
                },
            ],
        ];
    }

    private function path( string $name ): string
    {
        $name = trim(str_replace('\\', '/', $name), '/');
        if( !str_ends_with(strtolower($name), '.md') ) $name .= '.md';
        if( !preg_match('#^[A-Za-z0-9_\-]+(/[A-Za-z0-9_\-]+)*\.md$#i', $name) ){
            throw new ToolError("nama catatan tidak valid: $name");
        }
        return base_path(self::dir()."/$name");
    }
}
