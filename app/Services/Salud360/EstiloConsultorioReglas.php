<?php

namespace App\Services\Salud360;

/**
 * Reglas del estilo del consultorio desde el panel del administrador de Salud 360 (spec 010, RF-7, RF-8, D8, D9, D17),
 * sin base de datos (se prueban con phpunit). Guardar es cosa del controlador.
 *
 * - Las claves son las seis que ya guarda la web en `consultorios.config` (pantalla «Admin Consultorios»).
 * - Color: seis dígitos hexadecimales, con o sin `#`, sin distinguir mayúsculas; se guarda con `#` y en minúsculas. Tres
 *   dígitos o nombres son inválidos.
 * - Tipo de letra: exactamente uno de los valores CSS del `<select>` de la web (así el efecto en la web es idéntico).
 * - `config` en las respuestas: `null` = sin estilo propio; un objeto (con las claves que tenga) = estilo propio, aunque
 *   esté a medias o el JSON esté roto (`{}`).
 * - La versión del ícono es el nombre del archivo de `foto` (cambia con cada subida).
 *
 * Compatible con PHP 7.1 / Laravel 5.8.
 */
class EstiloConsultorioReglas
{
    const CLAVES = ['color_primario', 'color_secundario', 'color_terciario', 'titulo_color', 'subtitulo_color', 'titulo_tipo_letra'];

    const CLAVE_TIPO_DE_LETRA = 'titulo_tipo_letra';

    const TIPOS_DE_LETRA = [
        'Arial, sans-serif',
        'Helvetica, sans-serif',
        "'Times New Roman', serif",
        'Georgia, serif',
        'Verdana, sans-serif',
        "'Trebuchet MS', sans-serif",
        "'Segoe UI', sans-serif",
    ];

    /** La imagen por defecto de turnos para un consultorio sin ícono (la pone `ConsultorioController`). */
    const SIN_FOTO = 'consultorio_sin_foto.png';

    /** El color como `#rrggbb` en minúsculas, o null si no tiene el formato. */
    public static function normalizarColor($color)
    {
        if (!is_string($color) || preg_match('/^#?[0-9a-fA-F]{6}$/D', $color) !== 1) {
            return null;
        }
        return '#' . strtolower(ltrim($color, '#'));
    }

    /**
     * Valida el cuerpo de `PUT consultorios/{id}/estilo`: `{estilo: {las seis claves}}` o `{estilo: null}` (volver al
     * estilo por defecto). Las claves de más se ignoran.
     * Devuelve ['estilo' => [seis claves normalizadas] | null] o
     * ['error' => 'datos_invalidos', 'campo' => ..., 'mensaje' => ...].
     */
    public static function validarCuerpo(array $cuerpo)
    {
        if (!array_key_exists('estilo', $cuerpo)) {
            return self::falla('estilo', 'Falta el estilo del consultorio.');
        }
        $estilo = $cuerpo['estilo'];
        if ($estilo === null) {
            return ['estilo' => null];
        }
        if (!is_array($estilo) || $estilo === []) {
            return self::falla('estilo', 'El estilo tiene que traer los cinco colores y el tipo de letra.');
        }
        $limpio = [];
        foreach (self::CLAVES as $clave) {
            if (!array_key_exists($clave, $estilo)) {
                return self::falla($clave, 'Falta «' . $clave . '» en el estilo.');
            }
            if ($clave === self::CLAVE_TIPO_DE_LETRA) {
                if (!is_string($estilo[$clave]) || !in_array($estilo[$clave], self::TIPOS_DE_LETRA, true)) {
                    return self::falla($clave, 'El tipo de letra tiene que ser uno de los de la web de turnos.');
                }
                $limpio[$clave] = $estilo[$clave];
            } else {
                $color = self::normalizarColor($estilo[$clave]);
                if ($color === null) {
                    return self::falla($clave, 'Color inválido en «' . $clave . '»: usá seis dígitos hexadecimales, por ejemplo #1a5276.');
                }
                $limpio[$clave] = $color;
            }
        }
        return ['estilo' => $limpio];
    }

    /**
     * Cómo se informa `consultorios.config`: null si está vacía; si no, un objeto con lo que tenga guardado (`{}` si el JSON
     * está roto o no es un objeto). Acepta la columna cruda o lo que devuelve el accesor del modelo (array).
     */
    public static function configParaRespuesta($config)
    {
        if ($config === null) {
            return null;
        }
        if (is_array($config)) {
            return (object) $config;
        }
        if (is_object($config)) {
            return $config;
        }
        if (!is_string($config) || trim($config) === '') {
            return null;
        }
        $decodificado = json_decode($config);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return new \stdClass();
        }
        if ($decodificado === null) {
            return null;
        }
        return is_object($decodificado) ? $decodificado : new \stdClass();
    }

    /** Lo que se escribe en `consultorios.config`: null (sin estilo propio) o el JSON, como lo guarda la web. */
    public static function paraLaColumna($estilo)
    {
        return $estilo === null ? null : json_encode($estilo);
    }

    /** La versión del ícono: el nombre del archivo, o null si el consultorio no tiene ícono propio. */
    public static function versionDelIcono($foto)
    {
        if (!is_string($foto) || trim($foto) === '' || $foto === self::SIN_FOTO) {
            return null;
        }
        return $foto;
    }

    private static function falla($campo, $mensaje)
    {
        return ['error' => 'datos_invalidos', 'campo' => $campo, 'mensaje' => $mensaje];
    }
}
