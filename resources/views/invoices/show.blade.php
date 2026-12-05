<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Invoice {{ $invoice->invoice_no }} · {{ $issuer['name'] }}</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    @include('invoices._styles')
    <style>
        * {
            box-sizing: border-box;
        }

        /* view only: no selecting, dragging or long-press menus */
        html,
        body {
            -webkit-user-select: none;
            user-select: none;
            -webkit-touch-callout: none;
            cursor: default;
        }

        img {
            pointer-events: none;
            -webkit-user-drag: none;
        }

        body {
            margin: 0;
            background: #f3f4f6;
            font-family: Helvetica, Arial, sans-serif;
            color: #111827;
        }

        .wrap {
            max-width: 210mm;
            margin: 0 auto;
            padding: 24px 12px 48px;
        }

        .sheet {
            position: relative;
            background: #fff;
            padding: 16mm 15mm;
            box-shadow: 0 1px 3px rgba(0, 0, 0, .08);
        }

        .download {
            position: absolute;
            top: 12px;
            right: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            width: 34px;
            height: 34px;
            border: 1px solid #d1d5db;
            border-radius: 50%;
            color: #111827;
            background: #fff;
            cursor: pointer;
        }

        .download:hover {
            border-color: #111827;
        }

        .download svg {
            width: 16px;
            height: 16px;
        }

        @media (max-width: 640px) {
            .sheet {
                padding: 48px 16px 20px;
            }

            .invoice {
                font-size: 11px;
            }

            .invoice .issuer-name {
                font-size: 15px;
            }

            .invoice .title {
                font-size: 20px;
                letter-spacing: 2px;
            }

            .invoice .meta td {
                padding-left: 10px;
            }

            /* footer: QR + text on one line, seal + signature on the next */
            .invoice .footer,
            .invoice .footer tbody,
            .invoice .footer tr {
                display: block;
            }

            .invoice .footer td {
                display: inline-block;
                vertical-align: bottom;
                margin-bottom: 16px;
            }

            .invoice .footer .qr-text {
                width: calc(100% - 100px);
            }
        }

        @media print {
            body {
                display: none;
            }
        }

        /* the PDF is the printable copy */
    </style>
</head>

<body>
    <div class="wrap">
        <div class="sheet invoice">
            <a href="{{ $invoice->downloadUrl() }}" class="download" title="Download" aria-label="Download">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                    stroke-linejoin="round">
                    <path d="M12 3v12" />
                    <path d="m7 10 5 5 5-5" />
                    <path d="M5 21h14" />
                </svg>
            </a>
            @include('invoices._document')
        </div>
    </div>

    <script>
        // View only. This only discourages casual copying and editing: the real invoice always
        // stays on our server, so a page changed in someone's own browser changes nothing.
        (function () {
            var stop = function (e) { e.preventDefault(); return false; };
            ['contextmenu', 'selectstart', 'dragstart', 'copy', 'cut'].forEach(function (type) {
                document.addEventListener(type, stop);
            });
            document.addEventListener('keydown', function (e) {
                var key = (e.key || '').toLowerCase();
                var mod = e.ctrlKey || e.metaKey;
                if (
                    key === 'f12' ||
                    (mod && e.shiftKey && ['i', 'j', 'c', 'k'].indexOf(key) !== -1) ||   // developer tools
                    (e.metaKey && e.altKey && ['i', 'j', 'c', 'u'].indexOf(key) !== -1) || // developer tools (Mac)
                    (mod && ['u', 's', 'p', 'a', 'c'].indexOf(key) !== -1)               // view source, save, print, select all, copy
                ) {
                    return stop(e);
                }
            });
        })();
    </script>
</body>

</html>