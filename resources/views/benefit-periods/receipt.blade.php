<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Benefit Period Receipt {{ $reference }}</title>
    <style>
        @include('benefit-periods._receipt-styles')

        /* Screen only: gray desk, white A4-ish sheet, and the toolbar. */
        @media screen {
            body { background: #E7ECEA; margin: 0; padding: 16px; }
            .toolbar { max-width: 190mm; margin: 0 auto 12px; display: flex; gap: 8px; align-items: center; }
            .toolbar .spacer { flex: 1; }
            .toolbar a, .toolbar button {
                font: inherit; font-size: 13px; padding: 8px 14px; border-radius: 6px; cursor: pointer;
                border: 1px solid #0F5C50; background: #fff; color: #0F5C50; text-decoration: none;
            }
            .toolbar button.primary { background: #0F5C50; color: #fff; }
            .sheet { max-width: 190mm; margin: 0 auto; background: #fff; padding: 16mm; box-shadow: 0 1px 6px rgba(0,0,0,.15); box-sizing: border-box; }
        }

        /* Print: A4, clean margins, nothing but the receipt. */
        @page { size: A4; margin: 16mm; }
        @media print {
            .no-print { display: none !important; }
            body { background: #fff; margin: 0; padding: 0; }
            .sheet { box-shadow: none; padding: 0; max-width: none; }
            h2, table { page-break-inside: avoid; }
        }
    </style>
</head>
<body>
    <div class="toolbar no-print">
        <button type="button" class="primary" onclick="window.print()">Print</button>
        <a href="{{ route('members.benefit-periods.receipt.pdf', [$member, $period]) }}">Download PDF</a>
        <span class="spacer"></span>
        <a href="{{ route('members.show', $member) }}">Back to member</a>
    </div>

    <div class="sheet">
        @include('benefit-periods._receipt-body')
    </div>

    @if ($autoPrint)
        <script>window.addEventListener('load', function () { window.print(); });</script>
    @endif
</body>
</html>
