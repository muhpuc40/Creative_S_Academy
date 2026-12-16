{{--
The certificate itself, shared by the web page (certificates/show) and the PDF (certificates/pdf).
Data: App\Services\Certificate\CertificateService::viewData().
--}}
<div class="cert">
    <div class="frame-outer"></div>
    <div class="frame-inner"></div>
    <div class="corner tl"></div>
    <div class="corner tr"></div>
    <div class="corner bl"></div>
    <div class="corner br"></div>
    {{-- the logo mark, faint, in the middle (under everything else) --}}
    @if ($watermark)
        <img src="{{ $watermark }}" alt="" class="watermark">
    @endif
    <div class="content">
        @if ($logo)
            <img src="{{ $logo }}" alt="{{ $issuer }}" class="logo">
        @endif
        <div class="title">CERTIFICATE</div>
        <div class="subtitle">OF COMPLETION</div>
        <div class="divider"></div>

        <div class="lead">This is to certify that</div>
        <div class="name" style="font-size: {{ $nameSize }}pt;">{{ $d['name'] }}</div>
        <div class="name-line"></div>

        <div class="lead course-lead">has successfully completed the course</div>
        <div class="course" style="font-size: {{ $courseSize }}pt;">{{ $d['course'] }}</div>
        <div class="meta">Batch {{ $d['batch'] }}<span class="dot">&bull;</span>Completed on {{ $completedOn }}</div>
    </div>

    <table class="footer">
        <tr>
            <td class="left">
                <div class="label">CERTIFICATE NO.</div>
                <div class="value">{{ $certificate->certificate_no }}</div>
                <div class="label">ISSUED ON</div>
                <div class="value last">{{ $issuedOn }}</div>
            </td>
            <td class="middle">
                @if ($seal)<img src="{{ $seal }}" alt="Seal" class="seal">@endif
            </td>
            <td class="right">
                <div class="qr-box">
                    <img src="{{ $qr }}" alt="QR code" class="qr">
                    <div class="qr-text">Scan to verify</div>
                </div>
            </td>
        </tr>
    </table>
</div>