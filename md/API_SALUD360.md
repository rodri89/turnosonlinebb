# API Salud 360

API REST que consume la app **Salud 360** (Kotlin Multiplatform: Android, iOS y Web) para que médicos,
secretarias y el administrador trabajen sobre **la misma base de datos** que este sitio.
La web y la app de pacientes siguen funcionando igual: Laravel sigue siendo el único dueño de la base.

- Prefijo: `/api/salud360/`
- Formato: JSON. Fechas `AAAA-MM-DD`, horarios `HH:MM`, días de la semana `1` (lunes) … `7` (domingo).
- Autenticación: tokens propios de la API (tabla `salud360_tokens`). Enviar `Authorization: Bearer <token>`; si el hosting descarta ese encabezado (PHP como CGI sin la regla de `.htaccess`), enviar `X-Salud360-Token: <token>`. No se usa Passport: el modelo `User` no tiene el trait `HasApiTokens`.
- Solo usuarios con `usuario_tipo` 1 (admin), 2 (médico) o 3 (secretaria). Los pacientes reciben `403`.
- Todas las respuestas traen `ok: true|false`. Los errores traen `mensaje` y, cuando aplica, `codigo`.

## Código

| Archivo | Qué hace |
|---|---|
| `app/Services/Salud360/AgendaService.php` | Lógica de disponibilidad y validaciones (antes `createJson` / `createJsonTurnosDobles` en `TurnoController`). La web ahora delega en este servicio. |
| `app/Services/Salud360/DisponibilidadReglas.php` | Qué turnos ocupan un horario en la lista de libres (los bloqueos ocupan sin importar el tipo), si un horario de destino está libre en la reserva interna de la secretaria y qué horarios bloquea `bloquear-dia`, sin base de datos (se prueban con phpunit). Ver «Los bloqueos ocupan el horario sin importar el tipo de turno». |
| `app/Http/Controllers/Api/Salud360/*` | Controladores de la API (`Auth`, `Agenda`, `Turno`, `Paciente`, `Horario`, `Catalogo`, `Receta`). |
| `app/Services/Salud360/TokenService.php` | Emite y valida los tokens (hash SHA-256 en `salud360_tokens`; la tabla se crea sola en el primer ingreso o con la migración). |
| `app/Http/Middleware/Salud360Api.php` | Autentica por token y restringe la API a admin / médico / secretaria (alias `salud360` en `Kernel.php`). |
| `app/Http/Controllers/Api/Salud360/MedicoAgendaController.php` | `PUT medicos/{id}/agenda`: «tiene agenda» y «visible para pacientes» de un médico (solo administrador). Ver «Agenda por médico». |
| `app/Services/Salud360/AgendaMedicoReglas.php` | Las reglas de ese `PUT` sin base de datos (se prueban con phpunit). |
| `app/Http/Controllers/Api/Salud360/MedicoHistoriasClinicasController.php` | `PUT medicos/{id}/historias-clinicas`: historias clínicas habilitadas a un médico (solo administrador). Ver «Historias clínicas por médico». |
| `app/Services/Salud360/HistoriasClinicasReglas.php` | Las reglas de ese `PUT` sin base de datos (se prueban con phpunit). |
| `app/Http/Controllers/Api/Salud360/TiposTurnoController.php` | `GET` y `POST tipos-turno`: el catálogo global de tipos de turno (solo administrador). Ver «Tipos de turno». |
| `app/Http/Controllers/Api/Salud360/MedicoTiposTurnoController.php` | `GET` y `PUT medicos/{id}/tipos-turno`: los tipos que ofrece un médico, con su condición y sus opciones. El `GET` lo leen también el médico dueño y la secretaria con permiso; el `PUT`, solo el administrador. Ver «Tipos de turno». |
| `app/Services/Salud360/TiposTurnoReglas.php` | Las reglas de `POST tipos-turno` y del `PUT` anterior sin base de datos (se prueban con phpunit). |
| `app/Services/Salud360/TipoEnReservaReglas.php` | Qué `tipo_turno` se acepta al cargar un horario fijo (`POST horarios`) y al reservar un turno (`POST turnos`, `turnos/sobreturno`), sin base de datos (se prueban con phpunit). Ver «Validación del tipo al cargar horarios y reservar». |
| `app/Http/Controllers/Api/Salud360/MedicoActivoController.php` | `PUT medicos/{id}/activo`: dar de baja o de alta a un médico (`medicos.activo`, solo administrador). Ver «Activar / desactivar un médico». |
| `app/Services/Salud360/EstadoMedicoReglas.php` | Las reglas de ese `PUT` sin base de datos (se prueban con phpunit). |
| `routes/api.php` | Grupo `salud360`. |
| `tests/Unit/Salud360AgendaServiceTest.php` | Pruebas de los métodos puros del servicio. |
| `tests/Unit/Salud360AgendaMedicoReglasTest.php` | Pruebas de las reglas de la agenda por médico. |
| `tests/Unit/Salud360HistoriasClinicasReglasTest.php` | Pruebas de las reglas de las historias clínicas por médico. |
| `tests/Unit/Salud360EstadoMedicoReglasTest.php` | Pruebas de las reglas de activar / desactivar un médico. |
| `tests/Unit/Salud360TiposTurnoReglasTest.php` | Pruebas de las reglas de los tipos de turno. |
| `tests/Unit/Salud360DisponibilidadReglasTest.php` | Pruebas de las reglas de disponibilidad y de bloquear el día. |

Migraciones: `salud360_tokens` y `salud360_medico_hc` (idempotentes; las tablas también se crean solas, ver
`app/Services/Salud360/HistoriaClinicaService.php`) y `2026_11_05_000000_add_tiene_agenda_to_medicos_table`
(columna `medicos.tiene_agenda`, ver «Agenda por médico»). Sin cambios de versión de PHP/Laravel (PHP 7.1 / Laravel 5.8).

## CORS

La API acepta pedidos desde cualquier origen (`Access-Control-Allow-Origin: *`, middleware global
`Salud360Cors`), necesario para la versión web de Salud 360. No usa cookies: la autenticación va por
encabezado, así que abrir el origen no expone la sesión de la web de turnos.

## Permisos

Casi todos los endpoints reciben `medico_id`. Quién puede usar cada médico:

- **Médico**: solo sobre sí mismo (si no manda `medico_id` se usa el propio).
- **Secretaria**: sobre los médicos activos de sus consultorios (`secretaria_consultorios`), igual que en la web.
- **Administrador**: sobre cualquier médico activo. Solo el admin puede crear/borrar feriados.

`consultorio_id` es opcional: por defecto se usa el consultorio del médico.

## Endpoints

### Sesión

| Método | Ruta | Cuerpo / Query | Respuesta |
|---|---|---|---|
| POST | `auth/login` | `email`, `password` | `access_token`, `expires_at`, `perfil` |
| GET | `auth/perfil` | | `perfil` |
| POST | `auth/logout` | | |
| POST | `auth/password` | `password_actual`, `password_nueva` | |

`perfil` contiene `usuario`, `rol` (`admin` / `medico` / `secretaria`) y:

- `medico`: datos del médico, `especialidad`, `consultorio` (`consultorio_id` = 0 si no tiene agenda), `modulos`
  (ids activos de `modulo_medicos`), `ventana_dias`, `cupo_primer_control` y `historias_clinicas`.
- `secretaria`: `consultorios` y `medicos` que puede gestionar (cada uno con el mismo detalle que arriba).

El médico de `medico` y cada uno de `secretaria.medicos[]` (y de `catalogos`) traen además `tiene_horarios`,
`tiene_agenda` y `visible_en_turnos`; ver «Agenda por médico».

`historias_clinicas` son los códigos de las historias clínicas de Salud 360 que el administrador habilitó al médico
(`pediatria`, `clinica`, `hepatologia`, `gineco`, `cardiologia`, `endocrinologia`, `hematologia`, `desarrollo_infantil`, `odontologia`),
tabla `salud360_medico_hc` (se crea sola, como `salud360_tokens`). Se administran en la web en Administración →
Médico → "Historias clínicas Salud 360" (`POST admin_hc_medico`) y, desde la app, con `PUT medicos/{id}/historias-clinicas`
(ver «Historias clínicas por médico»). turnosonlinebb es la identidad única de Salud 360:
un médico puede tener agenda, historias clínicas o ambas. Cada historia clínica vive en su propio sistema
(hc_pediatria, hclinica, ...); su API acepta este mismo token, lo valida con `GET auth/perfil` y ubica al usuario
local por `users.medico_id_tobb = perfil.medico.id`.

### Agenda (lectura)

| Método | Ruta | Query | Devuelve |
|---|---|---|---|
| GET | `agenda/dia` | `medico_id`, `fecha`, `[tipo_turno=1]`, `[todos_los_tipos=1]` | `turnos` del día con datos del paciente, `slots` `[{horario, libre, tipo_turno, tipo_turno_nombre}]`, `es_feriado`, `cantidad_sobreturnos`, `modulo_caja_comentario` |
| GET | `agenda/disponibilidad` | `medico_id`, `fecha`, `[tipo_turno]`, `[primer_control=0/1]`, `[todos_los_tipos=1]` | `slots`. Con `primer_control=1` y módulo 3 activo devuelve pares `{horario, horario2, libre}` y `cupo_primer_control_disponible` |
| GET | `agenda/semana` | `medico_id`, `[desde]`, `[cantidad=5]`, `[tipo_turno]`, `[todos_los_tipos=1]` | Próximos días con horarios cargados: `dias[] {fecha, dia, es_feriado, slots, turnos}` |
| GET | `agenda/proximas-fechas` | `medico_id`, `[primer_control]`, `[cantidad=3]`, `[desde]`, `[tipo_turno]`, `[todos_los_tipos=1]` | `fechas[]` con al menos un turno libre |
| GET | `agenda/dias-atencion` | `medico_id` | `dias_semana[]`, `fechas_especiales[]` |

### Turnos

| Método | Ruta | Cuerpo | Notas |
|---|---|---|---|
| GET | `turnos` | query `medico_id`, `[desde]`, `[hasta]`, `[actualizado_desde]`, `[incluir_cancelados]`, `[limite]` | Para sincronizar. Con `actualizado_desde` (timestamp) trae también cancelados. |
| GET | `turnos/{id}` | | |
| GET | `turnos/paciente/{pacienteId}` | query `medico_id` | Historial del paciente con el médico |
| POST | `turnos` | `medico_id`, `paciente_id`, `fecha`, `horario`, `[horario2]`, `[tipo_turno=1]`, `[primer_control]`, `[comentario]` | Valida horario ocupado y "un turno por día". Con `primer_control=1` + `horario2` registra el primer control doble (dos turnos) y controla el cupo del día. Si viene `tipo_turno` y el horario es de la plantilla semanal, tiene que ser el tipo del horario o una de sus opciones (`422 tipo_invalido`); el turno queda guardado con el tipo recibido (salvo el `1` de un médico con a lo sumo un tipo habilitado: queda el tipo del horario). Ver «Validación del tipo al cargar horarios y reservar». |
| POST | `turnos/sobreturno` | `medico_id`, `paciente_id`, `fecha`, `horario`, `[tipo_turno]` | Turno con `sobreturno = 1`. `tipo_turno` se valida igual que en `turnos` (solo si el horario es de la plantilla). |
| POST | `turnos/bloquear-dia` | `medico_id`, `fecha`, `paciente_id`, `[tipo_turno]` | Ocupa todos los horarios del día, **de todos los tipos de turno**, con el paciente "bloqueo" (misma mecánica que la web). Cada bloqueo lleva el `tipo_turno` de su propio horario; un horario que está en dos tipos se bloquea una sola vez. `tipo_turno` solo hace falta para videollamada (`4`) o como tipo de los horarios que no traen el suyo (fechas especiales). Falla (`dia_con_turnos`) si ya hay turnos, así que repetir la llamada no duplica nada. |
| POST | `turnos/{id}/cancelar` | `[motivo]` | `activo = 0`, comentario "Cancelado por :Apellido, Nombre" |
| POST | `turnos/{id}/asistencia` | `asistio` (0/1/2) | |
| POST | `turnos/{id}/caja` | `caja` | |
| POST | `turnos/{id}/comentario` | `comentario` | |

Códigos de rechazo (HTTP 409): `ocupado`, `mismo_dia`, `cupo_primer_control`, `dia_con_turnos`. Código de rechazo 422: `tipo_invalido` (ver «Validación del tipo al cargar horarios y reservar»).

### Los bloqueos ocupan el horario sin importar el tipo de turno

