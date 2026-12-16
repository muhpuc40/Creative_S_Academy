<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $certificate->certificate_no }}</title>
    @include('certificates._fonts')
    <style>
        @page { margin: 0; }
        body { margin: 0; }
    </style>
    @include('certificates._styles')
</head>
<body>
    @include('certificates._document')
</body>
</html>
