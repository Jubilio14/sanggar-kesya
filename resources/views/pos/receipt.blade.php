<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <script src="{{ asset('js/session-history-guard.js') }}?v=1"></script>
    <meta name="kesya-session-context" content="{{ session(\App\Support\SessionLifecycle::KEY.'.context', '') }}">
    <meta name="kesya-session-status" content="{{ route('session.status', [], false) }}">
    <script src="{{ asset('js/session-lifecycle.js') }}?v=1" defer></script>
    <title>Nota {{ $receipt_number }}</title>
    <link rel="stylesheet" href="{{ asset('css/receipt.css') }}?v=2">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #f7f4f0; color: #111; font-family: system-ui, sans-serif; }
        .controls { padding: 12px; display: flex; justify-content: center; flex-wrap: wrap; align-items: center; gap: 10px; }
        .controls a, button { padding: 8px 12px; border: 1px solid #d7cbc8; background: white; border-radius: 8px; cursor: pointer; color: #111; text-decoration: none; }
        .receipt { width: {{ $width }}mm; max-width: 100%; background: white; padding: 3mm; margin: 12px auto; }

        button:disabled { opacity: .5; cursor: not-allowed; }
        .printer-info { text-align: center; padding: 0 12px; font-size: 13px; overflow-wrap: anywhere; }
        #system-print { background: #784356; border-color: #784356; color: white; }
        @page { margin: 0; }
        @media print { body { background: white; } .controls, .printer-info { display: none; } .receipt { margin: 0 auto; max-width: 100%; } }
    </style>
</head>
<body>
    <nav class="controls" aria-label="Cetak nota">
        <a href="{{ route('pos.rentals.receipt', ['rental' => $reference, 'width' => 58]) }}">58 mm</a>
        <a href="{{ route('pos.rentals.receipt', ['rental' => $reference, 'width' => 80]) }}">80 mm</a>
        <button id="system-print" type="button">Cetak / Simpan PDF</button>
        <button id="ble-connect" type="button" disabled>Hubungkan BLE</button>
        <button id="ble-print" type="button" disabled>Cetak BLE</button>
        <button id="ble-disconnect" type="button" disabled>Putuskan koneksi</button>
        <a href="{{ route('pos.printer.show') }}">Pengaturan printer</a>
        <a href="{{ route('pos.rentals.create') }}">Sewa baru</a>
        <a href="{{ route('pos.rentals.show', ['rental' => $reference]) }}">Detail transaksi</a>
    </nav>
    <div class="printer-info"><p id="ble-support"></p><p id="printer-status" role="status" aria-live="polite">Printer belum terhubung.</p><p id="paper-label"></p><p>Cetak sistem / PDF menampilkan logo dan format visual. Mode BLE ESC/POS hanya mencetak teks, tanpa logo atau format visual.</p></div>
    <main class="receipt kesya-receipt" id="print-paper" data-reference="{{ $reference }}" data-width="{{ $width }}" data-alignment="{{ $visual ? 'left' : $alignment }}" style="font-size: {{ $fontSize }}px">
        @if ($cancelled)<p class="receipt-cancelled" data-print-text>TRANSAKSI DIBATALKAN — BUKAN TAGIHAN</p>@endif
        @if ($visual)
            <header class="receipt-brand">
                <img class="receipt-logo" src="{{ asset('images/kesya-logo.png') }}" alt="">
                <h2 class="receipt-name">{{ $template['store_name'] }}</h2>
                @if ($template['store_address'])<p class="receipt-contact">{{ $template['store_address'] }}</p>@endif
                @if ($template['store_phone'])<p class="receipt-contact">{{ $template['store_phone'] }}</p>@endif
                <p class="receipt-title">NOTA PENYEWAAN</p>
            </header>
            <section class="receipt-section receipt-details" aria-label="Informasi penyewaan">
                @foreach ($visual['details'] as $row)
                    <div class="receipt-pair"><span>{{ $row['label'] }}</span><span>{{ $row['value'] }}</span></div>
                @endforeach
            </section>
            <section class="receipt-section" aria-label="Barang disewa">
                @foreach ($visual['items'] as $index => $item)
                    <div class="receipt-item">
                        <p class="receipt-item-name">{{ $index + 1 }}. {{ $item['name'] }}</p>
                        @if ($item['notes'])<p class="receipt-note">Catatan: {{ $item['notes'] }}</p>@endif
                        <div class="receipt-pair"><span>{{ $item['calculation'] }}</span><span>{{ $item['amount'] }}</span></div>
                    </div>
                @endforeach
            </section>
            <section class="receipt-section" aria-label="Ringkasan pembayaran">
                @foreach ($visual['summary'] as $row)
                    <div @class(['receipt-pair', 'receipt-total' => $row['emphasis'] ?? false])><span>{{ $row['label'] }}</span><span>{{ $row['value'] }}</span></div>
                @endforeach
            </section>
            @if ($template['footer'])<p class="receipt-footer">{{ $template['footer'] }}</p>@endif
            <pre hidden data-print-text>{{ $text }}</pre>
        @else
            <pre class="receipt-legacy" style="text-align: {{ $alignment }}" data-print-text>{{ $text }}</pre>
        @endif
    </main>
    @vite('resources/js/printer-page.js')
</body>
</html>
