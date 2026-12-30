# API pública

API JSON **sin autenticación** que consume el sitio estático de un consultorio (hoy **espaciomoreno.com**, React)
para que los pacientes vean las profesionales del consultorio, sus días y horarios libres y **reserven el turno sin
salir del sitio**. Salud 360 no cambia: es otro prefijo, otro CORS y otros límites.

- Prefijo: `/api/publico/`
- Formato: JSON. Fechas `AAAA-MM-DD`, horarios `HH:MM`.
- Solo se publican los consultorios de `PUBLICO_CONSULTORIOS`. Cualquier otro consultorio o médico da `404`.
- Todas las respuestas traen `ok: true|false`. Todo error trae `codigo` y un `mensaje` **en español listo para
  mostrarle al paciente**.
- Nunca devuelve datos personales: ni la ficha del paciente ni el mail/teléfono del médico.

## Código

| Archivo | Qué hace |
|---|---|
| `config/publico.php` | Configuración (variables `PUBLICO_*` del `.env`, límites). |
| `app/Http/Middleware/PublicoCors.php` | CORS de `api/publico*` (global, junto a `Salud360Cors`). Solo responde a los orígenes permitidos. |
| `app/Http/Middleware/PublicoThrottle.php` | Límite por IP con contador propio (alias `throttle.publico`). |
| `app/Http/Controllers/Api/Publico/PublicoController.php` | Base: respuestas `ok()` / `error()`. |
| `app/Http/Controllers/Api/Publico/CatalogoController.php` | `consultorios/{id}`, `obras-sociales`. |
| `app/Http/Controllers/Api/Publico/AgendaController.php` | `medicos/{id}/fechas`, `medicos/{id}/horarios`. |
| `app/Http/Controllers/Api/Publico/ReservaController.php` | `pacientes/consultar`, `turnos`. |
| `app/Services/Publico/ReservaPublicaService.php` | Médicos visibles, disponibilidad y la reserva. |
| `app/Services/Publico/ReservaPublicaReglas.php` | Reglas sin base de datos (se prueban con phpunit). |
| `tests/Unit/PublicoReservaReglasTest.php` | Pruebas de esas reglas. |
| `routes/api.php` | Grupo `publico`. |

**No se duplica lógica de la web.** La disponibilidad sale de `AgendaService::slots` / `slotsDobles` más
`TurnoController::controlarCantidadPrimerControl` y `aplicarMostrarDosPaciente` (lo mismo que
`TurnoController::getHorariosMedico`), y las fechas de `TurnoController::checkTurnoLibreTipoTurno` (lo mismo que
`/get_fechas_disponibles`). La reserva llama a `TurnoController::registrarTurno` / `registrarTurnoPrimerControl` y a
`PacienteController::crearPaciente` / `registrarPacientePendiente` con un `Request` armado, igual que
`TurnoPagoController`. Por eso el turno queda igual que uno sacado en la web: `otorgado_por = 'Paciente'`,
`msj_enviado = 0` (lo levanta el bot de WhatsApp), vínculo médico–paciente y secretaria–paciente.

Único cambio en código existente: `TurnoController::aplicarMostrarDosPaciente` y `turnoFilaEsReservablePaciente`
pasaron de `protected` a `public` (sin cambio de comportamiento), y un comentario en `registrarTurno` avisa que esta
API depende de sus códigos `turnoRegistrado`.

## Configuración (`.env`)

| Variable | Por defecto | Qué es |
|---|---|---|
| `PUBLICO_CORS_ORIGINS` | `https://espaciomoreno.com,https://www.espaciomoreno.com,http://localhost:5173` | Orígenes que pueden llamar a la API desde el navegador. |
| `PUBLICO_CONSULTORIOS` | vacío | Ids de consultorios publicados, separados por coma. Vacío = ninguno. |
| `PUBLICO_PERMITIR_PAGO_MP` | `true` | Si el turno requiere pago de reserva (módulo 12), devolver el link de Mercado Pago. En `false` se rechaza con `pago_no_configurado`. |
| `PUBLICO_ENVIAR_MAIL` | `true` | Mandar el mail de confirmación (el mismo de la web). |

