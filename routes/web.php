<?php

use App\Http\Controllers\Admin\MemberBulkActionController;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AmountAdjustmentController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\BenefitPeriodController;
use App\Http\Controllers\BenefitPeriodReceiptController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DataQualityController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\DependentController;
use App\Http\Controllers\DivisionController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\MemberImportController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReimbursementController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return Auth::check()
        ? redirect()->route('dashboard')
        : view('auth.login');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:5,1');

    // Password recovery (Laravel password broker). Route names must stay
    // password.request / password.reset — the framework's reset-link
    // notification builds its URL from route('password.reset').
    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'reset'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:5,1')->name('password.update');
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.update-password');

    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::middleware('role:administrator,claims_staff,finance_staff,records_staff')->group(function () {
        Route::get('/members', [MemberController::class, 'index'])->name('members.index');
        Route::get('/members/create', [MemberController::class, 'create'])->middleware('role:administrator,records_staff')->name('members.create');
        Route::get('/members/import', [MemberImportController::class, 'form'])->middleware('role:administrator')->name('members.import.form');
        Route::get('/members/{member}/edit', [MemberController::class, 'edit'])->middleware('role:administrator,records_staff')->name('members.edit');
        Route::get('/members/{member}', [MemberController::class, 'show'])->name('members.show');

        // Read-only Benefit Period receipt (print view + PDF). Same roles as
        // members.show, which is where Benefit Periods are viewed. scopeBindings()
        // makes a period that isn't this member's a 404.
        Route::get('/members/{member}/benefit-periods/{benefitPeriod}/receipt', [BenefitPeriodReceiptController::class, 'show'])
            ->scopeBindings()->name('members.benefit-periods.receipt');
        Route::get('/members/{member}/benefit-periods/{benefitPeriod}/receipt/pdf', [BenefitPeriodReceiptController::class, 'download'])
            ->scopeBindings()->name('members.benefit-periods.receipt.pdf');
    });

    Route::middleware('role:administrator,claims_staff,finance_staff,records_staff,viewer_management')->group(function () {
        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/annual-ghp', [ReportController::class, 'annualGhp'])->name('reports.annual-ghp');
        Route::get('/reports/annual-ghp/csv', [ReportController::class, 'annualGhpCsv'])->name('reports.annual-ghp.csv');
        Route::get('/reports/reimbursements', [ReportController::class, 'reimbursements'])->name('reports.reimbursements');
        Route::get('/reports/reimbursements/csv', [ReportController::class, 'reimbursementsCsv'])->name('reports.reimbursements.csv');
        Route::get('/members/{member}/mdr', [ReportController::class, 'memberDataRecord'])->name('members.mdr');
    });

    Route::middleware('role:administrator')->group(function () {
        Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
        Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
        Route::post('/members/bulk-action', [MemberBulkActionController::class, 'store'])->name('members.bulk-action');
        Route::patch('/members/{member}/status', [MemberController::class, 'updateStatus'])->name('members.update-status');
        Route::post('/members/import', [MemberImportController::class, 'import'])->name('members.import');
        Route::get('/members/import/template', [MemberImportController::class, 'template'])->name('members.import.template');
        Route::post('/members/{member}/generate-benefit-period', [MemberController::class, 'generateBenefitPeriod'])->name('members.generate-benefit-period');

        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::patch('/users/{user}/status', [UserController::class, 'updateStatus'])->name('users.update-status');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');

        Route::get('/activity', [ActivityLogController::class, 'index'])->name('activity.index');

        Route::get('/data-quality', [DataQualityController::class, 'index'])->name('data-quality.index');
        Route::get('/benefit-periods/{benefitPeriod}/edit', [BenefitPeriodController::class, 'edit'])->name('benefit-periods.edit');
        Route::put('/benefit-periods/{benefitPeriod}', [BenefitPeriodController::class, 'update'])->name('benefit-periods.update');

        // Undo-style actions stay admin-only even though the forward
        // actions below are opened up to claims_staff/finance_staff — see
        // User::canManageClaims()/canManageFinances() docblocks.
        Route::post('/members/{member}/reimbursements/{reimbursement}/unvoid', [ReimbursementController::class, 'unvoid'])->name('members.reimbursements.unvoid');
        Route::delete('/members/{member}/dependents/{dependent}', [DependentController::class, 'destroy'])->name('members.dependents.destroy');
        Route::post('/members/{member}/amount-adjustments/revert-to-automatic', [AmountAdjustmentController::class, 'revertToAutomatic'])->name('members.amount-adjustments.revert-to-automatic');
    });

    // Departments & Divisions are managed from one unified page. The old
    // GET /departments and GET /divisions URLs (and their route names) stay
    // as plain redirects so bookmarks and any leftover links keep working.
    // Deliberately Route::get(), not Route::redirect(): redirect() answers
    // every HTTP method and would shadow the POST routes below.
    Route::middleware('role:administrator,records_staff')->group(function () {
        Route::get('/departments-divisions', [DivisionController::class, 'index'])->name('organization.index');
        Route::get('/departments', fn () => redirect()->route('organization.index'))->name('departments.index');
        Route::get('/divisions', fn () => redirect()->route('organization.index'))->name('divisions.index');

        Route::get('/departments/create', [DepartmentController::class, 'create'])->name('departments.create');
        Route::get('/departments/{department}/edit', [DepartmentController::class, 'edit'])->name('departments.edit');
        Route::post('/departments', [DepartmentController::class, 'store'])->name('departments.store');
        Route::put('/departments/{department}', [DepartmentController::class, 'update'])->name('departments.update');
        Route::delete('/departments/{department}', [DepartmentController::class, 'destroy'])->name('departments.destroy');

        Route::get('/divisions/create', [DivisionController::class, 'create'])->name('divisions.create');
        Route::get('/divisions/{division}/edit', [DivisionController::class, 'edit'])->name('divisions.edit');
        Route::post('/divisions', [DivisionController::class, 'store'])->name('divisions.store');
        Route::put('/divisions/{division}', [DivisionController::class, 'update'])->name('divisions.update');
        Route::delete('/divisions/{division}', [DivisionController::class, 'destroy'])->name('divisions.destroy');
    });

    // Claims Staff can manage reimbursements and dependents (day-to-day
    // claims work) but not undo them — see the two routes above.
    Route::middleware('role:administrator,claims_staff')->group(function () {
        Route::get('/members/{member}/reimbursements/create', [ReimbursementController::class, 'create'])->name('members.reimbursements.create');
        Route::get('/members/{member}/reimbursements/{reimbursement}/edit', [ReimbursementController::class, 'edit'])->name('members.reimbursements.edit');
        Route::post('/members/{member}/reimbursements', [ReimbursementController::class, 'store'])->name('members.reimbursements.store');
        Route::put('/members/{member}/reimbursements/{reimbursement}', [ReimbursementController::class, 'update'])->name('members.reimbursements.update');
        Route::post('/members/{member}/reimbursements/{reimbursement}/submit', [ReimbursementController::class, 'submit'])->name('members.reimbursements.submit');
        Route::post('/members/{member}/reimbursements/{reimbursement}/review', [ReimbursementController::class, 'review'])->name('members.reimbursements.review');
        Route::post('/members/{member}/reimbursements/{reimbursement}/approve', [ReimbursementController::class, 'approve'])->name('members.reimbursements.approve');
        Route::post('/members/{member}/reimbursements/{reimbursement}/reject', [ReimbursementController::class, 'reject'])->name('members.reimbursements.reject');
        Route::post('/members/{member}/reimbursements/{reimbursement}/void', [ReimbursementController::class, 'void'])->name('members.reimbursements.void');

        Route::post('/members/{member}/dependents', [DependentController::class, 'store'])->name('members.dependents.store');
        Route::put('/members/{member}/dependents/{dependent}', [DependentController::class, 'update'])->name('members.dependents.update');
    });

    // Finance Staff can record a manual GHP amount adjustment, but not
    // revert one (see the admin-only route above).
    Route::middleware('role:administrator,finance_staff')->group(function () {
        Route::get('/members/{member}/amount-adjustments/create', [AmountAdjustmentController::class, 'create'])->name('members.amount-adjustments.create');
        Route::get('/members/{member}/reimbursements/{reimbursement}/payments/create', [PaymentController::class, 'create'])->name('members.payments.create');
        Route::post('/members/{member}/amount-adjustments', [AmountAdjustmentController::class, 'store'])->name('members.amount-adjustments.store');
        Route::post('/members/{member}/reimbursements/{reimbursement}/for-payment', [ReimbursementController::class, 'forPayment'])->name('members.reimbursements.for-payment');
        Route::post('/members/{member}/reimbursements/{reimbursement}/payments', [PaymentController::class, 'store'])->name('members.payments.store');
    });

    // Records Staff can create and edit core member info, but not
    // deactivate/reactivate, bulk-act, import, or generate benefit periods
    // — see User::canManageMemberRecords() docblock.
    Route::middleware('role:administrator,records_staff')->group(function () {
        Route::post('/members', [MemberController::class, 'store'])->name('members.store');
        Route::put('/members/{member}', [MemberController::class, 'update'])->name('members.update');
    });

});
