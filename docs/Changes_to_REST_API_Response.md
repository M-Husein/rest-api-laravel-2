# Changes to REST API Response

## Sukses, single resource

200 OK (atau 201 Created):
```json
{
  "data": {
    "id": "1",
    "name": "Muhamad Husein",
    "age": 40
  }
}
```

Dengan `message`:
```json
{
  "data": {
    "id": "1",
    "name": "Muhamad Husein",
    "age": 37
  },
  "message": "Data berhasil diubah."
}
```

Field message hanya disertakan kalau memang ada isinya yang berguna (misalnya untuk toast), dan itu opsional.

## Sukses, list dengan pagination

Offset/page-based (cocok untuk tabel admin dengan nomor halaman):
```json
{
  "data": [
    { "id": "1", "name": "Muhamad Husein", "age": 40 },
    { "id": "2", "name": "Budi", "age": 35 }
  ],
  "meta": {
    "page": 1,
    "perPage": 20,
    "total": 134,
    "totalPages": 7
  },
  "links": {
    "next": "/users?page=2",
    "prev": null
  }
}
```

> **Keputusan implementasi:** field data resource tetap snake_case sesuai kolom database, sedangkan field hasil generate backend di `meta`/`links` memakai **camelCase** (`perPage`, `totalPages`, `nextCursor`, `hasMore`). Ini konsisten dengan query param yang sudah ada (`?perPage=`) dan frontend, sehingga tidak perlu mengubah keduanya.


Cursor-based (cocok untuk infinite scroll/lazy loading):
```json
{
  "data": [ ... ],
  "meta": {
    "nextCursor": "eyJpZCI6MjB9",
    "hasMore": true,
    "perPage": 20
  }
}
```

Kenapa cursor untuk infinite scroll:

- Tidak butuh `total` (menghitung `COUNT(*)` mahal di tabel besar).
- Tidak ada masalah data duplikat atau terlewat saat ada data baru masuk di tengah scroll, yang sering terjadi pada offset.
- Performa query stabil karena memakai `WHERE id > cursor`, bukan `OFFSET` besar.

## Error (struktur terpisah, status code non-2xx)

422 Unprocessable Entity:
```json
{
  "error": {
    "code": "VALIDATION_ERROR",
    "message": "Data yang dikirim tidak valid.",
    "details": [
      { "field": "age", "message": "Umur harus berupa angka." },
      { "field": "name", "message": "Nama wajib diisi." }
    ]
  }
}
```

Alasan ubah:
- Sukses dan gagal dibedakan lewat key, bukan hanya status code. Client bisa mengecek `body.error` dan `body.data` secara eksplisit.
- Aman untuk dikembangkan. Anda bisa menambah `requestId` di level atas tanpa mencampurnya dengan detail error:
```json
{
  "error": {
    "code": "VALIDATION_ERROR",
    "message": "Data yang dikirim tidak valid.",
    "details": [
      { "field": "age", "message": "Umur harus berupa angka." }
    ]
  },
  "requestId": "req_8f3a..."
}
```
- Tipe di TypeScript rapi:
```ts
type ApiResponse<T> =
  | { data: T; meta?: Meta; message?: string }
  | { error: { code: string; message: string; details?: FieldError[] } };
```
- Pola ini sudah dipakai luas (Stripe, Google APIs, dan lainnya), jadi developer lain langsung paham.

Poin penting:
- `code` berupa string stabil dan machine-readable untuk logika client (`if (error.code === 'VALIDATION_ERROR')`).
- `message` teks untuk manusia, boleh berubah atau di-i18n, dan hanya untuk ditampilkan.
- `details` error per field, supaya form di frontend bisa menandai input yang salah.
- Alternatif standar: **RFC 9457** (Problem Details) dengan `type`, `title`, `status`, `detail`, `instance`. Cocok kalau API akan dipublikasikan atau dikonsumsi banyak pihak.
- Konsisten di semua endpoint dan selalu pakai status code non-2xx untuk error.

## Pemakaian status code

