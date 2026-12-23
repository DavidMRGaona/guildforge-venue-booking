<?php

declare(strict_types=1);

return [
    'bookings' => [
        'label' => 'Venue bookings',
        'title' => ':space, :date',
        'categories' => [
            'booking' => [
                'label' => 'Your bookings: space, day, times, status, the activity they are for and dates',
                'purpose' => 'Managing the use of the venue and telling you about changes to your booking',
            ],
            'answers' => [
                'label' => 'What you tell us when booking, such as the activity, a contact phone or your notes, and the reason if you cancel',
                'purpose' => 'Preparing the space and being able to contact you about the booking',
            ],
            'organisation_notes' => [
                'label' => 'The association\'s internal notes about your booking and the reason if it cancels or rejects it',
                'purpose' => 'Managing your booking',
            ],
        ],
        'fields' => [
            'space' => 'Space',
            'date' => 'Date',
            'time' => 'Time',
            'status' => 'Status',
            'cancellation_reason' => 'Reason for the cancellation or rejection',
            'organisation_notes' => 'The association\'s notes',
            'created_at' => 'Booked',
            'confirmed_at' => 'Confirmed',
            'cancelled_at' => 'Cancelled',
            'reminder_sent_at' => 'Reminder sent',
        ],
        'unpublished_event' => 'Unpublished event',
        'untitled_link' => 'Linked, title not available',
        'unnamed_field' => 'Unnamed field',
        'numbered_field' => 'Field ":field"',
        'yes' => 'Yes',
        'no' => 'No',
    ],
];
