<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Label QR Aset</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: Arial, sans-serif; margin: 0; padding: 16px; background: #f3f4f6; }
        .bar { margin-bottom: 16px; display: flex; gap: 12px; align-items: center; }
        .bar button { padding: 8px 16px; border: 0; border-radius: 6px; background: #1d4ed8; color: #fff; cursor: pointer; }
        .bar span { font-size: 13px; color: #6b7280; }
        /* Ukuran label (permintaan vendor): lebar 4,5 cm x tinggi 6 cm. Tombol "Ubah arah" memutar jadi 6 x 4,5 cm. */
        :root { --w: 4.5cm; --h: 6cm; }
        body.landscape { --w: 6cm; --h: 4.5cm; }
        .grid { display: grid; grid-template-columns: repeat(auto-fill, var(--w)); gap: 8px; }
        .label { width: var(--w); height: var(--h); background: #fff; border: 1px solid #111; border-radius: 4px;
                 display: flex; flex-direction: column; align-items: center; justify-content: space-between; text-align: center;
                 padding: 0.25cm; break-inside: avoid; overflow: hidden; }
        .qr { width: 3.2cm; height: 3.2cm; flex-shrink: 0; }
        .qr img, .qr canvas { width: 3.2cm !important; height: 3.2cm !important; }
        .info { width: 100%; min-width: 0; line-height: 1.2; }
        .code { font-size: 13px; font-weight: bold; }
        .name { font-size: 9px; margin-top: 1px; word-break: break-word; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
        .meta { font-size: 8px; color: #444; margin-top: 1px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .brand { font-size: 7px; color: #666; margin-top: 2px; }
        body.landscape .label { flex-direction: row; gap: 0.2cm; text-align: left; }
        body.landscape .qr, body.landscape .qr img, body.landscape .qr canvas { width: 3cm !important; height: 3cm !important; }
        body.landscape .info { width: auto; flex: 1; }
        body.landscape .meta { white-space: normal; }
        @page { margin: 0.5cm; }
        @media print {
            body { background: #fff; padding: 0; }
            .bar { display: none; }
            .grid { gap: 4px; }
        }
    </style>
</head>
<body>
    <div class="bar">
        <button onclick="window.print()">Cetak</button>
        <button onclick="document.body.classList.toggle('landscape')" style="background:#4b5563">Ubah arah (4,5 × 6 / 6 × 4,5 cm)</button>
        <span>{{ $assets->count() }} label ukuran 4,5 × 6 cm. Pakai kertas stiker atau cetak lalu gunting.</span>
    </div>

    <div class="grid">
        @foreach ($assets as $asset)
            <div class="label">
                <div class="qr" data-url="{{ route('assets.scan', $asset->code) }}"></div>
                <div class="info">
                    <div class="code">{{ $asset->code }}</div>
                    <div class="name">{{ $asset->name }}</div>
                    <div class="meta">{{ $asset->cabang }}@if ($asset->serial_number) · SN {{ $asset->serial_number }}@endif</div>
                    <div class="brand">Scan untuk lapor masalah · Service Management</div>
                </div>
            </div>
        @endforeach
    </div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <script>
        document.querySelectorAll('.qr').forEach(el => {
            new QRCode(el, { text: el.dataset.url, width: 400, height: 400, correctLevel: QRCode.CorrectLevel.M });
        });
    </script>
</body>
</html>