Un médico puede tener varios tipos de turno (`tipo_turnos` / `medico_tipo_turnos`) y cada horario fijo
(`horario_medicos.tipo_turno`) pertenece a un tipo. La lista de horarios libres (`agenda/dia`,
`agenda/disponibilidad` y la web del paciente) ofrece solo los horarios del tipo elegido y marca como ocupado un
turno registrado si es **del mismo tipo** (o de cualquiera, si ese tipo tiene opciones configuradas). La validación al
reservar, en cambio, no mira el tipo: un horario con turno activo está ocupado para todos.

Los bloqueos (turnos del paciente con DNI `99999`) se guardan con `tipo_turno = 1`. Antes, un horario bloqueado
de un médico con otro tipo (por ejemplo Deportología, `24`) figuraba libre en la lista para quien elegía ese tipo y
recién al confirmar daba «ocupado». Regla actual (`DisponibilidadReglas::ocupaHorario`, con tests en
`tests/Unit/Salud360DisponibilidadReglasTest.php`):

- **Bloqueo** (DNI 99999): ocupa el horario sin importar su `tipo_turno`.
- **Turno de un paciente real**: igual que siempre (mismo tipo, o cualquiera si el tipo tiene opciones; los turnos
  dobles siempre filtran por tipo).
- Los pagos de MercadoPago pendientes no cambian.

No hay migración ni corrección de datos: los bloqueos ya guardados con otro tipo quedan cubiertos por la regla.
`bloquear-dia` ahora bloquea los horarios de todos los tipos (antes solo los del `tipo_turno` pedido, por defecto 1).

**Reserva interna del panel web de la secretaria** (`SecretariaController::registrarAsignarTurno`, `registrarAsignarTurnoDoble`,
`registrarSobreturno`, agenda semanal): rechaza cualquier turno activo en el mismo horario **sin importar el tipo**
(bloqueo o turno real de otro tipo también ocupan), igual que el panel del médico y la API
(`DisponibilidadReglas::turnoDestinoLibre` / `destinosLibres`). Antes filtraba por tipo y dejaba reservar sobre un bloqueo.
Mover un turno (`cancelar_modificar_turno_id`) ya no lo cancela si el destino no se puede reservar (ocupado, el paciente ya
tiene otro turno ese día, sin cupo de primeros controles): cancelar el original y reservar el nuevo son una sola
transacción y, ante el rechazo (`turnoRegistrado` 0, 2 o 3, igual que antes), el turno original queda como estaba.

Formato de un turno:

```json
{
  "id": 123, "paciente_id": 45, "medico_id": 3, "consultorio_id": 1,
  "dia": 2, "horario": "09:20", "fecha": "2026-09-08",
  "asistio": 0, "sobreturno": 0, "primer_control": false, "caja": 0, "comentario": "",
  "tipo_turno": 1, "tipo_turno_nombre": "Consulta", "especialidad": null, "otorgado_por": "secretaria@mail.com",
  "cancelado_por": null, "activo": 1, "pago": 0, "pago_estado": null, "importe_reserva": null,
  "paciente": {"id": 45, "nombre": "…", "apellido": "…", "dni": "…", "telefono": "…", "mail": "…", "obra_social": "…", "numero_afiliado": "…"},
  "created_at": "…", "updated_at": "…"
}
```

### Agenda de todos los tipos de turno (`todos_los_tipos=1`)

Por omisión `agenda/dia`, `agenda/disponibilidad`, `agenda/semana` y `agenda/proximas-fechas` ofrecen **los horarios de un solo
tipo de turno**: el de `tipo_turno` (1 si no se manda). Un médico cuyos horarios son de otro tipo (por ejemplo, los viernes de
Deportología, `24`) veía la agenda vacía o incompleta, porque la app nunca pide otro tipo.

El parámetro `todos_los_tipos=1` (query string) cambia eso, y **solo ese parámetro**: sin él, o con cualquier otro valor
(`0`, `2`, `si`, vacío, una lista…), el comportamiento es exactamente el de siempre, incluido `tipo_turno=1` por omisión. Solo
activan el modo `1` y `true`. Un servidor viejo ignora el parámetro, así que se puede mandar sin riesgo.

Con `todos_los_tipos=1` (`tipo_turno` se ignora):

- **Horarios que se ofrecen**: los horarios fijos activos del médico, consultorio y día, con la misma vigencia y quincenal de
  siempre, **de todos los tipos**, salvo el tipo `4` (videollamada, que tiene su propio circuito:
  `horario_medico_videollamadas` y `turno_registrado_videollamadas`). Si una misma hora está cargada en dos tipos (la web lo impide
  al crear, pero puede haber filas cargadas a mano) se ofrece **una sola vez, con el tipo más bajo**. Los slots salen ordenados
  por hora.
- **Fecha especial** (`fechas_agregadas`): rige lo de siempre, esa fecha reemplaza la plantilla. Sus horarios no tienen tipo y
  salen con `tipo_turno: 1`.
- **Horarios ocupados**: cuenta como ocupado cualquier turno activo (`activo` 1 o 2) del día, **sin mirar su `tipo_turno`**
  (bloqueos y turnos de pacientes reales por igual): el mismo criterio de la validación al reservar. Los pagos de MercadoPago
  pendientes también ocupan el horario sin mirar el tipo (como `slotTienePagoPendiente` al reservar). Sin el modo nuevo, un turno
  o un pago pendiente de otro tipo no ocupa el horario en la lista (salvo bloqueos), y recién al reservar daría «ocupado».
- **`agenda/semana`**: un día entra si tiene algún horario de cualquier tipo (antes, solo de tipo 1) y sus `slots` son los de todos
  los tipos.
- **`agenda/proximas-fechas`**: devuelve las fechas con al menos un horario libre de cualquier tipo (antes, de un solo tipo).
- **Turnos dobles**: `agenda/disponibilidad` y `agenda/proximas-fechas` con `primer_control=1` y el módulo 3 activo siguen
  calculando los pares de un solo tipo (`tipo_turno`); `todos_los_tipos` no los cambia.

#### Campos nuevos (siempre, con o sin el modo nuevo)

Son aditivos; un cliente que no los conoce los ignora.

| Dónde | Campo | Valor |
|---|---|---|
| cada slot de `agenda/dia`, `agenda/disponibilidad` (sin pares) y `agenda/semana` | `tipo_turno` | entero: el tipo del horario (1 si el horario no trae tipo, por ejemplo de una fecha especial; 4 si se pidió `tipo_turno=4`) |
| ídem | `tipo_turno_nombre` | texto del catálogo `tipo_turnos` (el mismo de `catalogos.tipos_turno`); si falta, «Consulta» |
| cada turno (`agenda/dia`, `turnos`, `turnos/{id}`, alta de turnos…) | `tipo_turno_nombre` | ídem, según el `tipo_turno` del turno (que ya existía) |
| cada horario de `horarios_fijos[]` en `GET horarios` | `tipo_turno_nombre` | ídem |

Los slots de pares (`primer_control=1`, `{horario, horario2, libre}`) no cambian.

#### Ejemplo (datos inventados)

El médico 2 atiende los lunes de tipo 1 (Consulta) y los viernes de tipo 24 (Deportología).

```bash
# Como hasta ahora: el viernes no hay horarios de tipo 1
curl -s -H 'Authorization: Bearer <token>' \
  'https://turnosonlinebb.com/api/salud360/agenda/dia?medico_id=2&fecha=2026-11-13'
# → {"ok":true,"fecha":"2026-11-13","dia":5,...,"turnos":[],"slots":[],...}

# Con todos los tipos
curl -s -H 'Authorization: Bearer <token>' \
  'https://turnosonlinebb.com/api/salud360/agenda/dia?medico_id=2&fecha=2026-11-13&todos_los_tipos=1'
# → {"ok":true,"fecha":"2026-11-13","dia":5,"medico_id":2,"consultorio_id":2,"es_feriado":false,"turnos":[],
#    "slots":[
#      {"horario":"11:00","libre":1,"tipo_turno":24,"tipo_turno_nombre":"Deportología"},
#      {"horario":"11:30","libre":0,"tipo_turno":24,"tipo_turno_nombre":"Deportología"},
#      {"horario":"12:00","libre":1,"tipo_turno":24,"tipo_turno_nombre":"Deportología"}
#    ],"cantidad_sobreturnos":0,"modulo_caja_comentario":1}

# Próximas fechas: con el modo nuevo aparece el viernes
curl -s -H 'Authorization: Bearer <token>' \
  'https://turnosonlinebb.com/api/salud360/agenda/proximas-fechas?medico_id=2&desde=2026-11-09&cantidad=4'
# → {"ok":true,"fechas":["2026-11-09","2026-11-11","2026-11-16","2026-11-18"]}
curl -s -H 'Authorization: Bearer <token>' \
  'https://turnosonlinebb.com/api/salud360/agenda/proximas-fechas?medico_id=2&desde=2026-11-09&cantidad=4&todos_los_tipos=1'
# → {"ok":true,"fechas":["2026-11-09","2026-11-11","2026-11-13","2026-11-16"]}
```

Qué no cambia: la validación al reservar (`POST turnos`), las reglas de bloqueo, las escrituras (`POST horarios`, `POST turnos`),
la web pública, los paneles de la secretaria y del médico, `catalogos` y `auth/perfil`. La lógica pura está en
`DisponibilidadReglas::esModoTodosLosTipos`, `horariosDeTodosLosTipos` y `turnosQueOcupanSinFiltrarTipo` (tests en
`tests/Unit/Salud360DisponibilidadReglasTest.php`); la integración, en `AgendaService::slotsConTipo`.

### Pacientes

| Método | Ruta | Cuerpo / Query | Notas |
|---|---|---|---|
| GET | `pacientes` | `medico_id`, `[desde_id]`, `[limite=500]`, `[actualizado_desde]` | Pacientes vinculados al médico (`medico_pacientes`) o al consultorio (`paciente_secretarias`). Paginado por id: repetir con `desde_id = ultimo_id` mientras `hay_mas`. |
| GET | `pacientes/vinculados` | `medico_id`, `[bloqueados]` (0/1), `[q]` (DNI, apellido o nombre) | Los pacientes **asociados al médico**, sin paginar, sin repetir y ordenados por apellido: la unión de los que tienen vínculo (`medico_pacientes`) y los que tienen algún turno con él (`turno_registrados`). Cada uno incluye `bloqueado` y `vinculado_en`. Devuelve `total`. Ver «Pacientes del médico». |
| GET | `pacientes/buscar` | `q` (DNI, apellido, nombre o mail) | Máximo 50 |
| GET | `pacientes/pendientes` | `medico_id` | Registrados desde la app que esperan activación (`activo = 2`) |
| GET | `pacientes/{id}` | | Incluye `medicos[] {medico_id, bloqueado}` |
| POST | `pacientes` | `medico_id`, `dni`, `nombre`, `apellido`, `[telefono]`, `[mail]`, `[fecha_nacimiento]`, `[domicilio]`, `[localidad]`, `[obra_social]`, `[numero_afiliado]`, `[obra_social_plan]`, `[afiliado_obligatorio]` | El DNI no se duplica: si ya existe se vincula al médico. Solo se actualizan sus datos si ya era un paciente de ese médico; si no, la ficha queda intacta y se devuelve tal cual. `201` si es nuevo. Ver «Pacientes del médico». |
| PUT | `pacientes/{id}` | mismos campos | |
| POST | `pacientes/{id}/activar` | `medico_id` | `activo = 1`, vincula y envía el mail de activación |
| POST | `pacientes/{id}/bloqueo` | `medico_id`, `bloqueado` (0/1) | |

#### Pacientes del médico (`pacientes/vinculados` y `POST pacientes`)

Un paciente está **asociado a un médico** si cumple alguna de estas dos:

1. tiene una fila en `medico_pacientes` con ese médico (bloqueado o no);
2. tiene algún turno con él en `turno_registrados`, **de cualquier estado** (`activo` 0, 1, 2…): un turno cancelado también cuenta como «tuvo turno».
   Es la misma convención de `GET turnos/paciente/{id}`, que tampoco filtra por `activo`.

**`GET pacientes/vinculados?medico_id[&bloqueados=0|1][&q]`** devuelve la unión de las dos, una sola vez por paciente, con el mismo formato, orden
(apellido, nombre, id) y filtros (`bloqueados`, `q`) de siempre. Para los que están solo por turnos (sin fila en `medico_pacientes`):
`bloqueado = 0` y `vinculado_en = null` (no hay fecha de vínculo). `bloqueados=0` los incluye y `bloqueados=1` no. Se hace en una sola consulta
(sin N+1) y no se filtra por `pacientes.activo` ni por el paciente «bloqueo» (DNI 99999), igual que antes. No cambió el `403` ni el `401`.

