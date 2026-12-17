<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RedirectsToOrganization;
use App\Http\Requests\StoreDepartmentRequest;
use App\Http\Requests\UpdateDepartmentRequest;
use App\Models\Department;
use App\Models\Division;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Write actions for Departments. The listing lives on the unified
 * "Departments & Divisions" page (DivisionController::index) — Divisions are
 * the parent level, so that page is built from them.
 */
class DepartmentController extends Controller
{
    use RedirectsToOrganization;

    public function create(Request $request): View
    {
        return view('organization.form', [
            'formType' => 'department',
            'record' => null,
            'divisions' => Division::query()->orderBy('member_type')->orderBy('name')->get(),
            'selectedDivisionId' => $request->query('division_id'),
        ]);
    }

    public function edit(Department $department): View
    {
        return view('organization.form', [
            'formType' => 'department',
            'record' => $department,
            'divisions' => Division::query()->orderBy('member_type')->orderBy('name')->get(),
            'selectedDivisionId' => $department->division_id,
        ]);
    }

    public function store(StoreDepartmentRequest $request): RedirectResponse
    {
        $department = Department::create($request->safe()->only(['name', 'division_id']));

        return $this->organizationRedirect($request)
            ->with('status', "Department \"{$department->name}\" added.");
    }

    public function update(UpdateDepartmentRequest $request, Department $department): RedirectResponse
    {
        $newDivisionId = (int) $request->validated('division_id') ?: null;
        $divisionChanged = $newDivisionId !== null && $newDivisionId !== (int) $department->division_id;

        DB::transaction(function () use ($request, $department, $newDivisionId, $divisionChanged): void {
            $department->update([
                'name' => $request->validated('name'),
                'division_id' => $newDivisionId,
            ]);

            // Opt-in only (see UpdateDepartmentRequest): keep the assigned
            // members consistent with the department's new division. Saved one
            // by one so each change lands in the member's activity log.
            if ($divisionChanged && $request->boolean('move_members')) {
                $department->members()->withTrashed()
                    ->where(fn ($query) => $query->whereNull('division_id')->orWhere('division_id', '!=', $newDivisionId))
                    ->get()
                    ->each(fn ($member) => $member->update(['division_id' => $newDivisionId]));
            }
        });

        return $this->organizationRedirect($request)
            ->with('status', "Department \"{$department->name}\" updated.");
    }

    /**
     * A department that members are assigned to can't be deleted: the
     * members.department_id foreign key is nullOnDelete, so the database would
     * quietly unassign them. Reassign or clear those members first.
     */
    public function destroy(Request $request, Department $department): RedirectResponse
    {
        abort_unless($request->user()?->canManageMemberRecords() ?? false, 403);

        if ($department->isInUse()) {
            return $this->organizationRedirect($request)
                ->withErrors(['delete' => 'This Department cannot be deleted because it is currently assigned to existing members.']);
        }

        $name = $department->name;
        $department->delete();

        return $this->organizationRedirect($request)
            ->with('status', "Department \"{$name}\" deleted.");
    }
}
