<?php

namespace Tests\Unit;

use App\Services\Salud360\ConsultoriosReglas;
use PHPUnit\Framework\TestCase;

/**
 * Reglas de los consultorios del panel del administrador (spec 007, RF-35 a RF-43), sin base de datos: el teléfono, la
 * validación del alta (con el largo real de las columnas), crear / reactivar / duplicado y si se puede desactivar.
 *
 * Los casos con la base (403, 409 con_turnos, 404, conteos) se prueban con curl contra la copia local; ver
 * md/API_SALUD360.md.
 */
class Salud360ConsultoriosReglasTest extends TestCase
{
    private function cuerpo(array $cambios = [])
    {
        return array_merge(['nombre' => 'Consultorio Prueba', 'direccion' => 'Calle Inventada 123', 'telefono' => '291 455-0000'], $cambios);
    }

    private function validar(array $cuerpo, $nombre = 150, $direccion = 191)
    {
        return ConsultoriosReglas::validarAlta($cuerpo, $nombre, $direccion);
    }

    // ------------------------------------------------------------------
    // Teléfono
    // ------------------------------------------------------------------

    /** @dataProvider telefonosValidos */
    public function testElTelefonoSeLimpiaDeEspaciosGuionesYParentesis($escrito, $guardado)
    {
        $this->assertSame($guardado, ConsultoriosReglas::limpiarTelefono($escrito));
    }

    public function telefonosValidos()
    {
        return [
            'con espacios y guion' => ['291 455-0000', '2914550000'],
            'con paréntesis' => ['(0291) 455 0000', '02914550000'],
            'solo dígitos' => ['2914550000', '2914550000'],
            'número JSON' => [2914550000, '2914550000'],
            '15 dígitos' => ['123456789012345', '123456789012345'],
            'espacios en los extremos' => ['  2914550000  ', '2914550000'],
        ];
    }

    /** @dataProvider telefonosInvalidos */
    public function testUnTelefonoConOtraCosaQueDigitosNoSirve($escrito)
    {
        $this->assertNull(ConsultoriosReglas::limpiarTelefono($escrito));
    }

    public function telefonosInvalidos()
    {
        return [
            'letras' => ['291-ABC'],
            'más' => ['+54 291 4550000'],
            'punto' => ['291.4550000'],
            '16 dígitos' => ['1234567890123456'],
            'vacío' => [''],
            'solo separadores' => [' - () '],
            'null' => [null],
            'decimal' => [291.5],
            'negativo' => [-291],
            'lista' => [['291']],
        ];
    }

    public function testQuinceDigitosEntranEnUnBigint()
    {
        // bigint con signo: hasta 9223372036854775807 (19 dígitos). 15 nueves entran con margen.
        $this->assertSame(15, ConsultoriosReglas::MAXIMO_DIGITOS_TELEFONO);
        $this->assertTrue((int) ConsultoriosReglas::limpiarTelefono('999999999999999') <= PHP_INT_MAX);
        $this->assertSame('999999999999999', (string) (int) ConsultoriosReglas::limpiarTelefono('999999999999999'));
    }

    // ------------------------------------------------------------------
    // Validación del alta (largo real de las columnas)
    // ------------------------------------------------------------------

    public function testUnAltaValidaDevuelveLosDatosComoSeGuardan()
    {
        $this->assertSame(
            ['nombre' => 'Consultorio Prueba', 'direccion' => 'Calle Inventada 123', 'telefono' => '2914550000'],
            $this->validar($this->cuerpo(['nombre' => '  Consultorio   Prueba ', 'direccion' => ' Calle  Inventada 123 ']))
        );
    }

    /** @dataProvider faltantes */
    public function testCadaCampoEsObligatorio($campo, $valor, $texto)
    {
        $cuerpo = $this->cuerpo();
        if ($valor === '__falta__') {
            unset($cuerpo[$campo]);
        } else {
            $cuerpo[$campo] = $valor;
        }
        $r = $this->validar($cuerpo);
        $this->assertSame('datos_invalidos', $r['error']);
        $this->assertStringContainsString($texto, $r['mensaje']);
    }

    public function faltantes()
    {
        return [
            'sin nombre' => ['nombre', '__falta__', 'nombre'],
            'nombre en blanco' => ['nombre', '   ', 'nombre'],
            'sin dirección' => ['direccion', '__falta__', 'dirección'],
            'dirección no texto' => ['direccion', 123, 'dirección'],
            'sin teléfono' => ['telefono', '__falta__', 'teléfono'],
            'teléfono vacío' => ['telefono', '', 'teléfono'],
        ];
    }

