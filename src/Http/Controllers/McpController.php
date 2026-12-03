<?php

namespace Starlight93\LaravelSmartApi\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Starlight93\LaravelSmartApi\Mcp\EditorTools;
use Starlight93\LaravelSmartApi\Mcp\RpcError;

// MCP Streamable HTTP, stateless: hanya POST + respons JSON (tanpa SSE/session)
class McpController extends Controller
{
    const VERSIONS = ['2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05'];

    public function handle( Request $req )
    {
        if( !$req->isMethod('post') ){
            return response('', 405, ['Allow' => 'POST']);
        }

        $payload = json_decode($req->getContent(), true);
        if( !is_array($payload) || $payload === [] ){
            return response()->json(self::error(null, -32700, 'Parse error'), 400);
        }

        @set_time_limit(300); // migrate/test bisa lama
        $tools = new EditorTools();
        $batch = array_is_list($payload);
        $responses = [];
        foreach( $batch ? $payload : [$payload] as $msg ){
            $res = $this->dispatch($msg, $tools);
            if( $res !== null ) $responses[] = $res;
        }

        if( !$responses ){
            return response('', 202);
        }
        return response()->json($batch ? $responses : $responses[0], 200, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    private function dispatch( $msg, EditorTools $tools ): ?array
    {
        if( !is_array($msg) || ($msg['jsonrpc'] ?? null) !== '2.0' ){
            return self::error(is_array($msg) ? ($msg['id'] ?? null) : null, -32600, 'Invalid Request');
        }
        $method = $msg['method'] ?? null;
        if( !is_string($method) ){
            return null; // response dari client (mis. jawaban ping), abaikan
        }
        $isNotification = !array_key_exists('id', $msg);
        $id = $msg['id'] ?? null;
        $params = is_array($msg['params'] ?? null) ? $msg['params'] : [];

        try{
            $result = match( $method ){
                'initialize' => $this->initialize($params),
                'ping'       => new \stdClass,
                'tools/list' => ['tools' => $tools->definitions()],
                'tools/call' => $tools->call((string) ($params['name'] ?? ''), (array) ($params['arguments'] ?? [])),
                default      => throw new RpcError("Method not found: $method", -32601),
            };
        }catch( RpcError $e ){
            return $isNotification ? null : self::error($id, $e->getCode(), $e->getMessage());
        }

        return $isNotification ? null : ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
    }

    private function initialize( array $params ): array
    {
        $asked = (string) ($params['protocolVersion'] ?? '');
        return [
            'protocolVersion' => in_array($asked, self::VERSIONS, true) ? $asked : self::VERSIONS[0],
            'capabilities'    => ['tools' => ['listChanged' => false]],
            'serverInfo'      => ['name' => 'laradev-editor', 'title' => EditorTools::appName().' editor (laravel-smart-api)', 'version' => '1.0.0'],
            'instructions'    => EditorTools::instructions(),
        ];
    }

    private static function error( $id, int $code, string $message ): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
    }
}
