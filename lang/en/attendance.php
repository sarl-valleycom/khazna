<?php

return [

    'errors' => [
        'inactive' => 'Your employee record is deactivated. Nothing was recorded.',
        'no_open_session' => 'You have no open session.',
        'already_checked_in' => 'You are already checked in since :time.',
        'already_away' => 'You are already away since :time.',
        'not_away' => 'You are not away.',
        'reason_required' => 'A reason is required.',
        'session_not_found' => 'That session was not found.',
        'not_closed' => 'You can only correct a closed session.',
        'invalid_end_time' => 'The end time must be after the start time and not in the future.',
        'invalid_time_format' => 'Use HH:MM in Algiers time.',
        'overlaps_another_session' => 'Those times overlap another of your sessions.',
        'break_outside_session' => 'A break must be between your check-in at :start and your check-out at :end.',
        'breaks_overlap' => 'The break from :time overlaps another break.',
        'fix_too_old' => 'You can only fix sessions from the last :days days. Ask the owner.',
        'fix_unchanged' => 'Those are already the recorded times.',
        'not_checked_out' => 'Check out before writing your report.',
        'report_required' => 'Write what you did today.',
        'report_already_saved' => 'This session already has a report. Ask the owner to change it.',
        'report_too_old' => 'It is too late to add a report to this session. Ask the owner.',
        'invalid_code' => 'That code is not right. Check it with the owner.',
        'too_many_attempts' => 'Too many wrong codes. Wait a few minutes and try again.',
        'code_entry_paused' => 'Code entry is paused after too many wrong codes. Ask the owner to resume it.',
        'session_expired' => 'Enter your code again.',
    ],

    'replies' => [
        'checked_in' => 'Checked in at :time.',
        'welcome_back' => 'Welcome back at :time.',
        'break_started' => 'Break started at :time.',
        'checked_out' => 'Checked out at :time. Worked :total today.',
        'correction_applied' => 'End time corrected to :time. Thank you.',
        'correction_pending' => 'Thanks. Your correction is waiting for the owner to approve.',
        'fix_applied' => 'Times changed to :start - :end. Thank you.',
        'report_saved' => 'Thanks, your report is saved.',
    ],

];
