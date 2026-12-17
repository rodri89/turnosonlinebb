<?php

namespace App\Services\Publico;

/**
 * Reglas de la API pública (`/api/publico/...`) sin base de datos (se prueban con phpunit en
 * tests/Unit/PublicoReservaReglasTest.php).
 *
 * La consulta a la base y la reserva en sí las hace ReservaPublicaService; acá queda lo que se puede decidir
 * con datos ya leídos: configuración, validación de los datos del paciente nuevo, rango de fechas, qué horario
 * está disponible, estado del paciente y cómo se traduce cada resultado a un código y un mensaje en español.
 *
 * Compatible con PHP 7.1 / Laravel 5.8.
 */
class ReservaPublicaReglas
{
    const PARTICULAR = 'PARTICULAR';
    const TIPO_TURNO_CONSULTA = 1;
    const TIPO_TURNO_VIDEOLLAMADA = 4;
    const ESPECIALIDAD_CARDIOLOGIA = 2;

    /** Mensajes para mostrar al paciente, por código de respuesta. */
    const MENSAJES = [
        'consultorio' => 'No encontramos el consultorio.',
        'medico' => 'No encontramos al profesional o no tiene turnos online.',
        'ocupado' => 'Ese horario ya fue tomado. Elegí otro horario.',
        'mismo_dia' => 'Ya tenés un turno con este profesional para ese día.',
        'un_turno_por_mes' => 'Este profesional permite un solo turno por mes y ya tenés uno en ese mes.',
        'turno_vigente' => 'Ya tenés un turno vigente con este profesional. Para sacar otro comunicate con el consultorio.',
        'reemplaza_turnos_previos' => 'Ya tenés turnos vigentes con este profesional. Si confirmás este turno, los anteriores se van a cancelar.',
        'cupo_primer_control' => 'No quedan lugares para primera consulta ese día. Probá con otra fecha.',
        'pago_no_configurado' => 'Este turno requiere un pago de reserva que no se puede hacer desde acá. Comunicate con el consultorio.',
        'paciente_no_habilitado' => 'No podés sacar turno online con este profesional. Comunicate con el consultorio.',
        'registro_pendiente' => 'Tu registro está pendiente de aprobación por el consultorio. Te van a avisar cuando esté activo.',
        'paciente_no_existe' => 'No encontramos un paciente con ese DNI. Completá tus datos como paciente nuevo.',
        'datos' => 'Revisá los datos ingresados.',
        'tipo_invalido' => 'El tipo de turno elegido no está disponible para este profesional.',
        'horario_no_disponible' => 'Ese día u horario no está disponible. Elegí otro.',
        'error' => 'No pudimos registrar el turno. Probá de nuevo en unos minutos o comunicate con el consultorio.',
    ];

    // ------------------------------------------------------------------
    // Configuración
    // ------------------------------------------------------------------

    /** "1, 2,x,3" -> [1, 2, 3] (enteros positivos, sin repetidos). */
    public static function parsearListaIds($valor)
    {
        $ids = [];
        foreach (explode(',', (string) $valor) as $parte) {
            $parte = trim($parte);
            if ($parte !== '' && ctype_digit($parte) && (int) $parte > 0) {
                $ids[(int) $parte] = (int) $parte;
            }
        }
        return array_values($ids);
    }

    /** Lista de orígenes separada por comas, sin espacios ni barra final. */
    public static function parsearOrigenes($valor)
    {
        $out = [];
        foreach (explode(',', (string) $valor) as $parte) {
            $parte = rtrim(trim($parte), '/');
            if ($parte !== '') {
                $out[] = $parte;
            }
        }
        return $out;
    }

    /** ¿El `Origin` del pedido está en la lista? Comparación exacta (esquema, host y puerto). */
    public static function origenPermitido($origen, array $permitidos)
    {
        $origen = (string) $origen;
        if ($origen === '' || $origen === 'null') {
            return false;
        }
        return in_array($origen, $permitidos, true);
    }

    /** Campo trampa `website`: un humano no lo ve, así que si viene con algo es un bot. */
    public static function esHoneypot($website)
    {
        return $website !== null && trim((string) $website) !== '';
    }

    // ------------------------------------------------------------------
    // Médico y catálogo
    // ------------------------------------------------------------------

    /** Misma regla que `GET /api/salud360/medicos/{id}/foto` (CatalogoController::fotoMedico). */
    public static function tieneFoto($foto)
    {
        $foto = trim((string) $foto);
        return !($foto === '' || $foto === 'medico_sin_foto.png' || strpos($foto, '..') !== false || strpos($foto, '/') !== false);
    }

