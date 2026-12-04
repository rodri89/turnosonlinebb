<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Database\Migrations\Migration;

/**
 * Módulo 14 «Un solo turno vigente»: cuando el paciente saca un turno online con un médico con el que ya
 * tiene turnos vigentes (fecha de hoy en adelante), al confirmar el nuevo se cancelan los anteriores.
 */
class AddModuloUnTurnoVigenteToModulosTable extends Migration
{
    /** Debe coincidir con TurnoController::MODULO_UN_TURNO_VIGENTE */
    const MODULO_ID = 14;

    public function up()
    {
        if (DB::table('modulos')->where('id', self::MODULO_ID)->exists()) {
            return;
        }

        DB::table('modulos')->insert([
            'id' => self::MODULO_ID,
            'descripcion' => 'Un solo turno vigente',
            'activo' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down()
    {
        DB::table('modulo_medicos')->where('modulo', self::MODULO_ID)->delete();
        DB::table('modulos')->where('id', self::MODULO_ID)->delete();
    }
}
