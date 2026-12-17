@props(['activity'])
{{-- Plain-language list of what changed in one activity-log entry.
     Used by the member profile feed and the Activity Log page so both read the same. --}}
@php
    $logProps = $activity->properties;
    $new = $logProps->get('attributes');
    $old = $logProps->get('old');
@endphp
@if (is_array($new) && $new !== [])
    @php
        $labels = [
            // (contribution_* / reference_no labels are kept only so old audit-log entries
            // from the removed Contributions Ledger still read clearly.)
            'code' => 'Member code', 'old_code' => 'Old member code', 'email' => 'Email',
            'member_type' => 'Member type', 'civil_status' => 'Civil status',
            'first_name' => 'First name', 'last_name' => 'Last name', 'middle_name' => 'Middle name',
            'address' => 'Address', 'birthdate' => 'Birthdate', 'apply_date' => 'Application date',
            'deduction_start_date' => 'Deduction start date', 'resignation_date' => 'Resignation date',
            'ghp_amount' => 'GHP amount', 'ghp_amount_is_manual' => 'Manual GHP amount',
            'division_id' => 'Division', 'department_id' => 'Department', 'member_id' => 'Member',
            'is_active' => 'Active', 'remarks' => 'Remarks', 'name' => 'Name', 'role' => 'Role',
            'relation' => 'Relation',
            'or_no' => 'OR number', 'or_date' => 'OR date', 'or_amount' => 'Claim amount',
            'hospital_name' => 'Hospital', 'status' => 'Status', 'status_remarks' => 'Status remarks',
            'reject_reason' => 'Rejection reason', 'is_voided' => 'Voided', 'voided_reason' => 'Void reason',
            'amount' => 'Amount', 'payment_date' => 'Payment date', 'payment_method' => 'Payment method',
            'payment_reference' => 'Payment reference', 'check_number' => 'Check number',
            'reference_no' => 'Reference number', 'contribution_date' => 'Contribution date',
            'contribution_tier' => 'Contribution tier',
        ];
        $moneyFields = ['ghp_amount', 'or_amount', 'amount'];
        $boolFields = ['is_active', 'is_voided', 'ghp_amount_is_manual'];
        $roleNames = [
            'administrator' => 'Administrator', 'claims_staff' => 'Claims Staff', 'finance_staff' => 'Finance Staff',
            'records_staff' => 'Records Staff', 'viewer_management' => 'Viewer/Management',
        ];

        // Division / department names, looked up once per page render.
        if (! app()->bound('activity.name-lookups')) {
            app()->instance('activity.name-lookups', [
                'division_id' => \App\Models\Division::pluck('name', 'id')->all(),
                'department_id' => \App\Models\Department::pluck('name', 'id')->all(),
            ]);
        }
        $lookups = app('activity.name-lookups');

        $format = function (string $field, $value) use ($moneyFields, $boolFields, $lookups, $roleNames) {
            if ($value === null || $value === '') {
                return '—';
            }
            if (in_array($field, $boolFields, true)) {
                return filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 'Yes' : 'No';
            }
            if ($field === 'member_type') {
                return (int) $value === \App\Models\Member::MEMBER_TYPE_AGENT ? 'Agent' : 'Employee';
            }
            if ($field === 'civil_status') {
                return (int) $value === 1 ? 'Married' : 'Single';
            }
            if (isset($lookups[$field])) {
                return $lookups[$field][$value] ?? 'Removed record';
            }
            if ($field === 'role') {
                return $roleNames[$value] ?? ucfirst(str_replace('_', ' ', (string) $value));
            }
            if ($field === 'status' && in_array($value, \App\Models\Reimbursement::STATUSES, true)) {
                return (new \App\Models\Reimbursement)->statusLabel((string) $value);
            }
            if ($field === 'payment_method') {
                return ucwords(str_replace(['_', '-'], ' ', (string) $value));
            }
            if (in_array($field, $moneyFields, true) && is_numeric($value)) {
                return '₱'.number_format((float) $value, 2);
            }
            if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}(T|\s|$)/', $value)) {
                try {
                    return \Illuminate\Support\Carbon::parse($value)->format('M d, Y');
                } catch (\Throwable $e) {
                    return $value;
                }
            }
            return is_scalar($value) ? (string) $value : json_encode($value);
        };

        $isUpdate = is_array($old);
        // On "created" entries, hide empty fields so the list shows only what was filled in.
        $rows = collect($new)->filter(fn ($value) => $isUpdate || ! ($value === null || $value === ''));
    @endphp
    @if ($rows->isNotEmpty())
        <ul class="change-list">
            @foreach ($rows as $field => $newValue)
                <li>
                    <strong>{{ $labels[$field] ?? ucfirst(str_replace('_', ' ', (string) $field)) }}</strong>:
                    @if ($isUpdate)
                        {{ $format($field, $old[$field] ?? null) }} &rarr; {{ $format($field, $newValue) }}
                    @else
                        {{ $format($field, $newValue) }}
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
@endif
