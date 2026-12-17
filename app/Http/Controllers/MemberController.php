<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreMemberRequest;
use App\Http\Requests\UpdateMemberStatusRequest;
use App\Http\Requests\UpdateMemberRequest;
use App\Models\Department;
use App\Models\Dependent;
use App\Models\Division;
use App\Models\Member;
use App\Services\BenefitAccrualService;
use App\Services\MemberFinancialHistory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class MemberController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $type = $request->query('type');           // 'employee' | 'agent' | null
        $departmentId = $request->query('department'); // department id | null
        $divisionId = $request->query('division');   // division id | null
        $status = $request->query('status', 'active'); // 'active' (default) | 'inactive' | 'all'

        $members = Member::query()
            ->with(['division', 'department'])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('code', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('first_name', 'like', "%{$search}%");
                });
            })
            ->when($type === 'employee', fn ($query) => $query->employees())
            ->when($type === 'agent', fn ($query) => $query->agents())
            ->when($departmentId, fn ($query) => $query->where('department_id', $departmentId))
            ->when($divisionId, fn ($query) => $query->where('division_id', $divisionId))
            ->when($status === 'active', fn ($query) => $query->active())
            ->when($status === 'inactive', fn ($query) => $query->inactive())
            // $status === 'all' -> no filter applied, shows both
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->paginate(25)
            ->withQueryString();

        $viewData = [
            'members' => $members,
            'search' => $search,
            'type' => $type,
            'departmentId' => $departmentId,
            'divisionId' => $divisionId,
            'status' => $status,
            'departments' => Department::orderBy('name')->get(),
            'divisions' => Division::orderBy('member_type')->orderBy('name')->get(),
        ];

        // Live search: the search box fires these requests as the user types
        // (see the script in members/index.blade.php). Return just the
        // results partial so we're not re-sending the whole page/modals on
        // every keystroke.
        if ($request->ajax()) {
            return view('members._results', $viewData);
        }

        return view('members.index', $viewData);
    }

    public function create(): View
    {
        return view('members.form', [
            'member' => null,
            'departments' => Department::orderBy('name')->get(),
            'divisions' => Division::orderBy('member_type')->orderBy('name')->get(),
        ]);
    }

    public function edit(Member $member): View
    {
        return view('members.form', [
            'member' => $member,
            'departments' => Department::orderBy('name')->get(),
            'divisions' => Division::orderBy('member_type')->orderBy('name')->get(),
        ]);
    }

    public function store(StoreMemberRequest $request, BenefitAccrualService $accrualService): RedirectResponse
    {
        $data = $request->validated();

        // Present only when the member is Married (see StoreMemberRequest);
        // it is not a members column, so keep it out of Member::create().
        $spouse = $data['spouse'] ?? null;
        unset($data['spouse']);

        // One transaction: if the spouse cannot be saved, the member is not
        // saved either, so a married member never exists without the spouse
        // they were registered with.
        $member = DB::transaction(function () use ($data, $spouse, $request, $accrualService): Member {
            $member = Member::create($data + [
                'is_active' => $request->boolean('is_active', true),
            ]);

            if ($spouse !== null) {
                $member->dependents()->create([
                    'name' => Dependent::composeName(
                        $spouse['first_name'] ?? null,
                        $spouse['middle_name'] ?? null,
                        $spouse['last_name'] ?? null,
                        $spouse['suffix'] ?? null,
                    ),
                    'relation' => Dependent::RELATION_SPOUSE,
                    'birthdate' => $spouse['birthdate'] ?? null,
                ]);

                // Same sync DependentController runs after adding a dependent,
                // so the stored GHP amount matches what the existing rules
                // give a member who has a (non-child, always eligible) spouse.
                $member->load('dependents');
                $member->update(['ghp_amount' => $accrualService->resolveGhpAmount($member)]);
            }

            return $member;
        });

        return redirect()
            ->route('members.show', $member)
            ->with('status', "Member {$member->code} created.".($spouse !== null ? ' Spouse added as a dependent.' : ''));
    }

    public function show(Member $member, BenefitAccrualService $accrualService, MemberFinancialHistory $financialHistory): View
    {
        $member->load([
            'division',
            'department',
            'dependents',
            'benefitPeriods' => fn ($q) => $q->orderByDesc('from_date'),
            'amountAdjustments' => fn ($q) => $q->orderByDesc('requested_at'),
        ]);

        $reimbursements = $member->reimbursements()
            ->orderByDesc('or_date')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $currentBenefitPeriod = $member->benefitPeriods->first();
        [$currentCoverageStart, $currentCoverageEnd] = $accrualService->coveragePeriod($member->member_type, now());
        $currentBenefitPeriodGenerated = $member->benefitPeriods->contains(
            fn ($period) => $period->from_date->isSameDay($currentCoverageStart)
                && $period->to_date->isSameDay($currentCoverageEnd)
        );

        return view('members.show', [
            'member' => $member,
            'reimbursements' => $reimbursements,
            'currentBenefitPeriod' => $currentBenefitPeriod,
            'currentBenefitPeriodGenerated' => $currentBenefitPeriodGenerated,
            'activityFeed' => $this->buildMemberActivityFeed($member),
            // Read-only, derived from existing records (see MemberFinancialHistory).
            'financialHistory' => $financialHistory->build($member),
        ]);
    }

    /**
     * Combines this member's own activity log with activity on their
     * dependents and reimbursements — those are logged on their own
     * models (see Dependent/Reimbursement::getActivitylogOptions), so a
     * change to "Juan's dependent" wouldn't otherwise show up when looking
     * at Juan's page.
     *
     * One query per related model type (not one query per row) — $member
     * already has dependents/reimbursements eager-loaded by show(), so this
     * just batches their activity rows via subject_id IN (...) instead of
     * looping and hitting the activity_log table once per dependent/
     * reimbursement.
     */
    private function buildMemberActivityFeed(Member $member): \Illuminate\Support\Collection
    {
        $activities = $member->activities()->with('causer')->get();

        $dependentIds = $member->dependents->pluck('id');
        if ($dependentIds->isNotEmpty()) {
            $activities = $activities->merge(
                \Spatie\Activitylog\Models\Activity::query()
                    ->where('subject_type', \App\Models\Dependent::class)
                    ->whereIn('subject_id', $dependentIds)
                    ->with('causer')
                    ->get()
            );
        }

        $reimbursementIds = $member->reimbursements->pluck('id');
        if ($reimbursementIds->isNotEmpty()) {
            $activities = $activities->merge(
                \Spatie\Activitylog\Models\Activity::query()
                    ->where('subject_type', \App\Models\Reimbursement::class)
                    ->whereIn('subject_id', $reimbursementIds)
                    ->with('causer')
                    ->get()
            );
        }

        return $activities->sortByDesc('created_at')->take(30)->values();
    }

    public function update(UpdateMemberRequest $request, Member $member): RedirectResponse
    {
        // Status (is_active) is deliberately not part of this update — see
        // UpdateMemberRequest::rules(). This method only ever writes fields
        // that request validates, so a member's active/inactive status can
        // only change via the dedicated updateStatus() action below.
        $member->update($request->validated());

        return redirect()
            ->route('members.show', $member)
            ->with('status', "Member {$member->code} updated.");
    }

    public function updateStatus(UpdateMemberStatusRequest $request, Member $member): RedirectResponse
    {
        if ($member->is_active) {
            $member->update([
                'is_active' => false,
                'resignation_date' => $request->validated('resignation_date'),
            ]);
        } else {
            $member->update([
                'is_active' => true,
                'resignation_date' => null,
            ]);
        }

        return redirect()->route('members.index', $request->only(['status', 'search']))
            ->with('status', "Member {$member->code} ".($member->is_active ? 'activated.' : 'deactivated.'));
    }

    public function generateBenefitPeriod(Member $member, BenefitAccrualService $accrualService): RedirectResponse
    {
        abort_unless(auth()->user()->isAdmin(), 403);

        $asOf = now();
        [$from, $to] = $accrualService->coveragePeriod($member->member_type, $asOf);
        $alreadyGenerated = $member->benefitPeriods()
            ->whereDate('from_date', $from->toDateString())
            ->whereDate('to_date', $to->toDateString())
            ->exists();

        if ($alreadyGenerated) {
            return $this->alreadyGeneratedResponse($member);
        }

        if (! $member->is_active) {
            return redirect()->route('members.show', $member)
                ->with('status', "Can't generate a benefit period — {$member->code} is marked Inactive.");
        }

        if ($member->deduction_start_date === null) {
            return redirect()->route('members.show', $member)
                ->with('status', "Can't generate a benefit period — {$member->code} has no deduction start date on file.");
        }

        $period = $accrualService->generateOnce($member, $asOf);

        if ($period === null) {
            return $this->alreadyGeneratedResponse($member);
        }

        return redirect()->route('members.show', $member)
            ->with('status', sprintf(
                'Benefit period %s – %s generated: ₱%s available (₱%s used of ₱%s).',
                $period->from_date->format('M d, Y'),
                $period->to_date->format('M d, Y'),
                number_format($period->ghp_available, 2),
                number_format($period->ghp_used, 2),
                number_format($period->ghp_amount, 2),
            ));
    }

    private function alreadyGeneratedResponse(Member $member): RedirectResponse
    {
        return redirect()
            ->route('members.show', $member)
            ->with('status', 'This benefit period has already been generated and cannot be generated again.');
    }
}