    /**
     * Tipos de turno que se ofrecen: los habilitados del médico sin videollamada; si no tiene ninguno,
     * Consulta (igual que la web, que sigue con tipo 1).
     *
     * @param array $habilitados [{id, nombre}]
     */
    public static function tiposTurnoOfrecidos(array $habilitados)
    {
        $out = [];
        foreach ($habilitados as $t) {
            if ((int) $t['id'] !== self::TIPO_TURNO_VIDEOLLAMADA) {
                $out[] = ['id' => (int) $t['id'], 'nombre' => (string) $t['nombre']];
            }
        }
        return count($out) > 0 ? $out : [['id' => self::TIPO_TURNO_CONSULTA, 'nombre' => 'Consulta']];
    }

    /**
     * ¿Se acepta el tipo pedido? Tiene que estar entre los habilitados del médico (ids); si no tiene ninguno,
     * solo el 1. La videollamada nunca (fuera de esta versión).
     */
    public static function tipoTurnoValido($tipo, array $habilitados)
    {
        $tipo = (int) $tipo;
        if ($tipo < 1 || $tipo === self::TIPO_TURNO_VIDEOLLAMADA) {
            return false;
        }
        $ids = array_map('intval', $habilitados);
        if (count($ids) === 0) {
            return $tipo === self::TIPO_TURNO_CONSULTA;
        }
        return in_array($tipo, $ids, true);
    }

    // ------------------------------------------------------------------
    // Fechas y horarios
    // ------------------------------------------------------------------

