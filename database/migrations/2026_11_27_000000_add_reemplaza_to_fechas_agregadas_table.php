<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «Reemplaza el horario del día» por fecha agregada.
 *
 * Hasta ahora una fecha agregada reemplazaba siempre los horarios semanales de ese día. Desde esta
 * versión los horarios agregados se SUMAN a los habituales (es lo que hacen los médicos: agregar
 * algún horario más). `reemplaza = 1` conserva el comportamiento anterior para los casos en que el
 * médico cambia el horario de ese día (ej. atiende a la mañana en vez de a la tarde).
 *
 * DEFAULT 0: todas las fechas existentes pasan a sumar. Ver FechaAgregadaHelper.
 */
class AddReemplazaToFechasAgregadasTable extends Migration
{
    public function up()
    {
        if (Schema::hasColumn('fechas_agregadas', 'reemplaza')) {
            return;
        }
        Schema::table('fechas_agregadas', function (Blueprint $t) {
            $t->boolean('reemplaza')->default(0);
        });
    }

    public function down()
    {
        if (!Schema::hasColumn('fechas_agregadas', 'reemplaza')) {
            return;
        }
        Schema::table('fechas_agregadas', function (Blueprint $t) {
            $t->dropColumn('reemplaza');
        });
    }
}
