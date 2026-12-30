<?php

use Illuminate\Http\Request;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::post('set_mensaje_enviado', 'TurnoController@setMensajeEnviado');
Route::post('set_mensaje_enviado_receta', 'PacienteController@setMensajeEnviadoReceta');

Route::group(['prefix' => 'auth'], function () {
    Route::post('login', 'AuthController@login');
    Route::post('signup', 'AuthController@signup');
  
    Route::group(['middleware' => 'auth:api'], function() {
        Route::get('logout', 'AuthController@logout');
        Route::get('user', 'AuthController@user');
    });    

});

Route::post('/mercadopago/preference', 'MercadopagoController@createPreference')->name('createPreference');
Route::post('/mercadopago/preference2', 'MercadopagoController@createPreference')->name('createPreference2');
Route::post('/webhooks/mercadopago', 'TurnoPagoController@webhook');

/*
|--------------------------------------------------------------------------
| API Salud 360 (app de médicos, secretarias y administrador)
|--------------------------------------------------------------------------
| Autenticación con tokens propios (middleware salud360). Ver md/API_SALUD360.md.
*/
Route::group(['prefix' => 'salud360', 'namespace' => 'Api\Salud360'], function () {
    Route::post('auth/login', 'AuthController@login');
    // Foto pública del médico (misma imagen que muestra la web), sin token.
    Route::get('medicos/{id}/foto', 'CatalogoController@fotoMedico');
    // Login web con los colores del consultorio (spec 010): nombre, estilo y versión del ícono, y el ícono, sin token y
    // solo de consultorios publicados (los demás: el mismo 404 `consultorio_no_disponible`). CORS `*` sin credenciales
    // (Salud360Cors); un solo contador por IP para las dos.
    Route::group(['middleware' => ['throttle.publico:60,1,login_consultorio']], function () {
        Route::get('publico/consultorios/{id}', 'ConsultorioPublicoController@consulta')->where('id', '[0-9]+');
        Route::get('publico/consultorios/{id}/icono', 'ConsultorioPublicoController@icono')->where('id', '[0-9]+');
    });

    Route::group(['middleware' => ['salud360']], function () {
        Route::get('auth/perfil', 'AuthController@perfil');
        Route::post('auth/logout', 'AuthController@logout');
        Route::post('auth/password', 'AuthController@cambiarPassword');

        Route::get('catalogos', 'CatalogoController@index');
        Route::get('obras-sociales', 'CatalogoController@obrasSocialesMedico');
        Route::post('obras-sociales', 'CatalogoController@guardarObraSocialMedico');

        // Quiénes pueden entrar, para el panel de administración de la app. Solo el administrador.
        // Los médicos, los consultorios y las especialidades ya van en `catalogos`.
        Route::get('usuarios', 'UsuarioController@index');
        // Alta de médicos y secretarias desde el panel de la app: el mismo alta que la web hace en
        // dos pantallas. La identidad es de acá, así que el alta también.
        Route::post('usuarios', 'AltaUsuarioController@crear');
        Route::get('secretarias', 'UsuarioController@secretarias');
        // Agenda por médico: «tiene agenda» y «visible para pacientes». Solo el administrador.
        Route::put('medicos/{id}/agenda', 'MedicoAgendaController@guardar');
        // Dar de baja o de alta a un médico (`medicos.activo`). Solo el administrador.
        Route::put('medicos/{id}/activo', 'MedicoActivoController@guardar');
        // Historias clínicas habilitadas al médico (la lista exacta). Solo el administrador.
        Route::put('medicos/{id}/historias-clinicas', 'MedicoHistoriasClinicasController@guardar');
        // Tipos de turno: el catálogo global (ver y crear) y los que ofrece cada médico, con su condición
        // («siempre», primera consulta, seguimiento) y sus opciones. Solo el administrador.
        Route::get('tipos-turno', 'TiposTurnoController@index');
        Route::post('tipos-turno', 'TiposTurnoController@crear');
        Route::get('medicos/{id}/tipos-turno', 'MedicoTiposTurnoController@ver');
        Route::put('medicos/{id}/tipos-turno', 'MedicoTiposTurnoController@guardar');
        // Especialidades del panel de la app (spec 007): el catálogo completo (activas e inactivas, con médicos activos),
        // el alta o reactivación y activar/desactivar. Solo el administrador; el catálogo común sigue en `catalogos`.
        Route::get('especialidades', 'EspecialidadesController@index');
        Route::post('especialidades', 'EspecialidadesController@crear');
        Route::put('especialidades/{id}/activo', 'EspecialidadesController@cambiarActivo')->where('id', '[0-9]+');
        // Consultorios del panel de la app (spec 007): el catálogo completo (activos e inactivos, con médicos, secretarias
        // y turnos por delante), el alta o reactivación y activar/desactivar (no con turnos por delante). Solo el administrador.
        Route::get('consultorios-admin', 'ConsultoriosController@index');
        Route::post('consultorios', 'ConsultoriosController@crear');
        Route::put('consultorios/{id}/activo', 'ConsultoriosController@cambiarActivo')->where('id', '[0-9]+');
        // Spec 010 de Salud 360 (cambio del 2026-12-28): editar nombre, dirección y teléfono (solo el administrador, solo activos).
        Route::put('consultorios/{id}', 'ConsultoriosController@editar')->where('id', '[0-9]+');
        // Estilo e ícono del consultorio (spec 010): guardar el estilo, subir y quitar el ícono (solo el administrador y
        // solo consultorios activos) y pedir el ícono (cualquier usuario de la app).
        Route::put('consultorios/{id}/estilo', 'ConsultorioEstiloController@estilo')->where('id', '[0-9]+');
        Route::post('consultorios/{id}/icono', 'ConsultorioEstiloController@subirIcono')->where('id', '[0-9]+');
        Route::delete('consultorios/{id}/icono', 'ConsultorioEstiloController@quitarIcono')->where('id', '[0-9]+');
        Route::get('consultorios/{id}/icono', 'ConsultorioEstiloController@icono')->where('id', '[0-9]+');
        // Foto del médico (spec 013 de Salud 360): subir y quitar, solo el administrador, médicos activos o no. Pedirla sigue
        // siendo el `GET medicos/{id}/foto` público de arriba.
        Route::post('medicos/{id}/foto', 'MedicoFotoController@subir')->where('id', '[0-9]+');
        Route::delete('medicos/{id}/foto', 'MedicoFotoController@quitar')->where('id', '[0-9]+');
        Route::get('mensajes', 'CatalogoController@mensajes');
        Route::post('mensajes', 'CatalogoController@guardarMensaje');
        Route::put('mensajes/{id}', 'CatalogoController@actualizarMensaje');
        Route::delete('mensajes/{id}', 'CatalogoController@borrarMensaje');
        Route::post('feriados', 'CatalogoController@guardarFeriado');
        Route::delete('feriados/{id}', 'CatalogoController@borrarFeriado');

        Route::get('agenda/dia', 'AgendaController@dia');
        Route::get('agenda/disponibilidad', 'AgendaController@disponibilidad');
        Route::get('agenda/semana', 'AgendaController@semana');
        Route::get('agenda/proximas-fechas', 'AgendaController@proximasFechas');
        Route::get('agenda/dias-atencion', 'AgendaController@diasAtencion');

        Route::get('turnos', 'TurnoController@index');
        Route::post('turnos', 'TurnoController@store');
        Route::post('turnos/sobreturno', 'TurnoController@sobreturno');
        Route::post('turnos/bloquear-dia', 'TurnoController@bloquearDia');
        Route::get('turnos/paciente/{pacienteId}', 'TurnoController@porPaciente');
        Route::get('turnos/{id}', 'TurnoController@show');
        Route::post('turnos/{id}/cancelar', 'TurnoController@cancelar');
        Route::post('turnos/{id}/asistencia', 'TurnoController@asistencia');
        Route::post('turnos/{id}/caja', 'TurnoController@caja');
        Route::post('turnos/{id}/comentario', 'TurnoController@comentario');

        Route::get('pacientes', 'PacienteController@index');
        Route::get('pacientes/vinculados', 'PacienteController@vinculados');
        Route::get('pacientes/buscar', 'PacienteController@buscar');
        Route::get('pacientes/pendientes', 'PacienteController@pendientes');
        Route::post('pacientes', 'PacienteController@store');
        Route::get('pacientes/{id}', 'PacienteController@show');
        Route::put('pacientes/{id}', 'PacienteController@update');
        Route::post('pacientes/{id}/activar', 'PacienteController@activar');
        Route::post('pacientes/{id}/bloqueo', 'PacienteController@bloqueo');

        Route::get('horarios', 'HorarioController@index');
        Route::post('horarios', 'HorarioController@store');
        Route::post('horarios/fecha-especial', 'HorarioController@guardarFechaEspecial');
        Route::delete('horarios/fecha-especial/horario/{id}', 'HorarioController@borrarHorarioEspecial');
        Route::delete('horarios/fecha-especial/{id}', 'HorarioController@borrarFechaEspecial');
        Route::put('horarios/{id}', 'HorarioController@update');
        Route::delete('horarios/{id}', 'HorarioController@destroy');
        Route::put('config/primer-control', 'HorarioController@primerControl');
        Route::put('config/ventana-dias', 'HorarioController@ventanaDias');

        Route::get('recetas', 'RecetaController@index');
        Route::get('recetas/{id}', 'RecetaController@show');
        Route::post('recetas/{id}/estado', 'RecetaController@estado');
    });
});

