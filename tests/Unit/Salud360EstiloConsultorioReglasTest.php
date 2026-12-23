<?php

namespace Tests\Unit;

use App\Services\Salud360\EstiloConsultorioReglas;
use PHPUnit\Framework\TestCase;

/**
 * Reglas del estilo del consultorio (spec 010 de Salud 360, RF-7, RF-8, D8, D9, D17), sin base de datos: el formato del
 * color, el cuerpo de `PUT consultorios/{id}/estilo`, cómo se informa `consultorios.config` y la versión del ícono.
 *
 * Los casos con la base (403, 404, 409, que solo cambie `config`) se prueban con curl contra la copia local; ver
 * md/API_SALUD360.md.
 */
class Salud360EstiloConsultorioReglasTest extends TestCase
{
    private function estilo(array $cambios = [])
    {
        return array_merge([
            'color_primario' => '#1a5276',
            'color_secundario' => '#2e86c1',
            'color_terciario' => '#85c1e9',
            'titulo_color' => '#ffffff',
            'subtitulo_color' => '#d4e6f1',
            'titulo_tipo_letra' => 'Arial, sans-serif',
        ], $cambios);
    }

    // ------------------------------------------------------------------
    // Claves y tipos de letra (los mismos de la web)
    // ------------------------------------------------------------------

    public function testLasClavesSonLasSeisQueGuardaLaWeb()
    {
        $this->assertSame([
            'color_primario', 'color_secundario', 'color_terciario', 'titulo_color', 'subtitulo_color', 'titulo_tipo_letra',
        ], EstiloConsultorioReglas::CLAVES);
    }

    public function testLosTiposDeLetraSonLosValoresCssDelSelectDeLaWeb()
    {
        $this->assertSame([
            'Arial, sans-serif',
            'Helvetica, sans-serif',
            "'Times New Roman', serif",
            'Georgia, serif',
            'Verdana, sans-serif',
            "'Trebuchet MS', sans-serif",
            "'Segoe UI', sans-serif",
        ], EstiloConsultorioReglas::TIPOS_DE_LETRA);
    }

    // ------------------------------------------------------------------
    // Color (D17)
    // ------------------------------------------------------------------

    /** @dataProvider coloresValidos */
    public function testUnColorValidoSeNormalizaConNumeralYMinusculas($escrito, $normalizado)
    {
        $this->assertSame($normalizado, EstiloConsultorioReglas::normalizarColor($escrito));
    }

    public function coloresValidos()
    {
        return [
            'con numeral' => ['#1a5276', '#1a5276'],
            'sin numeral' => ['1a5276', '#1a5276'],
            'mayúsculas' => ['#1A5276', '#1a5276'],
            'mezcla sin numeral' => ['AbCdEf', '#abcdef'],
            'negro' => ['000000', '#000000'],
            'blanco' => ['#FFFFFF', '#ffffff'],
        ];
    }

    /** @dataProvider coloresInvalidos */
    public function testUnColorConOtroFormatoEsInvalido($escrito)
    {
        $this->assertNull(EstiloConsultorioReglas::normalizarColor($escrito));
    }

    public function coloresInvalidos()
    {
        return [
            'tres dígitos' => ['#fff'],
            'tres dígitos sin numeral' => ['abc'],
            'nombre' => ['red'],
            'ocho dígitos' => ['#1a5276ff'],
            'siete dígitos' => ['#1a52760'],
            'letra no hexadecimal' => ['#1g5276'],
            'dos numerales' => ['##1a5276'],
            'con espacios' => [' #1a5276'],
            'salto de línea al final' => ["#1a5276\n"],
            'rgb' => ['rgb(26, 82, 118)'],
            'vacío' => [''],
            'null' => [null],
            'número' => [123456],
            'array' => [['#1a5276']],
        ];
    }

    // ------------------------------------------------------------------
    // Cuerpo de PUT consultorios/{id}/estilo
    // ------------------------------------------------------------------

    public function testUnEstiloCompletoSeDevuelveNormalizado()
    {
        $resultado = EstiloConsultorioReglas::validarCuerpo(['estilo' => $this->estilo([
            'color_primario' => '1A5276',
            'titulo_color' => '#FFFFFF',
            'titulo_tipo_letra' => "'Segoe UI', sans-serif",
        ])]);

        $this->assertSame(['estilo' => [
            'color_primario' => '#1a5276',
            'color_secundario' => '#2e86c1',
            'color_terciario' => '#85c1e9',
            'titulo_color' => '#ffffff',
            'subtitulo_color' => '#d4e6f1',
            'titulo_tipo_letra' => "'Segoe UI', sans-serif",
        ]], $resultado);
    }

    public function testElEstiloSaleSiempreConLasSeisClavesEnElOrdenDeLaWeb()
    {
        $desordenado = array_reverse($this->estilo(), true);

        $resultado = EstiloConsultorioReglas::validarCuerpo(['estilo' => $desordenado]);

        $this->assertSame(EstiloConsultorioReglas::CLAVES, array_keys($resultado['estilo']));
    }

