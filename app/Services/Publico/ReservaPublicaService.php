<?php

namespace App\Services\Publico;

use App\Helpers\EspecialidadFlujoHelper;
use App\Http\Controllers\PacienteController;
use App\Http\Controllers\TurnoController;
use App\Services\MercadoPago\TurnoPagoIntentService;
use App\Services\Salud360\AgendaService;
use App\Services\Salud360\FotoMedicoReglas;
use App\Services\TipoTurnoService;
use App\TurnoRegistrado;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Lógica de la API pública (`/api/publico/...`): qué médicos se publican, su disponibilidad y la reserva de un
 * turno por el propio paciente desde el sitio de un consultorio.
 *
 * No duplica la lógica de la web: la disponibilidad sale de AgendaService (slots / slotsDobles) más los filtros de
 * TurnoController (cupo de primer control, «mostrar de a dos»), y la reserva llama a
 * TurnoController::registrarTurno / registrarTurnoPrimerControl y a PacienteController::crearPaciente /
 * registrarPacientePendiente con un Request armado, igual que hacen TurnoPagoController y confirmaTurno. Así se
 * comporta como la web (turno libre, mismo día, Google Calendar, Mercado Pago).
 *
 * Además controla en el servidor lo que la web solo controla en el navegador (módulos 4, 8 y 14) y nunca devuelve
 * la fila completa del paciente ni del médico. Las reglas sin base están en ReservaPublicaReglas.
 *
 * Compatible con PHP 7.1 / Laravel 5.8.
 */
class ReservaPublicaService
{
    const MODULO_ACTIVAR_PACIENTES = 1;
    const MODULO_PRIMER_CONTROL_DOBLE = 3;
    const MODULO_UN_TURNO_POR_MES = 4;
    const MODULO_AFILIADO_OBLIGATORIO = 8;
    const MODULO_UN_TURNO_VIGENTE = 14;

    /** Minutos que dura la reserva pendiente de pago (TurnoPagoIntentService::createIntent). */
    const PAGO_VENCE_MIN = 15;

    /** @var AgendaService */
    protected $agenda;

    /** @var TipoTurnoService */
    protected $tipos;

    public function __construct(AgendaService $agenda, TipoTurnoService $tipos)
    {
        $this->agenda = $agenda;
        $this->tipos = $tipos;
    }

    protected function turnos()
    {
        return app(TurnoController::class);
    }

    // ------------------------------------------------------------------
    // Consultorio y médicos visibles
    // ------------------------------------------------------------------

    /** Ids de `PUBLICO_CONSULTORIOS`. */
    public function consultoriosPermitidos()
    {
        return ReservaPublicaReglas::parsearListaIds(config('publico.consultorios'));
    }

    /** Consultorio publicado y activo, o null. */
    public function consultorioVisible($id)
    {
        $id = (int) $id;
        if (!in_array($id, $this->consultoriosPermitidos(), true)) {
            return null;
        }
        return DB::table('consultorios')->where('id', $id)->where('activo', 1)->first();
    }

    /**
     * Médicos que se publican: de un consultorio publicado y activo, activos, visibles para pacientes
     * («Mostrar Médico», `castigo_automatico` = 1), con agenda (`tiene_agenda`, si la columna existe) y que no
     * sean de cardiología (su flujo de tipos de turno queda fuera de esta versión).
     */
    protected function consultaMedicosVisibles()
    {
        $q = DB::table('medicos')
            ->join('consultorios', 'consultorios.id', '=', 'medicos.consultorio')
            ->select('medicos.*')
            ->whereIn('medicos.consultorio', $this->consultoriosPermitidos())
            ->where('consultorios.activo', 1)
            ->where('medicos.activo', 1)
            ->where('medicos.castigo_automatico', 1)
            ->where('medicos.especialidad', '!=', ReservaPublicaReglas::ESPECIALIDAD_CARDIOLOGIA);
        if (Schema::hasColumn('medicos', 'tiene_agenda')) {
            $q->where('medicos.tiene_agenda', 1);
        }
        return $q;
    }

