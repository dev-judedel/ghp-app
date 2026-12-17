# GHP Project — Task & Implementation Log

Tracks what has been built, fixed, and what is still open. It was synchronized with the live code and the modal-to-page form audit on **2026-10-06**. Companion documents: `progress.md` (current state and gap register) and `BRD.md` (requirements).

**Last updated:** 2026-10-07 (Gmail SMTP configured locally; real Gmail delivery not yet verified)

**Status labels:** **Completed** · **In Progress** · **Pending** · **Needs Verification** · **Not Implemented** · **Blocked** · **Pending Business Decision** (behaviour is undecided; code intentionally left unchanged).

> **Test evidence.** After the Gmail configuration and notification serialization fix, the full Laravel suite passed: **349 passed, 0 failed; 1,268 assertions**. `ClaimNotificationTest`: **23 passed**, including serialization with note/no note, an old payload omitting `note`, and queued processing through Laravel's array mailer. An isolated SQLite workflow previously delivered a queued notification through the database worker to Mailpit; real Gmail delivery is unverified. The 21 existing failed jobs remain untouched; none were retried or deleted. The existing migration/status verification below remains historical owner-reported evidence for the live database.
>
> **2026-10-06 (UI only) — claim status tooltips: Completed; automated tests passed and browser check confirmed by the owner.** The "What do the claim statuses mean?" panel on the member page was removed; every status badge (`<x-claim-status>`, used on the member page and the dashboard work queue) now explains itself on hover / keyboard focus / tap, including a Voided badge. Files: `components/claim-status.blade.php`, `members/show.blade.php`, `public/css/app.css`, new `tests/Feature/ClaimStatusTooltipTest.php`.

---

## 1. Setup checklist — run these

```bash
php artisan migrate        # applies 2026_10_06_100000_backfill_legacy_reimbursement_status (applied and verified, 2026-10-06) and 2026_10_06_110000_drop_member_contributions_table (drops the removed Contributions Ledger table — back up member_contributions first; NOT yet run)
php artisan storage:link   # only if profile photos do not display
php artisan config:clear   # never run config:cache in local/dev (see §2.14)
php artisan test           # latest full run 2026-10-07: 345 passed, 0 failed
```

After migrating, check the data (verified 2026-10-06 by the owner: 2 approved / 1 draft / 1 legacy):
`SELECT status, COUNT(*) FROM reimbursements GROUP BY status;` — historical receipts should now read `legacy`, not `draft`.

Composer: `barryvdh/laravel-dompdf` and `spatie/laravel-activitylog` are the only non-framework runtime packages; no new package was needed for any feature below.

---

## 2. Completed work

### 2.1 Profile page — **Completed**
Any user can edit name/email/photo and change their password. Both forms appear as separate sections on the existing `/profile` page, not modal dialogs. `ProfileController`, `UpdateProfileRequest`, `UpdatePasswordRequest`, `profile/edit.blade.php`; tests: `ProfileTest`.

### 2.2 Member search bug — **Completed**
`ilike` (Postgres-only) replaced with `like`. Tests: `MemberSearchTest`. `phpunit.xml` uses SQLite in-memory (as of the 2026-09-29 verification); the old note about switching tests to MySQL is obsolete. `/` redirects to the dashboard when signed in and shows the login page for guests.

### 2.3 User management — **Completed**
Email validation (RFC + MX, skipped under `testing`), auto user code `ALSC-######`, active/inactive accounts with mid-session logout (`EnsureUserIsActive`), self and last-admin protections. Administrator create/edit forms are dedicated pages (`/users/create`, `/users/{user}/edit`); activation, deactivation and deletion confirmations remain short inline/browser confirmations. Tests: `UserManagementTest`.

### 2.4 Member management — **Completed**
Email required on create; member code auto-generated when blank; dedicated `/members/create` and `/members/{member}/edit` pages; status handled by a dedicated endpoint; bulk activate/deactivate/generate. Per-member **Deactivate** (one-date prompt) and **Reactivate** remain on the member profile. Shared helpers: `UniqueCodeGenerator`, `HasEmailRule`. Tests: `MemberManagementTest`, `MemberDeactivationTest`, `MemberEditStatusBypassTest`, `MemberFilterPersistenceTest`.

