
@extends('turnos/modelo_plantilla')

@section('titulo_header','Seleccionar día')

@if($esVideollamada == 0)
  @section('descripcion_header','En esta sección deberá elegir el día que desee su turno.')
@else
  @section('headerContainer')
    <ul>  
      <li class="lead fontColorHeader">En esta sección deberá elegir el día que desee su turno. </li>
      <li class="lead fontColorHeader">El modo de abonar la consulta dependerá exclusivamente de lo establecido por cada profesional.</li>
    </ul>
  @endsection
@endif
@if($medico->id == 13 || $medico->id == 14) 
   @section('headerContainer')
    <p  class="lead fontColorHeader">Si usted desea un turno telemático o virtual (video-llamada) contáctese al siguiente correo: <b class="letrasblancas">{{$medico->mail}}</b></p>
  @endsection
@endif
@if($medico->id == 11) 
  @section('headerContainer')
    @if($tipoTurno == 22)
        <p class="lead fontColorHeader"> Este sera un turno online, la profesional se va a comunicar con usted el dia y horario seleccionado.</p>
        <p class="lead fontColorHeader" style="color: white;"> <b>Los turnos online serán para revisión de resultados o para consultas que no requieran examen fisico.</b></p>
        <p class="lead fontColorHeader"> La especialista se comunicará con usted a traves de un llamado el dia del turno.</p>
        
    @else
      
       <p  class="lead fontColorHeader">Para realizar consultas puede hacerlo mediante un whatsapp a <a class="letrasblancas" href="https://api.whatsapp.com/send?phone=542915047616" target="_blank">{{$consultorio->telefono}}</a> (no puede recibir llamadas).</p>
       <p class="lead fontColorHeader">Para mas información puede acceder a <a class="letrasblancas" href="https://www.instagram.com/ccdgineco/" target="_blank">IG @ccdgineco</a></p>
    @endif
  @endsection
@endif
@section('contenedor')

@if(!empty($modoPruebaMedico))
<div class="alert alert-warning border-warning mb-4" role="alert">
    @if(!empty($modoPruebaCompartida))
    <strong>Reserva de prueba con pago.</strong>
    Dr/a. {{ $medico->apellido }}, {{ $medico->nombre }} — paciente <strong>{{ $paciente->apellido }}, {{ $paciente->nombre }}</strong> (DNI {{ $paciente->dni }}).
    Elegí fecha y horario, confirmá y completá el pago con tu cuenta de Mercado Pago.
    @else
    <strong>Modo prueba — vista del paciente.</strong>
    Estás viendo la misma pantalla que verá quien reserve un turno presencial con pago online.
    Paciente: <strong>{{ $paciente->apellido }}, {{ $paciente->nombre }}</strong> (DNI {{ $paciente->dni }}).
    <a class="alert-link ml-1" href="{{ session('mp_prueba_volver_url', url('/medico_config_pagos')) }}">Volver a Pagos / Mercado Pago</a>
    @endif
</div>
@endif

<head>
    {{-- jQuery/Bootstrap: ya cargados en turnos/modelo_plantilla (head). No volver a cargar jQuery aquí:
        si se hace, se pierde bootstrap-datepicker ($.fn.datepicker). --}}
    <!-- Datepicker Files -->
    <link rel="stylesheet" href="{{asset('datePicker/css/bootstrap-datepicker3.css')}}">
    <link rel="stylesheet" href="{{asset('datePicker/css/bootstrap-datepicker.standalone.css')}}">
    <script src="{{asset('datePicker/js/bootstrap-datepicker.js')}}"></script>
    <!-- Languaje -->
    <script src="{{asset('datePicker/locales/bootstrap-datepicker.es.min.js')}}"></script>
    
    <style>
      /* Estilos para días disponibles (verde) */
      .datepicker table tr td.dia-disponible {
        background-color: #28a745 !important;
        background-image: none !important;
        color: #fff !important;
        border-color: #28a745 !important;
        font-weight: bold;
      }
      
      .datepicker table tr td.dia-disponible:hover {
        background-color: #218838 !important;
        color: #fff !important;
      }
      
      /* Día disponible y seleccionado (más oscuro) */
      .datepicker table tr td.dia-disponible.active,
      .datepicker table tr td.dia-disponible.active:hover,
      .datepicker table tr td.dia-disponible.selected,
      .datepicker table tr td.dia-disponible.selected:hover,
      .datepicker table tr td.active.dia-disponible,
      .datepicker table tr td.selected.dia-disponible {
        background-color: #155724 !important;
        background-image: none !important;
        color: #fff !important;
        border-color: #155724 !important;
        font-weight: bold;
        box-shadow: inset 0 0 5px rgba(0,0,0,0.3) !important;
      }
      
      /* Estilos para días sin turnos disponibles (rojo) */
      .datepicker table tr td.dia-sin-turnos {
        background-color: #dc3545 !important;
        background-image: none !important;
        color: #fff !important;
        border-color: #dc3545 !important;
        font-weight: bold;
      }
      
      .datepicker table tr td.dia-sin-turnos:hover {
        background-color: #c82333 !important;
        color: #fff !important;
      }
      
      .datepicker table tr td.dia-sin-turnos.active,
      .datepicker table tr td.dia-sin-turnos.active:hover,
      .datepicker table tr td.dia-sin-turnos.selected,
      .datepicker table tr td.dia-sin-turnos.selected:hover {
        background-color: #bd2130 !important;
        background-image: none !important;
        color: #fff !important;
        border-color: #bd2130 !important;
        font-weight: bold;
        box-shadow: inset 0 0 5px rgba(0,0,0,0.3) !important;
      }
      
      /* Ocultar el datepicker inline */
      /* Ocultar el input pero mantenerlo funcional para el datepicker */
      #fecha_seleccionada {
        position: absolute;
        opacity: 0;
        pointer-events: none;
        height: 0;
        width: 0;
        border: none;
        padding: 0;
        margin: 0;
      }
      
      /* Estilos para el contenedor del datepicker inline */
      #datepicker-container {
        width: 100%;
      }
      
      #datepicker-container .datepicker {
        width: 100%;
        border: 1px solid rgba(0, 0, 0, 0.125);
        border-radius: 0.25rem;
        padding: 0.75rem;
        background-color: #fff;
        box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
      }
      
      #datepicker-container .datepicker table {
        margin: 0 auto;
      }

      /* Espacio para que el nav fixed no tape el inicio de la sección */
      #seccionTurnosMedicos {
        scroll-margin-top: 80px;
      }

      /* Turnos con estilo de tarjeta (como las de especialidad) en vez de círculo.
         Mismos colores de estado (verde=libre, rojo=ocupado, dorado=fuera de ventana),
         solo cambia la forma. Selector con #id para ganarle a .circulo de rodri_style6.css. */
      #seccionTurnosMedicos {
        display: flex;
        flex-wrap: wrap;
        gap: 14px;
        margin-top: 8px;
      }

      #seccionTurnosMedicos h5 {
        flex-basis: 100%;
      }

      #seccionTurnosMedicos br {
        display: none;
      }

      #seccionTurnosMedicos .circulo {
        width: auto;
        height: auto;
        min-width: 120px;
        min-height: 88px;
        border-radius: 16px;
        border-width: 2px;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
        margin: 0;
        padding: 16px 22px;
        transition: transform 0.15s ease, box-shadow 0.15s ease;
      }

      #seccionTurnosMedicos .circulo h1 {
        font-size: 1.4rem;
      }

      #seccionTurnosMedicos button:not(:disabled):hover .circulo {
        transform: translateY(-3px);
        box-shadow: 0 8px 18px rgba(0, 0, 0, 0.12);
      }

      #seccionTurnosMedicos button:not(:disabled):active .circulo {
        transform: scale(0.96);
        box-shadow: 0 2px 6px rgba(0, 0, 0, 0.10);
      }

      @media (min-width: 768px) {
        #seccionTurnosMedicos .circulo {
          min-width: 140px;
          min-height: 100px;
          padding: 18px 26px;
        }

        #seccionTurnosMedicos .circulo h1 {
          font-size: 1.6rem;
        }
      }

      @media (prefers-reduced-motion: reduce) {
        #seccionTurnosMedicos .circulo {
          transition: none;
        }
      }
    </style>
</head>

<input type="hidden" id="valor_consulta" value="{{$valorConsulta}}">
<input type="hidden" id="horario_seleccionado" value="">

