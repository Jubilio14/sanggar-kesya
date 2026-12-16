<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <script src="{{ asset('js/session-history-guard.js') }}?v=1"></script>
    <meta name="kesya-session-context" content="{{ session(\App\Support\SessionLifecycle::KEY.'.context', '') }}">
    <meta name="kesya-session-status" content="{{ route('session.status', [], false) }}">
    <script src="{{ asset('js/session-lifecycle.js') }}?v=1" defer></script>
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
        button:disabled { opacity: .5; cursor: not-allowed; }
        .printer-info { text-align: center; padding: 0 12px; font-size: 13px; overflow-wrap: anywhere; }
        @page { margin: 0; }
        @media print { body { background: white; } .controls, .printer-info { display: none; } .receipt { margin: 0 auto; max-width: 100%; } }
    </style>
</head>
<body>
    <nav class="controls" aria-label="Cetak nota">
        <a href="{{ route('pos.rentals.receipt', ['rental' => $reference, 'width' => 58]) }}">58 mm</a>
        <a href="{{ route('pos.rentals.receipt', ['rental' => $reference, 'width' => 80]) }}">80 mm</a>
        <button id="system-print" type="button" onclick="window.print()">Cetak / Simpan PDF</button>
        <button id="ble-connect" type="button" disabled>Hubungkan BLE</button>
        <button id="ble-print" type="button" disabled>Cetak BLE</button>
        <button id="ble-disconnect" type="button" disabled>Putuskan koneksi</button>
        <a href="{{ route('pos.printer.show') }}">Pengaturan printer</a>
        <a href="{{ route('pos.rentals.create') }}">Sewa baru</a>
        <a href="{{ route('pos.rentals.show', ['rental' => $reference]) }}">Detail transaksi</a>
    </nav>
    <div class="printer-info"><p id="ble-support"></p><p id="printer-status" role="status" aria-live="polite">Printer belum terhubung.</p><p id="paper-label"></p><p>Mode BLE teks memerlukan printer ESC/POS yang kompatibel; ukuran font CSS tidak diterapkan. Gunakan cetak sistem untuk hasil visual lengkap.</p></div>
    <main class="receipt" id="print-paper" data-width="{{ $width }}" data-alignment="{{ $alignment }}">
        @if ($cancelled)<div class="cancelled" data-print-text>TRANSAKSI DIBATALKAN — BUKAN TAGIHAN</div>@endif
        <pre data-print-text>{{ $text }}</pre>
        <div class="revision" data-print-text>Template v{{ $revision }}</div>
    </main>
    <script type="module" src="{{ asset('js/printer-page.js') }}"></script>
</body>
</html>