    public function medicoVisible($id)
    {
        $id = (int) $id;
        if ($id < 1) {
            return null;
        }
        return $this->consultaMedicosVisibles()->where('medicos.id', $id)->first();
    }

    public function medicosVisiblesDe($consultorioId)
    {
        return $this->consultaMedicosVisibles()
            ->where('medicos.consultorio', (int) $consultorioId)
            ->orderBy('medicos.apellido')
            ->orderBy('medicos.nombre')
            ->get();
    }

    public function datosConsultorio($c)
    {
        $nombre = isset($c->nombre) ? trim((string) $c->nombre) : '';
        return [
            'id' => (int) $c->id,
            'nombre' => $nombre !== '' ? $nombre : (string) $c->direccion,
            'direccion' => (string) $c->direccion,
            'telefono' => (string) $c->telefono,
        ];
    }

    /** Lo que se publica de un médico. Nada de mail, teléfono ni usuario. */
    public function datosProfesional($m)
    {
        $esp = DB::table('especialidads')->where('id', $m->especialidad)->first();
        $modulos = $this->agenda->modulosActivos($m->id);
        return [
            'id' => (int) $m->id,
            'nombre' => (string) $m->nombre,
            'apellido' => (string) $m->apellido,
            'especialidad' => [
                'id' => (int) $m->especialidad,
                'nombre' => $esp !== null ? (string) $esp->nombre : null,
            ],
            // Spec 013 de Salud 360: la misma dirección de siempre con la versión de la foto en `?v=` (el pedido la ignora); null
            // en los mismos casos que antes (RF-15b).
            'foto_url' => FotoMedicoReglas::urlPublica(url('/'), (int) $m->id, $m->foto),
            'tipos_turno' => ReservaPublicaReglas::tiposTurnoOfrecidos($this->tipos->habilitadosConNombre($m->id)),
            'primer_control_doble' => in_array(self::MODULO_PRIMER_CONTROL_DOBLE, $modulos, true),
            'ventana_dias' => $this->agenda->ventanaDias($m->id),
            'puede_requerir_pago' => (bool) config('publico.permitir_pago_mp')
                && (new TurnoPagoIntentService())->medicoRequiresPayment($m->id, 0, null, null),
        ];
    }

    /**
     * Obras sociales que acepta el médico (`obra_social_medicos` activas), sin PARTICULAR. Si el médico no tiene
     * ninguna cargada, todas las activas (la lista que muestra el formulario de la web).
     */
    public function obrasSociales($medicoId)
    {
        $nombres = DB::table('obra_social_medicos')
            ->join('obra_socials', 'obra_socials.id', '=', 'obra_social_medicos.obra_social')
            ->where('obra_social_medicos.medico', (int) $medicoId)
            ->where('obra_social_medicos.activo', 1)
            ->where('obra_socials.activo', 1)
            ->orderBy('obra_socials.nombre')
            ->pluck('obra_socials.nombre');
        if ($nombres->isEmpty()) {
            $nombres = DB::table('obra_socials')->where('activo', 1)->orderBy('nombre')->pluck('nombre');
        }
        return $nombres
            ->map(function ($n) { return trim((string) $n); })
            ->filter(function ($n) { return $n !== '' && strcasecmp($n, ReservaPublicaReglas::PARTICULAR) !== 0 && $n !== 'N/A'; })
            ->unique()
            ->values()
            ->all();
    }

    public function afiliadoObligatorio($medicoId)
    {
        return $this->agenda->moduloActivo($medicoId, self::MODULO_AFILIADO_OBLIGATORIO) === 1;
    }

    /** Ids de tipos de turno habilitados para el caso (vacío = el médico no tiene tipos: va tipo 1). */
    public function tiposHabilitados($medicoId, $primerControl)
    {
        return $this->tipos->habilitados($medicoId, (int) $primerControl);
    }

    public function tipoValido($medicoId, $tipo, $primerControl)
    {
        return ReservaPublicaReglas::tipoTurnoValido($tipo, $this->tiposHabilitados($medicoId, $primerControl));
    }

    // ------------------------------------------------------------------
    // Disponibilidad
    // ------------------------------------------------------------------

