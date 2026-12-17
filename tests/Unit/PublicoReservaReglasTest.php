<?php

namespace Tests\Unit;

use App\Services\Publico\ReservaPublicaReglas;
use PHPUnit\Framework\TestCase;

/**
 * Reglas de la API pública (`/api/publico/...`) sin base de datos.
 *
 * La lectura de la base y la reserva en sí (ReservaPublicaService) se prueban con curl contra la copia local
 * (ver md/API_PUBLICA.md).
 */
class PublicoReservaReglasTest extends TestCase
{
    // ------------------------------------------------------------------
    // Configuración y CORS
    // ------------------------------------------------------------------

    public function testParsearListaIdsIgnoraBasuraYRepetidos()
    {
        $this->assertSame([16, 3], ReservaPublicaReglas::parsearListaIds(' 16, 3,x,,0,-2,16 '));
        $this->assertSame([], ReservaPublicaReglas::parsearListaIds(''));
        $this->assertSame([], ReservaPublicaReglas::parsearListaIds(null));
    }

    public function testOrigenPermitidoEsComparacionExacta()
    {
        $lista = ReservaPublicaReglas::parsearOrigenes('https://espaciomoreno.com/, https://www.espaciomoreno.com,http://localhost:5173');
        $this->assertSame(['https://espaciomoreno.com', 'https://www.espaciomoreno.com', 'http://localhost:5173'], $lista);
        $this->assertTrue(ReservaPublicaReglas::origenPermitido('https://espaciomoreno.com', $lista));
        $this->assertTrue(ReservaPublicaReglas::origenPermitido('http://localhost:5173', $lista));
        $this->assertFalse(ReservaPublicaReglas::origenPermitido('http://espaciomoreno.com', $lista));
        $this->assertFalse(ReservaPublicaReglas::origenPermitido('https://espaciomoreno.com.evil.com', $lista));
        $this->assertFalse(ReservaPublicaReglas::origenPermitido('http://localhost:5174', $lista));
        $this->assertFalse(ReservaPublicaReglas::origenPermitido('', $lista));
        $this->assertFalse(ReservaPublicaReglas::origenPermitido('null', $lista));
    }

    public function testHoneypot()
    {
        $this->assertFalse(ReservaPublicaReglas::esHoneypot(null));
        $this->assertFalse(ReservaPublicaReglas::esHoneypot(''));
        $this->assertFalse(ReservaPublicaReglas::esHoneypot('   '));
        $this->assertTrue(ReservaPublicaReglas::esHoneypot('http://spam.example'));
    }

    // ------------------------------------------------------------------
    // Médico y tipos de turno
    // ------------------------------------------------------------------

    public function testTieneFotoMismaReglaQueLaFotoPublica()
    {
        $this->assertTrue(ReservaPublicaReglas::tieneFoto('lucas_gili.png1572119034.png'));
        $this->assertFalse(ReservaPublicaReglas::tieneFoto(''));
        $this->assertFalse(ReservaPublicaReglas::tieneFoto(null));
        $this->assertFalse(ReservaPublicaReglas::tieneFoto('medico_sin_foto.png'));
        $this->assertFalse(ReservaPublicaReglas::tieneFoto('../.env'));
        $this->assertFalse(ReservaPublicaReglas::tieneFoto('a/b.png'));
    }

    public function testTiposOfrecidosSinVideollamadaYConConsultaPorDefecto()
    {
        $this->assertSame([['id' => 1, 'nombre' => 'Consulta']], ReservaPublicaReglas::tiposTurnoOfrecidos([]));
        $this->assertSame([['id' => 1, 'nombre' => 'Consulta']], ReservaPublicaReglas::tiposTurnoOfrecidos([['id' => 4, 'nombre' => 'Videollamada']]));
        $this->assertSame(
            [['id' => 1, 'nombre' => 'Consulta'], ['id' => 24, 'nombre' => 'Deportología']],
            ReservaPublicaReglas::tiposTurnoOfrecidos([['id' => 1, 'nombre' => 'Consulta'], ['id' => 4, 'nombre' => 'Videollamada'], ['id' => '24', 'nombre' => 'Deportología']])
        );
    }

