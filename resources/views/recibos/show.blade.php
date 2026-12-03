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

    <div class="card card-soft ticket mb-3"><div class="card-body">
        <div class="text-center fw-bold">{{ $d['empresa'] }}</div>
        @if ($d['encabezado'])<div class="text-center small">{{ $d['encabezado'] }}</div>@endif
        <div class="text-center fw-bold mt-1">RECIBO DE PAGO</div>
        <div class="text-center">N.º {{ $d['numero'] }}</div>
        <div class="sep"></div>
        <div class="fila"><span>Fecha:</span><span>{{ $d['fecha'] }} {{ $d['hora'] }}</span></div>
        <div>Cliente: {{ $d['cliente'] }}</div>
        @if ($d['documento'])<div class="fila"><span>Documento:</span><span>{{ $d['documento'] }}</span></div>@endif
        <div class="fila"><span>Préstamo:</span><span>#{{ $d['prestamo'] }}</span></div>
        <div class="fila"><span>Cuota:</span><span>{{ \App\Services\ReciboService::dinero($d['valor_cuota']) }}</span></div>
        <div class="sep"></div>
        <div class="text-center">VALOR PAGADO</div>
        <div class="text-center grande">{{ \App\Services\ReciboService::dinero($d['valor']) }}</div>
        @if ($d['renovacion'])<div class="text-center small">(Renovación, sin efectivo)</div>@endif
        <div class="sep"></div>
        <div class="fila"><span>Cuotas pagadas:</span><span>{{ $d['cuotas_pagadas'] }} de {{ $d['num_cuotas'] }}</span></div>
        <div class="fila"><span>Saldo pendiente:</span><strong>{{ \App\Services\ReciboService::dinero($d['saldo']) }}</strong></div>
        @if ($d['nota'])<div>Nota: {{ $d['nota'] }}</div>@endif
        <div class="fila"><span>Cobrador:</span><span>{{ $d['cobrador'] }}</span></div>
        <div class="sep"></div>
        <div class="text-center">{{ $d['pie'] ?: 'Gracias por su pago' }}</div>
    </div></div>

    <div class="no-print" style="max-width: 340px; margin: 0 auto;">
        <div class="d-grid gap-2">
            {{-- Con número: abre el chat del cliente. Sin número: abre WhatsApp para buscar el contacto. --}}
            <a class="btn btn-success btn-lg fw-bold" target="_blank" id="btnWhatsapp"
               data-sin-numero="{{ $d['telefono'] ? '0' : '1' }}"
               href="https://wa.me/{{ $d['telefono'] }}?text={{ rawurlencode($whatsapp) }}">
                <i class="bi bi-whatsapp"></i> Enviar por WhatsApp</a>
            @unless ($d['telefono'])
                <div class="small text-secondary text-center">El cliente no tiene celular registrado: elige el contacto en WhatsApp.</div>
            @endunless
            <button type="button" class="btn btn-primary btn-lg fw-bold d-none" id="btnBluetooth">
                <i class="bi bi-bluetooth"></i> Imprimir por Bluetooth</button>
            <a class="btn btn-outline-primary btn-lg d-none" id="btnRawbt" href="#">
                <i class="bi bi-printer"></i> Imprimir con RawBT</a>
            <button type="button" class="btn btn-outline-secondary" onclick="window.print()">
                <i class="bi bi-file-earmark-pdf"></i> Imprimir / guardar PDF</button>
            <button type="button" class="btn btn-outline-secondary d-none" id="btnCompartir">
                <i class="bi bi-share"></i> Compartir</button>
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
        const btn = document.getElementById('btnBluetooth');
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
                error('No se pudo imprimir: ' + e.message + '. Si tu impresora es Bluetooth clásico usa «Imprimir con RawBT».');
            }
        } finally {
            btn.disabled = false;
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        const android = /android/i.test(navigator.userAgent);
        const movil = android || /iphone|ipad|ipod/i.test(navigator.userAgent);
        const wa = document.getElementById('btnWhatsapp');
        if (movil && wa.dataset.sinNumero === '1') { // abrir la app directo en «Enviar a…» para buscar el contacto
            wa.href = 'whatsapp://send?text=' + encodeURIComponent(TEXTO);
            wa.removeAttribute('target');
        }
        if (navigator.bluetooth) {
            const b = document.getElementById('btnBluetooth');
            b.classList.remove('d-none');
            b.addEventListener('click', imprimirBluetooth);
        }
        if (android) { // RawBT imprime en impresoras Bluetooth clásicas (las que Chrome no ve)
            const bytes = escpos();
            let bin = '';
            bytes.forEach((x) => bin += String.fromCharCode(x));
            const r = document.getElementById('btnRawbt');
            r.href = 'intent:base64,' + btoa(bin) + '#Intent;scheme=rawbt;package=ru.a402d.rawbtprinter;end;';
            r.classList.remove('d-none');
        }
        if (!navigator.bluetooth) {
            document.getElementById('impAyuda').textContent = android
                ? 'Para imprimir instala la app RawBT y empareja la impresora una vez.'
                : (/iphone|ipad|ipod/i.test(navigator.userAgent)
                    ? 'En iPhone, para imprimir abre la app en el navegador Bluefy (gratis) con una impresora Bluetooth BLE; o envía el recibo por WhatsApp.'
                    : 'Este navegador no imprime por Bluetooth directo. Usa Chrome o envía el recibo por WhatsApp.');
        }
        if (navigator.share) {
            const c = document.getElementById('btnCompartir');
            c.classList.remove('d-none');
            c.addEventListener('click', () => navigator.share({ title: 'Recibo de pago', text: TEXTO }).catch(() => {}));
        }
    });
})();
</script>
@endpush
