<?php

/*
|--------------------------------------------------------------------------
| API pública (`/api/publico/...`)
|--------------------------------------------------------------------------
| Sin autenticación: la consume el sitio estático de un consultorio (espaciomoreno.com) para mostrar sus
| profesionales y horarios y reservar turnos. Ver md/API_PUBLICA.md.
*/

return [

    // Orígenes que pueden llamar a la API desde el navegador (CORS). Lista separada por comas.
    'cors_origins' => env('PUBLICO_CORS_ORIGINS', 'https://espaciomoreno.com,https://www.espaciomoreno.com,http://localhost:5173'),

    // Ids de consultorios que se publican. Vacío = ninguno (toda la API responde 404).
    'consultorios' => env('PUBLICO_CONSULTORIOS', ''),

    // Si el turno requiere pago de reserva (módulo 12), devolver el link de Mercado Pago. En false se rechaza
    // con `pago_no_configurado` y el paciente tiene que reservar por la web.
    'permitir_pago_mp' => env('PUBLICO_PERMITIR_PAGO_MP', true),

    // Mandar el mail de confirmación del turno (el mismo de la web).
    'enviar_mail' => env('PUBLICO_ENVIAR_MAIL', true),

    // Consultorios cuyos médicos NO se muestran en turnosonlinebb.com (solo se ofrecen por esta API, en el sitio
    // propio del consultorio): ni médicos ni especialidades. Ids separados por coma. 18 = Espacio Moreno.
    'ocultar_en_web' => env('PUBLICO_OCULTAR_EN_WEB', '18'),

    // Máximo de días que se pueden pedir de una vez en `medicos/{id}/fechas`.
    'max_dias_fechas' => 62,

    // Límites por IP: [cantidad, minutos]. Cada uno con su propio contador (middleware throttle.publico).
    'throttle' => [
        'lectura' => [60, 1],
        'consultar' => [10, 1],
        'turnos_minuto' => [5, 1],
        'turnos_hora' => [20, 60],
    ],
];
