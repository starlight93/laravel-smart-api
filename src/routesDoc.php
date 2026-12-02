<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Route,DB,Cache,Schema};
use Starlight93\LaravelSmartApi\Helpers\{ApiFunc as Api, EditorFunc as Ed};
use Carbon\Carbon;
use Jfcherng\Diff\Factory\RendererFactory;
use Rap2hpoutre\LaravelLogViewer\LogViewerController;

Route::get('/', function(){
    return response()->json([
        "Application"=> env('APP_NAME')." v ".(app()->version()),
        "PHP Version" => "PHP: ".phpversion().", OS: ".PHP_OS_FAMILY.", User: ".get_current_user(),
        "Database" => DB::connection()->getDatabaseName()." (".DB::connection()->getDriverName().")",
        "Debugging" => env("APP_DEBUG"),
        "Scheduler" => url("/docs/scheduler"),
        "List Menu" => url("/docs/menu"),
        "Activities" => url("/docs/activities"),
        "Logs" => url("/docs/logs"),
        "Data Uploader" => url("/docs/uploader"),
        // "DB Schema" => url("/docs/schema"),
        "API Docs" => url("/docs/api")
    ]);
});

Route::get('/schema', 'EditorController@getGeneratedSchema');
Route::get('/activities', function(){
    return view("editor::unauthorized")->with('data',[
        'url'=>url("docs/activities")
    ]);
});

Route::post('/activities', function(Request $req){
    if( @$req->password!=config("editor.password") ){
        return view("editor::unauthorized")->with('data',[
            'url'=>url("/docs/activities"),
            'salah'=>true
        ]);
    }else{
        return Ed::getDeveloperActivities( html: true );
    }
})->middleware('throttle:10,1');

Route::get('/activities/{id}', function( Request $req, $id ){
    $activities = Cache::get( "developer_activities" );
    foreach($activities as $act){
        if( @$act['id']==$id && @$act['diff'] ){
            $diff = $act['diff'];
            $css = url("laradev/assets/diff-table");
            $result = RendererFactory::make('SideBySide', [
                'showHeader'=>false
            ])->renderArray(json_decode( $diff, true ));
            return "<link rel='stylesheet' href='$css'><p style='font-weight:semibold;'>$id ~ {$act['time']} ~ {$act['action']} ~ {$act['file']}</p>".$result;
        }
    }
    return "detail was not-found";
});

/* ==================================================== EDITOR ================================= */
Route::get('/uploader', function(Request $req){
    return view("editor::unauthorized")->with('data',[
        'url'=>url("docs/uploader")
    ]);
});

Route::post('/uploader', function(Request $req){
    if( @$req->password!=config("editor.password") ){
        return view("editor::unauthorized")->with('data',[
            'url'=>url("/docs/uploader"),
            'salah'=>true
        ]);
    }else{
        $schema = Cache::get('generated-models-schema');
        return view("editor::uploader", compact('schema'));
    }
})->middleware('throttle:10,1');

/*=========================================================== Menu ==================================*/
Route::get('/menu', function(Request $req){
    return view("editor::unauthorized")->with('data',[
        'url'=>url("docs/menu")
    ]);
});

Route::post('/menu', function(Request $req){
    if( (@$req->password??@$req->header('authorization'))!=config("editor.password") ){
        return view("editor::unauthorized")->with('data',[
            'url'=>url("/docs/menu"),
            'salah'=>true
        ]);
    }else{
        if($req->header('authorization')){
            $data = $req->all();
            $data['created_at'] = Carbon::now();
            $createdId = DB::table('default_menu')->insertGetId($data);
            return response()->json( ['message'=>'created successfully', 'id'=>$createdId]);
        }else{
            $schedules = DB::table('default_menu')->orderByRaw('project, modul, submodul, sequence, menu')->get();
            return view("editor::menu", compact('schedules'));
        }
    }
})->middleware('throttle:10,1');

Route::delete('/menu/{id}', function(Request $req, $id){
    if( @$req->header('authorization')!=config("editor.password") ) abort(401, 'Unauthorized');
    DB::table('default_menu')->where('id', $id)->delete();
    return response()->json( ['message'=>'deleted successfully']);
});