    public function testTipoTurnoValido()
    {
        // Sin tipos configurados solo vale Consulta.
        $this->assertTrue(ReservaPublicaReglas::tipoTurnoValido(1, []));
        $this->assertFalse(ReservaPublicaReglas::tipoTurnoValido(24, []));
        // Con tipos: tiene que estar habilitado.
        $this->assertTrue(ReservaPublicaReglas::tipoTurnoValido('24', [1, 24]));
        $this->assertFalse(ReservaPublicaReglas::tipoTurnoValido(1, [24]));
        // Videollamada y valores inválidos nunca.
        $this->assertFalse(ReservaPublicaReglas::tipoTurnoValido(4, [1, 4]));
        $this->assertFalse(ReservaPublicaReglas::tipoTurnoValido(0, []));
        $this->assertFalse(ReservaPublicaReglas::tipoTurnoValido(-1, [1]));
    }

    // ------------------------------------------------------------------
    // Fechas
    // ------------------------------------------------------------------

    public function testFechaYHorarioValidos()
    {
        $this->assertSame('2026-12-15', ReservaPublicaReglas::fechaValida('2026-12-15'));
        $this->assertNull(ReservaPublicaReglas::fechaValida('2026-02-30'));
        $this->assertNull(ReservaPublicaReglas::fechaValida('15/12/2026'));
        $this->assertNull(ReservaPublicaReglas::fechaValida(null));
        $this->assertTrue(ReservaPublicaReglas::horarioValido('09:20'));
        $this->assertFalse(ReservaPublicaReglas::horarioValido('9:20'));
        $this->assertFalse(ReservaPublicaReglas::horarioValido('24:00'));
        $this->assertFalse(ReservaPublicaReglas::horarioValido(null));
    }

    public function testFechaEnVentana()
    {
        $this->assertTrue(ReservaPublicaReglas::fechaEnVentana('2026-12-12', '2026-12-12', 30));
        $this->assertTrue(ReservaPublicaReglas::fechaEnVentana('2027-01-11', '2026-12-12', 30));
        $this->assertFalse(ReservaPublicaReglas::fechaEnVentana('2027-01-12', '2026-12-12', 30));
        $this->assertFalse(ReservaPublicaReglas::fechaEnVentana('2026-12-11', '2026-12-12', 30));
    }

    public function testRangoFechasArrancaHoyYSeRecortaALaVentanaYAlMaximo()
    {
        $hoy = '2026-12-12';
        // Por defecto: desde hoy, 31 días.
        $this->assertSame(['2026-12-12', '2027-01-11'], ReservaPublicaReglas::rangoFechas(null, null, $hoy, 180, 62));
        // Un desde en el pasado arranca hoy.
        $this->assertSame(['2026-12-12', '2026-12-18'], ReservaPublicaReglas::rangoFechas('2026-01-01', 7, $hoy, 180, 62));
        // No más de max días.
        $this->assertSame(['2026-12-12', '2027-02-11'], ReservaPublicaReglas::rangoFechas($hoy, 500, $hoy, 180, 62));
        // No más allá de la ventana.
        $this->assertSame(['2026-12-12', '2026-12-22'], ReservaPublicaReglas::rangoFechas($hoy, 31, $hoy, 10, 62));
        // Rango que empieza después de la ventana: vacío.
        $this->assertNull(ReservaPublicaReglas::rangoFechas('2027-03-01', 31, $hoy, 10, 62));
    }

    // ------------------------------------------------------------------
    // Horarios
    // ------------------------------------------------------------------