```json
{ "ok": true, "medico_id": 8, "total": 1, "pacientes": [
  { "id": 4101, "nombre": "Prueba", "apellido": "Dos", "dni": 90000002, "telefono": "555", "domicilio": "", "localidad": "", "mail": "",
    "nota": null, "fecha_nacimiento": null, "obra_social": "OS Dos", "numero_afiliado": "", "obra_social_plan": "", "afiliado_obligatorio": 0,
    "activo": 1, "created_at": "2026-11-05 19:45:51", "updated_at": "2026-11-05 19:45:51",
    "bloqueado": 0, "vinculado_en": null }
] }
```

(un paciente que el médico 8 tiene solo por un turno; si tuviera vínculo, `vinculado_en` sería la fecha de la fila de `medico_pacientes`).

**`POST pacientes`** (alta por DNI, sin duplicar):

| DNI | ¿Asociado al médico? | Qué pasa | HTTP | `creado` |
|---|---|---|---|---|
| nuevo | — | se crea con los datos enviados (`nombre` y `apellido` obligatorios) y se vincula | `201` | `true` |
| existente | sí | se actualizan los datos enviados (como siempre) | `200` | `false` |
| existente | **no** | **no se modifica ningún campo de `pacientes`** (ni siquiera los vacíos); solo se crea el vínculo con el médico (`medico_pacientes`) y con el consultorio (`paciente_secretarias`). La respuesta trae la ficha tal cual está en la base. No se validan `nombre`/`apellido` | `200` | `false` |

Después de ese alta el paciente ya está asociado, así que un nuevo `POST` del mismo médico sí actualiza sus datos. La regla «¿se pueden escribir los datos?» está en
`app/Services/Salud360/PacienteAltaReglas.php` (se prueba con phpunit sin base).

```bash
# Médico 1 da de alta un DNI nuevo (datos inventados)
curl -X POST "$BASE/api/salud360/pacientes" -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" \
  -d '{"medico_id":1,"dni":"90000001","nombre":"Prueba","apellido":"Uno","telefono":"111","obra_social":"OS Original"}'
# → 201 {"ok":true,"paciente":{"id":4102,"nombre":"Prueba","apellido":"Uno","dni":90000001,"telefono":"111",...,"obra_social":"OS Original",...},"creado":true}

# El médico 8 da de alta el mismo DNI con otros datos: no se pisa nada, se asocia y se devuelve la ficha original
curl -X POST "$BASE/api/salud360/pacientes" -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" \
  -d '{"medico_id":8,"dni":"90000001","nombre":"Otro","apellido":"Nombre","telefono":"999","obra_social":"OS Distinta"}'
# → 200 {"ok":true,"paciente":{"id":4102,"nombre":"Prueba","apellido":"Uno","dni":90000001,"telefono":"111",...,"obra_social":"OS Original",...},"creado":false}
```

Pendiente (aparte): `GET pacientes/buscar`, `GET pacientes/{id}` y `PUT pacientes/{id}` no limitan por médico (no resuelven `medico_id`):
cualquier usuario con token ve o edita cualquier ficha. Esta sección solo cubre `vinculados` y el alta.

### Horarios y configuración del médico

| Método | Ruta | Cuerpo | Notas |
|---|---|---|---|
| GET | `horarios` | query `medico_id` | `horarios_fijos[]` (con `valido_desde/hasta`, `tipo_turno`, `tipo_turno_nombre`), `fechas_especiales[]` futuras con sus horarios, `cupo_primer_control`, `ventana_dias`, `modulos` |
| POST | `horarios` | `medico_id`, `dia`, `horario`, `[tipo_turno=1]`, `[valido_desde]`, `[valido_hasta]` | Horario fijo semanal. Si viene `tipo_turno`, tiene que ser un tipo habilitado del médico (`422 tipo_no_habilitado`); un médico sin tipos habilitados ofrece solo el `1`, y con un solo tipo habilitado también se acepta el `1`. Ver «Validación del tipo al cargar horarios y reservar». |
| PUT | `horarios/{id}` | `[valido_desde]`, `[valido_hasta]` | Vigencia |
| DELETE | `horarios/{id}` | | Desactiva |
| POST | `horarios/fecha-especial` | `medico_id`, `fecha`, `horarios[]` | Fecha agregada que reemplaza la plantilla ese día |
| DELETE | `horarios/fecha-especial/{id}` | | Desactiva la fecha y sus horarios |
| DELETE | `horarios/fecha-especial/horario/{id}` | | Desactiva un horario de la fecha |
| PUT | `config/primer-control` | `medico_id`, `dias[] {dia, cantidad}` | Cupo de primeros controles por día |
| PUT | `config/ventana-dias` | `medico_id`, `dias` | Módulo 9 |

### Catálogos, obras sociales, mensajes, feriados

| Método | Ruta | Notas |
|---|---|---|
| GET | `medicos/{id}/foto` | Foto del médico (`public/images/medicos`), imagen binaria, sin token. 404 `sin_foto` si no tiene |
| POST | `medicos/{id}/foto` | Subir la foto del médico (multipart `foto`), solo administrador: ver «Foto del médico (spec 013 de Salud 360)» |
| DELETE | `medicos/{id}/foto` | Quitar la foto (vuelve a `medico_sin_foto.png`), solo administrador: ver «Foto del médico» |
| GET | `catalogos` | `consultorios` (con `foto` y `config`: ver «Estilo e ícono del consultorio»), `especialidades`, `medicos` (con `tiene_horarios`, `tiene_agenda` y `visible_en_turnos`), `obras_sociales`, `feriados` (desde 60 días atrás), `modulos`, `receta_estados`, `tipos_turno`, `hoy` |
| GET | `obras-sociales?medico_id` | Obras sociales del médico con `activo`, `importe`, `importe_reserva` |
| POST | `obras-sociales` | `medico_id`, `obra_social_id`, `[activo]`, `[importe]` |
| GET | `mensajes?medico_id` | Mensajes especiales del médico |
| POST | `mensajes` | `medico_id`, `titulo`, `descripcion`, `[valido_desde]`, `[valido_hasta]`, `[activo=1]`. Devuelve `id` |
| PUT | `mensajes/{id}` | Actualiza solo los campos enviados: `[titulo]`, `[descripcion]`, `[valido_desde]`, `[valido_hasta]`, `[activo]` (fecha en `null`/`""` la borra) |
| DELETE | `mensajes/{id}` | Borra el mensaje |
| POST | `feriados` | `fecha`, `descripcion` (solo admin) |
| DELETE | `feriados/{id}` | (solo admin) |

### Agenda por médico

Dos datos independientes por médico, que el administrador decide desde el panel de la app:

| Dato | Dónde se guarda | Qué significa |
|---|---|---|
| **Tiene agenda** | `medicos.tiene_agenda` (`tinyint(1)`, `DEFAULT 1`) | El médico maneja turnos. No se deduce de los horarios cargados. |
| **Visible para pacientes** | `medicos.castigo_automatico` («Mostrar Médico», `1` = se muestra) | El paciente lo ve en la web para pedir turno. Es la columna de siempre: no cambió su significado ni la web. |

Combinaciones válidas al escribir: sin agenda; con agenda interna (no visible); con agenda pública (visible).
**«Sin agenda y visible» no se puede escribir** (puede existir en la base de antes: se informa tal cual).

La migración rellena `tiene_agenda` con el mismo criterio de `tiene_horarios` (hay un `horario_medicos` con
`activo = 1`: 1 si tiene, 0 si no), así que al activarla ningún médico cambia de estado; `castigo_automatico` no se toca.
Mientras la migración no corrió, `tiene_agenda` y `visible_en_turnos` no se informan y la app sigue con `tiene_horarios`;
el `PUT` responde `422 no_disponible`.

#### Campos nuevos en `catalogos` y `auth/perfil`

En cada elemento de `catalogos.medicos`, en `perfil.medico` y en cada elemento de `perfil.secretaria.medicos[]`
(los tres salen de `Salud360Controller::formatearMedico`), sin quitar ni cambiar ningún campo anterior:

| Campo | Valor |
|---|---|
| `tiene_horarios` | `0` / `1`: hay horarios cargados. Sigue igual (respaldo de la app cuando no llega `tiene_agenda`). |
| `tiene_agenda` | `0` / `1`: columna `medicos.tiene_agenda`. |
| `visible_en_turnos` | `0` / `1`: `castigo_automatico == 1`. |

```json
{
  "id": 12, "nombre": "Ana", "apellido": "Pérez", "mail": "ana@ejemplo.com", "telefono": "1155550000",
  "especialidad_id": 3, "especialidad": "Clínica médica", "consultorio_id": 2, "activo": 1,
  "tiene_horarios": 1, "tiene_agenda": 1, "visible_en_turnos": 0,
  "historias_clinicas": ["clinica"]
}
```

#### `PUT medicos/{id}/agenda` (solo administrador)

`{id}` es el número de médico de turnos. Cuerpo (al menos uno de los dos, booleanos):

```json
{ "tiene_agenda": false, "visible_en_turnos": false }
```

Reglas, en este orden:

1. No es administrador → `403` `sin_permiso`.
2. Médico inexistente → `404` `no_encontrado` (se busca por `id`, esté activo o dado de baja).
3. Ningún campo, o valor que no es booleano (`true`/`false`, `1`/`0` o sus textos) → `422` `datos_invalidos`.
4. `tiene_agenda = false` → el médico queda también con `castigo_automatico = 0`, venga o no `visible_en_turnos`.
   Si el mismo pedido trae `visible_en_turnos = true` → `422` `agenda_requerida`.
5. `visible_en_turnos = true` en un médico sin agenda (ni la tiene ni la trae el pedido) → `422` `agenda_requerida`. No se guarda nada.
6. Solo `tiene_agenda = true` → la visibilidad no cambia. Apagar solo `visible_en_turnos` se puede siempre.
7. Todo en una transacción, con la fila del médico bloqueada. Solo se escribe lo que cambia: repetir el pedido no toca nada y da la misma respuesta.

No cancela ni modifica turnos, y no toca horarios, licencias ni `salud360_medico_hc`: apagar la agenda **no borra** lo cargado.

Respuesta `200`, siempre con el estado final de los dos y el aviso de turnos futuros:

```json
{ "ok": true, "medico_id": 12, "tiene_agenda": false, "visible_en_turnos": false, "turnos_futuros": 3 }
```

- `tiene_agenda` y `visible_en_turnos` van como booleanos JSON acá (en `catalogos` y `perfil` van como `0`/`1`).
- `turnos_futuros`: turnos del médico con fecha de hoy en adelante y vigentes, en todos sus consultorios. Vigente = no cancelado
  (`turno_registrados.activo` en 1 o 2, lo mismo que ocupa un horario en la agenda). Se informa siempre; importa cuando se apagó la agenda.
  Solo cuenta `turno_registrados` (las videollamadas no se gestionan desde Salud 360).

Errores (formato de siempre: `ok`, `mensaje`, `codigo`):

| HTTP | `codigo` | Cuándo | Ejemplo |
|---|---|---|---|
| 401 | `sin_token` / `token` | Sin token, o token inválido o vencido (middleware) | `{"ok":false,"mensaje":"No autenticado.","codigo":"sin_token"}` |
| 403 | `sin_permiso` | No es administrador | `{"ok":false,"mensaje":"Solo el administrador puede cambiar la agenda de un médico.","codigo":"sin_permiso"}` |
| 404 | `no_encontrado` | Médico inexistente | `{"ok":false,"mensaje":"Médico no encontrado.","codigo":"no_encontrado"}` |
| 422 | `datos_invalidos` | Cuerpo sin ninguno de los dos campos, o no booleano | `{"ok":false,"mensaje":"El campo tiene_agenda tiene que ser verdadero o falso.","codigo":"datos_invalidos"}` |
| 422 | `agenda_requerida` | Visible sin agenda (reglas 4 y 5) | `{"ok":false,"mensaje":"Para mostrar al médico a los pacientes primero tiene que tener agenda de turnos.","codigo":"agenda_requerida"}` |
| 422 | `no_disponible` | Falta correr la migración (columna `tiene_agenda`) | |

Ejemplos (datos inventados):

```bash
# Apagar la agenda del médico 12 (queda también no visible)
curl -s -X PUT https://turnosonlinebb.com/api/salud360/medicos/12/agenda \
  -H 'Accept: application/json' -H 'Content-Type: application/json' -H 'Authorization: Bearer <token admin>' \
  -d '{"tiene_agenda":false}'
# → {"ok":true,"medico_id":12,"tiene_agenda":false,"visible_en_turnos":false,"turnos_futuros":3}

# Dar agenda pública al médico 12
curl -s -X PUT .../medicos/12/agenda ... -d '{"tiene_agenda":true,"visible_en_turnos":true}'
# → {"ok":true,"medico_id":12,"tiene_agenda":true,"visible_en_turnos":true,"turnos_futuros":3}

# Mostrarlo sin agenda: no se puede
curl -s -X PUT .../medicos/41/agenda ... -d '{"visible_en_turnos":true}'
# → 422 {"ok":false,"mensaje":"Para mostrar al médico a los pacientes primero tiene que tener agenda de turnos.","codigo":"agenda_requerida"}
```

