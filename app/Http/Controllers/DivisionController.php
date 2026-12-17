<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RedirectsToOrganization;
use App\Http\Requests\StoreDivisionRequest;
use App\Http\Requests\UpdateDivisionRequest;
use App\Models\Department;
use App\Models\Division;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DivisionController extends Controller
{
    use RedirectsToOrganization;

    /**
     * The unified "Departments & Divisions" page: each Division with its
     * Departments underneath, plus any legacy Departments that were never
     * assigned to a Division (departments.division_id is nullable).
     */
    public function index(): View
    {
        return view('organization.index', [
            'divisions' => Division::query()
                ->withCount('members', 'departments')
                ->with(['departments' => fn ($query) => $query->withCount('members')->orderBy('name')])
                ->orderBy('member_type')
                ->orderBy('name')
                ->get(),
            'unassignedDepartments' => Department::query()
                ->whereNull('division_id')
                ->withCount('members')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function create(): View
    {
        return view('organization.form', [
            'formType' => 'division',
            'record' => null,
            'divisions' => collect(),
        ]);
    }

    public function edit(Division $division): View
    {
        return view('organization.form', [
            'formType' => 'division',
            'record' => $division,
            'divisions' => collect(),
        ]);
    }

    public function store(StoreDivisionRequest $request): RedirectResponse
    {
        $division = Division::create($request->validated());

        return $this->organizationRedirect($request)
            ->with('status', "Division \"{$division->name}\" added.");
    }

    public function update(UpdateDivisionRequest $request, Division $division): RedirectResponse
    {
        $division->update($request->validated());

        return $this->organizationRedirect($request)
            ->with('status', "Division \"{$division->fresh()->name}\" updated.");
    }

    public function destroy(Request $request, Division $division): RedirectResponse
    {
        abort_unless($request->user()?->canManageMemberRecords() ?? false, 403);

        if ($division->isInUse()) {
            return $this->organizationRedirect($request)
                ->withErrors(['delete' => $this->inUseMessage($division)]);
        }

        $name = $division->name;
        $division->delete();

        return $this->organizationRedirect($request)
            ->with('status', "Division \"{$name}\" deleted.");
    }

    /**
     * Spells out *what* is still using the division, so the user knows what to
     * reassign first (isInUse() is the actual gate — this is just the wording).
     */
    private function inUseMessage(Division $division): string
    {
        $parts = array_filter([
            ($departments = $division->departments()->count()) ? "{$departments} department(s)" : null,
            ($members = $division->members()->withTrashed()->count()) ? "{$members} member(s)" : null,
            ($periods = $division->benefitPeriods()->count()) ? "{$periods} benefit period record(s)" : null,
        ]);

        return 'This Division cannot be deleted because it is still in use by '.implode(', ', $parts).'. Reassign or remove those first.';
    }
}