En `config/publico.php`: `max_dias_fechas` (62) y los límites por IP.

Después de cambiar el `.env` en el servidor: `php artisan config:clear && php artisan route:clear`.

## CORS

`PublicoCors` (middleware global, solo para `api/publico*`):

- Devuelve `Access-Control-Allow-Origin: <origin>` **solo** si el `Origin` del pedido está en
  `PUBLICO_CORS_ORIGINS` (comparación exacta de esquema, host y puerto). Con otro origen no manda ese encabezado y
  el navegador bloquea la respuesta.
- Siempre manda `Vary: Origin`.
- Métodos `GET, POST, OPTIONS`; encabezados `Content-Type, Accept`. Sin cookies.
- `OPTIONS` (preflight) responde `204`.

Los encabezados de `/api/salud360/*` no cambian (`Salud360Cors`, origen `*`).

## Límites por IP

| Endpoints | Límite |
|---|---|
| Lectura (`consultorios`, `obras-sociales`, `fechas`, `horarios`) | 60 por minuto |
| `pacientes/consultar` | 10 por minuto |
| `turnos` | 5 por minuto y 20 por hora |

Cada uno con su propio contador (`PublicoThrottle`, clave `sha1('publico|<contador>|<ip>')`): el `throttle` de
Laravel 5.8 arma la clave con `dominio|ip` y compartiría el contador con el `throttle:60,1` del grupo `api`, que
igual sigue aplicando (60 por minuto para todo `/api`). Al pasarse: `429`
`{"ok":false,"codigo":"limite","mensaje":"Hiciste demasiados intentos seguidos. ..."}`.

## Qué médicos se publican

`medicos.consultorio` = el consultorio pedido, que tiene que estar en `PUBLICO_CONSULTORIOS` y con
`consultorios.activo = 1`, y además: `medicos.activo = 1`, `castigo_automatico = 1` («Mostrar Médico»),
`tiene_agenda = 1` (si la columna existe) y especialidad distinta de cardiología (`2`, su flujo de tipos de turno
queda fuera de esta versión). El turno siempre se registra en el consultorio del médico.

## Endpoints

### `GET consultorios/{id}`

```json
{
  "ok": true,
  "consultorio": {"id": 16, "nombre": "Espacio Moreno", "direccion": "Moreno 291, Bahía Blanca", "telefono": "2914000000"},
  "profesionales": [
    {
      "id": 44, "nombre": "Ana", "apellido": "Pérez",
      "especialidad": {"id": 1, "nombre": "Pediatría"},
      "foto_url": "https://turnosonlinebb.com/api/salud360/medicos/44/foto?v=anabela.png1723603507.png",
      "tipos_turno": [{"id": 1, "nombre": "Consulta"}],
      "primer_control_doble": false,
      "ventana_dias": 180,
      "puede_requerir_pago": false
    }
  ]
}
```

- `nombre` del consultorio: si está vacío se usa la dirección. `telefono` siempre es texto.
- `foto_url`: `null` si el médico no tiene foto (misma regla que `GET /api/salud360/medicos/{id}/foto`). Desde la spec 013 de
  Salud 360 lleva la versión de la foto en `?v=` (el nombre del archivo, codificado): cambia cuando se sube otra foto, así
  quien la guarda sabe cuándo volver a pedirla. El pedido ignora `v`: la dirección sin `?v=` sigue andando igual.
- `tipos_turno`: `TipoTurnoService::habilitadosConNombre` sin videollamada; si no tiene ninguno, `[{1, "Consulta"}]`.
  Si hay más de uno, el sitio le pide al paciente que elija.
