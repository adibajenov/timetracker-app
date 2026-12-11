const {
    Document,
    Packer,
    Paragraph,
    TextRun,
    HeadingLevel,
    Table,
    TableRow,
    TableCell,
    WidthType,
    ShadingType,
    BorderStyle,
    LevelFormat,
    AlignmentType,
    Footer,
    PageNumber,
} = require('docx');
const fs = require('fs');
const BLUE = '1F4E79',
    LIGHT = 'DEEAF6';
const run = (t, o = {}) => new TextRun({ text: t, ...o });
const P = (t, o = {}) =>
    new Paragraph({
        spacing: { after: 120 },
        children: [].concat(typeof t === 'string' ? run(t) : t),
        ...o,
    });
const H1 = (t) =>
    new Paragraph({ heading: HeadingLevel.HEADING_1, children: [run(t)] });
const H2 = (t) =>
    new Paragraph({ heading: HeadingLevel.HEADING_2, children: [run(t)] });
const B = (t, lead) =>
    new Paragraph({
        numbering: { reference: 'bul', level: 0 },
        spacing: { after: 60 },
        children: lead ? [run(lead + ' ', { bold: true }), run(t)] : [run(t)],
    });
const border = { style: BorderStyle.SINGLE, size: 4, color: 'B7C9DB' };
const borders = { top: border, bottom: border, left: border, right: border };
function table(widths, header, rows) {
    const total = widths.reduce((a, b) => a + b, 0);
    const cell = (t, w, hdr) =>
        new TableCell({
            width: { size: w, type: WidthType.DXA },
            borders,
            shading: hdr
                ? { fill: BLUE, type: ShadingType.CLEAR, color: 'auto' }
                : undefined,
            margins: { top: 80, bottom: 80, left: 120, right: 120 },
            children: [
                new Paragraph({
                    children: [
                        run(t, hdr ? { bold: true, color: 'FFFFFF' } : {}),
                    ],
                }),
            ],
        });
    return new Table({
        width: { size: total, type: WidthType.DXA },
        columnWidths: widths,
        rows: [
            new TableRow({
                tableHeader: true,
                children: header.map((h, i) => cell(h, widths[i], true)),
            }),
            ...rows.map(
                (r) =>
                    new TableRow({
                        children: r.map((c, i) => cell(c, widths[i], false)),
                    }),
            ),
        ],
    });
}
const gap = () => new Paragraph({ spacing: { after: 120 }, children: [] });

