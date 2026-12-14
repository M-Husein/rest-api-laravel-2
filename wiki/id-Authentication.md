# Autentikasi

[English](https://github.com/M-Husein/rest-api-laravel-2/wiki/Authentication) · **Bahasa Indonesia**

Autentikasi dibangun di atas Laravel Sanctum dan Laravel Socialite:

- **SPA** — autentikasi cookie session (`auth:sanctum`).
- **Mobile** — token bearer Sanctum dengan nama per perangkat dan kedaluwarsa.
- **Login sosial** — OAuth Google via Socialite
  (`POST /api/v1/auth/{provider}/redirect` + `GET /auth/{provider}/callback`
  untuk web, `POST /api/v1/auth/{provider}/mobile` untuk token SDK native).

Halaman React untuk alur ini (`/login`, `/register`, `/settings`) berada di paket
UI bawaan — lihat [UI](https://github.com/M-Husein/rest-api-laravel-2/wiki/id-UI)
untuk instalasi, build, dan wiring.

## Auth per preset

Permukaan auth yang tersedia tergantung preset — lihat
[Preset](https://github.com/M-Husein/rest-api-laravel-2/wiki/id-Presets) untuk kontrak lengkap:

| Preset | Permukaan auth |
|--------|--------------|
| `api` | Hanya backend dan API: autentikasi, logika domain admin, role, pengguna, sesi. Tanpa route HTML `/app`, `/login`, `/settings` — kemampuan admin dan autentikasi tersedia melalui API. |
| `api-ui` | Baseline `api` ditambah UI bawaan: dashboard admin, login, lupa/reset password, dan halaman pengaturan akun. Tanpa halaman marketing publik. |
| `multilingual` | Baseline `api` ditambah dukungan locale sisi server. Tanpa UI — framework apa pun dapat dipakai; klien API yang menentukan cara mendeteksi dan menyimpan locale. |
| `multilingual-ui` | Baseline `multilingual` ditambah UI bawaan: autentikasi, dashboard admin, dan pergantian bahasa tanpa situs publik. |
| `site` | Starterkit lengkap. Route publik mencakup login, registrasi, dan pengaturan; route privat/admin tetap dilindungi oleh autentikasi dan role. |

## Route auth

- Route privat/admin berada di bawah `/app` dan dilindungi oleh autentikasi serta role.
- Route autentikasi mencakup login, registrasi, lupa password, dan reset password.
- Area admin sengaja tidak diindeks oleh mesin pencari.
- Redirect login bersifat kondisional: setelah login, UI mengikuti `APP.redirectAfterLogin`
  (`/` bila SEO tersedia, jika tidak `/app`); redirect guest menuju `/login` hanya
  ketika paket `ui` terpasang — lihat
  [Arsitektur](https://github.com/M-Husein/rest-api-laravel-2/wiki/id-Architecture#perilaku-runtime).

## Registrasi bersifat opsional

Registrasi diaktifkan secara default. Deployment privat (misalnya sistem internal perusahaan)
dapat menghapus route, aksi controller, dan halaman React terkait sehingga akun hanya dapat
dibuat oleh administrator.

```php
// Registrasi bersifat opsional. Deployment privat (misalnya sistem internal
// perusahaan) dapat menghapus route ini, aksi controller, dan halaman React
// terkait sehingga akun hanya dapat dibuat oleh admin.
Route::get('register', [UiController::class, 'register'])->middleware('guest');
```

Untuk menonaktifkan registrasi:

1. Hapus route `/register` dari route paket `ui`.
2. Hapus aksi `register` dari controller UI.
3. Hapus halaman registrasi React dan route-nya.
4. Nonaktifkan juga endpoint registrasi API jika API bersifat publik.

## Flag `hasPassword`

`GET /api/v1/me` (dan payload user) memuat boolean `hasPassword`: `true` bila akun
memiliki password, `false` untuk akun yang daftar via social login. UI memakainya untuk
beralih antara form set-password dan change-password, dan API memakainya sebagai gate
link/unlink provider (akun social-only wajib set password dulu).

Flag ini dihitung di level DB (`has_password => CASE WHEN password IS NOT NULL …`)
sehingga hash password tidak pernah masuk memori PHP. Studi kasus lengkap — mengapa
membaca `$this->password` pada query list yang dipersempit diam-diam mengembalikan
`false`, dan pola global untuk computed field — ada di halaman
[Respons API](https://github.com/M-Husein/rest-api-laravel-2/wiki/id-API-Responses#2-studi-kasus-haspassword-selalu-false-temuan)
(§2 studi kasus, §3 solusi).

## Akun terhubung wajib konfirmasi password

`/settings` → tab **Connected Accounts** memungkinkan user yang sedang login
menautkan atau melepas provider sosial (Google). Kedua aksi tersebut wajib
memasukkan ulang **password saat ini**:

- **Connect** membuka modal password terlebih dahulu. Password diverifikasi via
  `POST /api/v1/auth/{provider}/link-redirect`, yang menyimpan intent link
  sekali pakai di session dan mengembalikan URL OAuth Google. Popup Google baru
  dibuka setelah verifikasi lolos, lalu callback
  (`GET /auth/{provider}/callback`) **menautkan** akun Google ke user saat ini,
  bukan login sebagai orang lain. Intent basi (logout atau ganti user di tengah
  popup) digagalkan secara tertutup dan tidak pernah fallback ke login.
- **Unlink** membuka modal konfirmasi yang meminta password saat ini, lalu
  memanggil `DELETE /api/v1/auth/providers/{provider}` dengan body
  `{ "current_password": "..." }`.
- Akun yang daftar via social login belum punya password (`hasPassword: false`)
  dan wajib **set password dulu** di tab Password sebelum bisa menambah atau
  melepas provider.
- Endpoint mobile/langsung `POST /api/v1/auth/{provider}/link` juga mewajibkan
  `current_password` di samping `access_token`.
- Kode error terkait: `INVALID_CURRENT_PASSWORD`, `PASSWORD_NOT_SET`,
  `PROVIDER_ALREADY_LINKED`, `SOCIAL_ACCOUNT_ALREADY_LINKED`,
  `CANNOT_REMOVE_LAST_LOGIN_METHOD` (melepas metode login terakhir tetap
  ditolak), `PROVIDER_NOT_LINKED`.
- Input password selalu autofocus setiap modal dibuka via callback
  `afterOpenChange` pada Modal (`autoFocus` bawaan hanya jalan saat pertama
  di-mount karena konten Modal tetap menempel di DOM).

## Otorisasi (RBAC)

Autentikasi membuktikan *siapa Anda*; otorisasi menentukan *apa yang boleh dilakukan* dan
ditangani oleh preset RBAC, terpisah dari preset produk (default `simple`):

| Preset | Perilaku |
|--------|----------|
| `simple` | Proteksi berbasis role `Admin`/`Member` saja. Tanpa permission granular. |
| `standard` | Role plus permission granular. `Admin` mendapat semua permission; `Member` tidak mendapat permission. |
| `advanced` | Permission granular, policy model, dan pemeriksaan kepemilikan. `Member` hanya dapat melihat login history miliknya sendiri. |
| `none` | Tidak ada penegakan role atau permission. User terautentikasi lolos pemeriksaan RBAC. |

Saat preset diterapkan, role dan permission di-seed kecuali memakai `--no-migrate`.
Mengubah preset tidak mengubah role user yang sudah ada. Detail ada di
[Preset RBAC](https://github.com/M-Husein/rest-api-laravel-2/wiki/id-Feature-Management#preset-rbac).