Qué no hace: los endpoints de `agenda/*`, `turnos/*`, `horarios/*` y `recetas/*` **no** se bloquean por «tiene agenda»
(la app solo oculta las pantallas) y las listas de la web para el paciente siguen mirando solo `castigo_automatico`.

### Historias clínicas por médico

#### `PUT medicos/{id}/historias-clinicas` (solo administrador)

Deja habilitadas al médico **exactamente** las historias clínicas indicadas; las demás quedan inactivas. Es lo mismo que la web hace con
`POST admin_hc_medico` (`HistoriaClinicaService::guardar`), pero con token. `{id}` es el número de médico de turnos. Cuerpo:

```json
{ "historias_clinicas": ["pediatria", "clinica"] }
```

`[]` deshabilita todas. Los códigos válidos son los de `historias_clinicas` (`pediatria`, `clinica`, `hepatologia`, `gineco`,
`cardiologia`, `endocrinologia`, `hematologia`, `desarrollo_infantil`, `odontologia`); se comparan exactos (`Pediatria` o `pediatria ` no valen).

Reglas, en este orden:

1. No es administrador → `403` `sin_permiso`.
2. Médico inexistente → `404` `no_encontrado` (se busca por `id`, esté activo o dado de baja).
3. `historias_clinicas` ausente, que no es una lista (texto, `null`, objeto JSON...) o con algún elemento que no es texto → `422` `datos_invalidos`.
4. Algún código fuera del catálogo → `422` `datos_invalidos`, con el mensaje nombrando los códigos desconocidos. No se descarta ninguno en
   silencio ni se guarda el resto.
5. Los repetidos se juntan. Todo en una transacción, con la fila del médico bloqueada. Es idempotente: repetir el pedido da lo mismo y no toca nada.

Lo que se quita **no se borra**: la fila de `salud360_medico_hc` queda con `activo = 0` y se reactiva si se vuelve a pedir.
No toca agenda, licencias, horarios ni otras tablas.

Respuesta `200`, con la lista final real (los códigos activos tras guardar, en el orden del catálogo):

```json
{ "ok": true, "medico_id": 12, "historias_clinicas": ["pediatria", "clinica"] }
```

`GET catalogos` y `auth/perfil` informan el cambio de inmediato en `historias_clinicas` del médico.

Errores (formato de siempre: `ok`, `mensaje`, `codigo`):

| HTTP | `codigo` | Cuándo | Ejemplo |
|---|---|---|---|
| 401 | `sin_token` / `token` | Sin token, o token inválido o vencido (middleware) | `{"ok":false,"mensaje":"No autenticado.","codigo":"sin_token"}` |
| 403 | `sin_permiso` | No es administrador | `{"ok":false,"mensaje":"Solo el administrador puede cambiar las historias clínicas de un médico.","codigo":"sin_permiso"}` |
| 404 | `no_encontrado` | Médico inexistente | `{"ok":false,"mensaje":"Médico no encontrado.","codigo":"no_encontrado"}` |
| 422 | `datos_invalidos` | Falta `historias_clinicas`, no es lista o un elemento no es texto | `{"ok":false,"mensaje":"Falta historias_clinicas: la lista de códigos que quedan habilitadas ([] para ninguna). Códigos válidos: pediatria, clinica, ...","codigo":"datos_invalidos"}` |
| 422 | `datos_invalidos` | Códigos desconocidos (los nombra) | `{"ok":false,"mensaje":"Historia clínica desconocida: «oftalmologia». Códigos válidos: pediatria, clinica, ...","codigo":"datos_invalidos"}` |

Ejemplos (datos inventados):

```bash
# Dejar al médico 12 con pediatría y clínica
curl -s -X PUT https://turnosonlinebb.com/api/salud360/medicos/12/historias-clinicas \
  -H 'Accept: application/json' -H 'Content-Type: application/json' -H 'Authorization: Bearer <token admin>' \
  -d '{"historias_clinicas":["clinica","pediatria"]}'
# → {"ok":true,"medico_id":12,"historias_clinicas":["pediatria","clinica"]}

# Quitarle todas
curl -s -X PUT .../medicos/12/historias-clinicas ... -d '{"historias_clinicas":[]}'
# → {"ok":true,"medico_id":12,"historias_clinicas":[]}

# Código que no existe
curl -s -X PUT .../medicos/12/historias-clinicas ... -d '{"historias_clinicas":["pediatria","oftalmologia"]}'
# → 422 {"ok":false,"mensaje":"Historia clínica desconocida: «oftalmologia». Códigos válidos: pediatria, clinica, hepatologia, gineco, cardiologia, endocrinologia, hematologia, desarrollo_infantil, odontologia.","codigo":"datos_invalidos"}
```

### Tipos de turno

Lleva a la app lo que la web de administración hace en «Tipos de turno» del alta de médico. **Cambiarlos es solo del administrador** (`PUT`, y el catálogo global); **leer** los de un médico (`GET medicos/{id}/tipos-turno`) pueden también el médico dueño y la secretaria con permiso, porque la app los necesita para cargar horarios y reservar. La API reutiliza
`App\Services\TipoTurnoService` (`crear`, `guardar`, `guardarOpciones`), el mismo que usa la web, así que los datos quedan igual que si
se cargaran desde ahí. No toca horarios, turnos, agenda ni historias clínicas.

Tres tablas:

- `tipo_turnos`: el catálogo global (`id` autoincremental, `nombre`, `activo`). Un tipo no se borra.
- `medico_tipo_turnos`: qué tipos ofrece cada médico (`activo`) y bajo qué condición (`primer_control`).
- `tipo_turno_opciones`: opciones de un tipo «padre» para un médico (otro tipo del catálogo, distinto del padre). El horario queda
  asociado al padre y el paciente elige la opción recién al confirmar el turno.

#### Condición del tipo: `primer_control`

| Valor | Significa | Se le ofrece al paciente |
|---|---|---|
| `null` | **Siempre** | Tanto si es su primera consulta como si no |
| `1` | **Solo primera consulta** | Solo si el paciente dijo que es su primera consulta |
| `0` | **Solo consultas de seguimiento** | Solo si el paciente dijo que no es su primera consulta |

En el cuerpo del `PUT` tiene que ser exactamente `null`, `0` o `1` (JSON estricto: `"1"`, `true`, `""` o `2` dan `422`). Si no se manda la
clave, es «siempre» (`null`), igual que un id suelto en la web.

#### `GET tipos-turno`

El catálogo completo, **también los inactivos** (`activo` 0/1), ordenado por `id` (como lo lista la web). Respuesta `200`:

```json
{ "ok": true, "tipos": [
  { "id": 1, "nombre": "Consulta", "activo": 1 },
  { "id": 40, "nombre": "Control rápido", "activo": 1 },
  { "id": 41, "nombre": "Tipo en desuso", "activo": 0 }
] }
```

#### `POST tipos-turno` (cuerpo `{"nombre": "..."}`)

Crea un tipo nuevo, activo, con `TipoTurnoService::crear`. Reglas, en este orden:

1. No es administrador → `403` `sin_permiso`.
2. `nombre` ausente, que no es texto, vacío o solo espacios, o de más de **60 caracteres** (ya sin los espacios de los extremos) → `422` `datos_invalidos`.
3. Ya existe un tipo con ese nombre, **sin distinguir mayúsculas ni espacios de los extremos** y también contra los inactivos → `409`
   `nombre_repetido`, con la ficha del existente en `tipo`. **No crea nada.** (Esta regla es solo de la API: la web no valida nombres repetidos.)
4. Si no, se guarda el nombre sin los espacios de los extremos y responde `201`. La comprobación y el alta van en una transacción con el
   catálogo bloqueado, así que dos pedidos a la vez con el mismo nombre no crean dos tipos.

```json
{ "ok": true, "tipo": { "id": 42, "nombre": "Control anual", "activo": 1 } }
```

```json
{ "ok": false, "mensaje": "Ya existe un tipo de turno con ese nombre: «Control anual» (id 42).", "codigo": "nombre_repetido",
  "tipo": { "id": 42, "nombre": "Control anual", "activo": 1 } }
```

#### `GET medicos/{id}/tipos-turno`

Solo los tipos **habilitados** del médico (`activo = 1`) que siguen activos en el catálogo (los que muestra la web), por `id`, cada uno con
su condición y sus **opciones activas**. Las opciones guardadas de tipos que no están habilitados no se informan (se conservan, ocultas).

**Quién puede leerlo** (los mismos permisos del resto de la API, `puedeGestionarMedico`):

| Quién | Resultado |
|---|---|
| Administrador | `200` con cualquier médico, activo o dado de baja |
| Médico | `200` solo con su propio `{id}` (si está activo); con el de otro médico, `403` `sin_permiso` |
| Secretaria | `200` con los médicos activos de sus consultorios; con cualquier otro, `403` `sin_permiso` |

`403` `sin_permiso` va antes que el `404`: un médico o una secretaria que pide un `{id}` que no es suyo, exista o no, recibe `403`. El
administrador recibe `404` `no_encontrado` si el médico no existe (se busca por `id`, esté activo o dado de baja). Respuesta `200`:

```json
{ "ok": true, "medico_id": 12, "tipos": [
  { "id": 1, "nombre": "Consulta", "primer_control": null, "opciones": [] },
  { "id": 40, "nombre": "Control rápido", "primer_control": 0, "opciones": [] },
  { "id": 43, "nombre": "Estudios", "primer_control": 1,
    "opciones": [ { "id": 44, "nombre": "Estudio A" }, { "id": 45, "nombre": "Estudio B" } ] }
] }
```

#### `PUT medicos/{id}/tipos-turno`

Deja habilitados al médico **exactamente** los tipos de la lista (`[]` los deshabilita todos), con su condición y, si se quiere, sus
opciones. Cuerpo JSON:

```json
{ "tipos": [
  { "id": 1, "primer_control": null },
  { "id": 40, "primer_control": 0 },
  { "id": 43, "primer_control": 1, "opciones": [44, 45] }
] }
```

- `primer_control`: ver arriba (opcional; si falta, `null`).
- `opciones` (opcional por tipo): si viene, deja **exactamente** esas opciones para ese tipo (`[]` las apaga todas); si no viene, las
  opciones de ese tipo **no se tocan**. Las de un tipo que no está en la lista tampoco se tocan.

Reglas, en este orden:

1. No es administrador → `403` `sin_permiso`.
2. Médico inexistente → `404` `no_encontrado`.
3. Forma (JSON estricto) → `422` `datos_invalidos`, con el mensaje diciendo qué campo está mal (`tipos[1].primer_control`...): `tipos` ausente o
   que no es una lista; un elemento que no es objeto; `id` que no es un entero mayor que cero; `primer_control` distinto de `null`/`0`/`1`;
   `opciones` que no es una lista de enteros mayores que cero. Un cuerpo que no es JSON cuenta como «falta `tipos`».
4. Catálogo → `422` `datos_invalidos` nombrando el id: un `id` que no existe en el catálogo o está inactivo; un `id` repetido; una opción
   inexistente o inactiva; una opción igual a su propio tipo. Una opción puede ser cualquier otro tipo del catálogo, aunque el médico no lo tenga habilitado.
   Las opciones repetidas dentro de un tipo se juntan.
5. Todo en **una transacción**, con la fila del médico bloqueada (`TipoTurnoService::guardar` y `guardarOpciones`). Si algo falla no se guarda nada.
   Es idempotente: repetir el pedido da la misma respuesta.

Lo que se quita **no se borra**: la fila de `medico_tipo_turnos` queda con `activo = 0` (conserva su `primer_control`) y se reactiva si se vuelve
a pedir. Las opciones guardadas de un tipo deshabilitado se conservan y reaparecen si se lo vuelve a habilitar sin mandar `opciones`.

Deshabilitar un tipo que todavía tiene horarios o turnos **no falla** (la web lo permite): no se toca ninguno. Pero la respuesta trae
`avisos` (lista de textos, `[]` si nada): uno por cada tipo **no habilitado** con horarios fijos activos del médico (`horario_medicos.activo = 1`,
de cualquier consultorio), con la cantidad. Es el estado final, no solo lo que cambió este pedido; solo números y nombres de tipo, sin datos
personales. La app lo muestra tal cual.

Respuesta `200`: el mismo contenido que el `GET` (estado final real leído de la base) más `avisos`:

```json
{ "ok": true, "medico_id": 12, "tipos": [
  { "id": 43, "nombre": "Estudios", "primer_control": 1,
    "opciones": [ { "id": 44, "nombre": "Estudio A" }, { "id": 45, "nombre": "Estudio B" } ] }
], "avisos": [ "El tipo Consulta sigue teniendo 17 horarios activos.", "El tipo Control rápido sigue teniendo 1 horario activo." ] }
```