    public function testLasClavesDeMasNoSeGuardan()
    {
        $resultado = EstiloConsultorioReglas::validarCuerpo(['estilo' => $this->estilo(['otra' => 'cosa', 'foto' => 'x.png'])]);

        $this->assertSame(EstiloConsultorioReglas::CLAVES, array_keys($resultado['estilo']));
    }

    public function testEstiloNullEsVolverAlEstiloPorDefecto()
    {
        $this->assertSame(['estilo' => null], EstiloConsultorioReglas::validarCuerpo(['estilo' => null]));
    }

    public function testSinEstiloEsDatosInvalidosConElCampoEstilo()
    {
        $resultado = EstiloConsultorioReglas::validarCuerpo([]);

        $this->assertSame('datos_invalidos', $resultado['error']);
        $this->assertSame('estilo', $resultado['campo']);
        $this->assertNotEmpty($resultado['mensaje']);
    }

    /** @dataProvider estilosQueNoSonObjeto */
    public function testUnEstiloQueNoEsUnObjetoEsDatosInvalidosConElCampoEstilo($estilo)
    {
        $resultado = EstiloConsultorioReglas::validarCuerpo(['estilo' => $estilo]);

        $this->assertSame('datos_invalidos', $resultado['error']);
        $this->assertSame('estilo', $resultado['campo']);
    }

    public function estilosQueNoSonObjeto()
    {
        return [
            'texto' => ['#1a5276'],
            'número' => [1],
            'verdadero' => [true],
            'objeto vacío' => [[]],
        ];
    }

    /** @dataProvider clavesDelEstilo */
    public function testSiFaltaUnaClaveEsDatosInvalidosConEsaClave($clave)
    {
        $estilo = $this->estilo();
        unset($estilo[$clave]);

        $resultado = EstiloConsultorioReglas::validarCuerpo(['estilo' => $estilo]);

        $this->assertSame('datos_invalidos', $resultado['error']);
        $this->assertSame($clave, $resultado['campo']);
    }

    public function clavesDelEstilo()
    {
        return [
            ['color_primario'], ['color_secundario'], ['color_terciario'], ['titulo_color'], ['subtitulo_color'],
            ['titulo_tipo_letra'],
        ];
    }

    /** @dataProvider clavesDeColor */
    public function testUnColorInvalidoEsDatosInvalidosConEsaClave($clave)
    {
        $resultado = EstiloConsultorioReglas::validarCuerpo(['estilo' => $this->estilo([$clave => '#fff'])]);

        $this->assertSame('datos_invalidos', $resultado['error']);
        $this->assertSame($clave, $resultado['campo']);
    }

    /** @dataProvider clavesDeColor */
    public function testUnColorNullEsDatosInvalidosConEsaClave($clave)
    {
        $resultado = EstiloConsultorioReglas::validarCuerpo(['estilo' => $this->estilo([$clave => null])]);

        $this->assertSame('datos_invalidos', $resultado['error']);
        $this->assertSame($clave, $resultado['campo']);
    }

    public function clavesDeColor()
    {
        return [['color_primario'], ['color_secundario'], ['color_terciario'], ['titulo_color'], ['subtitulo_color']];
    }

    /** @dataProvider tiposDeLetraInvalidos */
    public function testUnTipoDeLetraQueNoEsDeLaWebEsDatosInvalidos($tipo)
    {
        $resultado = EstiloConsultorioReglas::validarCuerpo(['estilo' => $this->estilo(['titulo_tipo_letra' => $tipo])]);

        $this->assertSame('datos_invalidos', $resultado['error']);
        $this->assertSame('titulo_tipo_letra', $resultado['campo']);
    }

    public function tiposDeLetraInvalidos()
    {
        return [
            'nombre corto' => ['Arial'],
            'otra fuente' => ['Comic Sans MS, cursive'],
            'minúsculas' => ['arial, sans-serif'],
            'sin comillas' => ['Segoe UI, sans-serif'],
            'con espacios' => [' Arial, sans-serif'],
            'vacío' => [''],
            'null' => [null],
            'número' => [1],
        ];
    }

    /** @dataProvider tiposDeLetraDeLaWeb */
    public function testCadaTipoDeLetraDeLaWebSirve($tipo)
    {
        $resultado = EstiloConsultorioReglas::validarCuerpo(['estilo' => $this->estilo(['titulo_tipo_letra' => $tipo])]);

        $this->assertSame($tipo, $resultado['estilo']['titulo_tipo_letra']);
    }

    public function tiposDeLetraDeLaWeb()
    {
        return array_map(function ($t) {
            return [$t];
        }, EstiloConsultorioReglas::TIPOS_DE_LETRA);
    }