const c = [
    new Paragraph({
        spacing: { before: 1800, after: 120 },
        children: [
            run('Omni Time Tracker', { size: 56, bold: true, color: BLUE }),
        ],
    }),
    new Paragraph({
        spacing: { after: 240 },
        border: {
            bottom: {
                style: BorderStyle.SINGLE,
                size: 12,
                color: BLUE,
                space: 6,
            },
        },
        children: [],
    }),
    P(
        'This document explains what the Omni Time Tracker will do, who will use it, the rules it follows and when each part will be delivered.',
    ),

    H1('1. What we are building'),
    P(
        'A simple, central place where everyone at Omni records the time they spend on projects. Managers can follow progress, approve each person’s month, and see clear reports on where the time went.',
    ),
    B('People log their hours against projects and activities.'),
    B(
        'Months are locked automatically once they are too old, and can be approved by a manager or an admin.',
    ),
    B(
        'Managers and admins see reports on hours per person, project, activity and period.',
    ),

    H1('2. Who uses it'),
    P(
        'There are four kinds of users. What each person sees and can change depends on their role.',
    ),
    table(
        [1700, 7660],
        ['Role', 'What they can do'],
        [
            [
                'Owner',
                'A single account with full control, including adding and removing people and changing anyone’s role.',
            ],
            [
                'Admin',
                'Sees and manages everything. Can edit their own time and can also add or correct time for other people. Can add people, manage activities and roles, approve or re-open any person’s month (including their own), change global settings and review the history of changes.',
            ],
            [
                'Manager',
                'Works with their own projects and the people on them. Can edit their own time like any user. Can manage those projects, choose which activities they use, approve a person’s month (including their own) and see reports for their projects. Managers cannot add or change other people’s time.',
            ],
            [
                'User',
                'Logs and edits their own time on the projects they are assigned to, and can see their own totals and whether a month has been approved. Every user can also add their own profile picture.',
            ],
        ],
    ),
    gap(),

    H1('3. Main menus'),
    P(
        'The application has five main menus, plus a Settings menu that only the Owner and Admins can see.',
    ),
    B('where people enter and review their time.', 'Timesheet:'),
    B(
        'the list of people (resources), the projects they work on and their status, plus month approval.',
        'People:',
    ),
    B(
        'the projects, their sub-projects, managers and the activities allowed on each.',
        'Projects:',
    ),
    B(
        'the list of kinds of work that time can be recorded against, such as Development or Meetings.',
        'Activities:',
    ),
    B('summaries of time by person, project, activity or period.', 'Report:'),
    B(
        'company-wide options and the history of changes (Owner and Admins only).',
        'Settings:',
    ),

    H1('4. Entering time'),
    P(
        'Each time entry records the date, the project (and sub-project if any), the activity, the amount of time and an optional note.',
    ),
    B(
        'The entry form is always visible at the top of the Timesheet, so there is no pop-up or extra click. The date starts on the current day.',
    ),
    B(
        'As soon as an entry is added, the hours, minutes and notes are cleared while the date, project and activity stay as they were, so the next entry only needs the time.',
    ),
    B(
        'Time is entered as hours and minutes in two separate boxes, for example 1 hour and 30 minutes. There are no start or end times and no decimals.',
    ),
    B(
        'The timesheet can be viewed by day, week or month, with totals shown as hours and minutes (for example 7h 30m).',
    ),
    B(
        'Entries can be edited or deleted. Editing uses the same form at the top of the page.',
    ),
    B(
        'Time must be greater than zero, and the activity must be allowed on the chosen project.',
    ),
    B(
        'If a day adds up to more than 9 hours, the user sees a warning. It is only a reminder and does not stop them from saving. The 9-hour limit can be changed in Settings.',
    ),
    B('Time cannot be added to projects that are inactive or deleted.'),
    B(
        '“Legal Holiday” is a special activity that is available on every project and is never billable.',
    ),

    H1('5. Rules that protect the data'),
    H2('Automatic month locking'),
    P(
        'People can add or edit time only in the current month and the previous month. Anything older is locked automatically.',
    ),
    H2('Month approval'),
    P(
        'A manager of any of the person’s projects, or an admin, can mark a whole month as “approved” for a specific person. Managers and admins can approve their own month. Before approving, the approver reviews a screen that shows all of the person’s entries for that month, with daily subtotals, the month total and a breakdown by project. Once approved, that person can no longer add or change time in that month. Only an admin can re-open an approved month (including their own), and this is recorded in the history. There is no draft or review status: a month is simply either approved or not.',
    ),
    H2('Who can change whose time'),
    B(
        'Everyone (users, managers and admins) can add and change their own time, under the same month rules as everybody else.',
    ),
    B('Admins can also add or change time for anyone else.'),
    B(
        'Managers cannot add or change anyone else’s time, including their own team’s.',
    ),
    H2('Email alert for previous-month changes'),
    P(
        'Whenever someone adds or changes time in the previous month, the managers of the affected projects receive an email saying who made the change and what changed (the person, date, project, activity, and the before and after values). This is the only notification email in the first release. The change is also written to the history log. The application also sends account emails, which are separate: password reset links and the invitation sent to new people.',
    ),
    H2('Missed a month?'),
    P(
        'If someone forgot to add time for the previous month, they should add it on the current day with an “extra time” comment. This is an internal working agreement only and needs nothing special in the application.',
    ),

    H1('6. People, projects and activities'),
    H2('People'),
    B(
        'Each person has a name, email, role, an optional profile picture and a status on each project. One person can work on several projects.',
    ),
    B(
        'Only the Owner and Admins can add new people. There is no self-registration: a new person receives an email invitation with a link to set their password.',
    ),
    B(
        'The list can be grouped by project, searched and filtered. Admins manage everyone; managers see and manage the people on their own projects; users see only their own profile.',
    ),
    B(
        'Only the person themselves can add, change or remove their own profile picture. Nobody else, whatever their role, can edit it.',
    ),
    H2('Projects'),
    B(
        'Projects can have sub-projects (one level deep), managers, assigned people and a set of allowed activities.',
    ),
    B(
        'A project can be marked active or inactive. Inactive projects accept no new time and are hidden from reports, unless time was logged on them in the period being reported (then they appear, still marked inactive).',
    ),
    B(
        'Deleting a project (or sub-project) hides it by default: it disappears from lists and can’t receive new time, but its past time stays in historical reports.',
    ),
    B(
        'If no time has ever been tracked on a project or sub-project, it can also be deleted permanently, after a clear “this cannot be undone” confirmation.',
    ),
    B(
        'Only the Owner and Admins create and delete projects. Managers can add and manage sub-projects on the projects they manage.',
    ),
    H2('Activities'),
    B(
        'A central list of the kinds of work time can be recorded against, with optional sub-activities. Only the Owner and Admins change this list.',
    ),
    B(
        'Admins and the project’s managers choose which activities each project uses. Some activities are always non-billable and cannot be changed; the rest can be set per project.',
    ),
    B(
        'Activities are deactivated, not deleted: an inactive activity accepts no new time but keeps its history. If an activity has never been used it can be deleted permanently.',
    ),
    P(
        'The starting list is: Legal Holiday, Bench, Business Development, Communications (calls, chat, emails, meetings), Development, Design, Estimations, Interviews/Recruitment, Investment, Onboarding, Operations/Reporting, Presales, Project Management, Pro Bono, Testing (QA) and Vacation. Bench, Investment, Presales, Pro Bono and Vacation are non-billable.',
    ),

    H1('7. Settings and history of changes'),
    P(
        'Settings is one page for company-wide options, available only to the Owner and Admins. At first it contains a single option, the daily-hours warning limit (9 hours by default); more options will be added later, such as reminder timing.',
    ),
    P(
        'The history of changes (audit log) records who added, changed or deleted time, who approved or re-opened a month, and changes to people, projects, activities and settings, with the before and after values. It is read-only and visible only to the Owner and Admins.',
    ),

    H1('8. Reports'),
    B(
        'Choose the period with a calendar, a quick option (week, month, quarter, year) or a custom date range.',
    ),
    B(
        'Group results by period, person, project, sub-project or activity, and combine filters such as approval status and billable or non-billable.',
    ),
    B(
        'Reports show time as decimal hours: 1 hour 30 minutes appears as 1.5 hours, and 20 minutes as 0.33 hours. This applies to reports only; people still enter hours and minutes, and timesheets keep showing hours and minutes.',
    ),
    B(
        'Reports include totals, a billable and non-billable breakdown, and sub-projects can be shown separately or rolled up under their parent project.',
    ),
    B(
        'A calendar view shows hours per day; clicking a day shows the entries behind it.',
    ),
    B(
        'Everyone only sees the data they are allowed to see: managers see their own projects, users see their own time.',
    ),

    H1('9. Screens'),
    P('These are the screens in the first release and what each one does.'),
    H2('Signing in and your profile'),
    table(
        [2400, 6960],
        ['Screen', 'What it does'],
        [
            [
                'Login',
                'Sign in with email and password, with an option to stay signed in on that device. A wrong email or password shows one general error, and repeated failed attempts are temporarily blocked. There is no sign-up link; accounts are created by the Owner or an Admin.',
            ],
            [
                'Forgot password',
                'Enter an email to receive a reset link. The same confirmation message is shown whatever is entered, so nobody can find out which emails have accounts. The link works once and expires after 60 minutes.',
            ],
            [
                'Reset password',
                'Opened from the emailed link. Choose a new password (at least 8 characters) and confirm it. New people use the same screen to set their first password from their invitation. An expired or used link offers a way to request a new one.',
            ],
            [
                'My profile',
                'Reached from the user menu. Add, change or remove your optional profile picture (a circle with your initials is shown if there is none), update your name and email (changing the email asks for your current password), and change your password. It also shows your role and projects, which you cannot change here.',
            ],
        ],
    ),
    gap(),
    H2('Timesheet'),
    table(
        [2400, 6960],
        ['Screen', 'What it does'],
        [
            [
                'Timesheet',
                'The home page after signing in. Switch between Day, Week and Month views, move with arrows, jump to Today or pick a date. Each day shows its entries and total, with a warning above the daily hours limit. Each month shows a badge: Open, Approved or Locked, and in approved or locked months nothing can be added, edited or deleted. Admins can pick a person to view and edit their timesheet.',
            ],
            [
                'Add/Edit entry (form at the top of the Timesheet)',
                'Pick the date, project, sub-project, activity and sub-activity, enter hours and minutes and optional notes, and press Add entry. The Billable or Non-billable label is shown automatically. After adding, the form keeps your date, project and activity and clears the time and notes, ready for the next entry. Editing an entry loads it into the same form. When the date is in the previous month, a notice says the project managers will be emailed.',
            ],
        ],
    ),
    gap(),
    H2('People'),
    table(
        [2400, 6960],
        ['Screen', 'What it does'],
        [
            [
                'People list',
                'People grouped by project (sub-projects nested), showing picture, name, email, role, status on the project and a Manager badge. Search by name or email and filter by project, role or status. Owner and Admins see everyone; managers see the people on their projects; users see only their own summary.',
            ],
            [
                'Person details',
                'View and edit a person: name, email, role, and the projects they are assigned to, each with a status and a Manager flag. Admins change everything; managers can only change assignments and status on their own projects. Also shows the month status, a button to send a password setup link and, for the Owner, a button to remove the person (their past time stays in the history).',
            ],
            [
                'Add person',
                'Owner and Admins only. Enter name, email and role, and optionally assign projects. The new person receives an email invitation with a link to set their password.',
            ],
            [
                'Month approval',
                'For managers, Admins and the Owner. Choose a month and see the people in your scope with their totals and status. Open Review to see all of a person’s entries for that month, with daily subtotals, a project breakdown, highlighted long days and a mark on entries changed after the month ended. Then Approve (with a confirmation). Only Admins and the Owner can re-open an approved month.',
            ],
        ],
    ),
    gap(),
    H2('Projects'),
    table(
        [2400, 6960],
        ['Screen', 'What it does'],
        [
            [
                'Projects list',
                'A searchable list of projects with their sub-projects nested, showing status, managers, number of people, sub-projects and activities. Filter by status or manager. Owner and Admins see all projects, managers see the ones they manage, and users see their own projects read-only.',
            ],
            [
                'Project details',
                'The project’s settings in sections: name and active switch, managers (Owner and Admins), people, sub-projects, and the activities enabled for the project (Legal Holiday is always on). Deleting hides the project and keeps its history; “Delete permanently” appears only when no time has ever been tracked on it.',
            ],
            [
                'Add project',
                'Owner and Admins only. Enter the name and optionally managers, people and activities; Legal Holiday is added automatically. Sub-projects are added afterwards on the project’s details page.',
            ],
        ],
    ),
    gap(),
    H2('Activities'),
    table(
        [2400, 6960],
        ['Screen', 'What it does'],
        [
            [
                'Activities list',
                'The central list of activities with their sub-activities, showing whether each is billable, non-billable or set per project, its status and how many projects use it. Owner and Admins can open and change activities; managers and users see it read-only.',
            ],
            [
                'Activity details',
                'Owner and Admins only. Change the name, default billability and active switch, and manage sub-activities. See which projects use the activity. Deactivating hides it from new entries but keeps its history. Legal Holiday is locked: it is always non-billable, always on and cannot be removed.',
            ],
            [
                'Add activity',
                'Owner and Admins only. Enter the name and default billability and optionally sub-activities. A new activity is not available on any project until a manager or Admin enables it on that project.',
            ],
        ],
    ),
    gap(),
    H2('Report'),
    table(
        [2400, 6960],
        ['Screen', 'What it does'],
        [
            ['Report', 'Description to come.'],
            ['Report calendar view', 'Description to come.'],
        ],
    ),
    gap(),
    H2('Settings (Owner and Admins only)'),
    table(
        [2400, 6960],
        ['Screen', 'What it does'],
        [
            [
                'Settings',
                'One simple form for company-wide options. For now it holds the daily-hours warning limit (a whole number from 1 to 24, 9 by default). A change applies to everyone immediately and is recorded in the history. A line shows who last changed the settings and when.',
            ],
            [
                'History of changes',
                'A read-only table of what happened, newest first: when, who, what and the subject, with a Details button showing the values before and after. Filter by date range, person, type of action, or search the text.',
            ],
        ],
    ),
    gap(),
    H2('General pages'),
    table(
        [2400, 6960],
        ['Screen', 'What it does'],
        [
            [
                'Home',
                'Has no content of its own in version 1: signed-in people go straight to the Timesheet, and visitors who are not signed in go to Login. An expired session returns to Login with a message.',
            ],
            [
                '“Not allowed” page',
                'Shown when someone opens a page their role does not permit. It explains this and offers a button back to the Timesheet.',
            ],
            [
                '“Page not found” page',
                'Shown for addresses that do not exist, deleted items, or items the person has no access to. It offers a button back to the Timesheet, or to Login when signed out.',
            ],
        ],
    ),
    gap(),

    H1('10. Delivery roadmap'),
    table(
        [1100, 8260],
        ['Release', 'What it delivers'],
        [
            [
                'Version 1',
                'The core: all five menus and Settings, sign-in and profile, roles, automatic month locking, month approval, reports with calendar view and the email alert for previous-month changes.',
            ],
            [
                'Version 2',
                'Import of time from a Jira file. Right after an import, the person sees their hours for the affected days, weeks and months (for example 42 hours in a 40-hour week) so they can spot duplicates, and can undo the import. Entries in locked or approved months are skipped and listed.',
            ],
            [
                'Version 3',
                'Export of time to a CSV file (spreadsheet), following the same filters and permissions as reports.',
            ],
            [
                'Version 4',
                'More notifications by email and inside the application: reminders to fill in the timesheet, month-end reminders, a Monday summary for managers and notices when a month is approved.',
            ],
            [
                'Version 5',
                'Google Calendar integration, and a direct Jira connection if file import turns out not to be enough.',
            ],
        ],
    ),
    gap(),

    H1('11. How version 1 will be built'),
    P(
        'Version 1 will be built in five steps. Each step is tested before the next begins.',
    ),
    new Paragraph({
        numbering: { reference: 'num', level: 0 },
        children: [
            run(
                'Foundations: sign-in, roles, permissions and the history log.',
            ),
        ],
    }),
    new Paragraph({
        numbering: { reference: 'num', level: 0 },
        children: [run('Activities, projects, people and the Settings page.')],
    }),
    new Paragraph({
        numbering: { reference: 'num', level: 0 },
        children: [
            run(
                'The timesheet, its checks, automatic month locking and admins editing others’ time.',
            ),
        ],
    }),
    new Paragraph({
        numbering: { reference: 'num', level: 0 },
        children: [run('Month approval and the previous-month email alert.')],
    }),
    new Paragraph({
        numbering: { reference: 'num', level: 0 },
        spacing: { after: 120 },
        children: [run('Reports and the calendar view.')],
    }),
    P(
        'Testing covers each role’s permissions, the entry rules, month locking and approval, the email alert and the report totals.',
    ),

    H1('12. Open question'),
    B(
        'For the Jira import (Version 2), we need a sample Jira export file to decide which columns identify the person, project and activity.',
    ),
];