    public function testElTelefonoConLetrasTieneSuAviso()
    {
        $r = $this->validar($this->cuerpo(['telefono' => '291-ABC']));
        $this->assertSame(['error' => 'datos_invalidos', 'mensaje' => 'El teléfono tiene que tener solo números (hasta 15).'], $r);
    }

    public function testLosLargosSonLosDeLasColumnas()
    {
        $this->assertSame(['nombre' => str_repeat('ó', 150)], array_intersect_key($this->validar($this->cuerpo(['nombre' => str_repeat('ó', 150)])), ['nombre' => 1]));
        $r = $this->validar($this->cuerpo(['nombre' => str_repeat('ó', 151)]));
        $this->assertSame('datos_invalidos', $r['error']);
        $this->assertStringContainsString('nombre del consultorio puede tener hasta 150 caracteres', $r['mensaje']);
        $r = $this->validar($this->cuerpo(['direccion' => str_repeat('a', 192)]));
        $this->assertStringContainsString('dirección puede tener hasta 191 caracteres', $r['mensaje']);
        $this->assertArrayNotHasKey('error', $this->validar($this->cuerpo(['direccion' => str_repeat('a', 191)])));
    }

    public function testElMaximoEfectivo()
    {
        $this->assertSame(150, ConsultoriosReglas::LARGO_NOMBRE_CONOCIDO);
        $this->assertSame(191, ConsultoriosReglas::LARGO_DIRECCION_CONOCIDO);
        $this->assertSame(150, ConsultoriosReglas::maximoEfectivo(150, ConsultoriosReglas::LARGO_NOMBRE_CONOCIDO));
        $this->assertSame(150, ConsultoriosReglas::maximoEfectivo(null, ConsultoriosReglas::LARGO_NOMBRE_CONOCIDO));
        $this->assertSame(191, ConsultoriosReglas::maximoEfectivo('x', ConsultoriosReglas::LARGO_DIRECCION_CONOCIDO));
        // Una columna más larga no sube el tope de la spec (255).
        $this->assertSame(255, ConsultoriosReglas::maximoEfectivo(1000, 150));
    }

    // ------------------------------------------------------------------
    // Crear / reactivar / duplicado (nombre normalizado de EspecialidadesReglas)
    // ------------------------------------------------------------------

    private function existentes()
    {
        return [
            (object) ['id' => 1, 'nombre' => null, 'activo' => 1],
            (object) ['id' => 3, 'nombre' => 'Donado 433', 'activo' => 1],
            (object) ['id' => 8, 'nombre' => 'Donado 433', 'activo' => 1],
            (object) ['id' => 9, 'nombre' => 'Rincón 615', 'activo' => 0],
        ];
    }

    public function testDecidirAlta()
    {
        $this->assertSame(['accion' => 'crear'], ConsultoriosReglas::decidirAlta('Estomba 366', $this->existentes()));
        $this->assertSame(['accion' => 'duplicado', 'id' => 3, 'nombre' => 'Donado 433'], ConsultoriosReglas::decidirAlta('DONADO  433', $this->existentes()));
        $this->assertSame(['accion' => 'reactivar', 'id' => 9, 'nombre' => 'Rincón 615'], ConsultoriosReglas::decidirAlta('rincon 615', $this->existentes()));
    }

    public function testUnConsultorioSinNombreNoCoincideConNada()
    {
        $this->assertSame(['accion' => 'crear'], ConsultoriosReglas::decidirAlta('Nuevo', [(object) ['id' => 1, 'nombre' => null, 'activo' => 0]]));
    }

    // ------------------------------------------------------------------
    // Desactivar
    // ------------------------------------------------------------------

    public function testSoloSeDesactivaSinTurnosPorDelante()
    {
        $this->assertTrue(ConsultoriosReglas::puedeDesactivar(0));
        $this->assertTrue(ConsultoriosReglas::puedeDesactivar('0'));
        $this->assertFalse(ConsultoriosReglas::puedeDesactivar(1));
        $this->assertFalse(ConsultoriosReglas::puedeDesactivar('12'));
    }