/*
|--------------------------------------------------------------------------
| API pública (sitio de un consultorio, p. ej. espaciomoreno.com)
|--------------------------------------------------------------------------
| Sin autenticación. Solo publica los consultorios de PUBLICO_CONSULTORIOS (config/publico.php). Cada grupo
| tiene su propio límite por IP (throttle.publico:<cantidad>,<minutos>,<contador>). Ver md/API_PUBLICA.md.
*/
Route::group(['prefix' => 'publico', 'namespace' => 'Api\Publico'], function () {
    $limite = function ($contador) {
        // Con valor por defecto: si falta config/publico.php no se cae la carga de todas las rutas.
        $l = config('publico.throttle.' . $contador, [60, 1]);
        return 'throttle.publico:' . (int) $l[0] . ',' . (int) $l[1] . ',' . $contador;
    };

    Route::group(['middleware' => [$limite('lectura')]], function () {
        Route::get('consultorios/{id}', 'CatalogoController@consultorio')->where('id', '[0-9]+');
        Route::get('obras-sociales', 'CatalogoController@obrasSociales');
        Route::get('medicos/{id}/fechas', 'AgendaController@fechas')->where('id', '[0-9]+');
        Route::get('medicos/{id}/horarios', 'AgendaController@horarios')->where('id', '[0-9]+');
    });

    Route::post('pacientes/consultar', 'ReservaController@consultar')->middleware($limite('consultar'));
    Route::post('turnos', 'ReservaController@reservar')->middleware([$limite('turnos_minuto'), $limite('turnos_hora')]);
});
