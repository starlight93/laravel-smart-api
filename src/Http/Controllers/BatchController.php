<?php

namespace Starlight93\LaravelSmartApi\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Facade;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET /{prefix}/_batch?me=&users[paginate]=5&users[filter][name][contains]=a
 *
 * Tiap key query = satu sub-request GET ke /{prefix}/{key} (key boleh berisi "/", mis. users/1).
 * Nilai array = query string sub-request tsb; nilai skalar/kosong = tanpa parameter.
 * Sub-request memakai header asli (Authorization dll.) dan melewati middleware route tujuan.
 */
class BatchController extends Controller
{
    /** Key yang tidak boleh di-forward: rekursi & aksi yang mengubah state lewat GET. */
    protected const DENIED = ['_batch', 'login', 'logout'];

    /** State global yang diisi ApiController/ApiFunc per request; di-reset per sub-request. */
    protected const REQUEST_CONFIG_KEYS = ['request', 'requestHeader', 'requestMethod', 'requestOrigin', 'parent_lv1_id', 'parent_lv2_id', 'parentTable'];

    public function __construct(protected Router $router) {}

    public function handle(Request $request): JsonResponse
    {
        $items = $request->query();
        $max = (int) config('api.batch.max', 10);

        if ($items === []) {
            return response()->json(['message' => 'Minimal satu key, contoh: ?me=&users[paginate]=5'], 422);
        }
        if (count($items) > $max) {
            return response()->json(['message' => "Maksimal $max key per batch", 'count' => count($items)], 422);
        }

        $prefix = trim((string) config('api.route_prefix'), '/');
        $data = $log = [];

        foreach ($items as $key => $params) {
            $path = trim((string) $key, '/');
            if ($path === '' || in_array(strtolower(explode('/', $path)[0]), self::DENIED, true)) {
                $data[$key] = null;
                $log[$key] = ['success' => false, 'code' => 400, 'message' => "Key [$key] tidak boleh di-batch"];

                continue;
            }

            [$code, $body] = $this->forward($request, ($prefix !== '' ? "/$prefix/" : '/').$path, is_array($params) ? $params : []);
            $data[$key] = $body;
            $log[$key] = ['success' => $code < 400, 'code' => $code];
        }

        return response()->json(['data' => $data, 'batch_log' => $log]);
    }

    /** @return array{0: int, 1: mixed} [status code, body ter-decode] */
    protected function forward(Request $parent, string $uri, array $params): array
    {
        $sub = Request::create($uri, 'GET', $params, $parent->cookies->all(), [], $this->server($parent, $uri, $params));
        $sub->headers->replace($parent->headers->all());
        $sub->headers->set('Accept', 'application/json');
        $sub->setUserResolver($parent->getUserResolver());

        $snapshot = $this->snapshot($parent);
        try {
            $response = $this->dispatch($sub);
        } catch (\Throwable $e) {
            $response = app(\Illuminate\Contracts\Debug\ExceptionHandler::class)->render($sub, $e);
        } finally {
            $this->restore($snapshot);
        }

        return [$response->getStatusCode(), $this->body($response)];
    }

    protected function dispatch(Request $sub): Response
    {
        // Controller ter-cache di objek Route; ApiController membaca request di constructor -> buat ulang tiap sub-request.
        $this->router->getRoutes()->match($sub)->flushController();
        foreach (self::REQUEST_CONFIG_KEYS as $k) {
            config([$k => null]);
        }

        app()->instance('request', $sub);
        Facade::clearResolvedInstance('request');
        $_SERVER['QUERY_STRING'] = $sub->server->get('QUERY_STRING');
        $_SERVER['REQUEST_URI'] = $sub->server->get('REQUEST_URI');

        try {
            return $this->router->dispatch($sub);
        } finally {
            $this->router->current()?->flushController();
        }
    }

    /** ApiFunc::req2 membaca $_SERVER['QUERY_STRING'] langsung; samakan dengan sub-request. */
    protected function server(Request $parent, string $uri, array $params): array
    {
        $qs = http_build_query($params);

        return array_merge($parent->server->all(), [
            'REQUEST_METHOD' => 'GET',
            'QUERY_STRING' => $qs,
            'REQUEST_URI' => $uri.($qs !== '' ? "?$qs" : ''),
        ]);
    }

    protected function snapshot(Request $parent): array
    {
        return [
            'request' => $parent,
            'route' => $this->router->current(),
            'config' => array_combine(self::REQUEST_CONFIG_KEYS, array_map(fn ($k) => config($k), self::REQUEST_CONFIG_KEYS)),
            'server' => ['QUERY_STRING' => $_SERVER['QUERY_STRING'] ?? null, 'REQUEST_URI' => $_SERVER['REQUEST_URI'] ?? null],
        ];
    }

    protected function restore(array $s): void
    {
        app()->instance('request', $s['request']);
        Facade::clearResolvedInstance('request');
        config($s['config']);
        foreach ($s['server'] as $k => $v) {
            $_SERVER[$k] = $v;
        }
        if ($s['route'] instanceof Route) {
            app()->instance(Route::class, $s['route']);
            (fn () => [$this->current = $s['route'], $this->currentRequest = $s['request']])->call($this->router);
        }
    }

    protected function body(Response $response): mixed
    {
        $content = (string) $response->getContent();
        $json = json_decode($content, true);

        return json_last_error() === JSON_ERROR_NONE ? $json : $content;
    }
}
