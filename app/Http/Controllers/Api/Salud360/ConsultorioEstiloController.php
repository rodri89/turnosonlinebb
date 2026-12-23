<?php

namespace App\Http\Controllers\Api\Salud360;

use App\Services\Salud360\ConsultoriosReglas;
use App\Services\Salud360\EstiloConsultorioReglas;
use App\Services\Salud360\IconoConsultorioReglas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Image;

/**
 * Estilo e ícono del consultorio desde el panel del administrador de la app Salud 360 (spec 010): guardar el estilo,
 * subir y quitar el ícono, y pedirlo. Lo mismo que la pantalla web «Admin Consultorios», con dos diferencias: guardar el
 * estilo nunca borra el ícono (en la web, «Actualizar» sin archivo lo deja sin ícono) y la imagen se valida (solo PNG o
 * JPEG, hasta 2 MB y 4096 px de lado). Las reglas están en EstiloConsultorioReglas e IconoConsultorioReglas.
 *
 * Guardar, subir y quitar: solo el administrador (`403 sin_permiso`) y solo consultorios activos (`409
 * consultorio_inactivo`, como la web). Pedir el ícono: cualquier usuario de la app, activo o no el consultorio.
 *
 * Compatible con PHP 7.1 / Laravel 5.8.
 */
class ConsultorioEstiloController extends Salud360Controller
{
    /**
     * PUT consultorios/{id}/estilo  {estilo: {color_primario, color_secundario, color_terciario, titulo_color,
     * subtitulo_color, titulo_tipo_letra}} o {estilo: null}
     *
     * Escribe solo `config` y `updated_at` (null = vuelve al estilo por defecto del sitio; repetirlo es ok). Responde
     * `{consultorio}` con la fila del catálogo del administrador.
     */
    public function estilo(Request $request, $id)
    {
        if (!$this->esAdmin($request->user())) {
            return $this->error('Solo el administrador puede cambiar el estilo de un consultorio.', 403, 'sin_permiso');
        }
        $error = $this->errorDeEdicion((int) $id);
        if ($error !== null) {
            return $error;
        }
        $leido = EstiloConsultorioReglas::validarCuerpo($request->all());
        if (isset($leido['error'])) {
            return $this->error($leido['mensaje'], 422, $leido['error'], ['campo' => $leido['campo']]);
        }
        DB::table('consultorios')->where('id', (int) $id)->update([
            'config' => EstiloConsultorioReglas::paraLaColumna($leido['estilo']),
            'updated_at' => now(),
        ]);
        return $this->ok(['consultorio' => $this->fila((int) $id)]);
    }

    /**
     * POST consultorios/{id}/icono  (multipart, campo `icono`)
     *
     * Valida la imagen y la guarda como la web: redimensionada a 300 × 300 en `images/consultorios/` (relativa a la
     * carpeta pública, la misma que usa `ConsultorioController`), con un nombre nuevo en cada subida. Escribe solo `foto`
     * y `updated_at`; no borra el archivo anterior (la web tampoco).
     */
    public function subirIcono(Request $request, $id)
    {
        if (!$this->esAdmin($request->user())) {
            return $this->error('Solo el administrador puede cambiar el ícono de un consultorio.', 403, 'sin_permiso');
        }
        $consultorioId = (int) $id;
        $error = $this->errorDeEdicion($consultorioId);
        if ($error !== null) {
            return $error;
        }

        $archivo = $request->file('icono');
        if ($archivo === null || is_array($archivo)) {
            return $this->errorDeImagen(IconoConsultorioReglas::motivoSinArchivo($request->server('CONTENT_LENGTH')));
        }
        $tipo = IconoConsultorioReglas::OTRO;
        $ancho = null;
        $alto = null;
        $ruta = $archivo->getError() === UPLOAD_ERR_OK ? $archivo->getRealPath() : false;
        if ($ruta !== false && is_file($ruta)) {
            $tipo = IconoConsultorioReglas::tipoPorFirma((string) @file_get_contents($ruta, false, null, 0, 16));
            $medidas = @getimagesize($ruta);
            if (is_array($medidas)) {
                $ancho = (int) $medidas[0];
                $alto = (int) $medidas[1];
            }
        }
        $motivo = IconoConsultorioReglas::motivo(
            $ruta !== false ? $archivo->getSize() : 0,
            $tipo,
            $ancho,
            $alto,
            $archivo->getError()
        );
        if ($motivo !== null) {
            return $this->errorDeImagen($motivo);
        }

        $nombre = IconoConsultorioReglas::nombreDeArchivo($consultorioId, time(), bin2hex(random_bytes(4)), $tipo);
        try {
            Image::make($ruta)->resize(300, 300)->save(IconoConsultorioReglas::rutaRelativa($nombre));
        } catch (\Throwable $e) {
            return $this->errorDeImagen('imagen_danada');
        }
        DB::table('consultorios')->where('id', $consultorioId)->update(['foto' => $nombre, 'updated_at' => now()]);
        return $this->ok(['consultorio' => $this->fila($consultorioId)]);
    }

