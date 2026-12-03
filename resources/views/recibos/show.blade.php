@extends('layouts.app')
@section('title', 'Recibo N.º '.$d['numero'])
@section('subtitle', $d['cliente'])
@section('content')
    <style>
        .ticket { max-width: 340px; margin: 0 auto; font-family: ui-monospace, Menlo, Consolas, monospace; font-size: .9rem; }
        .ticket .sep { border-top: 1px dashed #999; margin: .5rem 0; }
        .ticket .fila { display: flex; justify-content: space-between; gap: .5rem; }
        .ticket .grande { font-size: 1.6rem; font-weight: 700; }
        @media print {
            @page { size: 58mm auto; margin: 2mm; }
            body { background: #fff !important; }
            .app-header, .bottom-nav, nav, .alert, .no-print { display: none !important; }
            .app-main { padding: 0 !important; margin: 0 !important; max-width: none !important; }
            .ticket { max-width: none; box-shadow: none !important; border: 0 !important; font-size: 10pt; color: #000; }
            .ticket .card-body { padding: 0 !important; }
        }
    </style>

    <div class="card card-soft ticket mb-3"><div class="card-body text-center">
        <div class="fw-bold">RECIBO DE PAGO</div>
        <div class="sep"></div>
        <div class="text-start">
            <div>Fecha: {{ $d['fecha'] }} {{ $d['hora'] }}</div>
            <div>Cliente: {{ $d['cliente'] }}</div>
            @if ($d['documento'])<div>Documento: {{ $d['documento'] }}</div>@endif
        </div>
        <div class="sep"></div>
        <div class="fw-bold">{{ $d['cuota_texto'] }}</div>
        <div class="mt-2">VALOR PAGADO</div>
        <div class="grande">{{ \App\Services\ReciboService::dinero($d['valor']) }}</div>
        @if ($d['renovacion'])<div class="small">(Renovación, sin efectivo)</div>@endif
        <div>Cobrador: {{ $d['cobrador'] }}</div>
        <div class="sep"></div>
    </div></div>

    <div class="no-print" style="max-width: 340px; margin: 0 auto;">
        <div class="d-grid gap-2">
            {{-- Envía la FOTO del recibo (menú Compartir → WhatsApp → contacto). Si el celular no puede compartir
                 archivos, el enlace queda como respaldo y abre WhatsApp con el recibo en texto. --}}
            <a class="btn btn-success btn-lg fw-bold" target="_blank" id="btnWhatsapp"
               data-sin-numero="{{ $d['telefono'] ? '0' : '1' }}"
               href="https://wa.me/{{ $d['telefono'] }}?text={{ rawurlencode($whatsapp) }}">
                <i class="bi bi-whatsapp"></i> Enviar por WhatsApp</a>
            <div class="small text-secondary text-center" id="ayudaWhatsapp">
                @if ($d['telefono'])Se abre WhatsApp con el recibo.@else El cliente no tiene celular registrado: elige el contacto en WhatsApp.@endif
            </div>

            {{-- Imprime el recibito: Bluetooth directo, RawBT (Android) o la impresión del navegador. --}}
            <button type="button" class="btn btn-primary btn-lg fw-bold mt-2" id="btnImprimir">
                <i class="bi bi-printer"></i> Imprimir recibo</button>
            <div class="d-flex justify-content-center gap-3 small">
                <a class="link-secondary d-none" id="btnRawbt" href="#">Imprimir con RawBT</a>
                <a class="link-secondary" href="#" onclick="window.print(); return false;">Imprimir o guardar PDF</a>
            </div>
            <a class="btn btn-link" href="{{ $volver }}"><i class="bi bi-arrow-left"></i> Volver</a>
        </div>
        <div class="small text-danger text-center mt-2" id="impError"></div>
        <div class="small text-secondary text-center mt-2" id="impAyuda"></div>
    </div>
@endsection

@push('scripts')
<script>
(() => {
    const LINEAS = @json($lineas);
    const LINEAS_IMG = @json($lineasImagen);
    const NUMERO = @json($d['numero']); // solo para el nombre del archivo
    const TEXTO = @json($whatsapp);
    const ANCHO = {{ \App\Services\ReciboService::ANCHO }};
    // Servicios BLE de las impresoras térmicas chinas más comunes (PT-210, MTP-II, Goojprt, Xprinter, etc.)
    const SERVICIOS = [
        '000018f0-0000-1000-8000-00805f9b34fb', 'e7810a71-73ae-499d-8c15-faa9aef0c3f2',
        '49535343-fe7d-4ae5-8fa9-9fafd205e455', '0000ff00-0000-1000-8000-00805f9b34fb',
        '0000fee7-0000-1000-8000-00805f9b34fb', '0000ae30-0000-1000-8000-00805f9b34fb',
    ];

    /** Recibo en bytes ESC/POS. */
    function escpos() {
        const b = [0x1B, 0x40]; // inicializar
        const txt = (s) => { for (const ch of s) { const c = ch.charCodeAt(0); b.push(c < 128 ? c : 0x3F); } };
        for (const l of LINEAS) {
            b.push(0x1B, 0x61, l.a === 'c' ? 1 : 0);   // alinear
            b.push(0x1B, 0x45, l.b ? 1 : 0);           // negrita
            b.push(0x1D, 0x21, l.g ? 0x11 : 0x00);     // doble alto y ancho
            const ancho = l.g ? ANCHO / 2 : ANCHO;
            for (let i = 0; i < Math.max(l.t.length, 1); i += ancho) { txt(l.t.slice(i, i + ancho)); b.push(0x0A); }
        }
        b.push(0x1D, 0x21, 0x00, 0x1B, 0x45, 0x00, 0x1B, 0x61, 0x00);
        b.push(0x1B, 0x64, 0x04, 0x1D, 0x56, 0x01); // avanzar papel y cortar (si tiene cortador)
        return new Uint8Array(b);
    }

    /** Dibuja el recibo en un canvas (igual al de pantalla), para compartirlo como foto o PDF. */
    function lienzoRecibo() {
        const esc = 2, fs = 22, alto = 32, pad = 28, w = 420;
        const filas = [];
        for (const l of LINEAS_IMG) {
            const ancho = l.g ? ANCHO / 2 : ANCHO;
            for (let i = 0; i < Math.max(l.t.length, 1); i += ancho) filas.push({ ...l, t: l.t.slice(i, i + ancho) });
        }
        const h = pad * 2 + filas.reduce((s, f) => s + (f.g ? alto * 1.8 : alto), 0);
        const cv = document.createElement('canvas');
        cv.width = w * esc; cv.height = h * esc;
        const cx = cv.getContext('2d');
        cx.scale(esc, esc);
        cx.fillStyle = '#fff'; cx.fillRect(0, 0, w, h);
        cx.fillStyle = '#111'; cx.textBaseline = 'middle';
        let y = pad;
        for (const f of filas) {
            const altoFila = f.g ? alto * 1.8 : alto;
            const tam = f.g ? fs * 1.9 : fs;
            cx.font = `${f.b || f.g ? 'bold ' : ''}${tam}px ui-monospace, Menlo, Consolas, "DejaVu Sans Mono", monospace`;
            if (/^-+$/.test(f.t)) { // separador punteado
                cx.strokeStyle = '#999'; cx.setLineDash([6, 5]);
                cx.beginPath(); cx.moveTo(pad, y + altoFila / 2); cx.lineTo(w - pad, y + altoFila / 2); cx.stroke();
            } else {
                // Escala la letra para que ANCHO caracteres quepan exacto en el ancho útil (monoespaciada)
                const anchoUtil = w - pad * 2;
                const anchoChar = cx.measureText('M').width;
                const max = (f.g ? ANCHO / 2 : ANCHO) * anchoChar;
                cx.save();
                const k = Math.min(1, anchoUtil / max);
                cx.translate(f.a === 'c' ? w / 2 : pad, y + altoFila / 2);
                cx.scale(k, 1);
                cx.textAlign = f.a === 'c' ? 'center' : 'left';
                cx.fillText(f.a === 'c' ? f.t.trim() : f.t, 0, 0);
                cx.restore();
            }
            y += altoFila;
        }
        return cv;
    }

    const error = (m) => document.getElementById('impError').textContent = m || '';
    let caracteristica = null;

    async function conectar(device) {
        const server = await device.gatt.connect();
        for (const s of await server.getPrimaryServices()) {
            for (const c of await s.getCharacteristics()) {
                if (c.properties.writeWithoutResponse || c.properties.write) return c;
            }
        }
        throw new Error('La impresora no tiene un canal de escritura compatible.');
    }

    async function imprimirBluetooth() {
        error('');
        const btn = document.getElementById('btnImprimir');
        btn.disabled = true;
        try {
            if (!caracteristica) {
                let device = null;
                const guardada = localStorage.getItem('impresoraBt');
                if (guardada && navigator.bluetooth.getDevices) { // reusar la impresora ya autorizada sin volver a elegirla
                    device = (await navigator.bluetooth.getDevices()).find((d) => d.id === guardada) || null;
                }
                device ??= await navigator.bluetooth.requestDevice({ acceptAllDevices: true, optionalServices: SERVICIOS });
                caracteristica = await conectar(device);
                localStorage.setItem('impresoraBt', device.id);
                device.addEventListener('gattserverdisconnected', () => caracteristica = null);
            }
            const data = escpos();
            for (let i = 0; i < data.length; i += 20) { // paquetes pequeños: muchas impresoras no aceptan más de 20 bytes
                const trozo = data.slice(i, i + 20);
                if (caracteristica.properties.writeWithoutResponse) await caracteristica.writeValueWithoutResponse(trozo);
                else await caracteristica.writeValue(trozo);
                await new Promise((r) => setTimeout(r, 15));
            }
        } catch (e) {
            caracteristica = null;
            if (e.name !== 'NotFoundError') { // NotFoundError = el usuario cerró el selector
                error('No se pudo imprimir: ' + e.message + '. Si tu impresora es Bluetooth clásica usa «Imprimir con RawBT» (abajo).');
            }
        } finally {
            btn.disabled = false;
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        const android = /android/i.test(navigator.userAgent);
        const ios = /iphone|ipad|ipod/i.test(navigator.userAgent);
        const ayuda = document.getElementById('impAyuda');

        // --- WhatsApp: foto del recibo ---
        const wa = document.getElementById('btnWhatsapp');
        if ((android || ios) && wa.dataset.sinNumero === '1') { // respaldo en texto: abrir la app para buscar el contacto
            wa.href = 'whatsapp://send?text=' + encodeURIComponent(TEXTO);
            wa.removeAttribute('target');
        }
        const cv = lienzoRecibo();
        window.reciboLienzo = cv; // útil para revisar el recibo desde la consola
        cv.toBlob((blob) => {
            if (!blob) return;
            const foto = new File([blob], `recibo-${NUMERO}.png`, { type: 'image/png' });
            if (!(navigator.canShare && navigator.canShare({ files: [foto] }))) return; // sin Compartir: queda el texto
            document.getElementById('ayudaWhatsapp').textContent = 'Se envía la foto del recibo: elige WhatsApp y el contacto del cliente.';
            wa.addEventListener('click', (e) => {
                e.preventDefault();
                navigator.share({ files: [foto] }).catch((err) => {
                    if (err.name !== 'AbortError') error('No se pudo compartir la foto: ' + err.message);
                });
            });
        }, 'image/png');

        // --- Impresora ---
        let rawbt = null;
        if (android) { // RawBT imprime en impresoras Bluetooth clásicas (las que Chrome no ve)
            let bin = '';
            escpos().forEach((x) => bin += String.fromCharCode(x));
            rawbt = 'intent:base64,' + btoa(bin) + '#Intent;scheme=rawbt;package=ru.a402d.rawbtprinter;end;';
            const r = document.getElementById('btnRawbt');
            r.href = rawbt;
            if (navigator.bluetooth) r.classList.remove('d-none'); // alternativa si la impresora no es BLE
        }
        document.getElementById('btnImprimir').addEventListener('click', () => {
            if (navigator.bluetooth) return imprimirBluetooth();
            if (rawbt) { location.href = rawbt; return; }
            window.print();
        });
        if (!navigator.bluetooth) {
            ayuda.textContent = android
                ? 'Para imprimir instala la app RawBT y empareja la impresora una vez.'
                : (ios
                    ? 'En iPhone, para imprimir en la impresora térmica abre la app en el navegador Bluefy (gratis) con una impresora BLE.'
                    : '');
        }
    });
})();
</script>
@endpush