<div class="row">
  <div class="col-md-2 mb-3">
      <div>     
          <img class="card-img-top img_medico_center" src="{{ asset('images/medicos/' . $medico->foto) }}" alt="">
      </div>
    </div>

    <div class="col-md-5 mb-3">
      <div>                               
          <div class="card-body">
            <h4 class="fontMedicoNombre fontColorHeader">{{$medico->apellido}}, {{$medico->nombre}}</h4>      
            <p class="fontColorHeader">Días y horarios de atención:</p>
            @include('turnos.seleccionar_dia_casos_especiales')
          </div>        
      </div>
    </div>    
    <div class="col-md-5 mb-3">
      <div> 
          @if($moduloRecetas == 1 && $esVideollamada == 1)  
           <div class="row">
            <h5 class="fontColorHeader fontMedicoNombre textoReceta">Solicitar receta:</h5> 
             <input type="hidden" name="paciente_domicilio" id="paciente_domicilio" value="{{$paciente->domicilio}}" />                                                
              <button onclick="modalRecetas()" class="rodri_button_receta divMarginCel botonReceta"><img class="card-img-top" src="{{ asset('images/iconos/receta1.png') }}"/></button>                                             
          </div>  
          @endif
          
          {{-- Mensajes de éxito/error --}}
          @if(session('success'))
          <div class="alert alert-success alert-dismissible fade show" role="alert" style="margin-bottom: 1rem;">
            {{ session('success') }}
            <button type="button" class="close" data-dismiss="alert" aria-label="Close">
              <span aria-hidden="true">&times;</span>
            </button>
          </div>
          @endif
          @if(session('error'))
          <div class="alert alert-danger alert-dismissible fade show" role="alert" style="margin-bottom: 1rem;">
            {{ session('error') }}
            <button type="button" class="close" data-dismiss="alert" aria-label="Close">
              <span aria-hidden="true">&times;</span>
            </button>
          </div>
          @endif
          
          {{-- Sección de Google Calendar --}}
          @if(!$paciente->google_calendar_access_token)
          <div hidden class="card-body mb-3" style="background-color: #f8f9fa; border: 1px solid #dee2e6; border-radius: 0.25rem; padding: 1rem;">
            <div class="d-flex align-items-center">
              <div class="flex-grow-1">
                <h6 class="fontColorHeader mb-1" style="font-weight: bold;">
                  📅 Recordatorios automáticos
                </h6>
                <p class="fontColorHeader mb-0" style="font-size: 0.9rem;">
                  Conecta tu Google Calendar para recibir recordatorios automáticos de tus turnos.
                </p>
              </div>
              <div class="ml-3">
                <button onclick="$('#modalGoogleCalendar').modal('show');" 
                        class="btn btn-primary btn-sm" 
                        style="white-space: nowrap;">
                  Conectar Google Calendar
                </button>
              </div>
            </div>
          </div>
          @else
          <div hidden class="card-body mb-2" style="background-color: #d4edda; border: 1px solid #c3e6cb; border-radius: 0.25rem; padding: 0.75rem;">
            <div class="d-flex align-items-center">
              <span style="color: #155724; font-size: 1.2rem; margin-right: 0.5rem;">✅</span>
              <span style="color: #155724; font-size: 0.9rem; font-weight: 500;">
                Google Calendar conectado. Tus turnos se guardarán automáticamente.
              </span>
            </div>
          </div>
          @endif
          
          <div class="card-body">
            <div id="aviso_cobro_banner" class="aviso-cobro-banner" role="alert" aria-live="polite">
              <strong id="aviso_cobro_banner_titulo"></strong>
              <p id="aviso_cobro_banner_texto" class="aviso-cobro-banner-texto mb-0"></p>
            </div>
            <h5 class="fontColorHeader fontMedicoNombre">Seleccione un dia:</h5>            
            @if($esVideollamada == 0)
              <form method="POST" action="{{ route('seleccionarturnohorario') }}">            
            @else
              <form method="POST" action="{{ route('seleccionarturnohorariovideollamada') }}">              
            @endif
              @csrf
              <input type="hidden" name="esVideollamada" id="esVideollamada" value="{{$esVideollamada}}" />
              @if($medico->id == 13 || $medico->id == 1)                                
                @if($medico->id == 13 && $tipoTurno == 1)
                  <input type="hidden" name="dias_deshabilitados" id="dias_deshabilitados" value="0,3,5,6" />
                  <input type="hidden" name="dias_habilitados" id="dias_habilitados" value="1,2,4" />
                @else
                  <input type="hidden" name="dias_deshabilitados" id="dias_deshabilitados" value="{{$dias_deshabilitados}}" />
                  <input type="hidden" name="dias_habilitados" id="dias_habilitados" value="{{$dias_habilitados}}" />
                @endif
                @if($medico->id == 1)
                  <input type="hidden" name="dias_deshabilitados" id="dias_deshabilitados" value="0,2,5,6" />
                  <input type="hidden" name="dias_habilitados" id="dias_habilitados" value="1,3,4" />
                @endif                                
              @else
                <input type="hidden" name="dias_deshabilitados" id="dias_deshabilitados" value="{{$dias_deshabilitados}}" />
                <input type="hidden" name="dias_habilitados" id="dias_habilitados" value="{{$dias_habilitados}}" />
              @endif
              <input type="hidden" name="end_date" id="end_date" value="{{$end_date}}" />
              <input type="hidden" id="medico_id" name="medico" value="{{$medico->id}}" />             
              <input type="hidden" id="tipoTurno" name="tipoTurno" value="{{$tipoTurno}}" />
              <input type="hidden" id="especialidad_id" name="especialidad" value="{{$medico->especialidad}}" />
              <input type="hidden" id="consultorio_id" name="consultorio" value="{{$consultorio->id}}" />
              <input type="hidden" id="paciente_id" name="paciente_id" value="{{$paciente->id}}" />
              <input type="hidden" name="especialidad_nombre_flujo" id="especialidad_nombre_flujo" value="{{ $especialidad_nombre_flujo ?? '' }}" />
              <input type="hidden" name="especialidad_id" value="{{ $especialidad_id ?? '' }}" />
              <input type="hidden" name="primer_control" id="primer_control" value="{{$primerControl}}" />
              <input type="hidden" id="diferencia_dias_id" value="{{$diferenciaDias}}" />
              <div class="input-group">
                  <input type="text" class="form-control editText" name="fecha_seleccionada" id="fecha_seleccionada" placeholder="Click aqui para seleccionar la fecha" required autocomplete="off">
              </div>
              <div class="row">
                <div class="col-md-7">
                  <div id="datepicker-container" style="display: inline-block;"></div>
                </div>
                <div class="col-md-5">
                  @if($diferenciaDias < 0)
                    <?php $diferenciaDias = -1*$diferenciaDias; ?>
                    <p hidden class="letrasrojo"><i hidden>En {{$diferenciaDias}} dias se habilitaran nuevos turnos</i></p>
                  @else
                    <p class="fontColorHeader"><i><strong>Sugerencia: fechas disponibles más cercanas</strong></i></p>
                    <ul id="sugerencia-fechas-list" class="fontColorHeader">
                      <li class="fontColorHeader">Cargando...</li>
                    </ul>
                  @endif
                </div>
              </div>                                            
              @if(($moduloDiferencialObraSocial ?? 0) == 1 && isset($diferencialPaciente) && $diferencialPaciente->encontrado)
                <p class="fontColorHeader mb-1"><strong>Valor diferencial para su obra social ({{ $diferencialPaciente->nombre_obra }}):</strong> ${{ number_format($diferencialPaciente->importe, 0, ',', '.') }}</p>
                <p class="fontColorHeader small mb-0"><i>Otras obras sociales: <a href="#" class="text-danger" onclick="showObraSocialDiferncial(); return false;">ver listado completo</a>.</i></p>
              @endif
              <br>
                 <div hidden class="contenedor3">                           
                    <button hidden id="buttonContinuar" class="contenido3 rodri_button">Continuar</button>
                </div>                             
            </form>
                <div hidden class="contenedor3">                           
                    <button disabled id="buttonContinuarDisabled" class="contenido3 rodri_button_disabled">Continuar</button>
                </div> 
          </div>        
      </div>
    </div>
</div>

<div class="row">  
  <div id="seccionTurnosMedicos" class="col-12"></div>
</div>

<div id="snackbar"><p>La receta ha sido solicitada</p></div>

@include('modal.modal_msj_medico')
@include('modal.modal_recetas')
@include('modal.snackbar')
@include('modal.modal_coronavirus')
@include('modal.modal_coronavirus2')
@include('modal.modal_coronavirus3')
@include('modal.modal_mensaje')
@include('modal.modals_confirm_fail_turnos')
@include('modal.modal_obra_social_diferencial')

{{-- Modal de Google Calendar --}}
@if(!$paciente->google_calendar_access_token)
<div class="modal fade" id="modalGoogleCalendar" tabindex="-1" role="dialog" aria-labelledby="modalGoogleCalendarLabel" aria-hidden="true" data-backdrop="static" data-keyboard="false">
  <div class="modal-dialog modal-dialog-centered modal-lg" role="document">
    <div class="modal-content">
      <div class="modal-header" style="background-color: #4285f4; color: white;">
        <h4 class="modal-title" id="modalGoogleCalendarLabel" style="font-weight: bold;">
          📅 Recordatorios Automáticos de Turnos
        </h4>
        <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="color: white; opacity: 0.8;">
          <span aria-hidden="true">&times;</span>
        </button>
      </div>
      <div class="modal-body" style="padding: 1.5rem;">
        <div style="background-color: #fff3cd; border-left: 4px solid #ffc107; padding: 1rem; margin-bottom: 1.5rem; border-radius: 0.25rem;">
          <p class="mb-1" style="font-size: 1rem; color: #856404; font-weight: 600;">
          <strong>⚠️ Información importante sobre la autorización:</strong>
          </p>
          <p class="mb-0" style="font-size: 0.95rem; color: #856404; line-height: 1.6;">
            Para poder agregar recordatorios automáticos de tus turnos en tu Google Calendar, necesitamos tu autorización. 
            Al hacer clic en "Autorizar y Conectar", serás redirigido a Google para que autorices el acceso a tu calendario. 
            <strong>Este proceso es seguro y solo necesitas hacerlo una vez.</strong>
          </p>
        </div>
        
        <div style="margin-bottom: 1.5rem;">
          <h5 style="color: #333; font-weight: 600; margin-bottom: 1rem;">
            ¿Qué beneficios obtienes?
          </h5>
          <ul style="font-size: 0.95rem; line-height: 1.8; color: #555; padding-left: 1.5rem;">
            <li><strong>Recordatorios automáticos</strong> el día anterior a tu turno</li>
            <li><strong>Sin esfuerzo:</strong> No necesitas hacer nada más, se guarda automáticamente</li>
            <li><strong>Acceso desde cualquier dispositivo:</strong> Puedes ver tus turnos en tu celular, tablet o computadora</li>
            <li><strong>Integración completa:</strong> Tus turnos aparecen directamente en tu calendario de Google</li>
          </ul>
        </div>
        
        <div style="background-color: #e7f3ff; border: 1px solid #b3d9ff; padding: 1rem; border-radius: 0.25rem; margin-bottom: 1.5rem;">
          <p class="mb-0" style="font-size: 0.9rem; color: #004085;">
            <strong>🔒 Seguridad:</strong> Solo solicitamos acceso para agregar eventos a tu calendario. 
            No accedemos a tus datos personales ni a otros eventos de tu calendario.
          </p>
        </div>
      </div>
      <div class="modal-footer" style="border-top: 1px solid #dee2e6; padding: 1rem 1.5rem;">
        <button type="button" class="btn btn-secondary" data-dismiss="modal" style="font-weight: 500;">
          Cancelar
        </button>
        <a href="{{ url('/google-calendar/authorize?paciente_id=' . $paciente->id . '&return_url=' . urlencode(request()->url())) }}" 
           class="btn btn-primary" 
           style="font-weight: 600; padding: 0.5rem 1.5rem;"
           onclick="event.preventDefault(); window.location.href = this.href;">
          🔗 Autorizar y Conectar Google Calendar
        </a>
      </div>
    </div>
  </div>
