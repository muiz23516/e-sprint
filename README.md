# e-SPRINT PMO Project Monitoring System — PHP/MySQL v2.5.0

## v2.5.0 — Project Health & Intervention

This release replaces the main Project Control Centre landing experience with **Project Health & Intervention**. The original project progress model remains unchanged: approved task submissions continue to determine actual progress, and approved schedule baselines remain protected. The new module reads existing project records and automatically detects delivery exceptions, including overdue tasks and milestones, blocked tasks, negative schedule variance against an approved baseline, overdue corrective actions, progress submissions waiting for review for more than two days, unresolved high-severity tickets, critical risks and overdue decisions.

Detected exceptions are not automatically treated as confirmed problems. The HOD or assigned PM reviews each detection and either dismisses it with a reason or opens an intervention. Opening an intervention creates a linked corrective action in the existing action register, with a responsible owner, target date, root cause and recovery plan. The action owner updates the action and submits completion through the existing workflow; PM/HOD verifies it. The exception only moves to recovery monitoring after its original source condition is no longer detected, and the PM/HOD must explicitly confirm recovery before closure. This process does not change task completion percentages or approved schedule baselines.

The module is role-aware: HOD sees the portfolio, PM sees projects they manage, and PE sees exceptions/interventions assigned to them. The old `project_control.php` route remains available as the supporting ticket/action/risk/decision register for legacy records and manual ticket creation. The main navigation now opens `project_health.php`.

### Upgrade from v2.4.8

1. Back up the application folder and database.
2. Extract the full v2.5.0 ZIP and merge its `esprint-php-app` contents into the existing application folder. Preserve `config/config.php`, `storage/uploads/` and `storage/profile_photos/`.
3. In phpMyAdmin, select the existing e-SPRINT database and run `database/project_health_migration.sql`. This creates the exception/intervention tracking table and does not delete or rewrite existing project records. The earlier lifecycle and Project Control migrations must already be installed.
4. Restart Apache and refresh the browser using `Ctrl + F5`. Confirm the navigation displays **Project Health**.
5. For scheduled daily monitoring, configure Windows Task Scheduler to run the CLI script once per day (see below). The page also runs a scan when a user opens Project Health, but the scheduled job ensures detection is not dependent on a user visiting the page.

Do not import the full fresh-install `database/esprint.sql` over an existing database.

### Daily monitoring setup (Laragon / Windows Task Scheduler)

Create a daily task with the PHP executable used by Laragon and this argument:

```text
C:\laragon\bin\php\php-8.x.x\php.exe C:\laragon\www\esprint-php-app\cron\project_health_daily.php
```

Use the actual PHP version folder installed in your Laragon environment. Run the task under a Windows account that can access the application folder. You can test it manually in Command Prompt before scheduling it. The script is CLI-only and scans all projects with incomplete delivery records.

### Monitoring rules and controls

- Task is overdue when its planned end date has passed, approved progress is below 100%, and it is not On Hold.
- Task is blocked when its status is Blocked or it has an unresolved linked issue.
- Project schedule variance is detected at 5 percentage points or more behind the approved baseline.
- Milestones and corrective actions are detected after their due dates if they remain incomplete.
- A pending progress submission is flagged after more than two days without review.
- High-severity unlinked issues, critical risks (probability × impact >= 15), and overdue pending decisions are surfaced.
- PM/HOD must review detections; interventions require a root cause, recovery plan, owner and target date.
- Recovery action completion is verified through the existing PM/HOD action verification workflow. Confirming an intervention as recovered requires the source exception to have cleared and the linked action to be verified.

No changes are made automatically to approved progress percentages or schedule baselines.

---

## v2.4.7 — Documents & Evidence interface refinement

This release reduces visual and wording density in the Documents & Evidence module. Section descriptions and repeated helper text are shortened, folder and file labels are simplified, and Grid view uses compact icon actions with accessible titles. Existing folder creation, rename/delete safeguards, document upload, move, preview, filters, export, role access and storage behaviour are retained. No database migration is required for the v2.4.6 to v2.4.7 update.

### Upgrade from v2.4.6

