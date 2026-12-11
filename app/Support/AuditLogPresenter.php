<?php

namespace App\Support;

use App\Enums\Billability;
use App\Models\AuditLog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Turns the stored before/after values of an audit log entry into rows a person can read.
 */
class AuditLogPresenter
{
    /**
     * Plain labels for the stored keys; other keys fall back to a readable form of the key.
     *
     * @var array<string, string>
     */
    private const LABELS = [
        'minutes' => 'Time',
        'billable' => 'Billing',
        'default_billability' => 'Default billability',
        'is_active' => 'Active',
        'high_daily_hours_threshold' => 'High daily hours warning',
    ];

    /**
     * One row per field: its label and the value before and after. A side is null when
     * the entry has no values for it (nothing before a create, nothing after a delete).
     *
     * @return list<array{label: string, before: string|null, after: string|null, changed: bool}>
     */
    public function rows(AuditLog $log): array
    {
        $keys = array_keys(($log->after ?? []) + ($log->before ?? []));

        return array_map(function (string $key) use ($log): array {
            $before = $log->before !== null ? $this->format($key, $log->before[$key] ?? null) : null;
            $after = $log->after !== null ? $this->format($key, $log->after[$key] ?? null) : null;

            return [
                'label' => self::LABELS[$key] ?? Str::headline($key),
                'before' => $before,
                'after' => $after,
                'changed' => $before !== null && $after !== null && $before !== $after,
            ];
        }, $keys);
    }

    public function format(string $key, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '–';
        }

        if ($key === 'minutes' && is_numeric($value)) {
            return sprintf('%dh %02dm', intdiv((int) $value, 60), (int) $value % 60);
        }

        if ($key === 'billable') {
            return $value ? 'Billable' : 'Non-billable';
        }

        if ($key === 'default_billability' && Billability::tryFrom((string) $value) !== null) {
            return Billability::from($value)->label();
        }

        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        if (is_array($value)) {
            return implode(', ', array_map(fn ($item) => is_scalar($item) ? (string) $item : json_encode($item), $value));
        }

        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            return CarbonImmutable::parse($value)->format('j M Y');
        }

        return (string) $value;
    }
}
