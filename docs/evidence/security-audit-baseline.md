# Security Audit Baseline Evidence

- **Audit:** Task 3, Phase 1 — read-only Laravel security audit.
- **Repository commit:** `e0b479a234c2088c04d8c99deadd18b4b13dd696`.
- **Branch:** `audit-improvements`.
- **Baseline captured:** 2026-12-14 (workspace date).
- **Skill:** `.agents/skills/laravel-owasp-security/SKILL.md`, AsyrafHussin, v1.2.3, MIT. Supporting rules are listed in `docs/SECURITY_REPORT.md`; the installed skill files were preserved.
- **Versions from source/lockfiles:** PHP CLI 8.2.12; Laravel 12.34.0; Inertia Laravel 2.0.10; Jetstream 5.3.8; Fortify 1.31.1; Sanctum 4.2.0; PHPUnit 11.5.42; Vue 3.5.22; Inertia Vue adapter 1.3.0. Composer/npm manifests and lockfiles are present and tracked.
- **React detection:** No React package or JSX/TSX source was found in the file inventory; Vue/Inertia is used. React-specific checks were adapted or marked inapplicable.
- **Git starting state:** Existing changes before documentation included modified `public/build/manifest.json` and untracked `.agents/`, `AGENTS.md`, `docs/`, and `skills-lock.json`. These were preserved. No commit or push was made.

## Commands and inspections performed

- Read root `AGENTS.md`, security `SKILL.md`, skill `AGENTS.md`/README, and all 12 security audit supporting rules.
- Enumerated repository PHP/Vue/routes/config/migration/seeder/tests/docs files with `rg --files`.
- Read manifests and lockfile package records; read application routes, controllers, models, middleware, providers, authentication actions, migrations, seeders, configuration, Blade entrypoint, and Vue components.
- Searched application code for validation, mass assignment, raw SQL, uploads/storage, authorization, sensitive data, unsafe HTML rendering, CSRF, authentication, and logging patterns with `rg`/PowerShell `Select-String`.
- `git status --short --branch` and `git rev-parse HEAD` — recorded state and commit above.
- `git ls-files .env composer.lock package-lock.json` and `git check-ignore .env` — `.env` is ignored/not tracked; both lockfiles are tracked. No `.env` contents were read.
- `php --version` — PHP 8.2.12.
- `node --version` — v26.15.0. `npm --version` could not run because PowerShell blocked `npm.ps1` under its execution policy.
- `php artisan route:list --json` — attempted; did not complete during bootstrap and was interrupted. No route output was relied upon.

## Commands intentionally not run

- No application tests or database commands; test DB isolation was not verified.
- No `composer audit` or `npm audit`; dependency CVE status is Not Measured.
- No dependency install/update, source/test modifications, uploads, production probes, database resets, commits, or pushes.

## Baseline results

- Confirmed findings: 1 source-trace issue, SEC-001 (runtime proof deferred).
- Needs Validation: 2, SEC-002 and SEC-003.
- Hardening: 2, SEC-004 and SEC-005.
- False Positives: none recorded; source patterns without a demonstrated boundary crossing were treated as coverage/hardening rather than promoted to findings.
- Security test results, dependency CVE count, production configuration, file ACL results, query counts, and response timings: **Not Measured**.

See `docs/SECURITY_REPORT.md` for evidence details, rule mapping, limitations, and the proposed Phase 2 validation sequence.

