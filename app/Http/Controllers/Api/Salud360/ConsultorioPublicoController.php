<?php

namespace App\Http\Controllers\Api\Salud360;

use App\Services\Salud360\ConsultorioPublicadoReglas;
use App\Services\Salud360\IconoConsultorioReglas;
use Illuminate\Support\Facades\DB;

/**
 * Consulta pública e ícono público del consultorio para el login web de Salud 360 (spec 010, RF-40 a RF-43b, D19, D20),
 * **sin sesión**.
 *
 * - Solo consultorios publicados (ConsultorioPublicadoReglas: activo y listado en la web pública, o publicado en la API
 *   pública). Inexistente, inactivo y no publicado reciben exactamente el mismo `404 consultorio_no_disponible`.
 * - Solo lectura (GET) y solo datos que ya son públicos: id, nombre, estilo y versión del ícono.
 * - Van fuera del grupo `salud360` y dentro del prefijo `salud360`: el CORS `*` sin credenciales lo pone Salud360Cors.
 *   Límite `throttle.publico:60,1,login_consultorio`, un contador para las dos rutas.
 *
 * Compatible con PHP 7.1 / Laravel 5.8.
 */
class ConsultorioPublicoController extends Salud360Controller
{
    /** GET publico/consultorios/{id} → `{ok, consultorio: {id, nombre, estilo, icono_version}}`. */
    public function consulta($id)
    {
        $consultorio = $this->publicado($id);
        if ($consultorio === null) {
            return $this->noDisponible();
        }
        return $this->ok(['consultorio' => ConsultorioPublicadoReglas::paraLaConsulta($consultorio)]);
    }

    /**
     * GET publico/consultorios/{id}/icono → los bytes, con su tipo real. `404 sin_icono` (publicado sin ícono) o
     * `404 icono_no_encontrado` (falta el archivo).
     */
    public function icono($id)
    {
        $consultorio = $this->publicado($id);
        if ($consultorio === null) {
            return $this->noDisponible();
        }
        $codigo = IconoConsultorioReglas::codigoAlPedir($consultorio);
        if ($codigo === 'sin_icono') {
            return $this->error('El consultorio no tiene ícono.', 404, 'sin_icono');
        }
        $imagen = $codigo === null ? ConsultorioEstiloController::leerIcono($consultorio->foto) : null;
        if ($imagen === null) {
            return $this->error('No se encontró el archivo del ícono del consultorio.', 404, 'icono_no_encontrado');
        }
        // La app pide con `?v=<versión>` (se ignora acá): una versión nueva es otra URL.
        return response($imagen['bytes'], 200, [
            'Content-Type' => $imagen['tipo'],
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    /** La fila si el consultorio está publicado; si no (o no existe), null. */
    private function publicado($id)
    {
        $consultorio = DB::table('consultorios')->where('id', (int) $id)->first(['id', 'nombre', 'activo', 'foto', 'config']);
        $disponible = ConsultorioPublicadoReglas::disponible(
            $consultorio,
            config('publico.ocultar_en_web', ''),
            config('publico.consultorios', '')
        );
        return $disponible ? $consultorio : null;
    }

    private function noDisponible()
    {
        return response()->json(ConsultorioPublicadoReglas::noDisponible(), ConsultorioPublicadoReglas::ESTADO_NO_DISPONIBLE);
    }
}
