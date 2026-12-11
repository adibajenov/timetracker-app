<?php

namespace App\Http\Controllers;

use App\Models\OutgoingEmail;
use App\Services\OutgoingEmailSender;
use App\Support\PerPage;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Read-only list and preview of the emails written to the outbox.
 */
class OutgoingEmailController extends Controller
{
    /**
     * Months back the list starts by default.
     */
    private const DEFAULT_MONTHS = 2;

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', OutgoingEmail::class);

        $input = $request->validate([
            'to' => ['nullable', 'string', 'max:255'],
            'subject' => ['nullable', 'string', 'max:255'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $filters = [
            'to' => trim((string) ($input['to'] ?? '')),
            'subject' => trim((string) ($input['subject'] ?? '')),
            'from' => $input['from'] ?? now()->subMonthsNoOverflow(self::DEFAULT_MONTHS)->toDateString(),
            'until' => $input['until'] ?? now()->toDateString(),
        ];

        $perPage = PerPage::fromRequest($request);

        $recipients = DB::getDriverName() === 'pgsql' ? 'to_email::text' : 'to_email';

        $emails = OutgoingEmail::query()
            ->when($filters['to'] !== '', fn ($query) => $query->whereRaw("lower($recipients) like ? escape '!'", [$this->contains($filters['to'])]))
            ->when($filters['subject'] !== '', fn ($query) => $query->whereRaw("lower(subject) like ? escape '!'", [$this->contains($filters['subject'])]))
            ->where('created_at', '>=', CarbonImmutable::parse($filters['from'])->startOfDay())
            ->where('created_at', '<=', CarbonImmutable::parse($filters['until'])->endOfDay())
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        return Inertia::render('outgoing-emails/index', [
            'filters' => $filters,
            'emails' => $emails->getCollection()->map(fn (OutgoingEmail $email) => [
                'id' => $email->getKey(),
                'created' => $email->created_at->format('j M Y, H:i'),
                'to' => implode(', ', $email->to_email),
                'subject' => $email->subject,
                'status' => $this->status($email),
                'errors' => $email->error_count,
            ])->all(),
            'pagination' => [
                'from' => $emails->firstItem() ?? 0,
                'to' => $emails->lastItem() ?? 0,
                'total' => $emails->total(),
                'perPage' => $perPage,
                'perPageOptions' => PerPage::OPTIONS,
                'previousUrl' => $emails->previousPageUrl(),
                'nextUrl' => $emails->nextPageUrl(),
            ],
        ]);
    }

    public function show(OutgoingEmail $outgoingEmail): Response
    {
        Gate::authorize('view', $outgoingEmail);

        return Inertia::render('outgoing-emails/show', [
            'email' => [
                'subject' => $outgoingEmail->subject,
                'created' => $outgoingEmail->created_at->format('j M Y, H:i'),
                'to' => implode(', ', $outgoingEmail->to_email),
                'cc' => $outgoingEmail->cc ? implode(', ', $outgoingEmail->cc) : null,
                'bcc' => $outgoingEmail->bcc ? implode(', ', $outgoingEmail->bcc) : null,
                'status' => $this->status($outgoingEmail),
                'errors' => $outgoingEmail->error_count,
                'errorDetails' => $outgoingEmail->error_details,
                'html' => $outgoingEmail->html_body,
            ],
        ]);
    }

    /**
     * A lower-case LIKE pattern that finds the text anywhere (%text%); the characters that
     * mean something in LIKE are matched literally, with "!" as the escape character.
     */
    private function contains(string $text): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($text)).'%';
    }

    /**
     * Sent, Pending, Retrying (failed, will be tried again) or Failed (given up).
     */
    private function status(OutgoingEmail $email): string
    {
        return match (true) {
            $email->sent => 'sent',
            $email->error_count >= OutgoingEmailSender::MAX_ERRORS => 'failed',
            $email->error_count > 0 => 'retrying',
            default => 'pending',
        };
    }
}
