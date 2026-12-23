<?php

declare(strict_types=1);

/*
 * Not everything is translated: a key missing here is shown in the site's fallback language, or as
 * the key itself when that is English too.
 * The singular stays in lowercase because Filament places it inside sentences
 * («Delete booking»); the plural is a page title and starts with a capital.
 */
return [
    'enums' => [
        'booking_status' => [
            'pending' => 'Pending',
            'confirmed' => 'Confirmed',
            'completed' => 'Completed',
            'cancelled' => 'Cancelled',
            'no_show' => 'No-show',
            'rejected' => 'Rejected',
            'expired' => 'Expired',
        ],
        'resource_status' => [
            'active' => 'Active',
            'inactive' => 'Inactive',
            'maintenance' => 'Under maintenance',
        ],
        'field_type' => [
            'text' => 'Text',
            'textarea' => 'Long text',
            'number' => 'Number',
            'select' => 'Choice',
            'toggle' => 'Switch',
        ],
        'field_visibility' => [
            'public' => 'Public',
            'authenticated' => 'Registered users',
            'permission' => 'With permission',
            'admin_only' => 'Administrators only',
        ],
        'approval_mode' => [
            'auto_confirm' => 'Confirmed automatically',
            'require_approval' => 'Needs approval',
        ],
        'scheduling_mode' => [
            'time_slots' => 'Time slots',
            'time_blocks' => 'Time blocks',
        ],
    ],

    'fields' => [
        'activity_name' => 'Name of the activity',
        'num_participants' => 'Number of participants',
        'contact_phone' => 'Contact phone',
        'notes' => 'Notes',
        'game_table' => 'Game table',
        'campaign' => 'Campaign',
        'tournament' => 'Tournament',
        'association_unavailable' => 'No longer available',
        'resource' => 'Space',
        'user' => 'User',
        'user_help' => 'Whoever has the booking can read everything written in it if they ask for a copy of their data. Choosing somebody else empties what was written for the previous person. Write only what holds for the new one.',
        'account_gone' => 'Account closed',
        'name' => 'Name',
        'slug' => 'Slug',
        'description' => 'Description',
        'capacity' => 'Capacity',
        'capacity_help' => 'The most people one booking may bring. If the space asks for the "Number of participants", a larger number is not accepted.',
        'status' => 'Status',
        'sort_order' => 'Order',
        'date' => 'Date',
        'start_time' => 'Start time',
        'end_time' => 'End time',
        'event' => 'Event',
        'admin_notes' => 'Administrator\'s notes',
        'admin_notes_help' => 'Whoever booked can read these notes if they ask for a copy of their data. Do not write other people\'s data here.',
        'texts_erased' => 'The account was erased, and what was written in the booking with it. No new texts are accepted.',
        'notify_owner' => 'Tell them about the change by email',
        'notify_owner_help' => 'Sent only if you change the space, the date or the times of a pending or confirmed booking.',
        'cancellation_reason' => 'Reason for the cancellation',
        'rejection_reason' => 'Reason for the rejection',
        'bookings_count' => 'Bookings',
        'created_at' => 'Created',
        'slot_duration_minutes' => 'Slot length (minutes)',
        'min_consecutive_slots' => 'Minimum consecutive slots',
        'max_consecutive_slots' => 'Maximum consecutive slots',
        'day_schedules' => 'Hours by day',
        'day_of_week' => 'Day of the week',
        'open_time' => 'Opening time',
        'close_time' => 'Closing time',
        'is_enabled' => 'Enabled',
        'time_block_preset' => 'Time block',
        'scheduling_mode' => 'Scheduling mode',
        'block_label' => 'Name of the block',
        'select_day' => 'Choose a day',
    ],

    'settings' => [
        'public_phone' => [
            'heading' => 'The phone number will be public',
            'description' => 'Anyone who opens a booking in the calendar will see the phone number of whoever made it, even without an account. Choose another visibility if that is not what you want.',
        ],
    ],

    'model' => [
        'bookable_resource' => [
            'singular' => 'bookable space',
            'plural' => 'Bookable spaces',
        ],
        'booking' => [
            'singular' => 'booking',
            'plural' => 'Bookings',
        ],
    ],

    // Activity contract (core#774): what the achievements module reads
    'activity' => [
        'booking_label' => 'Venue bookings',
        'booking_title' => 'Booking of :resource on :date',
    ],

    // The space booking an event proposal may ask for (core#581)
    'proposal_request' => [
        'label' => 'Space booking',
        'question' => 'Do you need to book a space?',
        'fields' => [
            'resource' => 'Space',
            'note' => 'Note for the booking',
            'note_help' => 'Optional. Read by whoever manages bookings.',
        ],
        'describe' => [
            'resource' => 'Booking of :resource',
            'with_note' => 'Booking of :resource (note: :note)',
            'unknown_resource' => 'Booking of a space that no longer exists',
        ],
        'warnings' => [
            'no_resource' => 'The space asked for no longer exists: choose another one or untick the request.',
            'resource_unavailable' => ':resource no longer takes bookings: choose another space or untick the request.',
            'multi_day' => 'The event runs from :date to :end_date and the booking of :resource covers a single day: whoever reviews it will have to book by hand.',
            'already_started' => 'The event started on :date at :start: whoever reviews it will have to book by hand, if it is still needed.',
            'outside_schedule' => 'The event hours (:date, :start to :end) do not fit the slots or opening hours of :resource: whoever reviews it will have to book by hand.',
            'slot_taken' => ':resource is already taken on :date between :start and :end: choose another space or other dates.',
        ],
        'refusals' => [
            'no_resource' => 'The space asked for no longer exists. Choose another one or untick the request.',
            'no_author' => 'The proposal has no author: untick the request and book by hand in the panel.',
            'multi_day' => 'The event lasts more than one day: untick the request and book by hand in the panel.',
            'already_booked' => 'The event already has a booking of :resource.',
            'slot_taken' => ':resource is already taken on :date between :start and :end. Choose another space or untick the request and book it by hand.',
            'outside_schedule' => 'The event hours (:date, :start to :end) do not fit the slots of :resource. Untick the request and book by hand in the panel.',
            'resource_unavailable' => ':resource no longer takes bookings. Choose another space or untick the request.',
            'already_started' => 'The event has already started: untick the request and, if still needed, book by hand in the panel.',
            'busy' => 'Another booking of :resource is being saved. Try again in a few seconds.',
        ],
    ],

    'emails' => [
        'editable' => [
            'booking_received' => [
                'label' => 'Booking received',
                'description' => 'To whoever booked, when their booking waits for approval.',
            ],
            'booking_confirmed' => [
                'label' => 'Booking confirmed',
                'description' => 'To whoever booked, when their booking is confirmed.',
            ],
            'booking_moved' => [
                'label' => 'Booking changed',
                'description' => 'To whoever booked, when the staff change the space, the day or the times of their booking.',
            ],
            'booking_reminder' => [
                'label' => 'Booking reminder',
                'description' => 'To whoever booked, a few hours before their booking starts.',
            ],
            'booking_rejected' => [
                'label' => 'Booking rejected',
                'description' => 'To whoever booked, when the staff reject their pending booking.',
            ],
            'booking_cancelled' => [
                'label' => 'Booking cancelled',
                'description' => 'To whoever booked, when their booking is cancelled.',
            ],
            'placeholders' => [
                'name' => 'Name of whoever booked',
                'site' => 'Site name',
                'resource' => 'Space',
                'date' => 'Booking date',
                'start_time' => 'Start time',
                'end_time' => 'End time',
                'bookings_url' => 'Link to "My bookings"',
                'previous_resource' => 'Previous space',
                'previous_date' => 'Previous date',
                'previous_start_time' => 'Previous start time',
                'previous_end_time' => 'Previous end time',
                'reason' => 'Reason',
            ],
            'sample' => [
                'name' => 'Ana',
                'resource' => 'Main room',
                'previous_resource' => 'Small room',
                'reason' => 'The venue is closed that day.',
            ],
        ],
    ],
];