Errores (formato de siempre: `ok`, `mensaje`, `codigo`):

| HTTP | `codigo` | Cuándo | Ejemplo |
|---|---|---|---|
| 401 | `sin_token` / `token` | Sin token, o token inválido o vencido (middleware) | `{"ok":false,"mensaje":"No autenticado.","codigo":"sin_token"}` |
| 403 | `sin_permiso` | `PUT medicos/{id}/tipos-turno`, `GET` y `POST tipos-turno` sin ser administrador; `GET medicos/{id}/tipos-turno` de un médico sobre el que no se tiene permiso | `{"ok":false,"mensaje":"Solo el administrador puede cambiar los tipos de turno de un médico.","codigo":"sin_permiso"}` |
| 404 | `no_encontrado` | Médico inexistente | `{"ok":false,"mensaje":"Médico no encontrado.","codigo":"no_encontrado"}` |
| 409 | `nombre_repetido` | `POST tipos-turno` con un nombre que ya existe | ver arriba |
| 422 | `datos_invalidos` | Falta `tipos` | `{"ok":false,"mensaje":"Falta tipos: la lista de tipos de turno que quedan habilitados ([] para ninguno).","codigo":"datos_invalidos"}` |
| 422 | `datos_invalidos` | `primer_control` mal | `{"ok":false,"mensaje":"tipos[0].primer_control tiene que ser null (siempre), 1 (solo primera consulta) o 0 (solo consultas de seguimiento).","codigo":"datos_invalidos"}` |
| 422 | `datos_invalidos` | Tipo inexistente o inactivo | `{"ok":false,"mensaje":"El tipo de turno 999 (tipos[0].id) no existe en el catálogo o está inactivo.","codigo":"datos_invalidos"}` |
| 422 | `datos_invalidos` | Tipo repetido | `{"ok":false,"mensaje":"El tipo de turno 1 está repetido en tipos.","codigo":"datos_invalidos"}` |
| 422 | `datos_invalidos` | Opción igual a su tipo | `{"ok":false,"mensaje":"El tipo de turno 1 no puede ser opción de sí mismo (tipos[0].opciones).","codigo":"datos_invalidos"}` |
| 422 | `datos_invalidos` | Opción inexistente o inactiva | `{"ok":false,"mensaje":"La opción 777 (tipos[0].opciones) no existe en el catálogo o está inactiva.","codigo":"datos_invalidos"}` |
| 422 | `datos_invalidos` | `nombre` vacío, que no es texto o de más de 60 caracteres | `{"ok":false,"mensaje":"nombre no puede pasar de 60 caracteres.","codigo":"datos_invalidos"}` |

Ejemplos (datos inventados):

```bash
# Crear un tipo
curl -s -X POST https://turnosonlinebb.com/api/salud360/tipos-turno \
  -H 'Accept: application/json' -H 'Content-Type: application/json' -H 'Authorization: Bearer <token admin>' \
  -d '{"nombre":"Control anual"}'
# → 201 {"ok":true,"tipo":{"id":42,"nombre":"Control anual","activo":1}}

# Otra vez, con otras mayúsculas: no crea nada
curl -s -X POST .../tipos-turno ... -d '{"nombre":"  CONTROL ANUAL "}'
# → 409 {"ok":false,"mensaje":"Ya existe un tipo de turno con ese nombre: «Control anual» (id 42).","codigo":"nombre_repetido","tipo":{"id":42,"nombre":"Control anual","activo":1}}

# Dejar al médico 12 con «Estudios» solo en la primera consulta y dos opciones
curl -s -X PUT .../medicos/12/tipos-turno ... -d '{"tipos":[{"id":43,"primer_control":1,"opciones":[44,45]}]}'
# → 200 (ver arriba), con avisos si le quedan horarios de los tipos que se sacaron

# Deshabilitar todos
curl -s -X PUT .../medicos/12/tipos-turno ... -d '{"tipos":[]}'
# → 200 {"ok":true,"medico_id":12,"tipos":[],"avisos":[]}

# primer_control como texto
curl -s -X PUT .../medicos/12/tipos-turno ... -d '{"tipos":[{"id":43,"primer_control":"1"}]}'
# → 422 {"ok":false,"mensaje":"tipos[0].primer_control tiene que ser null (siempre), 1 (solo primera consulta) o 0 (solo consultas de seguimiento).","codigo":"datos_invalidos"}
```

`GET catalogos` y `auth/perfil` no cambian con esta entrega.

### Validación del tipo al cargar horarios y reservar

Hasta ahora `POST horarios`, `POST turnos` y `POST turnos/sobreturno` guardaban cualquier `tipo_turno` que llegara. Ahora lo validan, **solo si
`tipo_turno` viene explícito en el cuerpo**. Sin `tipo_turno` (o con `null`/`""`) todo sigue exactamente como antes; la app ya publicada no
se ve afectada mientras no mande un tipo que no corresponda. Las reglas están en `TipoEnReservaReglas` (con tests en
`tests/Unit/Salud360TipoEnReservaReglasTest.php`). No se toca ningún dato existente: los horarios y turnos ya guardados quedan como están.

#### `POST horarios`: el tipo tiene que estar habilitado al médico (`422 tipo_no_habilitado`)

Igual que la web (`guardarHorarioFijo`): el tipo de un horario fijo nuevo tiene que ser uno de los **habilitados** del médico
(`GET medicos/{id}/tipos-turno`, tabla `medico_tipo_turnos` con `activo = 1`). Un médico **sin ningún tipo habilitado** ofrece solo la
«Consulta» (`1`): con `tipo_turno: 1` se acepta y con cualquier otro, `422`. Sin `tipo_turno` se guarda `1`, como siempre.

- La validación va **después** de `duplicado`: repetir un horario que ya existe sigue dando `409 duplicado` (la app lo toma como «ya estaba»).
- Una opción de un tipo no cuenta como tipo habilitado: un horario es siempre de un tipo «padre» habilitado; la opción se elige al reservar.
- Un médico con **2 o más** habilitados que no incluyen el `1` no puede cargar horarios de tipo `1` (hay que mandar uno de los suyos). Con **a lo
  sumo un** tipo habilitado, el `1` se acepta igual: ver «Un solo tipo habilitado: el `1` de la app publicada».
- `PUT horarios/{id}` (vigencia), las fechas especiales y `bloquear-dia` no reciben un tipo que guardar y no cambian.

```json
{ "ok": false, "mensaje": "El tipo Deportología (24) no está habilitado para este médico.", "codigo": "tipo_no_habilitado" }
```

#### `POST turnos` y `POST turnos/sobreturno`: el tipo tiene que ser el del horario o una opción suya (`422 tipo_invalido`)

Si viene `tipo_turno` y el slot (misma fecha, hora y consultorio) corresponde a un **horario fijo activo y vigente** (`horario_medicos`) de tipo
`T`, el tipo recibido tiene que ser:

- el propio `T`, o
- una **opción vigente** de `T` para ese médico (`tipo_turno_opciones` con `activo = 1`; las que devuelve el `GET` dentro de `opciones` de `T`).

Si no, `422 tipo_invalido` y no se guarda nada. El turno se guarda con el **tipo recibido**: si es una opción, `turno_registrados.tipo_turno` queda
con el id de la opción (como hace la web al confirmar), y `tipo_turno_nombre` sale con el nombre de la opción. El primer control doble
(`horario2`) valida también el segundo horario.

Excepción: si el médico tiene a lo sumo un tipo habilitado, un `tipo_turno` igual a `1` se acepta y el turno se guarda con `T` (ver la sección
siguiente). Con 2 o más habilitados el `1` sobre un horario de otro tipo sigue siendo `422 tipo_invalido`.

**No se valida** (todo igual que hoy) cuando:

| Situación | Por qué |
|---|---|
| El cuerpo no trae `tipo_turno` (o es `null`/`""`) | El turno se guarda con tipo `1`, como siempre |
| El slot no es de la plantilla: la fecha tiene una **fecha especial** (`horarios/fecha-especial`), o el sobreturno es a una hora que no está cargada | No hay horario con tipo contra el cual comparar |
| `tipo_turno` es `4` (videollamada) | Tiene su propio circuito (`horario_medico_videollamadas`) y no pasa por la plantilla |
| Los **bloqueos** (paciente DNI `99999`, `turnos/bloquear-dia`) | Cada bloqueo se guarda con el tipo de su propio horario, sin cambios |

`ocupado`, `mismo_dia` y `cupo_primer_control` se comprueban **antes** que el tipo: un pedido que ya fallaba con `409` sigue fallando igual.

```json
{ "ok": false, "mensaje": "El tipo Consulta y evaluación (27) no corresponde a ese horario: es de tipo Deportología (24) y Consulta y evaluación (27) no es una de sus opciones.", "codigo": "tipo_invalido" }
```

La lista de horarios libres sigue coherente con un turno guardado con una opción: con `todos_los_tipos=1` cualquier turno activo ocupa el horario, y
sin él, pedir los horarios del tipo `T` cuenta como ocupado todo turno mientras `T` tenga opciones configuradas (regla de siempre). Si más tarde se
sacan todas las opciones de `T`, un turno ya guardado con una de ellas deja de figurar ocupado en la lista de `T` (sin `todos_los_tipos`) y recién da
`409 ocupado` al reservar: es el comportamiento anterior, no cambia.

Ejemplos (datos inventados; el médico 12 tiene habilitados «Consulta» (1) y «Estudios» (43) con las opciones 44 y 45, y los viernes a las 11:00
son horarios de «Estudios»):

```bash
# Leer los tipos del médico con el token del propio médico (o de su secretaria)
curl -s https://turnosonlinebb.com/api/salud360/medicos/12/tipos-turno \
  -H 'Accept: application/json' -H 'Authorization: Bearer <token médico 12>'
# → 200 {"ok":true,"medico_id":12,"tipos":[
#      {"id":1,"nombre":"Consulta","primer_control":null,"opciones":[]},
#      {"id":43,"nombre":"Estudios","primer_control":null,"opciones":[{"id":44,"nombre":"Estudio A"},{"id":45,"nombre":"Estudio B"}]}]}

# El mismo pedido con el token de otro médico
# → 403 {"ok":false,"mensaje":"No tiene permiso para ver los tipos de turno de ese médico.","codigo":"sin_permiso"}

# Cargar un horario de un tipo que el médico no tiene habilitado
curl -s -X POST .../horarios ... -d '{"dia":2,"horario":"09:00","tipo_turno":27}'
# → 422 {"ok":false,"mensaje":"El tipo Consulta y evaluación (27) no está habilitado para este médico.","codigo":"tipo_no_habilitado"}

# Reservar el viernes 2027-06-04 a las 11:00 (horario de «Estudios») con la opción «Estudio A»
curl -s -X POST .../turnos ... -d '{"medico_id":12,"paciente_id":345,"fecha":"2027-06-04","horario":"11:00","tipo_turno":44}'
# → 201 {"ok":true,"turnos":[{"id":900,"horario":"11:00","fecha":"2027-06-04","tipo_turno":44,"tipo_turno_nombre":"Estudio A", ...}], "slots":[...]}

# Con un tipo que no es «Estudios» ni una de sus opciones
curl -s -X POST .../turnos ... -d '{"medico_id":12,"paciente_id":346,"fecha":"2027-06-04","horario":"11:30","tipo_turno":1}'
# → 422 {"ok":false,"mensaje":"El tipo Consulta (1) no corresponde a ese horario: es de tipo Estudios (43) y Consulta (1) no es una de sus opciones.","codigo":"tipo_invalido"}
```

#### Un solo tipo habilitado: el `1` de la app publicada

La app ya publicada manda `tipo_turno: 1` (su valor por omisión) en `POST horarios`, `POST turnos` y `POST turnos/sobreturno`, y la web grababa ese 1 en
silencio. Para que un médico con **un solo tipo habilitado distinto de 1** (p. ej. solo «Deportología», 24) no reciba un `422` por eso, la regla es:

| Tipos habilitados del médico (`activo = 1` en `medico_tipo_turnos`) | `tipo_turno: 1` explícito |
|---|---|
| 0 o 1 (aunque el único sea distinto de 1) | **Se acepta** |
| 2 o más y el `1` no es uno de ellos | `422` (`tipo_no_habilitado` en horarios, `tipo_invalido` en turnos sobre un horario de otro tipo) |
| 2 o más y el `1` es uno de ellos | Se acepta como cualquier tipo habilitado |

Qué se guarda:

- **Horarios**: el horario queda de tipo `1`, tal cual se mandó (como hacía la web).
- **Turnos y sobreturnos** sobre un horario de plantilla de un único tipo `T ≠ 1`: el turno queda guardado con **`T`**, no con `1`, y la respuesta lo
  muestra (`tipo_turno: T`). Se guarda `T` para que el listado y la ocupación, que filtran por el tipo del horario, vean el turno donde corresponde
  (con un `1` guardado, el horario de `T` se vería libre al pedir los horarios de tipo `T`). Antes de la validación de tipos se guardaba el `1` recibido.
  Si el slot tiene dos tipos distintos de 1 en la plantilla no hay un `T` único y se rechaza con `422 tipo_invalido`.
- Todo lo demás no cambia: cualquier otro tipo no habilitado (p. ej. `27`) sigue dando `422`; una opción válida de `T` se guarda como opción; un turno
  sobre un horario de tipo `1`, sobre una fecha especial o sin `tipo_turno` queda como siempre.

Ejemplo (datos inventados; el médico 12 tiene habilitado solo «Deportología» (24) y los viernes a las 11:00 son horarios de tipo 24):

```bash
# Cargar un horario con el 1 por omisión de la app
curl -s -X POST .../horarios ... -d '{"medico_id":12,"dia":5,"horario":"12:00","tipo_turno":1}'
# → 201 {"ok":true,"id":501}                                  (antes: 422 tipo_no_habilitado)

# Reservar el viernes 2027-06-04 a las 11:00 con el 1 por omisión
curl -s -X POST .../turnos ... -d '{"medico_id":12,"paciente_id":345,"fecha":"2027-06-04","horario":"11:00","tipo_turno":1}'
# → 201 {"ok":true,"turnos":[{"id":901,"horario":"11:00","fecha":"2027-06-04","tipo_turno":24,"tipo_turno_nombre":"Deportología", ...}], "slots":[...]}

# Un tipo que el médico no tiene habilitado sigue rechazado
curl -s -X POST .../turnos ... -d '{"medico_id":12,"paciente_id":346,"fecha":"2027-06-04","horario":"11:30","tipo_turno":27}'
# → 422 {"ok":false,"mensaje":"El tipo Consulta y evaluación (27) no corresponde a ese horario: es de tipo Deportología (24) y Consulta y evaluación (27) no es una de sus opciones.","codigo":"tipo_invalido"}

# Si el médico 12 pasa a tener habilitados «Deportología» (24) y «Estudios» (26), el mismo pedido con tipo_turno 1 vuelve a dar 422
curl -s -X POST .../turnos ... -d '{"medico_id":12,"paciente_id":347,"fecha":"2027-06-04","horario":"11:00","tipo_turno":1}'
# → 422 {"ok":false,"mensaje":"El tipo Consulta (1) no corresponde a ese horario: es de tipo Deportología (24) y Consulta (1) no es una de sus opciones.","codigo":"tipo_invalido"}
```

### Activar / desactivar un médico

#### `PUT medicos/{id}/activo` (solo administrador)

Da de baja (`false`) o de alta (`true`) a un médico escribiendo `medicos.activo` (`1`/`0`). `{id}` es el número de médico de turnos
(el `medico_id` de `GET usuarios`). Cuerpo:

```json
{ "activo": false }
```

**Solo los médicos tienen «activo».** `users` no tiene esa columna: para una secretaria o el administrador no existe ni se guarda
nada (`GET usuarios` informa `activo: 1` fijo para ellos). La app no debe ofrecer este botón para esos roles.

Reglas, en este orden:

1. No es administrador → `403` `sin_permiso`.
2. Médico inexistente → `404` `no_encontrado` (se busca por `id`, esté activo o dado de baja; así se puede reactivar).
3. `activo` ausente o que no es un booleano JSON de verdad → `422` `datos_invalidos`. Más estricto que la agenda: **no** valen `1`/`0`,
   `"true"`/`"false"`, `"si"`, `null`, números ni listas. (Un cuerpo no JSON, p. ej. `activo=false` como formulario, llega como texto y se rechaza.)
4. Se escribe `medicos.activo` y `updated_at` solo si el valor cambia, en una transacción con la fila bloqueada. Es idempotente:
   repetir el pedido da lo mismo y no toca la fila.

No toca agenda (`tiene_agenda`, `castigo_automatico`), historias clínicas (`salud360_medico_hc`), licencias, horarios, turnos ni tokens.
Desactivar y volver a activar deja al médico como estaba.

Respuesta `200`, con el estado final real leído de la base:

```json
{ "ok": true, "medico_id": 12, "activo": false }
```

(`activo` va como booleano JSON acá; en `GET usuarios` y `catalogos` va como `0`/`1`.)

**Efecto de `activo = 0`** (`activo = 1` en turnos significa «puede entrar y operar»):

- `GET usuarios` lo informa con `activo: 0`.
- **Desaparece de `GET catalogos`** (la lista de médicos solo trae `activo = 1`). Para saber que está dado de baja y poder reactivarlo, la app tiene que
  mirar `GET usuarios`, no `catalogos`.
- Su `auth/perfil` sigue respondiendo `200`, pero con `medico: null`. La agenda, los turnos, los horarios, los pacientes del médico, los mensajes,
  las recetas y las obras sociales responden `403 sin_permiso` (la API busca al médico propio con `activo = 1`); el administrador tampoco puede operar
  sobre él hasta reactivarlo (salvo este mismo `PUT`, `agenda` e `historias-clinicas`, que buscan por `id`).
- **No cierra sesiones.** El middleware `salud360` solo mira que el token exista y no haya vencido, y que el tipo de usuario sea 1, 2 o 3; no mira `medicos.activo`.
  Un médico dado de baja con un token vigente (dura 6 meses) puede seguir llamando a las rutas que no buscan al médico: `catalogos`, `auth/perfil`,
  `auth/password`, `auth/logout`, y `pacientes/buscar`, `pacientes/{id}` y `PUT pacientes/{id}` (no tienen control de rol). No se revocan los tokens.
  El login sí funciona (`Auth::attempt` no mira `activo`), pero el perfil sale sin ficha de médico.

Errores (formato de siempre: `ok`, `mensaje`, `codigo`):

| HTTP | `codigo` | Cuándo | Ejemplo |
|---|---|---|---|
| 401 | `sin_token` / `token` | Sin token, o token inválido o vencido (middleware) | `{"ok":false,"mensaje":"No autenticado.","codigo":"sin_token"}` |
| 403 | `sin_permiso` | No es administrador | `{"ok":false,"mensaje":"Solo el administrador puede activar o desactivar a un médico.","codigo":"sin_permiso"}` |
| 404 | `no_encontrado` | Médico inexistente | `{"ok":false,"mensaje":"Médico no encontrado.","codigo":"no_encontrado"}` |
| 422 | `datos_invalidos` | Falta `activo` | `{"ok":false,"mensaje":"Falta activo: tiene que ser verdadero o falso.","codigo":"datos_invalidos"}` |
| 422 | `datos_invalidos` | `activo` no es un booleano JSON | `{"ok":false,"mensaje":"El campo activo tiene que ser verdadero o falso (un booleano, no un número ni un texto).","codigo":"datos_invalidos"}` |

Ejemplos (datos inventados):

```bash
# Dar de baja al médico 12
curl -s -X PUT https://turnosonlinebb.com/api/salud360/medicos/12/activo \
  -H 'Accept: application/json' -H 'Content-Type: application/json' -H 'Authorization: Bearer <token admin>' \
  -d '{"activo":false}'
# → {"ok":true,"medico_id":12,"activo":false}

# Reactivarlo
curl -s -X PUT .../medicos/12/activo ... -d '{"activo":true}'
# → {"ok":true,"medico_id":12,"activo":true}

# Valor que no es booleano
curl -s -X PUT .../medicos/12/activo ... -d '{"activo":1}'
# → 422 {"ok":false,"mensaje":"El campo activo tiene que ser verdadero o falso (un booleano, no un número ni un texto).","codigo":"datos_invalidos"}
```

### Alta de usuarios (`POST usuarios`)

Solo administrador. Crea en un solo pedido (una transacción) el usuario con su contraseña y la ficha de médico o de secretaria.
Respuesta `201`: `{"ok":true,"usuario":{"id","nombre","apellido","email","tipo","rol","medico_id","secretaria_id","activo"}}`.

Cuerpo: `nombre`, `apellido`, `email`, `password` (mínimo 6), `rol` (`ADMIN`, `MEDICO` o `SECRETARIA`) y, solo para el rol médico:
`especialidad_id`, `consultorio_id`, `[telefono]`, `[sexo]`, `[historias_clinicas[]]`, `[mostrar_en_turnos]` y `[tiene_agenda]`.

**Agenda del médico recién creado** (solo rol `MEDICO`; para secretaria y administrador estos campos se ignoran y no se escribe nada de esto):

| Cuerpo | `medicos.tiene_agenda` | `castigo_automatico` («visible») |
|---|---|---|
| ninguno de los dos | `0` | `0` |
| `mostrar_en_turnos: true` (la app publicada, que no manda `tiene_agenda`) | `1` | `1` |
| `tiene_agenda: true`, `mostrar_en_turnos` falso u omitido | `1` | `0` (agenda interna) |
| `tiene_agenda: true`, `mostrar_en_turnos: true` | `1` | `1` (agenda pública) |
| `tiene_agenda: false`, `mostrar_en_turnos` falso u omitido | `0` | `0` |
| `tiene_agenda: false`, `mostrar_en_turnos: true` | `422 agenda_requerida`, no se crea nada | |

- Si `tiene_agenda` **no viene**, vale lo mismo que `mostrar_en_turnos`. Si **viene**, se guarda tal cual.
- `tiene_agenda` se acepta como `true`/`false`, `1`/`0` o sus textos; cualquier otro valor (incluido `null`) → `422 datos_invalidos`, sin crear nada.
- La columna se escribe siempre de forma explícita (su `DEFAULT 1` no se usa): un médico dado de alta sin pedir agenda no la tiene.
- Si la columna todavía no existe (falta la migración) el alta funciona como antes.

Errores (`ok`, `mensaje`, `codigo`): `403 sin_permiso`; `409 mail_repetido`; `422 datos` (nombre, mail, contraseña o rol), `422 especialidad`, `422 consultorio`;
y los de la agenda:

| HTTP | `codigo` | Ejemplo |
|---|---|---|
| 422 | `agenda_requerida` | `{"ok":false,"mensaje":"No se puede mostrar a los pacientes un médico sin agenda de turnos.","codigo":"agenda_requerida"}` |
| 422 | `datos_invalidos` | `{"ok":false,"mensaje":"El campo tiene_agenda tiene que ser verdadero o falso.","codigo":"datos_invalidos"}` |

```bash
# Médico que solo usa historia clínica: sin agenda y no visible (datos inventados)
curl -s -X POST https://turnosonlinebb.com/api/salud360/usuarios \
  -H 'Accept: application/json' -H 'Content-Type: application/json' -H 'Authorization: Bearer <token admin>' \
  -d '{"nombre":"Ana","apellido":"Prueba","email":"ana@ejemplo.test","password":"clave-1234","rol":"MEDICO","especialidad_id":1,"consultorio_id":10,"tiene_agenda":false,"mostrar_en_turnos":false,"historias_clinicas":["clinica"]}'
# → 201 {"ok":true,"usuario":{"id":73,"nombre":"Ana","apellido":"Prueba","email":"ana@ejemplo.test","tipo":2,"rol":"medico","medico_id":43,"secretaria_id":null,"activo":1}}
```

### Especialidades (administrador, spec 007)

La app crea, reactiva, activa y desactiva especialidades **en turnos** (antes las creaba solo en el dispositivo y el alta
de un médico llegaba sin especialidad). Los tres pedidos son **solo del administrador** (`403 sin_permiso` para los
demás). El catálogo común (`GET catalogos`) no cambia: sigue trayendo solo las activas.

Nombre normalizado (`EspecialidadesReglas::normalizarNombre`): sin espacios al principio ni al final, un solo espacio
entre palabras, minúsculas, sin tildes ni diéresis (la ñ queda). «Odontología» = «odontologia» = « ODONTOLOGIA ».

#### `GET especialidades`

Todas, activas e inactivas, en orden de id, con cuántos médicos activos (`medicos.activo = 1`) tiene cada una:

```json
{"ok":true,"especialidades":[{"id":1,"nombre":"Pediatría","activo":1,"medicos_activos":19},{"id":2,"nombre":"Ginecología","activo":0,"medicos_activos":0}]}
```

#### `POST especialidades` (cuerpo `{"nombre": "..."}`)

Lee, decide y escribe en una transacción con la tabla bloqueada:

