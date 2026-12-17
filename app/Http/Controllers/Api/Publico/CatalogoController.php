<?php

namespace App\Http\Controllers\Api\Publico;

use App\Services\Publico\ReservaPublicaReglas;
use Illuminate\Http\Request;

/**
 * Consultorio, profesionales y obras sociales para el sitio público.
 */
class CatalogoController extends PublicoController
{
    /**
     * GET /api/publico/consultorios/{id}
     * Datos del consultorio y sus profesionales visibles (sin mail ni teléfono del médico).
     */
    public function consultorio($id)
    {
        $c = $this->servicio->consultorioVisible($id);
        if ($c === null) {
            return $this->error('consultorio', 404);
        }
        $profesionales = [];
        foreach ($this->servicio->medicosVisiblesDe($c->id) as $m) {
            $profesionales[] = $this->servicio->datosProfesional($m);
        }
        return $this->ok([
            'consultorio' => $this->servicio->datosConsultorio($c),
            'profesionales' => $profesionales,
        ]);
    }

    /**
     * GET /api/publico/obras-sociales?medico_id=
     * Obras sociales que acepta el profesional y si pide número de afiliado (módulo 8).
     */
    public function obrasSociales(Request $request)
    {
        $medico = $this->servicio->medicoVisible($request->query('medico_id'));
        if ($medico === null) {
            return $this->error('medico', 404);
        }
        return $this->ok([
            'obras_sociales' => array_map(function ($n) {
                return ['nombre' => $n];
            }, $this->servicio->obrasSociales($medico->id)),
            'particular' => ReservaPublicaReglas::PARTICULAR,
            'afiliado_obligatorio' => $this->servicio->afiliadoObligatorio($medico->id),
        ]);
    }
}
