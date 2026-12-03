<?php

namespace App\Http\Controllers;

use App\Concerns\ScopesByUser;
use App\Models\Pago;
use App\Models\Prestamo;
use App\Services\PagoService;
use App\Services\ReciboService;
use Illuminate\Http\Request;

class PagoController extends Controller
{
    use ScopesByUser;

    public function store(Request $request, Prestamo $prestamo, PagoService $service)
    {
        $this->autorizar($prestamo);

        $data = $request->validate([
            'valor' => 'required|numeric|min:0.01',
            'fecha' => 'nullable|date',
            'nota' => 'nullable|string|max:255',
        ]);

        $pago = $service->aplicar(
            $prestamo,
            (float) $data['valor'],
            $data['fecha'] ?? today()->toDateString(),
            $request->user()->id,
            $data['nota'] ?? null,
        );

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'pago_id' => $pago->id, 'recibo_url' => route('pagos.recibo', $pago)]);
        }

        return redirect()->route('pagos.recibo', $pago)->with('ok', 'Pago registrado.');
    }

    /** Recibo del pago: imprimir (Bluetooth o normal) y enviar por WhatsApp. */
    public function recibo(Request $request, Pago $pago, ReciboService $recibos)
    {
        $this->autorizar($pago->prestamo);

        $d = $recibos->datos($pago);

        return view('recibos.show', [
            'pago' => $pago,
            'd' => $d,
            'whatsapp' => $recibos->textoWhatsapp($d),
            'lineas' => $recibos->lineasTermica($d),
            'lineasImagen' => $recibos->lineas($d),
            'volver' => $this->volverSeguro($request->query('volver')) ?? route('prestamos.show', $pago->prestamo_id),
        ]);
    }

    /** Solo se vuelve a páginas de esta misma app (evita redirigir a sitios externos). */
    private function volverSeguro(?string $url): ?string
    {
        $base = rtrim(url('/'), '/');

        return $url && ($url === $base || str_starts_with($url, $base.'/')) ? $url : null;
    }

    public function destroy(Request $request, Pago $pago, PagoService $service)
    {
        $motivo = $request->validate(['motivo' => 'required|string|min:5|max:255'])['motivo'];

        $this->autorizar($pago);
        abort_if($pago->renovacion, 422, 'Este pago viene de una renovación y no se puede deshacer.');

        $service->deshacer($pago, $motivo);

        return back()->with('ok', 'Pago deshecho; las cuotas se recalcularon.');
    }
}
