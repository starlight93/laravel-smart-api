<?php

namespace Starlight93\LaravelSmartApi\Traits;

use Starlight93\LaravelSmartApi\Helpers\Cryptor;
use Starlight93\LaravelSmartApi\Casts\Upload;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Cache;
use DateTimeInterface;
use Carbon\Carbon;
use Starlight93\LaravelSmartApi\Helpers\ApiFunc as Api;


trait ModelTrait {
    /**
     * Additional function
     */
    public $enablePatchColumns    = [];
    public $fileColumns    = [];
    public $autoValidator  = true;
    public $useEncryption  = false;
    public $asParent       = false;

    public $importValidator = [];   // laravel validation

    public $excepts         = [];
    public $createAdditionalData = []; // example: 'field'=>'auth:id'
    public $updateAdditionalData = [];
    public $truncatable = false;
    // default join saat request tidak kirim `join`; selectfield/searchfield relasi tetap auto-join
    public $alwaysJoin = false;
    protected $publishAsResource = true; // false di CustomModel = sembunyikan dari /docs/api

    /**
     * Menyesuaikan sesuai timezone saat casts date
     */
    protected function serializeDate(DateTimeInterface $date)
    {
        return $date->format('Y-m-d H:i:s');
    }

    /**
     * Untuk keperluan authenticate frontend
     */
    public function custom_authenticate( $req ) 
    {
        return true;
    }

    /**
     *  @param object [ 'type'=>'find' or 'get', 'caller'=> null ]
     */
    public function scopeFinal( $query, object $option )
    {
        return $query;
    }

    /**
     *  @param object
     */
    public function scopeSearch( $query, $allColumns )
    {
        $string  = trim(strtolower(Api::req('search')));
        $table = $this->getTable();
        $searchfield = Api::req('searchfield');
        $additionalString = Api::getDriver()=="pgsql"?"::text":"";

        $isAutoPrefix = Api::req('auto_prefix')===null?true:Api::req('auto_prefix');
        $isAutoPrefix = $isAutoPrefix==='false'?false:true;
        $aliases = [];
        if( method_exists( $this, 'aliases') ){
            $aliases = $this->aliases();
        }
        $query->where(
            function ($query)use($allColumns,$string,$additionalString, $searchfield,$table,$isAutoPrefix,$aliases) {
                if($searchfield){
                    $searchfieldArray = explode(",", strtolower($searchfield) );
                    foreach($searchfieldArray as $fieldSearching){
                        // searchfield masuk raw SQL, jadi hanya nama kolom yg boleh
                        $fieldSearching = trim($fieldSearching);
                        if( !preg_match('/^[a-z0-9_.]+$/', $fieldSearching) ) continue;
                        if($isAutoPrefix && strpos($fieldSearching,".")===false){
                            $fieldSearching = "this.$fieldSearching";
                        }
                        $fieldSearching = str_replace( "this.","$table.", $fieldSearching );
                        $query->orWhereRaw( "LOWER($fieldSearching$additionalString) LIKE ?", ["%$string%"] );
                    }
                }else{
                    foreach($allColumns as $column){
                        if((strpos($column, '.id') !== false)||(strpos($column, '_id') !== false) ){
                            continue;
                        }
                        $kolomFixed = $column.$additionalString;
                        if(strpos( strtolower($kolomFixed), ' as ' )!==false){
                            $kolomFixedArr = explode(' as ', strtolower($kolomFixed));
                            $kolomFixed = $kolomFixedArr[0];
                        }
                        $keyAliased = array_search( $column,$aliases ) ;
                        if( $keyAliased ){
                            $kolomFixed = $keyAliased;
                        }
                        $query->orWhereRaw("LOWER($kolomFixed) LIKE ?", ["%$string%"]);
                    }
                }
        });
    }

