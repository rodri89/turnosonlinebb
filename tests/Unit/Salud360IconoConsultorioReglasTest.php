<?php

namespace Tests\Unit;

use App\Services\Salud360\IconoConsultorioReglas;
use PHPUnit\Framework\TestCase;

/**
 * Reglas del ícono del consultorio (spec 010 de Salud 360, RF-17, D10), sin base de datos ni archivos: el tipo por el
 * contenido, el motivo de rechazo, el nombre del archivo guardado y que el nombre informado no salga de la carpeta.
 *
 * La subida real (multipart, `getimagesize`, el 300 × 300 de Intervention) se prueba con curl contra la copia local; ver
 * md/API_SALUD360.md.
 */
class Salud360IconoConsultorioReglasTest extends TestCase
{
    const PNG = "\x89PNG\r\n\x1a\n";
    const JPEG = "\xFF\xD8\xFF";

    // ------------------------------------------------------------------
    // Tipo por el contenido
    // ------------------------------------------------------------------

    public function testUnPngSeReconocePorSuFirma()
    {
        $this->assertSame(IconoConsultorioReglas::PNG, IconoConsultorioReglas::tipoPorFirma(self::PNG . "\x00\x00\x00\x0dIHDR"));
    }

    public function testUnJpegSeReconocePorSuFirma()
    {
        $this->assertSame(IconoConsultorioReglas::JPEG, IconoConsultorioReglas::tipoPorFirma(self::JPEG . "\xE0\x00\x10JFIF"));
        $this->assertSame(IconoConsultorioReglas::JPEG, IconoConsultorioReglas::tipoPorFirma(self::JPEG . "\xE1\x00\x10Exif"));
    }

    /** @dataProvider otrosContenidos */
    public function testOtroContenidoNoEsPngNiJpeg($bytes)
    {
        $this->assertSame(IconoConsultorioReglas::OTRO, IconoConsultorioReglas::tipoPorFirma($bytes));
    }

    public function otrosContenidos()
    {
        return [
            'gif' => ["GIF89a\x01\x00\x01\x00"],
            'webp' => ["RIFF\x24\x00\x00\x00WEBPVP8 "],
            'heic' => ["\x00\x00\x00\x18ftypheic\x00\x00\x00\x00"],
            'pdf' => ['%PDF-1.4'],
            'png cortado' => ["\x89PNG\r\n"],
            'jpeg cortado' => ["\xFF\xD8"],
            'vacío' => [''],
            'null' => [null],
        ];
    }

    public function testElNombreDelArchivoNoDecideElTipo()
    {
        // Solo se miran los bytes: un ".png" con contenido GIF es otro.
        $this->assertSame(IconoConsultorioReglas::OTRO, IconoConsultorioReglas::tipoPorFirma('GIF89a.png'));
    }

    // ------------------------------------------------------------------
    // Límites (D10)
    // ------------------------------------------------------------------

    public function testLosLimitesSonDosMegasYCuatroMilNoventaYSeisPixeles()
    {
        $this->assertSame(2097152, IconoConsultorioReglas::MAXIMO_BYTES);
        $this->assertSame(4096, IconoConsultorioReglas::MAXIMO_LADO);
    }

    // ------------------------------------------------------------------
    // Motivo de rechazo
    // ------------------------------------------------------------------

    public function testUnaImagenValidaNoTieneMotivo()
    {
        $this->assertNull(IconoConsultorioReglas::motivo(1024, IconoConsultorioReglas::PNG, 300, 300, UPLOAD_ERR_OK));
        $this->assertNull(IconoConsultorioReglas::motivo(1024, IconoConsultorioReglas::JPEG, 640, 480));
    }

    public function testEnElLimiteSeAcepta()
    {
        $this->assertNull(IconoConsultorioReglas::motivo(2097152, IconoConsultorioReglas::PNG, 4096, 4096));
        $this->assertNull(IconoConsultorioReglas::motivo(2097152, IconoConsultorioReglas::JPEG, 1, 4096));
    }

    public function testUnByteDeMasEsImagenGrande()
    {
        $this->assertSame('imagen_grande', IconoConsultorioReglas::motivo(2097153, IconoConsultorioReglas::PNG, 300, 300));
    }

    /** @dataProvider erroresDeTamano */
    public function testElErrorDeTamanoDePhpEsImagenGrande($error)
    {
        $this->assertSame('imagen_grande', IconoConsultorioReglas::motivo(0, IconoConsultorioReglas::OTRO, null, null, $error));
    }

    public function erroresDeTamano()
    {
        return [[UPLOAD_ERR_INI_SIZE], [UPLOAD_ERR_FORM_SIZE]];
    }

    /** @dataProvider erroresDeSubidaIncompleta */
    public function testUnaSubidaIncompletaOSinArchivoEsImagenDanada($error)
    {
        $this->assertSame('imagen_danada', IconoConsultorioReglas::motivo(10, IconoConsultorioReglas::PNG, 300, 300, $error));
    }

    public function erroresDeSubidaIncompleta()
    {
        return [[UPLOAD_ERR_PARTIAL], [UPLOAD_ERR_NO_FILE]];
    }