1. Back up the application folder and database.
2. Extract the full v2.4.7 ZIP and merge its `esprint-php-app` contents into the existing application folder.
3. Preserve `config/config.php`, `storage/uploads/` and `storage/profile_photos/`.
4. No database migration is required for this interface update. If upgrading from a version earlier than v2.4.6, follow the earlier migration steps documented below in order.
5. Restart Apache and press `Ctrl + F5`. The sidebar should show `v2.4.7`.

Do not import the fresh-install `database/esprint.sql` into an existing database.

---

## v2.4.6 — Delete project subfolders for all project roles

The Documents & Evidence module now allows HOD, assigned PMs and assigned PEs to delete user-created subfolders within projects they can access. Only empty subfolders can be deleted. A folder containing documents or child folders is protected and must be emptied first. The project-level folder cards are not deletable through this action, and deleting a subfolder never deletes the project or its records. Folder deletion is CSRF-protected, project-access-checked and transactionally locked against concurrent uploads/folder creation. No database migration is required.

### Upgrade from v2.4.5

1. Back up the application folder.
2. Extract the full v2.4.6 ZIP and merge its `esprint-php-app` contents into the existing application folder.
3. Preserve `config/config.php`, `storage/uploads/` and `storage/profile_photos/`.
4. No database migration is required.
5. Restart Apache and press `Ctrl + F5`. The sidebar should show `v2.4.6`.

---


This release improves the Progress Tracking review experience. For HOD and PM users, pending PE task-progress submissions are displayed immediately below the project summary/performance indicators and before the scope list or Gantt timeline. The review queue is therefore visible without scrolling through the full project lifecycle. Existing approve/return actions, CSRF protection, permissions, task calculations and database records are unchanged. The queue is also available in both Scope & Progress and Gantt Timeline views. No database migration is required.

### Upgrade from v2.4.2

1. Back up the application folder.
2. Extract this v2.4.5 ZIP and merge its `esprint-php-app` contents into the existing application folder.
3. Preserve `config/config.php`, `storage/uploads/` and `storage/profile_photos/`.
4. No database migration is required.
5. Restart Apache and press `Ctrl + F5`.

---

## v2.4.1 — nested project document folders

This release extends each project document repository with a true nested folder structure. Users can create folders inside the project root and create further subfolders at any level (maximum 8 levels). Documents can be uploaded directly into a selected folder; the repository shows breadcrumbs, subfolder cards, file-type filters, previews and Grid/List views within the current folder. Existing documents remain in the project root and are not moved or deleted. See `docs/DOCUMENT_SUBFOLDERS.md` for the folder workflow and permissions.

### Repair an existing `Unknown column phase_id` dashboard error

1. Back up the database.
2. In phpMyAdmin, select the configured e-SPRINT database.
3. Run `database/project_performance_phase_id_repair.sql` from this v2.4.5 package. Alternatively, run the complete `database/project_performance_migration.sql` after the lifecycle and Project Control migrations.
4. Merge the v2.4.5 application files and refresh the browser. The application also contains a runtime compatibility fallback, so the dashboard will not crash solely because this snapshot column is still missing.

### Upgrade from v2.4.0

