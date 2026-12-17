# Business Requirements Document

## Group Hospitalization Plan (GHP)

> **How this document was produced:** by reading the live source in this repository (routes, controllers, models, migrations, Form Requests, middleware, services, console commands, Blade views and tests), then comparing every statement here against it. It was synchronized on **2026-10-06**, including a project-wide audit that moved major record-entry forms from dialogs to dedicated pages.
>
> **Verification.** After the Gmail configuration and notification serialization fix, the full Laravel test suite passed (**349 passed, 0 failed; 1,268 assertions**) and all 75 routes remained registered. `ClaimNotificationTest` passed **23 tests**, including serialization of a note, explicit null, an older payload missing the key, and queued processing via Laravel's array mailer. A queued email was delivered through Mailpit before the current Gmail transport was configured. Gmail SMTP settings are present locally, but real Gmail delivery has not been tested. The 21 previously failed notification jobs were left untouched and not retried/deleted. No browser/responsive interaction or live-database business workflow was run; `.env` values were inspected only in redacted form.
>
> **Later change, 2026-10-06 — Contributions Ledger removed.** Employee GHP contributions are deducted through payroll, so the manual contributions ledger was removed (see §7.8). The latest 349-test result and route listing are later than this removal; migration/status counts remain historical owner-verified and were not rechecked during the notification work.
>
> **Status labels:** **Implemented** · **Partially Implemented** · **Not Implemented** · **Removed / Changed** · **Pending Business Decision** (the code does something, or nothing, and the owner has not said what is wanted — code deliberately unchanged) · **Needs Verification**.

**Recent technical hardening (2026-10-07):** Added JSON-safe confirmation prompts to prevent XSS through member/user names, prevented duplicate dependent creation before insert, neutralized spreadsheet formula triggers in CSV exports, standardized the shared email validation rule across member/user/profile updates, expanded the admin Data Quality report, made the seeder idempotent, and cleaned up user profile-photo files on deletion without changing any business approval or deletion policies.

---

## 1. Document Information

| Item | Value |
| --- | --- |
| Project name | Group Hospitalization Plan (GHP) — `jim-ghp` |
| System name | GHP Benefit Fund (sidebar brand "GHP / Benefit Fund"; footer "Group Hospitalization Plan — internal system") |
| Document type | Business Requirements Document (as-built, derived from source) |
| Version | **2.1** (synchronized with the live code; Contributions Ledger removed) |
| Date | 2026-10-06 |
| Status | Draft — for owner review |
| Technology | Laravel 13 / PHP 8.3, MySQL (`jim_ghp`), Blade + hand-written CSS, `spatie/laravel-activitylog`, `barryvdh/laravel-dompdf`, PHPUnit/Pest |

---

## 2. Executive Summary

**What it is.** An internal web application that manages a company's Group Hospitalization Plan: a yearly peso hospitalization allowance for members (employees and agents). Staff record members, dependents, hospital claims and payments; the system tracks each member's yearly balance.

**Why it exists.** It replaces a legacy Python/PostgreSQL application whose calculation logic and data were re-implemented (`BenefitAccrualService`, `ghp:import-legacy`).

**Who uses it.** Internal staff only, under five roles: Administrator, Claims Staff, Finance Staff, Records Staff and Viewer/Management. Plan members have no logins.

**Major processes supported (all verified in code):**

1. Staff sign-in with role-based access, password reset by email link.
2. Member registration (form and CSV import), editing, activation/deactivation, dependents, duplicate prevention.
3. Organization structure: Divisions and Departments managed from one page.
4. Yearly benefit periods (automatic daily job, manual, bulk) with accrual, carry-forward and a balance that follows claim status.
5. **Claim workflow:** Draft → Submitted → Under Review → Approved / Rejected → For Payment → Paid, with void/unvoid and an "Imported" status for legacy claims.
6. **Payments** (one per claim). Employee GHP contributions are deducted through payroll and are not recorded in this application.
7. Manual GHP amount adjustment with a recorded reason.
8. Benefit-period **receipts** (print view and PDF); Annual GHP, Reimbursement and Member Data Record reports.
9. Activity log and Data Quality report (Administrator).

**Scope note (corrected).** v1.x stated the system "does not contain a claim submission → review → approval workflow and does not record payments." That is no longer true. What the system still does **not** have: separation of duties between submit/review/approve, tracking of unpaid remainders on partial payments, and any member-facing portal.

---

## 3. Business Objectives

| # | Objective | Supported by | Status |
| --- | --- | --- | --- |
| BO-1 | Centralize member information (employees/agents, division, department, dependents) | `Member`, `Dependent`, `Division`, `Department`, `MemberController` | Implemented |
| BO-2 | Calculate each member's yearly GHP benefit using coverage-year rules | `BenefitAccrualService`, `BenefitPeriod`, `ghp:auto-generate-benefit-periods` | Implemented (accrual rule awaiting sign-off — G-16) |
| BO-3 | Record hospital reimbursements and keep balances current | `ReimbursementController` | Implemented |
| BO-4 | Prevent double-recording of the same receipt | OR-number check in `StoreReimbursementRequest` | Implemented |
| BO-5 | Keep an audit trail | Spatie activity log (see §7.11) | Implemented (gaps — G-15) |
| BO-6 | Control access by role | Route middleware, Form Requests, `User::canManage*()` | Implemented |
| BO-7 | Provide management/finance reports | `ReportController`, receipts | Implemented |
| BO-8 | Improve data quality | `DataQualityController` | Implemented |
| BO-9 | Avoid duplicate member/user records | `MemberDuplicateChecker`, `UserDuplicateChecker` | Implemented |
| BO-10 | Migrate historical data from the legacy system | `ghp:import-legacy` | Partially Implemented — never run/validated here; `--fresh` is unsafe (G-32) |
| BO-11 | Review/approve claims and track payments | `Reimbursement` workflow, `Payment` | **Implemented** (v1.x said Missing) — control gaps G-28…G-31 |
| BO-12 | Track contributions received from members | *(none — payroll deduction)* | **Removed** — employee GHP contributions are deducted through payroll; the manual ledger was removed 2026-10-06 |

