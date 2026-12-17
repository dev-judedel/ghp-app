@component('mail::message')
# GHP claim update

Hello {{ $recipientName }},

A reimbursement claim for {{ $memberName }} has been marked as {{ $eventLabel }}.

- Claim: {{ $claimLabel }}
- Amount: ₱{{ $claimAmount }}
- Updated by: {{ $actorName }}
- Reason / note: {{ $reason }}

@component('mail::button', ['url' => $claimUrl])
Open claim
@endcomponent

Thanks,
{{ config('app.name') }}
@endcomponent
