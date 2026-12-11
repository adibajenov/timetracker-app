<?php

namespace App\Notifications;

use App\Models\PreviousMonthChange;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The end-of-day email: who changed whose time in the previous month, and what the entries
 * were before and after. One email per recipient per day, with a section for each edited
 * person and project.
 */
class PreviousMonthEdits extends Notification
{
    /**
     * @param  list<array{person: User, project: Project, changes: list<PreviousMonthChange>}>  $sections
     */
    public function __construct(
        public CarbonInterface $day,
        public array $sections,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $single = count($this->sections) === 1 ? $this->sections[0] : null;

        $message = (new MailMessage)
            ->subject($single !== null
                ? __('Time changed in the previous month: :person on :project', ['person' => $single['person']->name, 'project' => $single['project']->name])
                : __('Time changed in the previous month: :day', ['day' => $this->day->format('j M Y')]))
            ->greeting(__('Hello :name,', ['name' => $notifiable->name]))
            ->line(__('On :day, time was changed in the previous month:', ['day' => $this->day->format('j M Y')]));

        foreach ($this->sections as $section) {
            $message->line(__(':person on :project', ['person' => $section['person']->name, 'project' => $section['project']->name]));

            foreach ($section['changes'] as $change) {
                $message->line($this->describe($change));
            }
        }

        return $message->line(__('These changes are also recorded in the audit log.'));
    }

    private function describe(PreviousMonthChange $change): string
    {
        $editor = $change->editor?->name ?? __('Someone');

        return match ($change->action) {
            PreviousMonthChange::CREATED => __(':editor added: :entry', ['editor' => $editor, 'entry' => $this->entry($change->after)]),
            PreviousMonthChange::DELETED => __(':editor deleted: :entry', ['editor' => $editor, 'entry' => $this->entry($change->before)]),
            default => __(':editor changed: :before → :after', [
                'editor' => $editor,
                'before' => $this->entry($change->before),
                'after' => $this->entry($change->after),
            ]),
        };
    }

    /**
     * @param  array<string, mixed>|null  $entry
     */
    private function entry(?array $entry): string
    {
        if ($entry === null) {
            return '–';
        }

        return sprintf(
            '%s, %s, %s, %dh %02dm, %s%s',
            CarbonImmutable::parse($entry['date'])->format('j M Y'),
            $entry['project'],
            $entry['activity'],
            intdiv((int) $entry['minutes'], 60),
            (int) $entry['minutes'] % 60,
            $entry['billable'] ? 'billable' : 'non-billable',
            filled($entry['notes'] ?? null) ? ', “'.$entry['notes'].'”' : '',
        );
    }
}