1. Back up the application folder and database.
2. Extract the full v2.4.5 ZIP and merge its `esprint-php-app` contents into `C:\xampp\htdocs\esprint-php-app\`.
3. Preserve `config/config.php`, `storage/uploads/` and `storage/profile_photos/`.
4. In phpMyAdmin, select the configured e-SPRINT database and run `database/document_subfolders_migration.sql`. It creates `document_folders`, adds `documents.folder_id` and its index/foreign key using collation-safe metadata checks. Existing files remain in the project root (`folder_id` is NULL).
5. Restart Apache and press `Ctrl + F5`.

### Upgrade from v2.3.2

1. Back up the application folder and database.
2. Merge the v2.4.5 application files into `C:\xampp\htdocs\esprint-php-app\`, preserving the existing configuration and storage folders.
3. Confirm that the lifecycle and Project Control Centre migrations have already been completed. If they have not, run `project_lifecycle_migration.sql` and `project_control_migration.sql` first (use the collation-safe Project Control migration included in this package if a previous attempt stopped with error #1267).
4. Run `database/project_performance_migration.sql` to bring the database to the v2.4.0 schema.
5. Run `database/document_subfolders_migration.sql` to enable nested folders.
6. Restart Apache and press `Ctrl + F5`.

Do not re-import the full fresh-install schema over an existing database.

Folder creation is available to HOD, PM and PE project members. Only HOD and the assigned PM can rename or delete folders. A folder can only be deleted when it contains no documents and no subfolders.

## 1. Requirements

- XAMPP with Apache and MySQL/MariaDB
- PHP 8.1 or later
- PHP extensions: `pdo_mysql`, `fileinfo`, `mbstring`, `openssl`
- MySQL 8.0+ or MariaDB 10.5+
- Apache `.htaccess` support (`AllowOverride All`)

Recommended PHP upload settings in `php.ini`:

```ini
file_uploads=On
upload_max_filesize=16M
post_max_size=18M
max_file_uploads=20
```

Restart Apache after changing `php.ini`.

## v2.4.0 — portfolio performance upgrade

For an existing v2.3.x installation:

1. Back up the application folder and database.
2. Extract the full v2.4.5 ZIP and merge its `esprint-php-app` contents into `C:\xampp\htdocs\esprint-php-app\`.
3. Preserve `config/config.php`, `storage/uploads/` and `storage/profile_photos/`.
4. In phpMyAdmin, select the configured e-SPRINT database and run `database/project_performance_migration.sql` after the lifecycle and Project Control Centre migrations. It adds the `Blocked` state to project phase/task status enums, adds `phase_id` to approved schedule snapshot rows, and backfills phase membership for existing baselines. The metadata checks use binary comparisons to avoid the collation conflict encountered in some local MySQL/MariaDB installations; existing project/user records are retained.
5. Restart Apache and press `Ctrl + F5`.

The dashboard now compares actual approved weighted progress with planned progress derived from the current approved schedule baseline. Projects without an approved baseline are labelled `Baseline pending` rather than receiving an assumed on-track status. Schedule variance is displayed in percentage points (actual minus planned). The straight-line planned-progress calculation uses Monday-Friday working days and does not exclude public holidays.

When an issue is linked to a task, e-SPRINT marks that task, its parent scope and phase as `Blocked`. Resolving the last open issue linked to that task triggers a status roll-up. The issue cannot be resolved while its corrective actions remain open.

## 2. Install on XAMPP

1. Extract the folder `esprint-php-app` into `C:\xampp\htdocs\`.
2. Start Apache and MySQL in the XAMPP Control Panel.
3. Open `http://localhost/phpmyadmin/`.
4. For a **fresh installation only**, import `esprint-php-app/database/esprint.sql`. It creates `esprint_db`, all application and lifecycle tables, and the sample PMO records.
5. Open `esprint-php-app/config/config.php` and check the database connection values. Defaults are for a local XAMPP setup (`root` with an empty password).
6. Open `http://localhost/esprint-php-app/` and sign in with a demo account below. Demo accounts use a temporary password and must change it at first login.

### Repair / upgrade an existing v2.3.0 installation

1. Back up the application folder and database.
2. Extract this v2.4.5 ZIP and merge its `esprint-php-app` contents into the existing installation.
3. Preserve `config/config.php`, `storage/uploads/` and `storage/profile_photos/`.
4. In phpMyAdmin, select the existing e-SPRINT database and run the corrected `database/project_control_migration.sql` again from the beginning. This is specifically safe for a v2.3.0 migration that stopped at the foreign-key check with MySQL/MariaDB error #1267.
5. Do not drop existing tables and do not import `database/esprint.sql` over an existing database.
6. Restart Apache and refresh the browser with `Ctrl + F5`.

### Upgrade an existing v2.2.2 installation

