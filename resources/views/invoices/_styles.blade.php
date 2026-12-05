{{-- Invoice styles, shared by the web page and the PDF. Black and greys only. --}}
<style>
    .invoice {
        font-family: Helvetica, Arial, sans-serif;
        font-size: 12px;
        line-height: 1.45;
        color: #111827;
    }

    .invoice table {
        border-collapse: collapse;
    }

    .invoice td,
    .invoice th {
        padding: 0;
        vertical-align: top;
    }

    .invoice .w-full {
        width: 100%;
    }

    .invoice .half {
        width: 50%;
    }

    .invoice .top {
        vertical-align: top;
    }

    .invoice .bottom {
        vertical-align: bottom;
    }

    .invoice .right {
        text-align: right;
    }

    .invoice .strong {
        font-weight: bold;
    }

    .invoice .muted {
        color: #6b7280;
    }

    .invoice .small {
        font-size: 10.5px;
    }

    .invoice .logo {
        height: 46px;
        width: 174px;
        display: block;
    }

    /* creative-s.svg is 2000 x 529 */
    .invoice .issuer-name {
        font-size: 18px;
        font-weight: bold;
    }

    .invoice .issuer {
        margin-top: 8px;
    }

    .invoice .title {
        font-size: 26px;
        font-weight: bold;
        letter-spacing: 3px;
    }

    .invoice .meta {
        margin: 8px 0 0 auto;
    }

    .invoice .meta td {
        padding: 1px 0 1px 18px;
        text-align: right;
        white-space: nowrap;
    }

    .invoice .rule {
        border-top: 1px solid #111827;
        margin: 20px 0;
    }

    .invoice .label {
        font-size: 9.5px;
        font-weight: bold;
        letter-spacing: 1.2px;
        text-transform: uppercase;
        color: #6b7280;
        margin-bottom: 5px;
    }

    .invoice .amount {
        font-size: 20px;
        font-weight: bold;
    }

    .invoice .stamp {
        display: inline-block;
        margin-top: 6px;
        padding: 2px 10px;
        border: 1.5px solid #111827;
        font-size: 10px;
        font-weight: bold;
        letter-spacing: 2px;
    }

    .invoice .items {
        margin: 26px 0 22px;
    }

    .invoice .items th {
        font-size: 9.5px;
        letter-spacing: 1.2px;
        text-transform: uppercase;
        color: #6b7280;
        text-align: left;
        padding: 0 0 7px;
        border-bottom: 1px solid #111827;
    }

    .invoice .items th.right {
        text-align: right;
    }

    .invoice .items td {
        padding: 10px 0;
        border-bottom: 1px solid #e5e7eb;
    }

    .invoice .items .num {
        width: 26px;
    }

    .invoice .details td {
        padding: 2px 14px 2px 0;
    }

    .invoice .totals {
        width: 100%;
    }

    .invoice .totals td {
        padding: 5px 0;
    }

    .invoice .totals .grand td {
        font-size: 14px;
        font-weight: bold;
        padding: 7px 0;
        border-top: 1px solid #111827;
        border-bottom: 1px solid #111827;
    }

    .invoice .footer {
        margin-top: 40px;
    }

    .invoice .qr-cell {
        width: 92px;
    }

    .invoice .qr {
        width: 80px;
        height: 80px;
    }

    /* the seal, with a clear gap before the signature. border-radius rounds it into a clean
       circle: the ring in seal.png touches the edges of the image, which would show as flat sides */
    .invoice .seal-cell {
        width: 112px;
        text-align: right;
        padding-right: 28px;
    }

    .invoice .seal {
        width: 84px;
        height: 84px;
        border-radius: 50%;
        display: block;
        margin-left: auto;
    }

    .invoice .sign-cell {
        width: 170px;
    }

    .invoice .sign-image {
        height: 52px;
        text-align: center;
    }

    .invoice .signature {
        height: 50px;
        max-width: 170px;
    }

    .invoice .sign-line {
        border-top: 1px solid #111827;
        padding-top: 5px;
        font-size: 10.5px;
        color: #6b7280;
        text-align: center;
    }

    .invoice .note {
        margin-top: 28px;
        padding-top: 10px;
        border-top: 1px solid #e5e7eb;
        text-align: center;
        font-size: 9.5px;
        color: #6b7280;
    }
</style>