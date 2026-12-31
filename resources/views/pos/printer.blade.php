<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <script src="{{ asset('js/session-history-guard.js') }}?v=1"></script>
    <meta name="kesya-session-context" content="{{ session(\App\Support\SessionLifecycle::KEY.'.context', '') }}">
    <meta name="kesya-session-status" content="{{ route('session.status', [], false) }}">
    <script src="{{ asset('js/session-lifecycle.js') }}?v=1" defer></script>
    <title>Pengaturan Printer</title>
    <style>
        * { box-sizing: border-box; } body { margin: 0; padding: 16px; font: 15px/1.5 system-ui,sans-serif; color: #30292d; background: #f7f4f0; }
        main { max-width: 720px; margin: auto; } section, form { background: white; border: 1px solid #e2d9d5; border-radius: 12px; padding: 16px; margin: 12px 0; }
        label { display:block; margin: 12px 0 4px; font-weight: 500; } input:not([type=checkbox]), select { width: 100%; padding: 9px; border: 1px solid #d7cbc8; border-radius: 8px; font: inherit; }
        button,a.action { display: inline-block; padding: 8px 12px; border: 1px solid #d7cbc8; border-radius: 8px; background:white; color:#30292d; text-decoration:none; cursor:pointer; font:inherit; }
        button:disabled { opacity:.5; cursor:not-allowed; } .actions { display:flex; flex-wrap:wrap; gap:8px; margin-top:14px; } .required { color:#b91c1c; } .muted { color:#555; font-size:13px; }
        #print-paper { background:white; width:{{ $width }}mm; max-width:100%; padding:3mm; margin:12px auto; } pre { white-space:pre-wrap; overflow-wrap:anywhere; font:11px/1.35 monospace; margin:0; }
        h1 { font-size: 27px; letter-spacing: -.035em; } h2 { font-size: 18px; } #printer-save, #system-print { background: #784356; color: white; border-color: #784356; } button:not(:disabled):hover, a.action:hover { box-shadow: 0 0 0 2px #e8d5dc; } input[type=checkbox] { accent-color: #784356; }
        @page { margin:0; } @media print { body { margin:0; padding:0; background:white; } .no-print { display:none!important; } #print-paper { margin:0 auto; } }
    </style>
</head>
<body><main>
    <div class="no-print"><a class="action" href="{{ route('pos.dashboard') }}">Kembali ke kasir</a><h1>Pengaturan Printer</h1><p>Preferensi disimpan pada browser/perangkat ini, bukan pada akun atau database. Template nota tetap mengikuti pengaturan Superadmin.</p>
    <form id="printer-form">
        <label for="method">Metode pencetakan <span class="required">*</span></label><select id="method" name="method"><option value="browser">Printer sistem / Browser (USB, printer terpasang, PDF)</option><option value="ble">Bluetooth BLE ESC/POS (kompatibel)</option></select>
        <label for="width">Lebar kertas <span class="required">*</span></label><select id="width" name="width"><option value="template">Ikuti template nota</option><option value="58">58 mm</option><option value="80">80 mm</option></select>
        <label><input type="checkbox" name="autoOpen"> Cetak nota otomatis setelah transaksi berhasil</label>
        <p class="muted">Printer sistem akan membuka dialog cetak tanpa pindah halaman. BLE dapat mengirim langsung setelah terhubung di halaman kasir; sambungkan melalui tombol Cetak nota pertama kali.</p>
        <div id="ble-fields" hidden><p class="muted">Gunakan UUID 128-bit service dan writable characteristic dari dokumentasi printer BLE ESC/POS. Printer Bluetooth Classic/SPP tidak didukung mode ini.</p>
        <label for="service">Service UUID <span class="required">*</span></label><input id="service" name="service" maxlength="36" autocomplete="off" spellcheck="false">
        <label for="characteristic">Characteristic UUID <span class="required">*</span></label><input id="characteristic" name="characteristic" maxlength="36" autocomplete="off" spellcheck="false"></div>
        <div class="actions"><button id="printer-save" type="submit">Simpan preferensi</button><button id="printer-reset" type="button">Reset</button></div>
    </form>
    <section><h2>Test print</h2><p id="ble-support" class="muted"></p><p id="printer-status" role="status" aria-live="polite">Printer belum terhubung.</p><p id="paper-label" class="muted"></p>
        <div class="actions"><button id="system-print" type="button">Test print sistem / PDF</button><button id="ble-connect" type="button" disabled>Hubungkan BLE</button><button id="ble-print" type="button" disabled>Test print BLE</button><button id="ble-disconnect" type="button" disabled>Putuskan koneksi</button></div>
        <p class="muted">Untuk USB atau Bluetooth yang sudah tersedia pada sistem operasi, pilih printer di dialog cetak. Mode BLE teks tidak mengikuti ukuran font CSS; periksa ukuran kertas dan hasil fisik printer.</p></section></div>
    <div id="print-paper" data-width="{{ $width }}" data-alignment="left"><pre data-print-text>SANGGAR KESYA
TEST PRINT
--------------------
Kebaya x 2
Rp50.000/hari
Total: Rp100.000
--------------------
BUKAN TRANSAKSI</pre></div>
</main>@vite('resources/js/printer-page.js')</body></html>
