# Respons API

[English](https://github.com/M-Husein/rest-api-laravel-2/wiki/API-Responses) · **Bahasa Indonesia**

> **Ruang lingkup — baca ini dulu.**
>
> - **§1 (kontrak respons) bersifat agnostik terhadap stack.** Envelope, kode
>   error, meta paginasi, dan aturan status code sengaja dirancang agar bisa
>   dipakai ulang oleh port di stack lain (Go + Gin, Bun + ElysiaJS, Rust +
>   Axum, …). Client Go atau Rust tidak seharusnya bisa menebak backend apa
>   yang melayaninya.
> - **§2–§5 spesifik Laravel/PHP.** Mendokumentasikan bug nyata yang ditemukan
>   di repo ini, perbaikannya, dan mekanisme Eloquent di baliknya
>   (`$appends`/accessor, `JsonResource`, penyempitan select, `$hidden`).
>   Stack lain membutuhkan *jaminan yang sama* tetapi dengan perkakas
>   masing-masing — lihat §6 untuk catatan porting per stack.

## 1. Kontrak respons (agnostik stack)

Respons sukses membawa `data`, plus `message` hanya bila ada yang berguna
untuk ditampilkan (mis. toast). Respons error membawa `error` dengan `code`
yang stabil dan machine-readable. Sukses vs. gagal juga terlihat dari status
HTTP — tanpa flag `success`.

| Aspek | Format |
|---|---|
| Single resource | `{ "data": {...} }`, opsional + `"message"` |
| List offset/page | `{ "data": [...], "meta": {"page","perPage","total","totalPages"}, "links": {"next","prev"} }` |
| List cursor/lazy | `{ "data": [...], "meta": {"nextCursor","hasMore","perPage"} }` |
| Error | `{ "error": {"code","message","details?"} }` + status non-2xx |
| Create | `201` · Delete/logout | `204 No Content` (body kosong) |

`details` adalah list `{field, message}` (error validasi diratakan dari
`field => [messages]` menjadi satu entri per pesan). Field resource/model
tetap **snake_case** (seperti di database); field hasil generate di
`meta`/`links` memakai **camelCase** (`perPage`, `totalPages`, `nextCursor`,
`hasMore`), konsisten dengan query param `?perPage=`.

`code` diturunkan dari status HTTP (`BAD_REQUEST`, `UNAUTHENTICATED`,
`FORBIDDEN`, `NOT_FOUND`, `CONFLICT`, `VALIDATION_ERROR`,
`TOO_MANY_REQUESTS`, `INTERNAL_SERVER_ERROR`); call site boleh memberi code
yang lebih spesifik (`INVALID_CREDENTIALS`, `DUPLICATE_PAGE_TRANSLATION`,
…). Client bercabang lewat `error.code`, menampilkan `error.message`, dan
menandai field form dari `error.details`. Download file berupa binary mentah
+ header, bukan envelope JSON; saat gagal tetap memakai bentuk JSON error.

### `requestId` (belum diimplementasikan)

Status: desain disetujui, belum diimplementasikan. `requestId` level atas
(sejajar `error`, camelCase) plus header `X-Request-Id` di semua response;
field body hanya pada error. Fungsi: menghubungkan laporan user dengan baris
log server yang tepat. Ditunda dulu: project belum punya layanan support atau
tool observability, sehingga log timestamp + user ID masih cukup. Desain
lengkap, tabel perbandingan, dan rekomendasi ada di
`docs/Changes_to_REST_API_Response.md` (bagian "Catatan: `requestId`").

Riwayat lengkap dan alasan keputusan ada di `docs/Changes_to_REST_API_Response.md`.

## 2. Studi kasus: `hasPassword` selalu `false` (temuan)

Tabel users (`/app/settings/users`) selalu menampilkan `hasPassword` kosong
untuk semua baris. Rantai akar masalah (sudah diverifikasi di kode):

1. `app/Models/User.php:120` meng-append `role` dan `hasPassword`; accessor
   (`User.php:156-158`) membaca `!empty($this->password)` — benar **hanya
   jika kolom `password` dimuat** (ia di-`$hidden` dari JSON, tetapi accessor
   tetap membutuhkannya di memori).
2. `UserController::index()` menyempitkan `SELECT` ke kolom display (tanpa
   `password`); `QueryBuilder::getSelectedColumns()` menyempitkannya lagi
   lewat param `?select=` dari frontend (`Page.tsx:49`).
3. Hasil: `$this->password` selalu `null` di baris list → `hasPassword`
   selalu `false`. Endpoint detail (`show()`, `/me`) memuat model penuh,
   sehingga tidak terdampak.

Pelajaran: **Resource/serializer saja tidak memperbaiki ini.** Field yang
membaca `$this->password` tetap rusak selama kolomnya tidak di-select.
Perbaikan harus memasangkan kontrol output (Resource) dengan jaminan query
(data pembentuknya selalu tersedia).

## 3. Pola global untuk computed field (solusi Laravel)

Setiap computed/custom field mendeklarasikan dependensinya di Resource
(`app/Http/Resources/Api/V1/BaseApiResource.php`):

| Deklarasi | Arti | Contoh |
|---|---|---|
| `requiredColumns()` | kolom real yang selalu di-select | `pending_email` |
| `requiredSelectSubs()` | `[alias => ekspresi SQL]` yang dihitung di level DB | `has_password => CASE WHEN password IS NOT NULL …` (disukai daripada me-load kolom sensitif — hash tidak pernah masuk memori PHP) |
| `requiredRelations()` | relasi yang selalu di-eager-load, dibaca via `whenLoaded()` (tanpa N+1) | `roles` |

Controller menerapkan kontrak dalam satu panggilan:

```php
QueryBuilder::for(User::query())
  ->search($same)->filter($same2)->sort($same2)
  ->select([...$same2, 'email_verified_at', 'pending_email'])
  ->withRequired(UserResource::class);
```

`?select=` dari frontend hanya boleh menyempitkan kolom *display*; kolom/
relasi required selalu digabung kembali — di **semua** execution path
(`get/first/paginate/simplePaginate/cursorPaginate`). Implementasi referensi:
`UserResource` + `UserController::index/show/store/update`;
`jsonPaginated()`/`jsonLazy()` menerima override `data:` berisi item hasil
`Resource::collection(...)->resolve($request)`, sedangkan `meta`/`links`
tetap dibangun dari paginator.

## 4. Checklist endpoint baru dengan custom field

1. Deklarasikan `requiredColumns()/requiredSelectSubs()/requiredRelations()`
   di `XResource extends BaseApiResource` yang baru.
2. Rangkai `->withRequired(XResource::class)` di controller.
3. Pisahkan output list yang ramping (`XListResource`) vs. detail yang
   lengkap; jangan mengandalkan `$appends` model untuk bentuk list.
4. Tiru `tests/Feature/UserComputedFieldTest.php` sebagai template: assert
   computed field di bawah `?select=` tersempit sekalipun, di semua mode
   (`table`/`lazy`/detail), dan assert kolom sensitif/alias tidak bocor.
5. Hitung di level DB bila memungkinkan; jangan `SELECT` hash/secret ke PHP
   hanya untuk menurunkan sebuah boolean.

## 5. Jebakan: kolisi nama mutator (spesifik Laravel)

Eloquent memetakan key `has_password` ke mutator
`getHasPasswordAttribute()` (dispatch StudlyCase) — yaitu accessor lama yang
membaca kolom `password` yang *tidak di-select*. Akibatnya
`$model->getAttribute('has_password')` diam-diam mengembalikan `false`
meskipun subselect SQL-nya benar (terverifikasi via query log). Di
`UserResource::resolveHasPassword()` nilai subselect karena itu dibaca dari
`$this->resource->getAttributes()` secara langsung, melewati dispatch
mutator, dengan fallback ke atribut `password` di path detail.

## 6. Catatan porting untuk stack lain

Pertahankan §1 identik byte-per-byte di semua port. Implementasikan ulang
§3–§4 dengan perkakas native; dua invarian yang wajib dijaga:

- **(a)** field selection dari client tidak boleh menghilangkan kolom backing
  yang dibutuhkan server; **(b)** kolom sensitif sumber tidak boleh masuk ke
  jalur respons.

| Stack | Pendekatan padanan | Yang perlu diwaspadai |
|---|---|---|
| Go + Gin (GORM / sqlc) | struct DTO eksplisit per endpoint (list vs. detail); hitung di SQL (`password IS NOT NULL AS has_password`) dan scan ke field `bool`; jangan pernah select hash | penyempitan `Select()` GORM + method yang menghitung dari field yang hilang menghasilkan zero value (`false`) — bug yang persis sama, minus magic; struct hasil `sqlc` membuat kolom ter-select terlihat di compile time |
| Bun + ElysiaJS (Drizzle / Prisma) | pisahan DTO-per-endpoint yang sama; hitung di query atau layer mapping dari kolom yang eksplisit di-select; kecualikan field sensitif di serializer (skema respons `t.Object` Elysia) | `select` Prisma membuat field tak-terpilih menjadi `undefined` (bukan `null`) — computed field yang dibangun di JS dari backing field yang hilang akan salah secara diam-diam; utamakan komputasi level SQL atau paksa include backing column di sisi server |
| Rust + Axum (SQLx / SeaORM) | DTO dengan `serde` (`skip` untuk field sensitif); query SQLx yang dicek compile-time adalah proteksi terkuat — kolom backing yang hilang menggagalkan build | partial select SeaORM (`select_only`) membuka lagi risikonya; pertahankan regression test select-tersempit walau compiler menangkap sebagian besar kasus |

Accessor lama (`User.php:156-158`) sengaja dipertahankan untuk path
non-Resource (`/me`, dsb.) yang memuat model penuh — port lain sebaiknya
melakukan hal yang sama: satu "detail loader" kanonis yang selalu mengambil
kolom backing, dipakai oleh semua path non-list.

## 7. Referensi

- `docs/Changes_to_REST_API_Response.md` — riwayat kontrak dan keputusan
- `app/Http/Resources/Api/V1/BaseApiResource.php`, `UserResource.php`
- `app/Support/QueryBuilder.php` (`selectSub/with/withRequired`)
- `tests/Feature/UserComputedFieldTest.php`, `ApiResponseContractTest.php`
