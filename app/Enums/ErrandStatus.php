<?php

namespace App\Enums;

enum ErrandStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Assigned = 'assigned';
    case Ongoing = 'ongoing';
    case Completed = 'completed';
    case Canceled = 'canceled';
    case Failed = 'failed';
}
