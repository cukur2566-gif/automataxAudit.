# AutomataxAudit Security Audit — Phase 1 (Read-Only)

> No React frontend detected. Vue 3 + Inertia.js is present; Laravel OWASP checks and server-side Inertia checks were applied, with applicable client checks adapted to Vue. React-only rules were not applied.
>
> Scope: whole repository at commit `e0b479a234c2088c04d8c99deadd18b4b13dd696` on branch `audit-improvements`.
> Runtime versions verified: PHP 8.2.12; lockfiles specify Laravel 12.34.0, Inertia Laravel 2.0.10, Jetstream 5.3.8, Fortify 1.31.1, Sanctum 4.2.0, PHPUnit 11.5.42, Vue 3.5.22, and `@inertiajs/vue3` 1.3.0. Composer constraints require PHP ^8.2 and Laravel ^12.0. The external skill targets Laravel 13/PHP 8.3+ and React; only compatible, version-neutral guidance was applied.
>
> Proof: no security tests run. Database isolation was not established and the task prohibits DB tests until it is. The route inventory command was attempted but did not complete and was interrupted. Independent second-agent disproval: not performed.

## Executive summary

One **Confirmed, Medium** source-trace finding: taxpayer application submissions do not enforce the one-submission business rule at the write endpoint. Two **Needs Validation** items depend on deployment state: sample administrator accounts created by the default seeder and public web exposure of KYC documents. Two **Hardening** items are recorded: controller authorization calls fail closed because the application base controller lacks the authorization trait, and raw taxpayer profile models are sent as Inertia props to their owner. No runtime exploit, cross-user taxpayer data access, or dependency CVE was verified.

| ID | Finding | Classification | Severity |
|---|---|---|---|
| SEC-001 | Submission endpoint permits repeat TIN applications | Confirmed | Medium |
| SEC-002 | Default seeded accounts may retain known credentials | Needs Validation | — |
| SEC-003 | KYC documents use publicly visible storage | Needs Validation | — |
| SEC-004 | Resource authorization calls fail closed | Hardening | — |
| SEC-005 | Full taxpayer profile models are serialized to Inertia | Hardening | — |

## Findings

### SEC-001 — Submission endpoint permits repeat TIN applications

- **OWASP:** A06:2025 Insecure Design; A01:2025 Broken Access Control (business-rule enforcement).
- **Applied skill rule:** `audit-candidate-gate` (actor/input/control/boundary/result), `audit-verdicts-severity`, and `sec-broken-access-control` (server-side controls).
- **Location:** [TinApplicationController.php](/C:/Users/97059/AutomataxAudit/app/Http/Controllers/Taxpayer/TinApplicationController.php:47) (form-side restriction), [TinApplicationController.php](/C:/Users/97059/AutomataxAudit/app/Http/Controllers/Taxpayer/TinApplicationController.php:75) (write action), [web.php](/C:/Users/97059/AutomataxAudit/routes/web.php:40) (taxpayer role middleware).
- **Evidence:** `create()` checks for an existing `submitted` row and says the taxpayer can apply once (lines 47–55). The role-protected resource route also exposes POST store to taxpayers. `store()` validates request fields and then unconditionally creates a new row with `status = 'submitted'` (lines 104–113), without checking for an existing submitted application. Thus a taxpayer can bypass the form page and submit valid requests repeatedly. This is a source trace; no request was executed.
- **Classification:** Confirmed (source-level; runtime proof deferred).
- **Severity:** Medium. Repeated submissions bypass an explicit per-taxpayer business constraint and can create duplicate official records. No greater impact is claimed.
- **Potential impact:** Duplicate tax applications can cause conflicting review queues, repeated processing, or inconsistent decisions.
- **Recommended solution:** Enforce the one-submission invariant inside the write operation, using a transaction and a database-backed uniqueness strategy appropriate to the allowed application lifecycle. Do not rely on the GET form check as the authoritative control; account for concurrent requests.
- **Proposed validation:** After approval, verify the isolated test database configuration, then add a feature test that submits two valid synthetic requests as one taxpayer and asserts the second is rejected and only one submitted row exists. Add a concurrent-request/integrity test if the chosen database invariant supports it.

### SEC-002 — Default seeded accounts may retain known credentials