1. Back up the application folder and database.
2. Extract this v2.4.5 ZIP and merge its `esprint-php-app` contents into your existing application folder (for Laragon, typically `C:\laragon\www\esprint-php-app\`; for XAMPP, typically `C:\xampp\htdocs\esprint-php-app\`).
3. Preserve the existing `config/config.php`, `storage/uploads/` and `storage/profile_photos/` folders and their contents.
4. In phpMyAdmin, select the database configured in `config/config.php` and run `database/project_control_migration.sql` once.
   The migration uses binary comparisons against `information_schema` metadata to avoid MySQL/MariaDB error #1267 (collation conflict). If a previous attempt stopped part-way through, back up the database and run this corrected migration again; its column, index, foreign-key and table checks are designed to be re-runnable.
5. Restart Apache and press `Ctrl + F5`.

### Upgrade an existing v2.2.0–v2.2.1 installation

1. Back up the current application folder and database.
2. Extract the full v2.4.5 ZIP and merge its `esprint-php-app` contents into `C:\xampp\htdocs\esprint-php-app\`.
3. Preserve the existing `config/config.php`, `storage/uploads/` and `storage/profile_photos/` folders and their contents.
4. In phpMyAdmin, select the e-SPRINT database configured in `config/config.php` and run `database/project_control_migration.sql` once. This migration adds the Project Control Centre tables and issue-link fields while preserving existing issues.
5. The v2.2.0 Documents & Evidence workflow does not need a migration; it reuses the existing `documents.notes` and `notifications.message` columns.
6. Restart Apache and press `Ctrl + F5` in the browser.

### Upgrade an existing v2.0.2 installation

1. Back up the current application folder and database first.
2. Extract the full v2.4.5 ZIP. Copy its application files over the existing `C:\xampp\htdocs\esprint-php-app\` folder.
3. Preserve your existing `config/config.php`, `storage/uploads/` and `storage/profile_photos/` folders and their contents. Do not replace the configuration with a blank/default configuration.
4. In phpMyAdmin, select the database configured in `config/config.php` (normally `esprint_db`). Run `database/project_lifecycle_migration.sql` first to add the lifecycle phases, scopes, tasks, dependencies and baselines.
5. If the database has not previously received the profile-picture migration, run `database/profile_photo_migration.sql` once.
6. Run `database/project_control_migration.sql` once to add the Project Control Centre tables and issue-link fields.
7. Confirm that `storage/profile_photos/` and `storage/uploads/` are writable by Apache/PHP.
8. Restart Apache, sign in and press `Ctrl + F5` to refresh cached styles/scripts.

> **Important:** `database/esprint.sql` is a fresh-install script. It drops and recreates tables before inserting sample records. Never import it over a database containing existing PMO data. Existing installations must use the relevant migration scripts only.

### Demo accounts

| Role | Email |
|---|---|
| Head of Department | `aina.rahman@pmo.gov.my` |
| Project Manager | `farid.hakim@pmo.gov.my` |
| Project Executive | `nur.izzah@pmo.gov.my` |
| Project Manager | `daniel.lim@pmo.gov.my` |
| Project Executive | `siti.hajar@pmo.gov.my` |
| Project Executive | `amirul.zaki@pmo.gov.my` |

**Initial temporary password for all demo accounts:** `Sprint@2026`

On first login, users must choose a new password of at least 12 characters. Change the HOD password first, then update the other demo accounts as required.

## 3. Application modules

| Module / page | Purpose |
|---|---|
| Dashboard | Role-specific portfolio overview, project progress, reviews, issues and upcoming dates |
| Projects Register (`projects.php`) | Project master data, ownership, target dates, priority and status |
| Milestones (`milestones.php`) | Named deliverables, owners, due dates and submission/approval |
| Progress Tracking (`progress.php`) | Phase → main scope → task hierarchy, weighted progress submissions, reviews and Gantt timeline |
| Project Health & Intervention (`project_health.php`) | Automatically detects delivery exceptions, supports PM/HOD review, assigns linked recovery actions and verifies recovery. |
| Project Ticket Register (`project_control.php`) | Supporting register for manually reported tickets, legacy actions, risks and decisions. |
| Documents & Evidence (`documents.php`) | Project directory with nested subfolders, per-folder uploads, breadcrumbs, previews, Grid/List layouts, file-type filters and access-controlled downloads |
| Settings (`settings.php`) | HOD staff management, staff onboarding, workspace preferences and personal profile |

The legacy `issues.php` address and `project_control.php` remain available for ticket-register and notification compatibility. The main navigation opens Project Health & Intervention. Other pages include login, password change, project details, search, CSV export and the in-app quick guide.

## 4. Project lifecycle and scope hierarchy

Every project can generate a standard seven-phase IT implementation lifecycle. The generated structure is:

1. **Initiation Phase** — project governance and mobilisation; initial requirements and feasibility.
2. **Planning Phase** — project management planning; requirements planning and baseline.
3. **Analysis & Design Phase** — business and system analysis; solution and technical design.
4. **Development & Configuration Phase** — environment and technical foundation; application development and configuration; integration and technical documentation.
5. **Testing & User Acceptance Phase** — test planning; system testing and defect rectification; user acceptance testing.
6. **Deployment & Go-Live Phase** — deployment readiness; data migration and production deployment; go-live, training and handover.
7. **Maintenance & Support Phase** — hypercare; maintenance operations; maintenance closure and knowledge transfer.

The database hierarchy is `Project → Phase → Main scope → Task / deliverable`. The seven phase names and phase weights are standard in this release. The HOD/PM can add, edit and delete main scopes and tasks, update scope weights and assign task owners. Every task stores a duration in working days, planned dates, actual dates, owner, progress and optional finish-to-start predecessor.

The default lifecycle is an IT project starting point, not a mandatory project plan. PMs must review the prefilled scope/task details, remove irrelevant work, add project-specific deliverables, assign owners and adjust durations before asking the HOD to approve the baseline.


## 5.1 v2.1.1 progress tracking usability fixes

- PE and PM task-submission forms now show the current approved completion for that task only, with clear 0/25/50/75/100 guidance. This is task completion, not project weight or overall project completion.
- The form explains that there is no preset percentage required for a kick-off meeting; users report the actual work completed and supporting evidence. A kick-off task should only be submitted as 100% when the meeting and its agreed records/evidence are complete.
- Gantt bars turn green on hover. Items with 100% approved completion remain green, making completed work easy to identify without hovering. Tooltips include the item, planned dates, completion and status.
- The overall project completion and other users' task completion are not exposed through the PE submission form; it displays only the assigned task's current approved value.

## 5. Kick-off to generated Gantt schedule

There are two ways to trigger schedule generation:

- **Automatic trigger:** create a milestone whose name contains “kick-off” (for example, “Project Kick-off”). When the PM/HOD approves the submitted milestone, e-SPRINT generates the standard lifecycle using the approval date as the recorded kick-off completion date.
- **Manual trigger:** if the kick-off milestone was not entered or was approved before this upgrade, an assigned PM or HOD can open Progress Tracking and record the actual completed kick-off date to generate the lifecycle.

The system creates the seven phases, main scopes, tasks, default owners (assigned PEs where available, otherwise the project manager), suggested durations and serial finish-to-start dependencies. Planned task work starts on the next working day after the recorded kick-off date. The Gantt chart displays the kick-off marker, phases, scopes, tasks, baseline bars, current schedule bars, approved task-completion fill, actual-date markers and a today line when the date is within the chart range.

### Working-day and dependency rules

- Generated durations count Monday to Friday as working days; Saturdays and Sundays are skipped.
- Public holidays are **not** automatically excluded in this release. The PM should review and adjust the forecast around local and organisational holidays.
- Task dates follow simple finish-to-start (FS) dependencies. The form currently supports one predecessor per task. When a predecessor moves later, dependent task dates are recalculated forward.
- The default task sequence is serial to provide a safe initial schedule. PMs can remove or change predecessor links and dates to create a more realistic project schedule.
- The current Gantt is a calendar-week view. It visualises planned/forecast dates, baseline, approved completion and actual date markers; dependency relationships are shown in task details/tooltips rather than routed connector lines.

## 6. Task progress and weighted project completion

Progress is submitted against **task-level work items**, not as an arbitrary increase to the overall project percentage.

1. The assigned PE (or PM for a task they manage) enters the task's total completion percentage, adds remarks and may include an evidence reference.
2. The PM reviews PE submissions. The HOD reviews PM submissions and can also review any project submission.
3. Only an approved submission updates the task's official completion and actual dates.
4. The application recalculates the parent main-scope, phase and overall project completion using the stored weights.

The calculation is weighted hierarchically:

- A main scope's completion is the weighted completion of its child tasks.
- A phase's completion is the weighted completion of its main scopes.
- Overall project completion is the weighted completion of the seven phases.

The default phase weights total 100%. Scope weights are defined relative to the scopes within the same phase; task weights are relative to the tasks within the same scope. The calculation normalises the sibling weights by their total, so their exact total does not distort the weighted average. Template task weights are initially proportional to suggested duration, then can be adjusted by the PM/HOD.

The system prevents a new task submission from reducing an already approved completion value. If a task passes its planned end date and is not complete or on hold, it is displayed as delayed. A returned submission does not affect official progress.

Historical project-level `progress_updates` from before the lifecycle conversion remain in the database and are shown in the Progress Tracking history/export. They are not applied to the new weighted project total once the lifecycle has been generated.

## 7. Schedule baseline and change control

The generated timeline is a draft with **Pending Approval** status. The HOD reviews the scopes, task owners, dates, weights and dependencies and approves the schedule baseline. Approval creates a versioned snapshot of phases, work items and dependencies.

After a baseline is approved, subsequent schedule/structure/weight changes mark the project as **Revisions**. The current schedule remains visible as a forecast, while the previous approved baseline remains available for comparison. The HOD can approve the revised plan to create the next baseline version. Project start and end dates become controlled by the generated schedule; change the forecast from Progress Tracking, not from the Projects Register date fields.

## 8. Roles and permissions

### HOD (system administrator)
- View all project and portfolio records.
- Create/edit projects, assign PMs and PEs, manage staff accounts and workspace defaults.
- Approve milestones, task-progress submissions and project schedule baselines.
- Edit lifecycle scopes/tasks, owners, weights, dates and dependencies across projects.
- Manage issues, documents and project records.

### Project Manager
- View and manage projects where they are the assigned manager.
- Generate a lifecycle after kick-off, review and edit its scopes/tasks, assign work to project members and manage the working schedule.
- Review PE task-progress submissions; submit PM-owned task progress to the HOD.
- Create/manage milestones, issues, documents and supporting records for assigned projects.
- Cannot approve the official schedule baseline; HOD approval is required.

### Project Executive
- View only assigned projects.
- View the project scope hierarchy and generated Gantt schedule.
- Submit total completion for tasks specifically assigned to them, with remarks/evidence reference, for PM review.
- Update assigned milestones, record issues and upload project documents.
- Cannot modify the project hierarchy, approve progress or approve the schedule baseline.

Every state-changing operation is checked server-side. Hiding an interface control is not the only access control.

## 9. Other main workflows

### Staff onboarding
1. HOD opens Settings → User Management → Add Staff.
2. Enters the staff profile and employment information.
3. Selects PM or PE, reporting manager and project assignments.
4. Reviews the account and sets its status.
5. For an active account, the one-time temporary password is displayed for secure sharing. The employee must change it at first login.

There is no SMTP/email-invitation service in this package.

### Milestones and kick-off
HOD/PM create milestones and assign them to project members. The owner submits a milestone for review. When a submitted kick-off milestone is approved, the lifecycle and Gantt schedule are generated automatically, unless the timeline already exists.

### Issues and escalation
Any user with project access may log an issue. PE may update issues they reported or own. PM manages issues for their projects; HOD can manage all issues. PM escalation creates an HOD notification and an audit-log entry.

### Documents and evidence
Documents are checked against the extension/MIME allow-list and the configured size limit. Files are stored with random server filenames under protected `storage/uploads/`; downloads pass through an access-controlled handler. The task progress form also stores an optional evidence reference, while actual files remain in Documents & Evidence.

## 10. Profile pictures (retained from v2.0.2)

HOD, PM and PE can upload/replace their own picture from Settings → My profile. JPG/JPEG, PNG and WEBP up to 2 MB are supported. The HOD sees the staff pictures in the directory. Pictures are stored under `storage/profile_photos/` using random names and served through `profile_photo.php`.

For a database that has not yet received the profile-picture field, run `database/profile_photo_migration.sql` once. Fresh installations already include it in `database/esprint.sql`.

## 11. Database tables

The schema includes the core tables (`users`, `projects`, `project_executives`, `milestones`, `progress_updates`, `issues`, `documents`, `notifications`, `activity_logs`, `system_settings`) and lifecycle tables:

- `project_phases`
- `project_work_items`
- `project_work_item_dependencies`
- `project_scope_progress_submissions`
- `project_schedule_baselines`
- `project_schedule_baseline_items`
- `project_schedule_baseline_dependencies`

`database/esprint.sql` is the complete fresh-install schema. Existing v2.0.2 installations use `database/project_lifecycle_migration.sql` to add the schedule fields and lifecycle tables.

## 12. Database connection settings

Edit `config/config.php`:

```php
'db_host' => '127.0.0.1',
'db_port' => '3306',
'db_name' => 'esprint_db',
'db_user' => 'root',
'db_pass' => '',
```

For a deployed environment, create a dedicated database account with only the required privileges. Do not use the MySQL root account in production.

## 13. Troubleshooting and operational notes

- **Database connection failed:** confirm MySQL is running, `pdo_mysql` is enabled and `config/config.php` points to the correct database.
- **Unknown table/column:** confirm the full schema was imported for a fresh install or both required migration(s) were run for an existing install.
- **Photo upload fails:** enable `fileinfo` and ensure Apache can write to `storage/profile_photos/`.
- **Document upload fails:** increase PHP upload limits and ensure Apache can write to `storage/uploads/`.
- **403 access restricted:** verify the user is assigned to the project and has the required role.
- **Blank/500 page:** inspect Apache/PHP logs. Only enable `display_errors` temporarily on localhost, never on production.
- **Stale layout:** press `Ctrl + F5`; styles and scripts use the current v2.4.7 cache-busting label.
- Existing PM/PE roles remain fixed after account creation. Reassign project teams carefully before transferring project ownership.
- The included PDFs in `docs/` are older v1.9 design/user-guide references; this README and the live PHP pages describe v2.2.2 behaviour.

## 14. Security and production notes

Included controls include password hashing, session ID regeneration, HTTP-only/SameSite session cookies, CSRF tokens, PDO prepared statements, server-side role/project access checks, temporary-password enforcement, upload type/MIME/size validation, protected file storage, access-controlled download/image endpoints and activity logs.

Before organisational/Internet deployment, configure HTTPS, production database credentials, secure backups, email-based account recovery/invitations, server-side rate limiting, malware scanning for uploads, centralised logs, retention policy and a formal security assessment. This is a functional local application build, not a substitute for production security testing.

## 15. Build verification and limitations

The delivered source is checked for PHP syntax, JavaScript syntax, local include references, key lifecycle weight totals, working-day helper behaviour and ZIP integrity. The build environment does not provide the PHP `pdo_mysql` driver or a MySQL/MariaDB server. A live schema import, database-backed approval workflow and XAMPP browser test therefore could not be executed in this environment. Test the migration and end-to-end flows against a backed-up local XAMPP database before entering operational PMO data. See `docs/TEST_REPORT.md`.


## 6. v2.2.0 — Project-folder Documents & Evidence library

The Documents & Evidence module now opens on a project-folder directory based on the projects visible to the signed-in user. Each folder shows its project code, project name, document count and latest upload. Selecting a folder opens a dedicated project repository.

Within a project repository, the latest uploaded document is highlighted above the document list. Users can search by document name, original filename, category or notes, and filter by PDF, Word, Excel/CSV, PowerPoint, image or text file type. The upload form asks the user to select a registered project folder, enter a document name and category, attach the file, and optionally provide notes. The optional note is included in the project-team upload notification, subject to the notification message's 500-character database limit.

The document upload/download storage model and existing role/project access checks are retained. The folder list is based on `visible_projects()`, and each folder route validates that the selected project belongs to the current user's accessible projects. Deleting or uploading a document returns the user to the relevant project folder. The project-folder export action exports only the selected project's documents and includes notes.

No database migration is required for this release; it uses the existing `documents` and `notifications` tables. The existing `notes` and `message` columns are reused.


## 7. v2.2.1 — Global notification feedback

- Replaced the small inline flash banner with a prominent fixed-position notification card shared across signed-in application pages.
- Success messages show a larger animated circular checkmark; successful sign-in receives the title “Signed in successfully” and a personalised welcome detail.
- Error messages use a separate high-contrast alert treatment.
- Toasts can be dismissed manually, dismiss automatically after approximately 6.2 seconds, and pause their timer while hovered or keyboard-focused.
- Added responsive sizing, accessible live-region announcements and reduced-motion support.
- Updated application version display and CSS/JavaScript cache-busting labels to v2.2.1.


## v2.2.2 Documents & Evidence updates
- Each document has a Preview action in grid and list view. PDF, PNG, JPEG, TXT and CSV files open in the in-app preview modal.
- Word, Excel and PowerPoint files open a preview information panel with a download action because local PHP/browser installations do not provide a reliable native Office renderer.
- Switch between Google Drive-style Grid and List layouts. The selected layout is retained while applying search and file-type filters.
- The inline preview endpoint requires authentication and project access and only serves approved inline formats from the protected storage directory.
- No database migration is required.


## 8. v2.2.2 — Document previews and Drive-style layouts
- Grid and List controls are available inside each project folder. Search and file-type filters retain the chosen layout.
- A Preview action is available for the latest document and every document card/list row.
- PDF, JPEG/PNG, TXT and CSV files render in the in-app preview panel. Office documents show a preview information panel with a direct download action; a full Office renderer is not bundled.
- Previews are served through `preview.php`, which checks the signed-in session, project access, approved file extensions and real storage path before streaming inline content.
- No database migration is required for this release.


## Legacy v2.3.1 — Project Control Centre / Project Ticket Register

The former Issue & Follow-up navigation entry originally opened Project Control Centre. In v2.5.0, the primary navigation now opens Project Health & Intervention; this legacy register remains available from its Ticket register link. The old `issues.php` URL remains as a redirect to the Issues & Blockers tab. The centre has six views:

- **Overview:** open issue count, overdue action count, critical risk count, pending decision count and items needing attention.
- **Issues & Blockers:** retain the existing issue records, capture impact area and optionally link an issue to a project task. Issues should be reserved for material problems that require monitoring, a decision, escalation or corrective action; routine conversations do not need to be registered.
- **Action Register:** assign a single owner, priority, start/due date, expected outcome and optional linked issue/task. Owners record progress and update notes. A PE submitting 100% completion moves the action to Pending Verification; the PM/HOD verifies completion. Issues cannot be resolved while linked corrective actions remain incomplete.
- **Risk Register:** record probability and impact from 1 to 5. Risk score is probability × impact. PM/HOD can maintain the mitigation, contingency and review dates. A risk that occurs can be converted to an issue while retaining the risk-to-issue relationship.
- **Decisions & Dependencies:** record approvals or information awaited from clients, agencies, HOD or other stakeholders, including requester, owner, required-by date and impact if delayed. PM/HOD record the decision outcome and note.
- **Communication Log:** record the outcome of important WhatsApp, phone, email or meeting communications. It is not intended to copy full conversations. When a next action is entered, a follow-up action is created automatically; a follow-up date is required so the action can be monitored.

### Role permissions

HOD has portfolio-wide oversight and can manage project control records and verify action completion. The assigned PM can manage records for projects they own, assign corrective action owners and verify PE completion. A PE can log issues, risks and communication outcomes, and update only actions assigned to that PE. A PE cannot approve/verify their own action completion or close a managed issue/risk/decision.

### Proactive alerts

The alert scan identifies open issue follow-ups, actions, risk reviews and pending decisions due within three days, due today or overdue. Notifications are sent to the item owner (when assigned), the project manager and active HOD accounts. The `project_control_alert_log` unique key prevents duplicate notifications for the same item, recipient, alert code and date. Opening Project Control Centre runs a page-open fallback scan.

For a scheduled daily scan on XAMPP, configure Windows Task Scheduler to run:

- **Program:** `C:\xampp\php\php.exe`
- **Arguments:** `C:\xampp\htdocs\esprint-php-app\cron\project_control_daily.php`

The script is CLI-only. It can also be run manually from Command Prompt using the same command. Configure Task Scheduler once per day.

### Database migration

For an existing v2.2.2 database, run `database/project_control_migration.sql` once. It adds the issue impact-area/task-link fields and creates the action, action-update, risk, decision, communication and daily alert-log tables. Existing issue rows are preserved. The full `database/esprint.sql` includes the same module schema for fresh installations. Do not import that full schema over an existing database.

### Operational considerations

Proactive notifications are created when the module is opened and when the scheduled CLI scan runs. If Task Scheduler is not configured, notifications are not guaranteed to be generated at a specific time when nobody opens the application. No WhatsApp/SMS/email integration is bundled; e-SPRINT records communication outcomes and sends in-app notifications. The built-in alert logic is date-based and does not yet include public-holiday calendars or configurable escalation matrices.