Route::put('/menu/{id}', function( Request $req, $id ){
    if( @$req->header('authorization')!=config("editor.password") ) abort(401, 'Unauthorized');
    $data = $req->all();
    $data['updated_at'] = Carbon::now();
    DB::table('default_menu')->where('id', $id)->update($data);
    return response()->json( ['message'=>'updated successfully']);
});
/*=========================================================== Menu ==================================*/
Route::get('/scheduler', function(Request $req){
    return view("editor::unauthorized")->with('data',[
        'url'=>url("docs/scheduler")
    ]);
});

Route::post('/scheduler', function(Request $req){
    if( (@$req->password??@$req->header('authorization'))!=config("editor.password") ){
        return view("editor::unauthorized")->with('data',[
            'url'=>url("/docs/scheduler"),
            'salah'=>true
        ]);
    }else{
        if($req->header('authorization')){
            $data = $req->all();
            $data['created_at'] = Carbon::now();
            $createdId = DB::table('default_schedules')->insertGetId($data);
            return response()->json( ['message'=>'created successfully', 'id'=>$createdId]);
        }else{
            $schedules = DB::table('default_schedules')->get();
            return view("editor::scheduler", compact('schedules'));
        }
    }
})->middleware('throttle:10,1');

Route::delete('/scheduler/{id}', function(Request $req, $id){
    if( @$req->header('authorization')!=config("editor.password") ) abort(401, 'Unauthorized');
    DB::table('default_schedules')->where('id', $id)->delete();
    return response()->json( ['message'=>'deleted successfully']);
});

Route::put('/scheduler/{id}', function( Request $req, $id ){
    if( @$req->header('authorization')!=config("editor.password") ) abort(401, 'Unauthorized');
    $data = $req->all();
    $data['updated_at'] = Carbon::now();
    DB::table('default_schedules')->where('id', $id)->update($data);
    return response()->json( ['message'=>'updated successfully']);
});

// Proteksi password (config editor.password). Route docs tanpa middleware web/session => cookie HMAC.
$docsToken = fn() => hash_hmac('sha256', (string)config('editor.password'), (string)config('app.key'));
Route::post('/api', function(Request $req) use ($docsToken){
    if( !hash_equals((string)config('editor.password'), (string)$req->password) ){
        return view('editor::unauthorized')->with('data', ['url' => url('/docs/api'), 'salah' => true]);
    }
    return redirect('/docs/api')->withCookie(cookie('docs_api', $docsToken(), 480, '/docs', null, null, true));
})->middleware('throttle:10,1');

