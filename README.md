# Approval & Review Portal

A generic multi-level approval portal for Laravel 13 (PHP 8.3). Any request (expense, leave, content publish, purchase) walks an ordered approval chain one step at a time, with comments, numbered versions, delegation and a full timeline.

## What it does

- **Request types with chains.** Each type defines its own fields and an ordered list of approval steps. Admins edit the chain; requests already in review keep the chain they started with (each version snapshots its steps).
- **One step at a time.** Only the current step's approver can act. Approving an out-of-order step is refused. Decisions run in a transaction on a locked row, so a double click cannot approve twice.
- **Approve, reject, request changes.** Reject and request-changes need a comment. Both send the request back to the submitter.
- **Versions.** The submitter revises and resubmits as a new numbered version. Old versions and their step decisions are kept, with a side-by-side compare page and a stored list of changed fields. A request with no real change cannot be resubmitted. After a change request the chain resumes at the step that asked; after a rejection it restarts at step 1.
- **Delegation.** An approver delegates pending approvals to someone for a date range. While active, the delegate can act and the original approver is blocked. The history shows who acted on behalf of whom, and the delegation start and end appear on every request it affects.
- **Timeline and inbox.** Every action is recorded with actor, time and comment. "Waiting on me" shows exactly the requests whose current step is yours (or delegated to you).
- **Waiting too long.** Each type has a limit in hours. `php artisan approvals:flag-overdue` (scheduled every 15 minutes) flags stalled requests once, logs it, and notifies the approver and any active delegate. The clock restarts at each step.

## Setup

```
composer install
cp .env.example .env && php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan serve
```

Demo accounts (password `password`): `admin@approvals.test`, `sara@approvals.test`, `omar@approvals.test`, `layla@approvals.test`, `nour@approvals.test`, `mona@approvals.test`, `youssef@approvals.test`, `hana@approvals.test`.

Run the scheduler with `php artisan schedule:work` (or a cron entry for `schedule:run`). Migrations use only portable column types and run on MySQL as well as SQLite.

## Structure

- `app/Services/RequestWorkflow.php` submit, decide, resubmit, withdraw
- `app/Services/DelegationService.php`, `ApproverResolver.php` delegation rules
- `app/Services/OverdueFlagger.php`, `VersionDiffer.php`, `Notifier.php`
- `app/Policies`, `app/Http/Requests` authorization and validation (request fields are validated from the type definition)
- `tests/Feature` workflow, delegation, inbox, overdue and page tests

## Tests

```
php artisan test
```
