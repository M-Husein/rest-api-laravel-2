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
    "per_page": 20,
    "total": 134,
    "total_pages": 7
  },
  "links": {
    "next": "/users?page=2",
    "prev": null
  }
}
```

> Saya masih ragu dengan `per_page` atau `size`, menurut anda lebih baik yang mana?
  Dan Saya juga ingin data dari database sesuai/serupa dengan column/field di table dengan format snake_case, untuk data hasil generate atau buatan Backend seperti `page`, `per_page` Saya mau dengan format camelCase, contoh `per_page` diubah jadi `perPage`, gimana menurut anda?

Cursor-based (cocok untuk infinite scroll/lazy loading):
```json
{
  "data": [ ... ],
  "meta": {
    "next_cursor": "eyJpZCI6MjB9",
    "has_more": true,
    "per_page": 20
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
- Aman untuk dikembangkan. Anda bisa menambah `request_id` di level atas tanpa mencampurnya dengan detail error:
```json
{
  "error": {
    "code": "VALIDATION_ERROR",
    "message": "Data yang dikirim tidak valid.",
    "details": [
      { "field": "age", "message": "Umur harus berupa angka." }
    ]
  },
  "request_id": "req_8f3a..."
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

