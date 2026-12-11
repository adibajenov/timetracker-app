<?php

namespace App\Models;

use Database\Factories\SettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $key
 * @property string|null $value
 * @property int|null $updated_by
 */
#[Fillable(['key', 'value', 'updated_by'])]
class Setting extends Model
{
    /** @use HasFactory<SettingFactory> */
    use HasFactory;

    public const HIGH_DAILY_HOURS_THRESHOLD = 'high_daily_hours_threshold';

    public const DEFAULT_HIGH_DAILY_HOURS_THRESHOLD = 9;

    public const TEST_MODE = 'test_mode';

    /**
     * @return BelongsTo<User, $this>
     */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Read a setting, falling back to the given default.
     */
    public static function get(string $key, ?string $default = null): ?string
    {
        return static::query()->where('key', $key)->value('value') ?? $default;
    }

    /**
     * Store a setting and remember who changed it.
     */
    public static function put(string $key, string $value, ?User $changedBy = null): static
    {
        return static::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $value, 'updated_by' => $changedBy?->getKey()],
        );
    }

    /**
     * Whether the application is in test mode (off by default).
     */
    public static function testMode(): bool
    {
        return static::get(self::TEST_MODE, '0') === '1';
    }

    /**
     * The number of hours per day above which the Timesheet shows a warning.
     */
    public static function highDailyHoursThreshold(): int
    {
        return (int) static::get(
            self::HIGH_DAILY_HOURS_THRESHOLD,
            (string) self::DEFAULT_HIGH_DAILY_HOURS_THRESHOLD,
        );
    }
}
