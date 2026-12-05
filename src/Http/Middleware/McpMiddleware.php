<?php

namespace Starlight93\LaravelSmartApi\Http\Middleware;

use Closure;
use Illuminate\Support\Facades\RateLimiter;

class McpMiddleware
{
    // default config/editor.php, jangan bisa dipakai di production
    const DEFAULT_TOKENS = ['dev-owner'];

    public function handle($request, Closure $next)
    {
        if( !config('editor.mcp', true) ){
            abort(404);
        }

        // brute force token: hanya percobaan gagal yang dihitung
        $limitKey = 'laradev-mcp-auth:'.$request->ip();
        if( RateLimiter::tooManyAttempts($limitKey, 20) ){
            return response()->json(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32002, 'message' => 'too many attempts']], 429);
        }

        $token = (string) ($request->bearerToken() ?: $request->header('developer-token'));
        $role = $token === '' ? null : self::roleOf($token);
        if( $role && app()->isProduction() && in_array($token, self::DEFAULT_TOKENS, true) ){
            $role = null;
        }
        if( !$role ){
            RateLimiter::hit($limitKey, 300);
            return response()->json([
                'jsonrpc' => '2.0',
                'id'      => null,
                'error'   => ['code' => -32001, 'message' => 'unauthorized: token editor tidak dikenal'],
            ], 401);
        }

        config(['developer' => "$token@mcp", 'devrole' => $role]);
        return $next($request);
    }

    // urutan sama dengan EditorMiddleware: frontend > backend > owner
    public static function roleOf( string $token ): ?string
    {
        $lists = [
            'frontend' => config('editor.frontend_devs'),
            'backend'  => config('editor.backend_devs'),
            'owner'    => config('editor.owners'),
        ];
        foreach( $lists as $role => $csv ){
            // entry kosong dari env kosong tidak boleh cocok
            foreach( array_filter(array_map('trim', explode(',', (string) $csv))) as $known ){
                if( hash_equals($known, $token) ) return $role;
            }
        }
        return null;
    }
}
