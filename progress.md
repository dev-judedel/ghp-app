# GHP Project — Progress & Known Gaps

**Last verified:** 2026-10-07 (ClaimStatusUpdated serialization fix verified; full suite 349 passed; prior Mailpit delivery is recorded in §14; real Gmail delivery remains unverified)
**Companion documents:** `BRD.md` (requirements, business rules, gap register G-01…G-31) and `task.md` (work log and prioritized backlog).

This file answers one question: **what is the actual current state of the GHP project, and what is missing?** The live Laravel code is the source of truth; where an older document disagreed with the code, the document was changed, not the code (one tiny UI fix excepted — see §9).

**Status labels:** **Implemented** · **Partially Implemented** · **Not Implemented** · **Removed** · **Pending Business Decision** (behaviour exists or is absent, but the owner has not decided what it *should* be — the code was deliberately left alone) · **Needs Verification** (cannot be confirmed from source alone).

**Test evidence — read this first.** After the Gmail configuration and serialization fix, the full Laravel suite passed: **349 passed, 0 failed** (1,268 assertions). `ClaimNotificationTest`: **23 passed**. All 75 routes remain registered. Added regression checks cover a note value, explicit null, old payloads omitting the property, and queued processing via Laravel's array mail transport. An isolated SQLite workflow previously delivered a queued notification through the database worker to Mailpit, before Gmail became the configured transport. Gmail settings and the database queue are configured, but no real Gmail delivery has been performed. The 21 existing failed jobs remain untouched; none were retried or deleted.

**2026-10-07 security hardening pass:** Confirm dialogs now use JSON-safe strings instead of raw Blade-inserted values, dependent creation rejects exact duplicates before save, CSV exports neutralize spreadsheet formula triggers, and the shared email validation rule is now consistently applied to member/user/profile submissions. This was validated by the full Laravel test suite (336 passed, 0 failed) after the changes.

**2026-10-07 low-risk cleanup pass:** Expanded the admin Data Quality report to flag invalid member-org assignments, duplicate member records, and inconsistent reimbursement/payment states; made the database seeder idempotent; ensured deleting a user also removes their profile photo file; no favicon issue or redundant UI cleanup required after review.

---

## 1. Snapshot — modules and current status

