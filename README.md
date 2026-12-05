# Laravel Online Editor & Rest API Generator
## Online Editor
Fitur editing project laravel secara online dengan protocol HTTP(s) dengan editor online: https://ngopi.netlify.app


## Background
Editor online untuk development sangat bermanfaat untuk mengurangi kelambatan development, publikasi aplikasi, bahkan bisa langsung dilakukan di server staging hingga umur laptop developer bisa lebih lama karena tak pernah menjalankan versi localhost.

Berbagai macam editor online yang pernah kita temui:
1. Online Gitlab/Github Editor yang dapat dimanfaatkan hingga melakukan committing tanpa harus melakukan push dari local. Server git sudah memfasilitasi hal ini dengan keterbatasan editornya (rata-rata menggunakan library [Monaco Editor](https://microsoft.github.io/monaco-editor/) yakni pendukung utama core dari VSCode)
2. Ekstensi-ekstensi pada editor misal VSCode, Atom, Sublime, atau yang lain berbasis FTP. Developer dapat melakukan editing project dengan editor andalannya secara online dengan protokol FTP. Namun sayangnya tracking dari perubahan file adalah issue besar, belum lagi jika banyak developer yang mengotak-atik file yang sama. Refresh dari list file pun tidak realtime.
3. Ekstensi lain dengan protokol berbeda yakni SSH. Developer dapat langsung mengotak-atik file di server dengan protocol secure ini dengan sesuka hati sebagaimana melakukan editting di local. Ini cara sebagaimana sultan merasa menjadi pemilik folder project pada si server. Namun jika kita memberikan akses SSH hanya untuk _edit online_ ke developer yang tidak seharusnya mendapat hak tinggi ke server, rasanya cukup mengerikan.

Ketiganya sangat bermanfaat terutama jika project dikerjakan tidak secara keroyokan alias single fighter. Sedangkan cara normal yakni localhost dan git dipadu dengan CI/CD untuk deployment ke server sebenarnya sudah powerful dan ideal. Namun untuk bebarapa kasus khusus, CI/CD memerlukan cost besar entah di biaya service maupun kesukarelaan untuk menukar security key agar dapat masuk ke server tujuan. Selain itu, pengumpulan garapan dari banyak developer yang sekiranya sudah mumpuni (tanpa perlu banyak direview kodingnya) menjadi sangat lambat. Sehingga dari development ke publikasi hingga review para tester di sisi aplikasi penuh menjadi lambat.

Pada akhirnya package ini menjadi solusi lain bagi kita untuk mengotak atik project dengan mudah dan cepat, aman (karena protocol HTTP(s) seperti web pada umumnya), realtime, dan pastinya membatasi gerak-gerik tidak penting dari developer. Apa maksudnya membatasi gerak gerik? Editor online ini memiliki pattern yang mudah dipahami dengan mengarahkan developer ke pattern kerja yang khusus (tidak dapat secara bebas create file).


## Online Editor API
Fitur:

- [x] Editor online dibuat menggunakan [Monaco Editor](https://microsoft.github.io/monaco-editor/) (core dari vscode) yang dicustomisasi agar ringan dan semakin meningkatkan produktivitas
- [x] Menuntun pattern memulai project dengan membatasi developer untuk membuat file sesuai role
- [x] Membuat, edit, dan eksekusi migration file (up - down) tanpa command line
- [x] Membuat, edit, dan eksekusi alter file (up - down) tanpa command line
- [x] Auto create template model yang relevan dengan migration dan bisa diedit sesuai kebutuhan seperti role, events CRUD, format response.
- [x] Visualisasi view data 10 rows terakhir
- [x] Visualisasi view data sesuai query statement di dalam editor (run)
- [x] Run Query (default rollback) atau commit untuk create, update, delete via editor
- [x] Data Editor (CRUD + commit) dengan mini DB Client di dalam editor
- [x] Membuat, edit, dan eksekusi hingga preview result Testing file
- [x] Membuat, edit, dan publish blade file dan javascript file dengan
- [x] Fitur truncate table
- [x] Membuat, edit, dan autoload class untuk keperluan selain CRUD, misal logic kompleks yang disendirikan di suatu class di dalam folder app/Cores
- [x] Fitur backup file yang editable (non-generated files) dan database
- [x] Fitur restore backup file hingga database
- [x] Fitur sinkronisasi antar project dengan 1 sumber (replicate project)
- [x] Visualisasi tracking file changes (mini diff file seperti git)
- [x] Fitur uploader data copy paste dari excel dan query-able sebelum diupload
- [x] Aman dan dapat dimatikan fitur editor ini jika project sudah running tanpa perlu editing lagi
- [x] MCP server (`/laradev/mcp`) untuk otomatisasi editor oleh AI agent, lihat [MCP Editor](#mcp-editor)

### MCP Editor
Tiap project yang memasang package ini otomatis punya endpoint MCP (Streamable HTTP, stateless):
`POST {APP_URL}/laradev/mcp`. Auth cukup token developer dari `EDITOR_OWNERS` / `EDITOR_BACKENDERS` /
`EDITOR_FRONTENDERS` (tanpa `EDITOR_PASSWORD`); tool yang muncul mengikuti role token.

```bash
claude mcp add --transport http nama-project https://nama-project.test/laradev/mcp \
  --header "Authorization: Bearer <developer-token>"
```
atau `.mcp.json` di repo project:
```json
{ "mcpServers": { "nama-project": {
    "type": "http", "url": "https://nama-project.test/laradev/mcp",
    "headers": { "Authorization": "Bearer ${LARADEV_TOKEN}" } } } }
```

| Grup | Tool | Role |
|---|---|---|
| Overview | `project_overview` | semua |
| Migration | `migration_read/write/create`, `migrate` (up/down/alter) | backend, owner |
| Model | `model_generate`, `model_read`, `model_write` (lint `php -l`) | backend, owner |
| Alter & test | `alter_read/write`, `test_read/write/run` | backend, owner |
| Data | `data_preview`, `run_query` (rollback kecuali `commit`) | backend, owner |
| Destruktif | `truncate`, `delete_all` (wajib `confirm` = nama tabel) | owner |
| File editor | `file_read/write/create/delete` (js, blade; core khusus owner) | frontend, owner |
| DB | `db_schema` (semua), `db_query` read-only (backend, owner) | |
| Source | `code_search`, `code_definition`, `code_outline`, `code_read`, `code_list` (frontend hanya `resources/`, `public/`) | semua |
| Log | `log_errors` (storage/logs, filter level/grep) | backend, owner |
| Catatan | `docs_read`, `docs_write`: rules/keputusan project di `DOCS/*.md` (`EDITOR_MCP_DOCS`); daftar file ikut di instructions MCP | semua |
| Darurat | `patch_urgent`: preview diff + `confirm_token`, ditulis hanya setelah user setuju; backup ke `storage/app/laradev-patches`, PHP dicek `php -l` | backend, owner |

Catatan keamanan:
- `.env*` bisa dibaca/di-grep/di-patch (backend, owner); patch `.env` tidak menyimpan diff/isi lama ke log aktivitas. `.git`, `*.key`/`*.pem`, `auth.json` tetap diblok.
- `migrate` up/down pada tabel berisi data wajib `confirm`.
- Token default `dev-owner` ditolak saat `APP_ENV=production`.
- 20x gagal auth per IP = blok 5 menit.
- Matikan dengan `EDITOR_MCP=false`.

## Kompatibilitas

| Package | Laravel | PHP |
| --- | --- | --- |
| `^2.0` | 11.x, 12.x, 13.x | >= 8.2 |
| `^1.0` | <= 10.x | >= 7.4 |

Mulai `2.0` package memakai `EditorFunc::schemaManager()` sebagai pengganti
`DB::getDoctrineSchemaManager()` yang dihapus Laravel 11. Lihat [CHANGELOG.md](CHANGELOG.md).

## Instalasi:
 - Create laravel project baru seperti di  [Tutorial Official](https://laravel.com/docs/master/installation#your-first-laravel-project)
 - Masuk ke root project yang baru dibuat
 - Install package dengan composer:
 ```sh
    composer require starlight93/laravel-smart-api
```
 - Provider terdaftar otomatis lewat package auto-discovery (`extra.laravel.providers`).
   Tidak perlu edit `config/app.php` maupun `bootstrap/providers.php`.
   Kalau auto-discovery dimatikan (`extra.laravel.dont-discover`), daftarkan manual di `bootstrap/providers.php`:
```php
   return [
       App\Providers\AppServiceProvider::class,
       Starlight93\LaravelSmartApi\ApiServiceProvider::class,
   ];
```

 - Generate secret JWT (hanya bila `API_AUTH_DRIVER=jwt`, yaitu default):
```sh
   php artisan vendor:publish --provider="Tymon\JWTAuth\Providers\LaravelServiceProvider"
   php artisan jwt:secret
```

## Auth Driver: JWT bawaan atau ikut aplikasi host

Endpoint package diproteksi satu middleware saja:
[`AuthenticateApi`](src/Http/Middleware/AuthenticateApi.php) — driver-agnostic, setara
`auth:<guard>` bawaan Laravel plus `auth()->shouldUse()` agar `Auth::user()` di
`ApiController`/`Logger`/`Cryptor` menunjuk user yang sama.

| `API_AUTH_DRIVER` | Guard dipakai | Token diterbitkan | Config `auth` host |
| --- | --- | --- | --- |
| `jwt` (default) | `api` (driver jwt, model User package) | `JWTGuard::attempt()` | ditimpa package |
| `sanctum` | `sanctum` (guard aplikasi) | `$user->createToken()->plainTextToken` | dibiarkan utuh |
| `passport` | `api` (guard aplikasi, driver passport) | `$user->createToken()->accessToken` | dibiarkan utuh |

```env
# jwt | sanctum | passport
API_AUTH_DRIVER=jwt
# kosong = auto (jwt/passport -> api, sanctum -> sanctum)
API_AUTH_GUARD=
# kosong = override auth config hanya saat driver jwt
API_AUTH_OVERRIDE_CONFIG=
API_AUTH_TOKEN_NAME=api
```

Logika driver ada di [`ApiFunc`](src/Helpers/ApiFunc.php): `authDriver()`, `authGuard()`,
`guard()`, `issueToken()`, `revokeToken()`, `tokenTtlMinutes()`. `UserController@login` /
`@logout` memakai helper itu, jadi endpoint tidak berubah antar driver.

### Pindah ke Sanctum (auth bawaan aplikasi)
```sh
php artisan install:api      # pasang laravel/sanctum + routes/api.php + migration
php artisan migrate          # tabel personal_access_tokens
```
```php
// app/Models/User.php
use Laravel\Sanctum\HasApiTokens;
class User extends Authenticatable
{
    use HasFactory, Notifiable, HasApiTokens;   // wajib, kalau tidak issueToken() lempar RuntimeException
```
```env
API_AUTH_DRIVER=sanctum
API_USER_TABLE=users          # samakan tabel model package dengan provider auth aplikasi
```
Model yang dipakai adalah `config('auth.providers.users.model')` milik aplikasi. Kalau ingin
guard sanctum tetap membaca tabel package, set `AUTH_MODEL=Starlight93\LaravelSmartApi\Models\User`
alih-alih mengubah `API_USER_TABLE`.

Guard `sanctum` tidak perlu ditulis di `config/auth.php` — `SanctumServiceProvider::register()`
sudah menyuntik `auth.guards.sanctum` (provider `null` → fallback `auth.defaults.provider`).

### Pindah ke Passport
```sh
composer require laravel/passport
php artisan migrate && php artisan passport:keys
```
```php
// config/auth.php — untuk passport WAJIB ditulis manual
'api' => ['driver' => 'passport', 'provider' => 'users'],
```
```env
API_AUTH_DRIVER=passport
```

### Berbarengan dengan `php artisan install:api`
`install:api` mendaftarkan `routes/api.php` dengan prefix `api`, sementara package memakai
`api/{modelname}` (wildcard). Route aplikasi terdaftar lebih dulu, jadi mis. `GET /api/user`
akan menutupi model bernama `user`. Solusi: kosongkan `routes/api.php`, atau set
`API_ROUTE_PREFIX=data`.

### Join relasi (`alwaysJoin`)
Default list (`GET /api/{model}`) dan detail (`GET /api/{model}/{id}`) **tidak** join parent.
- `?join=true` → join semua parent (perilaku lama).
- `?selectfield=this.no,customer.name` / `?searchfield=customer.name` → otomatis join, hanya parent yang disebut.
- Join selalu aktif per model: `public $alwaysJoin = true;` di CustomModel.

Alias join di detail kini sama dengan list (dari nama kolom FK, mis. `customer_id` → `customer.name`);
parameter `api_version` tidak lagi berpengaruh.

### Batch GET
```
GET /api/_batch?products[paginate]=5&customers=&orders/1=
→ {"data":{"products":...,"customers":...,"orders/1":...},"batch_log":{"products":{"success":true,"code":200},...}}
```
Tiap key = sub-request `GET /api/{key}` dengan header (Authorization) yang sama; nilai array = query string-nya.
Item gagal tidak menggagalkan batch. Maksimal `API_BATCH_MAX` key.

### Yang di-override package ini pada aplikasi host
Provider menimpa beberapa config runtime. Ketahui sebelum integrasi ke project yang sudah jalan:

| Config | Nilai yang dipaksa |
| --- | --- |
| `auth.defaults` | guard `api` (driver `jwt`) — **hanya saat `API_AUTH_OVERRIDE_CONFIG` aktif** |
| `auth.providers.users.model` | `Starlight93\LaravelSmartApi\Models\User` (tabel dari `API_USER_TABLE`) — idem |
| `auth.guards` | hanya `api` dan `web` (session) — idem |
| `logging.channels.stack` | channel stack milik package |
| `cors.paths` | `cors.paths` aplikasi + `*/*` |
| `migrations-generator.*` | target path `database/migrations/projects` + pola nama `0_0_0_0_[name].php` |

Default `API_AUTH_OVERRIDE_CONFIG` kosong = override **hanya** saat driver `jwt`. Dengan
`sanctum`/`passport` seluruh `auth.*` aplikasi dibiarkan apa adanya. Untuk memaksa perilaku
lain isi `true`/`false` secara eksplisit.

Catatan: sejak versi ini package **tidak lagi** membawa `laravel/socialite`; `services.google`,
rute `/login/{driver}`, dan `SocialiteMiddleware` sudah dihapus.

## Start Project:
 - Matikan tracking file permission di git ROOT Project (jika project anda sudah di `git init` sebelumnya)
 ```sh
    git config core.fileMode false
 ```
 - Buka console command line posisi di ROOT Project, dan lakukan step berikut:
 ```sh
    php artisan project:start
 ```
   Command akan bertanya: *"Pakai auth bawaan aplikasi (sanctum/passport)? Jawab no untuk JWT
   bawaan package."* Lewati pertanyaan dengan flag: `php artisan project:start --auth=sanctum`.

#### `project:start` aman dijalankan berkali-kali
| Langkah | Efek pada run ulang |
| --- | --- |
| chmod/mkdir direktori editable | chmod 777 ulang, isi tidak disentuh |
| `project:model` | regenerate `GeneratedModels/` dari skema DB (`app/Models/CustomModels` tidak ditimpa) |
| `project:env` | append-only, key yang sudah ada di `.env` dilewati (nilainya tidak diubah) |
| `API_AUTH_DRIVER` | ditulis **hanya** bila `--auth=` diberikan atau key belum ada di `.env` |
| `jwt:secret` | hanya saat driver `jwt` dan `JWT_SECRET` masih kosong |
| `storage:link` | dilewati bila symlink sudah ada |
| `--migrate` | **destruktif**: `migrate:refresh` DROP + buat ulang tabel default. Minta konfirmasi; `--no-interaction` = dilewati |

Tanpa flag apa pun, command hanya melakukan chmod + generate model + append env. Tidak ada
tabel maupun nilai `.env` yang berubah.

 ## Environment Variable
 Lihat vendor/starlight93/config/ untuk lebih lengkapnya. Variable di bawah dapat dipasang di .env folder project

### Basic Env Key
| Key | Description | Default |
| --- | --- | --- |
| EDITOR_PASSWORD | Password untuk diisikan di header request dengan key header: laradev, cek [Middleware](src/Http/Middleware/EditorMiddleware.php?plain=1#L16) | 12345 |
| EDITOR_FRONTENDERS | List user untuk developer frontend yang akan hanya mendapat akses blade dan js di editor online, misal: 001-dev-fe,002-dev-fe,dst cek [Middleware](src/Http/Middleware/EditorMiddleware.php?plain=1#L19) | - |
| EDITOR_BACKENDERS | List user untuk developer backend yang akan hanya mendapat akses migration,model,dan bebarapa hal terkait Backend saja di editor online cek [Middleware](src/Http/Middleware/EditorMiddleware.php?plain=1#L20)| - |
| EDITOR_OWNERS | List user untuk root dveloper yang akan dapat melihat semua fitur [Middleware](src/Http/Middleware/EditorMiddleware.php?plain=1#L21)| dev-owner |
| EDITOR_MCP | Aktifkan endpoint MCP `/laradev/mcp` (auth token developer), lihat [MCP Editor](#mcp-editor) | true |
| EDITOR_MCP_DOCS | Folder catatan/rules project untuk tool `docs_read`/`docs_write` | DOCS |
| LOG_SENDER | Untuk logging websocket [Usage](src/Helpers/EditorFunc.php?plain=1#207)| - |
| LOG_PATH | Untuk path channel logging websocket [Usage](src/Helpers/EditorFunc.php?plain=1#205)| - |
| CLIENT_CHANNEL | Untuk trigger send websocket ke listener lain seperti frontend misalnya [Usage](src/Helpers/EditorFunc.php?plain=1#205)| - |
| API_ROUTE_PREFIX | Prefix Endpoint route untuk restful API [Usage](config/api.php?plain=1#6)| api |
| API_USER_TABLE | Default User's table name [Usage](config/api.php?plain=1#4)| users |
| API_PROVIDER | FQCN ServiceProvider aplikasi yang ikut diregistrasi setelah provider package (extension hook, bukan "user provider" `config/auth.php`), contoh `App\Providers\SmartApiProvider` [Usage](config/api.php?plain=1#7)| - |
| API_AUTH_DRIVER | Driver token endpoint package: `jwt` \| `sanctum` \| `passport` [Usage](config/api.php?plain=1#L18)| jwt |
| API_AUTH_GUARD | Guard untuk resolve user. Kosong = auto (jwt/passport → `api`, sanctum → `sanctum`) | - |
| API_AUTH_OVERRIDE_CONFIG | Timpa `auth.*` aplikasi dengan milik package. Kosong = hanya saat driver `jwt` | - |
| API_AUTH_TOKEN_NAME | Nama token yang dibuat saat login (sanctum/passport) | api |
| API_BATCH_MAX | Maksimal key (sub-request) per `GET /{API_ROUTE_PREFIX}/_batch` [Usage](config/api.php?plain=1#L8)| 10 |

 - Setelah melakukan pengaturan di .env file, usahakan setting database connection telah benar, maka aplikasi akan mampu melakukan create models (di /app/Models/CustomModels) secara otomatis sesuai isi table di database (reverse engineering). Lakukan command CLI berikut:
 ```sh
    php artisan project:model
 ```

## Rest API Generator
Dengan membuat file migration, atau struktur DB yang ada maka akan mendapatkan fitur lengkap berikut:

- [x] Create Read Update Delete (CRUD) Rest API single, detail, maupun sub details tanpa batasan child
- [x] Auto Join Relationship dengan `src` dan `fk` column fake-relation (comment table)
- [x] Fitur search, pagination, filter, ordering, dan standard reading API
- [x] Auto validation sesuai tipe dan length data di kolom database
- [x] Auto create Generated Models File sesuai DB (reverse Engineering)
- [x] Auto create default Custom Models File (editable) sesuai DB (reverse Engineering)
- [x] Auto create Visualisasi Database + Relasi sesuai DB (reverse Engineering)
- [x] Auto create mini API Documentation + Relasi sesuai DB (reverse Engineering)
- [x] Error logging ke tabel dan notifikasi
- [x] Dapat berjalan dengan pattern/koding di dalam project yang lain (tanpa generator)
- [x] Zero Config Auth: JWT bawaan, atau ikut Sanctum/Passport aplikasi via `API_AUTH_DRIVER`
- [x] Zero Controller
- [x] Zero Config routing
- [x] Zero Config Schedulers
- [ ] Multi .env file sesuai sub domain atau port

## Kontributor

| Nama | Peran |
| --- | --- |
| [@starlight93](https://github.com/starlight93) | Author |
