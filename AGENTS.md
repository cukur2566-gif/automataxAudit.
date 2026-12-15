\# AutomataxAudit – AI Agent Instructions



\## 1. Project Context



\- Project: AutomataxAudit

\- Framework: Laravel 12

\- PHP: 8.2

\- Frontend: Vue.js and Inertia.js

\- Database: MySQL

\- AI Coding Agent: OpenAI Codex

\- Working Branch: audit-improvements



\## 2. Objective



Audit an existing open-source Laravel application using five externally sourced skills, validate findings, implement justified improvements, and document measurable results.



\## 3. Required External Skills



Read the relevant SKILL.md and supporting rule files before performing each audit.



| Skill Path | Purpose |

|---|---|

| .agents/skills/laravel-owasp-security | Security audit |

| .agents/skills/laravel-performance-eager-loading | Performance audit |

| .agents/skills/laravel-database-optimization | Database audit |

| .agents/skills/laravel-best-practices | Code quality review |

| .agents/skills/laravel-testing | Testing and quality assurance |



Preserve the original external skill files and their attribution.



\## 4. Compatibility Rules



\- Verify the installed Laravel, PHP, Inertia, and testing framework versions.

\- Apply only compatible recommendations.

\- Do not introduce Laravel 13 or PHP 8.3+ features into this project.

\- Adapt relevant frontend security checks to Vue.js.

\- Do not apply React-specific rules to Vue components.

\- Use the existing PHPUnit or Pest version.

\- Read Blade-based skill references as text; do not execute them.

\- Do not upgrade dependencies without explicit approval.



\## 5. Phase 1 – Read-Only Audit



During the initial audit:



\- Do not modify application source code.

\- Do not modify routes, controllers, models, migrations, or frontend components.

\- Do not install additional dependencies.

\- Do not execute destructive database commands.

\- Do not modify the existing test suite.

\- Do not automatically fix findings.

\- Only create audit documentation and evidence files under docs/.

\- Inspect relevant skill references before applying their guidance.



\## 6. Audit Areas



\### Security



Review authentication, authorization, ownership checks, validation, mass assignment, file uploads, sensitive data exposure, dependencies, CSRF, XSS, and SQL injection.



\### Performance



Review N+1 queries, eager loading, pagination, unnecessary data loading, query counts, and response efficiency.



\### Database



Review migrations, indexes, foreign keys, relationships, transactions, concurrency, and data integrity.



\### Code Quality



Review controllers, models, routes, middleware, validation, error handling, duplication, maintainability, and architecture.



\### Testing



Review existing tests, coverage gaps, authentication scenarios, authorization scenarios, CRUD operations, and regression risks.



\## 7. Finding Classification



Classify findings as:



\- Confirmed: Supported by reproducible evidence.

\- Needs Validation: Requires additional investigation.

\- Hardening: Preventive improvement.

\- False Positive: Disproved through investigation.



Assign severity only to confirmed findings:



\- Critical

\- High

\- Medium

\- Low



Each finding must include:



1\. Unique finding ID.

2\. Finding title.

3\. Skill and rule applied.

4\. File path and line number.

5\. Description.

6\. Supporting evidence.

7\. Classification and applicable severity.

8\. Potential impact.

9\. Recommended solution.

10\. Validation method.



Never fabricate findings, test results, query counts, execution times, or security vulnerabilities.



\## 8. Phase 2 – Validation



Begin only after explicit approval.



\- Validate at least five candidate findings.

\- Attempt to disprove each candidate.

\- Document false positives and rejected recommendations.

\- Verify ownership and authorization controls.

\- Use an isolated test database.

\- Never run database-reset commands against the development database.

\- Use synthetic test data.

\- Record actual test results and evidence.

\- Prioritize confirmed findings by severity and impact.



\## 9. Phase 3 – Improvements



Begin only after explicit approval.



\- Fix at least five validated issues.

\- Make minimal, targeted changes.

\- Preserve existing functionality.

\- Follow the existing application architecture.

\- Add regression tests where appropriate.

\- Avoid unrelated refactoring.

\- Review every change using git diff.

\- Re-run relevant skills and tests after each improvement.



\## 10. Required Documentation



Create and maintain:



\- docs/SECURITY\_REPORT.md

\- docs/PERFORMANCE\_REPORT.md

\- docs/DATABASE\_REPORT.md

\- docs/CODE\_REVIEW\_REPORT.md

\- docs/TESTING\_REPORT.md

\- docs/IMPROVEMENTS.md



Store supporting evidence under:



\- docs/evidence/

\- docs/screenshots/before/

\- docs/screenshots/after/



Document the external skill sources, applied rules, limitations, validation results, and before-and-after comparisons.



\## 11. Measurement Rules



Record actual measurements where applicable:



\- Number of database queries.

\- Execution time.

\- Number of tests passed and failed.

\- Number of confirmed findings.

\- Number of resolved findings.

\- Pagination and data-loading behavior.



Use comparable datasets and environments for before-and-after measurements.



If a measurement cannot be performed, report it as Not Measured and explain why.



\## 12. Git Workflow



\- Work on audit-improvements.

\- Preserve the baseline-original branch.

\- Do not rewrite Git history.

\- Do not commit or push without explicit approval.

\- Keep commits focused and descriptive.

\- Never commit .env, credentials, real taxpayer data, vendor, or node\_modules.



\## 13. Final Quality Gate



Before declaring the assignment complete:



\- Verify all five external skills were applied.

\- Verify at least five findings were validated.

\- Verify at least five justified improvements were implemented.

\- Re-run relevant audits and regression tests.

\- Verify documentation matches actual results.

\- Report unresolved issues and limitations honestly.

