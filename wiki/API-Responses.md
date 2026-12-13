# API Responses

**English** · [Bahasa Indonesia](https://github.com/M-Husein/rest-api-laravel-2/wiki/id-API-Responses)

> **Scope — read this first.**
>
> - **§1 (response contract) is stack-agnostic.** The envelope, error codes,
>   pagination meta, and status-code rules are deliberately designed to be
>   reused by ports in other stacks (Go + Gin, Bun + ElysiaJS, Rust + Axum,
>   …). A Go or Rust client should not be able to tell which backend served it.
> - **§2–§5 are Laravel/PHP-specific.** They document a real bug found in this
>   repo, the fix, and the Eloquent mechanics behind it
>   (`$appends`/accessors, `JsonResource`, select narrowing, `$hidden`).
>   Other stacks need the *same guarantees* but implement them with their own
>   tools — see §6 for per-stack porting notes.

## 1. Response contract (stack-agnostic)

Success responses carry `data`, plus `message` only when there is something
useful to show (e.g. a toast). Error responses carry `error` with a stable
machine-readable `code`. Success vs. failure is also visible in the HTTP
status — no `success` flag.

| Aspect | Format |
|---|---|
| Single resource | `{ "data": {...} }`, optionally + `"message"` |
| Offset/page list | `{ "data": [...], "meta": {"page","perPage","total","totalPages"}, "links": {"next","prev"} }` |
| Cursor/lazy list | `{ "data": [...], "meta": {"nextCursor","hasMore","perPage"} }` |
| Error | `{ "error": {"code","message","details?"} }` + non-2xx status |
| Create | `201` · Delete/logout | `204 No Content` (empty body) |

`details` is a list of `{field, message}` (validation errors are flattened
from `field => [messages]` into one entry per message). Resource/model fields
stay **snake_case** (as in the database); generated `meta`/`links` fields are
**camelCase** (`perPage`, `totalPages`, `nextCursor`, `hasMore`), matching the
`?perPage=` query param.

`code` is derived from the HTTP status (`BAD_REQUEST`, `UNAUTHENTICATED`,
`FORBIDDEN`, `NOT_FOUND`, `CONFLICT`, `VALIDATION_ERROR`,
`TOO_MANY_REQUESTS`, `INTERNAL_SERVER_ERROR`); call sites may pass a more
specific code (`INVALID_CREDENTIALS`, `DUPLICATE_PAGE_TRANSLATION`, …).
Clients branch on `error.code`, display `error.message`, and mark form fields
from `error.details`. File downloads are raw binary + headers, never a JSON
envelope; failures still return the JSON error shape.

### `requestId` (not implemented yet)

Status: agreed design, not implemented. Top-level `requestId`
(beside `error`, camelCase) plus an `X-Request-Id` header on every response;
the body field appears on errors only. Purpose: link a user report to the
exact server log line. Skipped for now: the project has no support desk or
observability tooling yet, so timestamp + user-ID logging is enough. Full
design, trade-off table, and recommendation live in
`docs/Changes_to_REST_API_Response.md` ("Catatan: `requestId`").

Full history and rationale live in `docs/Changes_to_REST_API_Response.md`.

## 2. Case study: `hasPassword` always `false` (finding)

The users table (`/app/settings/users`) rendered `hasPassword` as empty for
every row. Root-cause chain (all verified in code):

1. `app/Models/User.php:120` appends `role` and `hasPassword`; the accessor
   (`User.php:156-158`) reads `!empty($this->password)` — correct **only if
   the `password` column was loaded** (it is `$hidden` from JSON, but the
   accessor still needs it in memory).
2. `UserController::index()` narrows `SELECT` to display columns (no
   `password`); `QueryBuilder::getSelectedColumns()` narrows it further with
   the frontend `?select=` param (`Page.tsx:49`).
3. Result: `$this->password` is always `null` on list rows → `hasPassword`
   is always `false`. Detail endpoints (`show()`, `/me`) load the full model,
   so they were unaffected.

Lesson: **a Resource/serializer alone does not fix this.** A field that reads
`$this->password` stays broken while the column is not selected. The fix must
pair output control (Resource) with query guarantees (the backing data is
always present).

## 3. Global pattern for computed fields (Laravel solution)

Every computed/custom field declares its dependencies on the Resource
(`app/Http/Resources/Api/V1/BaseApiResource.php`):

| Declaration | Meaning | Example |
|---|---|---|
| `requiredColumns()` | real columns always selected | `pending_email` |
| `requiredSelectSubs()` | `[alias => sqlExpression]` computed at DB level | `has_password => CASE WHEN password IS NOT NULL …` (preferred over selecting sensitive columns — the hash never enters PHP memory) |
| `requiredRelations()` | relations always eager-loaded, read via `whenLoaded()` (no N+1) | `roles` |

Controllers apply the contract in one call:

```php
QueryBuilder::for(User::query())
  ->search($same)->filter($same2)->sort($same2)
  ->select([...$same2, 'email_verified_at', 'pending_email'])
  ->withRequired(UserResource::class);
```

`?select=` from the frontend may only narrow *display* columns; required
columns/subs/relations are merged back on **every** execution path
(`get/first/paginate/simplePaginate/cursorPaginate`). Reference
implementation: `UserResource` + `UserController::index/show/store/update`;
`jsonPaginated()`/`jsonLazy()` accept a `data:` override with the resolved
Resource items while `meta`/`links` still come from the paginator.

## 4. Checklist for a new endpoint with custom fields

1. Declare `requiredColumns()/requiredSelectSubs()/requiredRelations()` on
   the new `XResource extends BaseApiResource`.
2. Chain `->withRequired(XResource::class)` in the controller.
3. Keep list output lean (`XListResource`) vs. detail output full; never rely
   on model `$appends` for list shapes.
4. Copy `tests/Feature/UserComputedFieldTest.php` as a template: assert the
   computed field under the *narrowest* `?select=`, in every mode
   (`table`/`lazy`/detail), and assert sensitive columns/aliases never leak.
5. Compute at DB level where possible; never `SELECT` hashes/secrets into
   PHP just to derive a boolean.

## 5. Gotcha: mutator-name collision (Laravel-specific)

Eloquent maps the key `has_password` to the `getHasPasswordAttribute()`
mutator (StudlyCase dispatch) — the legacy accessor that reads the
*unselected* `password` column. So `$model->getAttribute('has_password')`
silently returns `false` even when the SQL subselect is correct (verified via
query log). In `UserResource::resolveHasPassword()` the subselect value is
therefore read from `$this->resource->getAttributes()` directly, bypassing
mutator dispatch, with fallback to the `password` attribute on detail paths.

## 6. Porting notes for other stacks

Keep §1 byte-for-byte identical across ports. Re-implement §3–§4 with native
tools; the two invariants to preserve are:

- **(a)** client field selection must never drop server-required backing
  columns; **(b)** sensitive source columns must never enter the response path.

| Stack | Equivalent approach | Watch out for |
|---|---|---|
| Go + Gin (GORM / sqlc) | explicit DTO structs per endpoint (list vs. detail); compute in SQL (`password IS NOT NULL AS has_password`) and scan into a `bool` field; never select the hash | GORM `Select()` narrowing + a method computing from a missing field yields the zero value (`false`) — the exact same bug, minus magic; `sqlc`'s generated structs make the selected columns visible at compile time |
| Bun + ElysiaJS (Drizzle / Prisma) | same DTO-per-endpoint split; compute in the query or map layer from explicitly selected columns; omit sensitive fields in the serializer (Elysia `t.Object` / response schema) | Prisma `select` sets unselected fields to `undefined` (not `null`) — a computed field built in JS from a missing backing field silently misbehaves; prefer SQL-level computation or force-include backing columns server-side |
| Rust + Axum (SQLx / SeaORM) | DTOs with `serde` (`skip` sensitive fields); SQLx compile-time checked queries are the strongest protection — a missing backing column fails the build | SeaORM partial selects (`select_only`) reintroduce the risk; keep the narrowest-`select` regression test even though the compiler catches most cases |

The legacy accessor (`User.php:156-158`) is intentionally kept for
non-Resource paths (`/me`, etc.) that load full models — ports should do the
same: one canonical “detail loader” that always fetches backing columns, used
by every non-list path.

## 7. References

- `docs/Changes_to_REST_API_Response.md` — contract history and decisions
- `app/Http/Resources/Api/V1/BaseApiResource.php`, `UserResource.php`
- `app/Support/QueryBuilder.php` (`selectSub/with/withRequired`)
- `tests/Feature/UserComputedFieldTest.php`, `ApiResponseContractTest.php`