    public function testElTamanoSeMiraAntesQueElTipo()
    {
        $this->assertSame('imagen_grande', IconoConsultorioReglas::motivo(3000000, IconoConsultorioReglas::OTRO, null, null));
    }

    public function testOtroTipoEsImagenTipo()
    {
        $this->assertSame('imagen_tipo', IconoConsultorioReglas::motivo(1024, IconoConsultorioReglas::OTRO, 300, 300));
        $this->assertSame('imagen_tipo', IconoConsultorioReglas::motivo(1024, 'gif', 300, 300));
    }

    public function testElTipoSeMiraAntesQueLasDimensiones()
    {
        // Un GIF o un WebP pueden no dar dimensiones con getimagesize: el motivo sigue siendo el tipo.
        $this->assertSame('imagen_tipo', IconoConsultorioReglas::motivo(1024, IconoConsultorioReglas::OTRO, null, null));
    }

    /** @dataProvider dimensionesQueNoSeLeen */
    public function testSinDimensionesEsImagenDanada($ancho, $alto)
    {
        $this->assertSame('imagen_danada', IconoConsultorioReglas::motivo(1024, IconoConsultorioReglas::PNG, $ancho, $alto));
    }

    public function dimensionesQueNoSeLeen()
    {
        return [
            'sin nada' => [null, null],
            'sin alto' => [300, null],
            'cero' => [0, 300],
            'negativo' => [300, -1],
            'texto' => ['abc', 300],
        ];
    }

    public function testUnArchivoVacioEsImagenDanada()
    {
        $this->assertSame('imagen_danada', IconoConsultorioReglas::motivo(0, IconoConsultorioReglas::OTRO, null, null));
    }

    public function testMasDeCuatroMilNoventaYSeisDeLadoEsImagenDimensiones()
    {
        $this->assertSame('imagen_dimensiones', IconoConsultorioReglas::motivo(1024, IconoConsultorioReglas::PNG, 4097, 300));
        $this->assertSame('imagen_dimensiones', IconoConsultorioReglas::motivo(1024, IconoConsultorioReglas::JPEG, 300, 5000));
    }

    // ------------------------------------------------------------------
    // Nombre del archivo guardado
    // ------------------------------------------------------------------

    public function testElNombreLlevaElConsultorioLosSegundosYElAzar()
    {
        $this->assertSame('c5_1766400000_ab12cd.png', IconoConsultorioReglas::nombreDeArchivo(5, 1766400000, 'ab12cd', IconoConsultorioReglas::PNG));
    }

    public function testUnJpegSeGuardaConExtensionJpg()
    {
        $this->assertSame('c18_1766400000_z9.jpg', IconoConsultorioReglas::nombreDeArchivo(18, 1766400000, 'z9', IconoConsultorioReglas::JPEG));
    }

    public function testElNombreCambiaConCadaSubida()
    {
        $uno = IconoConsultorioReglas::nombreDeArchivo(5, 1766400000, 'aaaa', IconoConsultorioReglas::PNG);
        $otroAzar = IconoConsultorioReglas::nombreDeArchivo(5, 1766400000, 'bbbb', IconoConsultorioReglas::PNG);
        $otroSegundo = IconoConsultorioReglas::nombreDeArchivo(5, 1766400001, 'aaaa', IconoConsultorioReglas::PNG);

        $this->assertNotSame($uno, $otroAzar);
        $this->assertNotSame($uno, $otroSegundo);
    }

    public function testElAzarSoloDejaLetrasYNumeros()
    {
        $this->assertSame('c5_1_abc.png', IconoConsultorioReglas::nombreDeArchivo(5, 1, '../a/b.c', IconoConsultorioReglas::PNG));
    }

    public function testElNombreDeArchivoEsSeguro()
    {
        $nombre = IconoConsultorioReglas::nombreDeArchivo(5, 1766400000, 'ab12cd', IconoConsultorioReglas::JPEG);

        $this->assertSame($nombre, IconoConsultorioReglas::nombreSeguro($nombre));
    }

    // ------------------------------------------------------------------
    // Nombre seguro (para leer el archivo de `foto`)
    // ------------------------------------------------------------------

    /** @dataProvider nombresSeguros */
    public function testUnNombreSinRutaEsSeguro($foto)
    {
        $this->assertSame($foto, IconoConsultorioReglas::nombreSeguro($foto));
    }

    public function nombresSeguros()
    {
        return [
            'de la app' => ['c5_1766400000_ab12cd.png'],
            'de la web' => ['1606780800.jpg'],
            'imagen por defecto' => ['consultorio_sin_foto.png'],
            'con un punto' => ['logo.consultorio.png'],
        ];
    }

    /** @dataProvider nombresInseguros */
    public function testUnNombreConRutaNoEsSeguro($foto)
    {
        $this->assertNull(IconoConsultorioReglas::nombreSeguro($foto));
    }

