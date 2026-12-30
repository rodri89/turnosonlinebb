<?php

namespace App\Http\Controllers\Api\Salud360;

use App\Services\Salud360\FotoMedicoReglas;
use App\Services\Salud360\IconoConsultorioReglas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Image;

/**
 * Foto del médico desde el panel del administrador de la app Salud 360 (spec 013): subir y quitar. Es la misma foto que
 * muestra la web de turnos (`medicos.foto`, carpeta `images/medicos/`), que se sigue pidiendo con el `GET medicos/{id}/foto`
 * público de siempre. Diferencias con la pantalla web: la imagen se valida como el ícono del consultorio (solo PNG o JPEG,
 * hasta 2 MB y 4096 px de lado), se guarda recortando el cuadrado del centro (`fit`, sin deformar) y cada subida tiene un
 * nombre nuevo (la versión). No se borra el archivo anterior (decisión del usuario). Las reglas están en FotoMedicoReglas.
 *
 * Solo el administrador (`403 sin_permiso`); cualquier médico existente, activo o no (`404 medico_no_encontrado`).
 *
 * Compatible con PHP 7.1 / Laravel 5.8.
 */
class MedicoFotoController extends Salud360Controller
{
    /**
     * POST medicos/{id}/foto  (multipart, campo `foto`)
     *
     * Escribe solo `foto` y `updated_at`. Responde `{medico: {id, foto}}`; 422 `imagen_tipo`, `imagen_grande`,
     * `imagen_dimensiones` o `imagen_danada` (también sin archivo).
     */
    public function subir(Request $request, $id)
    {
        if (!$this->esAdmin($request->user())) {
            return $this->error('Solo el administrador puede cambiar la foto de un médico.', 403, 'sin_permiso');
        }
        $medicoId = (int) $id;
        if (!DB::table('medicos')->where('id', $medicoId)->exists()) {
            return $this->error('El médico no existe en turnos.', 404, 'medico_no_encontrado');
        }

        $archivo = $request->file('foto');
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
        $motivo = IconoConsultorioReglas::motivo($ruta !== false ? $archivo->getSize() : 0, $tipo, $ancho, $alto, $archivo->getError());
        if ($motivo !== null) {
            return $this->errorDeImagen($motivo);
        }

        $nombre = FotoMedicoReglas::nombreDeArchivo($medicoId, time(), bin2hex(random_bytes(4)), $tipo);
        try {
            // `fit`: el cuadrado del centro llevado a 300 × 300, sin deformar (la web usa `resize`, que deforma).
            Image::make($ruta)->fit(300, 300)->save(FotoMedicoReglas::rutaRelativa($nombre));
        } catch (\Throwable $e) {
            return $this->errorDeImagen('imagen_danada');
        }
        DB::table('medicos')->where('id', $medicoId)->update(['foto' => $nombre, 'updated_at' => now()]);
        return $this->ok(['medico' => $this->medico($medicoId)]);
    }

    /**
     * DELETE medicos/{id}/foto
     *
     * Vuelve a la imagen por defecto de turnos (`medico_sin_foto.png`). Repetirlo es ok; no borra archivos.
     */
    public function quitar(Request $request, $id)
    {
        if (!$this->esAdmin($request->user())) {
            return $this->error('Solo el administrador puede cambiar la foto de un médico.', 403, 'sin_permiso');
        }
        $medicoId = (int) $id;
        if (!DB::table('medicos')->where('id', $medicoId)->exists()) {
            return $this->error('El médico no existe en turnos.', 404, 'medico_no_encontrado');
        }
        DB::table('medicos')->where('id', $medicoId)
            ->where(function ($q) {
                $q->whereNull('foto')->orWhere('foto', '<>', FotoMedicoReglas::FOTO_POR_DEFECTO);
            })
            ->update(['foto' => FotoMedicoReglas::FOTO_POR_DEFECTO, 'updated_at' => now()]);
        return $this->ok(['medico' => $this->medico($medicoId)]);
    }

    /** `{id, foto}` del médico, como quedó en la base. */
    private function medico($medicoId)
    {
        $m = DB::table('medicos')->where('id', $medicoId)->first(['id', 'foto']);
        return ['id' => (int) $m->id, 'foto' => (string) $m->foto];
    }

    private function errorDeImagen($codigo)
    {
        return $this->error(IconoConsultorioReglas::mensaje($codigo), 422, $codigo);
    }
}
