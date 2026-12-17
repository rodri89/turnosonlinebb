<?php

namespace App\Http\Controllers\Api\Publico;

use App\Http\Controllers\Controller;
use App\Services\Publico\ReservaPublicaReglas;
use App\Services\Publico\ReservaPublicaService;

/**
 * Base de los controladores de la API pública (`/api/publico/...`), sin autenticación.
 *
 * La consume el sitio estático de un consultorio (espaciomoreno.com). Solo publica los consultorios de
 * `PUBLICO_CONSULTORIOS` (config/publico.php). Todas las respuestas traen `ok`; los errores traen `codigo` y un
 * `mensaje` en español para mostrarle al paciente. Ver md/API_PUBLICA.md.
 */
abstract class PublicoController extends Controller
{
    /** @var ReservaPublicaService */
    protected $servicio;

    public function __construct(ReservaPublicaService $servicio)
    {
        $this->servicio = $servicio;
    }

    protected function ok(array $data = [], $status = 200)
    {
        return response()->json(array_merge(['ok' => true], $data), $status);
    }

    /** Error con `codigo` y su mensaje en español (o el que se pase). */
    protected function error($codigo, $status = 422, array $extra = [], $mensaje = null)
    {
        $body = [
            'ok' => false,
            'codigo' => $codigo,
            'mensaje' => $mensaje !== null ? $mensaje : ReservaPublicaReglas::mensaje($codigo),
        ];
        return response()->json(array_merge($body, $extra), $status);
    }

    /** Respuesta a partir del [status, cuerpo] que devuelve el servicio. */
    protected function respuesta(array $resultado)
    {
        return response()->json($resultado[1], $resultado[0]);
    }

    /** 0 o 1 de un parámetro de query (`primer_control`). */
    protected function cero1($valor)
    {
        return ($valor === 1 || $valor === '1' || $valor === true || $valor === 'true') ? 1 : 0;
    }
}