    public function nombresInseguros()
    {
        return [
            'sube de carpeta' => ['../.env'],
            'dos puntos solos' => ['..'],
            'dos puntos en el medio' => ['a..png'],
            'barra' => ['otra/foto.png'],
            'barra al principio' => ['/etc/passwd'],
            'barra invertida' => ['..\\foto.png'],
            'byte nulo' => ["foto.png\0.php"],
            'vacío' => [''],
            'null' => [null],
            'número' => [5],
        ];
    }

    // ------------------------------------------------------------------
    // Sin archivo en el pedido (T2): el cuerpo pasó `post_max_size` o no se mandó `icono`
    // ------------------------------------------------------------------

    public function testSinArchivoYUnCuerpoGrandeEsImagenGrande()
    {
        $this->assertSame('imagen_grande', IconoConsultorioReglas::motivoSinArchivo(2097153));
        $this->assertSame('imagen_grande', IconoConsultorioReglas::motivoSinArchivo('200000000'));
    }

    public function testSinArchivoYUnCuerpoChicoEsImagenDanada()
    {
        $this->assertSame('imagen_danada', IconoConsultorioReglas::motivoSinArchivo(0));
        $this->assertSame('imagen_danada', IconoConsultorioReglas::motivoSinArchivo(null));
        $this->assertSame('imagen_danada', IconoConsultorioReglas::motivoSinArchivo('100'));
    }

    // ------------------------------------------------------------------
    // Mensajes (los textos de RF-17 de la spec 010)
    // ------------------------------------------------------------------

    public function testCadaMotivoTieneElTextoDeLaSpec()
    {
        $this->assertSame('Solo PNG o JPEG. Si es HEIC, WebP o GIF, exportala como JPEG.', IconoConsultorioReglas::mensaje('imagen_tipo'));
        $this->assertSame('La imagen supera los 2 MB.', IconoConsultorioReglas::mensaje('imagen_grande'));
        $this->assertSame('La imagen está dañada o no se puede abrir.', IconoConsultorioReglas::mensaje('imagen_danada'));
        $this->assertSame('La imagen mide más de 4096 píxeles de lado.', IconoConsultorioReglas::mensaje('imagen_dimensiones'));
    }

    public function testUnMotivoDesconocidoDaElDeImagenDanada()
    {
        $this->assertSame('La imagen está dañada o no se puede abrir.', IconoConsultorioReglas::mensaje('otro'));
    }

    // ------------------------------------------------------------------
    // Pedir el ícono (RF-49 de la spec 010)
    // ------------------------------------------------------------------

    public function testUnConsultorioQueNoExisteEsConsultorioNoEncontrado()
    {
        $this->assertSame('consultorio_no_encontrado', IconoConsultorioReglas::codigoAlPedir(null));
    }

    /** @dataProvider fotosSinIconoPropio */
    public function testUnConsultorioSinIconoEsSinIcono($foto)
    {
        $this->assertSame('sin_icono', IconoConsultorioReglas::codigoAlPedir((object) ['id' => 5, 'foto' => $foto]));
    }

    public function fotosSinIconoPropio()
    {
        return [
            'imagen por defecto' => ['consultorio_sin_foto.png'],
            'null' => [null],
            'vacía' => [''],
        ];
    }

    public function testUnNombreConRutaEsIconoNoEncontrado()
    {
        $this->assertSame('icono_no_encontrado', IconoConsultorioReglas::codigoAlPedir((object) ['id' => 5, 'foto' => '../.env']));
    }

    public function testConIconoNoHayCodigo()
    {
        $this->assertNull(IconoConsultorioReglas::codigoAlPedir((object) ['id' => 5, 'foto' => 'c5_1_ab.png']));
        $this->assertNull(IconoConsultorioReglas::codigoAlPedir(['id' => 5, 'foto' => 'c5_1_ab.png', 'activo' => 0]));
    }

    public function testElArchivoSeBuscaComoLaFotoDelMedico()
    {
        $this->assertSame([
            '/srv/turnos/public/images/consultorios/c5.png',
            '/srv/public_html/images/consultorios/c5.png',
            '/srv/turnos/../public_html/images/consultorios/c5.png',
        ], IconoConsultorioReglas::rutasCandidatas('c5.png', '/srv/turnos/public', '/srv/public_html/', '/srv/turnos'));
    }

    public function testSinDocumentRootNoSeBuscaAhi()
    {
        $this->assertSame([
            '/srv/turnos/public/images/consultorios/c5.png',
            '/srv/turnos/../public_html/images/consultorios/c5.png',
        ], IconoConsultorioReglas::rutasCandidatas('c5.png', '/srv/turnos/public', '', '/srv/turnos'));
    }

    public function testLaRutaRelativaEsLaDeLaWeb()
    {
        $this->assertSame('images/consultorios/c5.png', IconoConsultorioReglas::rutaRelativa('c5.png'));
    }

    public function testSoloSeSirveUnaImagen()
    {
        $this->assertTrue(IconoConsultorioReglas::esImagen('image/png'));
        $this->assertTrue(IconoConsultorioReglas::esImagen('image/jpeg'));
        $this->assertFalse(IconoConsultorioReglas::esImagen('text/html'));
        $this->assertFalse(IconoConsultorioReglas::esImagen(false));
    }
}
