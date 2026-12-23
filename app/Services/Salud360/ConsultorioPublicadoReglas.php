<?php

namespace App\Services\Salud360;

use App\Services\Publico\ReservaPublicaReglas;

/**
 * Qué consultorio está «publicado» para la consulta pública del login de Salud 360 (spec 010, RF-41, D3), sin base de
 * datos (se prueba con phpunit).
 *
 * Es el mismo criterio que ya usa turnos: activo y listado en su web pública (no está en `publico.ocultar_en_web`) o
 * publicado en su API pública (`publico.consultorios`). Sin campos nuevos. Los demás reciben la misma respuesta que uno
 * inexistente.
 *
 * Compatible con PHP 7.1 / Laravel 5.8.
 */
class ConsultorioPublicadoReglas
{
    /**
     * `$ocultosEnWeb` y `$publicadosEnApi`: listas de ids, o la configuración cruda separada por comas (se lee con
     * `ReservaPublicaReglas::parsearListaIds`).
     */
    public static function publicado($activo, $id, $ocultosEnWeb, $publicadosEnApi)
    {
        if ($activo !== true && $activo !== 1 && $activo !== '1') {
            return false;
        }
        if (is_int($id)) {
            $numero = $id;
        } elseif (is_string($id) && ctype_digit($id)) {
            $numero = (int) $id;
        } else {
            return false;
        }
        if ($numero <= 0) {
            return false;
        }
        return !in_array($numero, self::lista($ocultosEnWeb), true) || in_array($numero, self::lista($publicadosEnApi), true);
    }

    /** Estado de la respuesta «no disponible» (inexistente, inactivo o no publicado: no se distinguen, D19). */
    const ESTADO_NO_DISPONIBLE = 404;

    /** ¿Se puede informar sin sesión? `$consultorio` es la fila (o null si no existe). */
    public static function disponible($consultorio, $ocultosEnWeb, $publicadosEnApi)
    {
        if ($consultorio === null) {
            return false;
        }
        $consultorio = (array) $consultorio;
        return self::publicado(
            isset($consultorio['activo']) ? $consultorio['activo'] : null,
            isset($consultorio['id']) ? $consultorio['id'] : null,
            $ocultosEnWeb,
            $publicadosEnApi
        );
    }

    /**
     * El cuerpo de «no disponible», idéntico en los tres casos y distinto del 404 de una ruta inexistente (que no trae
     * `codigo`).
     */
    public static function noDisponible()
    {
        return ['ok' => false, 'codigo' => 'consultorio_no_disponible', 'mensaje' => 'El consultorio no está disponible.'];
    }

    /**
     * Lo único que se informa sin sesión: id, nombre, estilo (`config`, como en `catalogos`) y versión del ícono. Nada de
     * dirección, teléfono ni médicos.
     */
    public static function paraLaConsulta($consultorio)
    {
        $c = (array) $consultorio;
        return [
            'id' => (int) $c['id'],
            'nombre' => isset($c['nombre']) ? (string) $c['nombre'] : '',
            'estilo' => EstiloConsultorioReglas::configParaRespuesta(isset($c['config']) ? $c['config'] : null),
            'icono_version' => EstiloConsultorioReglas::versionDelIcono(isset($c['foto']) ? $c['foto'] : null),
        ];
    }

    /** Prefijo de las rutas públicas del login (consulta e ícono). */
    const PREFIJO_RUTAS_DEL_LOGIN = 'api/salud360/publico/';

    /**
     * ¿La ruta (`Request::path()`) es una de las públicas del login? Solo a esas les cambia el 429 en
     * `App\Exceptions\Handler`; el resto de la aplicación (también `api/publico/...`) sigue igual.
     */
    public static function esRutaDelLogin($ruta)
    {
        return is_string($ruta) && strpos(ltrim($ruta, '/'), self::PREFIJO_RUTAS_DEL_LOGIN) === 0;
    }

    /**
     * El cuerpo del 429 de las rutas públicas del login, con el formato de los errores de la API (`Salud360Controller::error`).
     * Hace falta porque el `throttle:60,1` del grupo `api` corre antes que `throttle.publico` con el mismo tope y corta
     * con el cuerpo genérico de Laravel.
     */
    public static function cuerpoDeLimite()
    {
        return [
            'ok' => false,
            'mensaje' => 'Hiciste demasiados intentos seguidos. Esperá unos minutos y volvé a probar.',
            'codigo' => 'limite',
        ];
    }

    private static function lista($valor)
    {
        if (is_array($valor)) {
            return array_map('intval', $valor);
        }
        return ReservaPublicaReglas::parsearListaIds($valor === null ? '' : $valor);
    }
}