| Area | Status | Evidence / notes |
| --- | --- | --- |
| Staff authentication (throttled login, inactive-account block, mid-session logout) | Implemented | `AuthenticatedSessionController`, `EnsureUserIsActive`, `throttle:5,1` in `routes/web.php`; `UserManagementTest` |
| Password reset (forgot password) | Implemented | `Auth\PasswordResetController`, routes `password.*`, Laravel reset notification, views, `PasswordResetTest`. Local SMTP is configured for Gmail using credentials from `.env`; real delivery still needs verification |
| Roles / RBAC (5 roles) | Implemented | Route middleware + Form Request `authorize()` + Blade checks; no Laravel Policies. See §3 |
| Profile (name, email, photo, password) | Implemented | Dedicated `/profile` page with separate profile and password sections; `ProfileController`; `ProfileTest` |
| User management | Implemented | Admin only; dedicated create/edit pages; last-admin and self-protection rules; `UserManagementTest` |
| Members: create / edit / profile | Implemented | Dedicated `/members/create` and `/members/{member}/edit`; Records Staff + Admin; auto code `ALSC-######`; `MemberManagementTest`, `MemberRecordsAccessTest` |
| Members: duplicate prevention | Implemented | Hard block on duplicate code/email; name(+birthdate) warning with confirm-to-proceed (`MemberDuplicateChecker`) |
| Members: activate / deactivate | Implemented | Per-member button on the profile (Admin) with required resignation date; bulk buttons on the list. **Bulk deactivate still skips the resignation date (G-03)** |
| Members: CSV import | Implemented | "Import CSV" links to `/members/import`; template and result summary remain; `MemberImportTest` |
| Divisions & Departments | Implemented | One unified page `organization.index` ("Departments & Divisions"), Admin + Records Staff; in-use delete guards; `DepartmentManagementTest`, `DivisionManagementTest`, `DivisionAuditAndGuardsTest` (passed, 2026-10-06) |
| Benefit-period engine | Implemented | `BenefitAccrualService`; daily command; manual/bulk generation; dedicated Data Quality correction page at `/benefit-periods/{benefitPeriod}/edit`; duplicate generation blocked. Accrual rule awaits owner sign-off (G-16); scheduler trigger Needs Verification (G-14) |
| Benefit-period receipt (print + PDF) | Implemented — verified by test run (2026-10-06) | `BenefitPeriodReceiptController`, routes `members.benefit-periods.receipt[.pdf]`, `benefit-periods/*.blade.php`, buttons in the member page modal, `BenefitPeriodReceiptTest`. Read-only; logged as `receipt_viewed` / `receipt_downloaded`. See §4 |
| Reimbursements: record / edit / void / unvoid, duplicate-OR block | Implemented | Dedicated create/edit pages; confirmation/reason prompts remain compact dialogs; `ReimbursementController`, `StoreReimbursementRequest` |
| **Claim workflow** Draft → Submitted → Under Review → Approved / Rejected → For Payment → Paid | **Implemented** | See §2 |
| Payments | Implemented | Dedicated payment page; `PaymentController`, `Payment`, unique per reimbursement, `payment` activity log. `PaymentTest` |
| Member contributions ledger | **Removed** (2026-10-06) | Employee GHP contributions are deducted through payroll, so the app no longer records them. Controller, model, request, views, routes and tests were removed; the `member_contributions` table is dropped by migration `2026_10_06_110000_drop_member_contributions_table`. See §12 |
| Manual GHP amount adjustment / revert | Implemented | Not transactional, not activity-logged (G-05, G-15) |
| Reports (Annual GHP, Reimbursements, MDR) | Implemented | PDF/CSV; Viewer/Management can download any MDR (G-07) |
| Dashboard | Implemented | Member counts plus a role-aware claims work queue (awaiting review, drafts, awaiting payment) |
| Activity log | Implemented | Spatie: Member, Dependent, Reimbursement, BenefitPeriod, User, Division, Payment, auth events, receipt access. Old `contribution` entries from the removed ledger are kept as history. **Not** logged: Department, BenefitAmountAdjustment (G-15) |
| Data Quality | Implemented | Admin only; detection + dedicated benefit-period correction page |
| Email notifications | Implemented; Gmail SMTP configured, delivery pending verification | Queued claim-status email for Submitted, Under Review, Approved, Rejected, For Payment, Paid, Voided and Un-voided; active, role-eligible recipients with valid email addresses are selected, and the actor is excluded; step notes are included. Gmail credentials come from `.env`; the database queue needs a running worker. Prior Mailpit delivery was verified before the transport switch. See §§13–15 |
| Member self-service portal | Not Implemented | `users` has no `member_id`; all five roles are staff |
| Public API | Not Implemented | No `routes/api.php` |
| Member export | Removed | Leftovers only in `_removed-by-claude/` |
| Groups / Employers | Removed | Removal migration `2026_09_21_110000` |

---

## 2. Claim workflow — verified from code

**States** (`Reimbursement::STATUSES`): `draft`, `submitted`, `under_review`, `approved`, `rejected`, `for_payment`, `paid`, plus the terminal `legacy` (shown as "Imported").

**Allowed transitions** (`Reimbursement::canTransitionTo()`): draft → submitted · submitted → under_review · under_review → approved | rejected · approved → for_payment · rejected → draft | submitted (resubmit) · for_payment → paid. `paid` and `legacy` have no transitions. Anything else is refused with a validation error on `status` (shown as a red banner by the layout), and the claim does not change.

**Who can do what** (`routes/web.php`):

| Action | Route | Roles |
| --- | --- | --- |
| File / edit / void a claim | `members.reimbursements.store/update/void` | Administrator, Claims Staff |
| Submit, start review, approve, reject | `…/submit`, `/review`, `/approve`, `/reject` | Administrator, Claims Staff |
| Unvoid | `…/unvoid` | Administrator only |
| Queue for payment | `…/for-payment` | Administrator, Finance Staff |
| Record payment (claim → paid) | `members.payments.store` | Administrator, Finance Staff |

Administrator and Claims Staff pass the same checks, so **one person can submit, review and approve the same claim (G-28 — Pending Business Decision)**.

**Fund impact** (`BenefitAccrualService::calculate()` → `Reimbursement::scopeCountingAgainstFund()`): voided claims, **Draft** and **Rejected** claims do not reduce the member's balance; Submitted, Under Review, Approved, For Payment, Paid and Imported claims do. Every status change refreshes the current benefit period in the same transaction. **G-01 is therefore resolved in code.**