    /**
     * Horarios del día como los ve el paciente en la web (TurnoController::getHorariosMedico, sin paciente):
     *  - primer control con módulo 3: pares de horarios (slotsDobles), si queda cupo de primeros controles;
     *  - si no: horarios simples (slots);
     *  - y la marca de «mostrar de a dos» (módulo 11).
     * Devuelve {es_feriado, dobles, cupo, filas (todas), horarios (reservables, sin los que ya pasaron)}.
     */
    public function disponibilidadDia($medico, $fecha, $tipo, $primerControl)
    {
        $hoy = $this->agenda->hoy();
        $horaActual = date('H:i');
        $medicoId = (int) $medico->id;
        $consultorioId = (int) $medico->consultorio;
        $dia = $this->agenda->diaSemana($fecha);
        $dobles = (int) $primerControl === 1 && $this->agenda->moduloActivo($medicoId, self::MODULO_PRIMER_CONTROL_DOBLE) === 1;
        $esFeriado = $this->agenda->esFeriado($fecha);
        $enVentana = ReservaPublicaReglas::fechaEnVentana($fecha, $hoy, $this->agenda->ventanaDias($medicoId));

        $res = ['es_feriado' => $esFeriado, 'dobles' => $dobles, 'cupo' => true, 'filas' => [], 'horarios' => []];
        if ($esFeriado || !$enVentana) {
            return $res;
        }
        $tc = $this->turnos();
        if ($dobles) {
            $res['cupo'] = (bool) $tc->controlarCantidadPrimerControl($medicoId, $dia, $consultorioId, $fecha);
            $filas = $res['cupo'] ? $this->agenda->slotsDobles($medicoId, $consultorioId, $dia, $fecha, $tipo) : [];
        } else {
            $filas = $this->agenda->slots($medicoId, $consultorioId, $dia, $fecha, $tipo);
        }
        $filas = $tc->aplicarMostrarDosPaciente($medicoId, is_array($filas) ? $filas : []);
        $res['filas'] = is_array($filas) ? $filas : [];
        $res['horarios'] = ReservaPublicaReglas::horariosReservables($res['filas'], $dobles, $fecha, $hoy, $horaActual);
        return $res;
    }

    /**
     * Fechas con al menos un horario reservable entre $desde y $hasta (TurnoController::checkTurnoLibreTipoTurno,
     * la misma consulta que usa `/get_fechas_disponibles` de la web; sin feriados). Hoy se calcula con
     * `disponibilidadDia` para no ofrecer un día cuyos horarios ya pasaron. Cache de 60 segundos.
     */
    public function fechasDisponibles($medico, $desde, $hasta, $tipo, $primerControl)
    {
        $clave = 'publico:fechas:' . (int) $medico->id . ':' . (int) $tipo . ':' . (int) $primerControl . ':' . $desde . ':' . $hasta;
        return Cache::remember($clave, 60, function () use ($medico, $desde, $hasta, $tipo, $primerControl) {
            $hoy = $this->agenda->hoy();
            $tc = $this->turnos();
            $fechas = [];
            for ($f = $desde; $f <= $hasta; $f = ReservaPublicaReglas::sumarDias($f, 1)) {
                if ($this->agenda->esFeriado($f)) {
                    continue;
                }
                if ($f === $hoy) {
                    $hay = count($this->disponibilidadDia($medico, $f, $tipo, $primerControl)['horarios']) > 0;
                } else {
                    $hay = (int) $tc->checkTurnoLibreTipoTurno((int) $medico->id, $f, (int) $primerControl, 0, $tipo, (int) $medico->consultorio) === 1;
                }
                if ($hay) {
                    $fechas[] = $f;
                }
            }
            return $fechas;
        });
    }

    // ------------------------------------------------------------------
    // Paciente
    // ------------------------------------------------------------------

    protected function pacientePorDni($dni)
    {
        return DB::table('pacientes')->where('dni', $dni)->first();
    }

    protected function bloqueadoConMedico($pacienteId, $medicoId)
    {
        return DB::table('medico_pacientes')
            ->where('medico', $medicoId)
            ->where('paciente', $pacienteId)
            ->where('bloqueado', 1)
            ->exists();
    }

