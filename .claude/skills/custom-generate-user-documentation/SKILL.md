---
name: custom-generate-user-documentation
description: Regenerate the non-technical Word overview of the Omni Time Tracker plan (docs/Omni_Time_Tracker_Plan.docx) from docs/plan.md. Use when the user runs /custom-generate-user-documentation or asks to generate, redo or refresh the Word document of the plan.
disable-model-invocation: true
---

# Word overview of the plan

Rebuild `docs/Omni_Time_Tracker_Plan.docx` from the current `docs/plan.md`, rewritten for non-technical readers.

## Steps

1. Read `docs/plan.md` in full. It is the source of truth; never edit it from this skill.
2. Load the `anthropic-skills:docx` skill (docx-js is preinstalled; do not `npm install`).
3. Copy `references/template.js` to your scratchpad directory and rewrite its `c` content array from the plan. Keep its helpers and styling (A4, Calibri, blue headings, header-row tables, bullet and numbered lists, page-number footer). Run it with `node <script> docs/Omni_Time_Tracker_Plan.docx`. If `require('docx')` fails, retry with `NODE_PATH=$(npm root -g)`.
4. Render to check the layout: `python <docx skill>/scripts/office/soffice.py --headless --convert-to pdf`, then `pdftoppm -jpeg -r 50`, and look at several pages, especially the tables.
5. Send the file to the user with SendUserFile.
6. Commit `docs/Omni_Time_Tracker_Plan.docx` on a new, descriptively named branch (for example `docs/word-overview-update`) and push that branch. Do not push to `main` and do not open a pull request unless asked. Use the commit footer from the session's attribution reminder.

## Content rules

- Audience: non-technical stakeholders. No database tables, column names, code names, framework or tool names (Laravel, Policies, PHPUnit, Mailable, etc.), and no HTTP codes beyond plain wording such as "Not allowed" page.
- Do not add a subtitle line under the title, and do not state who the document is written for.
- Keep the plan's decisions exactly; rephrase, do not reinterpret. If the plan has a new decision, reflect it.
- Structure (extend as the plan grows): what we are building; who uses it (roles table); main menus; entering time; rules that protect the data (month locking, approval with review, who can change whose time, previous-month email alert, missed month note); people, projects and activities; settings and history of changes; reports; screens; delivery roadmap (v1 to v5); how version 1 will be built; open questions.
- Screens section: one table per area (Screen | What it does) with a short plain-language description for every page that has one in the plan. For pages the plan lists by name only, write "Description to come."
- Reports show decimal hours (1.5 hours); timesheets show hours and minutes. Keep that distinction wherever durations are mentioned.
- Open questions come from the plan's "Open items" section.

## Do not

- Do not ask whether to regenerate; the user invoking the skill is the request.
- Do not modify `docs/plan.md`, `CLAUDE.md` or other files.