**Payments:** a payment must be for an approved or queued claim, exactly one payment per claim, amount ≥ 0.01 and ≤ the claim amount; paying an *approved* claim queues it first (this used to 500). A **partial payment still marks the claim Paid and tracks no remaining balance (G-31 — Pending Business Decision)**; `PaymentTest` asserts this behaviour.

**Imported claims:** `ghp:import-legacy` now writes `legacy` status; a one-off migration converts old untouched drafts (see G-27).

**UI:** all controls live in the Reimbursements card of `members/show.blade.php`, gated by `canManageClaims()` / `canManageFinances()`; the Reject control opens a modal that collects the reason. Each status badge (dashboard work queue and member page) explains itself in a hover/focus tooltip (`components/claim-status.blade.php`, styles `.status-tip` in `public/css/app.css`); the old collapsible "What do the claim statuses mean?" panel was removed.

**Audit:** every status change is a `reimbursement` activity-log entry; each payment is a `payment` entry.

---

## 3. RBAC — as implemented

| Role | Can do |
| --- | --- |
| **Administrator** | Everything, including Users, Activity Log, Data Quality, benefit-period correction, member status, bulk actions, CSV import, generate benefit periods, unvoid, delete dependent, revert adjustment |
| **Claims Staff** | View members; file/edit/void claims; submit/review/approve/reject; add/edit dependents; receipts; reports |
| **Finance Staff** | View members; manual GHP amount adjustment; queue for payment; record payments; receipts; reports |
| **Records Staff** | View members; create/edit member core info; manage Departments & Divisions; receipts; reports |
| **Viewer / Management** | Dashboard, Profile, Reports (including every Member Data Record PDF — G-07). Cannot open Members pages or receipts |

Receipt routes use the same role group as `members.show` (Administrator, Claims, Finance, Records) and scoped route binding, so a period that is not the URL member's returns 404.

---

## 4. Benefit-period receipt

Print view (`/members/{member}/benefit-periods/{period}/receipt`, add `?print=1` to open the print dialog) and PDF (`…/receipt/pdf`, file `benefit-period-BP-000123.pdf`) show the same stored values: reference no., member, type, division/department, start/end date, status (same date rule as the member page), record-created date, GHP amount / used / available, and who generated it and when. No new package (dompdf already installed). Reference numbers are derived from the row id (`BP-` + 6 digits) because `benefit_periods` has no code column. The browser's print dialog cannot be observed, so the print page is logged as **opened**, never as printed. Nothing is written to Benefit Period, member, claim or payment data (asserted by `BenefitPeriodReceiptTest`).

---

## 5. The ten candidate "out of scope" features — current status

| # | Feature | Status | Evidence |
| --- | --- | --- | --- |
| 1 | Claim submission / review / approval / rejection | **Implemented** | §2 |
| 2 | Payment / disbursement | **Implemented** (partial-payment rule pending — G-31) | `PaymentController`, `StorePaymentRequest`, `payments` migration, UI |
| 3 | Member contributions ledger | **Removed** | Employee contributions are deducted through payroll; see §12 |
| 4 | Member self-service portal | **Not Implemented** | No `member_id`, no member role |
| 5 | Forgot password | **Implemented** | `PasswordResetController`, `PasswordResetTest` |
| 6 | Email notifications | **Implemented; Gmail SMTP configured, delivery pending verification** | `ClaimStatusUpdated` queues mail for claim workflow transitions; role-based active recipients, actor excluded, invalid email addresses skipped with a warning, step note included, GHP template. Password reset uses Laravel's built-in notification. Gmail credentials come from `.env`; database queue worker required. Prior Mailpit delivery is historical verification |
| 7 | Division management screen | **Implemented** | `organization.index`, `DivisionController` |
| 8 | Member export | **Removed** | `_removed-by-claude/` only |
| 9 | Groups / Employers | **Removed** | removal migration |
| 10 | Public API | **Not Implemented** | no `routes/api.php` |

---

## 6. Gap register — verified 2026-10-06

Full evidence and recommendations are in `BRD.md` §15.

