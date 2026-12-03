<?php

namespace App\Services;

use App\Models\Pago;
use Illuminate\Support\Str;

/** Arma los datos del recibo de un pago, su texto para WhatsApp y sus líneas para impresora térmica. */
class ReciboService
{
    /** Ancho en caracteres de una impresora térmica de 58 mm con la fuente normal. */
    public const ANCHO = 32;

    public function datos(Pago $pago): array
    {
        $pago->loadMissing('prestamo.cliente', 'prestamo.cuotas', 'user');
        $prestamo = $pago->prestamo;

        // Saldo y cuotas tal como quedaron justo después de ESTE pago (sirve también para reimprimir recibos viejos)
        $acumulado = (float) $prestamo->pagos()->where('id', '<=', $pago->id)->sum('valor');
        $total = (float) $prestamo->cuotas->sum('valor');
        $cubiertas = 0;
        $resto = $acumulado;
        foreach ($prestamo->cuotas as $cuota) {
            if ($resto + 0.001 < (float) $cuota->valor) {
                break;
            }
            $resto -= (float) $cuota->valor;
            $cubiertas++;
        }

        return [
            'empresa' => config('cobros.recibo.nombre') ?: config('app.name'),
            'encabezado' => config('cobros.recibo.encabezado'),
            'pie' => config('cobros.recibo.pie'),
            'numero' => str_pad((string) $pago->id, 6, '0', STR_PAD_LEFT),
            'fecha' => $pago->fecha->format('d/m/Y'),
            'hora' => $pago->created_at?->format('h:i a'),
            'cliente' => $prestamo->cliente->nombre_completo,
            'documento' => $prestamo->cliente->documento,
            'telefono' => $prestamo->cliente->whatsapp,
            'prestamo' => $prestamo->id,
            'total_prestamo' => $total,
            'valor_cuota' => (float) $prestamo->valor_cuota,
            'num_cuotas' => (int) $prestamo->num_cuotas,
            'cuotas_pagadas' => $cubiertas,
            'valor' => (float) $pago->valor,
            'saldo' => max(0, round($total - $acumulado, 2)),
            'nota' => $pago->nota,
            'cobrador' => $pago->user?->name,
            'renovacion' => (bool) $pago->renovacion,
        ];
    }

    /** Texto plano del recibo para WhatsApp (con *negrita*). */
    public function textoWhatsapp(array $d): string
    {
        $l = ["*{$d['empresa']}*", "*RECIBO DE PAGO N.º {$d['numero']}*", ''];
        $l[] = "Fecha: {$d['fecha']} {$d['hora']}";
        $l[] = "Cliente: {$d['cliente']}".($d['documento'] ? " (CC {$d['documento']})" : '');
        $l[] = "Préstamo: #{$d['prestamo']} · {$d['num_cuotas']} cuotas de ".self::dinero($d['valor_cuota']);
        $l[] = '';
        $l[] = '*Valor pagado: '.self::dinero($d['valor']).'*';
        $l[] = "Cuotas pagadas: {$d['cuotas_pagadas']} de {$d['num_cuotas']}";
        $l[] = 'Saldo pendiente: '.self::dinero($d['saldo']);
        if ($d['nota']) {
            $l[] = "Nota: {$d['nota']}";
        }
        $l[] = "Cobrador: {$d['cobrador']}";
        if ($d['pie']) {
            $l[] = '';
            $l[] = $d['pie'];
        }

        return implode("\n", $l);
    }

    /** Líneas para impresora térmica ESC/POS, sin tildes (muchas impresoras baratas no traen la tabla de caracteres). */
    public function lineasTermica(array $d): array
    {
        return array_map(fn ($x) => ['t' => Str::ascii($x['t'])] + $x, $this->lineas($d));
    }

    /**
     * Contenido del recibo línea por línea (para la imagen y la impresora), ajustado a ANCHO caracteres.
     * Cada línea: ['t' => texto, 'a' => 'c'|'l', 'b' => negrita, 'g' => doble tamaño].
     */
    public function lineas(array $d): array
    {
        $sep = ['t' => str_repeat('-', self::ANCHO)];
        $par = fn (string $k, string $v) => ['t' => self::par($k, $v)];

        $l = [['t' => $d['empresa'], 'a' => 'c', 'b' => true]];
        if ($d['encabezado']) {
            $l[] = ['t' => $d['encabezado'], 'a' => 'c'];
        }
        $l[] = ['t' => 'RECIBO DE PAGO', 'a' => 'c', 'b' => true];
        $l[] = ['t' => 'No. '.$d['numero'], 'a' => 'c'];
        $l[] = $sep;
        $l[] = $par('Fecha:', "{$d['fecha']} {$d['hora']}");
        $l[] = ['t' => 'Cliente: '.$d['cliente']];
        if ($d['documento']) {
            $l[] = $par('Documento:', (string) $d['documento']);
        }
        $l[] = $par('Préstamo:', '#'.$d['prestamo']);
        $l[] = $par('Cuota:', self::dinero($d['valor_cuota']));
        $l[] = $sep;
        $l[] = ['t' => 'VALOR PAGADO', 'a' => 'c'];
        $l[] = ['t' => self::dinero($d['valor']), 'a' => 'c', 'b' => true, 'g' => true];
        $l[] = $sep;
        $l[] = $par('Cuotas pagadas:', "{$d['cuotas_pagadas']} de {$d['num_cuotas']}");
        $l[] = $par('Saldo pendiente:', self::dinero($d['saldo']));
        if ($d['nota']) {
            $l[] = ['t' => 'Nota: '.$d['nota']];
        }
        $l[] = $par('Cobrador:', (string) $d['cobrador']);
        $l[] = $sep;
        $l[] = ['t' => $d['pie'] ?: 'Gracias por su pago', 'a' => 'c'];

        return array_map(fn ($x) => $x + ['a' => 'l', 'b' => false, 'g' => false], $l);
    }

    public static function dinero(float|int|string $v): string
    {
        return '$'.number_format((float) $v, 0, '', '');
    }

    /** "Etiqueta        valor" ajustado al ancho de la impresora. */
    private static function par(string $k, string $v): string
    {
        $espacios = self::ANCHO - mb_strlen($k) - mb_strlen($v);

        return $espacios >= 1 ? $k.str_repeat(' ', $espacios).$v : $k.' '.$v;
    }
}
