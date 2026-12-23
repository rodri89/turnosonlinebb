<?php

namespace Tests\Unit;

use App\Services\Salud360\ConsultorioPublicadoReglas;
use PHPUnit\Framework\TestCase;

/**
 * Qué consultorio está «publicado» para el login de Salud 360 (spec 010, RF-41, D3): activo y listado en la web pública de
 * turnos (no está en `publico.ocultar_en_web`) o publicado en la API pública (`publico.consultorios`). Los demás reciben
 * la misma respuesta que uno inexistente.
 */
class Salud360ConsultorioPublicadoReglasTest extends TestCase
{
    public function testUnActivoQueNoEstaOcultoEnLaWebEstaPublicado()
    {
        $this->assertTrue(ConsultorioPublicadoReglas::publicado(1, 5, [18], []));
    }

    public function testUnActivoOcultoEnLaWebPeroPublicadoEnLaApiEstaPublicado()
    {
        $this->assertTrue(ConsultorioPublicadoReglas::publicado(1, 18, [18], [18]));
    }

    public function testUnActivoOcultoEnLaWebYNoPublicadoEnLaApiNoEstaPublicado()
    {
        $this->assertFalse(ConsultorioPublicadoReglas::publicado(1, 18, [18], [7]));
    }

    public function testUnInactivoNoEstaPublicadoAunqueEsteEnLaApi()
    {
        $this->assertFalse(ConsultorioPublicadoReglas::publicado(0, 5, [], []));
        $this->assertFalse(ConsultorioPublicadoReglas::publicado(0, 18, [18], [18]));
        $this->assertFalse(ConsultorioPublicadoReglas::publicado(0, 7, [], [7]));
    }

    public function testSinListasTodoActivoEstaPublicado()
    {
        $this->assertTrue(ConsultorioPublicadoReglas::publicado(1, 5, [], []));
    }

    /** @dataProvider activos */
    public function testActivoAceptaLasFormasEnQueLlegaDeLaBase($activo, $esperado)
    {
        $this->assertSame($esperado, ConsultorioPublicadoReglas::publicado($activo, 5, [], []));
    }

    public function activos()
    {
        return [
            'entero 1' => [1, true],
            'texto 1' => ['1', true],
            'verdadero' => [true, true],
            'entero 0' => [0, false],
            'texto 0' => ['0', false],
            'falso' => [false, false],
            'null' => [null, false],
            'otro número' => [2, false],
        ];
    }

    public function testElIdDeLaBasePuedeLlegarComoTexto()
    {
        $this->assertFalse(ConsultorioPublicadoReglas::publicado(1, '18', [18], []));
        $this->assertTrue(ConsultorioPublicadoReglas::publicado(1, '18', [18], [18]));
    }

    /** @dataProvider idsInvalidos */
    public function testUnIdInvalidoNoEstaPublicado($id)
    {
        $this->assertFalse(ConsultorioPublicadoReglas::publicado(1, $id, [], []));
    }

    public function idsInvalidos()
    {
        return [
            'cero' => [0],
            'negativo' => [-5],
            'null' => [null],
            'texto' => ['abc'],
            'decimal' => ['5.0'],
        ];
    }

    public function testLasListasPuedenSerLaConfiguracionCruda()
    {
        // Mismo formato que `PUBLICO_OCULTAR_EN_WEB` y `PUBLICO_CONSULTORIOS` (ReservaPublicaReglas::parsearListaIds).
        $this->assertFalse(ConsultorioPublicadoReglas::publicado(1, 18, '18', ''));
        $this->assertTrue(ConsultorioPublicadoReglas::publicado(1, 18, '18', ' 7, 18 '));
        $this->assertTrue(ConsultorioPublicadoReglas::publicado(1, 5, '18', ''));
        $this->assertTrue(ConsultorioPublicadoReglas::publicado(1, 5, null, null));
    }

    // ------------------------------------------------------------------
    // Respuesta de la consulta pública (T3, RF-40, D19, datos sensibles)
    // ------------------------------------------------------------------

    public function testLaConsultaPublicaTraeSoloIdNombreEstiloYVersionDelIcono()
    {
        $c = (object) ['id' => '16', 'nombre' => 'Consultorio Inventado', 'direccion' => 'Calle Inventada 123',
            'telefono' => 2910000000, 'activo' => 1, 'foto' => 'c16_1_ab.png', 'config' => '{"color_primario":"#7b1fa2"}',
            'created_at' => '2026-12-23 10:00:00'];

        $this->assertSame(
            '{"id":16,"nombre":"Consultorio Inventado","estilo":{"color_primario":"#7b1fa2"},"icono_version":"c16_1_ab.png"}',
            json_encode(ConsultorioPublicadoReglas::paraLaConsulta($c))
        );
    }

