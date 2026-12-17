<?php

namespace App\Http\Controllers\Api\Publico;

use App\Services\Publico\ReservaPublicaReglas;
use App\Services\Salud360\AgendaService;
use Illuminate\Http\Request;

/**
 * Fechas y horarios libres de un profesional, como los ve el paciente en la web.
 */
class AgendaController extends PublicoController
{
    /**
     * GET /api/publico/medicos/{id}/fechas?tipo_turno=1&primer_control=0&desde=AAAA-MM-DD&dias=31
     * Fechas con al menos un horario libre. El rango arranca hoy como mínimo, dura a lo sumo
     * `max_dias_fechas` días y no pasa de la ventana del médico (módulo 9).
     */
    public function fechas(Request $request, $id)
    {
        $medico = $this->servicio->medicoVisible($id);
        if ($medico === null) {
            return $this->error('medico', 404);
        }
        $tipo = (int) $request->query('tipo_turno', 1);
        $primerControl = $this->cero1($request->query('primer_control', 0));
        if (!$this->servicio->tipoValido($medico->id, $tipo, $primerControl)) {
            return $this->error('tipo_invalido', 422);
        }
        $agenda = app(AgendaService::class);
        $hoy = $agenda->hoy();
        $ventana = $agenda->ventanaDias($medico->id);
        $ventanaHasta = ReservaPublicaReglas::ventanaHasta($hoy, $ventana);
        $rango = ReservaPublicaReglas::rangoFechas(
            $request->query('desde'), $request->query('dias', 31), $hoy, $ventana, (int) config('publico.max_dias_fechas', 62)
        );
        if ($rango === null) {
            return $this->ok(['fechas' => [], 'hasta' => $ventanaHasta, 'ventana_hasta' => $ventanaHasta]);
        }
        return $this->ok([
            'fechas' => $this->servicio->fechasDisponibles($medico, $rango[0], $rango[1], $tipo, $primerControl),
            'hasta' => $rango[1],
            'ventana_hasta' => $ventanaHasta,
        ]);
    }

    /**
     * GET /api/publico/medicos/{id}/horarios?fecha=AAAA-MM-DD&tipo_turno=1&primer_control=0
     * Horarios libres del día: [{horario, horario2}] (horario2 solo en primer control doble). Si la fecha es hoy
     * no trae los horarios que ya pasaron.
     */
    public function horarios(Request $request, $id)
    {
        $medico = $this->servicio->medicoVisible($id);
        if ($medico === null) {
            return $this->error('medico', 404);
        }
        $fecha = ReservaPublicaReglas::fechaValida($request->query('fecha'));
        if ($fecha === null) {
            return $this->error('datos', 422, ['errores' => ['fecha' => ['La fecha tiene que tener el formato AAAA-MM-DD.']]]);
        }
        $tipo = (int) $request->query('tipo_turno', 1);
        $primerControl = $this->cero1($request->query('primer_control', 0));
        if (!$this->servicio->tipoValido($medico->id, $tipo, $primerControl)) {
            return $this->error('tipo_invalido', 422);
        }
        $disp = $this->servicio->disponibilidadDia($medico, $fecha, $tipo, $primerControl);
        return $this->ok([
            'fecha' => $fecha,
            'es_feriado' => (bool) $disp['es_feriado'],
            'horarios' => $disp['horarios'],
        ]);
    }
}