---

## 4. Scope

### 4.1 In scope (found in the code)

- Staff authentication, active/inactive accounts, password reset, self-service profile.
- User management (Administrator).
- Members: list/search/filter, create, edit, profile, activate/deactivate (per member with resignation date; bulk), CSV import, duplicate warnings.
- Dependents (add/edit: Claims Staff, Administrator; delete: Administrator); a spouse is also added automatically when a Married member is registered (Records Staff, Administrator).
- Divisions & Departments: one unified page (Administrator, Records Staff).
- Benefit periods: generation, coverage-year rules, carry-forward, capped usage, manual correction (Data Quality), receipts.
- Reimbursements and the full claim workflow; void/unvoid.
- Payments.
- Manual GHP amount adjustment and revert.
- Reports; Activity Log; Data Quality; Dashboard with a claims work queue.
- Console commands: `ghp:auto-generate-benefit-periods` (scheduled daily 01:00), `ghp:validate-accrual`, `ghp:import-legacy`.

### 4.2 Requirement status classification (as of 2026-10-06)

**Implemented:** staff login and role checks; password reset; profile; user CRUD and activate/deactivate; member list/create/edit/profile; duplicate member warnings; per-member and bulk activation; CSV import with screen; Divisions & Departments page; benefit-period calculation, daily and manual/bulk generation; reimbursement record/edit/void/unvoid and duplicate-OR block; **claim review, approval, rejection, resubmission, queue-for-payment and payment**; amount adjustment and revert; Annual GHP / Reimbursement / MDR reports; benefit-period receipt (print + PDF); activity log; Data Quality; dashboard.

**Partially Implemented:** daily auto-generation (command and schedule exist; OS trigger Needs Verification); legacy data import (command exists, never run here); audit logging (some entities not logged — G-15); GHP amount handling for special legacy/CSV amounts (G-04).

**Not Implemented:** member self-service portal; public API; editing a member's email; separation of duties; remaining-balance tracking for partial payments.

**Removed / Changed:** member export (removed); **the manual member contributions ledger (removed 2026-10-06 — contributions are deducted through payroll)**; Groups/Employers (removed); separate Departments and Divisions pages → merged into one; the free-text division field on the Department form → validated Division dropdown (`resolveDivisionId()` removed); legacy role `viewer` → `records_staff`; the "Member code is required" input on the Add Member form → optional (auto-generated).

**Pending Business Decision:** accrual "enrolled by the 15th" rule (G-16); special-amount handling (G-04); separation of duties (G-28); editing/voiding approved or paid claims (G-29); mandatory rejection reason (G-30); partial payments (G-31); which claim statuses count against the fund (implemented as: all except Draft and Rejected — owner to confirm); Viewer/Management access to MDR (G-07); back-dated claims (G-06) and claims for inactive members (G-11); bulk deactivation without a resignation date (G-03); free-text dependent relation (G-17).

---

## 5. Stakeholders and Users

### 5.1 Roles implemented

Stored in `users.role`. Legacy values `admin` and `user` are still understood as Administrator and Claims Staff. Administrator passes every role check.

| Role | Value | Modules reached | Actions | Restrictions |
| --- | --- | --- | --- | --- |
| **Administrator** | `administrator` | Everything | All, incl. Users, Activity Log, Data Quality, benefit-period correction, member status, bulk actions, CSV import, generate benefit periods, unvoid, delete dependent, revert adjustment | Cannot deactivate/delete self or the last active admin |
| **Claims Staff** | `claims_staff` | Dashboard, Profile, Members, Reports, receipts | File/edit/void claims; submit, start review, approve, reject, resubmit; add/edit dependents | Cannot unvoid, delete dependents, create/edit members, adjust amounts, queue/pay claims, or reach Users/Activity/Data Quality |
| **Finance Staff** | `finance_staff` | Dashboard, Profile, Members, Reports, receipts | Manual GHP amount adjustment; queue approved claims for payment; record payments | Cannot revert an adjustment; cannot file or review claims or edit dependents |
| **Records Staff** | `records_staff` | Dashboard, Profile, Members, Departments & Divisions, Reports, receipts | Create/edit member core info; manage Divisions and Departments | Cannot activate/deactivate, bulk-act, import, generate periods; cannot touch claims, dependents (except the spouse saved automatically when they register a Married member), adjustments |
| **Viewer / Management** | `viewer_management` | Dashboard, Profile, Reports | View/download reports, including **every Member Data Record PDF** (G-07) | Cannot open Members pages or receipts; no write access |

*Source: `routes/web.php` middleware groups, `EnsureUserHasRole`, `User::canManageClaims()/canManageFinances()/canManageMemberRecords()`, Form Request `authorize()` methods, sidebar in `layouts/app.blade.php`.* No Laravel Policies exist.

### 5.2 Do ordinary members have login accounts?

**No.** `users` has no `member_id`; all five roles are staff roles; there are no member-facing routes or views. Status: **Not Implemented** (portal) — a future enhancement requiring an owner decision.

### 5.3 Other stakeholders (inferred)

Plan members and dependents (records only); the business owner, who must settle the Pending Business Decisions in §4.2.

---

## 6. Business Process Overview