### 2.5 CSV member import — **Completed**
Admin "Import CSV" button links to `/members/import`, with template download and a result summary (created / skipped with reasons). `MemberImportController`, `MemberCsvImportService`. Tests: `MemberImportTest`. (G-24 resolved.)

### 2.6 Divisions & Departments — **Completed** (rebuilt 2026-10-06)
The separate Departments and Divisions pages were merged into one **Departments & Divisions** page (`organization.index`, Administrator + Records Staff); create/edit use dedicated division and department pages. Division → Department hierarchy; validated Division dropdown; duplicate checks; in-use delete guards; guarded department moves; legacy departments without a division appear under "Unassigned". `GET /departments` and `/divisions` redirect to the unified listing. `Division` writes to the activity log. The full test suite, including `DepartmentManagementTest`, `DivisionManagementTest` and `DivisionAuditAndGuardsTest`, passed in this workspace.

### 2.7 Removed features — **Completed**
Member export removed (`_removed-by-claude/`); the `StreamsCsv` trait stays for report CSVs. Groups/Employers module removed by migration `2026_09_21_110000`.

### 2.8 Audit pass 2026-09-22 — **Completed**
Login throttle `throttle:5,1` added (the old "no login throttling" known issue is closed); N+1 on the member activity feed fixed; `.card-head` wrapping fixed; unused `admin` middleware alias removed (class file `EnsureUserIsAdmin` remains, unused). Accrual-rule validation was impossible (no legacy data) → see §3 G-16.

### 2.9 Data Quality tests — **Completed**
`DataQualityTest` (13 tests). `ghp:import-legacy` remains untested (needs a live legacy Postgres connection).

### 2.10 Login redirect — **Completed**
Login always lands on the dashboard (no `intended()`).

### 2.11 RBAC for Claims, Finance and Records Staff — **Completed**
Three layers kept in step (routes, Form Request `authorize()`, Blade): `canManageClaims()`, `canManageFinances()`, `canManageMemberRecords()`. "Undo" actions stay admin-only (unvoid, delete dependent, revert adjustment). The role formerly called `viewer` / `member_records_staff` is now **`records_staff`** (migrations 2026_09_22 and 2026_09_25), and `viewer_management` is the report-only role. Tests: `ClaimsAndFinanceAccessTest`, `MemberRecordsAccessTest`, `RoleAccessTest`.

### 2.12 Void/unvoid fillable bug — **Completed**
`Reimbursement` `#[Fillable]` lacked the four void fields so void was a silent no-op. Fixed; owner confirmed no real data was affected.

### 2.13 Add Member form / duplicate OR safeguard — **Completed**
Email input and spouse section appear on the dedicated Add Member page. Duplicate OR numbers (per member, ignoring voided) are blocked in `StoreReimbursementRequest::withValidator()` (a `Rule::unique` version silently never fired). Reimbursement create/edit forms are dedicated pages. Tests: `ReimbursementValidationTest`.

### 2.14 Stale config cache incident — **Completed**
A frozen `bootstrap/cache/config.php` made tests hit the real database and fail CSRF. Removed with `config:clear`; `/bootstrap/cache/*.php` is git-ignored. Do not run `config:cache` in dev.

### 2.15 Password reset — **Completed**
`Auth\PasswordResetController`, routes `password.*`, views, login link, Laravel's built-in reset notification, and `PasswordResetTest`. Local SMTP is configured for Gmail; the account and Google App Password are supplied only in the ignored local `.env`. Real delivery remains to be verified.

### 2.16 Claim workflow and email notifications — **Completed**
Draft → Submitted → Under Review → Approved / Rejected → For Payment → Paid, with invalid-transition protection, role restrictions, activity logging and workflow buttons on the member page. Reimbursement record/edit and payment-entry forms are dedicated pages; reject/void reason prompts remain brief dialogs. Claim status controls fund impact and every transition refreshes the period transactionally (**G-01 resolved**). Dashboard shows a role-aware work queue. Workflow, UI and fund-impact tests passed in the full suite.