| ID | Gap | Status now |
| --- | --- | --- |
| G-01 | Fund counted claims regardless of status | **Resolved in code** (status-aware; `ClaimFundImpactTest` passed 2026-10-06) |
| G-02 | No payment tracking | **Resolved** |
| G-03 | Bulk deactivate skips resignation date; bulk activate leaves a stale one | **Open** (single-member path now has a screen, G-25) |
| G-04 | Special legacy/CSV amounts overwritten unless flagged manual | **Open — Needs Verification** against real data |
| G-05 | Amount adjustment not transactional / not logged | **Open** |
| G-06 | Back-dated reimbursements refresh only the current period | **Open — Pending Business Decision** |
| G-07 | Viewer/Management can download any MDR | **Open — Pending Business Decision** |
| G-08 | Member email cannot be corrected | **Open** |
| G-09 | No session invalidation on password change; min-8-only rule | **Open** (reset flow now exists) |
| G-10 | Old `viewer` accounts migrated to `records_staff` | **Needs Verification** (database query required) |
| G-11 | Claims allowed for inactive / no-deduction-start members | **Open — Pending Business Decision** |
| G-12 | Dashboard reimbursement count includes voided and imported rows | **Open** (low) |
| G-13 | Dead / orphaned files | **Open** (see `task.md`) |
| G-14 | Scheduler dependency; no CI | **Needs Verification** |
| G-15 | Audit-log coverage gaps | **Partially resolved** — Division, Payment, receipt access now logged; Department, BenefitAmountAdjustment, report downloads still not |
| G-16 | Accrual "enrolled by the 15th" rule unconfirmed | **Open — Pending Business Decision** |
| G-17 | Dependent relation is free text | **Open** |
| G-18 | Division handling / typo creates divisions | **Resolved** (`resolveDivisionId()` removed; Division chosen from a validated dropdown) |
| G-19 | `benefit_ledger` unused by app logic | **Open** |
| G-20 | Documentation drift | **Resolved by this synchronization** |
| G-21 | Profile link / accessors missing | **Resolved** |
| G-22 | Department endpoints had no UI | **Resolved** |
| G-23 | `api/*` JSON rendering vestige | **Open** (cosmetic) |
| G-24 | CSV import had no screen | **Resolved** |
| G-25 | Single-member deactivate had no screen | **Resolved** |
| G-26 | Add Member form required a code the backend treats as optional | **Resolved 2026-10-06** (`required` removed from the input) |
| G-27 | Legacy reimbursements defaulted to `draft` | **Resolved in code** — importer sets `legacy`; backfill migration covered by `ClaimFundImpactTest` (passed) and applied to this database and verified (2026-10-06: after `php artisan migrate`, counts were 2 approved / 1 draft / 1 legacy; the one pre-cutoff untouched draft became `legacy`) |
| G-28 | No separation of duties in claim workflow | **Open — Pending Business Decision** |
| G-29 | Approved/paid claims can still be edited or voided | **Open — Pending Business Decision** |
| G-30 | Rejection reason not enforced by the backend | **Open — Pending Business Decision** |
| G-31 | Partial payment marks claim Paid, no balance tracking | **Open — Pending Business Decision** |
| G-32 | *New:* `ghp:import-legacy --fresh` runs PostgreSQL-only `TRUNCATE … RESTART IDENTITY CASCADE` on the default connection, and `CASCADE` would also empty `payments` | **Open — found in this review, not fixed** (command is unused here; fix before anyone runs it with `--fresh`) |

---

## 7. Open owner decisions

| Decision | Why it matters |
| --- | --- |
| Separation of duties (G-28): may the person who reviewed a claim also approve it? | Today one Claims Staff user can run a claim from Draft to Approved |
| Locking (G-29): may an approved/paid claim be edited or voided? | Today Edit/Void stay available on every non-voided claim, even Paid |
| Rejection reason (G-30): required? | UI collects one; backend accepts none and stores a default |
| Partial payments (G-31): allowed? If so, track the remainder? | Today any amount up to the claim marks it Paid |
| Which statuses should count against the fund (G-01 fix)? | Implemented as: Draft and Rejected do not count; everything from Submitted counts. Confirm this is what the business means |
| Accrual rule and special-amount behaviour (G-16, G-04) | Directly affect fund balances |
| MDR visibility for Viewer/Management (G-07) | Personal data |
| Back-dated claims and claims for inactive members (G-06, G-11) | Balance correctness |
| Claim-status email notifications | **Implemented; Gmail SMTP configured, real delivery unverified** (see §§1, 5, 13–15; BRD FR-044); database queue worker must be running; member portal and public API remain unimplemented and require separate scope decisions |

