---
id: venue-bookings.panel.manage-bookings
title: Revisar y gestionar las reservas
summary: Aprueba o rechaza las reservas pendientes, cancela, marca a quien no vino, mueve una reserva a otra hora o espacio y bórrala.
category: activities
audience: panel
order: 50
keywords: [reservas, gestionar reservas, aprobar reserva, confirmar reserva, rechazar reserva, pendientes, pendientes de aprobación, cancelar reserva, no presentado, no vino, mover reserva, cambiar hora, cambiar espacio, reserva modificada, avisar del cambio, completar reserva, borrar reserva, notas del administrador, motivo de rechazo, motivo de cancelación, filtrar reservas, cuenta dada de baja, datos personales]
related: [venue-bookings.panel.create-booking, venue-bookings.panel.overview, venue-bookings.panel.settings]
conditions:
  permissions:
    all: ['venuebookings:bookings.view_any']
---
Las reservas están en **Actividades** → **Reservas**. Lo que puedes hacer en cada una depende de tus permisos.

## Encontrar una reserva

- Las pestañas **Todas**, **Pendientes**, **Confirmadas** y **Canceladas** (que incluye las rechazadas y las caducadas) separan las reservas por estado. **Pendientes** lleva el número de reservas por revisar.
- Con los filtros eliges el **Espacio**, el **Estado** y un intervalo de fechas (**Desde** y **Hasta**).
- Puedes buscar por espacio o por usuario.

## Las acciones de cada fila

Todas están en el menú **⋯** del final de la fila. Solo salen las que valen para esa reserva y las que tu permiso permite. Según el ancho de la ventana, la lista oculta columnas como **Inicio**, **Fin** y **Usuario**. Ábrela con **Editar** para verlas.

| Acción | Cuándo sale | Qué hace | Permiso |
|---|---|---|---|
| **Confirmar** | Reserva **Pendiente** | La pasa a **Confirmada**. | **Gestionar reservas** |
| **Rechazar** | Reserva **Pendiente** | La rechaza. Pide el **Motivo de rechazo**. | **Gestionar reservas** |
| **Cancelar** | Reserva pendiente o confirmada | La cancela y libera su franja. Pide el **Motivo de cancelación**. | **Cancelar cualquier reserva** |
| **No presentado** | Reserva **Confirmada** que ya ha empezado | Marca que la persona no vino. | **Gestionar reservas** |
| **Editar** | Siempre | Abre la reserva. | **Gestionar reservas** |

Cada acción pide confirmación. Según la configuración, la persona recibe el correo "Reserva confirmada", "Reserva rechazada" o "Reserva cancelada", con el motivo. Además le sale un aviso en la campana de la web. **No presentado** no envía nada.

Desde el panel puedes cancelar una reserva aunque ya haya empezado.

## Editar una reserva

1. Abre el menú **⋯** de la fila y pulsa **Editar**.
2. Cambia lo que necesites y pulsa **Guardar cambios**.

Puedes cambiar:

- El **Espacio**, la **Fecha**, la **Hora de inicio** y la **Hora de fin**, para moverla. La nueva franja debe coincidir con los turnos del espacio y no solaparse con otra reserva. No puedes poner un inicio que ya haya pasado. Si mantienes el inicio, una reserva en curso sí puede alargarse o cambiar de espacio. Las reservas ya terminadas (completadas, canceladas, rechazadas, no presentadas o caducadas) se mueven sin comprobar turnos ni solapes, para corregir el registro. Eso sí, una **Completada** solo puede pasar a un horario que ya haya terminado, y una **No presentado**, a uno que ya haya empezado. Lo mismo vale si la marcas como **Completada** o **No presentado** y corriges el horario en el mismo guardado.
- El **Estado**, solo a los que permite el estado actual. **Caducada** no se elige a mano: la pone la web sola. Es la única forma de marcar a mano una reserva confirmada como **Completada**. El **Motivo de cancelación** se usa como motivo si la cancelas o la rechazas desde aquí.
- Las **Notas del administrador**: solo las ve quien tiene **Gestionar reservas**, también en el calendario de la web. La persona que reserva puede leerlas si pide una copia de sus datos, así que no escribas en ellas datos de otras personas.
- El **Usuario**, para pasar la reserva a otra persona. Al elegirla se vacía lo escrito para la anterior (los datos del formulario, el motivo y las notas), menos el número de participantes. Escribe solo lo que valga para la persona nueva. Si vuelves a la anterior sin guardar, se recupera lo que había guardado, no lo que estuvieras escribiendo.
- El evento, los datos del formulario y, si tu web tiene mesas de rol, la mesa o campaña asociada.

Si mueves una reserva pendiente o confirmada, a la persona le llega el correo "Reserva modificada" con el espacio, la fecha y el horario nuevos y los de antes, si **Notificar al cambiar el espacio, la fecha o el horario de una reserva** está activado en la configuración. Para no enviarlo en un guardado concreto (por ejemplo, al corregir un error al teclear), apaga **Avisar del cambio por correo** antes de pulsar **Guardar cambios**. Mover una reserva ya terminada, o corregir el horario al marcarla como **Completada** o **No presentado**, no envía nada.

Todo se guarda a la vez o no se guarda nada. Si algo no se acepta, la reserva se queda como estaba y no se avisa a nadie.

## Reservas de una cuenta dada de baja

En **Usuario** pone **Cuenta dada de baja**. Mientras dura el plazo de gracia de la baja, sus reservas siguen igual: si sabes que no va a venir, cancélalas para liberar el espacio.

Cuando la cuenta se borra del todo:

- Sus reservas futuras se cancelan solas y el espacio queda libre. Las que están enlazadas a un evento, una mesa, una campaña o un torneo se quedan, porque la actividad puede seguir. Cancélalas a mano si ya no hacen falta. Si la mesa, la campaña o el torneo ya no existe, la reserva tampoco se cancela sola y el espacio sigue ocupado hasta que la canceles. En el campo de la mesa o la campaña puede poner **Ya no disponible**.
- Las reservas pasadas se conservan con el espacio, la fecha, el horario, el estado y el número de participantes.
- Lo que se escribió en ellas se borra: los demás datos del formulario, el motivo y las **Notas del administrador**. Esas reservas ya no admiten textos nuevos.

## Borrar una reserva

Dentro de la reserva, pulsa **Borrar** y confirma. Desaparece del todo, sin correo, y los avisos de la campana sobre ella (para ti y para quien la hizo) desaparecen con ella. Para dejar constancia, mejor cancélala o recházala.

## Si algo no sale bien

- **"La franja se solapa con otra reserva del espacio."**: elige otra hora o mueve antes la otra reserva.
- **"La franja no coincide con los turnos del espacio."**: las horas deben empezar y acabar en los turnos del horario (un bloque entero, en un espacio por bloques).
- **"La franja tiene menos turnos consecutivos de los que exige el espacio."** o **"… más turnos consecutivos de los que permite el espacio."**: ajusta las horas al mínimo y al máximo del espacio.
- **"Esa franja ya ha empezado."**: el nuevo inicio ya ha pasado. Elige uno posterior o deja el que tenía.
- **"Esta cuenta está dada de baja. Elige a otra persona."**: la cuenta se ha dado de baja mientras tenías la página abierta.
- **"Este espacio no admite reservas en este momento."**: el espacio de destino no está **Activo**.
- **"Transición de estado no permitida"**: ese cambio de estado no es posible desde el estado actual.
- **"Ahora mismo se está procesando otra reserva. Inténtalo de nuevo en unos segundos."**: repite en un momento.

[[action:filament.admin.resources.bookings.index|Ver las reservas]]