    public function testElRechazoConTurnosDiceLaCantidad()
    {
        $this->assertSame(
            '«Donado 433» tiene 3 turnos por delante: no se puede desactivar hasta que no tenga turnos pendientes.',
            ConsultoriosReglas::mensajeConTurnos('Donado 433', 3)
        );
    }

    public function testElActivoTieneQueSerUnBooleano()
    {
        $this->assertSame(['activo' => false], ConsultoriosReglas::validarActivo(['activo' => false]));
        $this->assertSame('datos_invalidos', ConsultoriosReglas::validarActivo(['activo' => 0])['error']);
    }

    public function testElAvisoDelEstadoQueQuedo()
    {
        $this->assertSame('Consultorio «Donado 433» desactivado en turnos.', ConsultoriosReglas::avisoDeEstado('Donado 433', 0));
        $this->assertSame('Consultorio «Donado 433» activado en turnos.', ConsultoriosReglas::avisoDeEstado('Donado 433', 1));
    }

    // ------------------------------------------------------------------
    // Fila del catálogo del administrador
    // ------------------------------------------------------------------

    public function testLaFilaDelCatalogo()
    {
        $c = (object) ['id' => '3', 'nombre' => 'Donado 433', 'direccion' => 'Donado 433', 'telefono' => 2914550000, 'activo' => '1', 'foto' => 'x.png', 'config' => null];
        $this->assertSame(
            ['id' => 3, 'nombre' => 'Donado 433', 'direccion' => 'Donado 433', 'telefono' => '2914550000', 'activo' => 1,
             'medicos_activos' => 2, 'secretarias_activas' => 1, 'turnos_por_delante' => 7, 'foto' => 'x.png', 'config' => null],
            ConsultoriosReglas::fila($c, 2, '1', 7)
        );
        // Sin nombre (consultorios viejos): texto vacío, no null.
        $sinNombre = ConsultoriosReglas::fila((object) ['id' => 1, 'nombre' => null, 'direccion' => 'X', 'telefono' => 0, 'activo' => 0], null, null, null);
        $this->assertSame('', $sinNombre['nombre']);
        $this->assertSame(0, $sinNombre['activo']);
        $this->assertSame(0, $sinNombre['turnos_por_delante']);
    }

    // ------------------------------------------------------------------
    // Foto y estilo en los catálogos (spec 010 de Salud 360, RF-50)
    // ------------------------------------------------------------------

    public function testLaFilaDelCatalogoTraeLaFotoYElEstilo()
    {
        $c = (object) ['id' => 3, 'nombre' => 'A', 'direccion' => 'B', 'telefono' => 1, 'activo' => 1,
            'foto' => 'c3_1766400000_ab.png', 'config' => '{"color_primario":"#000000"}'];

        $fila = ConsultoriosReglas::fila($c, 0, 0, 0);

        $this->assertSame('c3_1766400000_ab.png', $fila['foto']);
        $this->assertSame('{"color_primario":"#000000"}', json_encode($fila['config']));
    }

    public function testLaFilaSiempreTraeConfigAunqueSeaNull()
    {
        // Sin la clave `config` la app conserva lo guardado (servidor viejo): por eso tiene que venir siempre.
        $fila = ConsultoriosReglas::fila((object) ['id' => 1, 'nombre' => 'A', 'direccion' => 'B', 'telefono' => 1, 'activo' => 1], 0, 0, 0);

        $this->assertArrayHasKey('config', $fila);
        $this->assertNull($fila['config']);
        $this->assertArrayHasKey('foto', $fila);
        $this->assertNull($fila['foto']);
        $this->assertContains('"config":null', json_encode($fila));
    }

    public function testLaFilaConConfigRotaTraeUnObjetoVacio()
    {
        $fila = ConsultoriosReglas::fila((object) ['id' => 1, 'nombre' => 'A', 'direccion' => 'B', 'telefono' => 1, 'activo' => 1, 'config' => '{roto'], 0, 0, 0);

        $this->assertContains('"config":{}', json_encode($fila));
    }

    public function testElConsultorioDelCatalogoComun()
    {
        $c = (object) ['id' => '3', 'nombre' => 'Donado 433', 'direccion' => 'Calle Inventada 1', 'telefono' => 2914550000,
            'foto' => 'consultorio_sin_foto.png', 'config' => null, 'activo' => 1, 'created_at' => 'x'];

        $this->assertSame(
            ['id' => 3, 'nombre' => 'Donado 433', 'direccion' => 'Calle Inventada 1', 'telefono' => 2914550000,
             'foto' => 'consultorio_sin_foto.png', 'config' => null],
            ConsultoriosReglas::delCatalogo($c)
        );
    }