---

## 8. Test status

| Item | Status |
| --- | --- |
| Latest full run in this workspace | **349 passed, 0 failed (1,268 assertions)** after Gmail configuration and the notification serialization fix |
| Earlier baseline full run | **314 passed, 1056 assertions, 0 failed** (owner, 2026-10-06, before this form audit) |
| Previously unverified tests | `BenefitPeriodReceiptTest`, `ClaimFundImpactTest`, `ClaimWorkflowUiTest`, `PaymentTest`, `DivisionAuditAndGuardsTest` — all pass in the current full run |
| Claim notification refinement (2026-10-07) | **Verified before Gmail transport switch.** `ClaimNotificationTest`: 19 passed; full suite: 345 passed, 0 failed. Mailpit delivery and failed-SMTP behavior were verified before Gmail was configured. See §§13–15 |
| ClaimStatusUpdated serialization fix (2026-10-07) | **Verified.** Focused suite: 23 passed; full suite: 349 passed, 0 failed. Tests cover both note values, an omitted legacy property, and queued mail processing without Gmail. Existing 21 failed jobs were not retried/deleted. See §16 |
| `php artisan route:list --except-vendor` | Passed; includes dedicated GET routes for forms |
| `php artisan view:cache` | Passed; all Blade templates compiled |
| `php artisan migrate:status` | All migrations then present showed Ran. `2026_10_06_100000_backfill_legacy_reimbursement_status` was missing on first check (2026-10-06), then applied via `php artisan migrate` and verified by the owner's status counts (2 approved / 1 draft / 1 legacy; output pasted by the owner) |
| `npm run build` | Passed; Vite emitted only an informational warning about optional `fontaine` |
| Browser check — claim status tooltips | Confirmed by the owner on 2026-10-06 (hover, keyboard focus, phone-width, voided row; not observed by the reviewer) |
| Browser checks — other pages | None performed (NOT VERIFIED): Departments & Divisions page, receipt print/PDF, claim workflow buttons |

Known untested areas: `AmountAdjustmentController` success paths and transaction behaviour, back-dated reimbursements, `ghp:auto-generate-benefit-periods`, `ghp:import-legacy`, profile photo upload/removal, report PDF/MDR endpoints.

---

## 9. What this synchronization changed

- **Documents rewritten:** `progress.md`, `task.md`, `BRD.md`; `profile_features.md` corrected (stale role names and "no password reset" statement).
- **Code changed (one line):** `resources/views/members/index.blade.php` — removed the `required` attribute from the Add Member **Member code** input and added a placeholder, so the form matches the backend and `task.md` (blank code → auto-generated). No test covers the HTML attribute.
- **Not changed:** every business rule. G-28…G-31 were verified still present and left as Pending Business Decisions.
- **UI change — claim status tooltips (UI only):** removed the "What do the claim statuses mean?" `<details>` panel from `members/show.blade.php` and the unused `.status-help` CSS; `<x-claim-status>` now shows a short explanation on hover, keyboard focus or tap for Draft, Submitted, Under Review, Approved, Rejected, For Payment, Paid, Imported and Voided (the Voided marker beside the OR number now uses the same component). No workflow, permission, calculation or database change. New test file `ClaimStatusTooltipTest` — passed (4 tests, 57 assertions; the first run exposed a faulty assertion in the test itself, since fixed). Browser check of desktop/mobile layout — confirmed by the owner on 2026-10-06.
- **README.md:** left as is (stock Laravel README; it makes no project claims).

## 10. Verification log — 2026-10-06

**Read in full or in the relevant part from live code:** `routes/web.php`, `User`, `Reimbursement`, `Payment`, `MemberContribution`, `BenefitPeriod`, `Division`, `BenefitAmountAdjustment`, `ReimbursementController`, `PaymentController`, `MemberContributionController`, `DashboardController`, `MemberBulkActionController`, `AmountAdjustmentController`, `ProfileController`, `BenefitPeriodReceiptController`, `ReportController`, `BenefitAccrualService`, `ImportLegacyGhpData`, the Store/Update Department, Division, Reimbursement, Payment and Void requests, the legacy-status backfill migration, `layouts/app.blade.php`, `members/show.blade.php`, `members/index.blade.php` (first ~230 lines), the receipt and organization views, and the test files `ClaimFundImpactTest`, `ClaimWorkflowUiTest`, `PaymentTest`, `MemberContributionLedgerTest`, `DivisionAuditAndGuardsTest`, `ReimbursementWorkflowTest`, `DepartmentManagementTest`, `DivisionManagementTest`, `BenefitPeriodReceiptTest`.

