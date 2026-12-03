<?php

declare(strict_types=1);

namespace App\Applications;

/**
 * The stages of an application, in pipeline order.
 */
enum Status: string
{
    case Wishlist = 'wishlist';
    case Applied = 'applied';
    case Assessment = 'assessment';
    case Interview = 'interview';
    case Offer = 'offer';
    case Rejected = 'rejected';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $s): string => $s->value, self::cases());
    }

    public static function rule(): string
    {
        return 'in:' . implode(',', self::values());
    }
}
