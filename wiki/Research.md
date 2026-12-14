# Research & Experiments

**English** · [Bahasa Indonesia](https://github.com/M-Husein/rest-api-laravel-2/wiki/id-Research)

Parking lot for design discussions that were explored but not (yet) implemented.
Each entry records the question, the options considered, the tradeoffs found,
and the decision — so the reasoning is not lost when a topic is revived later.

## Locale persistence mode (2026-12-14) — deferred

**Question:** presets with i18n & locale switcher currently always persist the
language choice to the server (`PUT /api/v1/me/language`, gated behind login).
Should project setup (`starter:install`) offer a choice?

**Options considered:**

1. **Local-only switching** — no `PUT me/language`; rely on the path locale
   code (`/id`, `/fr`, default `/` at root) plus `localStorage` for the admin
   zone (which has no URL prefix).
2. **Server-persisted switching** — current behavior: the choice is saved to
   `users.lang` and picked up by every zone and device.

**Assessment:** keep server-persisted as the default; offer local-only as an
opt-in for stateless/privacy-oriented deployments. Server mode is already built
and tested, syncs across devices, and is the only mode where server-side locale
(verification/reset emails, headerless API clients, admin blade first paint)
follows the user.

**Issues found with local-only mode:**

- Stale stash leaks across users on shared computers unless the stash is
  cleared on logout regardless of zone (`pathname.clear()` is currently a
  no-op, so a public-zone logout would leave the previous user's language
  behind for the next login).
- The preference is lost on new devices/incognito windows, so the admin zone
  falls back to the default language — easily perceived as the old
  "preference doesn't carry over" bug returning.
- Server-side locale never follows the UI: verification/reset/pending-email
  mails and API responses without an `Accept-Language` header stay in the
  default language (mixed-language experience).
- `<html lang>` first-paint flicker on the admin blade: the server renders the
  default locale, JavaScript corrects it after reading the stash.

**Issue found with server mode:**

- One write request per language switch; when the PUT fails (offline,
  expired session) the whole switch rolls back instead of staying optimistic.
  Could be relaxed to optimistic UI later.

**Related pages:** [Authentication](https://github.com/M-Husein/rest-api-laravel-2/wiki/Authentication)
(`hasPassword` flag, connected accounts),
[Internationalization](https://github.com/M-Husein/rest-api-laravel-2/wiki/Internationalization)
(locale strategies),
[Feature Management](https://github.com/M-Husein/rest-api-laravel-2/wiki/Feature-Management)
(RBAC presets),
[Presets](https://github.com/M-Husein/rest-api-laravel-2/wiki/Presets).

**Decision:** not implemented for now. The carry-over fix (stash the public
choice in `localStorage` + persist to the server for logged-in users, with the
admin zone falling back to the stash) already covers the reported scenario.
If revived, follow the `--rbac` / `--rbac-ui` installer precedent: a
`--locale-persist=server|local` flag with an interactive choice, stored in
`features.json`, injected via `APP.*`, gating `pathnameStrategy.apply` and
`userStrategy.saveToServer`.