- **OWASP:** A07:2025 Authentication Failures; A08:2025 Software or Data Integrity Failures.
- **Applied skill rule:** `sec-authentication-rate-limiting` and `audit-outside-repo-controls`.
- **Location:** [DatabaseSeeder.php](/C:/Users/97059/AutomataxAudit/database/seeders/DatabaseSeeder.php:18), [UsersSeeder.php](/C:/Users/97059/AutomataxAudit/database/seeders/UsersSeeder.php:14) (role account definitions and fixed passwords, lines 16–36).
- **Evidence:** The default database seeder invokes `UsersSeeder`; that seeder creates administrator, taxpayer, auditor, and accountant accounts with fixed, source-controlled credentials, hashed before storage. The report intentionally does not reproduce the credential values. Source alone cannot establish whether production ran this seeder or whether credentials were changed afterward.
- **Classification:** Needs Validation.
- **Severity:** Not assigned.
- **Potential impact:** If a seeded administrator account remains enabled with its seeded password, an external actor who knows the source defaults may authenticate with administrator privileges.
- **Recommended solution:** Ensure demo seeding is unavailable to production; provision unique credentials through a controlled secret/bootstrap process and require rotation before an account can be used.
- **Proposed validation:** Inspect deployment seeding history and production account records through the authorized operator; confirm whether any seeded account exists, is enabled, and has a rotated credential. Do not attempt login against production.

### SEC-003 — KYC documents use publicly visible storage

- **OWASP:** A01:2025 Broken Access Control; A02:2025 Security Misconfiguration. Additional file upload/storage check.
- **Applied skill rule:** `audit-outside-repo-controls`, `sec-broken-access-control`, and the skill’s File Uploads check.
- **Location:** [ProfileController.php](/C:/Users/97059/AutomataxAudit/app/Http/Controllers/Taxpayer/ProfileController.php:55) (accepted KYC image inputs) and [ProfileController.php](/C:/Users/97059/AutomataxAudit/app/Http/Controllers/Taxpayer/ProfileController.php:64) (writes to public disk); [TinApplicationController.php](/C:/Users/97059/AutomataxAudit/app/Http/Controllers/Taxpayer/TinApplicationController.php:97) (supporting document validation) and [TinApplicationController.php](/C:/Users/97059/AutomataxAudit/app/Http/Controllers/Taxpayer/TinApplicationController.php:115) (writes to public disk); [filesystems.php](/C:/Users/97059/AutomataxAudit/config/filesystems.php:41) (disk visibility and URL).
- **Evidence:** Identity photos, NID scans, utility bills, bank statements, and other application documents are stored on the `public` disk, configured with `visibility => public` and a `/storage` URL. Repository inspection cannot establish whether production links that disk into the web root, serves it through an object-store public ACL, or has another access-control layer. No unauthenticated file request was made.
- **Classification:** Needs Validation.
- **Severity:** Not assigned.
- **Potential impact:** If deployment exposes these paths publicly, anyone who obtains a document URL may retrieve sensitive identity and financial documents without application authorization.
- **Recommended solution:** Store taxpayer evidence on a private disk and serve it through an authenticated, ownership-authorized download endpoint or short-lived authorized URLs. If public storage is intentionally used, demonstrate an effective access control at the storage/proxy layer.
- **Proposed validation:** Review production storage link/bucket ACL and web-server rules, then use synthetic files in an isolated staging deployment to verify unauthenticated requests are denied. Never use real taxpayer documents for this check.

### SEC-004 — Resource authorization calls fail closed