| Caso | Respuesta |
|---|---|
| No hay ninguna con ese nombre normalizado | `201` `{"resultado":"creada","especialidad":{...}}`: activa, `foto` y `color` vacíos (como la pantalla web sin foto) |
| Hay una **inactiva** con ese nombre (la de menor id si hay varias) | `200` `{"resultado":"reactivada","especialidad":{...}}`: cambia solo `activo` y `updated_at`; el nombre queda como estaba |
| Hay una **activa** con ese nombre | `409 duplicado` con `especialidad` (la existente) y «Ya existe la especialidad «<nombre>» en turnos.»; no cambia nada |
| Nombre vacío, no texto o más largo que la columna | `422 datos_invalidos`, con el máximo en el mensaje |

El nombre se guarda sin los espacios de más, con sus mayúsculas y tildes. El máximo es el largo real de
`especialidads.nombre` (leído de `information_schema`; hoy `varchar(191)`; 191 si no se puede leer; nunca más de 255):
con MySQL estricto un nombre más largo terminaría en un error al guardar.

`especialidad` es siempre `{"id", "nombre", "activo", "medicos_activos"}`.

#### `PUT especialidades/{id}/activo` (cuerpo `{"activo": true|false}`)

Cambia solo `activo` (y `updated_at` si cambia; repetir el pedido no toca la fila). **No toca a los médicos** que la
tienen: siguen con esa especialidad, su agenda y sus turnos; la especialidad deja de ofrecerse en la lista pública
(`seleccionar_especialidad` ya filtra `activo = 1`). Responde con el estado que quedó, leído de la base:

```json
{"ok":true,"especialidad":{"id":20,"nombre":"Deportología","activo":0,"medicos_activos":1},"mensaje":"Especialidad «Deportología» desactivada en turnos."}
```

Errores: `422 datos_invalidos` si `activo` no es un booleano JSON (ni `1`/`0` ni `"true"`); `404
especialidad_no_encontrada` si el id no existe. Una ruta que no existe (por ejemplo un turnos viejo sin este pedido, o un
id no numérico) responde el `404` de Laravel **sin** `codigo`: la app lo distingue como «este turnos todavía no permite
cambiar especialidades desde la app».

#### Ejemplo (datos inventados)

```bash
T=https://.../api/salud360
curl -s -X POST "$T/especialidades" -H "Authorization: Bearer $TOKEN_ADMIN" -H "Content-Type: application/json" -d '{"nombre":"Prueba Especialidad"}'
# → 201 {"ok":true,"resultado":"creada","especialidad":{"id":23,"nombre":"Prueba Especialidad","activo":1,"medicos_activos":0}}
curl -s -X POST "$T/especialidades" -H "Authorization: Bearer $TOKEN_ADMIN" -H "Content-Type: application/json" -d '{"nombre":"  PRUEBA especialidad "}'
# → 409 {"ok":false,"mensaje":"Ya existe la especialidad «Prueba Especialidad» en turnos.","codigo":"duplicado","especialidad":{...}}
curl -s -X PUT "$T/especialidades/23/activo" -H "Authorization: Bearer $TOKEN_ADMIN" -H "Content-Type: application/json" -d '{"activo":false}'
# → 200 {"ok":true,"especialidad":{"id":23,...,"activo":0,...},"mensaje":"Especialidad «Prueba Especialidad» desactivada en turnos."}
curl -s -X POST "$T/especialidades" -H "Authorization: Bearer $TOKEN_ADMIN" -H "Content-Type: application/json" -d '{"nombre":"prueba especialidad"}'
# → 200 {"ok":true,"resultado":"reactivada","especialidad":{"id":23,...,"activo":1,...}}
```

Prueba contra la copia local: crear «PRUEBA SALUD360 ESPECIALIDAD», desactivarla, reactivarla y borrarla a mano, volviendo
el `AUTO_INCREMENT`; `CHECKSUM TABLE especialidads, medicos` igual antes y después.

### Consultorios (administrador, spec 007)

Igual que las especialidades: la app crea, reactiva, activa y desactiva consultorios **en turnos** (antes, solo en el
dispositivo). Solo el administrador (`403 sin_permiso` para los demás); el catálogo común (`GET catalogos`) sigue
trayendo solo los activos. El nombre se compara normalizado, con la misma regla que las especialidades.

#### `GET consultorios-admin`

Todos, activos e inactivos, en orden de id (`GET consultorios` también estaba libre; se usa `consultorios-admin` para
dejar claro que es el catálogo del administrador):

```json
{"ok":true,"consultorios":[{"id":3,"nombre":"Consultorio Centro","direccion":"Calle Inventada 123","telefono":"2914550000","activo":1,"medicos_activos":4,"secretarias_activas":2,"turnos_por_delante":0,"foto":"consultorio_sin_foto.png","config":null}]}
```

- `medicos_activos`: médicos con `activo = 1` que atienden ahí (su `medicos.consultorio` o un horario activo en ese
  consultorio), sin contar dos veces al mismo.
- `secretarias_activas`: secretarias distintas con el vínculo activo (`secretaria_consultorios.activo = 1`) y su ficha y
  su usuario existentes (`secretarias` no tiene columna `activo`).
- `turnos_por_delante`: turnos vigentes (`turno_registrados.activo` 1 o 2, lo que ocupa la agenda) con `fechaTurno` de
  **hoy en adelante, con «hoy» en hora de Argentina** (`AgendaService::hoy`; la app corre en UTC).

#### `POST consultorios` (cuerpo `{"nombre", "direccion", "telefono"}`)

| Caso | Respuesta |
|---|---|
| No hay ninguno con ese nombre normalizado | `201` `{"resultado":"creado","consultorio":{...}}`: activo, foto «consultorio_sin_foto.png» y `config` nulo (como la pantalla web) |
| Hay uno **inactivo** con ese nombre | `200` `{"resultado":"reactivado","consultorio":{...}}`: cambia solo `activo` y `updated_at`; **la dirección y el teléfono quedan los que tenía** (los del cuerpo no se usan) |
| Hay uno **activo** con ese nombre | `409 duplicado` con `consultorio` (el existente, el de menor id si hay varios) y «Ya existe el consultorio «<nombre>» en turnos.» |
| Datos inválidos | `422 datos_invalidos` con el campo en el mensaje |

Validación: los tres campos obligatorios; nombre y dirección sin espacios de más y hasta el **largo real de su columna**
(leído de `information_schema`: hoy `nombre` `varchar(150)` y `direccion` `varchar(191)`; esos valores si no se puede leer;
nunca más de 255). Teléfono: se quitan espacios, guiones y paréntesis y tiene que quedar **solo dígitos, hasta 15**
(«El teléfono tiene que tener solo números (hasta 15).»); la columna es `bigint`, así que un 0 adelante se pierde al
guardar (igual que en la pantalla web) y la respuesta trae el teléfono como quedó.

`consultorio` es siempre `{"id", "nombre", "direccion", "telefono", "activo", "medicos_activos", "secretarias_activas",
"turnos_por_delante", "foto", "config"}` (un consultorio viejo sin nombre viene con `nombre: ""`). `foto` y `config` son de la
spec 010 de Salud 360: ver «Estilo e ícono del consultorio».

#### `PUT consultorios/{id}/activo` (cuerpo `{"activo": true|false}`)

Cambia solo `activo` (y `updated_at` si cambia). **No toca** médicos, horarios, turnos ni el vínculo de las secretarias:
la secretaria vinculada deja de verlo (su perfil lista solo consultorios activos) y lo vuelve a ver al reactivarlo; sale
de la lista pública (`seleccionar_consultorio`). Responde `{consultorio, mensaje}` con el estado que quedó
(«Consultorio «<nombre>» desactivado en turnos.» / «… activado …»).

Errores: `409 con_turnos` al desactivar uno con turnos por delante, con `turnos_por_delante` y `consultorio` (««<nombre>»
tiene <n> turnos por delante: no se puede desactivar hasta que no tenga turnos pendientes.»; activar nunca se frena);
`422 datos_invalidos` si `activo` no es un booleano JSON; `404 consultorio_no_encontrado` si el id no existe. Una ruta que
no existe responde el `404` de Laravel **sin** `codigo`.

Prueba contra la copia local: crear «PRUEBA SALUD360 CONSULTORIO», vincularle una secretaria y un turno de prueba por
delante, intentar desactivar (409), sacar el turno, desactivar, reactivar por `POST` y borrarlo todo a mano, volviendo los
`AUTO_INCREMENT`; `CHECKSUM TABLE consultorios, medicos, secretaria_consultorios, turno_registrados` igual antes y después.

#### `PUT consultorios/{id}` (cuerpo `{"nombre", "direccion", "telefono"}`) — spec 010 de Salud 360, cambio del 2026-12-28

Edita nombre, dirección y teléfono de un consultorio **activo**, desde «Editar» en la pestaña «Consultorios» de la app.
Reglas puras en `ConsultoriosReglas::validarEdicion`, `decidirEdicion` y `mismosDatos` (con phpunit). Chequeos, en este
orden:

| HTTP | `codigo` | Cuándo |
|---|---|---|
| 403 | `sin_permiso` | No es administrador |
| 404 | `consultorio_no_encontrado` | El id no existe (una ruta que no existe, por ejemplo un id no numérico, da el 404 de Laravel **sin** `codigo`) |
| 409 | `consultorio_inactivo` | El consultorio está inactivo («El consultorio está inactivo: activalo para cambiar sus datos, el estilo o el ícono.») |
| 422 | `datos_invalidos` + `campo` | `nombre`, `direccion` o `telefono` no sirven (el mensaje dice por qué) |
| 409 | `duplicado` + `consultorio` | **Otro** consultorio **activo** tiene el mismo nombre normalizado (la normalización del alta); los inactivos y el propio no cuentan. `consultorio` es el existente |

- Nombre y dirección: como el alta (obligatorios, sin espacios de más, hasta el largo real de su columna).
- Teléfono **opcional**: vacío, nulo o ausente se guarda como `0` (la columna es `bigint` obligatoria); si viene, se quitan
  espacios, guiones y paréntesis y tiene que quedar solo dígitos, hasta 15. Se responde como quedó guardado (sin el 0
  inicial; `0` = sin teléfono).
- Escribe solo `nombre`, `direccion`, `telefono` y `updated_at`, con la tabla bloqueada (como el alta); **no toca** `foto`,
  `config` ni `activo`. Con los mismos datos no escribe nada (tampoco `updated_at`) y responde 200.
- Respuesta `200 {"ok":true,"consultorio":{...}}` con la fila de `consultorios-admin` (incluye `foto` y `config`).

```bash
# Datos inventados
curl -s -X PUT "$B/consultorios/16" -H 'Accept: application/json' -H "Authorization: Bearer $T" \
  -H 'Content-Type: application/json' -d '{"nombre":"  Prueba Spec010   Editado ","direccion":" Calle Editada 456 ","telefono":"0291-455 0000"}'
# → {"ok":true,"consultorio":{"id":16,"nombre":"Prueba Spec010 Editado","direccion":"Calle Editada 456","telefono":"2914550000",...,"foto":"c16_….png","config":{...}}}
curl -s -X PUT "$B/consultorios/16" ... -d '{"nombre":"Prueba Spec010 Editado","direccion":"Calle Editada 456","telefono":""}'
# → 200, "telefono":"0"
curl -s -X PUT "$B/consultorios/16" ... -d '{"nombre":"prueba spec010 OTRO inventado","direccion":"Calle Editada 456"}'
# → 409 {"ok":false,"mensaje":"Ya existe el consultorio «Prueba Spec010 Otro Inventado» en turnos.","codigo":"duplicado","consultorio":{...}}
```

Prueba contra la copia local (2026-12-29, solo sobre consultorios inventados: el 16 activado un momento y uno creado con
`POST consultorios` para el duplicado; tokens de prueba de administrador y de médico borrados al final): `CHECKSUM TABLE
consultorios`, los conteos y el `AUTO_INCREMENT` quedaron como antes.

### Estilo e ícono del consultorio (spec 010 de Salud 360)

Lo mismo que la pantalla web «Admin Consultorios» («Configurar Estilos» y «Foto»), desde el panel de la app. Dos
diferencias con la web: **guardar el estilo nunca toca el ícono** (en la web, «Actualizar» sin archivo deja el consultorio
sin ícono) y **la imagen se valida**. Reglas puras en `EstiloConsultorioReglas` e `IconoConsultorioReglas` (con phpunit);
controlador `ConsultorioEstiloController`.

