<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $invoice->invoice_no }}</title>
    <style>
        @page { margin: 16mm 15mm 24mm; }   /* the bottom margin holds the note */
        body { margin: 0; }
    </style>
    @include('invoices._styles')
    <style>
        /* PDF only: the closing note (with its line) sits at the foot of every page */
        .invoice .note { position: fixed; left: 0; right: 0; bottom: -12mm; margin: 0; }
    </style>
</head>
<body>
    <div class="invoice">
        @include('invoices._document')
    </div>
</body>
</html>