- **OWASP:** A01:2025 Broken Access Control (authorization control availability).
- **Applied skill rule:** `audit-candidate-gate` and `audit-verdicts-severity` (a broken control that blocks every caller is hardening, not a confirmed access-control bypass).
- **Location:** [Controller.php](/C:/Users/97059/AutomataxAudit/app/Http/Controllers/Controller.php:5), [TinApplicationController.php](/C:/Users/97059/AutomataxAudit/app/Http/Controllers/Taxpayer/TinApplicationController.php:136), and the same controller’s edit, update, and destroy authorization calls (lines 148, 165, and 215).
- **Evidence:** The application base controller is an empty class and does not use Laravel’s `AuthorizesRequests` trait or define `authorize()`. The TIN controller calls `$this->authorize(...)` in show/edit/update/destroy. By source inspection, those requests will fail rather than provide the intended policy decision. No policy classes, gates, or registration were found in the inspected application providers. This prevents the resource actions from working; it does not provide an attacker access.
- **Classification:** Hardening.
- **Severity:** Not assigned.
- **Potential impact:** Taxpayers may receive server errors for these resource actions; authorization intent remains unimplemented, creating a risk that a later quick fix removes the check rather than adding a working ownership rule.
- **Recommended solution:** Restore a working Laravel authorization path compatible with Laravel 12, define ownership-aware policy behavior, and keep resource lookups scoped or authorized before serialization.
- **Proposed validation:** After approval, add isolated feature tests for owner and non-owner requests to show the owner is allowed and another taxpayer is denied. First verify policy discovery/registration and test database isolation.

### SEC-005 — Full taxpayer profile models are serialized to Inertia

- **OWASP:** A04:2025 Cryptographic Failures / sensitive data minimization; server-side Inertia data exposure check (R2 adapted to Inertia 2 and Vue).
- **Applied skill rule:** `sec-inertia-data-exposure` and `audit-candidate-gate`.
- **Location:** [ProfileController.php](/C:/Users/97059/AutomataxAudit/app/Http/Controllers/Taxpayer/ProfileController.php:21), [TinApplicationController.php](/C:/Users/97059/AutomataxAudit/app/Http/Controllers/Taxpayer/TinApplicationController.php:65), and [TaxpayerProfile.php](/C:/Users/97059/AutomataxAudit/app/Models/TaxpayerProfile.php:8).
- **Evidence:** Profile and application creation responses pass full Eloquent models as Inertia props. The profile model contains identity numbers, dates of birth, family names, addresses, KYC status/notes, metadata, and storage paths. The relevant routes are behind `auth` and `role:taxpayer`, and the profile lookup is scoped to the current user's ID. The affected taxpayer receives their own profile. No cross-user read path is established by this evidence.
- **Classification:** Hardening.
- **Severity:** Not assigned.
- **Potential impact:** More personal data than a particular view requires is placed in browser-visible Inertia page data, increasing exposure through browser history, screenshots, extensions, or accidental sharing.
- **Recommended solution:** Return explicit view-specific fields or a resource/DTO, omit fields not needed by that page, and apply appropriate private/no-store caching to sensitive pages where compatible with the user experience.
- **Proposed validation:** Inventory each page’s actual field needs and inspect Inertia responses using synthetic data; verify that only required fields are serialized and no secrets or unrelated taxpayer records appear.

## Coverage

| Area | Result |
|---|---|
| Authentication and sessions | Fortify/Jetstream integration, login limiter definitions, password hashing/casts, two-factor feature, logout/profile actions, and session cookie configuration inspected. Login and two-factor limiters are defined. Production session lifetime, secure cookie behavior, and active routes need deployment/runtime verification. |
| Authorization, roles, policies, IDOR | Web/API route groups, role middleware, role enum, controller ownership queries, model relations, policy/gate references, and bootstrap middleware inspected. Taxpayer routes have auth + role middleware; listing and profile queries are owner-scoped. No global application policy registration was found. The resource controller authorization defect is SEC-004; no cross-user disclosure was confirmed. |
| Mass assignment | User/Profile/TIN fillable fields and controller write paths inspected. Registration sets taxpayer role server-side; profile uses validated fields; TIN submission assigns ownership/status server-side then fills validated request data. No demonstrated mass-assignment boundary crossing found. |
| Validation and business logic | Profile and TIN validation rules inspected. TIN repeat-submission rule is SEC-001. No test submission was made. |
| SQL/command injection | Application search and reviewed query paths found no user-controlled raw SQL, dynamic raw ordering, shell execution, or unsafe deserialization patterns. Standard Eloquent bound query APIs are used in inspected paths. |
| XSS / Vue | Vue output uses escaped interpolation in inspected pages. `v-html` appears for static policy/terms content, static icon strings, and Fortify-provided QR/setup values. These sources were not shown to be attacker-controlled; no XSS confirmed. Review sanitization if any source becomes editable or user-controlled. React-only `dangerouslySetInnerHTML` checks were not applicable. |
| CSRF | Laravel web middleware is not modified to exclude CSRF routes in `bootstrap/app.php`; no custom exception list was found. Inertia Vue 1.3/Axios client path inspected. Runtime middleware behavior was not exercised. |
| Sensitive taxpayer data | Profile/application prop scope and model hidden fields inspected. Own-record data is intentionally shown; minimization is SEC-005. User serialization hides password, remember token, and two-factor secret/recovery fields. No real taxpayer records were read or included in evidence. |
| Uploads/storage | MIME/type/size validation is present for profile and application uploads. Sensitive documents use public storage; deployment exposure is SEC-003. No files were uploaded. |
| Secrets / configuration | `.env` is ignored and not tracked; `.env.example` is a template and was not treated as production configuration. APP_DEBUG defaults false in config, but production environment values, APP_KEY uniqueness, TLS, permissions, headers, and DB privileges cannot be established from this repository. No secret values were copied into this report. |
| Dependencies | Composer and npm lockfiles are tracked. Lockfile versions were read. `composer audit` and `npm audit` were not run, so known-vulnerability status is **Not Measured**. No dependency changes were made. |
| Errors/logging | Laravel logging configuration and empty exception customization callback inspected. No credential logging was found in reviewed app code. Production monitoring/alerting and safe error response behavior are not established. |
| Migrations/seeders | User, taxpayer profile, and TIN application schema and seeders inspected. Default seeder account concern is SEC-002. No destructive database action was executed. |