    public function testHorariosReservablesUsaLibreYReservaOnlineYSacaLosPasados()
    {
        $filas = [
            ['horario' => '10:00', 'libre' => 1, 'reserva_online' => 1],
            ['horario' => '09:00', 'libre' => 1, 'reserva_online' => 1],
            ['horario' => '09:20', 'libre' => 0, 'reserva_online' => 1],
            ['horario' => '09:40', 'libre' => 1, 'reserva_online' => 0],
            ['horario' => '11:00', 'libre' => 1],
        ];
        $this->assertSame(
            [['horario' => '09:00', 'horario2' => null], ['horario' => '10:00', 'horario2' => null], ['horario' => '11:00', 'horario2' => null]],
            ReservaPublicaReglas::horariosReservables($filas, false, '2026-12-15', '2026-12-12', '23:00')
        );
        // Hoy: los que ya pasaron (o son ahora) no.
        $this->assertSame(
            [['horario' => '11:00', 'horario2' => null]],
            ReservaPublicaReglas::horariosReservables($filas, false, '2026-12-12', '2026-12-12', '10:00')
        );
    }

    public function testHorariosReservablesDobles()
    {
        $filas = [
            ['horario' => '09:00', 'horario2' => '09:20', 'libre' => 1, 'reserva_online' => 1],
            ['horario' => '09:20', 'horario2' => '09:20', 'libre' => 0, 'reserva_online' => 1],
        ];
        $this->assertSame(
            [['horario' => '09:00', 'horario2' => '09:20']],
            ReservaPublicaReglas::horariosReservables($filas, true, '2026-12-15', '2026-12-12', '08:00')
        );
    }

    public function testEstadoHorario()
    {
        $filas = [
            ['horario' => '09:00', 'libre' => 1, 'reserva_online' => 1],
            ['horario' => '09:20', 'libre' => 0, 'reserva_online' => 1],
        ];
        $reservables = ReservaPublicaReglas::horariosReservables($filas, false, '2026-12-15', '2026-12-12', '08:00');
        $this->assertSame('disponible', ReservaPublicaReglas::estadoHorario($filas, $reservables, '09:00', null, false));
        $this->assertSame('ocupado', ReservaPublicaReglas::estadoHorario($filas, $reservables, '09:20', null, false));
        $this->assertSame('inexistente', ReservaPublicaReglas::estadoHorario($filas, $reservables, '13:00', null, false));

        $dobles = [['horario' => '09:00', 'horario2' => '09:20', 'libre' => 1]];
        $resD = ReservaPublicaReglas::horariosReservables($dobles, true, '2026-12-15', '2026-12-12', '08:00');
        $this->assertSame('disponible', ReservaPublicaReglas::estadoHorario($dobles, $resD, '09:00', '09:20', true));
        // Mismo primer horario con otro par: no es el que se ofreció.
        $this->assertSame('inexistente', ReservaPublicaReglas::estadoHorario($dobles, $resD, '09:00', '09:40', true));
    }

    public function testEstadoHorarioLibrePeroNoReservableNoEsOcupado()
    {
        // «Mostrar de a dos»: libre pero fuera de la ventana; o un horario de hoy que ya pasó.
        $filas = [
            ['horario' => '09:00', 'libre' => 1, 'reserva_online' => 1],
            ['horario' => '09:30', 'libre' => 1, 'reserva_online' => 0],
        ];
        $res = ReservaPublicaReglas::horariosReservables($filas, false, '2026-12-12', '2026-12-12', '09:10');
        $this->assertSame('inexistente', ReservaPublicaReglas::estadoHorario($filas, $res, '09:30', null, false));
        $this->assertSame('inexistente', ReservaPublicaReglas::estadoHorario($filas, $res, '09:00', null, false));
    }

    // ------------------------------------------------------------------
    // Paciente
    // ------------------------------------------------------------------

