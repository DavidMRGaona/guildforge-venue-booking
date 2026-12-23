<?php

declare(strict_types=1);

return [
    'bookings' => [
        'label' => 'Reservas del local',
        'title' => ':space, :date',
        'categories' => [
            'booking' => [
                'label' => 'Tus reservas: espacio, día, horario, estado, actividad a la que corresponden y fechas',
                'purpose' => 'Gestionar el uso del local y avisarte de lo que afecta a tu reserva',
            ],
            'answers' => [
                'label' => 'Lo que indicas al reservar, como la actividad, un teléfono de contacto o tus notas, y el motivo si cancelas',
                'purpose' => 'Preparar el espacio y poder contactar contigo sobre la reserva',
            ],
            'organisation_notes' => [
                'label' => 'Notas internas de la asociación sobre tu reserva y el motivo si la cancela o la rechaza',
                'purpose' => 'Gestionar tu reserva',
            ],
        ],
        'fields' => [
            'space' => 'Espacio',
            'date' => 'Fecha',
            'time' => 'Horario',
            'status' => 'Estado',
            'cancellation_reason' => 'Motivo de la cancelación o del rechazo',
            'organisation_notes' => 'Notas de la asociación',
            'created_at' => 'Reservada',
            'confirmed_at' => 'Confirmada',
            'cancelled_at' => 'Cancelada',
            'reminder_sent_at' => 'Recordatorio enviado',
        ],
        'unpublished_event' => 'Evento sin publicar',
        'untitled_link' => 'Enlazada, título no disponible',
        'unnamed_field' => 'Campo sin nombre',
        'numbered_field' => 'Campo ":field"',
        'yes' => 'Sí',
        'no' => 'No',
    ],
];