    /**
     * DELETE consultorios/{id}/icono
     *
     * Vuelve a la imagen por defecto de turnos (`consultorio_sin_foto.png`). Idempotente; no borra el archivo anterior.
     */
    public function quitarIcono(Request $request, $id)
    {
        if (!$this->esAdmin($request->user())) {
            return $this->error('Solo el administrador puede cambiar el ícono de un consultorio.', 403, 'sin_permiso');
        }
        $consultorioId = (int) $id;
        $error = $this->errorDeEdicion($consultorioId);
        if ($error !== null) {
            return $error;
        }
        DB::table('consultorios')->where('id', $consultorioId)
            ->where(function ($q) {
                $q->whereNull('foto')->orWhere('foto', '<>', EstiloConsultorioReglas::SIN_FOTO);
            })
            ->update(['foto' => EstiloConsultorioReglas::SIN_FOTO, 'updated_at' => now()]);
        return $this->ok(['consultorio' => $this->fila($consultorioId)]);
    }

    /**
     * GET consultorios/{id}/icono
     *
     * Los bytes del ícono con su tipo real y `Cache-Control: private, max-age=86400`. Cualquier usuario de la app, activo
     * o no el consultorio. 404 `consultorio_no_encontrado`, `sin_icono` o `icono_no_encontrado` (falta el archivo).
     */
    public function icono($id)
    {
        $consultorio = DB::table('consultorios')->where('id', (int) $id)->first(['id', 'foto']);
        $codigo = IconoConsultorioReglas::codigoAlPedir($consultorio);
        if ($codigo === null) {
            $imagen = self::leerIcono($consultorio->foto);
            if ($imagen !== null) {
                return response($imagen['bytes'], 200, [
                    'Content-Type' => $imagen['tipo'],
                    'Cache-Control' => 'private, max-age=86400',
                ]);
            }
            $codigo = 'icono_no_encontrado';
        }
        switch ($codigo) {
            case 'consultorio_no_encontrado':
                return $this->error('El consultorio ya no existe en turnos.', 404, $codigo);
            case 'sin_icono':
                return $this->error('El consultorio no tiene ícono.', 404, $codigo);
            default:
                return $this->error('No se encontró el archivo del ícono del consultorio.', 404, 'icono_no_encontrado');
        }
    }

    /**
     * Los bytes y el tipo (finfo) del ícono guardado, o null si no está o no es una imagen. Se busca como la foto del
     * médico: en disco (carpeta pública, document root, `../public_html`) y, si no, por su URL pública.
     */
    public static function leerIcono($foto)
    {
        $foto = IconoConsultorioReglas::nombreSeguro($foto);
        if ($foto === null) {
            return null;
        }
        $documentRoot = isset($_SERVER['DOCUMENT_ROOT']) ? (string) $_SERVER['DOCUMENT_ROOT'] : '';
        $bytes = false;
        foreach (IconoConsultorioReglas::rutasCandidatas($foto, public_path(), $documentRoot, base_path()) as $ruta) {
            if (is_file($ruta)) {
                $bytes = @file_get_contents($ruta);
                break;
            }
        }
        if ($bytes === false) {
            $bytes = @file_get_contents(asset(IconoConsultorioReglas::rutaRelativa($foto)));
        }
        if ($bytes === false || $bytes === '') {
            return null;
        }
        $tipo = false;
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $tipo = $finfo ? finfo_buffer($finfo, $bytes) : false;
        }
        if (!IconoConsultorioReglas::esImagen($tipo)) {
            return null;
        }
        return ['bytes' => $bytes, 'tipo' => $tipo];
    }

    /** 404 si no existe, 409 si está inactivo, null si se puede editar. */
    private function errorDeEdicion($consultorioId)
    {
        $fila = DB::table('consultorios')->where('id', $consultorioId)->first(['id', 'activo']);
        if ($fila === null) {
            return $this->error('El consultorio ya no existe en turnos.', 404, 'consultorio_no_encontrado');
        }
        if ((int) $fila->activo !== 1) {
            return $this->error('El consultorio está inactivo: activalo para cambiar el estilo o el ícono.', 409, 'consultorio_inactivo');
        }
        return null;
    }

    private function errorDeImagen($codigo)
    {
        return $this->error(IconoConsultorioReglas::mensaje($codigo), 422, $codigo);
    }

    /**
     * La fila del catálogo del administrador (la misma de `GET consultorios-admin`), con sus conteos. Se piden a
     * ConsultoriosController para no repetir las consultas.
     */
    private function fila($consultorioId)
    {
        return app(ConsultoriosController::class)->filaDe($consultorioId);
    }
}
