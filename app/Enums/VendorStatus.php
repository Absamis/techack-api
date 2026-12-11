<?php

namespace App\Enums;

enum VendorStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Suspended = 'suspended';
    case Rejected = 'rejected';

    /**
     * Get the human-readable denial message for non-approved vendor statuses.
     */
    public function denialMessage(): string
    {
        return match ($this) {
            self::Pending => 'Your vendor account is pending approval.',
            self::Suspended => 'Your vendor account has been suspended.',
            self::Rejected => 'Your vendor application was rejected.',
            self::Approved => 'Your vendor account is active.',
        };
    }
}
