<?php

return [
    // false (por defecto): sin control de base/caja. true: activa bases, caja y validación al prestar.
    'usar_base' => env('COBROS_USAR_BASE', false),

    // Solo aplica si usar_base=true. true: rechaza préstamos que superen la caja del cobrador. false: solo advierte.
    'bloquear_sin_base' => env('COBROS_BLOQUEAR_SIN_BASE', true),

    // Indicativo del país para los enlaces de WhatsApp cuando el teléfono se guardó sin él
    'indicativo' => env('COBROS_INDICATIVO', '57'),

    // Datos que salen en el recibo de pago (impreso y por WhatsApp)
    'recibo' => [
        'nombre' => env('COBROS_RECIBO_NOMBRE'),          // por defecto APP_NAME
        'encabezado' => env('COBROS_RECIBO_ENCABEZADO'), // ej. teléfono o NIT
        'pie' => env('COBROS_RECIBO_PIE', 'Gracias por su pago'),
    ],
];
