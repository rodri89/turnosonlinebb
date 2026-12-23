<?php

namespace App\Services\Salud360;

/**
 * Reglas del ícono del consultorio desde el panel del administrador de Salud 360 (spec 010, RF-17, D10), sin base de
 * datos ni archivos (se prueban con phpunit). Leer el archivo subido, `getimagesize` y guardarlo en 300 × 300 es cosa del
 * controlador.
 *
 * - El tipo se reconoce por el contenido (firma), nunca por el nombre ni el `Content-Type`: solo PNG o JPEG (se rechazan
 *   HEIC, WebP, GIF y cualquier otro).
 * - Hasta 2 MB (2 097 152 bytes) y hasta 4096 píxeles por lado. La app valida lo mismo.
 * - Cada subida guarda un archivo con nombre nuevo (`c<id>_<segundos>_<azar>.<png|jpg>`): ese nombre es la versión del
 *   ícono. El anterior no se borra (la web tampoco lo hace).
 *
 * Compatible con PHP 7.1 / Laravel 5.8.
 */
class IconoConsultorioReglas
{
    const PNG = 'png';
    const JPEG = 'jpeg';
    const OTRO = 'otro';

    const MAXIMO_BYTES = 2097152;
    const MAXIMO_LADO = 4096;

    const FIRMA_PNG = "\x89PNG\r\n\x1a\n";
    const FIRMA_JPEG = "\xFF\xD8\xFF";

    /** PNG, JPEG u OTRO según los primeros bytes del archivo. */
    public static function tipoPorFirma($bytes)
    {
        if (!is_string($bytes)) {
            return self::OTRO;
        }
        if (strncmp($bytes, self::FIRMA_PNG, strlen(self::FIRMA_PNG)) === 0) {
            return self::PNG;
        }
        if (strncmp($bytes, self::FIRMA_JPEG, strlen(self::FIRMA_JPEG)) === 0) {
            return self::JPEG;
        }
        return self::OTRO;
    }

    /**
     * El código del motivo de rechazo, o null si la imagen sirve. En este orden: error de la subida, tamaño, tipo,
     * dimensiones legibles y lado máximo. `$ancho` y `$alto` son los de `getimagesize` (null si no los dio).
     */
    public static function motivo($tamano, $tipo, $ancho, $alto, $errorDeSubida = UPLOAD_ERR_OK)
    {
        if ($errorDeSubida === UPLOAD_ERR_INI_SIZE || $errorDeSubida === UPLOAD_ERR_FORM_SIZE) {
            return 'imagen_grande';
        }
        if ($errorDeSubida !== UPLOAD_ERR_OK) {
            return 'imagen_danada';
        }
        if (!is_numeric($tamano) || (int) $tamano <= 0) {
            return 'imagen_danada';
        }
        if ((int) $tamano > self::MAXIMO_BYTES) {
            return 'imagen_grande';
        }
        if ($tipo !== self::PNG && $tipo !== self::JPEG) {
            return 'imagen_tipo';
        }
        if (!self::lado($ancho) || !self::lado($alto)) {
            return 'imagen_danada';
        }
        if ((int) $ancho > self::MAXIMO_LADO || (int) $alto > self::MAXIMO_LADO) {
            return 'imagen_dimensiones';
        }
        return null;
    }

    /** `c<id>_<segundos>_<azar>.<png|jpg>`; del azar solo quedan letras y números. */
    public static function nombreDeArchivo($id, $segundos, $azar, $tipo)
    {
        $azar = preg_replace('/[^A-Za-z0-9]/', '', (string) $azar);
        $extension = $tipo === self::JPEG ? 'jpg' : 'png';
        return 'c' . (int) $id . '_' . (int) $segundos . '_' . $azar . '.' . $extension;
    }

    /** El nombre de `foto` si es solo un nombre de archivo (sin `..`, barras ni bytes nulos); si no, null. */
    public static function nombreSeguro($foto)
    {
        if (!is_string($foto) || $foto === '') {
            return null;
        }
        if (strpos($foto, '..') !== false || strpbrk($foto, "/\\\0") !== false) {
            return null;
        }
        return $foto;
    }

    /**
     * Motivo cuando el pedido no trae el archivo `icono`: si el cuerpo pasaba de 2 MB, PHP lo descartó
     * (`post_max_size`) y es `imagen_grande`; si no, `imagen_danada`.
     */
    public static function motivoSinArchivo($largoDelCuerpo)
    {
        return is_numeric($largoDelCuerpo) && (int) $largoDelCuerpo > self::MAXIMO_BYTES ? 'imagen_grande' : 'imagen_danada';
    }

    /** El texto de cada motivo (RF-17 de la spec 010). */
    public static function mensaje($codigo)
    {
        switch ($codigo) {
            case 'imagen_tipo':
                return 'Solo PNG o JPEG. Si es HEIC, WebP o GIF, exportala como JPEG.';
            case 'imagen_grande':
                return 'La imagen supera los 2 MB.';
            case 'imagen_dimensiones':
                return 'La imagen mide más de ' . self::MAXIMO_LADO . ' píxeles de lado.';
            default:
                return 'La imagen está dañada o no se puede abrir.';
        }
    }

    /**
     * Al pedir el ícono de un consultorio (activo o no): `consultorio_no_encontrado` si no existe, `sin_icono` si no tiene
     * ícono propio, `icono_no_encontrado` si el nombre guardado no es un nombre de archivo, o null si hay que buscarlo.
     */
    public static function codigoAlPedir($consultorio)
    {
        if ($consultorio === null) {
            return 'consultorio_no_encontrado';
        }
        $consultorio = (array) $consultorio;
        $foto = isset($consultorio['foto']) ? $consultorio['foto'] : null;
        if (EstiloConsultorioReglas::versionDelIcono($foto) === null) {
            return 'sin_icono';
        }
        return self::nombreSeguro($foto) === null ? 'icono_no_encontrado' : null;
    }

    /** Donde la web guarda el ícono, relativo a la carpeta pública (`ConsultorioController`). */
    public static function rutaRelativa($foto)
    {
        return 'images/consultorios/' . $foto;
    }

    /**
     * Dónde buscar el archivo, como la foto del médico (`CatalogoController@fotoMedico`): en el hosting la app vive en
     * TurnosImage/ y las imágenes en el document root (public_html), así que `public_path()` no alcanza.
     */
    public static function rutasCandidatas($foto, $publicPath, $documentRoot, $basePath)
    {
        $relativa = self::rutaRelativa($foto);
        $rutas = [rtrim($publicPath, '/') . '/' . $relativa];
        if (is_string($documentRoot) && $documentRoot !== '') {
            $rutas[] = rtrim($documentRoot, '/') . '/' . $relativa;
        }
        $rutas[] = rtrim($basePath, '/') . '/../public_html/' . $relativa;
        return $rutas;
    }

    /** ¿El tipo detectado (finfo) es una imagen? Lo demás no se sirve. */
    public static function esImagen($tipo)
    {
        return is_string($tipo) && strpos($tipo, 'image/') === 0;
    }

    private static function lado($valor)
    {
        return is_int($valor) ? $valor > 0 : (is_string($valor) && ctype_digit($valor) && (int) $valor > 0);
    }
}
