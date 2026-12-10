<?php
namespace App\Support;

/** Colour group for a report status, shared by every status pill/badge. */
final class StatusColor
{
    public static function for(?string $status): string
    {
        return match ($status) {
            'Submitted', 'Under Review' => 'status-amber',    // waiting for staff review
            'Verified', 'Assigned', 'In Progress' => 'status-blue', // being worked on
            'Resolved', 'Closed' => 'status-green',            // finished
            'Rejected', 'Exception' => 'status-red',           // problem / could not complete
            default => 'status-grey',
        };
    }
}
