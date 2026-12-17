<?php

namespace App\Http\Controllers\Api\Publico;

use App\Services\Publico\ReservaPublicaReglas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Consulta de DNI y reserva de turnos desde el sitio público.
 */
class ReservaController extends PublicoController
{
    /**
     * POST /api/publico/pacientes/consultar  {dni, medico_id, website}
     * Si el DNI existe y puede reservar con el profesional. Nunca devuelve datos del paciente.
     */
    public function consultar(Request $request)
    {
        if (ReservaPublicaReglas::esHoneypot($request->input('website'))) {
            return $this->ok(['existe' => false, 'puede_reservar' => false, 'requiere_terminos' => true, 'motivo' => null]);
        }
        $dni = ReservaPublicaReglas::normalizarDni(is_scalar($request->input('dni')) ? $request->input('dni') : '');
        if ($dni === null) {
            return $this->error('datos', 422, ['errores' => ['dni' => ['Ingresá un DNI válido (7 u 8 números).']]]);
        }
        $medico = $this->servicio->medicoVisible($request->input('medico_id'));
        if ($medico === null) {
            return $this->error('medico', 404);
        }
        return $this->ok($this->servicio->consultarPaciente($medico, $dni));
    }

    /**
     * POST /api/publico/turnos
     * Reserva con paciente existente (por DNI) o nuevo. Ver md/API_PUBLICA.md para el cuerpo y las respuestas.
     */
    public function reservar(Request $request)
    {
        try {
            return $this->respuesta($this->servicio->reservar($request->all()));
        } catch (\Throwable $e) {
            Log::error('API pública: error al reservar: ' . $e->getMessage(), ['exception' => $e]);
            return $this->error('error', 500);
        }
    }
}