// Spec dibangun tiap request dari CustomModel + skema tabel live => selalu sinkron, tanpa cache.
Route::get('/api', function(Request $req) use ($docsToken){
    if( !hash_equals($docsToken(), (string)$req->cookie('docs_api')) ){
        return view('editor::unauthorized')->with('data', ['url' => url('/docs/api')]);
    }
    $actionPrefix = env('FUNCTION_API_PREFIX', 'action');
    $resources = [];
    $names = (array) config('project.models_auto_generated', []);
    if( in_array('*', $names) ){
        $names = array_map(fn($f) => basename($f, '.php'), glob(app_path('Models/CustomModels/*.php')));
    }
    foreach( $names as $name ){
        $model = Api::getCustom($name);
        if( !($model instanceof \Illuminate\Database\Eloquent\Model) ) continue;
        // lewat Reflection: properti bisa protected, dan tidak jatuh ke __get (atribut/relasi) bila tidak dideklarasikan
        $read = fn($p, $default) => property_exists($model, $p) ? ((new ReflectionProperty($model, $p))->getValue($model) ?? $default) : $default;
        if( !$read('publishAsResource', true) ) continue;
        $prop = fn($p) => (array)$read($p, []);
        $class = get_class($model);
        $actions = $publics = $scopes = [];
        foreach( (new ReflectionClass($model))->getMethods() as $m ){
            if( $m->class !== $class || $m->isPrivate() || $m->isStatic() ) continue; // hanya yg ditulis di CustomModel
            if( $m->isPublic() && preg_match("/^$actionPrefix(.+)/", $m->name, $x) ) {
                $actions[] = ['name' => lcfirst($x[1])] + \Starlight93\LaravelSmartApi\Helpers\ActionDoc::parse($m);
            } elseif( $m->isPublic() && preg_match('/^public_(.+)/', $m->name, $x) ) {
                $publics[] = ['name' => $x[1]] + \Starlight93\LaravelSmartApi\Helpers\ActionDoc::parse($m);
            } elseif( preg_match('/^scope(.+)/', $m->name, $x) ) {
                $scopes[] = ['name' => lcfirst($x[1])] + \Starlight93\LaravelSmartApi\Helpers\ActionDoc::parse($m);
            }
        }
        $resources[] = [
            'name'       => $name,
            'columns'    => array_map(fn($c) => [
                'name' => $c['name'], 'type' => $c['type_name'], 'nullable' => $c['nullable'],
            ], (array) Schema::getColumns($model->getTable())),
            'required'   => $prop('required'),
            'createable' => $prop('createable'),
            'updateable' => $prop('updateable'),
            'patchable'  => $prop('enablePatchColumns'),
            'details'    => $prop('details'),
            'params'     => method_exists($model, 'allowedQueryParams') ? (array) $model->allowedQueryParams() : [],
            'actions'    => $actions,
            'publics'    => $publics,
            'scopes'     => $scopes,
        ];
    }

    $prefix = trim((string) config('api.route_prefix'), '/');
    $hasBatch = false;
    $stdGroups = [];
    $seen = [];
    foreach (Route::getRoutes()->getRoutes() as $route) {
        $uri = $route->uri();
        if ($prefix !== '' && $uri === "$prefix/_batch") $hasBatch = true;
        if (!\Illuminate\Support\Str::startsWith($uri, 'api/')) continue;
        $key = strtoupper($route->methods()[0]).'|'.$uri;
        if (isset($seen[$key])) continue;
        $seen[$key] = true;
        $uses = $route->getAction('uses');
        // closure / invokable (tanpa @) dilewati; controller package sendiri tidak didokumentasikan di sini
        if (!is_string($uses) || !str_contains($uses, '@') || str_contains($uses, 'Starlight93\\')) continue;
        [$class, $method] = explode('@', $uses, 2);
        if (!class_exists($class) || !method_exists($class, $method)) continue;
        $doc = \Starlight93\LaravelSmartApi\Helpers\ActionDoc::parse(new ReflectionMethod($class, $method));
        $stdGroups[$class][] = [
            'name' => $method, 'path' => $uri, 'method' => $route->methods()[0],
            'rules' => $doc['rules'], 'body' => $doc['body'], 'response' => $doc['response'],
            'description' => $doc['description'] ?? '',
            'params' => $doc['params'] ?? [],
        ];
    }
    foreach ($stdGroups as $class => $actions) {
        $baseName = preg_replace('/Controller$/i', '', class_basename($class));
        $title = ucwords(str_replace('_', ' ', \Illuminate\Support\Str::snake($baseName)));
        if (empty(trim($title))) $title = 'Api';
        $resources[] = [
            'name' => $title, 'isStandard' => true, 'actions' => $actions,
            'columns' => [], 'required' => [], 'createable' => [], 'updateable' => [], 'patchable' => [], 'details' => [], 'params' => [], 'publics' => [], 'scopes' => []
        ];
    }
    return view('editor::api-docs', ['spec' => [
        'app'       => config('app.name'),
        'baseUrl'   => url('/'),
        'prefix'    => $prefix,
        'batch'     => $hasBatch,
        'resources' => $resources,
    ]]);
});

Route::redirect('/api-request', '/docs/api');
/* ==================================================== LOG ================================= */
Route::get('/logs', function(Request $req){
    if( @$req->has('l') || @$req->has('clean') || @$req->has('del') || @$req->has('dl') || @$req->has('delall') ){
        return (new LogViewerController)->index();
    }
    return view("editor::unauthorized")->with('data',[
        'url'=>$req->fullUrl()
    ]);
});

Route::post('/logs', function(Request $req){
    if( @$req->password!=config("editor.password") ){
        return view("editor::unauthorized")->with('data',[
            'url'=>url("docs/logs"),
            'salah'=>true
        ]);
    }else{
        return (new LogViewerController)->index();
    }
})->middleware('throttle:10,1');



/* ==================================================== LOG ================================= */
