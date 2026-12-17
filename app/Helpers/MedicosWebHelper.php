<?php

namespace App\Helpers;

use App\Services\Publico\ReservaPublicaReglas;

/**
 * Consultorios cuyos médicos se ofrecen solo por la API pública (el sitio propio del consultorio, p. ej.
 * espaciomoreno.com) y NO en turnosonlinebb.com: ni en los listados de médicos ni en las especialidades.
 * Se configura en config/publico.php (`ocultar_en_web`).
 */
class MedicosWebHelper
{
    /** @return int[] */
    public static function consultoriosOcultos()
    {
        return ReservaPublicaReglas::parsearListaIds(config('publico.ocultar_en_web', ''));
    }

    public static function consultorioOculto($consultorioId)
    {
        return in_array((int) $consultorioId, self::consultoriosOcultos(), true);
    }

    /**
     * Saca de una lista de médicos (array o Collection, filas con `consultorio`) los de consultorios ocultos.
     * Devuelve el mismo tipo que recibe.
     */
    public static function filtrar($medicos)
    {
        $ocultos = self::consultoriosOcultos();
        if (count($ocultos) === 0) {
            return $medicos;
        }
        $visible = function ($m) use ($ocultos) {
            return !in_array((int) $m->consultorio, $ocultos, true);
        };
        if ($medicos instanceof \Illuminate\Support\Collection) {
            return $medicos->filter($visible)->values();
        }
        return array_values(array_filter((array) $medicos, $visible));
    }
}
