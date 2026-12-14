# UI

[English](https://github.com/M-Husein/rest-api-laravel-2/wiki/UI) · **Bahasa Indonesia**

UI bawaan disediakan oleh paket fitur `ui`
(`programmeria/laravel-ui` / `@programmeria/ui`).

## Yang disertakan

- Shell Blade untuk area publik, admin, dan autentikasi.
- Source aplikasi React 19 + Refine + Ant Design di
  `packages/ui/resources/ts`.
- Route admin/auth (`/login`, `/register`, `/settings`, `/app`) dan route publik untuk
  preset UI.
- Konfigurasi build Vite dan tooling build/test frontend.

## Memasang dan build

UI diperlukan oleh preset `api-ui`, `multilingual-ui`, dan `site`. Untuk preset tersebut,
jalankan kedua perintah **dari root repositori**:

```bash
bun install && bun run build
# atau
npm install && npm run build
# atau
pnpm install && pnpm run build
```

Override deteksi otomatis dengan `--package-manager=bun|npm|pnpm`:

```bash
php artisan frontend build --package-manager=npm
```

Jangan pernah menjalankan perintah di dalam `packages/ui`.

Preset API saja (`api`, `multilingual`) melewati instalasi, codegen, dan build sepenuhnya,
sehingga tidak memerlukan runtime frontend atau package manager.

## Cara paket UI terhubung

- Paket ini adalah paket Composer (path repository) sekaligus workspace. Bun dan npm membaca
  field `workspaces` di `package.json`; pnpm membaca `pnpm-workspace.yaml`.
- Dependensi runtime berada di `packages/ui/package.json`; tooling build dan test berada di
  `package.json` root.
- Vite me-resolve `@programmeria/<feature>` ke `packages/<feature>/resources/ts/index.ts`,
  sehingga TypeScript fitur dikonsumsi sebagai source.
- Paket fitur berkomunikasi dengan runtime UI melalui kontrak publik
  `@programmeria/ui/feature` (`featureApi`). Alias `@/` bersifat internal UI dan diblokir
  untuk paket lain oleh ESLint.
- Registry fitur (`features.generated.ts`) dihasilkan dari `features.json`.

## Route

- Route privat/admin berada di bawah `/app` dan dilindungi oleh autentikasi serta role.
- Route autentikasi mencakup login, registrasi, lupa password, dan reset password.
- Area admin sengaja tidak diindeks oleh mesin pencari.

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

> Detail ada di halaman [Autentikasi](https://github.com/M-Husein/rest-api-laravel-2/wiki/id-Authentication).

## Keterbatasan yang diketahui

- TypeScript fitur menargetkan runtime UI React. Preset tanpa UI (`api`, `multilingual`)
  tidak memasang atau mem-build kode frontend.