`ClaimStatusUpdated` is a queued Laravel mail notification triggered by submission, review, approval, rejection, queue-for-payment, payment (Paid), void and unvoid actions. Administrator and Claims Staff receive Submitted, Under Review, Rejected, Voided and Un-voided events; Administrator and Finance Staff receive Approved, For Payment and Paid events. The actor is excluded; inactive users, users outside the event roles, malformed email addresses and members are not recipients. Invalid email recipients are skipped and logged without including their address. Step notes are passed into the email. The database queue and failed-job storage are enabled; current local SMTP is Gmail. `ClaimNotificationTest` covers statuses, recipients, actor exclusion, invalid recipients, duplicate submissions, notes and queue dispatch. See §§2.24–2.26.

### 2.17 Payments — **Completed**
`PaymentController`, `StorePaymentRequest`, `payments` table; dedicated payment-entry page; an approved claim is queued before payment; `payment` activity log; payment details shown on the claim row. Payment tests passed in the full suite.

### 2.18 Member contributions — **Removed 2026-10-06** (see §2.23)
Was an append-only contributions ledger with a dedicated entry page. Removed because employee GHP contributions are deducted through payroll.

### 2.19 Legacy reimbursement status — **Completed**
New terminal status `legacy` ("Imported"): `ghp:import-legacy` writes it; `ReimbursementFactory::legacy()`; migration `2026_10_06_100000_backfill_legacy_reimbursement_status` converts old, untouched, pre-workflow drafts that have no payment (reversible). Legacy claims count against the fund and offer no workflow buttons (**G-27 resolved in code**). The owner reported the migration/status counts verified on 2026-10-06; they were not re-queried during this form audit.

### 2.20 Benefit-period receipt (print + PDF) — **Completed**
`BenefitPeriodReceiptController`, scoped routes, shared print/PDF content, buttons in the read-only Benefit Period details dialog, activity-log entries `receipt_viewed` / `receipt_downloaded`. `BenefitPeriodReceiptTest` passed in the full suite.

### 2.21 Generate-benefit-period button — **Completed**
The earlier "button not role-gated in the view" note is obsolete: the button now shows only for administrators (others see the disabled "Already Generated" state when applicable).

### 2.22 Modal-to-page form submission audit — **Completed 2026-10-06**
Converted member create/edit/import, user create/edit, reimbursement create/edit, payment, contribution, amount adjustment, division/department create/edit, and benefit-period correction to dedicated form pages; profile and password forms now appear as separate sections on `/profile`. Existing write routes, Form Requests, RBAC, audit logging and business calculations remain intact. Kept only member filters, read-only benefit-period details, the small dependent form, the one-date deactivation prompt, short reject/void reason prompts, and user confirmation interactions as dialogs/confirmations. Added field-level error feedback, flashed page alerts and opt-in loading/duplicate-submit prevention. Verified by the full test suite (335 passed), route listing and Vite build; no browser/live-database workflow was run.

### 2.23 Contributions Ledger removal — **Completed in code 2026-10-06; verification pending**
Employee GHP contributions are deducted through payroll, so the manual ledger was removed and **not** replaced.

- **Deleted (moved to `_removed-by-claude/`):** `MemberContributionController`, `StoreMemberContributionRequest`, `MemberContribution` model, `MemberContributionFactory`, `resources/views/contributions/create.blade.php`, `MemberContributionTest`, `MemberContributionLedgerTest`.
- **Edited:** `routes/web.php` (2 routes + import), `Member` (relation), `BenefitAccrualService` (`contributionTier()` removed — only the ledger used it), `BenefitPeriodReceiptController` and `_receipt-body.blade.php` (receipt contributions table), `_receipt-styles.blade.php` (CSS that only styled that table, removed 2026-10-06 re-inspection), `MemberFinancialHistory` and `members/_financial-history.blade.php` (contribution lines and summary card), `members/show.blade.php` (Contributions card and jump link), `lang/en/validation.php`, `components/activity-changes.blade.php` (comment only), and the tests `BenefitPeriodReceiptTest`, `BenefitAccrualServiceTest`, `DedicatedFormPagesTest`.
- **Added:** migration `2026_10_06_110000_drop_member_contributions_table` (drops the table; clears the audit-log pointer to the deleted model so old `contribution` log rows stay readable). Dropping the table permanently deletes any rows it held — back up first.
- **Not touched:** benefit-period engine, GHP amounts, dependents, claims, payments, balances, reports, audit logging of everything else.
- **Still to do by the owner:** `php artisan migrate`, `php artisan test`, `php artisan route:list --except-vendor` (confirm no `contributions` routes), `npm run build`, then a quick browser check of a member profile, a receipt, and the Activity Log.
- **Order matters:** run `php artisan migrate` **before** opening the Activity Log. Old `contribution` log rows still point at the deleted `App\Models\MemberContribution` class until the migration clears that link, and the Activity Log page loads each row's subject — so it can error until then.
- **Re-inspected 2026-10-06 (read-only sweep of routes, models, controllers, services, requests, factories, migrations, all Blade views, `app.css`, tests, importer, seeder, docs):** no live reference to the ledger remains. The only occurrences are the migrations, the intentional note "Employee GHP contributions are deducted through payroll" in the Financial history view, one test asserting the receipt has no contributions section, old-log field labels in `activity-changes.blade.php`, and documentation. The empty `resources/views/contributions/` folder was moved to `_removed-by-claude/`.