    /**
     *  @param object
     */
    public function scopeOrin( $query )
    {
        if( trim(explode(":", Api::req("orin"))[1]) == '' ) return;
        $table = $this->getTable();
        $columnIn = trim(explode(":", Api::req("orin"))[0]);
        if( !preg_match('/^[a-zA-Z0-9_.]+$/', $columnIn) ) return;
        $idsIn = array_map(fn($id) => trim($id, " '\""), explode(",", explode(":", Api::req("orin"))[1]));
        $query->orWhereRaw( str_replace("this.","$table.", $columnIn)." IN (".implode(',', array_fill(0, count($idsIn), '?')).")", $idsIn );
    }

        private function getDataType($col, $model = null){
            $columns = ($model ?? $this)->columnsFull;
            foreach($columns as $column){
                $column = explode(":", $column);
                if($column[0]==$col){
                    return $column[1];
                    break;
                }
            }
            return null;
        }
        

    /**
     *  @param object
     */
    public function scopeFilters( $query )
    {
        if( !app()->request->isMethod('GET') ) return;
        $filteredCols = (array)Api::req2('filter_%');
        if(!$filteredCols)  return;
        $aliases = [];
        if( method_exists( $this, 'aliases') ){
            $aliases = $this->aliases();
        }
        $additionalString = Api::getDriver()=="pgsql"?"::text":"";
        $defaultOperator = Api::getDriver()=="pgsql"?"~*":'LIKE';
        $operator = $filteredCols['filter_operator'] ?? $defaultOperator;
        // operator masuk raw SQL
        if( !in_array(strtolower(trim($operator)), ['like','ilike','not like','not ilike','~*','~','!~*','!~','=','!=','<>','>','>=','<','<='], true) ){
            $operator = $defaultOperator;
        }
        $query->where(function($q) use($filteredCols, $additionalString, $operator, $aliases){
            $table = $this->getTable();
            foreach( $filteredCols as $key => $val){
                if( $key == 'filter_operator' ) continue;

                $column = str_replace("filter_", "", $key);
                $keyAliased = array_search( $column,$aliases ) ;
                if( $keyAliased ){
                    $column = $keyAliased;
                }elseif( !preg_match('/^[a-zA-Z0-9_.]+$/', $column) ){
                    continue;
                }

                if( !Str::contains($column, '.') ){
                    $dataType = $this->getDataType($column);
                    $column = in_array($column, $this->columns)?"this.$column":$column;
                }else{
                    $colArr = explode(".", $column);
                    if($basic=Api::getBasic( $colArr[0])){
                        $dataType = $this->getDataType( $colArr[1], $basic );
                    }else{
                        $dataType = 'text';
                    }
                }

                $dataType = Str::lower($dataType);

                if( in_array($dataType, ['date']) ){
                    $column = Api::getDriver()=='mysql'?"DATE_FORMAT($column, '%d/%m/%Y')":"to_char($column, 'DD/MM/YYYY')";
                }elseif( in_array($dataType, ['datetime','timestamp']) ){
                    $column = Api::getDriver()=='mysql'?"DATE_FORMAT($column, '%d/%m/%Y %H:%i')":"to_char($column, 'DD/MM/YYYY HH24:MI')";
                }

                $column = str_replace("this.", "$table.", $column);
                $val = trim($val);
                if( strtolower($operator) == 'like' ){
                    $val = "%$val%";
                }
                $val = trim(strtolower($val));
                // escape kurung hanya utk regex/LIKE, operator pembanding pakai nilai apa adanya
                if( !in_array(trim($operator), ['=','!=','<>','>','>=','<','<='], true) ){
                    $val = str_replace( [ '\\','(',')' ],[ '\\\\','\(','\)' ], $val);
                }
                $q->whereRaw( "LOWER($column$additionalString) $operator (?)", [strtolower($val)] );
            }
        });
    }

