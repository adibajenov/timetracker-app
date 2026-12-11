<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Whether a person's whole month is approved. A missing row means not approved.
 *
 * @property int $id
 * @property int $user_id
 * @property CarbonImmutable $month
 * @property bool $approved
 * @property int|null $approved_by
 * @property Carbon|null $approved_at
 */
#[Fillable(['user_id', 'month', 'approved', 'approved_by', 'approved_at'])]
class MonthApproval extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'approved' => 'boolean',
            'approved_at' => 'datetime',
        ];
    }

    /**
     * The first day of the month, stored as a plain date ("2026-09-01").
     *
     * @return Attribute<CarbonImmutable, string>
     */
    protected function month(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => $value === null ? null : CarbonImmutable::parse($value)->startOfDay(),
            set: fn (mixed $value) => CarbonImmutable::parse($value)->toDateString(),
        );
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by')->withTrashed();
    }

    /**
     * Whether the person's month that contains the given date is approved.
     */
    public static function isApproved(User $person, CarbonInterface $date): bool
    {
        return static::query()
            ->where('user_id', $person->getKey())
            ->whereDate('month', $date->startOfMonth())
            ->where('approved', true)
            ->exists();
    }
}
