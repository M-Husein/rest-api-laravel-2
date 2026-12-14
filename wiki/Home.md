# Rest API Laravel 2

**English** · [Bahasa Indonesia](https://github.com/M-Husein/rest-api-laravel-2/wiki/id-Home)

A Laravel REST API starterkit built around **installable feature packages** and **project
presets**.

The project started as a REST API. It is now the PHP/Laravel reference implementation of a
language-agnostic starterkit contract. The same preset model is planned for Go, Rust,
Node.js (Express/NestJS), Bun (ElysiaJS), and Python.

> **Status**
>
> The five-preset model and the `ui` package split are implemented. `starterkit.json`
> exposes `api`, `api-ui`, `multilingual`, `multilingual-ui`, and `site` (default).
> Feature packages are discovered from `packages/*/feature.json`.
>
> **Publication**
>
> The project is currently distributed from GitHub. It may be published to Packagist
> (Composer) and/or npm in the future.

## Documentation map

| No | Page | Contents |
|----|------|----------|
| 1 | [Getting Started](Getting-Started) | Requirements, installation, first run |
| 2 | [Presets](Presets) | Preset contract and use cases |
| 3 | [Architecture](Architecture) | Core, UI, locale-switcher, SEO boundaries |
| 4 | [API Responses](API-Responses) | Response contract, computed fields, porting notes |
| 5 | [Authentication](Authentication) | Sanctum, Socialite, registration, providers, presets, RBAC |
| 6 | [Feature Management](Feature-Management) | Install, remove, dry-run, safety |
| 7 | [UI](UI) | Bundled React/Ant Design app and build |
| 8 | [Internationalization](Internationalization) | Locale backend and UI strategies |
| 9 | [SEO](SEO) | Public shell, metadata, page translations |
| 10 | [Language Ports](Language-Ports) | Cross-language contract and roadmap |
| 11 | [Contributing](Contributing) | Development workflow and tests |
| 12 | [Research](Research) | Design discussions, deferred experiments |

## Goals

- Provide a production-ready Laravel REST API baseline.
- Ship optional capabilities as packages instead of branches or forks.
- Let each project start from a preset: API-only, private admin app, multilingual, or a
  public website with SEO.
- Keep the frontend optional so the API can be consumed by any client or framework.
- Reuse the same preset contract across future language ports.

## Tech stack

**Backend**

- PHP 8.5.12+, Laravel Framework 13, PostgreSQL
- Laravel Sanctum (SPA cookie auth and API tokens), Laravel Socialite
- Spatie Laravel Permission, Spatie Laravel Translation Loader
- NielsNumbers Laravel Localizer, dedoc/scramble, RZL Zone Blade Minify

**UI (optional)**

- Refine (Ant Design, React Router, REST data provider)
- React 19, TypeScript, Vite, Ant Design, i18next, Zod
- Package manager: Bun, npm, or pnpm (the UI source is a workspace)

The UI is only installed and built for UI presets. API-only presets do not require a frontend
runtime or package manager.

## Support

- [Report a bug](https://github.com/M-Husein/rest-api-laravel-2/issues)
- [Source code](https://github.com/M-Husein/rest-api-laravel-2)