---

### 2.24 Claim notification refinements — **Completed and tested 2026-10-07**
After an email-notification audit, three gaps in the existing `ClaimStatusUpdated` flow were closed (owner decisions recorded). Existing architecture kept: same notification class, same queued `mail` channel, same template, same role-based recipient method; no new classes, tables or routes.

- **Step notes are now emailed.** The controllers previously never passed the `$note` argument, so remarks entered at Submit / Review / Approve / For Payment / Paid showed as "No additional note was provided." `ReimbursementController::notifyClaimStatusChange()` now takes the note (`transition()` passes `$remarks`; `void()` passes the void reason) and `PaymentController::notifyPaymentStatusChange()` passes the payment remarks the user typed (not the internal "Payment processed." fallback).
- **Unvoid now notifies.** New `unvoided` event (label "Un-voided") sent after `ReimbursementController::unvoid()` commits, to active Administrator + Claims Staff, same as void.
- **The acting user is excluded.** `ClaimStatusUpdated::recipientsForEvent($event, ?User $actor = null)` leaves the actor out; both controllers pass the actor. If the actor is the only eligible recipient, nothing is sent.
- **Queue:** database queue kept (`QUEUE_CONNECTION=database`, owner decision). Emails are only delivered while a worker is running (`php artisan queue:work`; `composer dev` runs `queue:listen`).
- **Files changed:** `app/Notifications/ClaimStatusUpdated.php`, `app/Http/Controllers/ReimbursementController.php`, `app/Http/Controllers/PaymentController.php`, `tests/Feature/ClaimNotificationTest.php` (rewritten: the existing tests asserted that the acting user receives the email, which is now intentionally false; the suite now has 19 focused cases).
- **Recipient safety and duplicate prevention:** malformed recipient addresses are skipped and logged; inactive and other-role users remain excluded. Duplicate submission is rejected by the existing transition guard and does not dispatch a second notification.
- **Not changed:** routes, permissions, calculations, claim/payment business rules, database schema or audit behavior. This earlier step configured Mailpit; that transport has since been replaced by Gmail SMTP in §2.26.
- **Verification:** `ClaimNotificationTest` passed (19 tests) and the full test suite passed (345 tests, 1,257 assertions). An isolated real database-queue worker delivered a test submission to Mailpit. A closed-SMTP test recorded the failed job without rolling back the claim transition.

### 2.25 Previous Mailpit email test — **Verified before Gmail switch**

- Mailpit was used in the earlier isolated SMTP/queue end-to-end check. It confirmed delivery of a queued Submitted notification and successful queue cleanup. Mailpit is no longer the configured transport.
- A separate closed-SMTP check confirmed failed-job persistence without rolling back the committed claim status.
- The existing queue migration creates `jobs`, `job_batches` and `failed_jobs`; `QUEUE_FAILED_DRIVER=database-uuids` stores failures. Use `php artisan queue:failed` to inspect them and `php artisan queue:retry <id>` after fixing the cause.

### 2.26 Gmail SMTP transport — **Configured 2026-10-07**

