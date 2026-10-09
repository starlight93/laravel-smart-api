<?php

namespace Starlight93\LaravelSmartApi\Helpers;

class ActionDoc
{
    public static function parse(\ReflectionMethod $m): array
    {
        $lines = array_slice(file($m->getFileName()), $m->getStartLine() - 1, $m->getEndLine() - $m->getStartLine() + 1);
        $code = '';
        foreach( token_get_all('<?php '.implode('', $lines)) as $t ){ // buang komentar
            if( is_array($t) && in_array($t[0], [T_COMMENT, T_DOC_COMMENT, T_OPEN_TAG]) ) continue;
            $code .= is_array($t) ? $t[1] : $t;
        }
        $rules    = self::find($code, ['/\$rules\s*=\s*\[/', '/Validator::make\s*\([^,]+,\s*\[/', '/->validate\s*\(\s*\[/']);
        $response = self::find($code, ['/\$response\s*=\s*\[/', '/response\(\)\s*->\s*json\s*\(\s*\[/', '/return\s*\[/'], true);
        $rules = is_array($rules) ? array_map(fn($r) => is_array($r) ? implode('|', array_filter($r, 'is_string')) : (string)$r, $rules) : [];

        $docComment = $m->getDocComment();
        $description = '';
        if ($docComment) {

            $linesDoc = explode("\n", $docComment);
            $cleanLines = [];
            foreach ($linesDoc as $ld) {
                $ld = trim($ld);
                $ld = preg_replace('/^\/\*\*?/', '', $ld);
                $ld = preg_replace('/^\*/', '', $ld);
                $ld = preg_replace('/\*\/\s*$/', '', $ld);
                $ld = preg_replace('/\/$/', '', $ld); // Membersihkan sisa karakter / kalau formatnya salah tangkap
                $ld = trim($ld);
                // Abaikan anotasi (mulai dengan @)
                if ($ld && !str_starts_with($ld, '@')) {
                    $cleanLines[] = $ld;
                }
            }
            $description = implode(' ', $cleanLines);
        } else {
            // Jika tidak ada DocBlock, coba cari komentar // tepat di atas fungsinya
            $allLines = file($m->getFileName());
            $idx = $m->getStartLine() - 2; // baris tepat di atas deklarasi fungsi
            $singleComments = [];
            while ($idx >= 0) {
                $l = trim($allLines[$idx]);
                if (str_starts_with($l, '//')) {
                    array_unshift($singleComments, trim(substr($l, 2)));
                    $idx--;
                } else if ($l === '' || str_starts_with($l, '#[') || str_starts_with($l, '@')) {
                    // Abaikan baris kosong atau attribute/annotation
                    $idx--;
                } else {
                    break;
                }
            }
            if (!empty($singleComments)) {
                $description = implode(' ', $singleComments);
            }
        }

        return [
            'rules'       => $rules,
            'body'        => array_map([self::class, 'sample'], $rules),
            'response'    => $response,
            'description' => $description,
        ];
    }

    // contoh nilai dari rule laravel
    public static function sample(string $rule)
    {
        foreach( ['integer' => 0, 'numeric' => 0, 'decimal' => 0, 'boolean' => true, 'email' => 'user@mail.com',
                  'date' => '2026-01-01', 'array' => [], 'image' => '(file)', 'file' => '(file)'] as $k => $v ){
            if( preg_match("/(^|\|)$k\b/", $rule) ) return $v;
        }
        return 'string';
    }

    // $last: ambil match terakhir (response sukses biasanya di akhir, setelah return error validasi)
    private static function find(string $code, array $patterns, bool $last = false)
    {
        foreach( $patterns as $p ){
            if( preg_match_all($p, $code, $all, PREG_OFFSET_CAPTURE) ){
                $mt = $last ? end($all[0]) : $all[0][0];
                $start = $mt[1] + strlen($mt[0]) - 1; // posisi '['
                return self::literal(self::balanced($code, $start));
            }
        }
        return null;
    }

    // ambil "[...]" seimbang mulai $i, aman terhadap string
    private static function balanced(string $s, int $i): string
    {
        $depth = 0; $q = null;
        for( $j = $i, $n = strlen($s); $j < $n; $j++ ){
            $c = $s[$j];
            if( $q ){ if( $c === '\\' ) $j++; elseif( $c === $q ) $q = null; continue; }
            if( $c === '"' || $c === "'" ) $q = $c;
            elseif( $c === '[' || $c === '(' ) $depth++;
            elseif( ($c === ']' || $c === ')') && --$depth === 0 ) return substr($s, $i, $j - $i + 1);
        }
        return substr($s, $i);
    }

    // split di level 0 (di luar string/kurung)
    private static function split(string $s, string $sep): array
    {
        $out = []; $buf = ''; $depth = 0; $q = null; $len = strlen($sep);
        for( $j = 0, $n = strlen($s); $j < $n; $j++ ){
            $c = $s[$j];
            if( $q ){ $buf .= $c; if( $c === '\\' ) $buf .= $s[++$j] ?? ''; elseif( $c === $q ) $q = null; continue; }
            if( $c === '"' || $c === "'" ) $q = $c;
            elseif( strpbrk($c, '[(') ) $depth++;
            elseif( strpbrk($c, '])') ) $depth--;
            if( $depth === 0 && substr($s, $j, $len) === $sep ){ $out[] = $buf; $buf = ''; $j += $len - 1; continue; }
            $buf .= $c;
        }
        if( trim($buf) !== '' ) $out[] = $buf;
        return $out;
    }

    private static function literal(string $v)
    {
        $v = trim($v);
        if( preg_match('/^\[(.*)\]$/s', $v, $mt) ){
            $arr = [];
            foreach( self::split($mt[1], ',') as $item ){
                $kv = self::split($item, '=>');
                if( count($kv) === 2 ) $arr[(string)self::literal($kv[0])] = self::literal($kv[1]);
                else $arr[] = self::literal($kv[0]);
            }
            return $arr;
        }
        if( preg_match('/^([\'"])(.*)\1$/s', $v, $mt) ) return stripslashes($mt[2]);
        if( is_numeric($v) ) return $v + 0;
        $low = strtolower($v);
        if( in_array($low, ['true', 'false', 'null']) ) return json_decode($low);
        return $v; // ekspresi (mis. $user, $validator->errors()) tampil apa adanya
    }
}
