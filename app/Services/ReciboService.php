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

        // Cuota(s) que cubrió ESTE pago, según lo acumulado antes y después (sirve también para reimprimir recibos viejos)
        $acumulado = (float) $prestamo->pagos()->where('id', '<=', $pago->id)->sum('valor');
        $antes = $acumulado - (float) $pago->valor;
        $total = (float) $prestamo->cuotas->sum('valor');
        [$desde, $hasta, $hastaCompleta] = [null, null, false];
        $fin = 0.0;
        foreach ($prestamo->cuotas as $cuota) {
            $inicio = $fin;
            $fin += (float) $cuota->valor;
            if ($fin <= $antes + 0.001) {
                continue; // ya estaba pagada antes de este pago
            }
            if ($inicio >= $acumulado - 0.001) {
                break;    // este pago no alcanzó a llegar aquí
            }
            $desde ??= $cuota->numero;
            $hasta = $cuota->numero;
            $hastaCompleta = $acumulado + 0.001 >= $fin;
        }

        return [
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
            'cuota_texto' => self::textoCuota($desde, $hasta, $hastaCompleta, (int) $prestamo->num_cuotas),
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
        $l = [
            '*RECIBO DE PAGO*',
            "Fecha: {$d['fecha']} {$d['hora']}",
            "Cliente: {$d['cliente']}",
        ];
        if ($d['documento']) {
            $l[] = "Documento: {$d['documento']}";
        }
        $l[] = '';
        $l[] = $d['cuota_texto'];
        $l[] = '*Valor pagado: '.self::dinero($d['valor']).'*';
        if ($d['renovacion']) {
            $l[] = '(Renovación, sin efectivo)';
        }
        $l[] = 'Cobrador: '.$d['cobrador'];

        return implode("\n", $l);
    }

    /** «Cuota 3 de 20», «Cuotas 2 a 4 de 20» o «Abono a la cuota 3 de 20». */
    public static function textoCuota(?int $desde, ?int $hasta, bool $completa, int $de): string
    {
        if ($desde === null) {
            return "Pago de {$de} cuotas";
        }
        if ($desde === $hasta) {
            return ($completa ? 'Cuota' : 'Abono a la cuota')." {$desde} de {$de}";
        }

        return "Cuotas {$desde} a {$hasta} de {$de}".($completa ? '' : " ({$hasta} parcial)");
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

        $l = [
            ['t' => 'RECIBO DE PAGO', 'a' => 'c', 'b' => true],
            $sep,
            ['t' => "Fecha: {$d['fecha']} {$d['hora']}"],
            ['t' => 'Cliente: '.$d['cliente']],
        ];
        if ($d['documento']) {
            $l[] = ['t' => 'Documento: '.$d['documento']];
        }
        $l[] = $sep;
        $l[] = ['t' => $d['cuota_texto'], 'a' => 'c', 'b' => true];
        $l[] = ['t' => 'VALOR PAGADO', 'a' => 'c'];
        $l[] = ['t' => self::dinero($d['valor']), 'a' => 'c', 'b' => true, 'g' => true];
        if ($d['renovacion']) {
            $l[] = ['t' => '(Renovación, sin efectivo)', 'a' => 'c'];
        }
        $l[] = ['t' => 'Cobrador: '.$d['cobrador'], 'a' => 'c'];
        $l[] = $sep;

        return array_map(fn ($x) => $x + ['a' => 'l', 'b' => false, 'g' => false], $l);
    }

    public static function dinero(float|int|string $v): string
    {
        return '$'.number_format((float) $v, 0, '', '');
    }
}