    public function testNormalizarDniYTelefono()
    {
        $this->assertSame('30123456', ReservaPublicaReglas::normalizarDni('30.123.456'));
        $this->assertSame('1234567', ReservaPublicaReglas::normalizarDni(1234567));
        $this->assertNull(ReservaPublicaReglas::normalizarDni('99999'));
        $this->assertNull(ReservaPublicaReglas::normalizarDni('123456789'));
        $this->assertNull(ReservaPublicaReglas::normalizarDni('12a45678'));
        $this->assertSame('2915050050', ReservaPublicaReglas::normalizarTelefono('(291) 505-0050'));
        $this->assertSame('5492915050050', ReservaPublicaReglas::normalizarTelefono('+54 9 291 505 0050'));
        $this->assertNull(ReservaPublicaReglas::normalizarTelefono('1234'));
        $this->assertNull(ReservaPublicaReglas::normalizarTelefono('291abc5050'));
    }

    public function testMotivoPacienteNoHabilitado()
    {
        $this->assertNull(ReservaPublicaReglas::motivoPacienteNoHabilitado(1, 0));
        $this->assertSame('registro_pendiente', ReservaPublicaReglas::motivoPacienteNoHabilitado(2, 0));
        $this->assertSame('contactar_consultorio', ReservaPublicaReglas::motivoPacienteNoHabilitado(0, 0));
        $this->assertSame('contactar_consultorio', ReservaPublicaReglas::motivoPacienteNoHabilitado(1, 1));
    }

    private function pacienteValido(array $cambios = [])
    {
        return array_merge([
            'modo' => 'nuevo',
            'dni' => '30123456',
            'nombre' => 'Ana',
            'apellido' => 'Pérez',
            'fecha_nacimiento' => '1990-05-20',
            'telefono' => '2915050050',
            'localidad' => 'Bahía Blanca',
            'domicilio' => 'Moreno 291',
            'mail' => 'ana@example.com',
            'obra_social' => 'OSDE',
            'numero_afiliado' => '123',
            'plan' => '210',
        ], $cambios);
    }

    public function testPacienteNuevoValido()
    {
        list($e, $d) = ReservaPublicaReglas::validarPacienteNuevo($this->pacienteValido(), true, ['OSDE', 'IOMA'], true, '2026-12-12');
        $this->assertSame([], $e);
        $this->assertSame('30123456', $d['dni']);
        $this->assertSame('OSDE', $d['obra_social']);
    }

    public function testPacienteNuevoObraSocialDeLaListaOParticular()
    {
        list($e, $d) = ReservaPublicaReglas::validarPacienteNuevo($this->pacienteValido(['obra_social' => 'osde']), true, ['OSDE'], false, '2026-12-12');
        $this->assertSame([], $e);
        $this->assertSame('OSDE', $d['obra_social']);

        list($e, $d) = ReservaPublicaReglas::validarPacienteNuevo($this->pacienteValido(['obra_social' => '', 'numero_afiliado' => '']), true, ['OSDE'], true, '2026-12-12');
        $this->assertSame([], $e);
        $this->assertSame('PARTICULAR', $d['obra_social']);

        list($e) = ReservaPublicaReglas::validarPacienteNuevo($this->pacienteValido(['obra_social' => 'INVENTADA']), true, ['OSDE'], false, '2026-12-12');
        $this->assertArrayHasKey('paciente.obra_social', $e);
    }

    public function testPacienteNuevoNumeroAfiliadoSoloConModulo8()
    {
        list($e) = ReservaPublicaReglas::validarPacienteNuevo($this->pacienteValido(['numero_afiliado' => '']), true, ['OSDE'], true, '2026-12-12');
        $this->assertArrayHasKey('paciente.numero_afiliado', $e);
        list($e) = ReservaPublicaReglas::validarPacienteNuevo($this->pacienteValido(['numero_afiliado' => '']), true, ['OSDE'], false, '2026-12-12');
        $this->assertSame([], $e);
    }

