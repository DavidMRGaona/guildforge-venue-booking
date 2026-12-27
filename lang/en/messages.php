<?php

declare(strict_types=1);

/*
 * The singular of a model stays in lowercase because Filament places it inside sentences
 * ("Delete booking"). The plural is a page title and starts with a capital.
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

    'navigation' => [
        'resources' => 'Spaces',
        'bookings' => 'Bookings',
        'settings' => 'Booking settings',
        'settings_page' => 'Bookings',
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
        'no_public_name' => 'Participant without a public name',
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

    'tabs' => [
        'basic_info' => 'Basic information',
        'schedule' => 'Schedule',
        'booking_fields' => 'Booking fields',
        'all' => 'All',
        'pending' => 'Pending',
        'confirmed' => 'Confirmed',
        'cancelled' => 'Cancelled',
    ],

    'days' => [
        'sunday' => 'Sunday',
        'monday' => 'Monday',
        'tuesday' => 'Tuesday',
        'wednesday' => 'Wednesday',
        'thursday' => 'Thursday',
        'friday' => 'Friday',
        'saturday' => 'Saturday',
    ],

    'actions' => [
        'add_day_schedule' => 'Add day',
        'bulk_add_days' => 'Add several days',
        'confirm' => 'Confirm',
        'reject' => 'Reject',
        'cancel' => 'Cancel',
        'no_show' => 'No-show',
        'delete_resource_bookings' => '{0} This space has no bookings.|{1} Its only booking will be deleted too.|[2,*] Its :count bookings will be deleted too.',
        'delete_resource_upcoming' => '{1} 1 is still to come.|[2,*] :count are still to come.',
        'delete_resource_irreversible' => 'This cannot be undone.',
        'delete_resource_confirmation_check' => 'I understand that the space and all its bookings will be deleted and that this cannot be undone',
    ],

    'filters' => [
        'date_from' => 'From',
        'date_until' => 'Until',
    ],

    'pages' => [
        'create_booking' => 'Create booking',
        'edit_booking' => 'Edit booking',
        'create_resource' => 'Create space',
        'edit_resource' => 'Edit space',
    ],

    'notifications' => [
        'booking_confirmed' => 'Booking confirmed',
        'booking_rejected' => 'Booking rejected',
        'booking_cancelled' => 'Booking cancelled',
        'booking_no_show' => 'Booking marked as a no-show',
        'invalid_transition' => 'Status change not allowed',
        'booking_not_started' => 'Only a booking that has already started can be marked as a no-show',
        'booking_not_ended' => 'Only a booking that has already ended can be completed',
    ],

    // Why the panel refused to create or move a booking
    'panel_refusals' => [
        'account_unavailable' => 'This account is closed. Choose somebody else.',
        'resource_unavailable' => 'This space is not taking bookings right now.',
        'already_started' => 'That time has already started.',
        'slot_unavailable' => 'The time overlaps another booking of the space.',
        'minimum_slots_not_met' => 'The time has fewer consecutive slots than the space requires.',
        'maximum_slots_exceeded' => 'The time has more consecutive slots than the space allows.',
        'slot_outside_schedule' => 'The time does not match the slots of the space.',
        'not_an_hour' => 'Write the time as HH:MM, for example 09:30.',
        'completed_not_ended' => 'This booking is completed: it can only move to a time that has already ended.',
        'no_show_not_started' => 'This booking is marked as a no-show: it can only move to a time that has already started.',
        'booking_busy' => 'Another booking is being processed right now. Try again in a few seconds.',
    ],

    'settings' => [
        'title' => 'Booking settings',
        'sections' => [
            'approval' => 'Approval',
            'limits' => 'Limits',
            'predefined_fields' => 'Predefined fields (default template)',
            'custom_fields' => 'Custom fields (default template)',
            'notifications' => 'Notifications',
            'associations' => 'Linked content',
            'time_block_presets' => 'Predefined time blocks',
            'resource_predefined_fields' => 'Predefined fields',
            'resource_custom_fields' => 'Custom fields',
            'automation' => 'Automation',
        ],
        'public_phone' => [
            'heading' => 'The phone number will be public',
            'description' => 'Anyone who opens a booking in the calendar will see the phone number of whoever made it, even without an account. Choose another visibility if that is not what you want.',
        ],
        'fields' => [
            'approval_mode' => 'Approval mode',
            'max_active_bookings_per_user' => 'Maximum active bookings per user',
            'min_advance_minutes' => 'Minimum notice in minutes',
            'max_future_days' => 'Maximum days ahead',
            'auto_complete_enabled' => 'Complete bookings automatically',
            'auto_complete_enabled_help' => 'Confirmed bookings become "Completed" once the hours set here have passed since their end time. Until then they can be marked as "No-show".',
            'auto_complete_after_hours' => 'Hours after the end to complete them',
            'auto_complete_after_hours_help' => 'Between 0 and 720 hours (30 days).',
            'field_activity_name' => 'Name of the activity',
            'field_num_participants' => 'Number of participants',
            'field_contact_phone' => 'Contact phone',
            'field_notes' => 'Notes',
            'field_required' => 'Required',
            'field_visibility' => 'Visibility',
            'custom_fields' => 'Custom fields',
            'custom_field_key' => 'Key',
            'custom_field_label' => 'Label',
            'custom_field_type' => 'Type',
            'custom_field_required' => 'Required',
            'custom_field_visibility' => 'Visibility',
            'custom_field_options' => 'Options',
            'custom_field_options_help' => 'Only for choice fields. One option per line.',
            'add_custom_field' => 'Add field',
            'notify_on_booking_created' => 'Notify when a booking is created',
            'notify_on_booking_created_help' => 'Tells the administrators and whoever has the permission to manage bookings.',
            'notify_on_booking_received' => 'Say that the booking is waiting for approval',
            'notify_on_booking_received_help' => 'Only when the booking needs approval. If it is confirmed automatically, they get the confirmation email.',
            'notify_on_booking_confirmed' => 'Notify when a booking is confirmed',
            'notify_on_booking_cancelled' => 'Notify when a booking is cancelled',
            'notify_on_booking_rejected' => 'Notify when a booking is rejected',
            'notify_on_booking_moved' => 'Notify when the space, the date or the times of a booking change',
            'notify_on_booking_moved_help' => 'Tells whoever booked when the staff move a pending or confirmed booking from the panel.',
            'notify_on_booking_reminder' => 'Send reminder',
            'reminder_hours_before' => 'Hours before the booking to send the reminder',
            'time_block_presets' => 'Time blocks',
            'time_block_label' => 'Name of the block',
            'time_block_open_time' => 'Opening time',
            'time_block_close_time' => 'Closing time',
            'add_time_block' => 'Add time block',
            'game_tables_enabled' => 'Allow linking to game tables',
            'campaigns_enabled' => 'Allow linking to campaigns',
        ],
    ],

    'widgets' => [
        'today_bookings' => [
            'today_count' => 'Today\'s bookings',
            'today_description' => 'Bookings scheduled for today',
            'pending_count' => 'Waiting for approval',
            'pending_description' => 'Bookings that need approval',
        ],
        'upcoming_bookings' => [
            'title' => 'Upcoming bookings',
            'no_upcoming' => 'There are no upcoming bookings',
        ],
    ],

    'mail_categories' => [
        'section' => 'Venue bookings',
        'my_bookings' => [
            'label' => 'My bookings',
            'description' => 'Notices that your booking has been received, confirmed, rejected, cancelled or changed.',
            'reason' => 'They confirm or change a booking you made.',
        ],
        'reminders' => [
            'label' => 'Booking reminders',
            'description' => 'A notice before a confirmed booking starts.',
        ],
        'management' => [
            'label' => 'Booking management',
            'description' => 'Notice of each new booking to confirm or reject.',
        ],
    ],

    // Notices in the bell: the day is the venue's, as in the emails
    'notices' => [
        'subject_booking' => 'Booking',
        'received' => 'We have received your booking of :resource on :date',
        'confirmed' => 'Your booking of :resource on :date is confirmed',
        'rejected' => 'Your booking of :resource on :date has been rejected',
        'cancelled' => 'Your booking of :resource on :date has been cancelled',
        'moved' => 'We have changed your booking: it is now in :resource on :date',
        'reminder' => 'Reminder: your booking of :resource is on :date',
        'created' => ':user has booked :resource on :date',
        'created_grouped' => 'There are :count new bookings to review',
    ],

    'emails' => [
        'booking_created' => [
            'subject' => 'New booking: :resource, :date',
            'greeting' => 'Hello!',
            'intro' => ':user has made a new booking.',
            'resource' => 'Space',
            'date' => 'Date',
            'time' => 'Time',
            'view_booking' => 'View booking',
        ],
        'booking_received' => [
            'subject' => 'Booking received: :resource, :date',
            'greeting' => 'Hello, :name!',
            'intro' => 'We have received your booking and it is waiting for approval. We will email you when it is confirmed or rejected.',
            'resource' => 'Space',
            'date' => 'Date',
            'time' => 'Time',
            'view_bookings' => 'View my bookings',
        ],
        'booking_confirmed' => [
            'subject' => 'Booking confirmed: :resource, :date',
            'greeting' => 'Hello, :name!',
            'intro' => 'Your booking has been confirmed.',
            'resource' => 'Space',
            'date' => 'Date',
            'time' => 'Time',
            'view_bookings' => 'View my bookings',
        ],
        'booking_cancelled' => [
            'subject' => 'Booking cancelled: :resource, :date',
            'greeting' => 'Hello, :name!',
            'intro' => 'Your booking has been cancelled.',
            'reason' => 'Reason',
            'resource' => 'Space',
            'date' => 'Date',
            'time' => 'Time',
            'view_bookings' => 'View my bookings',
        ],
        'booking_rejected' => [
            'subject' => 'Booking rejected: :resource, :date',
            'greeting' => 'Hello, :name!',
            'intro' => 'Your booking has been rejected.',
            'reason' => 'Reason',
            'resource' => 'Space',
            'date' => 'Date',
            'time' => 'Time',
            'view_bookings' => 'View my bookings',
        ],
        'booking_moved' => [
            'subject' => 'Booking changed: :resource, :date',
            'greeting' => 'Hello, :name!',
            'intro' => 'We have changed your booking. These are the new details:',
            'resource' => 'Space',
            'date' => 'Date',
            'time' => 'Time',
            'before' => 'Before',
            'view_bookings' => 'View my bookings',
        ],
        'booking_reminder' => [
            'subject' => 'Reminder: your booking of :resource, :date',
            'greeting' => 'Hello, :name!',
            'intro' => 'This is a reminder that you have a booking coming up.',
            'resource' => 'Space',
            'date' => 'Date',
            'time' => 'Time',
            'view_bookings' => 'View my bookings',
        ],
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

    'permissions' => [
        'view_any' => 'View bookings',
        'create' => 'Create bookings',
        'cancel_own' => 'Cancel own bookings',
        'cancel_any' => 'Cancel any booking',
        'manage' => 'Manage bookings',
        'settings' => 'Booking settings',
        'settings_page' => 'Bookings',
    ],

    'routes' => [
        'bookings' => 'Bookings',
        'my_bookings' => 'My bookings',
    ],

    'eligibility' => [
        'booking_limit_exceeded' => 'You have reached the maximum of :max active bookings.',
        'too_soon' => 'Bookings must be made at least :minutes minutes in advance.',
        'too_far' => 'Bookings cannot be made more than :days days in advance.',
    ],

    'calendar' => [
        'reserved' => 'Booked',
    ],

    'frontend' => [
        'account_unavailable' => 'Your account is closed and cannot make bookings.',
        'booking_created' => 'Your booking has been created.',
        'booking_cancelled' => 'Your booking has been cancelled.',
        'slot_unavailable' => 'The time you chose is no longer available.',
        'limit_exceeded' => 'You have reached the maximum number of active bookings.',
        'too_soon' => 'Bookings must be made further in advance.',
        'too_far' => 'Bookings cannot be made that far in advance.',
        'booking_not_cancellable' => 'This booking can no longer be cancelled.',
        'booking_cancel_forbidden' => 'You cannot cancel this booking.',
        'minimum_slots_not_met' => 'You must choose at least the minimum number of consecutive slots.',
        'booking_date_in_the_past' => 'Bookings cannot be made for past days.',
        'participants_over_capacity' => 'The number of participants cannot be greater than the capacity of the space (:max).',
        'booking_already_started' => 'That time has already started. Choose a later one.',
        'booking_already_started_cancel' => 'The booking has already started and cannot be cancelled.',
        'slot_outside_schedule' => 'The time you chose does not match the slots of the space. Choose one of the slots available.',
        'maximum_slots_exceeded' => 'You have chosen more consecutive slots than this space allows.',
        'resource_unavailable' => 'This space is not taking bookings right now.',
        'booking_busy' => 'Another booking is being processed right now. Try again in a few seconds.',
    ],

    'profile' => [
        'tab_label' => 'Bookings',
        'upcoming' => 'Upcoming bookings',
        'past' => 'Past bookings',
        'no_bookings' => 'No bookings',
        'no_bookings_description' => 'You have no venue bookings yet.',
        'no_upcoming' => 'You have no upcoming bookings.',
        'load_more' => 'Show :count more',
        'cancel_confirm_title' => 'Cancel the booking?',
        'cancel_confirm_message' => 'This cannot be undone.',
        'cancel_confirm_button' => 'Yes, cancel it',
        'cancel_success' => 'Booking cancelled.',
    ],

    // Activity contract (core#774): what the achievements module reads
    'activity' => [
        'booking_label' => 'Venue bookings',
        'booking_title' => 'Booking of :resource on :date',
    ],

    // The figures of the yearly report (core#1333): fixed names, never made from the data
    'period_totals' => [
        'label' => 'Venue usage',
        'completed_bookings' => 'Completed bookings',
        'days_used' => 'Days with a completed booking',
    ],

    // Server-rendered page metadata (link previews and search engines)
    'seo' => [
        'calendar_title' => 'Venue bookings',
        'my_bookings_title' => 'My bookings',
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
];
