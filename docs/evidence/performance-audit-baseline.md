# Performance Audit Baseline Evidence

## Repository baseline

- Branch: `audit-improvements`
- HEAD commit: `e0b479a234c2088c04d8c99deadd18b4b13dd696`
- Framework/PHP/frontend/testing versions provided for this audit: Laravel 12.34.0, PHP 8.2.12, Vue 3, Inertia.js, PHPUnit 11.5.42. Dependency declarations inspected in `composer.json` and `package.json` include Laravel `^12.0`, PHP `^8.2`, PHPUnit `^11.5.3`, Inertia Laravel `^2.0`, Vue `^3.5.22`, and `@inertiajs/vue3` `^1.3.0`.
- Pre-existing working tree state observed before report creation: modified `public/build/manifest.json`; untracked `.agents/`, `AGENTS.md`, `docs/`, and `skills-lock.json`. These were not modified as part of this audit except creation of the two requested Markdown reports under `docs/`.

## External sources and applied rules

- Source attribution: `jpcaparas/superpowers-laravel`.
- Primary skill: `.agents/skills/laravel-performance-eager-loading/SKILL.md` — explicit eager loading of known relations, `load()`/`loadMissing()` when needed, select only necessary base/relation columns, consider non-production lazy-loading guards, and verify query behavior with tracing/tests.
- Supporting installed skill: `.agents/skills/laravel-database-optimization/SKILL.md` (metadata declares Laravel 13/PHP 8.3+, so only general principles were applied conditionally):
  - `query-eager-loading`: distinguish demonstrated N+1 from an unnecessary batch eager load.
  - `query-prevent-lazy-loading`: note missing prevention as a preventive measure; no lazy-loading runtime issue asserted without a concrete path.
  - `query-select-columns`: identify full-model projections where source consumer uses a subset.
  - `data-avoid-unbounded`: assess unbounded collection endpoints against their product use and growth.
  - `data-cursor-pagination`: propose only as an option if large histories/deep navigation justify it.
  - `eloquent-with-count-aggregates`: reviewed; no relation-count loading path found.
  - `cache-remember`: reviewed; no evidenced expensive stable data suitable for caching.
  - `debug-explain-analyze`: used to shape proposed runtime evidence; no EXPLAIN was run.
- Version compatibility: no Laravel 13 or PHP 8.3 APIs were recommended as ready-to-apply fixes.

## Commands executed

Read-only commands executed during the audit:

```text
Get-Content AGENTS.md
Get-Content .agents/skills/laravel-performance-eager-loading/SKILL.md
Get-Content .agents/skills/laravel-database-optimization/SKILL.md
git status --short --branch
git rev-parse HEAD
rg --files app routes resources database .agents/skills/laravel-database-optimization | Sort-Object
Get-Content [supporting database rule files]
Get-Content composer.json
Get-Content package.json
Get-Content [target controllers, models, middleware, provider, routes, Vue pages, migrations]
rg -n "PERF|performance|TinApplication|ProfileController|DashboardController" docs/SECURITY_REPORT.md docs
```

The bracketed entries represent the read-only source groups inspected; no test, benchmark, database command, installation, or application mutation was executed. `git status` and commit capture were read-only.

## Runtime measurements

| Measurement | Result |
|---|---|
| Database query count | Not Measured — no SQL tracing/database request executed. |
| Query execution time / plan | Not Measured — no database connection or EXPLAIN executed. |
| Peak application memory | Not Measured — no benchmark executed. |
| Inertia payload size | Not Measured — no HTTP response captured. |
| Pagination behavior | Source-level: application listing currently returns all matching rows; runtime behavior not measured. |
| Tests passed/failed | Not Measured — tests were not run. |
| Runtime database isolation | Not verified; database tests and benchmarks intentionally not run. |

## Source observations

- `TinApplicationController@index` uses a current-user filter, `with('taxpayerProfile')`, descending creation order, and unbounded `get()`; the taxpayer Vue listing loops over all applications and does not reference the eager-loaded profile.
- `TinApplicationController@store` calls `save()` to get an ID, saves the generated application number, processes upload paths, then calls `save()` again after filling data.
- `ProfileController@show` and `TinApplicationController@create` pass complete profile models as Inertia props; inspected Vue consumers use subsets.
- The new-application flow first fetches a profile, checks submitted status, performs `firstOrCreate()` for a draft, and then loads the draft's `taxpayerProfile`; its Vue page reads the separate `profile` prop for the profile summary.
- No loop with repeated lazy relationship access was found in audited taxpayer list components.

## Git status at audit completion

Audit report creation added only these files under `docs/`:

```text
?? docs/PERFORMANCE_REPORT.md
?? docs/evidence/performance-audit-baseline.md
```

The pre-existing changes listed above remain outside this audit. No commit or push was made. Final `git status --short --branch` showed branch `audit-improvements`, modified `public/build/manifest.json`, and untracked `.agents/`, `AGENTS.md`, `docs/`, and `skills-lock.json`; the `docs/` untracked tree now also contains the two audit reports created here.