| Método | Ruta | Quién | Qué hace |
|---|---|---|---|
| PUT | `consultorios/{id}/estilo` | admin | Cuerpo `{"estilo": {...las 6 claves}}` o `{"estilo": null}` (volver al estilo por defecto del sitio; repetirlo es ok). Escribe solo `config` y `updated_at` |
| POST | `consultorios/{id}/icono` | admin | Multipart, campo `icono`. La guarda como la web: 300 × 300 (sin conservar la proporción) en `images/consultorios/` de la carpeta pública, con nombre nuevo `c<id>_<segundos>_<azar>.<png\|jpg>`. Escribe solo `foto` y `updated_at`; **no borra** el archivo anterior (la web tampoco) |
| DELETE | `consultorios/{id}/icono` | admin | `foto = "consultorio_sin_foto.png"`. Idempotente |
| GET | `consultorios/{id}/icono` | cualquier usuario de la app | Los bytes, con su `Content-Type` real (`finfo`) y `Cache-Control: private, max-age=86400`. El consultorio puede estar inactivo. Busca el archivo como `medicos/{id}/foto`: carpeta pública, `DOCUMENT_ROOT`, `../public_html` y, por último, su URL |

Las tres que cambian algo responden `200 {"ok":true,"consultorio":{...}}` con la fila de `consultorios-admin` (incluye
`foto` y `config`).

**El estilo.** Las seis claves que ya guarda la web en `consultorios.config`:

| Clave | Formato |
|---|---|
| `color_primario`, `color_secundario`, `color_terciario`, `titulo_color`, `subtitulo_color` | Seis dígitos hexadecimales, con o sin `#`, sin distinguir mayúsculas; se guarda `#` + minúsculas. Tres dígitos o nombres son inválidos |
| `titulo_tipo_letra` | Exactamente uno de los valores CSS del `<select>` de la web: `Arial, sans-serif`, `Helvetica, sans-serif`, `'Times New Roman', serif`, `Georgia, serif`, `Verdana, sans-serif`, `'Trebuchet MS', sans-serif`, `'Segoe UI', sans-serif` |

Faltan las seis → `422 datos_invalidos` con `campo` (la clave, o `estilo` si falta o no es un objeto). Las claves de más
se ignoran.

**`config` en `catalogos` y `consultorios-admin`.** Viene **siempre**: `null` = sin estilo propio; un objeto = lo que haya
guardado, tal cual (puede estar a medias si lo guardó la web; `{}` si el JSON de la columna está roto o la web guardó
`[]`). Sin la clave, la app entiende «turnos viejo» y conserva lo que tenía. `foto` es el nombre del archivo y hace de
versión del ícono (cambia con cada subida); `consultorio_sin_foto.png` = sin ícono.

**La imagen** se reconoce por el contenido (firma), no por el nombre ni el `Content-Type`. Errores `422`, en este orden:

| `codigo` | Cuándo | `mensaje` |
|---|---|---|
| `imagen_grande` | Más de 2 097 152 bytes (también el error de tamaño de PHP o un cuerpo que pasó `post_max_size`) | La imagen supera los 2 MB. |
| `imagen_tipo` | No es PNG ni JPEG (HEIC, WebP, GIF…) | Solo PNG o JPEG. Si es HEIC, WebP o GIF, exportala como JPEG. |
| `imagen_danada` | Archivo vacío, subida incompleta, sin `icono`, `getimagesize` sin medidas o Intervention no la abre | La imagen está dañada o no se puede abrir. |
| `imagen_dimensiones` | Más de 4096 px de lado | La imagen mide más de 4096 píxeles de lado. |

Un `413` del servidor web no llega a Laravel: la app lo trata como `imagen_grande`.

**Errores comunes:** `403 sin_permiso` (no es admin; no aplica a `GET icono`), `404 consultorio_no_encontrado`,
`409 consultorio_inactivo` (guardar, subir y quitar: «El consultorio está inactivo: activalo para cambiar el estilo o el
ícono.»). `GET icono` además: `404 sin_icono` (sin ícono propio) y `404 icono_no_encontrado` (falta el archivo). Un
turnos sin estas rutas responde el `404` de Laravel **sin** `codigo`: así lo distingue la app.

```bash
# Datos inventados
curl -s -X PUT "$B/consultorios/16/estilo" -H 'Accept: application/json' -H "Authorization: Bearer $T" \
  -H 'Content-Type: application/json' \
  -d '{"estilo":{"color_primario":"1A5276","color_secundario":"#2e86c1","color_terciario":"#85c1e9","titulo_color":"#ffffff","subtitulo_color":"#d4e6f1","titulo_tipo_letra":"Georgia, serif"}}'
# → {"ok":true,"consultorio":{"id":16,...,"foto":"consultorio_sin_foto.png","config":{"color_primario":"#1a5276",...}}}
curl -s -X POST "$B/consultorios/16/icono" -H 'Accept: application/json' -H "Authorization: Bearer $T" -F 'icono=@logo.png'
# → {"ok":true,"consultorio":{"id":16,...,"foto":"c16_1798034647_c2b5886f.png",...}}
curl -s -X POST "$B/consultorios/16/icono" -H 'Accept: application/json' -H "Authorization: Bearer $T" -F 'icono=@logo.gif'
# → 422 {"ok":false,"mensaje":"Solo PNG o JPEG. Si es HEIC, WebP o GIF, exportala como JPEG.","codigo":"imagen_tipo"}
```

Prueba contra la copia local (2026-12-23, solo sobre un consultorio inventado creado con `POST consultorios` y después
desactivado; tokens de prueba creados con `TokenService::crear` y borrados al final): `CHECKSUM TABLE consultorios` de
la tabla sin la fila de prueba igual al de antes. Limpieza de la fila de prueba (cuando ya no haga falta):
`DELETE FROM consultorios WHERE id = <id> AND nombre = 'Prueba Spec010 Inventado'`, volver el `AUTO_INCREMENT` y borrar
sus archivos `public/images/consultorios/c<id>_*`.

#### Login web con los colores del consultorio (sin sesión)

| Método | Ruta | Respuesta |
|---|---|---|
| GET | `publico/consultorios/{id}` | `200 {"ok":true,"consultorio":{"id","nombre","estilo","icono_version"}}`. `estilo` es `config` (como en `catalogos`: `null`, objeto o `{}`); `icono_version` es el nombre del archivo o `null`. Nada de dirección, teléfono ni médicos |
| GET | `publico/consultorios/{id}/icono` | `200` bytes con su tipo real y `Cache-Control: public, max-age=86400` (la app agrega `?v=<versión>`, que se ignora). `404 sin_icono` si no tiene ícono propio; `404 icono_no_encontrado` si falta el archivo |

- **Solo consultorios publicados** (`ConsultorioPublicadoReglas`): activos y que no estén en `publico.ocultar_en_web`
  (`PUBLICO_OCULTAR_EN_WEB`), o que estén en `publico.consultorios` (`PUBLICO_CONSULTORIOS`). Es el mismo criterio que la web
  pública y la API pública; no hay campos nuevos.
- Inexistente, inactivo y no publicado: las dos rutas responden **exactamente el mismo cuerpo**,
  `404 {"ok":false,"codigo":"consultorio_no_disponible","mensaje":"El consultorio no está disponible."}`. Una ruta que no
  existe (turnos viejo, id no numérico) da el `404` de Laravel **sin** `codigo`.
- Sin token (si viene uno, se ignora), solo `GET`. Están **fuera** del grupo `salud360` y dentro del prefijo
  `api/salud360`, así que `Salud360Cors` responde `Access-Control-Allow-Origin: *` sin `Allow-Credentials` a cualquier origen.
- Límite: `throttle.publico:60,1,login_consultorio`, **un contador por IP para las dos rutas**. Al pasarse:
  `429 {"ok":false,"mensaje":"Hiciste demasiados intentos seguidos. Esperá unos minutos y volvé a probar.","codigo":"limite"}`,
  con `Retry-After` y los `X-RateLimit-*`. Ojo: el grupo `api` ya trae `throttle:60,1` por IP, compartido con toda la API;
  corre antes y tiene el mismo tope, así que en la práctica corta ese. Por eso `App\Exceptions\Handler` arma este cuerpo
  para un `ThrottleRequestsException` **solo** en `api/salud360/publico/*` (`ConsultorioPublicadoReglas::esRutaDelLogin` y
  `cuerpoDeLimite`). El resto de la aplicación (también la API pública `api/publico/...`) sigue con el 429 genérico de
  Laravel.

```bash
# Datos inventados
curl -s "$B/publico/consultorios/16" -H 'Origin: http://localhost:8080'
# → {"ok":true,"consultorio":{"id":16,"nombre":"Prueba Spec010 Inventado","estilo":{"color_primario":"#7b1fa2",...},"icono_version":"c16_1798034689_dc6a15d2.png"}}
curl -s "$B/publico/consultorios/999999"
# → 404 {"ok":false,"codigo":"consultorio_no_disponible","mensaje":"El consultorio no está disponible."}
```

### Foto del médico (spec 013 de Salud 360)

La misma foto que muestra la web de turnos (`medicos.foto`, archivos en `public/images/medicos/`). Pedirla sigue siendo el
`GET medicos/{id}/foto` público de siempre (sin token); subirla y quitarla son pedidos con sesión, **solo del
administrador** (`403 sin_permiso`), para cualquier médico existente, activo o no (`404 medico_no_encontrado`). Reglas en
`App\Services\Salud360\FotoMedicoReglas`; controlador `MedicoFotoController`.

| Método | Ruta | Qué hace | Respuestas |
|---|---|---|---|
| POST | `medicos/{id}/foto` | Multipart, campo `foto`. Valida como el ícono del consultorio y guarda el cuadrado del centro en 300 × 300 (`fit`, sin deformar) con un nombre nuevo `m<id>_<segundos>_<azar>.<png\|jpg>`. Escribe solo `foto` y `updated_at`. **No borra** el archivo anterior | `200 {"ok":true,"medico":{"id":44,"foto":"m44_1798652588_b545f005.png"}}` · 403 `sin_permiso` · 404 `medico_no_encontrado` · 422 `imagen_*` |
| DELETE | `medicos/{id}/foto` | `foto = "medico_sin_foto.png"`. No borra archivos. Repetirlo es ok | `200 {"ok":true,"medico":{"id":44,"foto":"medico_sin_foto.png"}}` · 403 · 404 `medico_no_encontrado` |

- **Validación** (la de `IconoConsultorioReglas`, mismos códigos y textos): solo PNG o JPEG reconocidos por el contenido
  (`imagen_tipo`), hasta 2 MB (`imagen_grande`; también si PHP descartó el cuerpo), hasta 4096 px de lado
  (`imagen_dimensiones`), y `imagen_danada` si no se puede abrir o si el pedido no trae el archivo.
- **Diferencias con la pantalla web** (`actualizar_foto`): la web deforma a 300 × 300 (`resize`), no valida y usa el nombre
  original del archivo; quitar en la web es mandar el formulario sin archivo.
- **Versión:** el nombre del archivo cambia con cada subida. La API pública (`GET /api/publico/consultorios/{id}`) informa
  `foto_url` con esa versión en `?v=` (ver más abajo); `GET medicos/{id}/foto` ignora la query string.
- `GET medicos/{id}/foto?v=<versión>`: se acepta y se descarta `v` (los mismos bytes con o sin `v`).
- Un turnos sin estos pedidos responde 404 sin `codigo` (ruta inexistente).

### Recetas

| Método | Ruta | Notas |
|---|---|---|
| GET | `recetas?medico_id` | Recetas del consultorio. `[estado]`, `[solo_pendientes=1]` (excluye estado 5), `[actualizado_desde]` |
| GET | `recetas/{id}` | Incluye `fotos[]` |
| POST | `recetas/{id}/estado` | `estado_id`, `[comentario]`, `[motivo_rechazo]` (estado 4) |

## Ejemplo

```bash
curl -s -X POST https://turnosonlinebb.com/api/salud360/auth/login \
  -H 'Accept: application/json' -d 'email=medico@mail.com&password=secreto'

curl -s 'https://turnosonlinebb.com/api/salud360/agenda/dia?fecha=2026-09-08' \
  -H 'Accept: application/json' -H 'Authorization: Bearer <token>'

curl -s -X POST https://turnosonlinebb.com/api/salud360/turnos \
  -H 'Accept: application/json' -H 'Authorization: Bearer <token>' \
  -d 'paciente_id=45&fecha=2026-09-08&horario=09:20'
```

## Requisitos en el servidor

- No hace falta Passport. La tabla `salud360_tokens` se crea sola en el primer login (o con `php artisan migrate`).
- Mandar siempre `Accept: application/json` para que los errores de validación vuelvan en JSON.
- Tras desplegar: `php artisan route:clear && php artisan config:clear` (y `composer dump-autoload` si el hosting cachea el autoload).

## Alcance y pendientes

- Videollamadas (`tipo_turno = 4`, tablas `*_videollamadas`) no se gestionan desde Salud 360; el cálculo de
  disponibilidad las contempla solo para mantener el comportamiento de `createJson`.
- Cobro de reservas por MercadoPago: la API respeta los horarios con pago pendiente pero no inicia ni reembolsa pagos.
- Google Calendar del paciente: al cancelar desde la API no se borra el evento del calendario (igual que al cancelar
  desde la agenda semanal de la web).
