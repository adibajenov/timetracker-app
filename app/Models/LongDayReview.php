<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\LongDayReviewFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A person's long day (above the overtime limit) that someone checked and marked as correct. It
 * only counts while the day's total is still the stored number of minutes.
 *
 * @property int $id
 * @property int $user_id
 * @property CarbonImmutable $date
 * @property int $minutes
 * @property int|null $reviewed_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['user_id', 'date', 'minutes', 'reviewed_by'])]
class LongDayReview extends Model
{
    /** @use HasFactory<LongDayReviewFactory> */
    use HasFactory;

    /**
     * The day, stored as a plain date ("2026-11-03").
     *
     * @return Attribute<CarbonImmutable, string>
     */
    protected function date(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => $value === null ? null : CarbonImmutable::parse($value)->startOfDay(),
            set: fn (mixed $value) => CarbonImmutable::parse($value)->toDateString(),
        );
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by')->withTrashed();
    }
}