| Situasi | Status |
|---|---|
| Berhasil ambil/ubah | 200 |
| Berhasil membuat | 201 |
| Berhasil, tanpa body (delete) | 204 |
| Request salah format | 400 |
| Belum login / token invalid | 401 |
| Tidak punya izin | 403 |
| Tidak ditemukan | 404 |
| Validasi gagal | 422 |
| Terlalu banyak request | 429 |
| Error server | 500 |

Dengan ini, client cukup memakai `response.ok` atau mekanisme error bawaan library HTTP, tanpa flag `success`.

## Response download file

Jangan pakai envelope JSON untuk file. Kirim file sebagai body mentah (binary stream) dengan header HTTP yang tepat. Envelope `data/meta` hanya untuk response JSON.

Kalau file dibungkus JSON (misalnya base64 di dalam data), ukuran naik sekitar 33%, memori boros, dan browser tidak bisa menampilkan progress download native.

### Response sukses

Status `200 OK` (atau `206 Partial Content` untuk resume/range), dengan header:
```http
HTTP/1.1 200 OK
Content-Type: application/pdf
Content-Disposition: attachment; filename="invoice-001.pdf"; filename*=UTF-8''invoice-001.pdf
Content-Length: 48213
Cache-Control: private, no-store
X-Content-Type-Options: nosniff
```

Body-nya adalah byte file itu sendiri.

| Header | Fungsi |
|---|---|
| `Content-Type` | Tipe file (`application/pdf`, `text/csv`, `application/vnd.openxmlformats-officedocument.spreadsheetml.sheet`, dll.). Kalau tidak tahu: `application/octet-stream`. |
| `Content-Disposition` | `attachment` memaksa download, `inline` menampilkan di browser (cocok untuk preview PDF/gambar). Sertakan `filename*` untuk nama file dengan karakter non-ASCII. |
| `Content-Length` | Ukuran file, supaya client bisa menampilkan progress. Tidak ada kalau memakai chunked streaming. |
| `Cache-Control` | `private, no-store` untuk file sensitif. File publik/statis boleh di-cache. |
| `X-Content-Type-Options: nosniff` | Mencegah browser menebak tipe file (celah keamanan). |
| `Accept-Ranges: bytes` | Menandakan server mendukung resume dan range request (video, file besar). |

## Response error: tetap JSON

Kalau gagal, **kembalikan JSON error seperti biasa** dengan status non-2xx, bukan file kosong atau file berisi pesan error:

```http
HTTP/1.1 404 Not Found
Content-Type: application/json

{
  "error": {
    "code": "FILE_NOT_FOUND",
    "message": "File tidak ditemukan."
  }
}
```

Ini sebabnya `Content-Type` penting: client mengecek status code dulu. Kalau 2xx, perlakukan sebagai file. Kalau tidak, parse sebagai JSON error.

Status code yang relevan:

| Situasi | Status |
|---|---|
| File tidak ada | 404 |
| Belum login | 401 |
| Tidak punya izin | 403 |
| File sedang diproses/belum siap | 202 (lihat pola async di bawah) atau 409 |
| Range tidak valid | 416 |

---

## Handling di client

Pada fetch/Axios, **error JSON bisa tertelan** kalau Anda meminta `responseType: 'blob'`: body error akan menjadi Blob, bukan object. Solusinya, parse blob-nya dulu:

```ts
try {
  const res = await axios.get('/api/invoices/1/download', {
    responseType: 'blob',
  });
  const filename = parseFilename(res.headers['content-disposition']);
  const url = URL.createObjectURL(res.data);
  const a = document.createElement('a');
  a.href = url;
  a.download = filename ?? 'download';
  a.click();
  URL.revokeObjectURL(url);
} catch (err) {
  if (err.response?.data instanceof Blob) {
    const text = await err.response.data.text();
    const body = JSON.parse(text); // { error: { code, message } }
    // tampilkan body.error.message
  }
}
```

## Pola yang lebih baik untuk file besar atau butuh auth: signed URL

Mengalirkan file lewat API server memakan resource (PHP-FPM worker tertahan selama download). Alternatifnya, API **mengembalikan JSON berisi URL download sementara**, lalu client mengunduh langsung dari storage/CDN:

