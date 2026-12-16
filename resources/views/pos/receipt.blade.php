<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Nota {{ $reference }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #eee; color: #111; font-family: system-ui, sans-serif; }
        .controls { padding: 12px; display: flex; justify-content: center; flex-wrap: wrap; align-items: center; gap: 10px; }
        .controls a, button { padding: 8px 12px; border: 1px solid #555; background: white; border-radius: 5px; cursor: pointer; color: #111; text-decoration: none; }
        .receipt { width: {{ $width }}mm; max-width: 100%; background: white; padding: 3mm; margin: 12px auto; }
        .receipt pre { font-family: monospace; font-size: {{ $fontSize }}px; line-height: 1.35; white-space: pre-wrap; overflow-wrap: anywhere; margin: 0; text-align: {{ $alignment }}; }
        .cancelled { border: 2px solid; padding: 5px; text-align: center; font-weight: bold; margin-bottom: 8px; }
        .revision { font: 9px monospace; margin-top: 8px; text-align: center; }
        @page { margin: 0; }
        @media print { body { background: white; } .controls { display: none; } .receipt { margin: 0 auto; max-width: 100%; } }
    </style>
</head>
<body>
    <nav class="controls" aria-label="Cetak nota">
        <a href="{{ route('pos.rentals.receipt', ['rental' => $reference, 'width' => 58]) }}">58 mm</a>
        <a href="{{ route('pos.rentals.receipt', ['rental' => $reference, 'width' => 80]) }}">80 mm</a>
        <button type="button" onclick="window.print()">Cetak / Simpan PDF</button>
        <a href="{{ route('pos.rentals.show', ['rental' => $reference]) }}">Detail transaksi</a>
    </nav>
    <main class="receipt">
        @if ($cancelled)<div class="cancelled">TRANSAKSI DIBATALKAN — BUKAN TAGIHAN</div>@endif
        <pre>{{ $text }}</pre>
        <div class="revision">Template v{{ $revision }}</div>
    </main>
</body>
</html>
