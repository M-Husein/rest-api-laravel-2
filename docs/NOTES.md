# Bug, Issue, Research, etc

## Page translations: dua alur (instalasi awal vs operasional)

Konteks: `404` di `api/v1/locales/en/page/contact-us` kemarin bukan route hilang, melainkan controller yang by-design `404` bila baris `page_translations` tidak ada.

**1. Instalasi awal (sekali, saat setup project).** File `lang/custom/page/{locale}/{ns}.json` adalah source of truth yang di-commit ke repo; `ImportPageTranslationsSeeder` mengimpornya ke tabel `page_translations` (`php artisan db:seed --class=ImportPageTranslationsSeeder`, idempoten via `updateOrCreate`). Panduan "wajib punya file JSON + seed ulang" **hanya berlaku untuk tahap ini**.

**2. Operasional (tambah/ubah halaman baru — tanpa seed ulang).** Halaman baru dibuat lewat Admin UI (`/app/settings/page-translations`, izin `languages.manage`) → `POST /api/v1/admin/page-translations` (create), `PUT /api/v1/admin/page-translations/{id}` (update), `DELETE .../{id}`. API menulis **DB + file JSON sekaligus** (dual-write via `PageTranslationFileSync`), sehingga halaman langsung tampil di endpoint publik `GET /api/v1/locales/{lang}/page/{ns}` tanpa seed ulang. File JSON yang terbentuk siap di-commit agar instalasi fresh berikutnya ikut memilikinya.

Catatan:
- Endpoint publik tetap by-design `404` bila namespace belum dibuat (artinya halaman belum ada, bukan route hilang). Frontend (`i18nBackend.ts:80-81`) fallback ke `{}` + console error dalam kasus itu.
- `name`/`lang` divalidasi ketat (`^[a-z0-9-]+$`, lang harus supported) agar `name` tidak bisa dipakai path traversal.
- Update menimpa file + menghapus file lama saat rename; delete menghapus DB + file (retry-safe).

## Language lines: update text via Admin UI (create/delete belum tersedia)

Scope yang dikunci: `language_lines` hanya bisa **update kolom `text`** — `group`+`key` immutable, tanpa create/delete. **Semua grup boleh di-update**, tetapi yang boleh berubah hanya value: set locale payload harus sama persis dengan locale existing baris (tambah/hapus locale → 422 `TEXT_KEYS_MISMATCH`).

**Backend** (`programmeria/laravel-locale-switcher`): `LanguageLineController` (index/show/update) + `Support/LanguageLineFileSync::sync()` + route `api/v1/admin/language-lines` (`rbac:languages.view/manage`). File dual-write hanya untuk grup JSON (`common` nested, `system` flat); grup PHP/vendor DB-only tanpa menyentuh file sumber; locale tak dikenal → 422; gagal tulis → restore file lama + 500 `FILE_SYNC_FAILED`.

**Frontend**: halaman `/app/settings/language-lines` (tabel + pencarian `q`, modal edit-only: custom `Form`+`Field`, grid `Row`/`Col`, zod + `refineCore onFinish`, satu input per locale existing baris; tombol Edit aktif semua grup + catatan "DB-only" untuk grup non-JSON) + wiring `admin.tsx`/`resources.tsx`/`permissions.ts` (`language-lines` → `languages.view/manage`).

**Test**: `tests/Feature/LanguageLineTest.php` (update→DB+file, grup PHP DB-only, key-set mismatch dua arah, immutable group/key, locale guard, list semua grup, POST/DELETE → 405, member → 403).