```http
GET /api/invoices/1/download-link
```

```json
{
  "data": {
    "url": "https://storage.example.com/invoices/1.pdf?signature=...&expires=1733400000",
    "expires_at": "2026-12-05T10:15:00Z"
  }
}
```

Di sini envelope `data` dipakai karena responsenya JSON. Kelebihannya:

- Server tidak menanggung bandwidth dan koneksi lama.
- Mendukung CDN, resume, dan range request secara bawaan (S3, R2, dll.).
- URL kedaluwarsa otomatis, jadi tetap aman.
- Frontend cukup `window.location.href = url` atau `<a href>`, tanpa blob handling.

Kekurangannya: butuh object storage yang mendukung signed URL, dan satu request tambahan.

---

## Pola async untuk file yang digenerate lama (laporan, export besar)

Jangan buat client menunggu satu request panjang sampai timeout:

1. `POST /api/exports` → `202 Accepted` + `{ "data": { "id": "exp_1", "status": "processing" } }`
2. Client polling `GET /api/exports/exp_1`, atau terima notifikasi via WebSocket/email.
3. Saat `status: "ready"`, response menyertakan `download_url` (signed URL).

---

## Praktik keamanan

- **Otorisasi di endpoint download**, bukan hanya di halaman. Jangan expose path file langsung (`/storage/invoices/1.pdf`) tanpa pengecekan akses.
- **Sanitasi nama file** dan jangan pakai input user langsung di path (path traversal: `../../.env`).
- **Jangan percaya ekstensi dari user**, tentukan `Content-Type` dari sisi server.
- Pakai `nosniff`, dan untuk file upload user yang ditampilkan `inline`, pertimbangkan domain terpisah atau `Content-Security-Policy: sandbox`.

## Kesimpulan Response Error

1. **File = body mentah + header**, tanpa envelope JSON.
2. **Error tetap JSON** dengan struktur `error` dan status non-2xx.
3. Siapkan **header yang benar**: `Content-Type`, `Content-Disposition` (dengan `filename*`), `Content-Length`, dan `nosniff`.
4. Untuk file besar atau trafik tinggi, pakai **signed URL**. Untuk generate lama, pakai **pola async**.
5. Di client, hati-hati dengan **error yang terbungkus Blob** saat memakai `responseType: 'blob'`.


## Catatan praktis untuk stack Laravel/Refine.js

- **Laravel API Resources** secara default sudah membungkus response dalam `data`, dan untuk paginasi otomatis menambahkan `links` dan `meta`. Jadi struktur rekomendasi di atas hampir gratis di Laravel.
- Refine.js dengan data provider custom akan lebih mudah kalau bentuk response konsisten (`data` + `meta.total`). Tinggal petakan `meta.total` ke `total` yang diharapkan Refine, tanpa logika khusus per endpoint.
- Buat satu **exception handler terpusat** (di Laravel: `bootstrap/app.php` atau `Handler`) supaya semua error otomatis berformat `error.code/message/details`, sehingga tidak perlu menulis format error manual di tiap controller.

---

## Implementasi di repo ini

Sudah diterapkan melalui helper terpusat `app/Globals/helpers.php` (`jsonSuccess`, `jsonError`, `jsonPaginated`, `jsonLazy`) dan exception handler di `bootstrap/app.php`. Kontrak yang berlaku:

| Aspek | Format lama | Format sekarang |
|---|---|---|
| Sukses | `{success, message, data}` (`message` selalu ada, sering kosong) | `{data}` — `message` hanya bila diisi |
| Error | `{success: false, message, errors}` | `{error: {code, message, details?}}`, `details` = list `[{field, message}]` |
| Pagination offset | `meta: {page, perPage, total, lastPage}`, tanpa links | `meta: {page, perPage, total, totalPages}` + `links: {next, prev}` |
| Pagination cursor/lazy | `meta: {nextCursor, previousCursor}` / `{more}` | `meta: {nextCursor, hasMore, perPage}` |
| Create sukses | 200 | **201** |
| Delete/logout sukses | 200 + `data: null` | **204 No Content** (tanpa body) |