    /**
     * `POST pacientes/consultar`: si el DNI existe y puede reservar con el médico. Sin datos personales.
     * `puede_reservar` es true solo para un paciente existente habilitado; si no existe, el sitio pide los datos
     * de paciente nuevo.
     */
    public function consultarPaciente($medico, $dni)
    {
        $p = $this->pacientePorDni($dni);
        if ($p === null) {
            return ['existe' => false, 'puede_reservar' => false, 'requiere_terminos' => true, 'motivo' => null];
        }
        $motivo = ReservaPublicaReglas::motivoPacienteNoHabilitado($p->activo, $this->bloqueadoConMedico($p->id, $medico->id) ? 1 : 0);
        return [
            'existe' => true,
            'puede_reservar' => $motivo === null,
            'requiere_terminos' => (int) $p->terminos_condiciones !== 1,
            'motivo' => $motivo,
        ];
    }

    // ------------------------------------------------------------------
    // Reserva
    // ------------------------------------------------------------------

    /** [status HTTP, cuerpo] de un rechazo. */
    protected function fallo($status, $codigo, array $extra = [], $mensaje = null)
    {
        return [$status, array_merge([
            'ok' => false,
            'codigo' => $codigo,
            'mensaje' => $mensaje !== null ? $mensaje : ReservaPublicaReglas::mensaje($codigo),
        ], $extra)];
    }

    protected function bool($v)
    {
        return $v === true || $v === 1 || $v === '1' || (is_string($v) && strtolower($v) === 'true');
    }