    public function testElConsultorioDelCatalogoComunTraeElEstiloComoObjeto()
    {
        $c = (object) ['id' => 3, 'nombre' => 'A', 'direccion' => 'B', 'telefono' => 1, 'foto' => 'f.png', 'config' => '[]'];

        $this->assertSame(
            '{"id":3,"nombre":"A","direccion":"B","telefono":1,"foto":"f.png","config":{}}',
            json_encode(ConsultoriosReglas::delCatalogo($c))
        );
    }

    // ------------------------------------------------------------------
    // Spec 010 de Salud 360 (cambio del 2026-12-28): editar nombre, dirección y teléfono
    // ------------------------------------------------------------------

    private function editar(array $cuerpo, $nombre = 150, $direccion = 191)
    {
        return ConsultoriosReglas::validarEdicion($cuerpo, $nombre, $direccion);
    }

    public function testEditarRecortaNombreYDireccionYGuardaElTelefonoComoLaColumna()
    {
        $this->assertSame(
            ['nombre' => 'Consultorio Prueba', 'direccion' => 'Calle Inventada 123', 'telefono' => '2914550000'],
            $this->editar(['nombre' => '  Consultorio   Prueba ', 'direccion' => ' Calle Inventada 123  ', 'telefono' => '0291-455 0000'])
        );
    }

    /** @dataProvider telefonosVaciosAlEditar */
    public function testAlEditarElTelefonoVacioOAusenteSeGuardaComoCero($cuerpo)
    {
        $leido = $this->editar($cuerpo);
        $this->assertArrayNotHasKey('error', $leido);
        $this->assertSame('0', $leido['telefono']);
    }

    public function telefonosVaciosAlEditar()
    {
        return [
            'ausente' => [['nombre' => 'X', 'direccion' => 'Y']],
            'null' => [['nombre' => 'X', 'direccion' => 'Y', 'telefono' => null]],
            'vacío' => [['nombre' => 'X', 'direccion' => 'Y', 'telefono' => '']],
            'solo espacios' => [['nombre' => 'X', 'direccion' => 'Y', 'telefono' => '   ']],
            'ceros' => [['nombre' => 'X', 'direccion' => 'Y', 'telefono' => '000']],
            'el cero que informa turnos' => [['nombre' => 'X', 'direccion' => 'Y', 'telefono' => 0]],
        ];
    }

    public function testAlEditarUnTelefonoNumericoSirve()
    {
        $this->assertSame('2914550000', $this->editar(['nombre' => 'X', 'direccion' => 'Y', 'telefono' => 2914550000])['telefono']);
        $this->assertSame('123456789012345', $this->editar(['nombre' => 'X', 'direccion' => 'Y', 'telefono' => '123456789012345'])['telefono']);
    }

    /** @dataProvider edicionesInvalidas */
    public function testAlEditarLosDatosInvalidosDicenElCampo($cuerpo, $campo, $nombre = 150, $direccion = 191)
    {
        $leido = $this->editar($cuerpo, $nombre, $direccion);
        $this->assertSame('datos_invalidos', $leido['error']);
        $this->assertSame($campo, $leido['campo']);
        $this->assertNotEmpty($leido['mensaje']);
    }

    public function edicionesInvalidas()
    {
        return [
            'sin nombre' => [['direccion' => 'Y', 'telefono' => '1'], 'nombre'],
            'nombre vacío' => [['nombre' => '   ', 'direccion' => 'Y'], 'nombre'],
            'nombre que no es texto' => [['nombre' => ['x'], 'direccion' => 'Y'], 'nombre'],
            'nombre largo' => [['nombre' => str_repeat('n', 151), 'direccion' => 'Y'], 'nombre'],
            'sin dirección' => [['nombre' => 'X'], 'direccion'],
            'dirección larga' => [['nombre' => 'X', 'direccion' => str_repeat('d', 192)], 'direccion'],
            'dirección larga con la columna corta' => [['nombre' => 'X', 'direccion' => str_repeat('d', 51)], 'direccion', 150, 50],
            'teléfono con letras' => [['nombre' => 'X', 'direccion' => 'Y', 'telefono' => '291-ABC'], 'telefono'],
            'teléfono de 16 dígitos' => [['nombre' => 'X', 'direccion' => 'Y', 'telefono' => '1234567890123456'], 'telefono'],
            'teléfono negativo' => [['nombre' => 'X', 'direccion' => 'Y', 'telefono' => -5], 'telefono'],
            'teléfono que no es texto' => [['nombre' => 'X', 'direccion' => 'Y', 'telefono' => ['1']], 'telefono'],
        ];
    }