    /**
     *  @param object
     */
    /**
     * if_{kolom}=<op> <nilai> (port dari ETL universal). Tanpa op = equal.
     * op: = != <> > >= < <= ~* | like/ilike/not like/not ilike (tanpa % => contains)
     *     start/not start (prefix) | in/not in (koma) | between a,b (a~b; d/m/Y dikonversi) | is null / is not null
     * in_{kolom}=a,b,c => whereIn.
     */
    public function scopeDirectFilters( $query )
    {
        if( !app()->request->isMethod('GET') ) return;
        $ifs = array_filter( (array)Api::req2('if_%'), fn($v) => trim((string)$v) !== '' );
        $ins = array_filter( (array)Api::req2('in_%'), fn($v) => trim((string)$v) !== '' );
        if( !$ifs && !$ins ) return;
        $table = $this->getTable();
        $isPg = Api::getDriver() == 'pgsql';
        $col = function( $key, $prefix ) use( $table ){
            $column = Str::replaceFirst( $prefix, '', $key );
            if( !Str::contains($column, '.') && in_array($column, $this->columns) ) $column = "this.$column";
            return str_replace( "this.", "$table.", $column );
        };

        $query->where(function($q) use($ifs, $ins, $col, $isPg){
            foreach( $ifs as $key => $val ){
                $column = $col( $key, 'if_' );
                $val = trim( $val );
                if( preg_match('/^is\s+(not\s+)?null$/i', $val, $m) ){
                    empty($m[1]) ? $q->whereNull($column) : $q->whereNotNull($column);
                    continue;
                }
                $op = '=';
                if( preg_match('/^(>=|<=|<>|!=|=|>|<|~\*)\s*(.*)$/s', $val, $m)
                    || preg_match('/^(not\s+ilike|not\s+like|ilike|like|not\s+start|start|not\s+in|in|between)\s+(.*)$/is', $val, $m) ){
                    $op = strtolower( preg_replace('/\s+/', ' ', $m[1]) );
                    $val = trim( $m[2] );
                }
                if( $val === '' ) continue;
                switch( $op ){
                    case 'start': case 'not start':
                        $val = "$val%";
                        $op = $op == 'start' ? 'ilike' : 'not ilike'; // case-insensitive spt ETL
                    case 'like': case 'not like': case 'ilike': case 'not ilike':
                        if( !Str::contains($val, '%') ) $val = "%$val%";
                        if( Str::contains($op, 'ilike') ){
                            $q->whereRaw( "LOWER($column".($isPg?'::text':'').") ".(Str::startsWith($op,'not')?'NOT ':'')."LIKE ?", [Str::lower($val)] );
                        }else{
                            $q->where( $column, $op, $val );
                        }
                        break;
                    case 'in': case 'not in':
                        $q->{ $op == 'in' ? 'whereIn' : 'whereNotIn' }( $column, explode(',', $val) );
                        break;
                    case 'between':
                        $arr = array_map( 'trim', explode( Str::contains($val, ',') ? ',' : '~', $val, 2 ) );
                        if( Str::contains($arr[0], '/') ){
                            $arr = array_map( fn($dt) => Carbon::createFromFormat(env("FORMAT_DATE_FRONTEND","d/m/Y"), $dt)->format('Y-m-d'), $arr );
                        }
                        $q->whereBetween( $column, $arr );
                        break;
                    default:
                        $q->where( $column, $op, $val );
                }
            }
            foreach( $ins as $key => $val ){
                $q->whereIn( $col( $key, 'in_' ), array_map('trim', explode(',', $val)) );
            }
        });
    }

    /**
     *  @param object
     */
    public function scopeNotin( $query )
    {
        if( trim(explode(":", Api::req("notin"))[1]) == '' ) return;
        $table = $this->getTable();
        $columnNotIn = explode(":", Api::req("notin"))[0];
        $idNotIn = explode(",", explode(":", Api::req("notin"))[1]);
        $query->whereNotIn(str_replace("this.","$table.", $columnNotIn), $idNotIn );
    }

    /**
     * for frontend usage, checking auth before request data
     */
    public function custom_authorize( $req ){
        return response()->json( [
            'success'=>true
        ],200);
    }

    public function getEncrypter(){
        // $keyPlain = env('APP_KEY');// another example to generate string: md5('12345678910');
        // $key = substr($keyPlain, 0, 32);
        // $encrypter = new \Illuminate\Encryption\Encrypter( $key, config('app.cipher' ) /**AES-256-CBC*/ );
        $encrypter = new Cryptor /**AES-256-CBC*/;
        return $encrypter;
    }