    /**
     * `POST turnos`. Devuelve [status HTTP, cuerpo]. Ver md/API_PUBLICA.md para los códigos.
     *
     * @param array $in el cuerpo JSON del pedido
     */
    public function reservar(array $in)
    {
        if (ReservaPublicaReglas::esHoneypot(isset($in['website']) ? $in['website'] : null)) {
            return [202, ['ok' => true, 'estado' => 'recibido']];
        }

        // 1. Datos básicos del pedido.
        $errores = [];
        $fecha = ReservaPublicaReglas::fechaValida(isset($in['fecha']) ? $in['fecha'] : null);
        if ($fecha === null) {
            $errores['fecha'][] = 'Elegí una fecha válida.';
        }
        $horario = isset($in['horario']) && is_string($in['horario']) ? substr(trim($in['horario']), 0, 5) : null;
        if (!ReservaPublicaReglas::horarioValido($horario)) {
            $errores['horario'][] = 'Elegí un horario.';
        }
        $horario2 = isset($in['horario2']) && is_string($in['horario2']) && trim($in['horario2']) !== '' ? substr(trim($in['horario2']), 0, 5) : null;
        if ($horario2 !== null && !ReservaPublicaReglas::horarioValido($horario2)) {
            $errores['horario2'][] = 'Horario inválido.';
        }
        $tipo = isset($in['tipo_turno']) && is_numeric($in['tipo_turno']) ? (int) $in['tipo_turno'] : 1;
        $primerControl = $this->bool(isset($in['primer_control']) ? $in['primer_control'] : 0) ? 1 : 0;
        $terminos = $this->bool(isset($in['terminos']) ? $in['terminos'] : false);
        $confirmarReemplazo = $this->bool(isset($in['confirmar_reemplazo']) ? $in['confirmar_reemplazo'] : false);
        $pac = isset($in['paciente']) && is_array($in['paciente']) ? $in['paciente'] : [];
        $modo = isset($pac['modo']) ? (string) $pac['modo'] : '';
        if ($modo !== 'existente' && $modo !== 'nuevo') {
            $errores['paciente.modo'][] = 'Indicá si sos paciente existente o nuevo.';
        }
        $dni = ReservaPublicaReglas::normalizarDni(isset($pac['dni']) && is_scalar($pac['dni']) ? $pac['dni'] : '');
        if ($dni === null) {
            $errores['paciente.dni'][] = 'Ingresá un DNI válido (7 u 8 números).';
        }
        if (count($errores) > 0) {
            return $this->fallo(422, 'datos', ['errores' => $errores]);
        }

        // 2. Médico y consultorio: el consultorio del turno es siempre el del médico.
        $medico = $this->medicoVisible(isset($in['medico_id']) ? $in['medico_id'] : 0);
        if ($medico === null) {
            return $this->fallo(404, 'medico');
        }
        $consultorio = $this->consultorioVisible($medico->consultorio);
        if ($consultorio === null || (int) (isset($in['consultorio_id']) ? $in['consultorio_id'] : 0) !== (int) $medico->consultorio) {
            return $this->fallo(404, 'consultorio');
        }
        $medicoId = (int) $medico->id;
        $consultorioId = (int) $medico->consultorio;

        // 3. Fecha (ventana, feriado) y tipo de turno.
        $hoy = $this->agenda->hoy();
        if (!ReservaPublicaReglas::fechaEnVentana($fecha, $hoy, $this->agenda->ventanaDias($medicoId)) || $this->agenda->esFeriado($fecha)) {
            return $this->fallo(422, 'horario_no_disponible');
        }
        if (!$this->tipoValido($medicoId, $tipo, $primerControl)) {
            return $this->fallo(422, 'tipo_invalido');
        }
        $dobles = $primerControl === 1 && $this->agenda->moduloActivo($medicoId, self::MODULO_PRIMER_CONTROL_DOBLE) === 1;
        if ($dobles && $horario2 === null) {
            return $this->fallo(422, 'datos', ['errores' => ['horario2' => ['Falta el segundo horario de la primera consulta.']]]);
        }
        if (!$dobles) {
            $horario2 = null;
        }

        // 4. Paciente, siempre por DNI.
        $paciente = $this->pacientePorDni($dni);
        $datosNuevo = null;
        if ($paciente === null) {
            if ($modo === 'existente') {
                return $this->fallo(409, 'paciente_no_existe');
            }
            list($erroresPac, $datosNuevo) = ReservaPublicaReglas::validarPacienteNuevo(
                $pac, $terminos, $this->obrasSociales($medicoId), $this->afiliadoObligatorio($medicoId), $hoy
            );
            if (count($erroresPac) > 0) {
                return $this->fallo(422, 'datos', ['errores' => $erroresPac]);
            }
        } else {
            // Paciente existente (aunque haya venido como «nuevo»): no se toca ningún dato suyo.
            $motivo = ReservaPublicaReglas::motivoPacienteNoHabilitado($paciente->activo, $this->bloqueadoConMedico($paciente->id, $medicoId) ? 1 : 0);
            if ($motivo === 'registro_pendiente') {
                return $this->fallo(409, 'registro_pendiente');
            }
            if ($motivo !== null) {
                return $this->fallo(409, 'paciente_no_habilitado');
            }
            if ((int) $paciente->terminos_condiciones !== 1 && !$terminos) {
                return $this->fallo(422, 'datos', ['errores' => ['terminos' => ['Tenés que aceptar los términos y condiciones.']]]);
            }
        }

        // Paciente nuevo con «activar pacientes» (módulo 1): queda pendiente, como en la web, sin turno.
        if ($paciente === null && $this->agenda->moduloActivo($medicoId, self::MODULO_ACTIVAR_PACIENTES) === 1) {
            app(PacienteController::class)->registrarPacientePendiente(Request::create('/registrar_paciente_pendiente', 'POST', [
                'nombre' => $datosNuevo['nombre'],
                'apellido' => $datosNuevo['apellido'],
                'fecha_nacimiento' => $datosNuevo['fecha_nacimiento'],
                'dni' => $datosNuevo['dni'],
                'terminos_condiciones' => 1,
                'telefono' => $datosNuevo['telefono'],
                'mail' => $datosNuevo['mail'],
                'obra_social' => $datosNuevo['obra_social'],
                'numero_afiliado' => $datosNuevo['numero_afiliado'],
                'plan' => $datosNuevo['plan'],
                'domicilio' => $datosNuevo['domicilio'],
                'localidad' => $datosNuevo['localidad'],
                'consultorio' => $consultorioId,
            ]));
            return [202, ['ok' => true, 'estado' => 'registro_pendiente']];
        }

        // 5. Reserva, con un lock de MySQL por médico, fecha y horario para que dos pedidos simultáneos de esta API
        //    no tomen el mismo turno.
        $locks = ['turno:' . $medicoId . ':' . $fecha . ':' . $horario];
        if ($horario2 !== null && $horario2 !== $horario) {
            $locks[] = 'turno:' . $medicoId . ':' . $fecha . ':' . $horario2;
        }
        sort($locks);
        $tomados = [];
        try {
            foreach ($locks as $lock) {
                $r = DB::selectOne('SELECT GET_LOCK(?, 5) AS l', [$lock]);
                if ($r === null || (int) $r->l !== 1) {
                    return $this->fallo(409, 'ocupado');
                }
                $tomados[] = $lock;
            }
            return $this->reservarConLock($medico, $consultorio, $fecha, $horario, $horario2, $tipo, $primerControl, $dobles, $paciente, $datosNuevo, $terminos, $confirmarReemplazo);
        } finally {
            foreach ($tomados as $lock) {
                try {
                    DB::selectOne('SELECT RELEASE_LOCK(?) AS l', [$lock]);
                } catch (\Exception $e) {
                    Log::warning('API pública: no se pudo liberar ' . $lock . ': ' . $e->getMessage());
                }
            }
        }
    }