**Not re-opened this time (earlier findings carried forward):** the remaining Form Requests, `MemberController`, `MemberCsvImportService`, `UserController`, `DataQualityController`, the remaining views and tests, `bootstrap/app.php`, config files, `.github/`, and the root files `tmp`, `__tmp/`, `phpunit.error.log`.

This was the verification record for the earlier 2026-10-06 synchronization. For the subsequent modal-to-page audit, see §11: tests, artisan route listing, and the asset build were run; the browser, `.env`, and live database were not accessed.

## 11. Modal-to-page form audit — 2026-10-06

**Converted to dedicated pages:** member create/edit and CSV import; user create/edit; reimbursement create/edit; payment record; member contribution; manual GHP amount adjustment; division and department create/edit; benefit-period correction; and profile/password updates (separate sections on the existing profile page). Existing POST/PUT routes, Form Requests, role checks, audit behavior, and financial calculations remain authoritative.

**Intentionally retained:** member-list filters; read-only benefit-period details; three-field dependent add/edit; the one-date member deactivation prompt; and one-field reimbursement reject/void reason prompts. User activation/deactivation/deletion confirmations remain small browser confirmation prompts. These dialogs are limited to filtering, information, short confirmations, or quick actions.

**UX and feedback:** dedicated forms have titles, cancel/back links, logical card sections, field-level validation errors and flashed page alerts; old input remains available through Laravel redirects. Forms marked for submission feedback disable their submit button and change the label while the request is in progress. No benefit, reimbursement, payment, contribution, or other financial calculation was changed.

**Checks:** the full Laravel suite passed (335 tests, 0 failures); `php artisan route:list --except-vendor` succeeded; `npm run build` succeeded. Browser/responsive interaction and a live database workflow were not exercised. `_removed-by-claude/` and generated Blade cache files were treated as non-live/historical and were not edited.

*(Update, 2026-10-06: the member contribution page listed above was later removed with the whole Contributions Ledger — see §12.)*

## 12. Contributions Ledger removed — 2026-10-06

**Why:** employee GHP contributions are deducted automatically through payroll, so Finance/Admin staff should not record individual contributions by hand. Nothing replaces the ledger.

**Removed:** the Contributions card and "Record contribution" page on the member profile; routes `members.contributions.create` and `members.contributions.store`; `MemberContributionController`, `StoreMemberContributionRequest`, `MemberContribution` model and factory, `contributions/create.blade.php`; `Member::contributions()`; `BenefitAccrualService::contributionTier()` (only the ledger used it); the contributions section of the Benefit Period receipt (print and PDF); the "Total contributions" card and contribution lines of the member Financial history; tests `MemberContributionTest` and `MemberContributionLedgerTest`, plus the contribution cases in `BenefitPeriodReceiptTest`, `BenefitAccrualServiceTest` and `DedicatedFormPagesTest`. Removed files were moved to `_removed-by-claude/`.

**Database:** new migration `2026_10_06_110000_drop_member_contributions_table` drops `member_contributions`. **Any contribution rows already recorded are deleted — back them up first if they matter.** The original create migration is left in place so migration history stays intact. `down()` recreates the empty table only.

**Kept on purpose:** old `contribution` rows in the activity log (history is not deleted; their link to the removed model is cleared by the migration so the Activity Log keeps loading). The benefit-period engine, GHP amount (3,600 / 4,200), dependents, claims, payments, balances and reports were not changed. The word "contribution" also remains in `activity-changes.blade.php` field labels (so old log entries read clearly), the migration files, and these documents.

**Checks:** edits were made by file inspection only. Run `php artisan migrate`, `php artisan test`, `php artisan route:list --except-vendor` and `npm run build` and record the results here.

**Re-inspection (2026-10-06):** a second read-only sweep of routes, models, controllers, services, requests, factories, migrations, every Blade view, `app.css`, the importer, seeder, tests and docs found no live reference to the ledger left; the empty `resources/views/contributions/` folder was moved to `_removed-by-claude/`. **Run `php artisan migrate` before opening the Activity Log:** until the migration clears the link, old `contribution` log rows point at the deleted model class and the Activity Log page can error when it loads their subject. Still unconfirmed (nothing was executed): the migration on the real database, the test suite, `route:list` and the front-end build after the removal.