    public function encrypt( $plainText ){
        $encrypter = $this->getEncrypter();
        return $encrypter->encrypt( $plainText );
    }

    public function  decrypt( $encryptedText ){
        $encrypter = $this->getEncrypter();
        return $encrypter->decrypt( $encryptedText, true );
    }

    public function createValidator(){
        return [];
    }

    public function updateValidator(){
        return [];
    }

    // hook: ubah/tambah/hapus rules default (auto + createValidator) sebelum validasi create
    public function createRules(array $defaultRules): array
    {
        return $defaultRules;
    }

    // hook: sama seperti createRules, untuk update
    public function updateRules(array $defaultRules): array
    {
        return $defaultRules;
    }

    public function customFind($p){
        if( method_exists( $this, "queryCacheById") ){
            $self = $this;
            $cacheOpt = $this->queryCacheById( $p );
            $cacheKey = $cacheOpt[ 'key' ].$p->id;
            $cacheTime = $cacheOpt[ 'time' ];

            return Cache::remember( $cacheKey, $cacheTime, function()use( $self, $p ){
                return Api::getById($self, $p);
            } );
        }
        
        return Api::getById($this, $p);
    }

    public function customGet($p){
        if( method_exists( $this, "queryCache") ){
            $self = $this;
            $cacheOpt = $this->queryCache( $p );
            $cacheKey = $cacheOpt[ 'key' ];
            $cacheTime = $cacheOpt[ 'time' ];
            return Cache::remember( $cacheKey, $cacheTime, function()use( $self, $p ){
                return Api::getData($self, $p);
            } );
        }
        
        return Api::getData($this, $p);
    }

    /**
     * @override Laravel function
     */
    public function getCasts(){
        $custom = Api::getCustom( Api::getTableOnly( $this->getTable() ) );
        if(!$custom) return [];
        if(!$custom->useEncryption){
            $custom->casts[$custom->getKeyName()] = 'integer';
        }
        if( count($custom->fileColumns)>0 ){
            foreach($custom->fileColumns as $col){
                $custom->casts[$col] = Upload::class;
            }
        }
        foreach( $this->columnsFull as $col ){
            $colArr = explode(":", $col);
            $columnName = $colArr[0];
            $dataType = $colArr[1];

            if( app()->request->isMethod('GET') && !in_array( $columnName, array_keys($custom->casts) )){
                if( Str::contains($dataType,'boolean') ){
                    $custom->casts[ $columnName ] = 'boolean';
                }elseif( Str::contains( $dataType, 'int' ) ){
                    $custom->casts[ $columnName ] = 'integer';
                }elseif( Str::contains( $dataType, 'decimal' ) || Str::contains( $dataType, 'numeric' ) ){
                    $custom->casts[ $columnName ] = 'float';
                }elseif( Str::contains( $dataType, 'json' ) ){
                    $custom->casts[ $columnName ] = 'array';
                }
            }
        }
        $casts = $custom->casts;
        return array_merge($casts, Api::getCastsParam());
    }

    public function getIdAttribute($val){
        if(!$this->useEncryption){
            return (int)$val;
        }
        return $this->encrypt( $val );
    }

    function createRoleCheck()
    {
        return true;
    }

    function updateRoleCheck( $id )
    {
        return true;
    }

    function deleteRoleCheck( $id )
    {
        return true;
    }

    function readRoleCheck( $id )
    {
        return true;
    }

    function listRoleCheck()
    {
        return true;
    }

    function createBefore( $model, $arrayData, $metaData, $id=null )
    {
        $newArrayData  = array_merge( $arrayData,[] );
        return [
            "model"  => $model,
            "data"   => $newArrayData,
        ];
    }

    function createAfter( $model, $arrayData, $metaData, $id=null )
    {        
        //  code here
    }

    function updateBefore( $model, $arrayData, $metaData, $id=null )
    {
        $newArrayData  = array_merge( $arrayData,[] );
        return [
            "model"  => $model,
            "data"   => $newArrayData,
        ];
    }

