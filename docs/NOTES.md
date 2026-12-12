# Bug, Issue, Research, etc

## Page translations: dua alur (instalasi awal vs operasional)

Konteks: `404` di `api/v1/locales/en/page/contact-us` kemarin bukan route hilang, melainkan controller yang by-design `404` bila baris `page_translations` tidak ada.

**1. Instalasi awal (sekali, saat setup project).** File `lang/custom/page/{locale}/{ns}.json` adalah source of truth yang di-commit ke repo; `ImportPageTranslationsSeeder` mengimpornya ke tabel `page_translations` (`php artisan db:seed --class=ImportPageTranslationsSeeder`, idempoten via `updateOrCreate`). Panduan "wajib punya file JSON + seed ulang" **hanya berlaku untuk tahap ini**.

**2. Operasional (tambah/ubah halaman baru — tanpa seed ulang).** Halaman baru dibuat lewat Admin UI (`/app/settings/page-translations`, izin `languages.manage`) → `POST /api/v1/admin/page-translations` (create), `PUT /api/v1/admin/page-translations/{id}` (update), `DELETE .../{id}`. API menulis **DB + file JSON sekaligus** (dual-write via `PageTranslationFileSync`), sehingga halaman langsung tampil di endpoint publik `GET /api/v1/locales/{lang}/page/{ns}` tanpa seed ulang. File JSON yang terbentuk siap di-commit agar instalasi fresh berikutnya ikut memilikinya.

Catatan:
- Endpoint publik tetap by-design `404` bila namespace belum dibuat (artinya halaman belum ada, bukan route hilang). Frontend (`i18nBackend.ts:80-81`) fallback ke `{}` + console error dalam kasus itu.
- `name`/`lang` divalidasi ketat (`^[a-z0-9-]+$`, lang harus supported) karena `name` dipetakan ke nama file — anti path traversal.
- Update menimpa file + menghapus file lama saat rename; delete menghapus DB + file (retry-safe).

