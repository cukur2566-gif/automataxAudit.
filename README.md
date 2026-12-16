# Automated Tax — AutomataxAudit

Automated Tax is an open-source tax management application originally published by [Esteham](https://github.com/esteham/automated-tax). This repository is an audit and improvement study of that upstream Laravel application. The audit preserves the upstream attribution and MIT license; the project reviewed here uses Laravel, Vue, and Inertia rather than the Blade description in the original upstream README.

## Project and requirements

- PHP 8.2 or later compatible with Laravel 12
- Laravel Framework 12.34.0
- MySQL for normal application use (configure a dedicated database in `.env`)
- Node.js/npm for frontend assets
- Vue 3.5.22, Inertia Laravel 2.0.10, Inertia Vue adapter 1.3.0
- PHPUnit 11.5.42 for the existing test suite

## Installation and execution

```sh
git clone https://github.com/esteham/automated-tax.git
cd automated-tax
composer install
npm install
```

Create `.env` from `.env.example`, configure a dedicated MySQL database, then run:

```sh
php artisan key:generate
php artisan migrate
npm run build
php artisan serve
```

Open `http://localhost:8000`. For frontend development, use `npm run dev` in a separate terminal. Do not use a production or taxpayer-data database for tests.

## Technologies

Laravel 12, PHP 8.2, MySQL, Vue 3, Inertia.js, Vite, Tailwind CSS, Jetstream, Fortify, Sanctum, Ziggy, and PHPUnit.

## Codex AI agent workflow

The audit was performed with OpenAI Codex as the coding agent. Repository-specific constraints are in [`AGENTS.md`](AGENTS.md); the audit and change sequence is documented in [`docs/IMPROVEMENT_PLAN.md`](docs/IMPROVEMENT_PLAN.md). The agent used isolated synthetic SQLite test runs, retained raw test output, made scoped commits, and did not connect to development MySQL or push changes.

Five preserved external skills guided the audits and improvements. Their original files and attribution are under `.agents/skills/`:

| Skill | Source attribution | Purpose |
|---|---|---|
| Laravel OWASP Security | AsyrafHussin; MIT; Laravel 13-oriented | Security review, trust boundaries, evidence-based verdicts, upload and authorization checks adapted to Laravel 12/Vue. |
| Laravel Performance Eager Loading | Laravel skill package; `.agents/skills/laravel-performance-eager-loading` | Relation loading, selected columns, pagination, query verification. |
| Laravel Database Optimization | agent-skills; MIT; Laravel 13-oriented | Transaction boundaries, locks, indexes, query/data integrity. |
| Laravel Best Practices | Laravel; MIT | Existing architecture, Eloquent, controller, validation, and maintainability practices. |
| Laravel Testing | Laravel Community; MIT; Laravel 13/PHPUnit 12+ oriented | Feature-test structure, RefreshDatabase, fake storage, assertions; adapted to PHPUnit 11/Laravel 12. |

The newer-version skill suggestions were filtered for this project's installed versions. No Laravel 13/PHP 8.3-only API, React rule, or dependency upgrade was introduced.

## Audit method and findings

The audit combined source review, eight candidate validations using synthetic fixtures, negative controls, and isolated PHPUnit regressions. Findings distinguish confirmed issues, hardening, items needing validation, and false positives. Measurements are reported only when captured. SQLite evidence is not presented as MySQL concurrency evidence; browser behavior is labeled unverified when no browser was used.

Five confirmed findings were improved:

1. **APP-009 — submission/storage consistency:** stage request-specific uploads, transactionally persist submitted row and paths, compensate after confirmed rollback, retain files when outcome is uncertain.
2. **APP-001 — duplicate submissions:** lock the stable taxpayer user row and check the submitted invariant inside the transaction; clean staged uploads for a rejected duplicate.
3. **APP-007 — application history:** owner-scoped 15-row pagination, required columns, deterministic ordering, and paginator links.
4. **APP-006 — profile response size:** page-specific profile projections for Profile and TIN Create.
5. **APP-013 — missing NID feedback:** accessible dashboard alert with a taxpayer profile link; valid-NID route is preserved.

### Actual before/after measurements

| Improvement | Before | After |
|---|---|---|
| APP-007, 10/100/500 owner records | Rows returned: 10/100/500; SELECTs: 2/2/2; payload: 17,786 / 169,079 / 842,279 bytes | Page-one rows: 10/15/15; page-two rows: 0/15/15; SELECTs: 3/3/3; payload: 3,948 / 5,870 / 6,450 bytes |
| APP-006 Profile | 34 fields; 1,077 profile JSON bytes; 2,018 full payload bytes | 15 fields; 491 profile JSON bytes; 1,435 full payload bytes |
| APP-006 TIN Create | Not measured | 3 fields; 103 profile JSON bytes; 2,768 full payload bytes |

APP-007's extra SELECT is the owner-wide submitted-existence check. Timing observations were single-run and noisy, so no elapsed-time improvement is claimed. APP-001's duplicate and different-owner cases passed sequentially in SQLite; MySQL concurrency was not tested. APP-009's ambiguous outcome branch was simulated, not reproduced as a durable/MySQL commit ambiguity. APP-013 was not browser-verified.

## Final verification

- Original Unit/Feature suite excluding Audit tests: **31 tests, 43 assertions, 0 failures/errors/risky; 4 existing skips; exit 0**.
- Complete active suite: **52 tests, 225 assertions, 0 failures/errors/risky; 4 existing skips; exit 0**.
- Frontend production build: `npm.cmd run build`, Vite 7.1.10, 1,832 modules transformed; exit 0.
- Five external skills were reapplied in final review. `.env` hash was unchanged. No MySQL connection was made.

## Reports and evidence

- [Security audit](docs/SECURITY_REPORT.md)
- [Performance audit](docs/PERFORMANCE_REPORT.md)
- [Database audit](docs/DATABASE_REPORT.md)
- [Code review](docs/CODE_REVIEW_REPORT.md)
- [Testing audit](docs/TESTING_REPORT.md)
- [Practical validation report](docs/VALIDATION_REPORT.md)
- [Consolidated findings register](docs/FINDINGS_REGISTER.md)
- [Improvement plan](docs/IMPROVEMENT_PLAN.md)
- [Improvement implementation and regression record](docs/IMPROVEMENTS.md)
- [Final report](docs/FINAL_REPORT.md)
- [Final verification and five-skill re-audit evidence](docs/evidence/final-verification/)
- Per-fix raw evidence is under [`docs/evidence/improvements/`](docs/evidence/improvements/).

## Known limitations

No MySQL concurrency or commit-ambiguity experiment was performed. No browser verification was performed. Storage exposure and remote object-store semantics depend on deployment configuration. Existing product/lifecycle findings and authorization hardening remain documented and out of scope. Four feature tests remain conditionally skipped by the current API/registration configuration. The frontend build reports stale browser-mapping/caniuse data warnings; dependencies were not updated.

## License and attribution

This project retains the upstream MIT license and attribution to Esteham. External skill files retain their own license and attribution in `.agents/skills/`.