    function updateAfter( $model, $arrayData, $metaData, $id=null )
    {
        //  code here
    }

    function deleteBefore( $model, $arrayData, $metaData, $id=null )
    {
        return [
            "model" => $model
        ];
    }

    function deleteAfter( $model, $arrayData, $metaData, $id=null )
    {
        //  code here
    }

    function getColumns()
    {
        return $this->columns;
    }

    public function custom_generate_row( $request ){
        return createModelRow($this);
    }
    
    /*
    function createAfterTransaction( $newdata, $olddata, $data, $meta )
    {
        
    }

    function updateAfterTransaction( $newdata, $olddata, $data, $meta )
    {

    }
    
    function transformRowData( array $row )
    {
        return array_merge( $row, [] );
    }

    function transformArrayData( array $arrayData  )
    {
        foreach( $arrayData as $idx => $singleData ){
            $arrayData[ $idx ]['newColumn'] = 'nice day!';
        }
        return $arrayData;
    }

    function queryCacheById( object $param )
    {
        return [
            'key'   => 'new-key',
            'time'  => 60*60
        ];
    }

    function queryCache( object $param )
    {
        return [
            'key'   => 'new-key',
            'time'  => 60*60
        ];
    }

    function custom_exportexcel( $request )
    {
        $query = \DB::table($this->getTable())->get();
        if( count($query)==0 ){
            return "data kosong";
        }else{
            return \Excel::download(new \ExportExcel($query), \Carbon::now()->format('d-m-Y')."_".$this->getTable().'.xlsx');    
        }
    }

    function custom_importexcel($request)
    {
        if(!$request->hasFile("file")){
            return response()->json("file harus ada",400);
        }
        return _uploadexcel($this, $request);
    }
*/

    protected static function booted()
    {
        foreach (['creating', 'created', 'saving', 'saved', 'updating', 'updated', 'deleting', 'deleted'] as $event) {
            static::$event(fn ($model) => static::callCustomHook($model, $event));
        }

        static::retrieved(function ($model) {
            $custom = static::callCustomHook($model, 'retrieved');
            if (!$custom?->useEncryption) return;
            foreach ($model->toArray() as $key => $val) {
                if ($val === null) continue; // encrypt() tidak terima null
                if (Str::endsWith($key, '_id')) {
                    $model[$key] = $model->encrypt($val);
                } else if (strpos($key, '.') > -1) {
                    $exp = explode('.', $key);
                    $last = $exp[count($exp) - 1];
                    if ((Str::endsWith($last, '_id') || $last === 'id') && is_numeric($val)) {
                        $model[$key] = $model->encrypt($val);
                    }
                }
            }
        });
    }

    // tabel tanpa CustomModel => getCustom() null, jangan sampai event model ikut error
    private static function callCustomHook($model, string $event): ?object
    {
        $custom = Api::getCustom(Api::getTableOnly($model->getTable()));
        $method = 'on' . ucfirst($event);
        if ($custom && method_exists($custom, $method)) $custom->$method($model);
        return $custom;
    }

    protected $allowedParams = [
        'order_by','order_type', 'order_by_raw',
        'search', 'searchfield', 'paginate',
        'page', 'join','group_by', 'simplest', 'single',
        'notin', 'api_version', 'transform',
        'filter_operator', 'filter', 'if', 'in', 'unjoin' // filter/if/in = prefix filter_/if_/in_ (katalog docs)
    ];

    // protected: CustomModel boleh redeclare protected/public tanpa fatal error visibility
    protected $allowedDangerousParams = [
        /*'where',*/ 'selectfield', // 'addselect', 'addjoin'
    ];
    
    public function allowedQueryParams(): array
    {
        return array_merge( (array)$this->allowedParams, (array)$this->allowedDangerousParams );
    }

    public function isParamAllowed( string $param )
    {
        return in_array( Str::lower($param), array_map( 'strtolower', $this->allowedQueryParams() ) );
    }
}