    public function testSinEstiloNiIconoVienenNull()
    {
        $c = (object) ['id' => 5, 'nombre' => 'A', 'foto' => 'consultorio_sin_foto.png', 'config' => null];

        $this->assertSame(
            ['id' => 5, 'nombre' => 'A', 'estilo' => null, 'icono_version' => null],
            ConsultorioPublicadoReglas::paraLaConsulta($c)
        );
    }

    public function testElEstiloRotoEsUnObjetoVacio()
    {
        $c = (object) ['id' => 5, 'nombre' => 'A', 'foto' => null, 'config' => '{roto'];

        $this->assertSame('{"id":5,"nombre":"A","estilo":{},"icono_version":null}', json_encode(ConsultorioPublicadoReglas::paraLaConsulta($c)));
    }

    public function testUnConsultorioSinNombreTraeTextoVacio()
    {
        $c = (object) ['id' => 5, 'nombre' => null, 'foto' => null, 'config' => null];

        $this->assertSame('', ConsultorioPublicadoReglas::paraLaConsulta($c)['nombre']);
    }

    public function testNoDisponibleEsSiempreElMismoCuerpo()
    {
        $this->assertSame(
            ['ok' => false, 'codigo' => 'consultorio_no_disponible', 'mensaje' => 'El consultorio no está disponible.'],
            ConsultorioPublicadoReglas::noDisponible()
        );
        $this->assertSame(404, ConsultorioPublicadoReglas::ESTADO_NO_DISPONIBLE);
    }

    /** @dataProvider consultoriosNoDisponibles */
    public function testInexistenteInactivoYNoPublicadoNoEstanDisponibles($consultorio)
    {
        $this->assertFalse(ConsultorioPublicadoReglas::disponible($consultorio, '18', '7'));
    }

    public function consultoriosNoDisponibles()
    {
        return [
            'inexistente' => [null],
            'inactivo' => [(object) ['id' => 16, 'activo' => 0]],
            'activo oculto y no publicado' => [(object) ['id' => 18, 'activo' => 1]],
        ];
    }

    // ------------------------------------------------------------------
    // 429 de las rutas públicas del login (T3): el `throttle:60,1` del grupo `api` corta antes que `throttle.publico`
    // ------------------------------------------------------------------

    /** @dataProvider rutasDelLogin */
    public function testLasRutasPublicasDelLoginSeReconocen($ruta)
    {
        $this->assertTrue(ConsultorioPublicadoReglas::esRutaDelLogin($ruta));
    }

    public function rutasDelLogin()
    {
        return [
            'consulta' => ['api/salud360/publico/consultorios/16'],
            'ícono' => ['api/salud360/publico/consultorios/16/icono'],
            'con barra inicial' => ['/api/salud360/publico/consultorios/16'],
            'id no numérico (igual es del login)' => ['api/salud360/publico/consultorios/abc'],
        ];
    }

    /** @dataProvider otrasRutas */
    public function testElRestoDeLaAplicacionNoEsDelLogin($ruta)
    {
        $this->assertFalse(ConsultorioPublicadoReglas::esRutaDelLogin($ruta));
    }

    public function otrasRutas()
    {
        return [
            'API pública de Espacio Moreno' => ['api/publico/consultorios/18'],
            'API salud360 con sesión' => ['api/salud360/catalogos'],
            'ícono con sesión' => ['api/salud360/consultorios/16/icono'],
            'foto del médico' => ['api/salud360/medicos/3/foto'],
            'prefijo parecido' => ['api/salud360/publicos/consultorios/16'],
            'solo el prefijo' => ['api/salud360/publico'],
            'web' => ['consultorio=Prueba'],
            'raíz' => ['/'],
            'vacía' => [''],
            'null' => [null],
        ];
    }

    public function testElCuerpoDelLimiteTieneElFormatoDeLosErroresDeLaApi()
    {
        // Como `Salud360Controller::error`: ok, mensaje y codigo.
        $this->assertSame(
            ['ok' => false, 'mensaje' => 'Hiciste demasiados intentos seguidos. Esperá unos minutos y volvé a probar.', 'codigo' => 'limite'],
            ConsultorioPublicadoReglas::cuerpoDeLimite()
        );
    }

    public function testPublicadoEstaDisponible()
    {
        $this->assertTrue(ConsultorioPublicadoReglas::disponible((object) ['id' => 16, 'activo' => 1], '18', '7'));
        $this->assertTrue(ConsultorioPublicadoReglas::disponible(['id' => 18, 'activo' => '1'], '18', '18'));
    }
}
