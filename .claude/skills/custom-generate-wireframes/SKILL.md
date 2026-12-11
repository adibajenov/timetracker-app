---
name: custom-generate-wireframes
description: Update the static HTML wireframes in wireframes/ so they match the current docs/plan.md (changed pages, new pages, removed pages, sitemap). Use when the user runs /custom-generate-wireframes or asks to refresh, redo or update the wireframes from the plan.
disable-model-invocation: true
---

# Wireframes from the plan

Bring the wireframes in `wireframes/` in line with the current `docs/plan.md`. The plan is the source of truth; the wireframes only show it.

## How the wireframes are built

- One static HTML file per page (for example `wireframes/activities.html`), all sharing `wireframes/css/wireframe.css`. No JavaScript and no build step: forms do not save.
- Every page has the same top bar: the brand, the main menu (Timesheet, People, Report, Projects, Activities, Settings) with `class="active"` on the current area, and the user menu with My profile and Log out. Auth and error pages use the centered layout of `login.html` / `error-403.html` instead.
- The page body sits in `<main class="page">` (`page page-wide` for wide tables): a breadcrumb or `page-head` with the `<h1>` and primary button, then `card` sections, then a final `<div class="note" style="max-width:none">` that starts with "Wireframe notes:" and explains who sees the page, the rules and the states that are not drawn.
- Reuse the existing CSS classes (badges, `table`, `filters`, `field`, `form-actions`, `inline-add`, `switch`, `alert`, `danger-zone` and so on) and copy the markup of a similar existing page rather than inventing new structure. Add to `wireframe.css` only when no existing class fits.
- Use the same realistic sample data across pages (Jane Doe, John Smith, Maria Garcia, Peter Novak; projects Acme Website, Globex Mobile App, Initech Migration, Internal; activities Development, Design, Testing (QA), Legal Holiday, Vacation, Bench) so the pages read as one product.
- `wireframes/sitemap.html` lists every page, grouped by section with who can see it. Each entry links with `target="_blank" rel="noopener"` and has a one-line `<small>` description; sub-pages use `class="sub"`.

## Steps

1. Read `docs/plan.md` in full, especially the "Pages" section, the permissions, and the rules the pages depend on. Never edit the plan from this skill.
2. List `wireframes/` and compare every page in the plan with the existing files: pages whose description changed, pages that are new, and wireframes for pages the plan no longer has (or has renamed). Note decisions that change many pages at once (for example a removed field, a renamed role, a new menu rule) and search all wireframes for them (`grep -rn`).
3. Update the affected wireframes: fields, columns, buttons, badges, permission differences, the error and empty states the plan describes, and the "Wireframe notes". Add new pages by copying the nearest existing page. Delete wireframes for pages that no longer exist, and fix any links that pointed to them.
4. Update `sitemap.html` (new, renamed, removed pages, descriptions, who-can lines) and the main menu links if the menu changed, on every page.
5. Check the result: every `href` between wireframes points to a file that exists, no leftover mentions of removed concepts remain, and the markup is closed properly. Render a few of the changed pages with the pre-installed Playwright (`require('playwright')`, `file://` URLs, full-page screenshots at about 1100px wide) and look at them, plus one page you did not change to confirm the shared CSS still works. Delete the screenshots afterwards (keep them in the scratchpad, not in the repo).
6. Commit the `wireframes/` changes on a new, descriptively named branch (for example `docs/wireframes-refresh`) and push that branch. Do not push to `main` and do not open a pull request unless asked. Use the commit footer from the session's attribution reminder.
7. Tell the user which pages were changed, added and removed, and anything in the plan that was unclear or could not be drawn.

## Content rules

- Show exactly what the plan says; do not invent features, fields or rules. If the plan is silent or ambiguous, draw the simplest reading and mention it in your summary.
- Keep roles consistent with the plan: Owner, Admin and User are roles; Manager is the Manager flag on a project assignment, not a role picked on a form.
- Reports show decimal hours (1.5); timesheets and the month review show hours and minutes (`7h 30m`).
- Pages for later versions (v2 and up) are only drawn if the plan describes them in the Pages section.
- Wireframes are plain and grey-scale in spirit: no real branding, images or colours beyond what `wireframe.css` already uses.

## Do not

- Do not ask whether to regenerate; the user invoking the skill is the request.
- Do not modify `docs/plan.md`, `CLAUDE.md`, the application code or other files outside `wireframes/` (this skill file excepted).
- Do not rewrite pages that already match the plan just to restyle them.
