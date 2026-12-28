# Reservas del local

Sistema de reservas del local para gestionar espacios y horarios, con calendario interactivo, validación de disponibilidad, campos configurables, notificaciones por email y gestión desde el panel de administración.

## Características

- **Espacios reservables**: espacios con horario de apertura y modo de programación propios
- **Calendario interactivo**: vista de calendario con las franjas disponibles y las reservas existentes
- **Modos de programación**: franjas horarias (`time_slots`) o bloques predefinidos (`time_blocks`)
- **Modo de aprobación**: confirmación automática o aprobación manual en el panel
- **Campos configurables**: campos predefinidos y personalizados con visibilidad configurable
- **Reglas de reserva en el servidor**: límite de reservas activas, antelación mínima y máximo de días futuros se comprueban al reservar, para cualquier cuenta (también administradores); la franja debe estar hecha de los turnos del horario del espacio (o ser un bloque entero)
- **Mis reservas**: cada usuario ve sus reservas en `/reservas/mis-reservas` y en la pestaña **Reservas** de Ajustes de la cuenta, y las cancela si tiene el permiso `bookings.cancel_own`
- **Cierre a la hora de inicio**: desde la web no se puede reservar un día pasado ni una franja que ya ha empezado, ni cancelar una reserva empezada. El panel no tiene ese límite
- **Completado automático**: las reservas confirmadas pasan a completadas cuando ha pasado su hora de fin más un margen configurable
- **Peticiones en las propuestas de evento**: quien propone un evento desde la web puede pedir un espacio («¿Necesitas reservar un espacio?», con el espacio y una nota opcional). Al aprobar la propuesta se reserva a nombre de quien la propuso, enlazada al evento y **Confirmada** aunque el modo de aprobación pida aprobar las reservas, con el día y las horas del evento en la zona del local. Valen el horario del espacio, los solapes y su estado, no las reglas de la configuración. Solo para eventos de un día; si el espacio está ocupado, la franja no encaja o el evento dura más, la aprobación no sigue y el panel dice por qué
- **Integración con módulos**: asociación de la reserva con una mesa de rol, una campaña o un torneo (configurable en el panel), siempre por los contratos del core y sin depender de ningún otro módulo. En la web, quien reserva solo puede elegir las mesas y campañas que organiza (las que creó o dirige, según el contrato de registros enlazables, `organizedBy()`), y se vuelve a comprobar en el servidor al guardar; se guarda su id. En el panel cada una tiene su propio selector, con las que el equipo puede ver (`search()` / `find()`), también comprobado al guardar: una ya guardada que el equipo deja de ver se conserva, pero no se puede volver a elegir. Necesita GuildForge core `^3.92.0` y la versión de game-tables que registra sus registros enlazables (game-tables#333): se decide por el tipo de registro, así que con una anterior el campo no sale y una asociación obligatoria no bloquea las reservas
- **Notificaciones por email**: creación, confirmación, cancelación, rechazo, cambio de espacio, fecha u horario desde el panel y recordatorio antes del inicio. Los mismos avisos salen en la campana de la web (centro de avisos del core): a quien reservó, con enlace a «Mis reservas», y a quien gestiona, un solo aviso agrupado de reservas nuevas mientras no se lea, con enlace a la reserva en el panel; se comprueba al entregarlos, y desaparecen si se borra la reserva. Los correos a quien reservó se pueden adaptar desde **Contenido de los correos** del core (claves `venue-bookings.booking_received`, `booking_confirmed`, `booking_moved` y `booking_reminder`, con botón principal y botones extra; `booking_rejected` y `booking_cancelled`, solo texto): asunto, texto general y despedida; el saludo y las líneas con datos no cambian
- **Datos personales**: las reservas de una persona se exportan y se borran con el contrato del core (ver [Datos personales](#datos-personales))
- **Fuente de actividad**: cada reserva completada se ofrece, con quien reservó, al contrato de actividad del core (lo lee el módulo de logros), solo para contar (ver [Actividad para los logros](#actividad-para-los-logros))
- **Totales para informes**: cuántas reservas se completaron en un periodo y en cuántos días distintos, solo como cifras, con el contrato de totales del core (ver [Totales para informes](#totales-para-informes))
- **Panel de administración**: espacios, reservas, configuración y dos widgets para el escritorio
- **Ayuda**: guías del sitio y del panel en la base de conocimiento, con el botón «?» en sus páginas
- **Zonas horarias**: los instantes (confirmación, cancelación, recordatorio) se guardan en la zona de almacenamiento del sitio (UTC cuando el sitio lo usa) y se muestran en su zona de visualización (por defecto Europe/Madrid). El día, la hora de inicio y la de fin de cada reserva son la hora del local y no se convierten; la zona del local es el ajuste *Zona horaria* o, si está vacío, la de visualización del sitio

## Requisitos

- GuildForge core `^3.131.0` (totales de un periodo para informes; antes, textos de los módulos en la política de privacidad; antes, contrato de datos personales; antes, líneas de los correos con nombres, espacios y motivos como texto, `LiteralMailLine`; antes, correos editables desde el panel; antes, eventos y filtros de uso para la analítica del sitio; antes, registros enlazables con lo que organiza cada persona, para las mesas y campañas de una reserva; antes, contrato de actividad para los logros; ajustes del módulo solo en su página del clúster «Configuración»; peticiones de módulos en las propuestas de evento; centro de avisos con `forgetActor()` al anonimizar; base de conocimiento con guías y botones con parámetros; almacenamiento de fechas en UTC y zona horaria de visualización; avisos solo a cargos activos)
- PHP >= 8.5, Laravel >= 13, Filament 5

El core rechaza el módulo si no se cumplen (`module.json` → `requires`).

## Instalación

1. Descarga `venue-bookings-X.Y.Z.zip` de la última release de `DavidMRGaona/guildforge-venue-booking` en GitHub.
2. En el panel, activa el modo mantenimiento (**Configuración del sitio** → pestaña **Mantenimiento**).
3. En **Módulos**, pulsa **Instalar / actualizar** y sube el ZIP.
4. Pulsa **Habilitar** en el módulo: la primera vez ejecuta sus migraciones y seeders.
5. Desactiva el modo mantenimiento.

Las versiones nuevas se aplican desde **Actualizaciones de módulos** (también con el modo mantenimiento activo) o con `php artisan module:update venue-bookings`.

### En desarrollo

Con el repositorio clonado en `src/modules/venue-bookings`:

```bash
php artisan module:discover
php artisan module:enable venue-bookings
```

Los componentes Vue se compilan con las herramientas del core, desde `src/`:

```bash
docker exec guildforge_node npm run build:module -- venue-bookings
```

En las releases los assets los compila el workflow y van dentro del ZIP.

## Configuración

Se configura en el panel: **Sistema → Configuración → Reservas** (permiso `bookings.settings`; los administradores siempre tienen acceso). Los valores se guardan en la tabla `settings` (clave `module_settings:venue-bookings`), así que se conservan al actualizar el módulo. `config/settings.php` es el único sitio donde se escriben los valores por defecto: se aplican a una instalación nueva y a toda opción que no se haya guardado aún (por ejemplo, la que añade una versión nueva). El código lee los ajustes con `BookingSettingsReader::get()`, que rechaza cualquier clave que no esté declarada en ese fichero.

| Clave | Valor de una instalación nueva | Descripción |
|-------|--------------------------------|-------------|
| `approval_mode` | `require_approval` | Modo de aprobación: `auto_confirm` o `require_approval` |
| `max_active_bookings_per_user` | `3` | Máximo de reservas activas (pendientes o confirmadas que aún no han terminado) por usuario |
| `min_advance_minutes` | `60` | Antelación mínima en minutos para reservar |
| `max_future_days` | `30` | Máximo de días en el futuro para reservar |
| `auto_complete_enabled` | `true` | Completar automáticamente las reservas confirmadas ya terminadas |
| `auto_complete_after_hours` | `24` | Horas tras el fin de la reserva para completarla (0–720) |
| `time_block_presets` | ninguno | Bloques horarios predefinidos |
| `predefined_fields` | actividad, participantes, teléfono y notas, todos desactivados. Teléfono y notas con visibilidad `admin_only` | Campos predefinidos con visibilidad configurable. El teléfono y las notas se piden a quien reserva aunque solo los lea la administración; el número de participantes no admite más que la capacidad del espacio, si tiene una (web y panel) |
| `custom_fields` | ninguno | Campos personalizados |
| `notifications` | todas activadas, recordatorio 24 horas antes | Avisos por email y recordatorio |
| `associations` | desactivadas, visibles para usuarios registrados | Asociación con mesas de rol, campañas y torneos |
| `timezone` | ninguna (la de la aplicación) | Zona horaria del local; no se configura en el panel |

Las fechas y horas de las reservas se interpretan en la zona horaria del local (`timezone`; si no se fija, la de la aplicación, `app.timezone`). En esa misma zona se decide cuándo empieza una reserva y cuál es el día de hoy para el calendario y para rechazar días pasados.

Si una instalación antigua aún guarda la configuración en `config/settings.php`, `php artisan venue-bookings:migrate-settings` la copia a la tabla `settings` (no hace nada si ya existe).

### Bloques horarios predefinidos

Los bloques se definen en la configuración, cada uno con nombre, apertura y cierre (por ejemplo, Mañana 10:00-14:00, Tarde 14:00-20:00). Un bloque puede terminar al día siguiente (Noche 20:00-02:00). Solo se usan en los espacios con el modo `time_blocks`.

### Recordatorios

Con **Enviar recordatorio** activado, cada reserva confirmada recibe un único email de recordatorio entre las horas de antelación configuradas (**Horas de antelación del recordatorio**, 24 por defecto) y su hora de inicio. Las reservas que ya han empezado no se recuerdan. Si se cambia la fecha o la hora de inicio de una reserva ya recordada, recibe un recordatorio nuevo.

El módulo programa `venue-bookings:send-reminders` cada hora (sin ejecuciones solapadas), así que basta con que el planificador de Laravel esté en marcha (`php artisan schedule:work`, o `php artisan schedule:run` cada minuto). `php artisan schedule:list` muestra la tarea.

Al actualizar desde una versión anterior a la 2.3.0, la primera ejecución envía un recordatorio a todas las reservas confirmadas que empiecen dentro de la ventana configurada.

### Completado automático

Con **Completar reservas automáticamente** activado, `venue-bookings:complete-past` pasa a **Completada** cada reserva confirmada cuyo fin (fecha y hora de fin en la zona del local; al día siguiente si cruza la medianoche) más **Horas tras el fin para completar** ya ha pasado. Las reservas pendientes, rechazadas, canceladas o no presentadas no se tocan, y hasta completarse el personal puede marcarlas como **No presentado**. No se envía ningún email.

El módulo lo programa cada hora (sin ejecuciones solapadas), junto a los recordatorios. Cada reserva se procesa por separado: si alguien la cambió mientras tanto se salta, y un fallo queda en el log sin detener al resto. La primera ejecución tras actualizar completa de una vez todas las reservas confirmadas antiguas.

### Caducidad de las pendientes

`venue-bookings:expire-past-pending` pasa a **Caducada** cada reserva pendiente cuyo fin (leído como arriba) ya ha pasado: mientras está en curso todavía se puede aprobar. No depende de **Completar reservas automáticamente** y no envía ningún email; dispara el evento `BookingExpired`. Se programa cada hora, igual que el completado, con las mismas reglas (se salta la reserva que alguien cambió entretanto y un fallo no detiene al resto). La primera ejecución tras actualizar caduca de una vez todas las pendientes antiguas.

El límite de reservas activas no depende de esta tarea: solo cuenta las reservas pendientes o confirmadas que aún no han terminado.

### Franjas y reglas al reservar

Al crear una reserva desde la web, el servidor exige que la franja esté hecha de turnos consecutivos que la página ofrece ese día (en el modo `time_blocks`, un bloque entero), que no se solape con otra reserva activa y que no haya empezado, y aplica el límite de reservas activas, la antelación mínima y los días máximos a futuro. La lista de turnos marca como no disponibles los que empiezan antes de la antelación mínima (cualquier día) y los de días más allá del máximo.

Desde el panel, el personal tiene margen: no le afectan el límite de reservas activas, la antelación mínima ni los días máximos, pero sí los turnos del espacio, los solapes, la franja ya empezada y los espacios inactivos. La reserva se crea con el estado que marca el modo de aprobación y envía los mismos avisos que desde la web. Al editarla, cambiar el espacio, la fecha o las horas de una reserva pendiente o confirmada pasa las mismas comprobaciones, sin contar la propia reserva; si conserva su hora de inicio, se puede alargar o cambiar de espacio aunque ya haya empezado. Las reservas finalizadas (completadas, canceladas, rechazadas o no presentadas) se corrigen sin esas comprobaciones, porque no ocupan el espacio. Solo hay un límite: las horas de una completada no pueden pasar a un momento que aún no ha terminado, ni las de una no presentada a uno que aún no ha empezado (`Booking::assertNotAheadOfTime()`, con la fila bloqueada). Cambiar solo el espacio o las notas se puede siempre.

La fecha de una reserva es siempre la del día en que empieza. En el modo `time_slots`, un día que cierra después de la medianoche (por ejemplo, de 22:00 a 02:00) muestra en su lista también los turnos posteriores a la medianoche, marcados con «+1 día»; una reserva que empieza en uno de ellos se guarda con la fecha del día siguiente, que es cuando ocurre, y a ese día se aplican la antelación mínima, los días máximos y la comprobación de franja ya empezada. En el panel se escribe esa misma fecha: el sábado de 00:00 a 01:00 es la noche del viernes. Los bloques del modo `time_blocks` ocurren siempre en su propia fecha.

Una reserva que cruza la medianoche ocupa también las primeras horas del día siguiente: choca con las reservas de ese día que empiezan antes de que termine, y la lista de turnos de ese día las marca como no disponibles.

Dos avisos más pueden aparecer al reservar:

- **Este espacio no admite reservas en este momento.** Aparece cuando el espacio no está activo (inactivo o en mantenimiento) y alguien intenta reservarlo igualmente, por ejemplo desde una página abierta antes del cambio. La reserva no se crea; hay que elegir otro espacio o esperar a que el personal lo reactive.
- **Ahora mismo se está procesando otra reserva. Inténtalo de nuevo en unos segundos.** Aparece cuando otra reserva de la misma persona o del mismo espacio se está guardando a la vez y no termina tras unos segundos de espera. La reserva no se crea; basta con volver a enviarla pasados unos segundos y, si el aviso se repite, revisar *Mis reservas* por si la anterior ya se guardó.

## Modos de programación

| Modo | Valor | Descripción |
|------|-------|-------------|
| Franjas horarias | `time_slots` | El usuario elige hora de inicio y fin dentro del horario del espacio |
| Bloques predefinidos | `time_blocks` | El usuario elige uno de los bloques horarios configurados |

## Estados de reserva

| Estado | Valor | Descripción |
|--------|-------|-------------|
| Pendiente | `pending` | Reserva creada, pendiente de aprobación |
| Confirmada | `confirmed` | Reserva aprobada |
| Completada | `completed` | Reserva finalizada |
| Cancelada | `cancelled` | Cancelada por el usuario o en el panel |
| No presentado | `no_show` | El usuario no se presentó |
| Rechazada | `rejected` | Rechazada en el panel |
| Caducada | `expired` | Pendiente que terminó sin aprobarse (solo la pone `venue-bookings:expire-past-pending`) |

### Transiciones válidas

- **Pendiente** → Confirmada, Cancelada, Rechazada, Caducada
- **Confirmada** → Completada (solo cuando ya ha terminado: el panel no ofrece la opción antes y el dominio lo rechaza), Cancelada, No presentado (solo cuando ya ha empezado)

Los estados Completada, Cancelada, No presentado, Rechazada y Caducada son finales.

## Panel de administración

Los elementos del menú lateral están en el grupo **Actividades** (Reservas, con Espacios debajo) y en **Sistema → Configuración** (Reservas):

| Elemento | Descripción |
|----------|-------------|
| Espacios (debajo de Reservas) | Espacios reservables, con su horario y la configuración de sus campos |
| Reservas | Listado, creación, edición y borrado de reservas; confirmar, rechazar, cancelar o marcar como no presentado (cada acción exige su permiso, ver [Permisos](#permisos)) |
| Configuración de reservas (Sistema → Configuración → Reservas) | Configuración del módulo (permiso `bookings.settings`) |

Widgets del escritorio (se activan y ordenan en la configuración del escritorio):

- `TodayBookingsWidget`: reservas de hoy y reservas pendientes de aprobación
- `UpcomingBookingsWidget`: próximas reservas

Los dos widgets solo se muestran a quien puede ver el listado de reservas (`bookings.view_any`).

## Comandos Artisan

| Comando | Descripción |
|---------|-------------|
| `venue-bookings:send-reminders` | Envía los recordatorios pendientes (programado cada hora por el módulo) |
| `venue-bookings:complete-past` | Completa las reservas confirmadas ya terminadas (programado cada hora por el módulo) |
| `venue-bookings:expire-past-pending` | Pasa a Caducada las reservas pendientes ya terminadas, sin enviar correos (programado cada hora por el módulo) |
| `venue-bookings:migrate-settings` | Copia la configuración de `config/settings.php` a la tabla `settings` |

## Rutas web

| Método | Ruta | Descripción |
|--------|------|-------------|
| `GET` | `/reservas` | Calendario de reservas |
| `GET` | `/reservas/api/slots` | API: franjas horarias disponibles |
| `GET` | `/reservas/api/events` | API: eventos del calendario |
| `GET` | `/reservas/api/bookings/{booking}` | API: detalle de una reserva |
| `GET` | `/reservas/api/eligibility` | API: elegibilidad del usuario (auth) |
| `POST` | `/reservas` | Crear una reserva (auth) |
| `GET` | `/reservas/mis-reservas` | Mis reservas (auth) |
| `DELETE` | `/reservas/{booking}` | Cancelar una reserva (auth; propia con `bookings.cancel_own` o cualquiera con `bookings.cancel_any`) |

Quién hizo una reserva solo lo ven el equipo y la propia persona. Ninguna respuesta de la web lleva el id, el nombre ni el correo de quien reservó: cada franja del calendario se titula «Reservado» y trae `is_mine`, que solo es verdadero para quien la hizo. «Mis reservas» y la pestaña del perfil tampoco llevan el id de la cuenta. Quien reservó solo sale en el detalle (`/reservas/api/bookings/{booking}`) para `bookings.manage`, y por su nombre público.

El detalle de una reserva (`/reservas/api/bookings/{booking}`) es público, porque el calendario da el id de cada franja, y lo que lleva se decide en el servidor:

| Dato | Quién lo ve |
|------|-------------|
| Espacio, fecha, hora, estado y campos con visibilidad «Público» | Cualquiera, con o sin sesión; los demás campos siguen su visibilidad. Quien reservó lee siempre su teléfono y sus notas. **Ojo:** un campo como `contact_phone` o `notes` configurado como «Público» sale a los invitados en `field_values`. Los dos nacen en «Solo administradores», y poner el teléfono en «Público» avisa |
| `game_table_name` y `campaign_name` | Solo si el ajuste `associations.game_tables_visibility` / `campaigns_visibility` lo permite a quien mira (la misma visibilidad que el campo del formulario, con la asociación activada) **y** el módulo de mesas muestra esa mesa o campaña a esa persona, por el contrato de actividad del core. Una mesa o campaña en borrador o privada no se nombra nunca; si el módulo no responde, tampoco. **Necesita game-tables 2.47.0 o posterior**, que es cuando salieron sus fuentes de actividad: con una versión anterior el lector responde «no existe» y los nombres desaparecen para todo el mundo, también para el equipo; con game-tables deshabilitado tampoco salen |
| `cancellation_reason` (motivo de cancelación o rechazo, texto libre) | Quien reservó y `bookings.manage` |
| `user_name` (el nombre público de quien reservó, nunca el de la cuenta) y `admin_notes` | Solo `bookings.manage` |

### Qué nombre se enseña

El nombre de la cuenta (`users.name`) es solo para el equipo, en el panel y en sus avisos. La web no lo enseña nunca, tampoco a quien gestiona las reservas desde el calendario:

| Dónde | Nombre |
|-------|--------|
| Detalle de la reserva en la web (`bookings.manage`) | El público. Sin él, "Participante sin nombre público". Si la cuenta está dada de baja, "Cuenta dada de baja" |
| Calendario, "Mis reservas", pestaña del perfil y fuente de actividad | Ninguno |
| Panel y aviso de reserva nueva a quien gestiona las reservas | El de la cuenta |
| Correos a quien reservó | El de su propia cuenta |

En la web lo decide `BookerName`.

La respuesta nunca lleva `user_id`. `BookingResponseDTO::toArray()` tampoco lleva quién reservó, las notas internas ni el motivo; `toStaffArray()` los añade y solo es para el equipo.

## Componentes Vue

### Componentes

| Componente | Descripción |
|------------|-------------|
| `BookingCalendar` | Calendario interactivo con vista de reservas; empieza en el día de hoy del local (`today`) y no ofrece días anteriores |
| `BookingCard` | Tarjeta resumen de una reserva; muestra **Cancelar reserva** solo con `canCancel` |
| `BookingDetailModal` | Modal con el detalle completo de una reserva |
| `BookingForm` | Formulario de creación de reserva |
| `BookingSlotPicker` | Selector de franja horaria disponible |
| `BookingStatusBadge` | Insignia de estado de la reserva con colores |
| `BookingTooltip` | Tooltip con información de la reserva |
| `ResourceSelector` | Selector de espacio reservable |
| `ResourceDetails` | Descripción y capacidad del espacio elegido, encima del calendario; no se pinta si el espacio no tiene ninguna de las dos |
| `ProfileBookingsSection` | Pestaña **Reservas** de Ajustes de la cuenta del usuario |

### Páginas

| Página | Ruta | Descripción |
|--------|------|-------------|
| `VenueBookings/Index` | `/reservas` | Calendario de reservas con formulario de creación |
| `VenueBookings/MyBookings` | `/reservas/mis-reservas` | Listado de reservas del usuario |

## Eventos de dominio

| Evento | Descripción |
|--------|-------------|
| `BookingCreated` | Se creó una nueva reserva (se emite tras el commit) |
| `BookingConfirmed` | Una reserva fue confirmada (se emite tras el commit: una reserva hecha al aprobar una propuesta no avisa si la aprobación se deshace) |
| `BookingCancelled` | Una reserva fue cancelada |
| `BookingCompleted` | Una reserva fue completada |
| `BookingRejected` | Una reserva fue rechazada |
| `BookingMoved` | El personal movió una reserva pendiente o confirmada a otro espacio, fecha u horario (se emite tras el commit; lleva los datos anteriores y si se avisa a la persona) |
| `BookingNoShow` | El usuario no se presentó a la reserva |
| `BookingExpired` | Una reserva pendiente terminó sin aprobarse y caducó (no se envía correo) |

`BookingReminder` está definido pero no se emite: el recordatorio se envía directamente como notificación.

## Datos personales

La fuente `venue-bookings.bookings` (core#1055, `registerPersonalDataSources()`) entrega y borra las reservas de una cuenta. Siempre hay cuenta, así que no hay invitados ni plazo que aplicar.

| Qué | En la copia | Al borrar |
|-----|-------------|-----------|
| Espacio, día, horario, estado, evento, mesa, campaña o torneo, y fechas de alta, confirmación, cancelación y recordatorio | Sí | Se conservan, con el id de la cuenta ya anonimizada |
| Número de participantes | Sí | Se conserva, si es un número de personas (hasta cinco cifras) |
| El resto de los campos del formulario, predefinidos o propios | Sí, con la etiqueta que tenían al reservar | Se vacían |
| Motivo de la cancelación o del rechazo y notas del administrador | Sí | Se vacían |

- **Reservas futuras.** Al borrar la cuenta se cancelan las pendientes o confirmadas que no han empezado, sin correo ni `BookingCancelled`, y el espacio queda libre. Las enlazadas a un evento, una mesa, una campaña o un torneo se quedan, porque la actividad puede seguir. También si la mesa, la campaña o el torneo ya no existe: ningún contrato del core distingue eso de uno oculto o de un módulo que no responde, así que las cancela el equipo a mano. Mientras la cuenta solo está desactivada (el plazo de gracia de una baja) no cambia nada.
- **Lo borrado no vuelve.** `BookingService` lee cada reserva bloqueada, la cambia y la guarda en la misma transacción. `BookingEditor` hace lo mismo con la página de edición. Una reserva de una cuenta anonimizada ya no admite textos. `BookingRepositoryInterface::save()` escribe la fila entera: solo con una reserva nueva o leída con `findForUpdateOrFail()`.
- **Todo o nada.** La página de edición guarda el horario, el estado y lo demás en una sola transacción: si algo se rechaza, la reserva queda como estaba. Los eventos de las reservas (`BookingMoved`, `BookingCancelled`…) esperan al commit, y el candado de la franja también. El orden es siempre candado, cuenta, reserva: `MoveBookingDTO::$handedTo` toma la cuenta de quien la recibe antes que la fila de la reserva. Al completarla o marcarla como no presentada, el horario nuevo va en `markCompleted()` o `markNoShow()` como corrección, sin mirar turnos ni solapes.
- **Cambio de persona.** Los textos son de quien tiene la reserva. Al elegir a otra, la página los vacía (menos el número de participantes) y recuerda para quién (`emptiedFor`, bloqueado): lo que llega al guardar se escribió después y se conserva tal cual, también si coincide con lo que había. Si una petición no pasó por ese vaciado, `BookingEditor` solo conserva lo que cambia respecto a lo guardado (`BookingTexts`). La página recuerda además para quién se rellenó (`filledFor`, bloqueado) y descarta sus textos si la reserva ya es de otra persona.
- **Cuentas que se van.** Reservar o pasar una reserva a otra persona toma antes la fila de la cuenta (`BookingAccountInterface::hold()`) y se rechaza si está desactivada o anonimizada. Aprobar una propuesta de evento solo se rechaza si la cuenta está anonimizada.
- **Avisos y cola.** El aviso de reserva nueva a quien gestiona nombra a quien reserva y lo declara (`actorId`), así que el core lo olvida con la cuenta. Las notificaciones van cifradas en la cola.

### Política de privacidad

Lo que la política de privacidad del sitio dice de las reservas está en `src/Infrastructure/Legal/VenueBookingsPolicyPieces.php` (contrato del core `docs/modules/privacy-policy-pieces.md`), solo en castellano y sin `lang/`. **Si cambia qué datos se guardan, cuánto tiempo o quién los ve, hay que repasar ese texto en el mismo cambio.** `tests/Feature/Legal/PrivacyPolicyPiecesTest.php` compara sus frases con lo que hace el código.

## Actividad para los logros

El módulo registra la fuente `venue-bookings.booking` en el contrato de actividad del core (core#774, `registerActivitySources()`, desde core 3.86.0). El módulo de logros la lee a través del core, sin depender de este.

| Qué | Cómo |
|-----|------|
| Cuenta | Cada reserva en estado **Completada** (`completed`), con un hecho `booker` para quien reservó, en el momento en que terminó la reserva (día y hora de fin en la zona del local; al día siguiente si cruza la medianoche) |
| No cuenta nunca | Pendiente, Confirmada (aunque ya haya pasado), Cancelada, Rechazada, No presentado y Caducada. Una confirmada ya pasada cuenta cuando se completa: el personal la completa o `venue-bookings:complete-past` lo hace solo con el ajuste de completado automático. Con ese ajuste desactivado, las confirmadas no se cuentan hasta que el personal las complete |
| Quién reservó | El hecho lleva la cuenta de quien figura en la reserva (también cuando la creó el personal o salió de una propuesta de evento). Cuentas desactivadas conservan sus hechos; las anonimizadas las quita el core |
| Descripción | `describe()` solo describe reservas completadas, con la política del módulo (`BookingPolicy::view`): quien reservó ve su reserva, con enlace a «Mis reservas»; quien puede listar todas en el panel (`bookings.view_any`) ve cualquiera, con enlace a su página en el panel; un invitado u otro miembro no ven ninguna. El título nombra el espacio y el día (`16/03/2026`, como en los correos), nunca a la persona |
| Historial | `history()` pagina por id con un cursor opaco y como mucho 500 reservas por llamada, con los hechos ya incluidos en la misma consulta |

### Privacidad

Quién reservó **no** lo ve ningún otro miembro: el calendario público dice «Reservado», el detalle nombra a la persona solo con `bookings.manage` y `/perfil` solo lista las reservas propias. Por eso la fuente es una **excepción aceptada «solo en totales»**, igual que la de quienes juegan o asisten: quien la consuma solo debe mostrar totales («8 reservas») y nunca nombrar una reserva concreta ante alguien a quien `describe()` no se la mostraría. Cada persona puede ocultar sus logros.

### Cuándo se avisa

Cada cambio que toca los hechos de una reserva se publica con `ActivityRecorded` (el módulo de logros relee la reserva): pasar a completada o dejar de serlo, cambiar quién reservó, el día o las horas de una completada, borrarla, borrar su espacio (el borrado en cascada lo avisa antes de ir) o borrar la cuenta. Se escucha en los modelos, así que vale cualquier camino (panel, servicio, repositorio, tarea horaria). El borrado desde los repositorios pasa por el modelo para que se dispare el evento (y olvide los avisos de la reserva). «Cambia el día o las horas» se compara por valor, no con `isDirty()`: PostgreSQL guarda las horas como `HH:MM:SS` y el modelo las lee como `HH:MM`.

**Zona horaria del local.** El instante de cada hecho es el fin de la reserva leído en la zona del local (el ajuste *Zona horaria* o, si está vacío, la de visualización del sitio). Si se cambia esa zona, los instantes ya leídos no se mueven solos: **tras cambiarla, recalcula los logros** desde el módulo de logros. Solo cambia la hora de cada hecho, no cuántas reservas hay. No se republica automáticamente porque la zona de visualización se cambia en los ajustes del sitio, fuera de este módulo, y un aviso desde la página de ajustes del módulo no cubriría ese caso.

No hay anunciador diario: nada pasa a completada solo por el paso del tiempo, es la tarea horaria la que escribe el estado y esa escritura es la que se avisa.

## Totales para informes

El módulo registra el origen `venue-bookings.usage` ("Uso del local") en el contrato de totales del core (core#1333, `registerPeriodTotalsSources()`, contrato en `docs/modules/period-totals.md` del core). Lo lee, por ejemplo, la memoria de actividades, sin depender de este módulo.

| Total | Qué cuenta |
|-------|------------|
| `completed_bookings` ("Reservas completadas") | Las reservas en estado **Completada** cuyo día está en el periodo |
| `days_used` ("Días con alguna reserva completada") | Los días distintos con al menos una de esas reservas. Un día con tres reservas, o con reservas de dos espacios, es un día |

- **Cuenta** cada reserva completada, sea de quien sea: también las de cuentas desactivadas o anonimizadas. Qué es una reserva completada lo decide `CompletedBookings`, igual que para los logros.
- **No cuenta** las pendientes, confirmadas, canceladas, rechazadas, caducadas ni no presentadas. Con el completado automático desactivado, una confirmada ya pasada no suma hasta que el personal la complete.
- **El día** es el que lleva escrito la reserva (`date`), en la zona del local, y no se convierte. Se compara con los días en que empieza y termina el periodo, nunca con instantes. Una reserva que cruza la medianoche cuenta una vez, en el día en que empieza.
- **Solo salen cifras.** El tipo, las claves y los nombres están escritos en el código y en `lang/`. Nunca llevan el nombre de un espacio, de una persona ni una fecha. El tipo y las claves no cambian nunca, porque quien los lee los guarda.
- **Un fallo no es un 0.** Si no se puede contar, la excepción sube y el core da el origen por no leído.

**La cifra de un periodo antiguo puede bajar.** El módulo no borra reservas por antigüedad ni al anonimizar una cuenta, pero solo cuenta las que siguen en la base de datos. Dejan de contar las que el personal borra desde el panel, las de un espacio borrado y las de una cuenta borrada del todo de la base de datos (no la desactivada ni la anonimizada), que se van con ella. También puede cambiar, en cualquier sentido, si el personal corrige el día de una reserva completada (su estado ya no se cambia) o si completa tarde una antigua.

## Analítica de uso

El módulo cuenta qué se usa de verdad en la analítica de uso del core (eventos de uso declarados con `registerUsageEvents()` y filtros con `registerUsageFilters()`, core ≥ 3.105). No sale nada de quién reserva, qué espacio ni por qué: solo valores cerrados, tramos y sí o no. Lo que se hace desde el panel ya lo cuentan los eventos automáticos `panel.*` del core, así que aquí no se repite.

### Eventos (servidor, tras confirmar la transacción)

| Evento | Cuándo | Propiedades |
|--------|--------|-------------|
| `venue-bookings.booking.created` | Una reserva hecha desde la web (`BookingService::createBooking()`). No la del panel, ni la que crea la aprobación de una propuesta de evento | `slot_bucket` (tramo de franjas cubiertas: `1`, `2-5`, `6-20`, `21+`; en modo bloques, 1), `status` (`pending` o `confirmed`, el estado inicial), `linked` (sí o no: hay una mesa, campaña o torneo enlazado; nunca cuál) |
| `venue-bookings.booking.cancelled` | Una cancelación desde la web (`BookingService::cancelBooking()`). No la del panel | `by` (`owner` si cancela quien la hizo; `staff` si alguien con `bookings.cancel_any` cancela la de otra persona), `was_confirmed` (sí o no). Nunca el motivo |
| `venue-bookings.booking.expired` | Una reserva pendiente caduca al terminar sin que nadie la aprobara (`venue-bookings:expire-past-pending`) | Ninguna. Se registra como el sistema |

Cambiar el nombre o el significado de un evento es un cambio de API para quien construye informes sobre ellos.

### Filtros de `VenueBookings/Index`

- `space`: los slugs de los espacios activos. El navegador manda el slug (la página lo traduce desde el id del espacio), nunca el id. Se informa al elegir otro espacio, no al dibujar la página.
- `view`: `month`, `week` o `day`. Se informa solo al cambiar de vista en el calendario, no al dibujar la primera ni al avanzar o retroceder con ‹ ›.

## Permisos

Los administradores tienen todos los permisos. La columna **Rol sugerido** indica a quién propone el módulo cada permiso; ninguno va a `editor`, que es el rol de contenido: se dan a los roles de función que cree la asociación (por ejemplo, gestión del local). El único que el módulo concede por su cuenta es `bookings.cancel_own` al rol `member` (ver abajo).

| Permiso | Rol sugerido | Uso |
|---------|--------------|-----|
| `bookings.view_any` | — | Ver el listado de reservas en el panel y los widgets del escritorio |
| `bookings.create` | — | Crear reservas desde el panel |
| `bookings.manage` | — | Confirmar, rechazar y marcar como no presentado desde el listado; editar (incluido el cambio de estado) y borrar reservas; gestionar espacios. En la web, ver quién reservó, las notas internas y los campos con visibilidad «Con permiso»; recibir el aviso de reserva nueva (si el rol está en pausa, no) |
| `bookings.cancel_any` | — | Cancelar cualquier reserva: desde el listado del panel, pasando una reserva a «Cancelada» al editarla (también exige `bookings.manage`) y desde la web (`DELETE /reservas/{booking}`) |
| `bookings.cancel_own` | member (concedido al actualizar) | Cancelar las propias reservas desde la web |
| `bookings.settings` | — | Abrir y guardar la configuración del módulo. Es el único sitio donde se editan: el botón **Configuración** de **Módulos** lleva a la misma página a quien además puede entrar en **Módulos**, y `modules.configure` por sí solo no basta |

Las acciones del panel se comprueban también en el servidor: si se fuerzan sin el permiso, la reserva no cambia. Para que un rol gestione reservas hay que darle `bookings.manage` y `bookings.cancel_any`; `bookings.view_any` solo deja verlas.

`bookings.view` («Ver detalle de reserva») se retiró porque el panel no tiene página de detalle de reserva: ver una reserva exige `bookings.view_any` o ser su dueño. El core nunca borra permisos, así que en los sitios que lo concedieron la fila y la concesión siguen en la base de datos, pero ya no hacen nada, no salen en el editor de roles y guardar un rol las conserva.

En la web pública, cualquier usuario identificado puede reservar dentro de los límites configurados (no se exige `bookings.create`). Para cancelar una reserva hay que ser su dueño y tener `bookings.cancel_own`, o tener `bookings.cancel_any`. Las páginas solo muestran el botón **Cancelar reserva** cuando el servidor lo permitiría. Si no se cumple, la cancelación responde 403, igual que una reserva que no existe o un identificador mal formado. Una reserva solo se puede cancelar desde la web hasta su hora de inicio, también con `bookings.cancel_any`: después, la cancelación vuelve con «La reserva ya ha empezado y no se puede cancelar.» y las páginas dejan de mostrar el botón (`is_cancellable` es falso). Quien no puede cancelarla sigue recibiendo el 403. Desde el panel se cancela a cualquier hora.

### Concesión de `bookings.cancel_own` al rol `member`

La migración `2026_10_14_200001_grant_cancel_own_to_member_role` concede `bookings.cancel_own` al rol `member`, que el core da a toda cuenta registrada, para que los usuarios sigan pudiendo cancelar sus reservas. Crea antes la fila del permiso si `permissions:sync` aún no la ha creado (con los mismos campos; `permissions:sync` la reutiliza por su clave). Si no existe el rol `member`, crea igualmente la fila del permiso y no concede nada; desde el core 3.8 el rol `member` existe siempre tras migrar. Se puede ejecutar varias veces y no se deshace al revertirla.

La concesión se aplica una sola vez, cuando corre la migración. Si un administrador quita `bookings.cancel_own` a `member` en el editor de roles, los usuarios que no tengan otro rol con él dejan de poder cancelar, y las actualizaciones posteriores del módulo no se lo devuelven; solo una reinstalación que borre los datos del módulo vuelve a ejecutarla.

## Verificación de email

Cuando el core exige verificar el email (*Configuración del sitio → Autenticación*), sus reglas cierran a la cuenta que aún debe hacerlo las rutas con `auth` del módulo: la elegibilidad, crear una reserva, cancelarla y `/reservas/mis-reservas`. El calendario (`/reservas`) y Ajustes de la cuenta siguen abiertos, y la interfaz lo anticipa con `useVerificationGate()` del core en vez de dejar que el servidor rechace lo enviado:

- **Calendario**: no consulta la elegibilidad y el botón **Reservar** aparece desactivado, con el motivo («Para reservar, verifica tu email.») asociado por `aria-describedby` y el enlace «Ver cómo» a la página de verificación.
- **Formulario de reserva**: no se envía ni muestra los campos; muestra el mismo motivo con el botón **Reservar** desactivado. Una elegibilidad que llega vacía (su endpoint falló) nunca deja el formulario activo a esa cuenta.
- **Cancelar reserva** (pestaña **Reservas** de Ajustes de la cuenta): el botón aparece desactivado con «Para cancelar tu reserva, verifica tu email.» y el mismo enlace. `/reservas/mis-reservas` no llega a mostrarse: el servidor lleva al aviso.
- **Cambio inesperado** (por ejemplo, la verificación se activó con la página ya abierta): si la elegibilidad responde con el 403 de verificación, el formulario queda desactivado y la página va al aviso; una reserva o cancelación enviada de todos modos acaba en el aviso, sin mensaje de éxito.

Los invitados, las cuentas verificadas, las creadas antes de que se empezara a exigir la verificación y todas cuando el ajuste está apagado reservan y cancelan exactamente igual que antes.

## Arquitectura

```
src/modules/venue-bookings/
├── config/
│   ├── module.php             # Activación del módulo
│   └── settings.php           # Valores de una instalación nueva
├── database/
│   ├── migrations/            # Migraciones (espacios, horarios, reservas, permiso cancel_own de member)
│   └── seeders/               # Seeders de desarrollo
├── lang/
│   ├── es/                    # Traducciones en español
│   │   └── messages.php
│   └── en/                    # Etiquetas de modelo en inglés; el resto cae al español
│       └── messages.php
├── resources/js/
│   ├── components/            # Componentes Vue
│   │   └── profile/           # Componentes de perfil
│   ├── composables/           # Composables (diálogo modal nativo)
│   ├── locales/               # Traducciones i18n (frontend)
│   ├── pages/
│   │   └── VenueBookings/     # Páginas Inertia
│   └── types/                 # Tipos TypeScript
├── routes/
│   └── web.php                # Rutas web
├── src/
│   ├── Application/
│   │   ├── DTOs/              # Data Transfer Objects
│   │   │   └── Response/      # DTOs de respuesta
│   │   └── Services/          # Interfaces de servicios
│   ├── Console/
│   │   └── Commands/          # Comandos Artisan (recordatorios, migración de configuración)
│   ├── Domain/
│   │   ├── Entities/          # Entidades (BookableResource, Booking, OperatingSchedule)
│   │   ├── Enums/             # Enumeraciones (BookingStatus, SchedulingMode, etc.)
│   │   ├── Events/            # Eventos de dominio
│   │   ├── Exceptions/        # Excepciones de dominio
│   │   ├── Repositories/      # Interfaces de repositorios
│   │   └── ValueObjects/      # Objetos de valor
│   ├── Filament/
│   │   ├── Pages/             # Página de configuración
│   │   ├── Resources/         # Recursos CRUD (BookableResource, Booking)
│   │   └── Widgets/           # Widgets del escritorio
│   ├── Http/
│   │   ├── Controllers/       # Controladores
│   │   └── Requests/          # Form Requests
│   ├── Infrastructure/
│   │   ├── Activity/          # Fuente de actividad de los logros y su publicación de cambios
│   │   ├── Mail/              # Título actual de las reservas silenciadas
│   │   ├── PeriodTotals/      # Totales de un periodo para informes
│   │   ├── Listeners/         # Listeners de eventos (notificaciones)
│   │   ├── Persistence/       # Modelos y repositorios Eloquent
│   │   └── Services/          # Implementaciones de servicios
│   ├── Notifications/         # Notificaciones por email
│   └── Policies/              # Políticas de autorización
├── tests/
│   ├── Unit/                  # Tests unitarios (entidades, enums, VOs)
│   ├── Integration/           # Tests de integración (repositorios, servicios, migraciones de datos)
│   ├── Feature/               # Tests funcionales (comandos, Filament, HTTP)
│   └── js/                    # Tests de los componentes Vue (Vitest)
├── module.json                # Manifiesto del módulo
├── phpunit.xml                # Configuración de tests
├── vite.config.ts
└── vitest.config.ts
```

## Tests

Desde `src/` (o dentro del contenedor `guildforge_app`):

```bash
vendor/bin/phpunit -c modules/venue-bookings/phpunit.xml
vendor/bin/phpunit -c modules/venue-bookings/phpunit.xml --testsuite=Unit
```

`php artisan test` no ejecuta los tests de los módulos.

Análisis estático, también desde `src/`. `phpstan.neon` incluye la configuración del core (Larastan, nivel 8) y solo añade las rutas, las migraciones y los seeders del módulo:

```bash
vendor/bin/phpstan analyse -c modules/venue-bookings/phpstan.neon
```

No necesita ningún otro módulo instalado al lado: las mesas y campañas llegan por los contratos del core.

Los componentes Vue tienen sus propios tests en `tests/js` (Vitest, Vue Test Utils y happy-dom). Se ejecutan con el módulo dentro del core y con las herramientas del core (`vitest.config.ts` usa `defineModuleTestConfig`), porque los componentes importan sus fuentes con `@/`:

```bash
docker exec guildforge_node sh -c 'cd modules/venue-bookings && ../../node_modules/.bin/vitest run'
```

`tests/js/setup.ts` carga los textos del core y del módulo en castellano y sustituye Inertia (router, formularios y enlaces). En cada pull request los ejecuta el job *Vue tests* de `tests.yml`.

## Publicar una versión

1. Sube `version` en `module.json`.
2. Crea y empuja la etiqueta `vX.Y.Z` (debe coincidir con `version`).
3. El workflow `release.yml` ejecuta los tests contra el core (`main`, o la variable `GUILDFORGE_HOST_REF`), compila los assets y publica `venue-bookings-X.Y.Z.zip` con su `.sha256` en la release.

## Licencia

Este módulo es parte de GuildForge y está bajo la misma licencia del proyecto principal.