- The local `.env` and safe `.env.example` target Gmail SMTP at `smtp.gmail.com:587` with `MAIL_SCHEME=smtp` (STARTTLS). Username, Google App Password and sender address come from `.env`; example values are blank. `.env` remains Git-ignored.
- Laravel 13 uses `MAIL_SCHEME`; the legacy `MAIL_ENCRYPTION` variable is not consumed by this project's mail configuration. `config/mail.php` defaults to Gmail host/port when SMTP is selected.
- The existing database queue and failed-job mechanism are unchanged. Run `php artisan queue:work` for delivery; `composer dev` runs `queue:listen`.
- A real Gmail send has not been performed. Use a Google App Password (never the normal account password), enter it directly in `.env`, run `php artisan config:clear`, start the queue worker, and verify delivery to an intended recipient.
- **2026-10-09 (owner-run):** a temporary one-off SMTP test first failed with `534 5.7.9 Application-specific password required`; after switching to a Google App Password, Gmail's SMTP server accepted a test message (SMTP authentication verified). Inbox arrival (placeholder recipient used) and the queued claim-email path through a running worker remain **unverified**.
- Root cause: Laravel's `SerializesModels::__unserialize()` restores only keys present in the serialized payload. Older notification payloads omit `note`; because the promoted nullable property's `= null` is only a constructor-parameter default (not a reflected property default), it remains uninitialized when construction is bypassed.
- `ClaimStatusUpdated::__unserialize()` now calls Laravel's parent implementation and sets `null` when the payload omits the property. Regression tests cover a note, explicit null, an old payload missing `note`, and processing a serialized queued job using the array mailer.
- The 21 existing failed jobs were intentionally not retried or deleted. Gmail SMTP and the database queue configuration remain unchanged.

---

## 3. Remaining work — prioritized

### Priority 1 — Financial / data correctness
| Item | Status | Notes |
| --- | --- | --- |
| G-27 backfill migration and reimbursement status counts | **Verified by owner on 2026-10-06; not re-queried in this UI audit** | Historical status counts were 2 approved, 1 draft and 1 legacy |
| Run the full Laravel test suite | **Complete for this change** | 335 passed, 0 failed; live-database/browser workflows remain unverified |
| G-04: members whose stored amount is not 3,600/4,200 (legacy/CSV special amounts) | **Needs Verification** | Count them; owner decides whether they should be flagged manual |
| G-16: accrual "enrolled by the 15th" rule | **Pending Business Decision** | Plain-language sign-off; automated validation impossible (no legacy data) |
| G-31: partial payments mark a claim Paid, no remaining balance | **Pending Business Decision** | `PaymentTest` currently asserts partial payments are accepted |
| G-29: approved/paid claims can still be edited or voided | **Pending Business Decision** | Edit/Void buttons show on every non-voided claim |
| G-06: back-dated reimbursements refresh only the current period | **Pending Business Decision** | |
| G-11: claims for inactive / no-deduction-start members | **Pending Business Decision** | Balance is not refreshed for them |
| G-05: amount adjustment is three separate writes without a transaction | **Pending** | Engineering fix; wrap in `DB::transaction`; consider user id instead of name text |
| G-32: `ghp:import-legacy --fresh` uses PostgreSQL-only `TRUNCATE … RESTART IDENTITY CASCADE` on the default connection; `CASCADE` would also empty `payments` | **Pending** | Found 2026-10-06; fix before anyone uses `--fresh` |

### Priority 2 — Security / RBAC
| Item | Status | Notes |
| --- | --- | --- |
| G-28: separation of duties (same user can submit, review and approve) | **Pending Business Decision** | Tests currently assert this works |
| G-07: Viewer/Management can download any Member Data Record | **Pending Business Decision** | |
| G-10: old `viewer` accounts became `records_staff` (write access) | **Needs Verification** | `SELECT role, COUNT(*) FROM users GROUP BY role` |
| G-09: no session invalidation after password change; password rule is min-8 only | **Pending** | |
| Production mail transport for password reset and queued notifications | **Needs Deployment Setup** | Local Gmail SMTP is configured but delivery has not been verified; keep credentials in deployment environment variables and run a supervised database queue worker (`php artisan queue:work`) |