```text
Staff login (throttled 5/min) → active-account check → role check per route
   ↓
Dashboard (member counts, active benefit periods, role-aware claims work queue)
   ↓
Members            Records Staff / Admin create & edit; Admin CSV import, activate/deactivate
   ↓
Org structure      Records Staff / Admin keep Divisions and Departments
   ↓
Dependents         Claims Staff / Admin → GHP amount 3,600 or 4,200
   ↓
Benefit period     daily job / Admin manual / bulk → accrual + carry-forward
   ↓
Claim              Claims Staff / Admin file from an OR  →  DRAFT (does not yet reduce the fund)
   ↓  Submit        SUBMITTED   (now counts against the fund)
   ↓  Start review  UNDER REVIEW
   ↓  Approve   →   APPROVED         or   Reject (with reason) → REJECTED (released from the fund; may be resubmitted)
   ↓  Queue for payment (Finance / Admin)   FOR PAYMENT
   ↓  Record payment (Finance / Admin)      PAID
   ↓
Balance refresh    used capped at fund balance; available never below 0 (same transaction as every status change)
   ↓
Void / Unvoid · Manual amount adjustment · Receipts · Reports
   ↓
Activity log       Administrator reviews changes and login events
```

Imported (pre-workflow) claims carry the terminal status **Imported** and skip the workflow entirely.

---

## 7. Detailed Business Processes

### 7.1 User authentication — Implemented
- **Login:** email + password for active accounts only; `throttle:5,1`; failed/successful login and logout are logged (`auth` log). Always lands on the dashboard.
- **Mid-session deactivation:** `EnsureUserIsActive` signs the user out.
- **Password reset:** guest-only routes `password.request/email/reset/update` (throttled); uniform response whether or not the email exists; only active accounts; 60-minute token; min-8 confirmed password; success logged. Laravel's built-in reset notification is used. Local SMTP is configured for Gmail via `.env`; real Gmail delivery remains unverified.
- **Profile:** any active user edits name/email/photo and changes password (current password required; logged as "Changed password"). The existing `/profile` page presents profile and password forms in separate sections. It is reached from the account menu in the top bar.
- **Not present:** invalidation of other sessions after a password change (G-09); email verification (`email_verified_at` unused).

### 7.2 Member management — Implemented
- **Create** (`/members/create`, `StoreMemberRequest`, Records Staff/Admin): dedicated page; required email (unique), member type, last/first name, GHP amount ≥ 0. Code optional — auto-generated `ALSC-######` when blank; unique if supplied. A department must belong to the selected division.
- **Spouse at registration** (Married members): choosing **Married** on the Add Member form reveals a *Spouse information* section (last, first and middle name, suffix, birthdate); it stays hidden for Single. Spouse last and first name are required; birthdate is optional (as on the Dependents form) but cannot be in the future; the spouse cannot share the member's name *and* birthdate. On save the spouse becomes a **Dependent** (relation `Spouse`) **in the same database transaction as the member** — if the spouse cannot be saved, the member is not saved either — and the member's stored GHP amount is synced exactly as when a dependent is added (₱4,200 with an eligible dependent). Spouse fields sent for a non-married member are ignored. The existing `dependents` table has one `name` column, so the name parts are joined (`First Middle Last Suffix`); sex, contact number and address are **not collected** because the table has no columns for them. Editing a member does not create or change a spouse — use the Dependents section.
- **Edit** (`/members/{member}/edit`, `UpdateMemberRequest`): dedicated page for core info; **email is not editable** (G-08); `is_active` excluded.
- **Status** (Administrator): per-member **Deactivate** (modal; resignation date required) and **Reactivate** (clears the date) on the profile; bulk Mark Active/Inactive on the list — **bulk deactivate does not collect a resignation date (G-03)**.
- **CSV import** (`/members/import`, Administrator): dedicated page, template download, result summary; ≤ 5 MB, ≤ 5,000 rows; bad rows skipped with reasons; possible duplicates skipped; import logged. An unmatched division name lets a row through only when no department is given; a row that names a department with a blank/unmatched division is skipped.
- **Duplicates:** same normalized name (optionally same birthdate) → warning with confirm-to-proceed; duplicate code or email → hard block.
- **Removal:** members are soft-deleted at model level but no delete route exists.

### 7.3 Organization structure (Divisions & Departments) — Implemented
One page, **Departments & Divisions** (`/departments-divisions`; Administrator and Records Staff), lists each Division with its Departments, plus an "Unassigned" group for legacy departments with no division. Division and Department create/edit actions navigate to dedicated form pages. Division name is unique per member type (case-insensitive); Department name is unique across the table. Departments are created under a validated Division. Moving a department to another division is refused while its members sit in a different division, unless the user explicitly ticks "also move the assigned members". Deleting a Division is blocked while it has departments, members (including soft-deleted) or benefit-period history; deleting a Department is blocked while any member is assigned. Old `/departments` and `/divisions` URLs redirect. Divisions are activity-logged; Departments are not (G-15).

### 7.4 Benefit period management — Implemented
- **Coverage year:** Employees Apr 1–Mar 31; Agents Jun 1–May 31.
- **Generation:** `BenefitAccrualService::accrue()` upserts one row per member per coverage year (unique member+from+to); `generateOnce()` refuses to create a duplicate. Triggers: daily job at 01:00 (**OS scheduler Needs Verification**), Administrator manual/bulk generation, and a refresh after every claim change or amount adjustment.
- **Eligibility:** member must be active and have a deduction start date.
- **Manual correction:** Administrator opens a dedicated edit page from Data Quality and updates dates/amounts (bypasses the engine on purpose).
- **Status:** there is no status column; the displayed status (Upcoming / Active / Completed-Expired) is derived from today's date against the period.
- **Receipt (print + PDF):** see §7.12.

### 7.5 Claims (reimbursements) — Implemented
A claim is a `Reimbursement` row created from an Official Receipt.
1. Claims Staff/Admin opens the dedicated reimbursement create page from the member page (shows the available balance); OR date and amount (≥ 0.01) required; OR number optional.
2. A duplicate OR number for the same member (non-voided) is refused.
3. The claim is saved as **Draft** and the period is refreshed in one transaction. A Draft does **not** reduce the fund.
4. If the amount exceeds the available balance the receipt is still recorded in full; only the available balance counts once the claim is submitted, and a message explains the uncovered remainder.
5. Editing uses a dedicated edit page and is blocked only while a claim is voided. **Edit and Void remain available on approved and paid claims (G-29, Pending Business Decision).**