- `primer_control_doble`: módulo 3. Con `primer_control=1` los horarios vienen de a pares.
- `ventana_dias`: días hacia adelante en los que se puede sacar turno (módulo 9, por defecto 180).
- `puede_requerir_pago`: el médico cobra reserva por Mercado Pago (módulo 12) para alguna obra social. Que se cobre
  o no a un paciente puntual depende de su obra social.
- Consultorio no publicado o inactivo: `404 consultorio`.

### `GET obras-sociales?medico_id=`

```json
{"ok": true, "obras_sociales": [{"nombre": "OSDE"}, {"nombre": "IOMA"}], "particular": "PARTICULAR", "afiliado_obligatorio": false}
```

Obras sociales activas del médico (`obra_social_medicos`), sin PARTICULAR (va aparte). Si el médico no tiene ninguna
cargada, todas las activas (la lista del formulario web). `afiliado_obligatorio` = módulo 8: el número de afiliado es
obligatorio cuando la obra social no es PARTICULAR.

### `GET medicos/{id}/fechas?tipo_turno=1&primer_control=0&desde=AAAA-MM-DD&dias=31`

```json
{"ok": true, "fechas": ["2026-12-15", "2026-12-17"], "hasta": "2027-01-11", "ventana_hasta": "2027-06-10"}
```

Fechas con al menos un horario libre. `desde` no puede ser antes de hoy (por defecto hoy), `dias` es como máximo
62 (por defecto 31) y el rango no pasa de `ventana_hasta`. Sin feriados. Para hoy no cuenta los horarios que ya
pasaron. Cache de 60 segundos. `tipo_turno` inválido: `422 tipo_invalido`.

### `GET medicos/{id}/horarios?fecha=AAAA-MM-DD&tipo_turno=1&primer_control=0`

```json
{"ok": true, "fecha": "2026-12-15", "es_feriado": false, "horarios": [{"horario": "15:00", "horario2": null}]}
```

Igual que la grilla de la web (`/get_horarios_medico`) pero sin paciente: libres del tipo de turno, con «mostrar de a
dos» (módulo 11) y, con `primer_control=1` y módulo 3, pares `{horario, horario2}` si queda cupo de primeros
controles. Si la fecha es hoy no trae los horarios que ya pasaron. Feriado o fuera de la ventana: `horarios: []`.
Fecha con otro formato: `422 datos`.

### `POST pacientes/consultar`

Cuerpo: `{"dni": "30123456", "medico_id": 44, "website": ""}`

```json
{"ok": true, "existe": true, "puede_reservar": true, "requiere_terminos": false, "motivo": null}
```

- `existe: false` → el sitio pide los datos de paciente nuevo (`puede_reservar: false`, `motivo: null`).
- `motivo`: `registro_pendiente` (alta pendiente de activación, módulo 1) o `contactar_consultorio` (paciente
  inactivo o bloqueado con ese médico).
- `requiere_terminos`: el paciente todavía no aceptó los términos; hay que mandar `terminos: true` al reservar.
- **No devuelve ningún dato del paciente.** `website` lleno (bot): respuesta neutra de paciente inexistente.

### `POST turnos`

Cuerpo (JSON):

```json
{
  "consultorio_id": 16, "medico_id": 44,
  "fecha": "2026-12-15", "horario": "15:00", "horario2": null,
  "tipo_turno": 1, "primer_control": 0,
  "terminos": true, "confirmar_reemplazo": false,
  "paciente": {
    "modo": "existente",
    "dni": "30123456",
    "nombre": "", "apellido": "", "fecha_nacimiento": "AAAA-MM-DD", "telefono": "", "localidad": "",
    "domicilio": "", "mail": "", "obra_social": "PARTICULAR", "numero_afiliado": "", "plan": ""
  },
  "website": ""
}
```

