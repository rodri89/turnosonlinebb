<?php

namespace App\Helpers;

use Illuminate\Support\Facades\DB;

/**
 * Horarios de un día cuando el médico tiene una fecha agregada (fechas_agregadas + horarios_medicos_agregados).
 *
 * Por defecto los horarios agregados se suman a los horarios semanales del día (sin repetir horarios).
 * Si la fecha tiene `reemplaza = 1`, ese día solo rigen los horarios agregados (comportamiento anterior).
 */
class FechaAgregadaHelper
{
    /**
     * @param \Illuminate\Support\Collection|array|null $turnos horarios semanales ya calculados para ese día
     * @return \Illuminate\Support\Collection|array|null los mismos $turnos si no hay fecha agregada
     */
    public static function aplicar($turnos, $medicoId, $consultorioId, $dia, $fecha)
    {
        $fechaAgregada = DB::table('fechas_agregadas')
            ->where('medico', $medicoId)
            ->where('consultorio', $consultorioId)
            ->where('fecha', str_replace('/', '-', $fecha))
            ->where('activo', 1)
            ->first();
        if ($fechaAgregada === null) {
            return $turnos;
        }

        $agregados = DB::table('horarios_medicos_agregados')
            ->where('fecha_agregada_id', $fechaAgregada->id)
            ->where('medico', $medicoId)
            ->where('consultorio', $consultorioId)
            ->where('dia', $dia)
            ->where('activo', 1)
            ->orderBy('horario')
            ->get();

        if (!empty($fechaAgregada->reemplaza)) {
            return $agregados;
        }

        $combinados = collect($turnos ?? [])->values();
        $existentes = $combinados->map(function ($t) { return self::normalizarHorario($t->horario); })->all();
        foreach ($agregados as $agregado) {
            $clave = self::normalizarHorario($agregado->horario);
            if (!in_array($clave, $existentes, true)) {
                $combinados->push($agregado);
                $existentes[] = $clave;
            }
        }

        return $combinados->sortBy(function ($t) { return self::normalizarHorario($t->horario); })->values();
    }

    /** "9:0" / "09:00" / "14:0" -> "09:00" / "14:00" para comparar y ordenar. */
    public static function normalizarHorario($horario)
    {
        $partes = explode(':', trim((string) $horario));
        if (count($partes) < 2) {
            return trim((string) $horario);
        }
        return str_pad((int) $partes[0], 2, '0', STR_PAD_LEFT) . ':' . str_pad((int) $partes[1], 2, '0', STR_PAD_LEFT);
    }
}