    protected function reservarConLock($medico, $consultorio, $fecha, $horario, $horario2, $tipo, $primerControl, $dobles, $paciente, $datosNuevo, $terminos, $confirmarReemplazo)
    {
        $medicoId = (int) $medico->id;
        $consultorioId = (int) $medico->consultorio;
        $tc = $this->turnos();

        // El horario tiene que estar en la lista de horarios libres del día (la misma de `medicos/{id}/horarios`).
        $disp = $this->disponibilidadDia($medico, $fecha, $tipo, $primerControl);
        if ($dobles && !$disp['cupo']) {
            return $this->fallo(409, 'cupo_primer_control');
        }
        $estado = ReservaPublicaReglas::estadoHorario($disp['filas'], $disp['horarios'], $horario, $horario2, $dobles);
        if ($estado === 'ocupado') {
            return $this->fallo(409, 'ocupado');
        }
        if ($estado !== 'disponible') {
            return $this->fallo(422, 'horario_no_disponible');
        }

        // Reglas de un paciente existente que la web solo controla en el navegador.
        if ($paciente !== null) {
            $pacienteId = (int) $paciente->id;
            $cantMes = $this->agenda->moduloActivo($medicoId, self::MODULO_UN_TURNO_POR_MES) === 1
                ? $tc->cantidadTurnosPacienteMes($medicoId, $consultorioId, $pacienteId, $fecha) : 0;
            if (ReservaPublicaReglas::superaUnTurnoPorMes($this->agenda->moduloActivo($medicoId, self::MODULO_UN_TURNO_POR_MES), $cantMes)) {
                return $this->fallo(409, 'un_turno_por_mes');
            }
            $previos = $tc->resumenTurnosPreviosACancelar($pacienteId, $medicoId);
            if (ReservaPublicaReglas::requiereConfirmarReemplazo($this->agenda->moduloActivo($medicoId, self::MODULO_UN_TURNO_VIGENTE), count($previos), $confirmarReemplazo)) {
                return $this->fallo(409, 'reemplaza_turnos_previos', ['cantidad' => count($previos)]);
            }
            if ((new TurnoPagoIntentService())->medicoPaymentBlockedReason($medicoId, 0, $pacienteId, $fecha)) {
                return $this->fallo(409, 'pago_no_configurado');
            }
            if ((int) $paciente->terminos_condiciones !== 1 && $terminos) {
                // Lo único que se escribe en un paciente existente: que aceptó los términos.
                DB::table('pacientes')->where('id', $pacienteId)->update(['terminos_condiciones' => 1]);
            }
        } else {
            $pacienteId = $this->crearPaciente($medico, $datosNuevo);
            if ((new TurnoPagoIntentService())->medicoPaymentBlockedReason($medicoId, 0, $pacienteId, $fecha)) {
                return $this->fallo(409, 'pago_no_configurado');
            }
        }

        // Registro con el mismo método que la web.
        $fechaWeb = $this->agenda->fechaMostrar($fecha);
        $espNombre = EspecialidadFlujoHelper::nombreParaTurno(null, null, null, $medico->especialidad);
        if ($dobles) {
            $resp = $tc->registrarTurnoPrimerControl(Request::create('/registrar_turno_primer_control', 'POST', [
                'paciente_id' => $pacienteId,
                'medico_id' => $medicoId,
                'consultorio' => $consultorioId,
                'horario1' => $horario,
                'horario2' => $horario2,
                'fechaTurno' => $fechaWeb,
                'tipoTurno' => $tipo,
                'primerControl' => 1,
                'especialidad_nombre_flujo' => $espNombre,
            ]));
        } else {
            $resp = $tc->registrarTurno(Request::create('/registrar_turno', 'POST', [
                'paciente_id' => $pacienteId,
                'medico_id' => $medicoId,
                'consultorio' => $consultorioId,
                'horario' => $horario,
                'fechaTurno' => $fechaWeb,
                'esVideollamada' => 0,
                'tipoTurno' => $tipo,
                'primerControl' => $primerControl,
                'especialidad_nombre_flujo' => $espNombre,
            ]));
        }
        $data = method_exists($resp, 'getData') ? (array) $resp->getData(true) : [];
        $estadoReg = ReservaPublicaReglas::estadoDesdeCodigoRegistro(isset($data['turnoRegistrado']) ? $data['turnoRegistrado'] : null);

        switch ($estadoReg) {
            case 'confirmado':
                return $this->confirmado($data, $medico, $consultorio, $fecha, $horario, $horario2, $confirmarReemplazo);
            case 'requiere_pago':
                return $this->iniciarPago($medicoId, $consultorioId, $pacienteId, $fecha, $horario, $tipo, $primerControl, $espNombre);
            case 'error':
                Log::error('API pública: registrarTurno devolvió un código inesperado', ['respuesta' => isset($data['turnoRegistrado']) ? $data['turnoRegistrado'] : null]);
                return $this->fallo(500, 'error');
            default:
                return $this->fallo(409, $estadoReg);
        }
    }

