<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreGroupRequest;
use App\Http\Requests\UpdateGroupRequest;
use App\Http\Requests\UpdateGroupStatusRequest;
use App\Models\Group;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class GroupController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $status = $request->query('status', 'active'); // 'active' (default) | 'inactive' | 'all'

        $groups = Group::query()
            ->withCount('members')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('code', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhere('contact_person', 'like', "%{$search}%");
                });
            })
            ->when($status === 'active', fn ($query) => $query->active())
            ->when($status === 'inactive', fn ($query) => $query->inactive())
            // $status === 'all' -> no filter applied, shows both
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        $viewData = [
            'groups' => $groups,
            'search' => $search,
            'status' => $status,
        ];

        // Same live-search pattern as members/index: return just the
        // results partial for ajax requests so the search box can update
        // the table without a full page reload.
        if ($request->ajax()) {
            return view('groups._results', $viewData);
        }

        return view('groups.index', $viewData);
    }

    public function store(StoreGroupRequest $request): RedirectResponse
    {
        $group = Group::create($request->validated() + [
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()
            ->route('groups.show', $group)
            ->with('status', "Group {$group->code} created.");
    }

    public function show(Group $group): View
    {
        $group->loadCount([
            'members',
            'members as active_members_count' => fn ($query) => $query->active(),
            'members as inactive_members_count' => fn ($query) => $query->inactive(),
        ]);

        return view('groups.show', [
            'group' => $group,
        ]);
    }

    public function update(UpdateGroupRequest $request, Group $group): RedirectResponse
    {
        $group->update($request->validated() + [
            'is_active' => $request->boolean('is_active', $group->is_active),
        ]);

        return redirect()
            ->route('groups.show', $group)
            ->with('status', "Group {$group->code} updated.");
    }

    public function updateStatus(UpdateGroupStatusRequest $request, Group $group): RedirectResponse
    {
        $group->update(['is_active' => ! $group->is_active]);

        return redirect()->route('groups.index', $request->only(['status', 'search']))
            ->with('status', "Group {$group->code} ".($group->is_active ? 'activated.' : 'deactivated.'));
    }
}