const doc = new Document({
    creator: 'Omni',
    title: 'Omni Time Tracker – Project plan',
    styles: {
        default: { document: { run: { font: 'Calibri', size: 22 } } },
        paragraphStyles: [
            {
                id: 'Heading1',
                name: 'Heading 1',
                basedOn: 'Normal',
                next: 'Normal',
                quickFormat: true,
                run: { size: 32, bold: true, color: BLUE, font: 'Calibri' },
                paragraph: {
                    spacing: { before: 360, after: 140 },
                    outlineLevel: 0,
                    keepNext: true,
                },
            },
            {
                id: 'Heading2',
                name: 'Heading 2',
                basedOn: 'Normal',
                next: 'Normal',
                quickFormat: true,
                run: { size: 26, bold: true, color: '2E75B6', font: 'Calibri' },
                paragraph: {
                    spacing: { before: 240, after: 100 },
                    outlineLevel: 1,
                    keepNext: true,
                },
            },
        ],
    },
    numbering: {
        config: [
            {
                reference: 'bul',
                levels: [
                    {
                        level: 0,
                        format: LevelFormat.BULLET,
                        text: '•',
                        alignment: AlignmentType.LEFT,
                        style: {
                            paragraph: { indent: { left: 720, hanging: 360 } },
                        },
                    },
                ],
            },
            {
                reference: 'num',
                levels: [
                    {
                        level: 0,
                        format: LevelFormat.DECIMAL,
                        text: '%1.',
                        alignment: AlignmentType.LEFT,
                        style: {
                            paragraph: { indent: { left: 720, hanging: 360 } },
                        },
                    },
                ],
            },
        ],
    },
    sections: [
        {
            properties: {
                page: {
                    size: { width: 11906, height: 16838 },
                    margin: {
                        top: 1440,
                        bottom: 1440,
                        left: 1273,
                        right: 1273,
                    },
                },
            },
            footers: {
                default: new Footer({
                    children: [
                        new Paragraph({
                            alignment: AlignmentType.CENTER,
                            children: [
                                run(
                                    'Omni Time Tracker – Project plan   |   Page ',
                                    { size: 18, color: '7F7F7F' },
                                ),
                                new TextRun({
                                    children: [PageNumber.CURRENT],
                                    size: 18,
                                    color: '7F7F7F',
                                }),
                            ],
                        }),
                    ],
                }),
            },
            children: c,
        },
    ],
});
Packer.toBuffer(doc).then((b) =>
    fs.writeFileSync(process.argv[2] || 'docs/Omni_Time_Tracker_Plan.docx', b),
);