`code` error diturunkan dari status code (`apiErrorCode()` di helpers): `BAD_REQUEST` (400), `UNAUTHENTICATED` (401), `FORBIDDEN` (403), `NOT_FOUND` (404, termasuk model tidak ditemukan), `CONFLICT` (409), `VALIDATION_ERROR` (422), `TOO_MANY_REQUESTS` (429), `INTERNAL_SERVER_ERROR` (500). Controller boleh memberikan `code` yang lebih spesifik lewat argumen `errorCode:` pada `jsonError()` (mis. `INVALID_CREDENTIALS`, `UNSUPPORTED_PROVIDER`, `DUPLICATE_PAGE_TRANSLATION`).

Catatan untuk client (Refine.js di `packages/ui`): sukses dibaca dari status HTTP 2xx, bukan dari field `success`. Pesan error diambil dari `error.message` (dan `error.code` bila perlu percabangan logika). Response 204 ditangani helper `readJson()` di `providers/dataProvider/utils/httpRequest.ts` karena `response.json()` akan gagal pada body kosong.

Perubahan ini bersifat **breaking** untuk client lama yang membaca `success`/`errors`/`lastPage`/`meta.more`.

---

## Pola global untuk computed/custom field (Resource + QueryBuilder)

Kasus nyata: kolom `hasPassword` di tabel `/app/settings/users` selalu `false`. Penyebabnya bukan sekadar "tidak pakai Resource", melainkan rantai: accessor `User::getHasPasswordAttribute()` butuh kolom `password`, sedangkan `UserController::index()` menyempitkan `SELECT` (tanpa `password`) — dan `?select=` dari frontend mempersempitnya lagi. Resource saja tidak menyembuhkan: Resource yang membaca `$this->password` akan tetap `false` kalau kolomnya tidak di-select.

Aturan baku yang berlaku untuk **semua** endpoint:

1. **Computed field wajib mendeklarasikan dependensinya** di Resource (`app/Http/Resources/Api/V1/BaseApiResource.php`):
   - `requiredColumns()` — kolom real yang selalu di-select (mis. `pending_email`),
   - `requiredSelectSubs()` — `[alias => ekspresi SQL]` yang dihitung di DB (mis. `has_password => CASE WHEN password IS NOT NULL ...`), disukai daripada me-load kolom sensitif (hash tidak pernah masuk memori PHP, tidak bisa bocor lewat `$hidden`),
   - `requiredRelations()` — relasi yang selalu di-eager-load (mis. `roles`), dibaca via `whenLoaded()` agar tidak N+1.
2. **Controller menerapkan kontrak** lewat `QueryBuilder::...->withRequired(UserResource::class)`. `?select=` dari frontend hanya boleh menyempitkan kolom *display*; kolom/relasi required selalu digabung kembali — di semua execution path (`get/first/paginate/simplePaginate/cursorPaginate`).
3. **`$appends` model tidak dipakai untuk list.** Resource mendefinisikan field eksplisit (`UserResource` untuk list+detail; field detail ekstra hanya disertakan bila query memuatnya).
4. **Jebakan nama (wajib diingat):** Eloquent memetakan key `has_password` ke mutator `getHasPasswordAttribute()` (kolisi StudlyCase dengan accessor legacy). Jadi di Resource, nilai subselect **harus dibaca dari `$this->resource->getAttributes()` langsung**, bukan `getAttribute()`/`$this->has_password` — kalau tidak, accessor lama yang membaca kolom tak-ter-select akan membajak nilainya dan mengembalikan `false` selamanya.
5. **Helper pagination mendukung Resource:** `jsonPaginated()`/`jsonLazy()` menerima argumen `data:` berisi item hasil `Resource::collection(...)->resolve($request)`, sedangkan `meta`/`links` tetap dibangun dari paginator.

Contoh penerapan: `UserResource` + `UserController::index/show/store/update`. Test template: `tests/Feature/UserComputedFieldTest.php` — mengunci bahwa computed field benar di bawah `?select=` tersempit sekalipun, di semua mode (`table`/`lazy`/detail), dan kolom sensitif (`password`, `remember_token`, alias `has_password`) tidak bocor. Endpoint baru yang menambah custom field wajib mengikuti pola + test yang sama.

