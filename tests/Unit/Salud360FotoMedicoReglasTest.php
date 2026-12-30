<?php

namespace Tests\Unit;

use App\Services\Publico\ReservaPublicaReglas;
use App\Services\Salud360\FotoMedicoReglas;
use App\Services\Salud360\IconoConsultorioReglas;
use PHPUnit\Framework\TestCase;

/**
 * Reglas de la foto del médico (spec 013 de Salud 360; RF-5, RF-15b, RF-17), sin base de datos ni archivos: qué es «sin
 * foto», el nombre del archivo guardado, la carpeta y la dirección pública con su versión. La validación de la imagen es la
 * del ícono del consultorio (`IconoConsultorioReglas`). La subida real se prueba con curl; ver md/API_SALUD360.md.
 */
class Salud360FotoMedicoReglasTest extends TestCase
{
    // ------------------------------------------------------------------
    // Sin foto
    // ------------------------------------------------------------------

    public function testVacioYLaImagenPorDefectoSonSinFoto()
    {
        $this->assertTrue(FotoMedicoReglas::esSinFoto(null));
        $this->assertTrue(FotoMedicoReglas::esSinFoto(''));
        $this->assertTrue(FotoMedicoReglas::esSinFoto('  '));
        $this->assertTrue(FotoMedicoReglas::esSinFoto('medico_sin_foto.png'));
        $this->assertTrue(FotoMedicoReglas::esSinFoto(' medico_sin_foto.png '));
        $this->assertSame('medico_sin_foto.png', FotoMedicoReglas::FOTO_POR_DEFECTO);
    }

    public function testUnArchivoCualquieraEsUnaFoto()
    {
        $this->assertFalse(FotoMedicoReglas::esSinFoto('m7_1798000000_ab12.png'));
        $this->assertFalse(FotoMedicoReglas::esSinFoto('Foto Pérez.jpg1567029135.jpg'), 'un nombre de la web, con espacio y acento');
    }

    // ------------------------------------------------------------------
    // Nombre y carpeta del archivo guardado
    // ------------------------------------------------------------------

    public function testElNombreDelArchivoLlevaElIdLosSegundosYElAzar()
    {
        $this->assertSame('m7_1798000000_ab12cd.png', FotoMedicoReglas::nombreDeArchivo(7, 1798000000, 'ab12cd', IconoConsultorioReglas::PNG));
        $this->assertSame('m7_1798000000_ab12cd.jpg', FotoMedicoReglas::nombreDeArchivo(7, 1798000000, 'ab12cd', IconoConsultorioReglas::JPEG));
    }

    public function testElNombreCambiaConLosSegundosYConElAzar()
    {
        $a = FotoMedicoReglas::nombreDeArchivo(7, 1798000000, 'ab12', IconoConsultorioReglas::PNG);
        $this->assertNotSame($a, FotoMedicoReglas::nombreDeArchivo(7, 1798000001, 'ab12', IconoConsultorioReglas::PNG));
        $this->assertNotSame($a, FotoMedicoReglas::nombreDeArchivo(7, 1798000000, 'cd34', IconoConsultorioReglas::PNG));
    }

    public function testDelAzarSoloQuedanLetrasYNumeros()
    {
        $this->assertSame('m7_1_ab12.png', FotoMedicoReglas::nombreDeArchivo(7, 1, 'a/b.1-2', IconoConsultorioReglas::PNG));
    }

    public function testLaCarpetaEsLaDeLaWeb()
    {
        $this->assertSame('images/medicos/m7_1_ab.png', FotoMedicoReglas::rutaRelativa('m7_1_ab.png'));
    }

    // ------------------------------------------------------------------
    // Dirección pública con versión
    // ------------------------------------------------------------------

    public function testSinFotoNoHayDireccion()
    {
        $this->assertNull(FotoMedicoReglas::urlPublica('https://turnos.ejemplo.test', 7, null));
        $this->assertNull(FotoMedicoReglas::urlPublica('https://turnos.ejemplo.test', 7, ''));
        $this->assertNull(FotoMedicoReglas::urlPublica('https://turnos.ejemplo.test', 7, 'medico_sin_foto.png'));
    }

    public function testUnNombreQueSaleDeLaCarpetaNoTieneDireccionComoHoy()
    {
        $this->assertNull(FotoMedicoReglas::urlPublica('https://turnos.ejemplo.test', 7, '../otro.png'));
        $this->assertNull(FotoMedicoReglas::urlPublica('https://turnos.ejemplo.test', 7, 'sub/foto.png'));
    }

    public function testLaDireccionEsLaDeSiempreConLaVersionCodificada()
    {
        $this->assertSame(
            'https://turnos.ejemplo.test/api/salud360/medicos/7/foto?v=m7_1798000000_ab12.png',
            FotoMedicoReglas::urlPublica('https://turnos.ejemplo.test', 7, 'm7_1798000000_ab12.png')
        );
        $this->assertSame(
            'https://turnos.ejemplo.test/api/salud360/medicos/7/foto?v=Foto%20P%C3%A9rez.jpg1567029135.jpg',
            FotoMedicoReglas::urlPublica('https://turnos.ejemplo.test/', 7, 'Foto Pérez.jpg1567029135.jpg'),
            'espacio y acento codificados; la barra final de la base no se duplica'
        );
    }

    public function testLaMismaFotoDaLaMismaDireccionYOtraFotoOtra()
    {
        $a = FotoMedicoReglas::urlPublica('https://turnos.ejemplo.test', 7, 'm7_1_ab.png');
        $this->assertSame($a, FotoMedicoReglas::urlPublica('https://turnos.ejemplo.test', 7, 'm7_1_ab.png'));
        $this->assertNotSame($a, FotoMedicoReglas::urlPublica('https://turnos.ejemplo.test', 7, 'm7_2_cd.png'));
    }

    // ------------------------------------------------------------------
    // La API pública no cambia para sus clientes (T3, RF-15b)
    // ------------------------------------------------------------------

    public function testHayDireccionExactamenteCuandoLaApiPublicaDiceQueHayFoto()
    {
        $casos = [null, '', ' ', 'medico_sin_foto.png', '../x.png', 'a/b.png', 'm7_1_ab.png', 'Foto Pérez.jpg1567029135.jpg', 'anabela.png1723603507.png'];
        foreach ($casos as $foto) {
            $this->assertSame(
                ReservaPublicaReglas::tieneFoto($foto),
                FotoMedicoReglas::urlPublica('https://turnos.ejemplo.test', 7, $foto) !== null,
                'foto: ' . var_export($foto, true)
            );
        }
    }

    public function testSinLaVersionEsLaDireccionDeSiempre()
    {
        $url = FotoMedicoReglas::urlPublica('https://turnos.ejemplo.test', 44, 'anabela.png1723603507.png');
        $this->assertSame('https://turnos.ejemplo.test/api/salud360/medicos/44/foto', strstr($url, '?', true));
    }
}
