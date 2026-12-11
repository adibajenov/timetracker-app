<?php

namespace App\Support;

use App\Models\MonthApproval;
use App\Models\User;
use Carbon\CarbonInterface;

/**
 * Which dates can hold time. Time can be added or changed in the current and previous month
 * and on future dates up to the end of the second month ahead. Older months are locked for
 * everyone, and an approved month is locked too.
 */
class MonthWindow
{
    public const OPEN = 'open';

    public const APPROVED = 'approved';

    public const LOCKED = 'locked';

    public static function earliest(): CarbonInterface
    {
        return now()->startOfMonth()->subMonth();
    }

    public static function latest(): CarbonInterface
    {
        return now()->addMonths(2)->endOfMonth()->startOfDay();
    }

    /**
     * Open, Approved (the person's month is approved) or Locked (older than the previous month).
     */
    public static function status(User $person, CarbonInterface $date): string
    {
        if ($date->startOfDay()->lt(self::earliest())) {
            return self::LOCKED;
        }

        return MonthApproval::isApproved($person, $date) ? self::APPROVED : self::OPEN;
    }

    /**
     * The reason a date cannot be used, or null when it can.
     */
    public static function problem(User $person, CarbonInterface $date): ?string
    {
        if ($date->startOfDay()->gt(self::latest())) {
            return __('The latest date you can use is :date.', ['date' => self::latest()->format('j M Y')]);
        }

        return match (self::status($person, $date)) {
            self::LOCKED => __('Months older than the previous month are locked, so time can no longer be added or changed in :month.', ['month' => $date->format('F Y')]),
            self::APPROVED => __(':month is approved, so time can no longer be added or changed in it.', ['month' => $date->format('F Y')]),
            default => null,
        };
    }
}
