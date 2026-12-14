# Authentication

**English** · [Bahasa Indonesia](https://github.com/M-Husein/rest-api-laravel-2/wiki/id-Authentication)

Authentication is built on Laravel Sanctum and Laravel Socialite:

- **SPA** — session cookie auth (`auth:sanctum`).
- **Mobile** — Sanctum bearer tokens with per-device names and expirations.
- **Social login** — Google OAuth via Socialite (`POST /api/v1/auth/{provider}/redirect`
  + `GET /auth/{provider}/callback` for web, `POST /api/v1/auth/{provider}/mobile`
  for native SDK tokens).

The React pages for these flows (`/login`, `/register`, `/settings`) live in the
bundled UI package — see [UI](https://github.com/M-Husein/rest-api-laravel-2/wiki/UI)
for install, build, and wiring.

## Auth per preset

Which auth surface exists depends on the preset — see
[Presets](https://github.com/M-Husein/rest-api-laravel-2/wiki/Presets) for the full contract:

| Preset | Auth surface |
|--------|--------------|
| `api` | Backend + API only: authentication, admin domain, roles, users, sessions. No `/app`, `/login`, `/settings` HTML routes — admin and authentication capabilities are exposed through the API. |
| `api-ui` | `api` baseline plus the bundled UI: admin dashboard, login, forgot/reset password, and account settings pages. No public marketing pages. |
| `multilingual` | `api` baseline plus server-side locale support. No UI — any frontend or client decides how to detect and persist the locale. |
| `multilingual-ui` | `multilingual` baseline plus the bundled UI: authentication, admin dashboard, and language switching without a public website. |
| `site` | Complete starterkit. Public routes include login, registration, and settings; private/admin routes remain protected by authentication and roles. |

## Auth routes

- Private/admin routes live under `/app` and are protected by authentication and roles.
- Authentication routes include login, registration, forgot password, and reset password.
- The admin area is intentionally not indexed by search engines.
- Login redirects are conditional: after login, the UI follows `APP.redirectAfterLogin`
  (`/` when SEO is present, otherwise `/app`); guest redirects point to `/login` only
  when the `ui` package is installed — see
  [Architecture](https://github.com/M-Husein/rest-api-laravel-2/wiki/Architecture#runtime-behavior).

## Registration is optional

Registration is enabled by default. Private deployments (for example, internal company
systems) may remove the route, the controller action, and the matching React page so accounts
can only be provisioned by an administrator.

```php
// Registration is optional. Private deployments (for example, internal
// company systems) may remove this route, the controller action, and the
// matching React page so accounts can only be provisioned by an admin.
Route::get('register', [UiController::class, 'register'])->middleware('guest');
```

To disable registration:

1. Remove the `/register` route from the `ui` package routes.
2. Remove the `register` action from the UI controller.
3. Remove the React registration page and its route.
4. Keep the API registration endpoint disabled as well if the API is public.

## The `hasPassword` flag

`GET /api/v1/me` (and user payloads) expose a `hasPassword` boolean: `true` when the
account has a password, `false` for accounts registered via social login. The UI uses
it to switch between the set-password and change-password forms, and the API uses it
to gate linking/unlinking providers (social-only accounts must set a password first).

The flag is computed at the DB level (`has_password => CASE WHEN password IS NOT NULL …`)
so the password hash never enters PHP memory. The full case study — why reading
`$this->password` on narrowed list queries silently returns `false`, and the global
pattern for computed fields — lives on the
[API Responses](https://github.com/M-Husein/rest-api-laravel-2/wiki/API-Responses#2-case-study-haspassword-always-false-finding)
page (§2 case study, §3 solution).

## Connected accounts require password confirmation

`/settings` → the **Connected Accounts** tab lets a logged-in user link or unlink
a social provider (Google). Both actions require re-entering the **current
password**:

- **Connect** opens a password modal first. The password is verified via
  `POST /api/v1/auth/{provider}/link-redirect`, which stores a one-time link
  intent in the session and returns the Google OAuth URL. Only after verification
  does the Google popup open, and the callback (`GET /auth/{provider}/callback`)
  then **links** the Google account to the current user instead of logging in as
  somebody else. A stale intent (logout or user switch mid-popup) fails closed
  and never falls back to login.
- **Unlink** opens a confirmation modal asking for the current password and
  calls `DELETE /api/v1/auth/providers/{provider}` with
  `{ "current_password": "..." }`.
- Accounts registered via social login have no password (`hasPassword: false`)
  and must **set a password first** in the Password tab before they can connect
  or disconnect a provider.
- The mobile/direct endpoint `POST /api/v1/auth/{provider}/link` also requires
  `current_password` alongside `access_token`.
- Relevant error codes: `INVALID_CURRENT_PASSWORD`, `PASSWORD_NOT_SET`,
  `PROVIDER_ALREADY_LINKED`, `SOCIAL_ACCOUNT_ALREADY_LINKED`,
  `CANNOT_REMOVE_LAST_LOGIN_METHOD` (unlinking the last login method is still
  blocked), `PROVIDER_NOT_LINKED`.
- The password inputs autofocus on every open via the Modal `afterOpenChange`
  callback (native `autoFocus` only fires on first mount because Modal content
  stays mounted).

## Authorization (RBAC)

Authentication proves *who you are*; authorization decides *what you may do* and is
handled by RBAC presets, independent from product presets (default `simple`):

| Preset | Behavior |
|--------|----------|
| `simple` | Role-only `Admin`/`Member` protection. No granular permissions. |
| `standard` | Roles plus granular permissions. `Admin` gets all permissions; `Member` gets none. |
| `advanced` | Granular permissions, model policies, and ownership checks. `Member` can view only their own login histories. |
| `none` | No role or permission enforcement. Authenticated users pass RBAC checks. |

Applying a preset seeds roles and permissions unless `--no-migrate` is used; changing
the preset does not reassign existing users. Details live under
[RBAC presets](https://github.com/M-Husein/rest-api-laravel-2/wiki/Feature-Management#rbac-presets).