Con `modo: "existente"` solo se usa `dni`. Con `modo: "nuevo"` son obligatorios: `dni` (7 u 8 números), `nombre`,
`apellido`, `fecha_nacimiento` (anterior a hoy), `telefono` (8 a 15 números), `localidad`, `domicilio`, `mail`,
`obra_social` (de `obras-sociales` o `PARTICULAR`; vacío = PARTICULAR), `numero_afiliado` si el médico tiene el
módulo 8 y la obra social no es PARTICULAR, y `terminos: true`. En primer control doble (`primer_control: 1` y
`primer_control_doble`) hace falta `horario2`, el par que devolvió `horarios`.

Respuestas:

| HTTP | Cuerpo | Cuándo |
|---|---|---|
| 201 | `{"ok":true,"estado":"confirmado","turno":{"id","fecha","horario","horario2","profesional","consultorio":{"nombre","direccion","telefono"}},"calendario":{"google_url","ics_url"},"mail_enviado":bool}` | Turno registrado. `google_url`: alta en Google Calendar; `ics_url`: `/calendar/turno/{id}` (la misma de la web). |
| 200 | `{"ok":true,"estado":"requiere_pago","pago":{"url","importe","vence_en_min":15}}` | El turno requiere pago de reserva (módulo 12): redirigir a `pago.url` (Mercado Pago). El horario queda reservado 15 minutos y el webhook que ya existe registra el turno cuando se acredita el pago. |
| 202 | `{"ok":true,"estado":"registro_pendiente"}` | Paciente nuevo y el médico tiene «activar pacientes» (módulo 1): queda pendiente de que el consultorio lo active; no se registra turno (igual que la web). |
| 202 | `{"ok":true,"estado":"recibido"}` | `website` lleno (bot). No se guarda nada. |
| 409 | `{"ok":false,"codigo","mensaje"[, "cantidad"]}` | Ver códigos abajo. |
| 422 | `{"ok":false,"codigo":"datos","mensaje","errores":{"campo":["..."]}}` | Datos inválidos (`paciente.dni`, `paciente.mail`, `terminos`, `fecha`, `horario`, ...). |
| 422 | `codigo` `tipo_invalido` / `horario_no_disponible` | Tipo de turno no habilitado (o videollamada) / día u horario que no está en la lista de libres (feriado, fuera de la ventana, ya pasó, fuera de «mostrar de a dos»). |
| 404 | `codigo` `medico` / `consultorio` | Médico no visible / consultorio no publicado o distinto del del médico. |
| 429 | `codigo` `limite` | Límite por IP. |
| 500 | `codigo` `error` | Error inesperado (queda en el log). |

Códigos 409:

| `codigo` | Qué pasó |
|---|---|
| `ocupado` | El horario ya tiene turno (lo tomó otro paciente). El sitio debería volver a pedir `horarios`. |
| `mismo_dia` | El paciente ya tiene turno con ese médico ese día. |
| `un_turno_por_mes` | Módulo 4: ya tiene un turno con ese médico en ese mes. |
| `turno_vigente` | Ya tiene un turno vigente (regla de `registrarTurno` para el consultorio 6). |
| `reemplaza_turnos_previos` | Módulo 14: tiene `cantidad` turnos vigentes con el médico que se van a cancelar. Mostrar el aviso y reenviar con `confirmar_reemplazo: true`. |
| `cupo_primer_control` | No queda cupo de primeros controles ese día. |
| `pago_no_configurado` | Requiere pago y no se puede cobrar desde acá (Mercado Pago sin vincular o `PUBLICO_PERMITIR_PAGO_MP=false`). |
| `paciente_no_habilitado` | Paciente inactivo o bloqueado con ese médico. |
| `registro_pendiente` | El paciente existe pero su alta está pendiente de activación. |
| `paciente_no_existe` | `modo: "existente"` con un DNI que no está. |

### Reglas de la reserva

1. **Médico y consultorio:** el médico tiene que ser visible y `consultorio_id` tiene que ser su consultorio.
2. **Fecha y tipo:** la fecha entre hoy y hoy + `ventana_dias`, no feriado; el tipo entre los habilitados del médico
   para ese caso de primer control (`TipoTurnoService::habilitados`) o `1` si no tiene; nunca videollamada.