    /** `Y-m-d` válido o null. */
    public static function fechaValida($fecha)
    {
        if (!is_string($fecha) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $fecha, $m)) {
            return null;
        }
        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $fecha : null;
    }

    public static function horarioValido($horario)
    {
        return is_string($horario) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $horario) === 1;
    }

    public static function sumarDias($fecha, $dias)
    {
        return date('Y-m-d', strtotime($fecha . ' ' . ($dias >= 0 ? '+' : '') . (int) $dias . ' days'));
    }

    /** Último día en que se puede sacar turno: hoy + ventana del médico (módulo 9). */
    public static function ventanaHasta($hoy, $ventanaDias)
    {
        return self::sumarDias($hoy, max(0, (int) $ventanaDias));
    }

    /** ¿La fecha está entre hoy y el final de la ventana? */
    public static function fechaEnVentana($fecha, $hoy, $ventanaDias)
    {
        return $fecha >= $hoy && $fecha <= self::ventanaHasta($hoy, $ventanaDias);
    }

    /**
     * Rango de `medicos/{id}/fechas`: desde (no antes de hoy) por `dias` días (1..max), recortado al final de la
     * ventana. Devuelve [desde, hasta] o null si el rango queda vacío.
     */
    public static function rangoFechas($desde, $dias, $hoy, $ventanaDias, $maxDias)
    {
        $desde = self::fechaValida($desde) ?: $hoy;
        if ($desde < $hoy) {
            $desde = $hoy;
        }
        $dias = (int) $dias;
        if ($dias < 1) {
            $dias = 31;
        }
        $dias = min($dias, max(1, (int) $maxDias));
        $hasta = self::sumarDias($desde, $dias - 1);
        $tope = self::ventanaHasta($hoy, $ventanaDias);
        if ($hasta > $tope) {
            $hasta = $tope;
        }
        return $desde <= $hasta ? [$desde, $hasta] : null;
    }

    /**
     * Filas de disponibilidad (salida de AgendaService::slots / slotsDobles ya pasada por
     * `aplicarMostrarDosPaciente`) -> horarios que el paciente puede reservar: [{horario, horario2}].
     * Usa la misma condición que la web (`libre` = 1 y `reserva_online` = 1) y, si la fecha es hoy, saca los
     * horarios que ya pasaron.
     *
     * @param array $filas  [{horario, [horario2], libre, [reserva_online]}]
     * @param bool  $dobles primer control doble (pares de horarios)
     */
    public static function horariosReservables(array $filas, $dobles, $fecha, $hoy, $horaActual)
    {
        $out = [];
        $vistos = [];
        foreach ($filas as $f) {
            if (!is_array($f) || !isset($f['horario'])) {
                continue;
            }
            $libre = isset($f['libre']) ? (int) $f['libre'] : 0;
            $ro = array_key_exists('reserva_online', $f) ? (int) $f['reserva_online'] : 1;
            if ($libre !== 1 || $ro !== 1) {
                continue;
            }
            $h = substr((string) $f['horario'], 0, 5);
            if ($fecha === $hoy && $h <= $horaActual) {
                continue;
            }
            $h2 = ($dobles && isset($f['horario2'])) ? substr((string) $f['horario2'], 0, 5) : null;
            $clave = $h . '|' . $h2;
            if (isset($vistos[$clave])) {
                continue;
            }
            $vistos[$clave] = true;
            $out[] = ['horario' => $h, 'horario2' => $h2];
        }
        usort($out, function ($a, $b) {
            return strcmp($a['horario'], $b['horario']);
        });
        return $out;
    }

    /**
     * Estado del horario pedido frente a la disponibilidad del día:
     *  - 'disponible': está entre los reservables (y, si es doble, con ese mismo segundo horario);
     *  - 'ocupado': el horario es de la agenda del día pero ya tiene turno (`libre` = 0);
     *  - 'inexistente': cualquier otro caso (no es de la agenda del día, ya pasó, está fuera del par que
     *    muestra «mostrar de a dos» o, en primer control doble, no es el par ofrecido).
     *
     * @param array $filas        todas las filas del día (libres y ocupadas)
     * @param array $reservables  salida de `horariosReservables`
     */
    public static function estadoHorario(array $filas, array $reservables, $horario, $horario2, $dobles)
    {
        foreach ($reservables as $r) {
            if ($r['horario'] === $horario && (!$dobles || $r['horario2'] === $horario2)) {
                return 'disponible';
            }
        }
        foreach ($filas as $f) {
            if (is_array($f) && isset($f['horario']) && substr((string) $f['horario'], 0, 5) === $horario
                && (isset($f['libre']) ? (int) $f['libre'] : 0) === 0) {
                return 'ocupado';
            }
        }
        return 'inexistente';
    }

    // ------------------------------------------------------------------
    // Paciente
    // ------------------------------------------------------------------

    /** DNI de 7 u 8 dígitos (se aceptan puntos y espacios) o null. */
    public static function normalizarDni($dni)
    {
        $dni = preg_replace('/[\s\.]/', '', (string) $dni);
        return preg_match('/^\d{7,8}$/', $dni) === 1 ? ltrim($dni, '0') : null;
    }

    /** Teléfono: solo dígitos, de 8 a 15 (se aceptan espacios, guiones, paréntesis y +). O null. */
    public static function normalizarTelefono($telefono)
    {
        $t = preg_replace('/[\s\-\(\)\+]/', '', (string) $telefono);
        return preg_match('/^\d{8,15}$/', $t) === 1 ? $t : null;
    }

    /**
     * Motivo por el que un paciente existente no puede reservar, o null si puede.
     *  - activo = 2: registro pendiente (módulo 1, falta que el consultorio lo active);
     *  - activo distinto de 1 o bloqueado con el médico (`medico_pacientes.bloqueado`): contactar al consultorio.
     */
    public static function motivoPacienteNoHabilitado($activo, $bloqueado)
    {
        if ((int) $activo === 2) {
            return 'registro_pendiente';
        }
        if ((int) $activo !== 1 || (int) $bloqueado === 1) {
            return 'contactar_consultorio';
        }
        return null;
    }

    /**
     * Valida los datos de un paciente nuevo. Devuelve [errores, datos normalizados]; errores es
     * {campo: [mensajes]} (vacío si está todo bien). Los campos van con el prefijo `paciente.` salvo `terminos`.
     *
     * @param array  $p                  el objeto `paciente` del pedido
     * @param bool   $terminos           `terminos` del pedido
     * @param array  $obrasSociales      nombres válidos (sin PARTICULAR)
     * @param bool   $afiliadoObligatorio módulo 8: número de afiliado obligatorio si no es PARTICULAR
     * @param string $hoy                Y-m-d
     */
    public static function validarPacienteNuevo(array $p, $terminos, array $obrasSociales, $afiliadoObligatorio, $hoy)
    {
        $e = [];
        $d = [];
        $txt = function ($k, $max = 191) use ($p) {
            return isset($p[$k]) && is_scalar($p[$k]) ? mb_substr(trim((string) $p[$k]), 0, $max) : '';
        };

        $d['dni'] = self::normalizarDni(isset($p['dni']) && is_scalar($p['dni']) ? $p['dni'] : '');
        if ($d['dni'] === null) {
            $e['paciente.dni'][] = 'Ingresá un DNI válido (7 u 8 números).';
        }
        foreach (['nombre' => 'el nombre', 'apellido' => 'el apellido'] as $k => $txtCampo) {
            $d[$k] = $txt($k, 100);
            if (mb_strlen($d[$k]) < 2) {
                $e['paciente.' . $k][] = 'Ingresá ' . $txtCampo . '.';
            }
        }
        $fn = $txt('fecha_nacimiento', 10);
        $d['fecha_nacimiento'] = self::fechaValida($fn);
        if ($d['fecha_nacimiento'] === null || $d['fecha_nacimiento'] >= $hoy || $d['fecha_nacimiento'] < '1900-01-01') {
            $e['paciente.fecha_nacimiento'][] = 'Ingresá una fecha de nacimiento válida.';
        }
        $d['telefono'] = self::normalizarTelefono($txt('telefono', 30));
        if ($d['telefono'] === null) {
            $e['paciente.telefono'][] = 'Ingresá un teléfono válido, solo números con característica (ej: 2915050050).';
        }
        $d['mail'] = $txt('mail', 191);
        if (filter_var($d['mail'], FILTER_VALIDATE_EMAIL) === false) {
            $e['paciente.mail'][] = 'Ingresá un mail válido.';
        }
        $d['localidad'] = $txt('localidad', 191);
        $d['domicilio'] = $txt('domicilio', 191);
        if ($d['localidad'] === '') {
            $e['paciente.localidad'][] = 'Ingresá la localidad.';
        }
        if ($d['domicilio'] === '') {
            $e['paciente.domicilio'][] = 'Ingresá el domicilio.';
        }

        $os = $txt('obra_social', 191);
        if ($os === '' || strcasecmp($os, self::PARTICULAR) === 0) {
            $d['obra_social'] = self::PARTICULAR;
        } else {
            $d['obra_social'] = null;
            foreach ($obrasSociales as $nombre) {
                if (strcasecmp(trim((string) $nombre), $os) === 0) {
                    $d['obra_social'] = (string) $nombre;
                    break;
                }
            }
            if ($d['obra_social'] === null) {
                $e['paciente.obra_social'][] = 'Elegí una obra social de la lista o PARTICULAR.';
            }
        }
        $d['numero_afiliado'] = $txt('numero_afiliado', 191);
        $d['plan'] = $txt('plan', 191);
        if ($afiliadoObligatorio && $d['obra_social'] !== null && $d['obra_social'] !== self::PARTICULAR && $d['numero_afiliado'] === '') {
            $e['paciente.numero_afiliado'][] = 'Ingresá el número de afiliado.';
        }
        if ($terminos !== true) {
            $e['terminos'][] = 'Tenés que aceptar los términos y condiciones.';
        }
        return [$e, $d];
    }

    // ------------------------------------------------------------------
    // Reglas que la web solo controla en el navegador
    // ------------------------------------------------------------------

    /** Módulo 4: un turno por mes. `$cantidadMes` = turnos activos del paciente con el médico en ese mes. */
    public static function superaUnTurnoPorMes($modulo4Activo, $cantidadMes)
    {
        return (bool) $modulo4Activo && (int) $cantidadMes > 0;
    }

    /** Módulo 14: si tiene turnos vigentes con el médico, hay que confirmar que se reemplazan. */
    public static function requiereConfirmarReemplazo($modulo14Activo, $cantidadPrevios, $confirmado)
    {
        return (bool) $modulo14Activo && (int) $cantidadPrevios > 0 && $confirmado !== true;
    }

    // ------------------------------------------------------------------
    // Resultado de la reserva
    // ------------------------------------------------------------------

    /**
     * `turnoRegistrado` de TurnoController::registrarTurno / registrarTurnoPrimerControl -> estado de la API.
     * '1' confirmado, '0' ocupado, '2' mismo_dia, '5' turno_vigente, '6' requiere_pago; cualquier otro, error.
     */
    public static function estadoDesdeCodigoRegistro($codigo)
    {
        switch ((string) $codigo) {
            case '1':
                return 'confirmado';
            case '0':
                return 'ocupado';
            case '2':
                return 'mismo_dia';
            case '5':
                return 'turno_vigente';
            case '6':
                return 'requiere_pago';
            default:
                return 'error';
        }
    }

    public static function mensaje($codigo)
    {
        return isset(self::MENSAJES[$codigo]) ? self::MENSAJES[$codigo] : self::MENSAJES['error'];
    }

    /** "Nombre Apellido" para mostrar. */
    public static function nombreProfesional($nombre, $apellido)
    {
        return trim(trim((string) $nombre) . ' ' . trim((string) $apellido));
    }
}