## 13. Claim notification refinements — 2026-10-07

**Audit finding → change** (owner decisions applied; existing `ClaimStatusUpdated` architecture kept, nothing duplicated):

| Gap found | Change |
| --- | --- |
| Remarks entered at Submit / Review / Approve / For Payment / Paid never reached the email (controllers did not pass `$note`) | The note is now passed from `ReimbursementController` (step remarks, void reason) and `PaymentController` (payment remarks the user typed) |
| Unvoid sent nothing although Void did | New `unvoided` event ("Un-voided") to active Administrator + Claims Staff, sent after `unvoid()` commits |
| The person who performed the action was also emailed | `recipientsForEvent($event, ?User $actor)` excludes the actor; nobody is emailed if the actor was the only eligible recipient |

**Queue:** database queue kept (`QUEUE_CONNECTION=database`). Local development now uses Gmail SMTP; see §15. A worker must be running (`php artisan queue:work`; `composer dev` starts `queue:listen`). The existing `jobs` and `failed_jobs` tables and `database-uuids` failure driver are in use.

**Recipient safety:** inactive users, users outside the event's roles, the actor and syntactically invalid email addresses are excluded. Invalid addresses are logged with user id and event (not the address). Role matching continues to use canonical role values; legacy role strings are a separate data-migration concern (G-10).

**Verification before transport switch:** `ClaimNotificationTest` and the full Laravel suite passed. An isolated SQLite end-to-end check delivered a Submitted event through the database queue worker to Mailpit over SMTP. A second check used a closed local SMTP port; the failed job was recorded and the committed claim status remained Submitted. See §14.

## 14. Previous Mailpit delivery test — 2026-10-07

- Mailpit on `127.0.0.1:1025` with inbox at `http://127.0.0.1:8025` was used for the isolated SMTP/queue check before the Gmail switch. Mailpit is no longer the configured transport.
- The isolated test confirmed delivery of a queued Submitted notification and successful queue cleanup. A separate closed-SMTP test recorded a failed job without rolling back the committed claim status.
- The existing queue migration creates `jobs`, `job_batches`, and `failed_jobs`; the configured failed-job driver is `database-uuids`.

## 15. Gmail SMTP transport — configured 2026-10-07

- Local `.env` and `.env.example` target Gmail SMTP (`smtp.gmail.com:587`) with `MAIL_SCHEME=smtp`. Credentials and sender address come from `.env`; `.env.example` leaves them blank, and `.env` remains ignored by Git.
- This Laravel 13 configuration uses `MAIL_SCHEME`; the legacy `MAIL_ENCRYPTION` variable is not consumed. Symfony Mailer uses STARTTLS for SMTP on port 587.
- The database queue and failed-job mechanism are unchanged. Run `php artisan queue:work` for delivery; `composer dev` starts `queue:listen`.
- Real Gmail inbox delivery is unverified. Use a Google App Password (never the normal account password), enter it directly into `.env`, clear cached configuration, start the worker, and verify a controlled message reaches an intended recipient.
- **Direct SMTP check, 2026-10-09 (owner-run terminal output):** a one-off temporary test command (not part of the app; to be deleted) first failed Gmail authentication with `534 5.7.9 Application-specific password required` (a normal password was in `MAIL_PASSWORD`). After the owner replaced it with a Google App Password, the Gmail SMTP server **accepted** a test message, so SMTP authentication and the connection on port 587 are verified. **Not yet confirmed:** arrival in an inbox (the recipient used was a placeholder address) and the queued claim-notification path through a running worker to Gmail.
- Root cause: Laravel's `SerializesModels::__unserialize()` only restores keys included in the serialized property array. The old failed payloads omitted `note`, leaving the promoted typed property uninitialized; its `= null` default is a constructor-parameter default, not a reflected property default (`ReflectionProperty::hasDefaultValue()` is false).
- `ClaimStatusUpdated::__unserialize()` now delegates to Laravel and initializes a missing/null note to `null`, preserving supplied note values and safely rendering old-shaped payloads. Tests exercise a value, explicit null, an omitted key, and a restored queued notification handled through Laravel's array mailer.
- The 21 historical failed jobs remain untouched. No jobs were retried or deleted; any future retry should be considered separately now that missing-note payloads have a fallback.
