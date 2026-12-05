# Changelog

Semua perubahan penting pada package ini dicatat di file ini.

Format mengikuti [Keep a Changelog](https://keepachangelog.com/id/1.1.0/),
dan versioning mengikuti [Semantic Versioning](https://semver.org/lang/id/).

## [Unreleased]

### Removed
- Dukungan framework non-Laravel beserta handler, CORS middleware, `StorageLinkCommand`, test stub, `config/mail.php` dan helper deteksinya. Package kini khusus Laravel.
- Kode mati: `ApiNativeController`, `Interfaces/roles`, `Console/Migrations/MigrationCreator`, `superModel.stub`, `config/cors.php`.

### Added
- Auth driver switchable lewat `.env`: `API_AUTH_DRIVER=jwt|sanctum|passport`. Package tidak lagi
  wajib memakai JWT bawaan; `sanctum`/`passport` memakai guard, provider, dan model User aplikasi host.
  Config baru di `config/api.php`: `api.auth.driver`, `api.auth.guard`, `api.auth.override_config`,
  `api.auth.token_name` (env: `API_AUTH_DRIVER`, `API_AUTH_GUARD`, `API_AUTH_OVERRIDE_CONFIG`,
  `API_AUTH_TOKEN_NAME`).
- Helper driver-agnostic di `ApiFunc`: `authDriver()`, `authGuard()`, `guard()`,
  `overridesAuthConfig()`, `issueToken(array $credentials)`, `revokeToken()`, `tokenTtlMinutes()`.
  `issueToken()` lempar `RuntimeException` bila model User host belum memakai trait `HasApiTokens`
  saat driver `sanctum`/`passport`.
- `Http/Middleware/AuthenticateApi` — pengganti `SocialiteMiddleware`. Resolve user lewat guard aktif
  (guard membaca bearer token sendiri), 401 bila gagal, lalu `auth()->shouldUse()` agar `Auth::user()`
  di `ApiController`/`Logger`/`Cryptor` konsisten dengan guard package.
- `project:start --auth=jwt|sanctum|passport`; tanpa flag command bertanya interaktif dan memperingatkan
  bila `laravel/sanctum` atau `laravel/passport` belum terpasang.
- Key `API_AUTH_*` beserta komentarnya ikut ditulis `project:env`.
- `GET /{API_ROUTE_PREFIX}/_batch` (`BatchController`): beberapa GET dalam satu request,
  respons `{data:{key:...}, batch_log:{key:{success,code}}}`. Batas key via `API_BATCH_MAX` (default 10).
- `ModelTrait::$alwaysJoin` (default `false`) untuk default join list & detail. Kolom relasi di
  `selectfield`/`searchfield` otomatis mengaktifkan join yang dibutuhkan saja.
- `queries10rows` (preview 10 baris editor) bisa untuk tabel/view yang belum punya GeneratedModel:
  baca meta dari DB live (`schema.table` didukung, prioritas `search_path`), cache 10 menit,
  `?fresh=1` untuk paksa baca ulang, retry otomatis bila cache basi. `readAlter` juga tidak lagi
  error tanpa GeneratedModel. Cache meta di-invalidate saat create/delete table, migrate, delete all.
- MCP server editor `POST /laradev/mcp` (Streamable HTTP, stateless, tanpa dependency baru): auth Bearer
  token developer (`EDITOR_OWNERS`/`BACKENDERS`/`FRONTENDERS`), tool difilter per role. Membungkus fitur
  editor (migration, migrate, model, alter, test, run query, js/blade/core, truncate, delete all) plus
  `db_schema`, `db_query` (read-only), `code_search/definition/outline/read/list`, `log_errors`, dan
  `patch_urgent` (preview diff + confirm token, backup, `php -l`; `.env` ikut bisa di-patch tanpa diff di log),
  `docs_read`/`docs_write` untuk rules/keputusan project di `DOCS/*.md` (`EDITOR_MCP_DOCS`).
  Toggle `EDITOR_MCP` (default `true`).
- /docs/api: dukung `@response` (contoh JSON) dan anotasi via komentar `//` (`@no-rules`, `@no-response`,
  `@params`) di ActionDoc; body contoh kini bersarang dari rules `items.*.qty`.
- /docs/api: grup "Scopes" (GET list `?scopes=`) dengan param dari rules scope; tabel query params untuk
  endpoint controller via `@params`; entry "Batch GET" bila route `_batch` terdaftar.
- Hook `createRules(array $defaultRules)` / `updateRules(array $defaultRules)` di `ModelTrait`.
  Menerima rules default (auto validator + `createValidator()`/`updateValidator()`), boleh diubah,
  ditambah, atau dihapus. Default pass-through.

### Changed
- **BREAKING** List (`getData`) tidak lagi join parent secara default untuk model ber-`ModelTrait`
  (`alwaysJoin = false`). Kirim `join=true` atau set `$alwaysJoin = true` di CustomModel untuk perilaku lama.
- **BREAKING** Join di `getById` memakai alias seperti `getData` (dari nama kolom FK, mis. `customer.name`),
  parent dicari di CustomModel dulu lalu GeneratedModel. Percabangan `api_version` dihapus. `join` kini juga
  dibaca dari request.
- `queries10rows` mengembalikan 400/404 JSON bila tabel kosong/tidak ditemukan, dan isi sel di-escape HTML.
- /docs/api: route controller di-dedupe, key unik per method+path, closure/invokable dilewati; properti
  model dibaca via Reflection (aman untuk protected, tanpa `__get`). Katalog param `join` disesuaikan
  dengan `alwaysJoin`, `api_version` dihapus.
- **BREAKING** `laravel/socialite` dihapus dari dependency. `src/routesSocialite.php`,
  `Http/Middleware/SocialiteMiddleware.php`, registrasi `SocialiteServiceProvider`, alias `Socialite`,
  override `services.google`, serta env `GOOGLE_CLIENT_ID` / `GOOGLE_CLIENT_SECRET` dihapus.
- **BREAKING** Route group utama sekarang memakai `AuthenticateApi::class`, bukan `SocialiteMiddleware::class`.
- `overrideConfigs()` hanya menimpa `auth.guards`, `auth.providers`, dan `auth.defaults` bila
  `Api::overridesAuthConfig()` true (default: hanya driver `jwt`). Dengan sanctum/passport config auth
  aplikasi host dibiarkan utuh.
- `UserController@login` memakai `Api::issueToken()`, `@logout` memakai `Api::revokeToken()`,
  `expires_in_mins` memakai `Api::tokenTtlMinutes()` (sebelumnya hardcode `config('jwt.ttl')`).
  `@user`, `@changePassword`, `@unlockScreen` memakai `Api::guard()->user()`.
- `Tymon\JWTAuth\Providers\LaravelServiceProvider` hanya diregistrasi saat
  driver `jwt`. `laravel/sanctum` dan `laravel/passport` ditambahkan sebagai `suggest`.
- `project:start` tidak menimpa `API_AUTH_DRIVER` yang sudah ada di `.env` kecuali `--auth=` diberikan,
  dan `jwt:secret` hanya jalan saat driver `jwt` + `JWT_SECRET` kosong (sebelumnya dipanggil dua kali
  tanpa syarat).
- `project:start --migrate` kini minta konfirmasi karena `migrate:refresh` men-DROP tabel default.

### Fixed
- `doMigrate` dan `deleteAll` tidak lagi menghapus `database/migrations/*.*` (migration bawaan host ikut
  terhapus). Peninggalan Laravel lama sebelum ada `--path`; migrate sudah memakai `--path` per file.
- `config(['sanctum'=>[]])` sebelumnya dijalankan tanpa syarat saat driver jwt sehingga config sanctum
  aplikasi host (stateful domains, guard, expiration) dikosongkan diam-diam. Sekarang hanya jalan bila
  `Laravel\Sanctum\Sanctum` tidak ada.
- `UserController@register` memakai `unique:'.config('api.user_table')`, sebelumnya hardcode
  `unique:default_users` sehingga salah tabel saat `API_USER_TABLE` diubah.
- SQL injection di `search`, `searchfield`, `orin`, `filter_*`, dan `filter_operator`: nilai sekarang
  di-bind, nama kolom dibatasi `[a-z0-9_.]`, operator di-whitelist (selain itu jatuh ke default).
- `scopeFilters` pada kolom relasi (`parent.kolom`) membaca tipe data dari model yang salah dan
  menimpa `$model` sehingga filter berikutnya salah kolom.
- Event model (`creating`, `saved`, `retrieved`, dst.) error bila tabel tidak punya CustomModel;
  `useEncryption` tidak lagi crash pada kolom `_id` bernilai null.
- `getFullTables()` mendaftarkan FK dobel bila kolom punya FK fisik sekaligus comment `fk`/`src`,
  dan `createModels()` menulis `hasMany` dobel bila 2 FK dari child yang sama. Keduanya memicu
  `Cannot redeclare` di GeneratedModel.
- `AUTOCREATE_MIGRATION` memanggil `createModels()` (regenerate semua model) sekali per tabel;
  sekarang sekali saja dan `migrate:generate` dipanggil sekali untuk semua tabel.
- `databaseCheck` pgsql tanpa `database` error karena akses property ke array.
- `UserController@user` mengecek `API_RESPONSE_FINALIZER` tapi membaca `RESPONSE_FINALIZER`;
  sekarang konsisten `RESPONSE_FINALIZER`.
- Id hasil create dikembalikan sebagai int (pgsql PDO mengembalikan bigint sebagai string);
  id non-numerik (uuid) tidak diubah.

## [2.0.0] - 2025-11-05

Rilis kompatibilitas Laravel 11/12/13. Breaking: dukungan Laravel <= 10 dihentikan.

### Added
- `EditorFunc::schemaManager($connection = null)` — membangun Doctrine DBAL `SchemaManager`
  dari config koneksi Laravel, pengganti `Connection::getDoctrineSchemaManager()` yang dihapus
  di Laravel 11. Hasilnya di-cache per nama koneksi dan sudah meregistrasi mapping
  `enum` -> `string`.
- `EditorFunc::serverSchemaManager($connection = null)` — koneksi DBAL tanpa database terpilih,
  dipakai untuk `listDatabases()` / `createDatabase()` / `dropDatabase()`.
- `tests/schema_shim_check.php` — self-check assert-based untuk kedua helper di atas.
  Jalankan: `SHIM_DSN='pgsql;host;port;db;user;pass' php artisan tinker --execute="require 'vendor/starlight93/laravel-smart-api/tests/schema_shim_check.php';"`
- Batasan `php` dan `illuminate/support` eksplisit di `composer.json`.

### Changed
- **BREAKING** Minimum Laravel 11 (`illuminate/support ^11|^12|^13`), minimum PHP 8.2.
- `kitloong/laravel-migrations-generator` `^6.11` -> `^7.4` (v6 mentok di Laravel 10).
- `rap2hpoutre/laravel-log-viewer` `^2.3` -> `^3.1` (v2 mentok di Laravel 11).
- `staudenmeir/laravel-cte` `^1.7` -> `^1.13` (driver Laravel 12/13).
- `tymon/jwt-auth` `^2.0` -> `^2.2`.
- Seluruh pemanggilan `DB::getDoctrineSchemaManager()` di `EditorController` (14 titik) diganti
  `Ed::schemaManager()` / `Ed::serverSchemaManager()`.
- Pemanggilan `registerDoctrineTypeMapping('enum','string')` yang tersebar di controller dihapus;
  sekarang terpusat di `EditorFunc::schemaManager()`.
- Instalasi tidak lagi butuh registrasi provider manual — pakai Laravel package auto-discovery
  (`extra.laravel.providers`). Instruksi `config/app.php` di README dihapus untuk Laravel 11+.

### Fixed
- `EditorServiceProvider::overrideConfigs()` membaca `config("colrs.paths")` (salah ketik) sehingga
  `cors.paths` bawaan aplikasi tertimpa jadi `["*/*"]` saja. Sekarang membaca `cors.paths` yang benar,
  menambahkan `*/*`, dan mende-duplikasi hasilnya.

### Notes
- `doctrine/dbal ^3.6` masih dibutuhkan karena introspeksi schema editor memakai object model
  Doctrine (`Table`, `Column`, `Index`, `ForeignKeyConstraint`). Untuk melepasnya, port
  `EditorController::getFullTables()` ke `Schema::getTables()/getColumns()/getIndexes()/getForeignKeys()`
  bawaan Laravel 11+.
- `laravel/socialite` menarik `league/oauth1-client` yang membatasi `guzzlehttp/guzzle` ke `^7`,
  jadi aplikasi host akan memakai Guzzle 7 walau Laravel 13 mengizinkan Guzzle 8.

## [1.x] - sebelum 2025-11

Riwayat sebelum penomoran versi; lihat `git log`. Ringkas:
- Editor online (Monaco) + generator REST API untuk Laravel.
- Generator model, migration, test; backup; scheduler dari tabel `default_schedules`.
- Auth JWT (`tymon/jwt-auth`) + Socialite, log viewer, API docs di `/docs`.

[Unreleased]: https://github.com/starlight93/laravel-smart-api/compare/v2.0.0...HEAD
[2.0.0]: https://github.com/starlight93/laravel-smart-api/releases/tag/v2.0.0
