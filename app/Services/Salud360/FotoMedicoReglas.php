<?php

namespace App\Services\Salud360;

/**
 * Reglas de la foto del médico (spec 013 de Salud 360; RF-5, RF-15b, RF-17), sin base de datos ni archivos (se prueban con
 * phpunit). Leer el archivo subido, `getimagesize` y guardarlo en 300 × 300 es cosa de `MedicoFotoController`.
 *
 * - La validación es la del ícono del consultorio (`IconoConsultorioReglas::tipoPorFirma`, `::motivo`): PNG o JPEG, hasta
 *   2 MB y 4096 píxeles por lado, con los mismos códigos.
 * - Cada subida guarda un archivo con nombre nuevo (`m<id>_<segundos>_<azar>.<png|jpg>`) en `images/medicos/`, la carpeta
 *   de la web: ese nombre es la versión de la foto. El anterior no se borra (decisión del usuario).
 * - La dirección pública lleva la versión en `?v=`, así un cliente que guarda la foto ve la nueva apenas cambia.
 *
 * Compatible con PHP 7.1 / Laravel 5.8.
 */
class FotoMedicoReglas
{
    const FOTO_POR_DEFECTO = 'medico_sin_foto.png';
    const CARPETA = 'images/medicos/';

    /** Vacío o la imagen por defecto. */
    public static function esSinFoto($foto)
    {
        $foto = trim((string) $foto);
        return $foto === '' || $foto === self::FOTO_POR_DEFECTO;
    }

    /** `m<id>_<segundos>_<azar>.<png|jpg>`; del azar solo quedan letras y números. */
    public static function nombreDeArchivo($id, $segundos, $azar, $tipo)
    {
        $azar = preg_replace('/[^A-Za-z0-9]/', '', (string) $azar);
        $extension = $tipo === IconoConsultorioReglas::JPEG ? 'jpg' : 'png';
        return 'm' . (int) $id . '_' . (int) $segundos . '_' . $azar . '.' . $extension;
    }

    /** `images/medicos/<nombre>`. */
    public static function rutaRelativa($nombre)
    {
        return self::CARPETA . $nombre;
    }

    /**
     * La dirección pública de la foto de `$id` con su versión: `<base>/api/salud360/medicos/<id>/foto?v=<foto codificada>`.
     * null sin foto o si el nombre saldría de la carpeta (`..`, `/`), como `ReservaPublicaReglas::tieneFoto`: la API pública
     * mantiene el mismo campo, la misma ruta y el mismo nulo (RF-15b).
     */
    public static function urlPublica($baseUrl, $id, $foto)
    {
        $foto = trim((string) $foto);
        if (self::esSinFoto($foto) || strpos($foto, '..') !== false || strpos($foto, '/') !== false) {
            return null;
        }
        return rtrim((string) $baseUrl, '/') . '/api/salud360/medicos/' . (int) $id . '/foto?v=' . rawurlencode($foto);
    }
}
