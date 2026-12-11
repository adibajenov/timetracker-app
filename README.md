# Omni Time Tracker

A web application for tracking working time. People log hours against projects and activities, managers and admins approve each month, and reports show where the time went.

Built with Laravel 13, Inertia 3, React 19 and TypeScript.

## Features

- **Timesheet:** one page with the entry form, the log of the selected day and a month calendar. Time is entered as hours and minutes, with shortcuts and a Repeat button for quick entry.
- **Roles that combine:** Owner, Admin, Manager (a flag on a project) and User. A person can be an Admin and a Manager at the same time.
- **Month locking and approval:** months older than the previous one are locked for everyone. A Manager or Admin reviews and approves a person's month after it has ended, which locks it.
- **Overtime and alerts:** a confirmation when a day goes above 8 hours, and an email to the project managers when time is added or changed in the previous month.
- **People, projects and activities:** projects with sub-projects, managers and enabled activities, and a central activity catalogue with billable and non-billable defaults.
- **Reports:** group by period, person, project, sub-project or activity, with filters, billable split, a calendar view and decimal hours.
- **Dashboards:** a personal overview, a company overview for the Owner and Admins, and a "My projects" overview for Managers, with a Needs attention list.
- **People pages:** Month approval, Missing time (with reminders) and Long days.
- **Settings and history:** global settings, a Test mode that stops emails from being sent, an outgoing emails page and a read-only audit log.

## Wireframes

Early design sketches of two of the main pages. The finished screens differ in details. All the wireframes are in [`wireframes/`](wireframes/) as plain HTML files you can open in a browser.

![Wireframe of the Timesheet page](screenshots/wireframe-timesheet.png)

![Wireframe of the Report page](screenshots/wireframe-report.png)

## Tech stack

| Area      | Tools                                                                  |
| --------- | ---------------------------------------------------------------------- |
| Backend   | PHP 8.4, Laravel 13, Eloquent, Policies, queued mail, scheduled tasks  |
| Frontend  | Inertia 3, React 19, TypeScript, Tailwind CSS 4, shadcn/ui, Wayfinder  |
| Database  | SQLite by default; MySQL in the Docker stack                           |
| Quality   | PHPUnit, Laravel Pint, Vite+ (`npm run check`), TypeScript type check  |
| Delivery  | Docker (development and production images), GitHub Actions             |

## Getting started

### With Docker

```bash
docker compose up -d --build
docker compose exec app php artisan db:seed   # optional: demo people, projects and time
```

The first start installs the dependencies and can take a few minutes.

- App: http://127.0.0.1:8000
- Mailpit (catches outgoing mail): http://localhost:8025
- MySQL on the host: port 3307

### Without Docker

You need PHP 8.4 or newer, Composer and Node.js 22.

```bash
composer setup                # install, create .env, generate the key, migrate, build the assets
php artisan db:seed           # optional: demo data
composer dev                  # web server, queue worker and Vite together
```

Then open http://localhost:8000.

### Demo accounts

`php artisan db:seed` loads demo data (not in production). Everyone signs in with the password `pass`.

| Role          | Email                      |
| ------------- | -------------------------- |
| Owner         | `owner@timetracker.test`   |
| Admin         | `admin@timetracker.test`   |
| Manager       | `manager@timetracker.test` |
| User          | `user@timetracker.test`    |

More numbered accounts exist (`admin2@`, `manager2@`, `user2@` and so on). A "Manager" is a User with the Manager flag on a project.

## Tests and code quality

```bash
php artisan test --compact    # PHPUnit tests
composer lint                 # fix PHP style with Pint
npm run check                 # format and lint the frontend
npm run types:check           # TypeScript
composer ci:check             # everything the CI runs
```

## Project layout

- `app/` Laravel application code: controllers, policies, services and models
- `resources/js/` React pages and components
- `database/` migrations, factories and seeders
- `tests/` feature and unit tests
- `docker/`, `Dockerfile`, `compose*.yaml` the container setup
- `.github/workflows/` the CI and deploy workflow

## Deployment

The GitHub Actions workflow runs the checks and, for the `demo` branch, deploys by running `deploy.sh` on a server over SSH. The deploy scripts and the production Docker stack (`compose.prod.yaml`, `deploy-docker.sh`) are examples: change the paths, host name and secrets to match your own server.

## Status

Version 1 is the working core. Later versions (Jira file import, CSV export, scheduled notifications and calendar integration) are planned but not built.

## Licence

Released under the [MIT licence](LICENSE).