</div>

<script>
  // TEMPORALMENTE DESHABILITADO: No mostrar el modal de autorización de Google Calendar al cargar
  // $(document).ready(function() {
  //   setTimeout(function() {
  //     $('#modalGoogleCalendar').modal('show');
  //   }, 500);
  // });
</script>
@endif

@php
    $confirmDiferencialPayload = null;
    if (isset($diferencialPaciente)) {
        $confirmDiferencialPayload = [
            'encontrado' => (bool) ($diferencialPaciente->encontrado ?? false),
            'nombre_obra' => $diferencialPaciente->nombre_obra ?? null,
            'importe' => isset($diferencialPaciente->importe) ? (float) $diferencialPaciente->importe : null,
            'mensaje' => $diferencialPaciente->mensaje ?? null,
        ];
    }
    $logEspecialidadNombre = $especialidad_nombre_flujo ?? \Illuminate\Support\Facades\DB::table('especialidads')
        ->where('id', $medico->especialidad)
        ->value('nombre');
@endphp

<script type="text/javascript">  

$.ajaxSetup({
    headers: {
      'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
    }
  });

  var confirmDiferencialOs = @json($confirmDiferencialPayload);
  var moduloDiferencialObraSocialActivo = @json((($moduloDiferencialObraSocial ?? 0) == 1));

  // Opciones del tipo de turno elegido (ej. "Consulta con opciones" -> Estudio 1/2/3), configurables
  // desde el admin. Si hay opciones, el paciente elige una al confirmar el turno (ver #seccion_tipo_turnos).
  var opcionesTipoTurno = @json($opcionesTipoTurno ?? []);
  var tieneOpcionesTipoTurno = opcionesTipoTurno.length > 0;

  var medico_id = document.getElementById("medico_id").value;
  console.log('[Seleccionar día] Especialidad del especialista', {
    medico_id: medico_id,
    especialidad_id: document.getElementById('especialidad_id').value,
    especialidad_nombre: @json($logEspecialidadNombre)
  });

  var dias_deshabilitados = document.getElementById("dias_deshabilitados").value;
  var dias_habilitados = document.getElementById("dias_habilitados").value;
  if(medico_id == 29) { // eli
    dias_deshabilitados = "0,1,3,5,6";
    dias_habilitados = "2,4";
  }
  if(medico_id == 30) { // anto
    dias_deshabilitados = "0,2,4,5,6";
    dias_habilitados = "1,3";
  }

  var end_date = document.getElementById("end_date").value;  
  var fechasDisponibles = [];
  var fechasSinTurnos = [];
  /** Evita recursión: setDate dispara changeDate en ambos pickers y llamaba otra vez a manejarSeleccionFecha. */
  var _sincronizandoFechaDatepicker = false;

  function manejarSeleccionFecha(fechaDate) {
    if (!fechaDate) return;
    if (_sincronizandoFechaDatepicker) return;
    _sincronizandoFechaDatepicker = true;
    try {
      var fecha = ('0' + fechaDate.getDate()).slice(-2) + '/' + ('0' + (fechaDate.getMonth() + 1)).slice(-2) + '/' + fechaDate.getFullYear();

      $('#fecha_seleccionada').val(fecha);

      if ($('#datepicker-container').data('datepicker')) {
        $('#datepicker-container').datepicker('setDate', fechaDate);
      }
      if ($('#fecha_seleccionada').data('datepicker')) {
        $('#fecha_seleccionada').datepicker('setDate', fechaDate);
      }
    } finally {
      _sincronizandoFechaDatepicker = false;
    }

    setTimeout(function() {
      var fechaActual = $('#fecha_seleccionada').val();
      if (fechaActual) {
        actualizarHorarios();
      }
    }, 200);
  }
  
  // Cargar fechas disponibles desde el endpoint
  function cargarFechasDisponibles() {
    var medico_id = document.getElementById("medico_id").value;
    var tipoTurno = document.getElementById("tipoTurno").value;
    var esVideollamada = document.getElementById("esVideollamada").value;
    var consultorio = document.getElementById("consultorio_id").value;
    var primer_control = document.getElementById("primer_control").value;
    
    // Calcular fecha hasta (end_date)
    var fechaHasta = end_date;
    var fechaDesde = new Date();
    
    // Convertir end_date si viene como '+180d'
    if (typeof fechaHasta === 'string' && fechaHasta.startsWith('+')) {
      var dias = parseInt(fechaHasta.replace(/\D/g, ''));
      fechaHasta = new Date();
      fechaHasta.setDate(fechaHasta.getDate() + dias);
      fechaHasta = fechaHasta.toISOString().split('T')[0];
    } else if (typeof fechaHasta === 'string' && fechaHasta.includes('/')) {
      // Ya viene en formato DD/MM/YYYY, convertir a YYYY-MM-DD
      var fechaArray = fechaHasta.split('/');
      fechaHasta = fechaArray[2] + '-' + fechaArray[1] + '-' + fechaArray[0];
    }
    
    var fechaDesdeStr = fechaDesde.toISOString().split('T')[0];
    
    // Convertir formato de fecha para el endpoint (DD/MM/YYYY)
    var fechaDesdeFormato = fechaDesdeStr.split('-').reverse().join('/');
    var fechaHastaFormato = fechaHasta.split('-').reverse().join('/');
    
    $.ajax({
      type: 'POST',
      dataType: 'JSON',
      url: '/get_fechas_disponibles',
      data: {
        medico: medico_id,
        tipoTurno: tipoTurno,
        esVideollamada: esVideollamada,
        consultorio: consultorio,
        primer_control: primer_control,
        fecha_desde: fechaDesdeFormato,
        fecha_hasta: fechaHastaFormato,
        _token: '{{csrf_token()}}'
      },
      success: function(data) {
        fechasDisponibles = data.fechas || [];
        fechasSinTurnos = data.fechasSinTurnos || [];
        
        // Actualizar lista "Sugerencia: fechas disponibles más cercanas" con las mismas fechas del datepicker
        var $lista = $('#sugerencia-fechas-list');
        if ($lista.length) {
          $lista.empty();
          if (fechasDisponibles.length === 0) {
            $lista.append('<li class="fontColorHeader">No hay fechas disponibles en el rango mostrado.</li>');
          } else {
            var maxSugerencias = Math.min(3, fechasDisponibles.length);
            for (var s = 0; s < maxSugerencias; s++) {
              $lista.append('<li class="fontColorHeader">' + fechasDisponibles[s] + '</li>');
            }
          }
        }
        
        // Refrescar celdas (verde/rojo); luego una sola sincronización de fecha (manejarSeleccionFecha carga horarios)
        setTimeout(function() {
          if ($('#datepicker-container').data('datepicker')) {
            $('#datepicker-container').datepicker('update');
          }
          if ($('#fecha_seleccionada').data('datepicker')) {
            $('#fecha_seleccionada').datepicker('update');
          }
          if (fechasDisponibles.length > 0) {
            var primeraFecha0 = fechasDisponibles[0];
            var fa = primeraFecha0.split('/');
            var fd = new Date(parseInt(fa[2], 10), parseInt(fa[1], 10) - 1, parseInt(fa[0], 10));
            manejarSeleccionFecha(fd);
          }
        }, 120);
      },
      error: function(xhr, status, error) {
        console.error('Error al cargar fechas disponibles:', error);
      }
    });
  }

  // Función para inicializar los datepickers
  function inicializarDatepickers() {
    // Inicializar datepicker inline en el contenedor (siempre visible)
    $('#datepicker-container').datepicker({
      weekStart: 0,
      language: "es",
      startDate: '-0d',
      endDate: end_date,
      keyboardNavigation: false,
      forceParse: false,
      autoclose: false,
      daysOfWeekHighlighted: dias_habilitados, 
      daysOfWeekDisabled: dias_deshabilitados,
      beforeShowDay: function(date) {
        // Médico 1: no permitir seleccionar fechas a partir de abril
        if (medico_id == 1) {
          var abrilPrimero = new Date(date.getFullYear(), 3, 1); // mes 3 = abril
          if (date >= abrilPrimero) {
            return { enabled: false };
          }
        }

        // Formatear fecha como DD/MM/YYYY
        var fechaStr = ('0' + date.getDate()).slice(-2) + '/' + ('0' + (date.getMonth() + 1)).slice(-2) + '/' + date.getFullYear();
        
        // Verificar si la fecha está en el array de fechas disponibles
        var disponible = fechasDisponibles.indexOf(fechaStr) !== -1;
        
        // Verificar si la fecha está en el array de fechas sin turnos
        var sinTurnos = fechasSinTurnos.indexOf(fechaStr) !== -1;
        
        var result = {
          enabled: true
        };
        
        if (disponible) {
          result.classes = 'dia-disponible';
        } else if (sinTurnos) {
          result.classes = 'dia-sin-turnos';
        }
        
        return result;
      }
    });
    
    // Inicializar datepicker en el input (oculto, para compatibilidad)
    $('#fecha_seleccionada').datepicker({
      weekStart: 0,
      language: "es",
      startDate: '-0d',
      endDate: end_date,
      keyboardNavigation: false,
      forceParse: false,
      autoclose: false,
      daysOfWeekHighlighted: dias_habilitados, 
      daysOfWeekDisabled: dias_deshabilitados,
      beforeShowDay: function(date) {
        // Médico 1: no permitir seleccionar fechas a partir de abril
        if (medico_id == 1) {
          var abrilPrimero = new Date(date.getFullYear(), 3, 1); // mes 3 = abril
          if (date >= abrilPrimero) {
            return { enabled: false };
          }
        }

        var fechaStr = ('0' + date.getDate()).slice(-2) + '/' + ('0' + (date.getMonth() + 1)).slice(-2) + '/' + date.getFullYear();
        var disponible = fechasDisponibles.indexOf(fechaStr) !== -1;
        var sinTurnos = fechasSinTurnos.indexOf(fechaStr) !== -1;
        var result = { enabled: true };
        if (disponible) {
          result.classes = 'dia-disponible';
        } else if (sinTurnos) {
          result.classes = 'dia-sin-turnos';
        }
        return result;
      }
    });
    
    // Cuando se seleccione una fecha en el datepicker inline
    $('#datepicker-container').on('changeDate', function(e) {
      if (e && e.date) {
        manejarSeleccionFecha(e.date);
      }
    });
    
    // También capturar cambios en el input
    $('#fecha_seleccionada').on('changeDate', function(e) {
      if (e && e.date) {
        manejarSeleccionFecha(e.date);
      }
    });
    
    // Fallback: capturar cambios en el valor del input
    $('#fecha_seleccionada').on('change', function() {
      var valor = $(this).val();
      if (valor && valor.length > 0) {
        setTimeout(function() {
          actualizarHorarios();
        }, 200);
      }
    });
    
    // Un solo refuerzo por clic: changeDate ya sincroniza; evitar segunda llamada a manejarSeleccionFecha
    $(document).on('click', '#datepicker-container .datepicker-days tbody td:not(.old):not(.new):not(.disabled)', function() {
      setTimeout(function() {
        if (_sincronizandoFechaDatepicker) return;
        var selectedDate = $('#datepicker-container').datepicker('getDate');
        if (selectedDate) {
          manejarSeleccionFecha(selectedDate);
        }
      }, 100);
    });
  }
  
  // Inicializar datepickers primero (aunque aún no tengan las fechas)
  inicializarDatepickers();
  
  // Luego cargar fechas disponibles - esto actualizará los datepickers automáticamente
  setTimeout(function() {
    cargarFechasDisponibles();
  }, 200);

  function borrarSeccion(seccion){
    var myNode = document.getElementById(seccion);
    while (myNode.firstChild) {
           myNode.removeChild(myNode.firstChild);
    }
  }

  function validarNotNull() {
    var medico = document.getElementById("medico_id").value;    
    var fecha_seleccionada = document.getElementById("fecha_seleccionada").value;
    if(fecha_seleccionada != null) {
       document.getElementById("buttonContinuar").hidden = false;
       document.getElementById("buttonContinuarDisabled").hidden = true;
     } else{
       document.getElementById("buttonContinuar").hidden = true;
       document.getElementById("buttonContinuarDisabled").hidden = false;
     }
     // validarLucia(medico, fecha_seleccionada);
     if(medico == 6 && fecha_seleccionada != null) {
        var newDateArray = fecha_seleccionada.split("/");
        var newDate = new Date(newDateArray[2]+"-"+newDateArray[1]+"-"+newDateArray[0]);
        var agostDate = new Date('2022-08-01');   

        if(newDate > agostDate){
          document.getElementById("buttonContinuar").hidden = true;
          document.getElementById("buttonContinuarDisabled").hidden = false;    
        } else {
          document.getElementById("buttonContinuar").hidden = false;
          document.getElementById("buttonContinuarDisabled").hidden = true;
        }
     }
     // para volver todo para atras debo comentar este metodo
     //actualizarHorarios();
  }

  function showObraSocialDiferncial() {
    var medico_id = document.getElementById("medico_id").value;    
    mostrarArancelDiferencial()
  }

  function turnoReservaOnlineActiva(t) {
    if (!t || t.reserva_online === undefined || t.reserva_online === null) {
      return true;
    }
    return parseInt(t.reserva_online, 10) === 1;
  }

  function actualizarHorarios() {
    var medico = document.getElementById("medico_id").value;    
    var fecha_seleccionada = document.getElementById("fecha_seleccionada").value;
    var tipoTurno = document.getElementById("tipoTurno").value;
    var paciente_id = document.getElementById("paciente_id").value;
    var primer_control = document.getElementById("primer_control").value;
    var dias_deshabilitados = document.getElementById("dias_deshabilitados").value;
    var esVideollamada = 0;//document.getElementById("fecha_seleccionada").value;
    var consultorio = document.getElementById("consultorio_id").value;  
      
    let [dia, mes, anio] = fecha_seleccionada.split("/");    
    let fechaFormateada = `${anio}-${mes}-${dia}`;

    // Mensaje especial del médico: solo al cargar la vista (window.onload), no en cada cambio de fecha.

    /*if(medico == 29 && fechaFormateada >= '2025-10-01') {      
      document.getElementById("modalMensajeTitulo").innerHTML = "AVISO";
      document.getElementById("modalMensajeTexto").innerHTML = "¡Hola! Me encuentro de licencia por maternidad hasta nuevo aviso. Durante este tiempo -para turnos programados- me van a estar ayudando dos colegas, especialistas en Pediatría, Florencia García Elliot y Antonela Luini. Los turnos podrán obtenerlos a través de la página www.turnosonlinebb.com, o bien comunicandose al teléfono de la secretaria: 2915134858. Nos vemos al regreso! Saludos!";            
        
        $('#modalMensaje').modal();
      return;      
    } */
    
    $.ajax({
       type:'POST',
       dataType:'JSON',
       url:'/get_horarios_medico',
       data:{paciente_id:paciente_id, medico:medico, fecha_seleccionada:fecha_seleccionada, tipoTurno:tipoTurno, primer_control:primer_control, dias_deshabilitados:dias_deshabilitados, esVideollamada:esVideollamada, consultorio:consultorio ,_token: '{{csrf_token()}}'},
       success:function(data){        
          //document.getElementById("seccionTurnosMedicos").scrollIntoView({ behavior: 'smooth' });
          navigateToSeccion('seccionTurnosMedicos');
          borrarSeccion("seccionTurnosMedicos");
          var seccion = document.getElementById("seccionTurnosMedicos");
          var h1 = document.createElement("h5");
          var br = document.createElement("br");
          if(data.hayTurnoLibre == 0) {            
            // mostrar no hay turnos disponibles
            h1.setAttribute("class", "fontColorHeader fontMedicoNombre");
            h1.innerHTML = "No hay turnos disponibles para la fecha seleccionada, por favor seleccione otra fecha.";                        
            seccion.appendChild(h1);
            seccion.appendChild(br);
          } else {
            if(data.hayTurnoLibre == 1) {            
              h1.innerHTML = "Seleccione un horario";                        
              h1.setAttribute("class", "fontColorHeader fontMedicoNombre");
              seccion.appendChild(h1);
              seccion.appendChild(br);

              for(let i = 0; i < data.turnos.length; i++) {
                var row = data.turnos[i];
                var button1 = document.createElement("button");
                button1.setAttribute("class", "btn btn-primary-outline");
                var usaBloqueDoble = (primer_control == 1 && parseInt(data.moduloPrimerControlDoble, 10) === 1 && row.horario2);
                if(usaBloqueDoble){
                  let h1b = row.horario;
                  let h2b = row.horario2;
                  button1.onclick = function() {
                    modalConfirmarPrimerControl(h1b, h2b);
                  };
                } else if(primer_control == 1){
                  let hb = row.horario;
                  button1.onclick = function() {
                    modalConfirmar(hb);
                  };
                } else {
                  let hb = row.horario;
                  button1.onclick = function() {
                    modalConfirmar(hb);
                  };
                }
                var h1el = document.createElement("h1");
                h1el.setAttribute("class", "turno_text_size");
                h1el.innerHTML = row.horario;
                var div = document.createElement("div");
                var ocupado = (parseInt(row.libre, 10) !== 1);
                var puedeReservar = (!ocupado && turnoReservaOnlineActiva(row));
                var fueraVentana = (!ocupado && !turnoReservaOnlineActiva(row));
                if(ocupado){
                  div.setAttribute("class", "circulo circulo_ocupado img_turno");
                  button1.disabled = true;
                } else if(fueraVentana){
                  div.setAttribute("class", "circulo circulo_fuera_ventana img_turno");
                  button1.disabled = true;
                } else {
                  div.setAttribute("class", "circulo img_turno");
                }

                div.appendChild(h1el);
                button1.appendChild(div);

                seccion.appendChild(button1);
              }
            } else {
              if(data.hayTurnoLibre == 2) {
                h1.innerHTML = "Feriado. Por favor seleccione otra fecha. "; 
                h1.setAttribute("class", "fontColorHeader fontMedicoNombre");                       
                seccion.appendChild(h1);
                seccion.appendChild(br);
              } else {
                // turnos libres == 3
                h1.innerHTML = "Ya tiene un turno registrado para este mes, para registrar un nuevo turno por favor comunicarse con el consultorio (Tel: "+data.consultorio.telefono+").<br> Muchas Gracias!";                        
                h1.setAttribute("class", "fontColorHeader fontMedicoNombre");
                seccion.appendChild(h1);
                seccion.appendChild(br);  
              }
          } 
        }                                                                              
       } 
    });
  }

  function navigateToSeccion(seccion) {
    var target = document.getElementById(seccion);
    if (target) {
      target.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
  }

  function formatearNumero(numero) {
        return numero.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ".");
  }

  /**
   * Gate de "mostrar diferencial por obra social": módulo activo para el médico
   * (moduloDiferencialObraSocialActivo, calculado server-side) Y valor cargado
   * para la obra social del paciente (confirmDiferencialOs.encontrado).
   * Nombrada distinto de mostrarArancelDiferencial() (la que abre/cierra el modal
   * de listado completo, definida en modal.modal_obra_social_diferencial) para no
   * pisarla: antes ambas se llamaban igual y la última en cargar ganaba.
   */
  function debeMostrarDiferencialObraSocial() {
    return moduloDiferencialObraSocialActivo && !!confirmDiferencialOs && !!confirmDiferencialOs.encontrado;
  }

  /**
   * Módulo 14 (un solo turno vigente): si el paciente ya tiene turnos vigentes con el médico, se le avisa que
   * al confirmar el nuevo se cancelan. Guarda la lista para confirmarTurno().
   */
  function textoHtmlTurnosPrevios(turnosPrevios) {
    window.turnosPreviosACancelar = turnosPrevios || [];
    if (window.turnosPreviosACancelar.length === 0) {
      return '';
    }
    var detalle = window.turnosPreviosACancelar.map(function(t) {
      return '<b>' + t.fecha + '</b> a las <b>' + t.horario + ' hs</b>';
    }).join(', ');
    var plural = window.turnosPreviosACancelar.length > 1;
    return "<br><br><span class='letrasrojo'><b>Atención:</b> usted ya tiene " + (plural ? "turnos" : "un turno") +
      " con este especialista el " + detalle + ". Al confirmar este nuevo turno, " +
      (plural ? "esos turnos serán cancelados" : "ese turno será cancelado") + ".</span>";
  }

  function textoHtmlDiferencialObraSocialConfirm() {
    if(debeMostrarDiferencialObraSocial() === false) {
      return '';
    }
    if (confirmDiferencialOs.importe != null) {
      var nombre = String(confirmDiferencialOs.nombre_obra || '')
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
      var imp = formatearNumero(Math.round(Number(confirmDiferencialOs.importe)));
      return '<br><br><b>Valor diferencial para su obra social (' + nombre + '): $' + imp + '</b>';
    }
    return '';
  }

  function modalConfirmarPrimerControl(horario1,horario2){
    var paciente_id = document.getElementById("paciente_id").value;         
    var medico_id = document.getElementById("medico_id").value;
    var consultorio = document.getElementById("consultorio_id").value;
    //var dia = document.getElementById("dia").value;   
    var fechaTurno = document.getElementById("fecha_seleccionada").value;
    var primerControl = document.getElementById("primer_control").value;        
    var esVideollamada = document.getElementById("esVideollamada").value;  
    var tipoTurno = document.getElementById("tipoTurno").value;      
    //alert("modalConfirmarPrimerControl");

     $.ajax({
         type:'POST',
         dataType:'JSON',
         url:'/registrar_turno_primer_control',
         data:{paciente_id :paciente_id, medico_id:medico_id, consultorio:consultorio, dia:fechaTurno, fechaTurno:fechaTurno, horario1:horario1,horario2:horario2, primerControl: primerControl, tipoTurno:tipoTurno, esVideollamada:esVideollamada, especialidad_nombre_flujo: document.getElementById('especialidad_nombre_flujo').value, _token: '{{csrf_token()}}'},
         success:function(data){              
           if(data.turnoRegistrado == 0){                      
              $('#modalTurnoFail').modal();                  
          }
          if(data.turnoRegistrado == 1){        
                $('#horario').val(data.horario);
                $('#turno_id').val(data.turno_id);
                var paciente = data.paciente.apellido +", "+ data.paciente.nombre;
                var fechaAux = data.datosTurno.fechaTurno.split("-");
                var fecha = fechaAux[2]+"/"+fechaAux[1]+"/"+fechaAux[0];
                var medicoSexo = "la Dra. ";
                var extraMensaje = "";
                
                if(data.medico.sexo.localeCompare('M') == 0) {                  
                    medicoSexo = "el Dr. ";
                  
                }
                var valorConsulta = document.getElementById("valor_consulta").value;
                var medico = data.medico.apellido +", "+data.medico.nombre;
                var horario = data.datosTurno.horario;

                var modalConfirmar_texto = "El turno será registrado a nombre de <b>"+paciente+"</b> el dia <b>"+fecha+"</b> a las <b> "+horario+" hs, </b> con "+medicoSexo+" <b> "+medico+". </b>";

                if(valorConsulta != 0) {
                  var valorNumerico = parseFloat(valorConsulta) || 0;  
                  modalConfirmar_texto += "<br><br><b>El valor de la consulta es de $"+formatearNumero(valorNumerico)+"</b><br>";
                }                                
                modalConfirmar_texto += extraMensaje;
                modalConfirmar_texto += textoHtmlDiferencialObraSocialConfirm();

                modalConfirmar_texto += textoHtmlTurnosPrevios(data.turnosPrevios);
                document.getElementById("modalConfirmar_texto").innerHTML = modalConfirmar_texto;
                
                document.getElementById("modalTurnoOk_fecha_seleccionada").innerHTML = "<b>Fecha: </b>" + fecha;
                document.getElementById("modalTurnoOk_horario").innerHTML = "<b>Horario: </b>" + horario;
                document.getElementById("modalTurnoOk_medico").innerHTML = "<b>Especialista: </b>" + medico;
                var consultorio = data.consultorio.direccion;
                
                if(data.medico.id == 12){
                  if(data.datosTurno.dia == 5) {
                    consultorio = "Garibaldi 44";
                  } else {
                    consultorio = "Blandengues 505";
                  }
                }
                
                if(data.medico.id == 24){
                  if(data.datosTurno.dia == 1 || data.datosTurno.dia == 5) {
                    consultorio = "Luiggi 463";
                  }
                }

                if(data.medico.id == 32){
                  if(data.datosTurno.dia == 2) {
                    consultorio = "Alvarado 575";
                  }
                }

                if(data.medico.id == 43) {
                  if(data.datosTurno.dia == 1 || data.datosTurno.dia == 3 || data.datosTurno.dia == 5) {
                    consultorio = "Luiggi 463";
                  }
                  if(data.datosTurno.dia == 2) {
                    consultorio = "Gimnasio EFI (Jorge Walsh 31)";
                  }
                  if(data.datosTurno.dia == 4) {
                    const horarioTarde = ['15:00', '15:30', '16:00', '16:30', '17:00', '17:30', '18:00', '18:30'];
                    if (horario && horarioTarde.includes(horario)) {                        
                      consultorio = "Gimnasio EFI (Jorge Walsh 31)";
                    } else {
                      consultorio = "Luiggi 463";    
                    }                    
                  }
                }

                if(data.medico.id == 2) {                  
                  consultorio = "Equipo Dubie ";
                }              
                document.getElementById("modalTurnoOk_direccion").innerHTML = "<b>Dirección: </b>" + consultorio;            
                document.getElementById("seccion_tipo_turnos").hidden = !tieneOpcionesTipoTurno;

                // Guardar URL del recordatorio para abrir cuando se confirme el modal
                // Si el evento ya se agregó automáticamente a Google Calendar, mostrar mensaje de éxito
                if(data.calendar_event_added) {
                    console.log('✅ Evento agregado automáticamente a Google Calendar');
                    // Mostrar mensaje de éxito en el modal
                    var calendarMessage = document.getElementById('modalTurnoOk_calendar_message');
                    if(calendarMessage) {
                        calendarMessage.style.display = 'block';
                    }
                    // Limpiar URLs guardadas
                    window.calendarReminderUrl = null;
                    window.calendarIcsContent = null;
                } else {
                    // Ocultar mensaje si no se agregó automáticamente
                    var calendarMessage = document.getElementById('modalTurnoOk_calendar_message');
                    if(calendarMessage) {
                        calendarMessage.style.display = 'none';
                    }
                }
                
                if(data.google_calendar_reminder_url && data.google_calendar_reminder_url !== null && data.google_calendar_reminder_url !== 'null') {
                    // Guardar URL del recordatorio para abrir cuando se confirme el modal
                    window.calendarReminderUrl = data.google_calendar_reminder_url;
                    window.calendarIcsContent = null;
                    console.log('📅 URL de recordatorio guardada. Se abrirá cuando confirmes el turno.');
                    console.log('URL:', data.google_calendar_reminder_url);
                } else if(data.ics_content) {
                    // Fallback: Guardar contenido .ics para abrir cuando se confirme
                    window.calendarReminderUrl = null;
                    window.calendarIcsContent = data.ics_content;
                    console.log('📅 Contenido .ics guardado. Se abrirá cuando confirmes el turno.');
                } else {
                    // Limpiar URLs guardadas
                    window.calendarReminderUrl = null;
                    window.calendarIcsContent = null;
                }

                $('#modalConfirmar').modal();
          }
           if(data.turnoRegistrado == 2){                      
              $('#modalTurnoFail2').modal();                  
          }            
        }
      });
  }

  window.turnoRequierePago = false;
  window.horarioPagoPendiente = null;

  function mostrarModalPreviewPago(horario, importeReserva, turnosPrevios) {
    var paciente_id = document.getElementById("paciente_id").value;
    var medico_id = document.getElementById("medico_id").value;
    var fechaTurno = document.getElementById("fecha_seleccionada").value;
    var fechaAux = fechaTurno.split("/");
    var fecha = fechaAux[0] + "/" + fechaAux[1] + "/" + fechaAux[2];
    var importeFmt = parseFloat(importeReserva) || 0;

    document.getElementById("modalConfirmar_texto").innerHTML =
      "Para confirmar su turno el <b>" + fecha + "</b> a las <b>" + horario + " hs</b> " +
      "debe abonar la reserva online de <b>$" + formatearNumero(importeFmt) + "</b>. " +
      "Será redirigido a Mercado Pago al continuar." +
      textoHtmlTurnosPrevios(turnosPrevios);

    document.getElementById("turno_id").value = '';
    window.horarioPagoPendiente = horario;
    window.turnoRequierePago = true;
    $('#modalConfirmar').modal();
  }

  function iniciarPagoReserva(horario) {
    var paciente_id = document.getElementById("paciente_id").value;
    var medico_id = document.getElementById("medico_id").value;
    var consultorio = document.getElementById("consultorio_id").value;
    var fechaTurno = document.getElementById("fecha_seleccionada").value;
    var primerControl = document.getElementById("primer_control").value;
    var esVideollamada = document.getElementById("esVideollamada").value;
    var tipoTurno = document.getElementById("tipoTurno").value;

    $.ajax({
      type: 'POST',
      dataType: 'JSON',
      url: '/turno/iniciar_pago',
      data: {
        paciente_id: paciente_id,
        medico_id: medico_id,
        consultorio: consultorio,
        fechaTurno: fechaTurno,
        horario: horario,
        primerControl: primerControl,
        esVideollamada: esVideollamada,
        tipoTurno: tipoTurno,
        especialidad_nombre_flujo: document.getElementById('especialidad_nombre_flujo').value,
        _token: '{{csrf_token()}}'
      },
      success: function(data) {
        if (data.ok && data.init_point) {
          sessionStorage.setItem('mp_pending_intent', String(data.intent_id || ''));
          sessionStorage.setItem('mp_pending_paciente', String(paciente_id));
          window.location.href = data.init_point;
        } else {
          document.getElementById('modalTurnoFailMP_texto').innerText = data.message || 'No se pudo iniciar el pago.';
          $('#modalTurnoFailMP').modal();
        }
      }
    });
  }

  function cancelarPagoPendienteAlmacenado() {
    var intentId = sessionStorage.getItem('mp_pending_intent');
    var pacienteId = sessionStorage.getItem('mp_pending_paciente') || document.getElementById('paciente_id').value;
    sessionStorage.removeItem('mp_pending_intent');
    sessionStorage.removeItem('mp_pending_paciente');
    if (!intentId) {
      return;
    }
    $.ajax({
      type: 'POST',
      dataType: 'JSON',
      url: '/turno/cancelar_pago_pendiente',
      data: {
        intent_id: intentId,
        paciente_id: pacienteId,
        _token: '{{csrf_token()}}'
      }
    });
  }

  window.addEventListener('pageshow', function (event) {
    if (event.persisted && sessionStorage.getItem('mp_pending_intent')) {
      cancelarPagoPendienteAlmacenado();
      window.turnoRequierePago = false;
      window.horarioPagoPendiente = null;
    }
  });

  function ejecutarRegistrarTurno(horario) {
    var paciente_id = document.getElementById("paciente_id").value;
    var medico_id = document.getElementById("medico_id").value;
    var consultorio = document.getElementById("consultorio_id").value;
    var fechaTurno = document.getElementById("fecha_seleccionada").value;
    var primerControl = document.getElementById("primer_control").value;
    var esVideollamada = document.getElementById("esVideollamada").value;
    var tipoTurno = document.getElementById("tipoTurno").value;

    window.turnoRequierePago = false;
    window.horarioPagoPendiente = null;

     $.ajax({
         type:'POST',
         dataType:'JSON',
         url:'/registrar_turno',
         data:{paciente_id :paciente_id, medico_id:medico_id, consultorio:consultorio, fechaTurno:fechaTurno, horario:horario,primerControl:primerControl, esVideollamada:esVideollamada, tipoTurno:tipoTurno, especialidad_nombre_flujo: document.getElementById('especialidad_nombre_flujo').value, _token: '{{csrf_token()}}'},
         success:function(data){
           procesarRespuestaRegistrarTurno(data, horario);
         }
      });
  }

  function procesarRespuestaRegistrarTurno(data, horario) {
           if(data.turnoRegistrado == 1){          
                $('#horario').val(data.horario);
                $('#turno_id').val(data.turno_id);
                var paciente = data.paciente.apellido +", "+ data.paciente.nombre;
                var fechaAux = data.datosTurno.fechaTurno.split("-");
                var fecha = fechaAux[2]+"/"+fechaAux[1]+"/"+fechaAux[0];
                var medicoSexo = "la Dra. ";
                var extraMensaje = "";
                if(data.medico.id == 31) {
                    medicoSexo = "la Lic."
                    extraMensaje = "Traer los utensilios y alimentos que consume.";
                } else {                  
                  if(data.medico.sexo.localeCompare('M') == 0) {                  
                    medicoSexo = "el Dr. ";
                  }
                }
                var valorConsulta = document.getElementById("valor_consulta").value;
                var medico = data.medico.apellido +", "+data.medico.nombre;
                var horario = data.datosTurno.horario;

                var modalConfirmar_texto = "El turno será registrado a nombre de <b>"+paciente+"</b> el dia <b>"+fecha+"</b> a las <b> "+horario+" hs, </b> con "+medicoSexo+" <b> "+medico+". </b>";

                if(valorConsulta != 0) {
                  var valorNumerico = parseFloat(valorConsulta) || 0;  
                  modalConfirmar_texto += "<br><br><b>El valor de la consulta es de $"+formatearNumero(valorNumerico)+"</b><br>";
                }                                
                modalConfirmar_texto += extraMensaje;
                modalConfirmar_texto += textoHtmlDiferencialObraSocialConfirm();

                modalConfirmar_texto += textoHtmlTurnosPrevios(data.turnosPrevios);
                document.getElementById("modalConfirmar_texto").innerHTML = modalConfirmar_texto;
                
                document.getElementById("modalTurnoOk_fecha_seleccionada").innerHTML = "<b>Fecha: </b>" + fecha;
                document.getElementById("modalTurnoOk_horario").innerHTML = "<b>Horario: </b>" + horario;
                document.getElementById("modalTurnoOk_medico").innerHTML = "<b>Especialista: </b>" + medico;
                
                document.getElementById("seccion_tipo_turnos").hidden = !tieneOpcionesTipoTurno;
                if(tieneOpcionesTipoTurno) {
                  document.getElementById("modalTurnoOk_tipo_turno").innerHTML = "<b>Tipo Turno: </b>" + obtenerTextoSeleccionado();
                }

                var consultorio = data.consultorio.direccion;
                if(data.medico.id == 1){
                  if(data.datosTurno.fechaTurno < '2025-02-01') {
                    consultorio = "Unimed. 12 de Octubre 53, piso 9";
                  } else {
                    consultorio = "Viamonte 276";
                  }
                }
                if(data.medico.id == 36){
                  if(data.datosTurno.dia == 1) {
                    consultorio = "Fournier 927 - Punta Alta";
                  } else {
                    consultorio = "Urquiza 562 - Punta Alta";
                  }
                }
                if(data.medico.id == 12){
                  if(data.datosTurno.dia == 5) {
                    consultorio = "Garibaldi 44";
                  } else {
                    consultorio = "Blandengues 505";
                  }
                }
                if(data.medico.id == 24) {
                  if(data.datosTurno.dia == 1 || data.datosTurno.dia == 5) {
                    consultorio = "Luiggi 463";
                  }
                }
                if(data.medico.id == 32){
                  if(data.datosTurno.dia == 2) {
                    consultorio = "Alvarado 575";
                  }
                }
                if(data.medico.id == 43) {
                  if(data.datosTurno.dia == 1 || data.datosTurno.dia == 3 || data.datosTurno.dia == 5) {
                    consultorio = "Luiggi 463";
                  }
                  if(data.datosTurno.dia == 2) {
                    consultorio = "Gimnasio EFI (Jorge Walsh 31)";
                  }
                  if(data.datosTurno.dia == 4) {
                    const horarioTarde = ['15:00', '15:30', '16:00', '16:30', '17:00', '17:30', '18:00', '18:30'];
                    if (horario && horarioTarde.includes(horario)) {                        
                      consultorio = "Gimnasio EFI (Jorge Walsh 31)";
                    } else {
                      consultorio = "Luiggi 463";    
                    }                    
                  }
                }
                if(data.medico.id == 25) {                   
                  consultorio = "Blandengues 505";                  
                }
                if(document.getElementById("tipoTurno").value == 24) {                   
                  consultorio = "Florida 700";                  
                }
                document.getElementById("modalTurnoOk_direccion").innerHTML = "<b>Dirección: </b>" + consultorio;            

                // Guardar URL del recordatorio para abrir cuando se confirme el modal
                // Si el evento ya se agregó automáticamente a Google Calendar, mostrar mensaje de éxito
                if(data.calendar_event_added) {
                    console.log('✅ Evento agregado automáticamente a Google Calendar');
                    // Guardar estado para mostrar en el modal final
                    window.calendarEventAdded = true;
                    // Mostrar mensaje de éxito en el modal
                    var calendarMessage = document.getElementById('modalTurnoOk_calendar_message');
                    if(calendarMessage) {
                        calendarMessage.style.display = 'block';
                    }
                    // Limpiar URLs guardadas
                    window.calendarReminderUrl = null;
                    window.calendarIcsContent = null;
                } else {
                    // Ocultar mensaje si no se agregó automáticamente
                    window.calendarEventAdded = false;
                    var calendarMessage = document.getElementById('modalTurnoOk_calendar_message');
                    if(calendarMessage) {
                        calendarMessage.style.display = 'none';
                    }
                }
                
                if(data.google_calendar_reminder_url && data.google_calendar_reminder_url !== null && data.google_calendar_reminder_url !== 'null') {
                    // Guardar URL del recordatorio para abrir cuando se confirme el modal
                    window.calendarReminderUrl = data.google_calendar_reminder_url;
                    window.calendarIcsContent = null;
                    console.log('📅 URL de recordatorio guardada. Se abrirá cuando confirmes el turno.');
                    console.log('URL:', data.google_calendar_reminder_url);
                } else if(data.ics_content) {
                    // Fallback: Guardar contenido .ics para abrir cuando se confirme
                    window.calendarReminderUrl = null;
                    window.calendarIcsContent = data.ics_content;
                    console.log('📅 Contenido .ics guardado. Se abrirá cuando confirmes el turno.');
                } else {
                    // Limpiar URLs guardadas
                    window.calendarReminderUrl = null;
                    window.calendarIcsContent = null;
                }

                $('#modalConfirmar').modal();
            }  
            if(data.turnoRegistrado == 0){                      
              $('#modalTurnoFail').modal();                  
            }
            if(data.turnoRegistrado == 2){                      
              $('#modalTurnoFail2').modal();                  
            } 
            if(data.turnoRegistrado == 3){                      
              $('#modalTurnoFail3').modal();                  
            }
            if(data.turnoRegistrado == 4){                      
              $('#modalTurnoFail4').modal();                  
            }
            if(data.turnoRegistrado == 5){                      
              mostrarModalTurnoFail5(data.turnosVigentes);
            }
            if(data.turnoRegistrado == 6){
              document.getElementById('modalTurnoFailMP_texto').innerText = data.message || 'Debe completar el pago online.';
              $('#modalTurnoFailMP').modal();
            }
  }

  function modalConfirmar(horario) {
    var medico_id = document.getElementById("medico_id").value;
    var paciente_id = document.getElementById("paciente_id").value;
    var esVideollamada = document.getElementById("esVideollamada").value;
    document.getElementById('horario_seleccionado').value = horario;
    window.turnoRequierePago = false;
    window.horarioPagoPendiente = null;

    $.ajax({
      type: 'POST',
      dataType: 'JSON',
      url: '/turno/preview_reserva',
      data: {
        medico_id: medico_id,
        paciente_id: paciente_id,
        esVideollamada: esVideollamada,
        fechaTurno: $('#fecha_seleccionada').val(),
        _token: '{{csrf_token()}}'
      },
      success: function(preview) {
        if (preview.blocked) {
          document.getElementById('modalTurnoFailMP_texto').innerText = preview.message;
          $('#modalTurnoFailMP').modal();
          return;
        }
        if (preview.requires_payment) {
          mostrarModalPreviewPago(horario, preview.importe_reserva, preview.turnos_previos);
          return;
        }
        ejecutarRegistrarTurno(horario);
      }
    });
  }

  function actualizarTipoTurno(turno_id, tipoTurno) {
     $.ajax({
           type:'POST',
           dataType:'JSON',
           url:'/actualizar_tipo_turno',
           data:{turno_id:turno_id, tipoTurno:tipoTurno, _token: '{{csrf_token()}}'},
           success:function(data){       
           //no necesito hacer nada. me quedo en la misma pantalla       
           }
        });  
  }

  function confirmarTurno() {
    if (window.turnoRequierePago && window.horarioPagoPendiente) {
      iniciarPagoReserva(window.horarioPagoPendiente);
      return;
    }

    var turno_id = document.getElementById("turno_id").value;
    if (!turno_id) {
      document.getElementById('modalTurnoFailMP_texto').innerText = 'Debe completar el pago online para confirmar este turno.';
      $('#modalTurnoFailMP').modal();
      return;
    }

    var esVideollamada = document.getElementById("esVideollamada").value;
    var especialidad_id = document.getElementById("especialidad_id").value;  
    var medico_id = document.getElementById("medico_id").value;
    var turno_id = document.getElementById("turno_id").value;    

    // Módulo 14: al confirmar el turno nuevo se cancelan los turnos vigentes anteriores con este médico
    if (window.turnosPreviosACancelar && window.turnosPreviosACancelar.length > 0) {
      $.ajax({
        type:'POST',
        dataType:'JSON',
        url:'/confirmar_turno_reemplaza_previos',
        data:{turno_id: turno_id, paciente_id: document.getElementById("paciente_id").value, _token: '{{csrf_token()}}'}
      });
      window.turnosPreviosACancelar = [];
    }

    // TEMPORALMENTE DESHABILITADO: Abrir calendario cuando se confirma el modal
    // console.log('🔍 Verificando calendarReminderUrl:', window.calendarReminderUrl);
    // console.log('🔍 Tipo:', typeof window.calendarReminderUrl);
    // 
    // var reminderUrl = window.calendarReminderUrl;
    // var isValidUrl = reminderUrl && 
    //                  reminderUrl !== null && 
    //                  reminderUrl !== 'null' && 
    //                  reminderUrl !== undefined &&
    //                  String(reminderUrl).trim() !== '' &&
    //                  String(reminderUrl).indexOf('http') === 0;
    // 
    // if(isValidUrl) {
    //   // Abrir solo el recordatorio del día anterior en un popup
    //   var urlToOpen = String(reminderUrl);
    //   console.log('✅ Abriendo URL válida:', urlToOpen);
    //   setTimeout(function() {
    //     // Abrir en un popup centrado (no en nueva pestaña completa)
    //     var width = 800;
    //     var height = 600;
    //     var left = (screen.width / 2) - (width / 2);
    //     var top = (screen.height / 2) - (height / 2);
    //     var popup = window.open(
    //       urlToOpen, 
    //       'GoogleCalendar',
    //       'width=' + width + ',height=' + height + ',left=' + left + ',top=' + top + ',resizable=yes,scrollbars=yes'
    //     );
    //     
    //     // Verificar si el popup se abrió correctamente (puede estar bloqueado)
    //     if (popup) {
    //       popup.focus();
    //       console.log('📅 Recordatorio del día anterior abierto en Google Calendar. Por favor, haz clic en "Guardar" y luego cierra la ventana para volver.');
    //     } else {
    //       // Si el popup está bloqueado, abrir en nueva pestaña como fallback
    //       window.open(urlToOpen, '_blank');
    //       console.log('📅 Recordatorio del día anterior abierto en nueva pestaña. Por favor, haz clic en "Guardar".');
    //     }
    //   }, 500);
    //   
    //   // Limpiar URLs después de abrirlas
    //   window.calendarReminderUrl = null;
    //   window.calendarTurnoUrl = null;
    // } else {
    //   console.warn('⚠️ URL de recordatorio no válida o no disponible:', reminderUrl);
    //   // Limpiar URLs inválidas
    //   window.calendarReminderUrl = null;
    //   window.calendarTurnoUrl = null;
    // }
    // 
    // if(window.calendarIcsContent) {
    //   // Fallback: Usar archivo .ics para calendario nativo
    //   setTimeout(function() {
    //     var encodedContent = encodeURIComponent(window.calendarIcsContent);
    //     var dataUri = 'data:text/calendar;charset=utf-8,' + encodedContent;
    //     
    //     // Crear enlace temporal con data URI
    //     var link = document.createElement('a');
    //     link.href = dataUri;
    //     link.target = '_blank';
    //     link.style.display = 'none';
    //     document.body.appendChild(link);
    //     
    //     // Hacer click programático
    //     link.click();
    //     
    //     // Remover el enlace después de un momento
    //     setTimeout(function() {
    //       if (link.parentNode) {
    //         document.body.removeChild(link);
    //       }
    //     }, 1000);
    //     
    //     console.log('📅 Se abrió el calendario nativo. Por favor, haz clic en "Guardar" o "Agregar" para agregar el evento con recordatorio.');
    //     
    //     // Limpiar contenido después de abrirlo
    //     window.calendarIcsContent = null;
    //   }, 500);
    // }

    if(esVideollamada == 0 || especialidad_id == 2) {        
      var tipoTurno = obtenerRadioSeleccionado();
      if(tieneOpcionesTipoTurno) {
        document.getElementById("modalTurnoOk_tipo_turno").innerHTML = "<b>Tipo Turno: </b>" + obtenerTextoSeleccionado();
        actualizarTipoTurno(turno_id, tipoTurno);
      }
      // Mostrar/ocultar mensaje de calendario según el estado
      var calendarMessage = document.getElementById('modalTurnoOk_calendar_message');
      if(calendarMessage) {
          if(window.calendarEventAdded) {
              calendarMessage.style.display = 'block';
          } else {
              calendarMessage.style.display = 'none';
          }
      }
      
      $('#modalTurnoOk').modal();
    } else {
    //  var turno_id = document.getElementById("turno_id").value;    
      var obra_social_foto = document.getElementById("obra_social_foto").value;      
        $('#turno_id_videollamada').val(turno_id);    
        $('#horarioTurnoRegistradoVideollamada').val(horario);             
        $('#modalTurnoOkVideollamada').modal();    
    }
  }

  function obtenerRadioSeleccionado() {
    const radios = document.getElementsByName('opcion_miRadioGroup');
    
    for (let i = 0; i < radios.length; i++) {
        if (radios[i].checked) {
            return radios[i].value;
        }
    }
    
    return null; // Si ningún radio está seleccionado
  }

  function obtenerTextoSeleccionado() {
    var radio = document.querySelector('input[name="opcion_miRadioGroup"]:checked');
    if (!radio) return '';
    var label = document.querySelector('label[for="' + radio.id + '"]');
    return label ? label.innerText : '';
  }


  function cancelarTurno() {
    window.turnosPreviosACancelar = [];
    if (window.turnoRequierePago) {
      cancelarPagoPendienteAlmacenado();
      window.turnoRequierePago = false;
      window.horarioPagoPendiente = null;
      return;
    }
    var turno_id = document.getElementById("turno_id").value;
    if (!turno_id) {
      return;
    }
    var esVideollamada = document.getElementById("esVideollamada").value;
    
    $.ajax({
           type:'POST',
           dataType:'JSON',
           url:'/cancelar_turno',
           data:{turno_id:turno_id, esVideollamada:esVideollamada, _token: '{{csrf_token()}}'},
           success:function(data){       
           //no necesito hacer nada. me quedo en la misma pantalla       
           }
        });  
  }

  function validarLucia(medico, fecha_seleccionada){
    if(medico == 5 && fecha_seleccionada != null){
        var newDateArray = fecha_seleccionada.split("/");
        var newDate = new Date(newDateArray[2]+"-"+newDateArray[1]+"-"+newDateArray[0]);
        var agostDate = new Date('2022-08-15');   

        if(newDate > agostDate){
          document.getElementById("buttonContinuar").hidden = true;
          document.getElementById("buttonContinuarDisabled").hidden = false; 
          document.getElementById("modalMensajeTitulo").innerHTML = "ATENCION";
          document.getElementById("modalMensajeTexto").innerHTML = "Lucía Diomedi se encuentra de Licencia y por el momento no esta tomando turnos. <br> Pueden sacar turno por esta misma via con Magali Lopez, Celeste Reina, Barbara Lopez o Sabrina Bronfen quienes quedaran a cargo de sus pacientes momentaneamente. <br> Saludos!";            
          $('#modalMensaje').modal();   
        } else {
          document.getElementById("buttonContinuar").hidden = false;
          document.getElementById("buttonContinuarDisabled").hidden = true;
        }
     }
  }

  function mostrarSnackbarReceta() {
    var x = document.getElementById("snackbar");
    x.className = "show";
    setTimeout(function(){ x.className = x.className.replace("show", ""); }, 3000);
  }

  function cargarDomicilioAccion(){
    var paciente_id = document.getElementById("modal_ingresar_domicilio_paciente_id").value;
    var domicilio = document.getElementById("modal_ingresar_domicilio_paciente_domicilio").value;
    $.ajax({
       type:'POST',
       dataType:'JSON',
       url:'/cargar_domicilio_paciente',
       data:{paciente_id:paciente_id, domicilio:domicilio ,_token: '{{csrf_token()}}'},
       success:function(data){      
          if(data.response == 1){
            document.getElementById("paciente_domicilio").value = data.paciente.domicilio;
            $("#modalRecetas").modal(); 
          }                                                                     
       } 
    });      
  }

  function modalRecetas(){
    var domicilio = document.getElementById("paciente_domicilio").value;
    if((domicilio == null) || (domicilio.localeCompare('')==0)){
      var paciente_id = document.getElementById("paciente_id").value;
      $('#modal_ingresar_domicilio_paciente_id').val(paciente_id);  
      $("#modalIngresarDomicilio").modal(); 
    } else { 
      $("#modalRecetas").modal(); 
    }
  }

  function enviarSolicitudReceta(){
    var paciente_id = document.getElementById("paciente_id").value;
    var medico_id = document.getElementById("medico_id").value;
    var consultorio_id = document.getElementById("consultorio_id").value;
    var motivo_receta = document.getElementById("motivo_receta").value;
    var retira_si = document.getElementById("retira_si").checked;
    var retira_no = document.getElementById("retira_no").checked;
    document.getElementById("motivo_receta").value = "";    
    var retira = 0;
    if(retira_si){
      retira = 1;
    }
    if(retira_no){
      retira = 2;
    }
    
    $.ajax({
       type:'POST',
       dataType:'JSON',
       url:'/solicitar_nueva_receta',
       data:{paciente:paciente_id, medico:medico_id, consultorio:consultorio_id, motivo:motivo_receta, retira:retira ,_token: '{{csrf_token()}}'},
       success:function(data){      
          if(data.response == 1){
            mostrarSnackbarReceta();
          }                                                                     
       } 
    });
  }

  function mostrarMensajeCeci(){
    var medico_id = document.getElementById("medico_id").value;
    var diferenciaDias = document.getElementById("diferencia_dias_id").value;
    if(medico_id == 11 && diferenciaDias < 0) {
      var dias = diferenciaDias * -1;
      // Mostramos la fecha en que se habilitan los turnos en vez de la cantidad de días
      var fechaHabilitacion = new Date();
      fechaHabilitacion.setDate(fechaHabilitacion.getDate() + dias);
      var fechaTexto = fechaHabilitacion.toLocaleDateString('es-AR', { weekday: 'long', day: 'numeric', month: 'long' });
      document.getElementById("modalMensajeTitulo").innerHTML = "Agenda completa";
      document.getElementById("modalMensajeTexto").innerHTML = "Por el momento todos los turnos disponibles ya fueron reservados.<br><br>"
        + "Los próximos turnos se habilitan a partir del <b>" + fechaTexto + "</b>. "
        + "Te invitamos a ingresar ese día para reservar el tuyo.<br><br>¡Muchas gracias por tu paciencia!";
      $("#modalMensaje").modal();
    }    
  }

  function htmlMensajeEspecialConSaltos(texto) {
    if (texto == null || texto === '') {
      return '';
    }
    return String(texto)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/\r\n|\r|\n/g, '<br>');
  }

  function mostrarAvisoCobroBanner(aviso) {
    var banner = document.getElementById('aviso_cobro_banner');
    if (!banner) {
      return;
    }
    window.avisoCobroData = aviso || null;
    if (!aviso) {
      banner.style.display = 'none';
      if (typeof actualizarAvisoCobroModal === 'function') {
        actualizarAvisoCobroModal(null);
      }
      return;
    }
    document.getElementById('aviso_cobro_banner_titulo').innerHTML = aviso.titulo || 'Aviso';
    document.getElementById('aviso_cobro_banner_texto').innerHTML = htmlMensajeEspecialConSaltos(aviso.descripcion || '');
    banner.style.display = 'block';
    if (typeof actualizarAvisoCobroModal === 'function') {
      actualizarAvisoCobroModal(aviso);
    }
  }

  function cargarAvisoCobro() {
    var medico_id = document.getElementById("medico_id").value;

    $.ajax({
      type: 'POST',
      dataType: 'JSON',
      url: '/get_mensaje_medico_especial',
      data: { medico_id: medico_id, _token: '{{csrf_token()}}' },
      success: function(data) {
        mostrarAvisoCobroBanner(data && data.aviso_cobro ? data.aviso_cobro : null);
      }
    });
  }

  function mostrarMsjEspecial(fechaDDMMAAAA){
    var medico_id = document.getElementById("medico_id").value;
    var fecha = fechaDDMMAAAA;
    if(!fecha || fecha.length === 0){
      var hoy = new Date();
      fecha = ('0' + hoy.getDate()).slice(-2) + '/' + ('0' + (hoy.getMonth() + 1)).slice(-2) + '/' + hoy.getFullYear();
    }

    $.ajax({
      type:'POST',
      dataType:'JSON',
      url:'/get_mensaje_medico_especial',
      data:{medico_id: medico_id, fecha: fecha, _token: '{{csrf_token()}}'},
      success:function(data){
        if(!data || !data.mensajes || data.mensajes.length === 0){
          return;
        }
        var msg = data.mensajes[0];
        document.getElementById("modalMensajeTitulo").innerHTML = msg.titulo || "Aviso";
        document.getElementById("modalMensajeTexto").innerHTML = htmlMensajeEspecialConSaltos(msg.descripcion || "");
        $("#modalMensaje").modal();
      },
      error:function(){
        // no interrumpir el flujo si falla
      }
    });
  }


  window.onload=function() {    
    var consultorio_id = document.getElementById("consultorio_id").value;
    var medico_id = document.getElementById("medico_id").value;

    var especialidad_id = document.getElementById("especialidad_id").value;
    mostrarMensajeCeci();
    cargarAvisoCobro();
    mostrarMsjEspecial($('#fecha_seleccionada').val());
    if(consultorio_id == 7 && especialidad_id == 1){
      if(medico_id == 1){
        $("#modalCoronavirus2").modal(); 
      }
      else{
        $("#modalMsjMedico").modal(); 
        document.getElementById("buttonContinuarDisabled").hidden = true;
      }
    }
    if(consultorio_id == 2)
      // $("#modalCoronavirus").modal(); 
    if(consultorio_id == 6)
      $("#modalCoronavirus3").modal(); 
    }

  function agregarACalendar(turnoData) {
    // Función para crear fecha correctamente
    function crearFecha(fechaDDMMAAAA, horaHHMM) {
      const [dia, mes, anio] = fechaDDMMAAAA.split('/').map(Number);
      const [horas, minutos] = horaHHMM.split(':').map(Number);
      return new Date(anio, mes - 1, dia, horas, minutos);
    }

    // Crear fechas
    const startDate = crearFecha(turnoData.fecha, turnoData.hora);
    const endDate = new Date(startDate.getTime() + (60 * 60 * 1000)); // +1 hora

    // Función para formatear para Google Calendar
    function formatarParaGoogle(date) {
      const pad = num => num.toString().padStart(2, '0');
      return [
        date.getUTCFullYear(),
        pad(date.getUTCMonth() + 1),
        pad(date.getUTCDate()),
        'T',
        pad(date.getUTCHours()),
        pad(date.getUTCMinutes()),
        pad(date.getUTCSeconds()),
        'Z'
      ].join('');
    }

    // Crear URL para Google Calendar
    const url = new URL('https://www.google.com/calendar/render');
    url.searchParams.append('action', 'TEMPLATE');
    url.searchParams.append('text', `Turno: ${turnoData.servicio}`);
    url.searchParams.append('dates', `${formatarParaGoogle(startDate)}/${formatarParaGoogle(endDate)}`);
    url.searchParams.append('details', turnoData.detalles || '');
    url.searchParams.append('location', turnoData.ubicacion || '');

    // Abrir en nueva pestaña
    window.open(url.toString(), '_blank');
  }

  function irHome(opcion) {
    if(opcion == 1) {
      var turno_id = document.getElementById("turno_id").value;    
      $.ajax({
         type:'POST',
         dataType:'JSON',
         url:'/enviar_mail_confirmacion',
         data:{turno_id:turno_id ,_token: '{{csrf_token()}}'},
         success:function(data){                  
            location.href ="/homes";                    
         } 
      });    
      return;
    }

    /*  const turnoData = {
      fecha: document.getElementById('fecha_seleccionada').value,
      hora: document.getElementById('horario_seleccionado').value,
      servicio: "servicio", //document.getElementById('servicio').value,
      detalles: "detalles",//document.getElementById('detalles').value,
      ubicacion: "ubicacion"//document.getElementById('ubicacion').value || 'Tu ubicación'
    };
    
    agregarACalendar(turnoData);*/
      
    // location.href ="/homes";
  }

</script>

{{-- 
  Firebase Cloud Messaging (FCM) - ELIMINADO
  Esta funcionalidad fue removida porque no funciona correctamente en iOS.
  Se implementará una solución alternativa en el futuro.
--}}

@endsection





