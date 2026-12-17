@extends('layouts.app')

@section('title', 'Activity Log')

@section('content')
    <p class="help-text">A record of who changed what, and when. Use the category filter to narrow the list.</p>
    <div class="card">
        <form method="GET" action="{{ route('activity.index') }}" class="toolbar">
            <div class="field" style="flex: 0 1 260px;">
                <label for="log_name">Category</label>
                <select id="log_name" name="log_name" onchange="this.form.submit()">
                    <option value="">All</option>
                    @foreach ($logNames as $name)
                        <option value="{{ $name }}" @selected($logName === $name)>{{ ucfirst($name) }}</option>
                    @endforeach
                </select>
            </div>
            @if ($logName)
                <a href="{{ route('activity.index') }}" class="btn btn-ghost">Clear</a>
            @endif
        </form>
    </div>

    <div class="card">
        @if ($activities->isEmpty())
            <div class="empty-state">
                <h3>No activity recorded yet</h3>
                <p>Actions across the system will show up here as they happen.</p>
            </div>
        @else
            <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th style="width: 130px;">When</th>
                        <th style="width: 140px;">By</th>
                        <th style="width: 130px;">Category</th>
                        <th>What changed</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($activities as $activity)
                        <tr>
                            <td class="log-when">
                                @if ($activity->created_at)
                                    <span class="log-date">{{ $activity->created_at->format('M d, Y') }}</span>
                                    <span class="log-time">{{ $activity->created_at->format('g:i A') }}</span>
                                @else
                                    &mdash;
                                @endif
                            </td>
                            <td>{{ $activity->causer->name ?? 'System' }}</td>
                            <td><span class="badge badge-employee">{{ ucfirst(str_replace('_', ' ', $activity->log_name)) }}</span></td>
                            <td>
                                <div>{{ $activity->description }}</div>

                                @if ($activity->subject)
                                    <div class="hint" style="margin-top: 2px;">
                                        @if ($activity->subject instanceof \App\Models\Member)
                                            <a href="{{ route('members.show', $activity->subject) }}">{{ $activity->subject->code }} &middot; {{ $activity->subject->full_name }}</a>
                                        @elseif ($activity->subject instanceof \App\Models\Dependent && $activity->subject->member)
                                            Dependent of <a href="{{ route('members.show', $activity->subject->member) }}">{{ $activity->subject->member->code }} &middot; {{ $activity->subject->member->full_name }}</a>
                                        @elseif ($activity->subject instanceof \App\Models\Reimbursement && $activity->subject->member)
                                            Reimbursement for <a href="{{ route('members.show', $activity->subject->member) }}">{{ $activity->subject->member->code }} &middot; {{ $activity->subject->member->full_name }}</a>
                                        @elseif ($activity->subject instanceof \App\Models\User)
                                            User account: {{ $activity->subject->email }}
                                        @endif
                                    </div>
                                @endif

                                <x-activity-changes :activity="$activity" />
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>

            <div class="pagination">
                {{ $activities->links() }}
            </div>
        @endif
    </div>
@endsection
