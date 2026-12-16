{{-- The certificate sheet: one landscape A4 page (297 x 210 mm). Absolute positions and plain
tables only: the PDF engine (dompdf) knows no flexbox or grid. --}}
<style>
    .cert {
        position: relative;
        width: 297mm;
        height: 210mm;
        overflow: hidden;
        background: #ffffff;
        color: #1a1530;
        font-family: 'Poppins', Helvetica, Arial, sans-serif;
    }

    .cert * {
        box-sizing: content-box;
    }

    .cert img {
        display: inline-block;
        max-width: none;
        vertical-align: bottom;
    }

    /* same inside the admin panel (its base CSS makes images blocks) */

    /* frame: a purple line, a soft inner line, magenta corners */
    .cert .frame-outer {
        position: absolute;
        top: 8mm;
        left: 8mm;
        width: 280mm;
        height: 193mm;
        border: 0.5mm solid #8437e7;
    }

    .cert .frame-inner {
        position: absolute;
        top: 11mm;
        left: 11mm;
        width: 274.5mm;
        height: 187.5mm;
        border: 0.3mm solid #ece6f7;
    }

    .cert .corner {
        position: absolute;
        width: 15mm;
        height: 15mm;
        border: 0 solid #b528d5;
    }

    /* each corner covers the frame's corner: the frame runs from 8 to 289 mm across, 8 to 202 mm down */
    .cert .corner.tl {
        top: 8mm;
        left: 8mm;
        border-top-width: 1.4mm;
        border-left-width: 1.4mm;
    }

    .cert .corner.tr {
        top: 8mm;
        left: 272.6mm;
        border-top-width: 1.4mm;
        border-right-width: 1.4mm;
    }

    .cert .corner.bl {
        top: 185.6mm;
        left: 8mm;
        border-bottom-width: 1.4mm;
        border-left-width: 1.4mm;
    }

    .cert .corner.br {
        top: 185.6mm;
        left: 272.6mm;
        border-bottom-width: 1.4mm;
        border-right-width: 1.4mm;
    }

    /* 60 x 60 mm in the middle of the page: top = (210 - 60) / 2, left = (297 - 60) / 2.
       Exact positions, because the PDF engine can't centre things vertically. */
    .cert .watermark {
        position: absolute;
        top: 75mm;
        left: 118.5mm;
        width: 60mm;
        height: 60mm;
        opacity: 0.07;
    }

    .cert .content {
        position: absolute;
        top: 19mm;
        left: 20mm;
        width: 257mm;
        text-align: center;
    }

    .cert .logo {
        height: 12mm;
    }

    .cert .title {
        margin-top: 5mm;
        font-weight: bold;
        font-size: 30pt;
        line-height: 1.1;
        letter-spacing: 2mm;
        color: #1a1530;
    }

    .cert .subtitle {
        margin-top: 1.5mm;
        font-family: 'Poppins Medium', 'Poppins', Helvetica, sans-serif;
        font-size: 10.5pt;
        letter-spacing: 1.6mm;
        color: #b528d5;
    }

    .cert .divider {
        width: 26mm;
        height: 0.7mm;
        margin: 5mm auto 0;
        background: #8437e7;
    }

    .cert .lead {
        margin-top: 5mm;
        font-size: 11.5pt;
        color: #6b6880;
    }

    .cert .name {
        margin-top: 2mm;
        font-weight: bold;
        line-height: 1.25;
        color: #8437e7;
    }

    .cert .name-line {
        width: 130mm;
        height: 0.3mm;
        margin: 2mm auto 0;
        background: #ece6f7;
    }

    .cert .lead.course-lead {
        margin-top: 4mm;
    }

    .cert .course {
        margin-top: 1.5mm;
        font-weight: bold;
        line-height: 1.3;
        color: #1a1530;
    }

    .cert .meta {
        margin-top: 3mm;
        font-size: 10pt;
        color: #6b6880;
    }

    .cert .meta .dot {
        color: #b528d5;
        padding: 0 2mm;
    }

    .cert .footer {
        position: absolute;
        top: 157mm;
        left: 24mm;
        width: 249mm;
        border-collapse: collapse;
    }

    .cert .footer td {
        vertical-align: bottom;
        padding: 0;
    }

    .cert .footer .left {
        width: 38%;
        text-align: left;
    }

    .cert .footer .middle {
        width: 24%;
        text-align: center;
    }

    .cert .footer .right {
        width: 38%;
        text-align: right;
    }

    .cert .label {
        font-family: 'Poppins Medium', 'Poppins', Helvetica, sans-serif;
        font-size: 7pt;
        letter-spacing: 0.5mm;
        color: #6b6880;
    }

    .cert .value {
        font-weight: bold;
        font-size: 10pt;
        color: #1a1530;
        margin-bottom: 3mm;
    }

    .cert .value.last {
        margin-bottom: 0;
    }

    .cert .seal {
        height: 27mm;
    }

    .cert .qr {
        width: 23mm;
        height: 23mm;
    }

    .cert .qr-box {
        width: 28mm;
        margin-left: auto;
        text-align: center;
    }

    .cert .qr-text {
        margin-top: 1.5mm;
        font-size: 8pt;
        color: #6b6880;
        white-space: nowrap;
    }
</style>