## Skill source and applied rules

- **Source:** `.agents/skills/laravel-owasp-security/SKILL.md`, installed source by AsyrafHussin, version 1.2.3, MIT; source metadata states Laravel 13.x/PHP 8.3+ and React/Inertia.js. Original files were left unchanged.
- **Supporting rules read:** `sec-broken-access-control`, `sec-cryptographic-failures`, `sec-injection-prevention`, `sec-xss-react-inertia`, `sec-csrf-protection`, `sec-security-misconfiguration`, `sec-authentication-rate-limiting`, `sec-inertia-data-exposure`, `audit-candidate-gate`, `audit-verdicts-severity`, `audit-outside-repo-controls`, `audit-prove-with-tests`.
- **Compatibility:** Applied OWASP checks as source-level concepts only where they fit Laravel 12/PHP 8.2, Inertia 2, Vue 3, and PHPUnit 11. Did not apply Laravel 13-only middleware/API examples, PHP 8.3+ features, React rules, or Inertia v3 client/history guidance.

## Limitations and validation plan

- Findings are from static source tracing; no endpoint requests, penetration tests, feature tests, database commands, uploads, or authentication attempts were run.
- `php artisan route:list --json` was attempted as instructed by the skill but did not complete during bootstrap and was interrupted. Route coverage therefore relies on checked-in route definitions and middleware registration; dynamically registered package routes were not enumerated.
- Test database isolation was not verified, so no tests were run. The existing `.env` was not read or disclosed.
- Production `.env`, seeded production data, web server/proxy, TLS and headers, filesystem/bucket ACLs, DB account privileges, CI secrets, and monitoring cannot be established from repository files.
- Dependency vulnerability scanning was not run. Recommended after approval/when network access is available: `composer audit --locked` and `npm.cmd audit --package-lock-only` (or `npm audit` in a permitted shell).
- After explicit approval for Phase 2, first verify the test database target and isolation without resetting any database; use synthetic data only. Then test SEC-001 and owner/non-owner resource authorization, inspect seeding/deployment and storage controls with the authorized operators, and record actual results. Do not test against production or shared taxpayer data.


## Final verification (2026-12-16)

Final isolated SQLite verification: original Unit/Feature suite excluding Audit tests passed (31 tests, 43 assertions, 0 failures/errors/risky, 4 conditional skips; exit 0). Complete active suite passed (52 tests, 225 assertions, 0 failures/errors/risky, 4 conditional skips; exit 0). The complete run includes corrected APP-001 duplicate-submission regression expectations. `npm.cmd run build` succeeded (Vite 7.1.10; 1,832 modules). See `docs/evidence/final-verification/` for raw outputs, exact exits, environment checks, and the five-skill re-audit. No MySQL or browser verification was performed. The isolated runner confirmed `.env` unchanged and removed its task-local files. Build regenerated the previously modified manifest; that generated change remains uncommitted.