3. **Horario:** se vuelve a calcular la lista de libres del día (la misma de `horarios`) y el horario (y el par, en
   primer control doble) tiene que estar ahí.
4. **Paciente, siempre por DNI** (nunca por id):
   - Existente (aunque haya venido como `nuevo`): **no se modifica ningún dato suyo**. Lo único que se escribe es
     `terminos_condiciones = 1` si no los había aceptado y vino `terminos: true`. Se rechaza si está pendiente,
     inactivo o bloqueado con el médico.
   - Nuevo con módulo 1: `PacienteController::registrarPacientePendiente` → `202 registro_pendiente`.
   - Nuevo sin módulo 1: `PacienteController::crearPaciente` (con los nombres de campo del formulario web) y se
     sigue con la reserva. Con módulo 8 la web pregunta «¿Es afiliado obligatorio?»; acá no, y queda
     `afiliado_obligatorio = 2` (sin responder).
5. **Reglas que la web solo controla en el navegador** (acá en el servidor, para pacientes existentes): módulo 4
   (un turno por mes), módulo 14 (pide `confirmar_reemplazo` y después cancela los turnos anteriores con
   `cancelarTurnosPreviosPorNuevo`) y módulo 8 (número de afiliado del paciente nuevo).
6. **Pago:** si el médico requiere pago pero Mercado Pago no está vinculado (`medicoPaymentBlockedReason`) se
   rechaza antes de registrar. Si `registrarTurno` devuelve `6`, se crea la intención de pago como
   `TurnoPagoController::iniciarPago` y se devuelve el link.
7. **Turnos simultáneos:** `GET_LOCK('turno:<medico>:<fecha>:<horario>', 5)` de MySQL (y otro para `horario2`)
   alrededor de la reserva, `RELEASE_LOCK` en `finally`. Protege entre pedidos de esta API; contra la web sigue
   valiendo el control de `registrarTurno`.
8. **Resultado de `registrarTurno`:** `1` confirmado (mail de confirmación si `PUBLICO_ENVIAR_MAIL` y el paciente
   tiene mail; un error del mail no anula el turno), `0` ocupado, `2` mismo_dia, `5` turno_vigente, `6` pago.
9. **Anti-spam:** campo oculto `website` y los límites por IP.

## Pruebas

```bash
vendor/bin/phpunit tests/Unit          # reglas sin base (PublicoReservaReglasTest)
php artisan route:list --path=api/publico
```

De punta a punta, contra la copia local (MAMP) con un consultorio cualquiera en `PUBLICO_CONSULTORIOS` y
`php artisan serve` (reiniciarlo después de cambiar el `.env`):

```bash
B=http://127.0.0.1:8000/api/publico
curl -s "$B/consultorios/2"
curl -s "$B/obras-sociales?medico_id=3"
curl -s "$B/medicos/3/fechas?dias=20"
curl -s "$B/medicos/3/horarios?fecha=2026-12-15"
curl -s -H 'Content-Type: application/json' -X POST "$B/pacientes/consultar" -d '{"dni":"30123456","medico_id":3}'
curl -s -H 'Content-Type: application/json' -X POST "$B/turnos" -d '{"consultorio_id":2,"medico_id":3,"fecha":"2026-12-15","horario":"15:00","terminos":true,"paciente":{"modo":"existente","dni":"30123456"}}'
curl -s -i -H 'Origin: http://localhost:5173' "$B/consultorios/2" | grep -i access-control
```

Comparar `fechas` y `horarios` con lo que muestra la web (`/get_fechas_disponibles`, `/get_horarios_medico`) para el
mismo médico y día.

## Deploy

1. Subir los archivos listados en `ARCHIVOS_PARA_PRODUCCION.txt` (sección «API pública»).
2. Cargar las variables `PUBLICO_*` en el `.env` de producción (`PUBLICO_CONSULTORIOS` = id de Espacio Moreno).
3. `php artisan config:clear && php artisan route:clear`.