    /** Alta del paciente nuevo con PacienteController::crearPaciente (los nombres de campo del formulario web). */
    protected function crearPaciente($medico, array $d)
    {
        $moduloAfiliado = $this->afiliadoObligatorio($medico->id) ? 1 : 0;
        $paciente = app(PacienteController::class)->crearPaciente(Request::create('/paciente', 'POST', [
            'nombre' => $d['nombre'],
            'apellido' => $d['apellido'],
            'dni' => $d['dni'],
            'terminos_condiciones' => 'on',
            'fecha_nacimiento' => $d['fecha_nacimiento'],
            'telefono' => $d['telefono'],
            'mail' => $d['mail'],
            'obraSociales' => $d['obra_social'],
            'numero_afiliado' => $d['numero_afiliado'],
            'plan' => $d['plan'],
            'domicilio' => $d['domicilio'],
            'localidad' => $d['localidad'],
            'medico_id' => (int) $medico->id,
            // Con el módulo 8 la web pregunta «¿Es afiliado obligatorio?»; acá no se pregunta: 2 = sin responder.
            'moduloAfiliadoObligatorio' => $moduloAfiliado,
            'radio1' => 2,
        ]));
        return (int) $paciente->id;
    }

    protected function confirmado(array $data, $medico, $consultorio, $fecha, $horario, $horario2, $confirmarReemplazo)
    {
        $turnoId = isset($data['turno_id']) ? (int) $data['turno_id'] : 0;
        $tc = $this->turnos();

        // Módulo 14: el paciente ya confirmó que se reemplazan sus turnos anteriores.
        if ($confirmarReemplazo && $turnoId > 0) {
            try {
                $tc->cancelarTurnosPreviosPorNuevo(TurnoRegistrado::find($turnoId));
            } catch (\Exception $e) {
                Log::error('API pública: cancelar turnos previos del turno ' . $turnoId . ': ' . $e->getMessage());
            }
        }

        $mailEnviado = false;
        if ((bool) config('publico.enviar_mail') && $turnoId > 0) {
            $turno = DB::table('turno_registrados')->where('id', $turnoId)->first();
            $mail = $turno !== null ? DB::table('pacientes')->where('id', $turno->paciente)->value('mail') : null;
            if ($mail && filter_var($mail, FILTER_VALIDATE_EMAIL)) {
                try {
                    $tc->enviarMailConfirmacion(Request::create('/enviar_mail_confirmacion', 'POST', ['turno_id' => $turnoId]));
                    $mailEnviado = true;
                } catch (\Exception $e) {
                    Log::error('API pública: mail de confirmación del turno ' . $turnoId . ': ' . $e->getMessage());
                }
            }
        }

        return [201, [
            'ok' => true,
            'estado' => 'confirmado',
            'turno' => [
                'id' => $turnoId,
                'fecha' => $fecha,
                'horario' => $horario,
                'horario2' => $horario2,
                'profesional' => ReservaPublicaReglas::nombreProfesional($medico->nombre, $medico->apellido),
                'consultorio' => [
                    'nombre' => $this->datosConsultorio($consultorio)['nombre'],
                    'direccion' => (string) $consultorio->direccion,
                    'telefono' => (string) $consultorio->telefono,
                ],
            ],
            'calendario' => [
                'google_url' => !empty($data['google_calendar_turno_url']) ? $data['google_calendar_turno_url'] : null,
                'ics_url' => $turnoId > 0 ? url('/calendar/turno/' . $turnoId) : null,
            ],
            'mail_enviado' => $mailEnviado,
        ]];
    }

