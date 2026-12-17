@props(['status'])
{{-- One badge for every claim status, so the same status looks the same on every page.
     The status is always written out as text (never colour alone).
     Hovering (or keyboard-focusing / tapping) the badge shows a short explanation of what the
     status means. "voided" is not a stored status; it is accepted here only so the Voided
     marker on a claim row looks and explains itself like the other badges. --}}
@php
    $isVoided = $status === 'voided';
    $label = $isVoided ? 'Voided' : (new \App\Models\Reimbursement)->statusLabel($status);
    $class = [
        'draft' => 'badge-agent',
        'submitted' => 'badge-pending',
        'under_review' => 'badge-pending',
        'approved' => 'badge-info',
        'for_payment' => 'badge-info',
        'paid' => 'badge-ok',
        'rejected' => 'badge-warn',
        'voided' => 'badge-warn',
        'legacy' => 'badge-legacy',
    ][$status] ?? 'badge-agent';

    $explanation = [
        'draft' => 'Recorded but not yet submitted. It does not count against the GHP fund until it is submitted.',
        'submitted' => 'Waiting for someone to start the review. From here on it counts against the GHP fund.',
        'under_review' => 'Being checked. It can then be approved or rejected.',
        'approved' => 'Accepted. Finance Staff can now queue it and record the payment.',
        'for_payment' => 'Queued for Finance Staff to pay out.',
        'paid' => 'Payment has been recorded. No further action is needed.',
        'rejected' => 'Sent back with a reason. It no longer counts against the GHP fund; it counts again if it is corrected and resubmitted.',
        'voided' => 'Cancelled (entered by mistake or a duplicate). It stays on record but no longer counts against the fund.',
        'legacy' => 'Recorded in the old system before this workflow existed. It counts against the fund and has no further steps.',
    ][$status] ?? null;

    $tipId = 'claim-status-tip-'.\Illuminate\Support\Str::random(8);
@endphp
@if ($explanation)
    {{-- tabindex makes the badge reachable by keyboard and tappable on touch screens; the
         explanation is also exposed to screen readers through aria-describedby. --}}
    <span {{ $attributes->merge(['class' => "badge badge-status badge-has-tip {$class}", 'tabindex' => '0', 'aria-describedby' => $tipId, 'data-status-tip' => $explanation]) }}>{{ $label }}</span>
    <span id="{{ $tipId }}" class="sr-only">{{ $explanation }}</span>
@else
    <span {{ $attributes->merge(['class' => "badge badge-status {$class}"]) }}>{{ $label }}</span>
@endif

@once
    <script>
        /* Status badge tooltip: one shared bubble, positioned with fixed coordinates so table and
           card overflow (including the horizontal scroll on small screens) can never clip it. */
        (function () {
            var tip = null;
            var current = null;

            function bubble() {
                if (!tip) {
                    tip = document.createElement('div');
                    tip.className = 'status-tip';
                    tip.setAttribute('role', 'tooltip');
                    tip.setAttribute('aria-hidden', 'true'); // screen readers use aria-describedby instead
                    document.body.appendChild(tip);
                }
                return tip;
            }

            function show(badge) {
                var el = bubble();
                current = badge;
                el.textContent = badge.getAttribute('data-status-tip');
                el.style.left = '0px';
                el.style.top = '0px';
                el.classList.add('is-visible');

                var b = badge.getBoundingClientRect();
                var t = el.getBoundingClientRect();
                var margin = 8;
                var left = b.left + b.width / 2 - t.width / 2;
                left = Math.max(margin, Math.min(left, window.innerWidth - t.width - margin));
                var top = b.bottom + 6;
                if (top + t.height > window.innerHeight - margin && b.top - t.height - 6 >= margin) {
                    top = b.top - t.height - 6; // not enough room below: flip above
                }
                el.style.left = left + 'px';
                el.style.top = top + 'px';
            }

            function hide() {
                current = null;
                if (tip) { tip.classList.remove('is-visible'); }
            }

            function badgeFrom(event) {
                return event.target.closest ? event.target.closest('.badge-has-tip') : null;
            }

            document.addEventListener('mouseover', function (e) { var b = badgeFrom(e); if (b && b !== current) { show(b); } });
            document.addEventListener('mouseout', function (e) { var b = badgeFrom(e); if (b && !b.contains(e.relatedTarget)) { hide(); } });
            document.addEventListener('focusin', function (e) { var b = badgeFrom(e); if (b) { show(b); } });
            document.addEventListener('focusout', function (e) { if (badgeFrom(e)) { hide(); } });
            document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { hide(); } });
            window.addEventListener('scroll', hide, true);
            window.addEventListener('resize', hide);
        })();
    </script>
@endonce
