# Riset & Eksperimen

[English](https://github.com/M-Husein/rest-api-laravel-2/wiki/Research) · **Bahasa Indonesia**

Tempat parkir diskusi desain yang sudah dijajaki tetapi belum (atau tidak)
diimplementasikan. Setiap entri mencatat pertanyaan, opsi yang dipertimbangkan,
tradeoff yang ditemukan, dan keputusannya — agar penalarannya tidak hilang saat
topik dibuka kembali nanti.

## Mode persistensi locale (2026-12-14) — ditunda

**Pertanyaan:** preset dengan i18n & locale switcher saat ini selalu menyimpan
pilihan bahasa ke server (`PUT /api/v1/me/language`, hanya saat login).
Apakah setup project (`starter:install`) sebaiknya menawarkan pilihan?

**Opsi yang dipertimbangkan:**

1. **Switch lokal saja** — tanpa `PUT me/language`; hanya mengandalkan kode
   locale di path (`/id`, `/fr`, default `/` di root) plus `localStorage`
   untuk zona admin (yang tidak punya prefix URL).
2. **Switch dengan persist server** — perilaku saat ini: pilihan disimpan ke
   `users.lang` dan terbaca di semua zona dan perangkat.

**Penilaian:** pertahankan persist server sebagai default; tawarkan mode lokal
sebagai opt-in untuk deployment stateless/berorientasi privasi. Mode server
sudah jadi dan teruji, sinkron lintas device, dan satu-satunya mode di mana
locale sisi server (email verifikasi/reset, klien API tanpa header, first paint
blade admin) mengikuti bahasa user.

**Issue yang ditemukan pada mode lokal:**

- Stash basi bocor antar user di komputer bersama kecuali stash dihapus saat
  logout tanpa pandang zona (`pathname.clear()` saat ini no-op, sehingga logout
  di zona public akan meninggalkan bahasa user sebelumnya untuk login
  berikutnya).
- Preferensi hilang di perangkat baru/incognito, sehingga zona admin kembali
  ke bahasa default — mudah dikira bug lama ("preferensi tidak terbawa")
  kambuh lagi.
- Locale sisi server tidak pernah mengikuti UI: email verifikasi/reset/
  pending-email dan respons API tanpa header `Accept-Language` tetap dalam
  bahasa default (pengalaman campur bahasa).
- Flicker `<html lang>` saat first paint blade admin: server me-render locale
  default, JavaScript mengoreksinya setelah membaca stash.

**Issue yang ditemukan pada mode server:**

- Satu request tulis per ganti bahasa; saat PUT gagal (offline, sesi
  kedaluwarsa) seluruh switch di-rollback alih-alih tetap optimistis. Bisa
  dilonggarkan menjadi optimistic UI nanti.

**Halaman terkait:** [Autentikasi](https://github.com/M-Husein/rest-api-laravel-2/wiki/id-Authentication)
(flag `hasPassword`, connected accounts),
[Internasionalisasi](https://github.com/M-Husein/rest-api-laravel-2/wiki/id-Internationalization)
(strategi locale),
[Manajemen Fitur](https://github.com/M-Husein/rest-api-laravel-2/wiki/id-Feature-Management)
(preset RBAC),
[Preset](https://github.com/M-Husein/rest-api-laravel-2/wiki/id-Presets).

**Keputusan:** tidak diimplementasikan untuk saat ini. Fix carry-over (stash
pilihan public di `localStorage` + persist ke server untuk user login, dengan
zona admin fallback ke stash) sudah mencakup skenario yang dilaporkan. Jika
dibuka kembali, ikuti preseden installer `--rbac` / `--rbac-ui`: flag
`--locale-persist=server|local` dengan pilihan interaktif, disimpan di
`features.json`, diinjeksikan via `APP.*`, meng-gate `pathnameStrategy.apply`
dan `userStrategy.saveToServer`.