    public function testPacienteNuevoCamposInvalidos()
    {
        list($e) = ReservaPublicaReglas::validarPacienteNuevo([
            'dni' => '12', 'nombre' => 'A', 'apellido' => '', 'fecha_nacimiento' => '2026-12-12',
            'telefono' => '12', 'mail' => 'no-es-mail', 'localidad' => '', 'domicilio' => '',
        ], false, [], false, '2026-12-12');
        foreach (['paciente.dni', 'paciente.nombre', 'paciente.apellido', 'paciente.fecha_nacimiento', 'paciente.telefono',
                     'paciente.mail', 'paciente.localidad', 'paciente.domicilio', 'terminos'] as $campo) {
            $this->assertArrayHasKey($campo, $e, $campo);
        }
    }

    public function testPacienteNuevoTerminosTienenQueSerTrue()
    {
        list($e) = ReservaPublicaReglas::validarPacienteNuevo($this->pacienteValido(), 'true', ['OSDE'], false, '2026-12-12');
        $this->assertArrayHasKey('terminos', $e);
    }

    // ------------------------------------------------------------------
    // Módulos 4 y 14
    // ------------------------------------------------------------------

    public function testUnTurnoPorMes()
    {
        $this->assertTrue(ReservaPublicaReglas::superaUnTurnoPorMes(1, 1));
        $this->assertFalse(ReservaPublicaReglas::superaUnTurnoPorMes(1, 0));
        $this->assertFalse(ReservaPublicaReglas::superaUnTurnoPorMes(0, 3));
    }

    public function testReemplazoDeTurnosPreviosPideConfirmacion()
    {
        $this->assertTrue(ReservaPublicaReglas::requiereConfirmarReemplazo(1, 2, false));
        $this->assertFalse(ReservaPublicaReglas::requiereConfirmarReemplazo(1, 2, true));
        $this->assertFalse(ReservaPublicaReglas::requiereConfirmarReemplazo(1, 0, false));
        $this->assertFalse(ReservaPublicaReglas::requiereConfirmarReemplazo(0, 2, false));
    }

    // ------------------------------------------------------------------
    // Resultado
    // ------------------------------------------------------------------

    public function testCodigosDeRegistrarTurno()
    {
        $this->assertSame('confirmado', ReservaPublicaReglas::estadoDesdeCodigoRegistro('1'));
        $this->assertSame('ocupado', ReservaPublicaReglas::estadoDesdeCodigoRegistro('0'));
        $this->assertSame('mismo_dia', ReservaPublicaReglas::estadoDesdeCodigoRegistro(2));
        $this->assertSame('turno_vigente', ReservaPublicaReglas::estadoDesdeCodigoRegistro('5'));
        $this->assertSame('requiere_pago', ReservaPublicaReglas::estadoDesdeCodigoRegistro('6'));
        $this->assertSame('error', ReservaPublicaReglas::estadoDesdeCodigoRegistro('3'));
        $this->assertSame('error', ReservaPublicaReglas::estadoDesdeCodigoRegistro(null));
    }

    public function testTodoCodigoDeErrorTieneMensajeEnEspanol()
    {
        $codigos = ['consultorio', 'medico', 'ocupado', 'mismo_dia', 'un_turno_por_mes', 'turno_vigente', 'reemplaza_turnos_previos',
            'cupo_primer_control', 'pago_no_configurado', 'paciente_no_habilitado', 'registro_pendiente', 'paciente_no_existe',
            'datos', 'tipo_invalido', 'horario_no_disponible', 'error'];
        foreach ($codigos as $c) {
            $this->assertArrayHasKey($c, ReservaPublicaReglas::MENSAJES, $c);
            $this->assertNotSame('', ReservaPublicaReglas::mensaje($c));
        }
        $this->assertSame(ReservaPublicaReglas::MENSAJES['error'], ReservaPublicaReglas::mensaje('desconocido'));
    }
}
