<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Models\MonthApproval;
use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Approving and re-opening a person's month. Only months that have ended can be approved.
 */
class MonthApprovals
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * The first day of the month the text names ("2026-09"), or null when it is not a month
     * that has ended.
     */
    public function endedMonth(?string $month): ?CarbonImmutable
    {
        if ($month === null || preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) !== 1) {
            return null;
        }

        $start = CarbonImmutable::createFromFormat('!Y-m', $month);

        return $start->lt(now()->startOfMonth()) ? $start : null;
    }

    public function isApproved(User $person, CarbonImmutable $month): bool
    {
        return MonthApproval::isApproved($person, $month);
    }

    public function approval(User $person, CarbonImmutable $month): ?MonthApproval
    {
        return MonthApproval::query()
            ->where('user_id', $person->getKey())
            ->whereDate('month', $month)
            ->where('approved', true)
            ->with('approver')
            ->first();
    }

    /**
     * A fingerprint of the person's entries in the month. If it differs from the one the
     * approver saw, something changed after they opened the review.
     */
    public function version(User $person, CarbonImmutable $month): string
    {
        return sha1(TimeEntry::query()
            ->where('user_id', $person->getKey())
            ->whereBetween('date', [$month->toDateString(), $month->endOfMonth()->toDateString()])
            ->orderBy('id')
            ->get(['id', 'date', 'project_id', 'activity_id', 'duration_minutes', 'billable', 'notes', 'updated_at'])
            ->toJson());
    }

    /**
     * Approve the month if the entries are still the ones that were reviewed.
     *
     * @throws ValidationException
     */
    public function approve(User $actor, User $person, CarbonImmutable $month, string $version): void
    {
        if ($this->isApproved($person, $month)) {
            return;
        }

        if (! hash_equals($this->version($person, $month), $version)) {
            throw ValidationException::withMessages(['version' => __('This month changed, please review again.')]);
        }

        $self = $actor->is($person);

        DB::transaction(function () use ($actor, $person, $month, $self) {
            $approval = MonthApproval::query()
                ->where('user_id', $person->getKey())
                ->whereDate('month', $month)
                ->first() ?? new MonthApproval(['user_id' => $person->getKey(), 'month' => $month]);

            $approval->fill(['approved' => true, 'approved_by' => $actor->getKey(), 'approved_at' => now()])->save();

            $this->audit->record(
                $actor,
                $self ? AuditAction::MonthApprovedSelf : AuditAction::MonthApproved,
                $approval,
                sprintf('%s · %s', $person->name, $month->format('F Y')),
                ['approved' => false],
                ['approved' => true, 'approved_by' => $actor->name],
                $person,
            );
        });
    }

    /**
     * Re-open an approved month.
     */
    public function unapprove(User $actor, User $person, CarbonImmutable $month): void
    {
        $approval = $this->approval($person, $month);

        if ($approval === null) {
            return;
        }

        $approvedBy = $approval->approver?->name;

        DB::transaction(function () use ($actor, $person, $month, $approval, $approvedBy) {
            $approval->update(['approved' => false, 'approved_by' => null, 'approved_at' => null]);

            $this->audit->record(
                $actor,
                AuditAction::MonthUnapproved,
                $approval,
                sprintf('%s · %s', $person->name, $month->format('F Y')),
                ['approved' => true, 'approved_by' => $approvedBy],
                ['approved' => false],
                $person,
            );
        });
    }
}
