<?php

namespace App\Enums;

enum AuditAction: string
{
    case TimeEntryCreated = 'time_entry.created';
    case TimeEntryUpdated = 'time_entry.updated';
    case TimeEntryDeleted = 'time_entry.deleted';
    case MonthApproved = 'month.approved';
    case MonthApprovedSelf = 'month.approved_self';
    case MonthUnapproved = 'month.unapproved';
    case PersonAdded = 'person.added';
    case PersonChanged = 'person.changed';
    case PersonDeleted = 'person.deleted';
    case PersonDeletedPermanently = 'person.deleted_permanently';
    case AssignmentChanged = 'assignment.changed';
    case ProjectAdded = 'project.added';
    case ProjectChanged = 'project.changed';
    case ProjectDeleted = 'project.deleted';
    case ProjectDeletedPermanently = 'project.deleted_permanently';
    case ActivityAdded = 'activity.added';
    case ActivityChanged = 'activity.changed';
    case ActivityDeleted = 'activity.deleted';
    case SettingsChanged = 'settings.changed';
    case DatabaseReset = 'database.reset';

    /**
     * The plain wording shown in the audit log.
     */
    public function label(): string
    {
        return match ($this) {
            self::TimeEntryCreated => 'Time entry added',
            self::TimeEntryUpdated => 'Time entry edited',
            self::TimeEntryDeleted => 'Time entry deleted',
            self::MonthApproved => 'Month approved',
            self::MonthApprovedSelf => 'Month approved (self-approved)',
            self::MonthUnapproved => 'Month un-approved',
            self::PersonAdded => 'Person added',
            self::PersonChanged => 'Person changed',
            self::PersonDeleted => 'Person deleted',
            self::PersonDeletedPermanently => 'Person deleted permanently',
            self::AssignmentChanged => 'Project assignment changed',
            self::ProjectAdded => 'Project added',
            self::ProjectChanged => 'Project changed',
            self::ProjectDeleted => 'Project deleted',
            self::ProjectDeletedPermanently => 'Project deleted permanently',
            self::ActivityAdded => 'Activity added',
            self::ActivityChanged => 'Activity changed',
            self::ActivityDeleted => 'Activity deleted',
            self::SettingsChanged => 'Settings changed',
            self::DatabaseReset => 'Database reset',
        };
    }
}
