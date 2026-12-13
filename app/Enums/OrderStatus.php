<?php

namespace App\Enums;

enum OrderStatus: string
{
    case Pending = 'pending';
    case Preparing = 'preparing';
    case Ready = 'ready';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function canTransitionTo(self $next): bool
    {
        return match ($this) {
            self::Pending => in_array($next, [self::Preparing, self::Cancelled], true),
            self::Preparing => in_array($next, [self::Ready, self::Cancelled], true),
            self::Ready => in_array($next, [self::Completed, self::Cancelled], true),
            self::Completed, self::Cancelled => false,
        };
    }

    public function canBeCancelledByCustomer(): bool
    {
        return $this === self::Pending;
    }
}