    public function testElAltaNoCambia()
    {
        // En el alta el teléfono sigue siendo obligatorio.
        $this->assertSame('datos_invalidos', $this->validar($this->cuerpo(['telefono' => '']))['error']);
    }

    private function existentesAlEditar()
    {
        return [
            ['id' => 3, 'nombre' => 'Dique Inventado 433', 'activo' => 1],
            ['id' => 4, 'nombre' => 'Rincón Inventado 615', 'activo' => 0],
            ['id' => 5, 'nombre' => '', 'activo' => 1],
            (object) ['id' => 7, 'nombre' => 'Alameda Inventada', 'activo' => 1],
        ];
    }

    public function testEditarConElNombreDeOtroActivoEsDuplicado()
    {
        $this->assertSame(
            ['accion' => 'duplicado', 'id' => 3, 'nombre' => 'Dique Inventado 433'],
            ConsultoriosReglas::decidirEdicion(7, '  dique  INVENTADO 433 ', $this->existentesAlEditar())
        );
        $this->assertSame('duplicado', ConsultoriosReglas::decidirEdicion(3, 'Alameda Inventada', $this->existentesAlEditar())['accion'], 'también con objetos de DB::table');
    }

    public function testEditarConSuPropioNombreOConElDeUnInactivoNoEsDuplicado()
    {
        $this->assertSame(['accion' => 'editar'], ConsultoriosReglas::decidirEdicion(3, 'DIQUE inventado 433', $this->existentesAlEditar()), 'el mismo consultorio');
        $this->assertSame(['accion' => 'editar'], ConsultoriosReglas::decidirEdicion(3, 'Rincon Inventado 615', $this->existentesAlEditar()), 'el otro está inactivo');
        $this->assertSame(['accion' => 'editar'], ConsultoriosReglas::decidirEdicion(3, 'Nombre nuevo', $this->existentesAlEditar()));
    }

    public function testUnConsultorioSinNombreNoCoincide()
    {
        $this->assertSame(['accion' => 'editar'], ConsultoriosReglas::decidirEdicion(3, ' ', $this->existentesAlEditar()));
    }

    public function testMismosDatosComparaComoLaBase()
    {
        $fila = (object) ['nombre' => 'Dique Inventado 433', 'direccion' => 'Calle 1', 'telefono' => 2914550000];
        $this->assertTrue(ConsultoriosReglas::mismosDatos($fila, ['nombre' => 'Dique Inventado 433', 'direccion' => 'Calle 1', 'telefono' => '2914550000']));
        $this->assertFalse(ConsultoriosReglas::mismosDatos($fila, ['nombre' => 'Dique inventado 433', 'direccion' => 'Calle 1', 'telefono' => '2914550000']), 'mayúsculas cuentan');
        $this->assertFalse(ConsultoriosReglas::mismosDatos($fila, ['nombre' => 'Dique Inventado 433', 'direccion' => 'Calle 2', 'telefono' => '2914550000']));
        $this->assertFalse(ConsultoriosReglas::mismosDatos($fila, ['nombre' => 'Dique Inventado 433', 'direccion' => 'Calle 1', 'telefono' => '0']));
        $this->assertTrue(ConsultoriosReglas::mismosDatos(['nombre' => 'A', 'direccion' => 'B', 'telefono' => '0'], ['nombre' => 'A', 'direccion' => 'B', 'telefono' => '0']));
        $this->assertTrue(ConsultoriosReglas::mismosDatos(['nombre' => 'A', 'direccion' => 'B', 'telefono' => null], ['nombre' => 'A', 'direccion' => 'B', 'telefono' => '0']), 'sin teléfono = 0');
    }

    public function testElMensajeDeInactivo()
    {
        $this->assertSame('El consultorio está inactivo: activalo para cambiar sus datos, el estilo o el ícono.', ConsultoriosReglas::MENSAJE_INACTIVO_AL_EDITAR);
    }
}