---

## Catatan: `requestId` (belum diimplementasikan)

**Status:** belum diimplementasikan di repo ini. Desain yang sudah disetujui:

- Nama field: `requestId` (camelCase, konsisten dengan aturan field hasil generate).
- Posisi: level atas, sejajar `error` — **bukan** di dalam `error`. `requestId` adalah metadata milik request, bukan bagian dari error, sehingga tetap bermakna pada response sukses sekalipun.
- Header `X-Request-Id` diset di **semua** response (sukses dan gagal). Nilai dari reverse proxy/load balancer dihormati bila ada, supaya ID bisa ditelusuri lintas layer.
- Body: `requestId` hanya disertakan pada response **error**.

Contoh error:

```json
{
  "error": {
    "code": "VALIDATION_ERROR",
    "message": "Data yang dikirim tidak valid.",
    "details": [
      { "field": "age", "message": "Umur harus berupa angka." }
    ]
  },
  "requestId": "req_8f3a..."
}
```

Rencana implementasi (bila dibutuhkan nanti):

1. Middleware baru (mis. `App\Http\Middleware\AssignRequestId`) di grup `api`: ambil `X-Request-Id` dari request atau generate UUID, simpan ke request, set sebagai header response.
2. `jsonError()` membaca ID tersebut dan menambahkan `requestId` di level atas body (sejajar `error`); exception handler di `bootstrap/app.php` ikut memakainya.
3. Tambahkan `requestId` ke context log (`Log::shareContext`) agar setiap baris log terkait ID yang sama.
4. Test: header ada di sukses dan gagal, `requestId` ada di body error (422/500), dan nilai header sama dengan nilai body.
5. Update bagian wiki (`wiki/API-Responses.md`, `wiki/id-API-Responses.md`).

### Perbandingan: tanpa vs dengan `requestId`

| Aspek | Tanpa `requestId` (kondisi sekarang) | Dengan `requestId` + `X-Request-Id` |
|---|---|---|
| Laporan user → log | Harus menebak dari waktu, user, dan endpoint. Ambigu saat traffic ramai. | Cukup satu ID, langsung ketemu barisnya. |
| Error 500 | Body hanya `INTERNAL_SERVER_ERROR`. Jejak hanya bisa dicari manual di log. | Body memuat ID yang bisa langsung dicari di log. |
| Lintas layer (proxy, PHP-FPM, queue) | Tidak ada benang penghubung. | Header diteruskan proxy dan bisa dipakai di semua log. |
| Kontrak & kode | Lebih kecil: tanpa middleware, tanpa header, tanpa field baru. | Perlu middleware baru, perubahan helper `jsonError`, dan test. |
| Overhead | Nol. | Satu UUID per request, dampaknya sangat kecil. |
| Kebocoran info | Tidak ada. | Tidak ada, asalkan ID acak (UUID), bukan urutan database. |
| Kompatibilitas client | Tidak ada perubahan. | Aditif: client lama tetap jalan. |
| Observability tool | Perlu mengandalkan log timestamp dan user ID. | Tool observability (Sentry, Nightwatch) biasanya sudah punya ID sendiri. Perlu diverifikasi. |

**Kekurangan terbesar jika tidak diimplementasikan:** saat ada error 500 atau laporan bug, dan tidak ada pengguna teknis yang memegang log, pencarian penyebab jadi lambat dan bergantung pada tebakan. Sebaliknya, untuk project kecil yang belum punya layanan support terstruktur, kebutuhan ini masih bisa ditutup dengan log yang rapi (user ID, path, waktu).

**Kelebihan tanpa `requestId`:** lebih sederhana, kontrak lebih kecil, tidak ada perubahan di sisi client, dan tidak ada komponen baru yang harus dirawat.

**Rekomendasi:** tunda sampai ada salah satu dari hal ini: tim support yang menerima laporan user, rencana memakai observability tool, atau sistem yang sudah berjalan di production dengan traffic nyata. Sebelum itu, tambahkan dulu `user_id` dan `path` ke log error, yang lebih murah.