### 7.6 Claim review and approval — Implemented
Transitions (`Reimbursement::canTransitionTo()`): draft → submitted → under review → approved | rejected; approved → for payment; rejected → draft | submitted (resubmit); for payment → paid. Anything else is refused (validation error on `status`, shown as a banner) and nothing changes. Submit/Start review/Approve/Reject are available to Administrator and Claims Staff; the reviewer and approver ids and timestamps are stored. **No rule prevents the same user performing every step (G-28).** Rejection stores a reason in `reject_reason`; the brief reason prompt remains a dialog, and **the backend does not require it (G-30)**. Each transition is an activity-log entry.

**Email notifications (FR-044):** `ClaimStatusUpdated` queues email after Submitted, Under Review, Approved, Rejected, For Payment, Paid, Voided and Un-voided events. Active Administrator and Claims Staff receive Submitted, Under Review, Rejected, Voided and Un-voided notifications; active Administrator and Finance Staff receive Approved, For Payment and Paid notifications. **The user who performed the action is not emailed; only the other eligible active staff are** (if there are none, nothing is sent). Members are not recipients. Inactive users, users outside the event roles, and malformed email addresses are excluded; invalid addresses are logged by user id and event, without logging the address. The email includes the note entered at that step (remarks, rejection reason, void reason or payment remarks), or a default line when none was entered. The notification email uses the GHP claim-status template. Local configuration now uses Gmail SMTP (`smtp.gmail.com:587`, STARTTLS) with credentials in `.env`; `MAIL_USERNAME`, `MAIL_PASSWORD` and `MAIL_FROM_ADDRESS` are blank placeholders in `.env.example`. The database queue is unchanged and requires a worker (`php artisan queue:work`, or `composer dev`'s `queue:listen`). Existing `jobs` and `failed_jobs` tables and the `database-uuids` failure driver remain configured. Automated workflow/recipient/content tests and an earlier Mailpit worker-delivery test passed; real Gmail inbox delivery has not been tested.

### 7.7 Fund calculation and payments — Implemented
- **Amount:** ₱3,600, or ₱4,200 with at least one eligible dependent; a manual override (`ghp_amount_is_manual`) is used as-is.
- **Accrual:** amount ÷ 12 per month, counting the enrollment month only when the deduction start day is on/before the 15th (per-month reinterpretation of a legacy rule — G-16).
- **Carry-forward:** 10% of the prior year's amount, only if that year had zero usage.
- **Used:** sum of claims dated in the coverage year that are **not voided and not Draft or Rejected** (so Submitted, Under Review, Approved, For Payment, Paid and Imported all count), capped at accrued + carry-forward. **Available** = fund balance − capped used, never below 0.
- **Payments** (Finance Staff/Administrator): entered on a dedicated payment page; only for approved or queued claims; one payment per claim; amount ≥ 0.01 and ≤ the claim amount; method one of cash, check, bank transfer, GCash; paying an approved claim queues it first; recording a payment sets the claim to **Paid**. **A payment below the claim amount still marks it Paid with no remainder tracked (G-31).** Voided and already-paid claims cannot be paid. Payments do not change the fund calculation.
- **Adjustments:** Finance/Administrator enters the new amount and required reason on a dedicated page; old/new values are stored in `benefit_amount_adjustments`; the member is flagged manual so it survives recalculation; Administrator can revert to automatic. Not transactional and not activity-logged (G-05).
- **Void/Unvoid:** void needs a reason (≤ 500 chars) and stops the claim counting; unvoid is Administrator only.

### 7.8 Member contributions — Removed (2026-10-06)
The manual contributions ledger (Finance/Admin entering individual member contributions, tier 75/100, linked to the covering benefit period) was **removed**. Employee GHP contributions are deducted automatically through payroll, so the application does not record them and nothing replaces the ledger. The contributions card, entry page, routes, receipt section and Financial-history lines are gone; the `member_contributions` table is dropped by migration `2026_10_06_110000_drop_member_contributions_table`. Old `contribution` entries in the activity log are kept as history. Contributions never affected benefit calculations, so balances and reports are unchanged.

### 7.9 User management — Implemented (Administrator)
Create (`/users/create`) and edit (`/users/{user}/edit`) are dedicated form pages (name, email, password ≥ 8, role; auto user code). Activate/deactivate and delete (hard) remain small confirmations; actions are blocked for self and the last active admin. Duplicate-name warning with explicit continue confirmation; search/filter.

### 7.10 Reports — Implemented
Available to all five roles: Annual GHP (PDF landscape, CSV; filters year/type/division/department/status), Reimbursements (PDF, CSV; required date range), Member Data Record (PDF per member: profile, benefit balance, dependents, last 10 reimbursements). The reimbursement report is not filtered by claim status.

### 7.11 Activity log — Implemented
Spatie log on **Member, Dependent, Reimbursement, BenefitPeriod, User, Division, Payment**; auth events; CSV import summary; daily auto-generation summary; receipt access events (`receipt_viewed`, `receipt_downloaded` — the print page is logged as *opened*, because the browser's print dialog cannot be observed). Administrators browse and filter by category. The member profile shows a merged feed. **Not logged:** Department, BenefitAmountAdjustment, report/MDR downloads (G-15). Passwords are never logged.

### 7.12 Benefit-period receipt (print and PDF) — Implemented
Opened from the Benefit Period modal on the member page (current-period button or history row): **Print Receipt** (clean A4 page, no navigation; `?print=1` opens the print dialog) and **Download PDF** (`benefit-period-BP-000123.pdf`). Both show the same stored values — reference no., member, type, division/department, start/end date, status, record-created date, GHP amount / used / available, generated-by and generated-on — with no recalculation and no writes to benefit, member, claim or payment data. Roles: Administrator, Claims, Finance, Records Staff (same as the member page); a period that does not belong to the URL's member returns 404. The reference number is derived from the row id (`BP-` + 6 digits) because `benefit_periods` has no code column.

### 7.13 Data Quality — Implemented (Administrator)
Reports benefit periods with implausible years or non-standard start dates (correction navigates to a dedicated edit page), active members with GHP amount 0, active members with a deduction start date but no period, and (if a `legacy` connection is reachable) skipped-row counts. Nothing is auto-corrected.

### 7.14 Form submission and retained dialogs — Implemented
Major record-entry and transaction forms use dedicated pages:

- Members: `/members/create`, `/members/{member}/edit`, `/members/import`.
- Users: `/users/create`, `/users/{user}/edit`.
- Reimbursements: `/members/{member}/reimbursements/create` and `/members/{member}/reimbursements/{reimbursement}/edit`.
- Payments: `/members/{member}/reimbursements/{reimbursement}/payments/create`.
- Manual amount adjustments: `/members/{member}/amount-adjustments/create`.
- Organization: `/divisions/create`, `/divisions/{division}/edit`, `/departments/create`, `/departments/{department}/edit`.
- Benefit-period correction: `/benefit-periods/{benefitPeriod}/edit`.
- Profile and password: separate sections on the existing `/profile` page.

These pages use clear titles, back/cancel navigation, logical card sections, Laravel field errors and old input, a page-level flash alert after successful writes, and an opt-in disabled/loading submit state. Write routes, Form Requests, role checks, audit logging and business rules remain in place. Small interactions remain dialogs or browser confirmations: member filters, read-only benefit-period details, dependent add/edit, the one-date deactivation prompt, short claim rejection/void reason prompts, and user activate/deactivate/delete confirmations.

---

## 8. Functional Requirements

| ID | Requirement | Role | Priority | Status |
| --- | --- | --- | --- | --- |
| FR-001 | Staff login (throttled) | All staff | High | Implemented |
| FR-002 | Block inactive accounts (login and mid-session) | System | High | Implemented |
| FR-003 | Role-based route access | System | High | Implemented |
| FR-004 | Self-service profile | All staff | Medium | Implemented |
| FR-005 | Password reset | All staff | Medium | Implemented (live mail transport Needs Verification) |
| FR-006 | User CRUD and role assignment | Admin | High | Implemented |
| FR-007 | User activate/deactivate with protections | Admin | High | Implemented |
| FR-008 | Member list, search, filters | Admin, Claims, Finance, Records | High | Implemented |
| FR-009 | Create member (auto code, department–division consistency) | Admin, Records | High | Implemented |
| FR-010 | Edit member (core info) | Admin, Records | High | Implemented |
| FR-011 | Edit member email | Admin, Records | Medium | Not Implemented (G-08) |
| FR-012 | Activate/deactivate member, resignation date on deactivate | Admin | High | Implemented for single member; bulk deactivate skips the date — Pending Business Decision (G-03) |
| FR-013 | Bulk member actions | Admin | Medium | Implemented |
| FR-014 | CSV member import with screen and report | Admin | Medium | Implemented |
| FR-015 | Duplicate member warning | Admin, Records | Medium | Implemented |
| FR-016 | Dependents (add/edit; delete admin-only) | Claims, Admin | High | Implemented |
| FR-017 | Dependent eligibility rule | System | High | Implemented (relation is free text — G-17) |
| FR-018 | Department management | Admin, Records | Medium | Implemented (unified page) |
| FR-019 | Division management | Admin, Records | Medium | Implemented (unified page; previously "Missing") |
| FR-020 | Benefit period calculation | System | High | Implemented (rule pending sign-off — G-16) |
| FR-021 | Daily auto-generation | System | High | Partially Implemented — OS trigger Needs Verification |
| FR-022 | Manual/bulk period generation; no duplicates | Admin | Medium | Implemented |
| FR-023 | Record reimbursement (Draft) | Admin, Claims | High | Implemented |
| FR-024 | Duplicate OR prevention | System | High | Implemented |
| FR-025 | Edit reimbursement | Admin, Claims | Medium | Implemented — also allowed on approved/paid claims (G-29, Pending Business Decision) |
| FR-026 | Void reimbursement (reason required) | Admin, Claims | High | Implemented — also allowed on paid claims (G-29) |
| FR-027 | Unvoid reimbursement | Admin | Medium | Implemented |
| FR-028 | Claim submit / review / approve / reject / resubmit | Admin, Claims | High | **Implemented** (separation of duties G-28 and mandatory reason G-30 are Pending Business Decisions) |
| FR-029 | Queue for payment and record payment | Admin, Finance | High | **Implemented** (partial payments G-31 Pending Business Decision) |
| FR-030 | Manual GHP amount adjustment | Finance, Admin | High | Implemented |
| FR-031 | Revert adjustment to automatic | Admin | Medium | Implemented |
| FR-032 | Annual GHP report (PDF + CSV) | All report roles | High | Implemented |
| FR-033 | Reimbursement report (PDF + CSV) | All report roles | High | Implemented |
| FR-034 | Member Data Record PDF | All report roles | Medium | Implemented (access question G-07) |
| FR-035 | Activity log viewer | Admin | High | Implemented |
| FR-036 | Data Quality report | Admin | Medium | Implemented |
| FR-037 | Manual period correction | Admin | Medium | Implemented |
| FR-038 | Dashboard (counts + claims work queue) | All staff | Medium | Implemented (reimbursement count includes voided/imported — G-12) |
| FR-039 | Legacy data import | Developer/Admin | Medium | Partially Implemented — never run here; `--fresh` unsafe (G-32) |
| FR-040 | Member contributions ledger (tier 75/100) | Finance, Admin | Medium | **Removed 2026-10-06** — employee contributions are deducted through payroll |
| FR-041 | Benefit-period receipt: print view and PDF | Admin, Claims, Finance, Records | Medium | **Implemented** (full suite passed) |
| FR-042 | Claim status decides fund impact (Draft/Rejected excluded) | System | High | **Implemented** (owner confirmation recommended; full suite passed) |
| FR-043 | Imported (legacy) claims have a terminal status and no workflow actions | System | High | Implemented; migration/status counts historically owner-verified, not rechecked in this task |
| FR-044 | Email/workflow notifications for claim status changes | System | Low | Implemented; role-based queued mail covers Submitted, Under Review, Approved, Rejected, For Payment, Paid, Voided and Un-voided, excludes the acting user, skips invalid email addresses with a warning, and includes the step note. Mailpit SMTP delivery and database worker processing were verified before the transport switch. Gmail SMTP is now configured; real Gmail delivery remains unverified and the database queue worker is required |
| FR-045 | Member self-service portal | Members | Unknown | Not Implemented — business need unconfirmed |
| FR-046 | Public API | — | Unknown | Not Implemented — business need unconfirmed |
| FR-047 | Member export | — | — | Removed |
| FR-048 | Spouse information at member creation: a Married member's spouse is saved as a Dependent (relation Spouse) in the same transaction | Admin, Records | Medium | Implemented (`MemberSpouseTest`; full suite passed) |
| FR-049 | Major record and transaction forms use dedicated create/edit pages with back/cancel navigation | Relevant role per module | High | Implemented; existing write routes and RBAC retained |
| FR-050 | Dedicated forms preserve field errors/old input and provide loading and page-level submission feedback | System | Medium | Implemented; loading state is applied to marked forms |

---

## 9. Non-Functional Requirements

| Area | Requirement | Current state |
| --- | --- | --- |
| Authentication | Session auth, hashed passwords, login throttle, CSRF | Implemented; reset flow exists; no session invalidation on password change (G-09); password rule is min-8 only |
| Authorization | Least privilege; "undo" actions admin-only | Implemented in routes + Form Requests; no Policies |
| Data integrity | Transactions around claim changes + balance refresh; unique constraints; FK `restrictOnDelete` on financial tables; one payment per claim (unique index) | Implemented; amount adjustment not transactional (G-05) |
| Auditability | Change history with actor and changed fields | Implemented with gaps (G-15) |
| Performance | Paginated lists, eager loading | Implemented; Data Quality loads all periods into memory (review at volume) |
| Usability | Live search; dedicated pages for major create/edit/transaction forms; field-level errors, old-input preservation, page alerts, submit loading/duplicate-submit prevention; status tooltips and claim next-step hints; small quick-action/confirmation dialogs | Implemented |
| Maintainability | Form Requests, services, shared traits | Implemented; dead files remain (G-13) |
| Reliability | Idempotent accrual; daily job | Scheduler trigger Needs Verification |
| Environment safety | Tests must not touch the real DB | `phpunit.xml` uses SQLite in-memory (verified 2026-09-29); never `config:cache` in dev (stale cache once defeated this) |
| Backups / DR | Regular backups | Not found in the repository — recommended |

---

## 10. Business Rules

**Members**
1. Type: Employee (0) or Agent (1). Civil status: Single (0) or Married (1).
2. Member `code` is unique; blank → auto `ALSC-######`.
3. Member `email` is unique (required on create).
4. A department must belong to the chosen division.
5. Status change is Administrator-only and separate from editing; deactivation requires a resignation date (single path); reactivation clears it.
6. Members are never deleted through the UI.

**Organization**
7. Division name is unique per member type; Department name is unique overall.
8. A division in use (departments, members, benefit periods) and a department with members cannot be deleted.

**Benefit period**
9. Employee year Apr 1–Mar 31; Agent year Jun 1–May 31.
10. Only active members with a deduction start date get a period generated; a period is never duplicated.
11. GHP amount ₱3,600; ₱4,200 with an eligible dependent; a manual override replaces both.
12. Eligible dependent: non-child relations always; child relations (`son`, `daughter`, `daugther`, `dauther`, `child`, `anak` as substrings) only under 21 (missing birthdate → not eligible).
13. Monthly accrual = amount ÷ 12; enrollment month counts only if the deduction start day ≤ 15 *(owner sign-off pending — G-16)*.
14. Carry-forward = 10% of the prior year's amount if that year's use was 0.
15. Used is capped at the fund balance; available is never negative.

**Claims and payments**
16. OR date and amount (≥ 0.01) required; OR number optional and unique per member among non-voided claims.
17. A new claim is a Draft. Draft and Rejected claims never count against the fund; Submitted through Paid and Imported claims do; voided claims never do.
18. Only the transitions in §7.6 are allowed; Imported and Paid claims have none.
19. Void needs a reason (≤ 500 chars); a voided claim cannot be edited; unvoid is Administrator-only.
20. A payment: approved or queued claim only, one per claim, 0.01 ≤ amount ≤ claim amount, valid method; never for voided or paid claims.
21. A claim amount above the available balance is recorded in full; only the available portion counts.

**Adjustments**
22. *(Removed 2026-10-06: the contributions-ledger rule. Contributions are deducted through payroll and are not recorded here.)*
23. An amount adjustment needs a new amount ≥ 0 and a reason, and marks the member manual; revert is Administrator-only.

**Users and import**
24. A user cannot delete/deactivate self; the last active admin cannot be removed, demoted or deactivated; deactivated users are logged out at the next request.
25. CSV rows need email, member_type, last_name, first_name, ghp_amount; duplicates are skipped; ≤ 5,000 rows.

**Spouse at registration**
26. A Married member (civil status 1) must be registered with a spouse (last and first name required; birthdate optional, not in the future). The spouse is saved as a Dependent with relation `Spouse` in the same transaction as the member; a failure rolls back both. For any other civil status, spouse input is ignored and no dependent is created. The spouse may not have the same name and birthdate as the member.

---

## 11. Data Requirements

| Entity (table) | Purpose | Key data | Relationships | Created by | Modified by |
| --- | --- | --- | --- | --- | --- |
| Users (`users`) | Staff accounts | name, email, password, role, user_code, is_active, profile_photo_path | Causer of activity; reviewer/approver/voided_by/processed_by/recorded_by | Admin | Admin; user edits own profile |
| Members (`members`, soft delete) | Plan members | code, email, names, type, dates, ghp_amount(+manual flag), division, department, is_active, resignation_date | Dependents, benefit periods, reimbursements, adjustments; division/department | Admin/Records; CSV; import | Admin/Records; Admin (status) |
| Dependents (`dependents`) | Covered relatives | name, relation (free text), birthdate | Member | Claims/Admin; Admin/Records (spouse, at member creation) | Claims/Admin; delete Admin |
| Divisions (`divisions`) | Org grouping by member type | member_type, name (unique together) | Departments, members, benefit periods | Admin/Records (unified page); import | Admin/Records |
| Departments (`departments`) | Org units | name (unique), division_id (nullable) | Division, members | Admin/Records | Admin/Records |
| Benefit periods (`benefit_periods`) | Yearly balance per member | from/to, ghp_amount/used/available, member_type, division/department snapshot, remarks | Member | System | System; Admin correction |
| Benefit ledger (`benefit_ledger`) | Legacy balance history | from/to, amounts | Member | Import only | Nothing in app (G-19) |
| Reimbursements (`reimbursements`, soft delete) | Claims | OR fields, **status**, reviewer_id/approver_id, reject_reason, status_remarks, submitted/reviewed/approved/rejected/paid timestamps, void fields | Member; payment (one) | Claims/Admin; import (status `legacy`) | Claims/Finance/Admin via workflow |
| Payments (`payments`) | Payment record per claim | amount, payment_date, method, reference, check_number, remarks, processed_by | Reimbursement (unique) | Finance/Admin | None (no edit route) |
| Member contributions (`member_contributions`) | **Dropped 2026-10-06** (migration `2026_10_06_110000`) — was the manual contribution ledger | — | — | — | — |
| Amount adjustments (`benefit_amount_adjustments`) | Manual amount history | old/new amount, reason, reference, date, recorded_by (name text) | Member | Finance/Admin; import | None |
| Agent positions (`agent_positions`) | Legacy labels | member_code (string), name, position | Loose string link | Import | None |
| Activity log (`activity_log`) | Audit trail | log_name, event, description, subject, causer, properties | Polymorphic | System | Not editable |
| Framework tables | sessions, cache, jobs, password_reset_tokens | — | — | Framework | Framework |

---

## 12. Security and Access Requirements

- **Authentication:** session-based; `auth` + `active` middleware on every internal route; guest-only login and reset pages.
- **Middleware:** `role` → `EnsureUserHasRole`; `active` → `EnsureUserIsActive`. `EnsureUserIsAdmin` is unused (dead code).
- **Policies:** none; authorization = route middleware + Form Request `authorize()` + inline `abort_unless()`.
- **Administrator-only:** users, activity log, data quality, benefit-period correction, member status, bulk actions, CSV import, generate benefit period, unvoid, delete dependent, revert adjustment.
- **Receipts:** same role group as the member page, scoped route binding (cross-member IDs → 404), access logged.
- **Sensitive operations:** manual amount override, void/unvoid, payments, hard-deleting users, direct period edits.
- **Observations:** MDR PDFs reachable by Viewer/Management (G-07); one user can drive a claim through every review step (G-28); approved/paid claims remain editable and voidable (G-29); bulk deactivation skips the resignation date (G-03); old `viewer` accounts may now hold Records Staff write access (G-10, Needs Verification).

---

## 13. Reports and Outputs

- **Dashboard:** active/inactive member counts, employees/agents, active benefit periods, reimbursements filed (includes voided and imported rows — G-12), and for Claims/Finance roles a work queue (awaiting review, drafts/rejected, awaiting payment).
- **Reports page:** Annual GHP (PDF/CSV), Reimbursements (PDF/CSV), MDR (PDF per member).
- **Receipts:** benefit-period receipt as a print page and a PDF.
- **Financial outputs:** GHP amount / used / available per member per year; reimbursement listings with totals and voided count; payment details on each paid claim.
- **Audit outputs:** Activity Log page, per-member feed, per-user activity on the profile page.

---

## 14. Assumptions, Constraints and Verification Status

- Single organization (Groups/Employers was removed for this reason).
- GHP amount is normally 3,600 or 4,200; other amounts come from manual adjustments or legacy data.
- An OR number identifies one transaction per member.
- Runs on Windows/Laragon with MySQL; the daily job needs an OS-level `schedule:run` trigger.
- The legacy PostgreSQL database is unavailable, so the accrual reinterpretation could not be validated.
- **Verified for this UI audit:** full Laravel suite passed (335 tests, 0 failures); `php artisan route:list --except-vendor` and `npm run build` succeeded. Browser/responsive interaction, live `.env` values and database contents/workflows were not checked. Migration `2026_10_06_100000_backfill_legacy_reimbursement_status` has historical owner-reported verification but was not queried in this task.

---

## 15. Known Gaps and Issues (G-01 … G-32)

Format: **Issue → Status → Evidence → Direction.** Resolved items are kept so earlier references still make sense.

| ID | Issue | Status (2026-10-06) | Evidence | Direction |
| --- | --- | --- | --- | --- |
| G-01 | Fund counted claims regardless of status | **Resolved in code** | `calculate()` uses `countingAgainstFund()`; every transition refreshes the period | Owner confirms which statuses should count |
| G-02 | No payment tracking | **Resolved** | `Payment`, `PaymentController`, UI | — |
| G-03 | Bulk deactivate skips resignation date; bulk activate leaves a stale one | Open — Pending Business Decision | `MemberBulkActionController::setActive()` writes only `is_active` | Decide: require a date in bulk, or limit bulk to activation |
| G-04 | Special legacy/CSV amounts overwritten unless flagged manual | Open — Needs Verification | `resolveGhpAmount()`; `ghp_amount_is_manual` default false | Count members with amounts ∉ {3600, 4200}; decide |
| G-05 | Amount adjustment not transactional; not activity-logged; `recorded_by` is a name | Open | `AmountAdjustmentController`; `BenefitAmountAdjustment` has no `LogsActivity` | Wrap in a transaction; log |
| G-06 | Back-dated claims refresh only the current period | Open — Pending Business Decision | `refreshCurrentPeriod()` uses today | Decide if past-year filing is expected |
| G-07 | Viewer/Management can download any MDR | Open — Pending Business Decision | `members.mdr` is in the reports group | Decide whether to restrict |
| G-08 | Member email cannot be corrected | Open | no `email` rule in `UpdateMemberRequest` | Decide edit rules |
| G-09 | No session invalidation after password change; min-8 rule | Open | `ProfileController`, `UserController` | Add invalidation; stronger rule |
| G-10 | Old `viewer` accounts became `records_staff` | Needs Verification | role-rename migrations | Query role counts; review accounts |
| G-11 | Claims allowed for inactive / no-deduction-start members | Open — Pending Business Decision | no check in `store()`; refresh skipped | Block or warn |
| G-12 | Dashboard reimbursement count includes voided and imported | Open (low) | `Reimbursement::count()` | Relabel or filter |
| G-13 | Dead / orphaned files | Open | `EnsureUserIsAdmin`, `welcome.blade.php`, empty view folders, `_removed-by-claude/`, `tmp`, `__tmp/`, `phpunit.error.log`; the former duplicate `members/create.blade.php` was removed and `reimbursements/create.blade.php` is now active | Owner-approved cleanup of remaining candidates |
| G-14 | Scheduler dependency; no CI | Needs Verification | `routes/console.php`; `.github/` holds only skill docs | Confirm Task Scheduler; consider CI |
| G-15 | Audit-log coverage gaps | Partially resolved | Logged now: Division, Payment, receipt access. Not logged: Department, BenefitAmountAdjustment, report/MDR downloads | Decide what is audit-relevant |
| G-16 | Accrual rule reinterpretation not signed off | Open — Pending Business Decision | `BenefitAccrualService` docblock; `ghp:validate-accrual` compared 0 rows | Plain-language sign-off |
| G-17 | Dependent relation is free text | Open — Pending Business Decision | `dependents.relation`; keyword eligibility | Controlled list |
| G-18 | Division handling: typo created divisions | **Resolved** | `resolveDivisionId()` removed; validated dropdown | — |
| G-19 | `benefit_ledger` unused by app logic | Open | model only; import writes it | Confirm purpose |
| G-20 | Documentation drift | **Resolved** (2026-10-06 synchronization) | — | Keep docs updated with code |
| G-21 | Profile link/accessors missing | **Resolved** | account menu link; `initials`, `profilePhotoUrl` | — |
| G-22 | Department endpoints had no UI | **Resolved** | unified page | — |
| G-23 | `api/*` JSON rendering vestige | Open (cosmetic) | `bootstrap/app.php` | Remove with the API decision |
| G-24 | CSV import had no screen | **Resolved** | Dedicated `/members/import` page, template and summary | — |
| G-25 | Single-member status had no screen | **Resolved** | Deactivate/Reactivate on the profile | — |
| G-26 | Add Member form required a code the backend treats as optional | **Resolved 2026-10-06** | `required` removed from the input | — |
| G-27 | Legacy reimbursements defaulted to `draft` | **Resolved; migration/status counts owner-verified 2026-10-06** (not rechecked in this task) | `legacy` status; importer; backfill migration | — |
| G-28 | No separation of duties | Open — Pending Business Decision | no actor check in review/approve; `ClaimWorkflowUiTest` asserts one user can do all steps | Decide whether reviewer ≠ approver (or submitter ≠ approver) |
| G-29 | Approved/paid claims can still be edited or voided | Open — Pending Business Decision | `update()` blocks only voided; Edit/Void shown on every non-voided claim | Decide locking rules |
| G-30 | Rejection reason not enforced by the backend | Open — Pending Business Decision | `reject()` reads raw `request('reason')`, defaults to a generic text; UI modal collects one | Decide if required (and max length) |
| G-31 | Partial payment marks claim Paid; no remainder tracking | Open — Pending Business Decision | `StorePaymentRequest` allows amount ≤ claim; `PaymentTest` asserts it | Decide if partials are allowed and tracked |
| G-32 | `ghp:import-legacy --fresh` is unsafe | Open — found 2026-10-06 | `TRUNCATE … RESTART IDENTITY CASCADE` (PostgreSQL syntax) on the default connection; `CASCADE` would also clear `payments` | Rewrite for the target DB and exclude financial tables before any use |

---

## 16. Future Improvements

### Critical
- Run `php artisan migrate` and the full test suite; confirm the six unrun test files pass and reimbursement statuses look right (G-27).
- Get owner decisions on G-28, G-29, G-30, G-31 and on which statuses count against the fund.
- Accrual-rule sign-off (G-16) and special-amount review (G-04).
- Make `ghp:import-legacy --fresh` safe (G-32) before it is ever used.
- Review role data (G-10).

### Important
- Wrap amount adjustment in a transaction and log it (G-05); log Department changes (G-15).
- Session invalidation on password change and a stronger password rule (G-09).
- Decide MDR access for Viewer/Management (G-07).
- Editable member email (G-08); bulk deactivation with a resignation date (G-03).
- Test coverage for adjustments, back-dated claims, report endpoints and scheduled commands.

### Optional
- Additional notifications beyond implemented claim-status and password-reset emails; member portal and API only if the owner wants them.
- Cleanup of dead files (G-13); Laravel Policies to centralize authorization; CI workflow.

*Priorities reflect impact on financial correctness, security, workflow control and data integrity, in that order.*