    /** Turno con pago de reserva (módulo 12): como TurnoPagoController::iniciarPago, devuelve el link de Mercado Pago. */
    protected function iniciarPago($medicoId, $consultorioId, $pacienteId, $fecha, $horario, $tipo, $primerControl, $espNombre)
    {
        if (!(bool) config('publico.permitir_pago_mp')) {
            return $this->fallo(409, 'pago_no_configurado');
        }
        $svc = new TurnoPagoIntentService();
        $svc->expireStaleIntents();
        if ($svc->medicoPaymentBlockedReason($medicoId, 0, $pacienteId, $fecha)) {
            return $this->fallo(409, 'pago_no_configurado');
        }
        $resuelto = $svc->resolveReservaParaPaciente($medicoId, $pacienteId, 0, $fecha);
        if (!$resuelto['requires_payment']) {
            return $this->fallo(409, 'pago_no_configurado');
        }
        $dia = $this->agenda->diaSemana($fecha);
        if ($this->turnos()->validarTurnoLibre($medicoId, $consultorioId, $dia, $horario, $fecha)->count() > 0) {
            return $this->fallo(409, 'ocupado');
        }
        try {
            $r = $svc->createIntent([
                'paciente_id' => $pacienteId,
                'medico_id' => $medicoId,
                'consultorio_id' => $consultorioId,
                'dia' => $dia,
                'horario' => $horario,
                'fecha_turno' => $fecha,
                'primer_control' => $primerControl === 1 ? 'SI' : 'NO',
                'tipo_turno' => (int) $tipo,
                'especialidad' => $espNombre,
            ]);
        } catch (\Exception $e) {
            if (strpos($e->getMessage(), 'no está disponible') !== false) {
                return $this->fallo(409, 'ocupado');
            }
            Log::error('API pública: no se pudo iniciar el pago: ' . $e->getMessage());
            return $this->fallo(409, 'pago_no_configurado');
        }
        return [200, [
            'ok' => true,
            'estado' => 'requiere_pago',
            'pago' => [
                'url' => $r['init_point'],
                'importe' => (float) $resuelto['importe_reserva'],
                'vence_en_min' => self::PAGO_VENCE_MIN,
            ],
        ]];
    }
}
