<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Benefit Period Receipt {{ $reference }}</title>
    <style>
        @page { margin: 36px 40px; }
        @include('benefit-periods._receipt-styles')
    </style>
</head>
<body>
    @include('benefit-periods._receipt-body')
</body>
</html>