### Priority 3 — Workflow correctness
| Item | Status | Notes |
| --- | --- | --- |
| G-30: backend does not require a rejection reason (defaults to a generic text) | **Pending Business Decision** | UI modal collects one |
| G-03: bulk deactivate skips the resignation date; bulk activate leaves a stale one | **Pending Business Decision** | Single-member path is correct |

### Priority 4 — Data integrity / audit
| Item | Status | Notes |
| --- | --- | --- |
| G-15: no activity log for `Department`, `BenefitAmountAdjustment`, report/MDR downloads | **Pending** | |
| G-08: member email cannot be corrected | **Not Implemented** | Decide rules (unique ignoring self, who may edit) |
| G-17: dependent relation is free text | **Pending Business Decision** | Controlled list needs eligible-relation rules |
| G-19: `benefit_ledger` is read by nothing in the app | **Pending Business Decision** | |

### Priority 5 — Testing
**Pending:** success paths of `AmountAdjustmentController` (revert, history rows, manual flag surviving `accrue()`); `calculate()` capping and `carryForward` with a prior period; back-dated and out-of-year reimbursements; admin unvoid success; report PDF/MDR endpoints; `ghp:auto-generate-benefit-periods`; profile photo upload/removal; a test that the Add Member form does not require a member code.

### Priority 6 — UI/UX and cleanup
| Item | Status |
| --- | --- |
| G-12: dashboard "reimbursements" count includes voided and imported rows | **Pending** |
| G-13: dead files — unused `EnsureUserIsAdmin`; unused `welcome.blade.php`; empty folders `resources/views/groups/`, `departments/`, `divisions/` (the empty `contributions/` folder was moved to `_removed-by-claude/` with the ledger removal); `_removed-by-claude/`; root files `tmp`, `__tmp/`, `phpunit.error.log` (not inspected). `members/create.blade.php` was removed as duplicate markup; `reimbursements/create.blade.php` is now the shared create/edit page. | **Pending Business Decision** for remaining cleanup |
| G-23: `api/*` JSON-error rule with no API | **Pending** (cosmetic) |
| G-14: no CI workflow; scheduler (`schedule:run`) must be triggered by the OS | **Needs Verification** |

---

## 4. Known issues table (replaces the old list)

| Issue | Status |
| --- | --- |
| No rate limiting on login | **Fixed** — `throttle:5,1` |
| No forgot-password flow | **Fixed** (§2.15) |
| Division has no management UI | **Fixed** (§2.6) |
| Password change does not invalidate other sessions | Open (G-09) |
| `email_verified_at` unused | Open, harmless |
| `agent_positions.member_code` is a string match, not a foreign key | Open |
| `dependents.relation` free text | Open (G-17) |
| `.env.example` lacks `LEGACY_DB_*` vars | Open, low |
| Thin test coverage on financial paths | Partly addressed — see Priority 5 |

## 5. Not implemented (no work done)

Member self-service portal (no `member_id`, no member role) · public API · member email editing · export of Users/Departments · separation-of-duties enforcement · payment-balance tracking for partial payments · a rejection-reason requirement in the backend.

## 6. File map for the main modules

```
app/Http/Controllers/  MemberController, MemberImportController, Admin/MemberBulkActionController,
                       ReimbursementController, PaymentController,
                       AmountAdjustmentController, BenefitPeriodController, BenefitPeriodReceiptController,
                       DivisionController (+ unified page), DepartmentController, ReportController,
                       DashboardController, DataQualityController, ActivityLogController,
                       UserController, ProfileController, Auth/*
app/Models/            Member, Dependent, Division, Department, BenefitPeriod, BenefitLedger,
                       Reimbursement, Payment, BenefitAmountAdjustment, AgentPosition, User
app/Services/          BenefitAccrualService, MemberCsvImportService, MemberDuplicateChecker, UserDuplicateChecker
resources/views/       members/*, organization/*, benefit-periods/*, reports/pdf/*, users/*, profile/*, auth/*, layouts/app
tests/Feature/         full suite: 335 tests passed in this verification ; tests/Unit/ 2 files
_removed-by-claude/    inert leftovers (export, groups, old department/division views)
```