    // ------------------------------------------------------------------
    // config para la respuesta (D8)
    // ------------------------------------------------------------------

    public function testConfigNullEsSinEstiloPropio()
    {
        $this->assertNull(EstiloConsultorioReglas::configParaRespuesta(null));
    }

    public function testConfigVaciaEsSinEstiloPropio()
    {
        $this->assertNull(EstiloConsultorioReglas::configParaRespuesta(''));
        $this->assertNull(EstiloConsultorioReglas::configParaRespuesta('   '));
    }

    public function testConfigGuardadaSeInformaTalCual()
    {
        $columna = json_encode($this->estilo());

        $config = EstiloConsultorioReglas::configParaRespuesta($columna);

        $this->assertSame(json_encode($this->estilo()), json_encode($config));
    }

    public function testConfigAMediasSeInformaConLasClavesQueTiene()
    {
        $config = EstiloConsultorioReglas::configParaRespuesta('{"color_primario":"#000000","otra":"x"}');

        $this->assertSame('{"color_primario":"#000000","otra":"x"}', json_encode($config));
    }

    public function testConfigRotaEsUnObjetoVacioNuncaSinEstiloPropio()
    {
        $this->assertSame('{}', json_encode(EstiloConsultorioReglas::configParaRespuesta('{"color_primario":')));
        $this->assertSame('{}', json_encode(EstiloConsultorioReglas::configParaRespuesta('no es json')));
    }

    public function testConfigQueNoEsUnObjetoJsonEsUnObjetoVacio()
    {
        // La web guarda `[]` si el formulario no manda ningún campo.
        $this->assertSame('{}', json_encode(EstiloConsultorioReglas::configParaRespuesta('[]')));
        $this->assertSame('{}', json_encode(EstiloConsultorioReglas::configParaRespuesta('"texto"')));
        $this->assertSame('{}', json_encode(EstiloConsultorioReglas::configParaRespuesta('5')));
    }

    public function testConfigObjetoVacioSigueSiendoObjetoVacio()
    {
        $this->assertSame('{}', json_encode(EstiloConsultorioReglas::configParaRespuesta('{}')));
    }

    public function testConfigYaDecodificadaPorElModeloSeInformaComoObjeto()
    {
        // `App\Consultorio::getConfigAttribute` devuelve un array asociativo.
        $this->assertSame('{"color_primario":"#000000"}', json_encode(
            EstiloConsultorioReglas::configParaRespuesta(['color_primario' => '#000000'])
        ));
        $this->assertSame('{}', json_encode(EstiloConsultorioReglas::configParaRespuesta([])));
    }

    // ------------------------------------------------------------------
    // Versión del ícono (D9)
    // ------------------------------------------------------------------

    public function testLaVersionDelIconoEsElNombreDelArchivo()
    {
        $this->assertSame('c5_1766400000_ab12cd.png', EstiloConsultorioReglas::versionDelIcono('c5_1766400000_ab12cd.png'));
        $this->assertSame('1606780800.jpg', EstiloConsultorioReglas::versionDelIcono('1606780800.jpg'));
    }

    /** @dataProvider fotosSinIcono */
    public function testSinIconoNoHayVersion($foto)
    {
        $this->assertNull(EstiloConsultorioReglas::versionDelIcono($foto));
    }

    public function fotosSinIcono()
    {
        return [
            'null' => [null],
            'vacía' => [''],
            'espacios' => ['  '],
            'imagen por defecto' => ['consultorio_sin_foto.png'],
        ];
    }

    // ------------------------------------------------------------------
    // Lo que se escribe en la columna (T2)
    // ------------------------------------------------------------------

    public function testSinEstiloPropioLaColumnaQuedaNull()
    {
        $this->assertNull(EstiloConsultorioReglas::paraLaColumna(null));
    }

    public function testElEstiloSeGuardaComoLoGuardaLaWeb()
    {
        $estilo = $this->estilo(['titulo_tipo_letra' => "'Segoe UI', sans-serif"]);

        $columna = EstiloConsultorioReglas::paraLaColumna($estilo);

        // Mismo formato que `App\Consultorio::setConfigAttribute` (json_encode), así la web lo lee igual.
        $this->assertSame(json_encode($estilo), $columna);
        $this->assertSame($estilo, json_decode($columna, true));
    }

    public function testLoGuardadoSeInformaIgualQueLoQueSeMando()
    {
        $limpio = EstiloConsultorioReglas::validarCuerpo(['estilo' => $this->estilo()])['estilo'];

        $informado = EstiloConsultorioReglas::configParaRespuesta(EstiloConsultorioReglas::paraLaColumna($limpio));

        $this->assertSame(json_encode($limpio), json_encode($informado));
    }

    public function testLaImagenPorDefectoEsLaDeLaWeb()
    {
        $this->assertSame('consultorio_sin_foto.png', EstiloConsultorioReglas::SIN_FOTO);
    }
}
