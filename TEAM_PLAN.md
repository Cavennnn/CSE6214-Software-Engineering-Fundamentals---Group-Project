# FoodLoop team task plan

## Status on 29 December 2026

| State | Tasks |
| --- | --- |
| Done and covered by `tests/run.php` | T03, T04, T05, T06, T07, T08, T09, T13 |
| Partly done | T01 (branch protection is still to be set on GitHub), T18 (README updated; the report is not) |
| Needs a team decision | T11 (points policy), T12 (administrator access), then T14 |
| Needs people and devices | T10 (real phones), T16 (browsers and accessibility), T17 (backup and restore) |
| Not started | T15 (concurrency and performance) |
| Not needed for now | T02 (only useful if several people will edit the large files at once) |

**Existing databases must be upgraded:** back up, then run `php database/migrate.php`.

## Workflow

Feature branch → develop → commit → push → pull request → code review → merge into `develop` → integration testing → release into `main`.

Branch from the latest `develop` and open pull requests with base `develop`. This replaces the `main` instructions in the README until T01 updates it.

```bash
git switch develop
git pull origin develop
git switch -c feature/T06-cancel-expiry
# work and test
git add <changed files>
git commit -m "T06: short description"
git push -u origin feature/T06-cancel-expiry
```

Never commit local database settings, keys, certificates or report files. Stage files by name.

## Roles

| Role | Area | Tasks |
| --- | --- | --- |
| Lead (integrator) | Repository, database, tests, review, release | T01-T04, T18, T19 |
| Member A | Student journey | T06, T07, T08, T16 |
| Member B | Provider journey and hardening | T05, T09, T10, T11, T15 |
| Member C | Coordinator and admin | T12, T13, T14, T17 |

## Tasks

P0 blocks other work, P1 is needed before release, P2 should be done, P3 is optional. Size is S, M or L.

| ID | Task | Owner | Priority | Size | Depends on |
| --- | --- | --- | --- | --- | --- |
| T01 | Repository setup and branch rules | Lead | P0 | S | - |
| T02 | Split the large shared files | Lead | P0 | M | T01 |
| T03 | Automated smoke tests | Lead | P0 | M | T02 |
| T04 | Migration order and setup guide | Lead | P1 | S | T01 |
| T05 | Sign-in and error handling hardening | B | P1 | M | T02 |
| T06 | Cancellation and reservation expiry | A | P1 | L | T02 |
| T07 | Student notifications | A | P1 | S | T06 |
| T08 | Account status rules for listings | A | P1 | S | T02 |
| T09 | Listing editing rules | B | P1 | M | T02 |
| T10 | QR testing on real devices | B | P1 | S | - |
| T11 | Points policy | B | P3 | S | Team decision |
| T12 | Administrator access | C | P1 | M | T02, team decision |
| T13 | Demand forecast | C | P2 | S | T02 |
| T14 | Redistribute unclaimed listings | C | P2 | L | T06, T12 |
| T15 | Concurrency and performance tests | B | P2 | M | T06, T09 |
| T16 | Mobile, browser and accessibility tests | A | P2 | M | Feature tasks |
| T17 | Backup, restore and coordinator tests | C | P2 | S | T14 |
| T18 | Report and documentation update | All | P1 | M | Feature tasks |
| T19 | Final integration and release | Lead | P0 | M | All |

## Task details

File names are the current ones; after T02 each tab and action group has its own file.

| ID | Files | Deliverable and acceptance | Testing |
| --- | --- | --- | --- |
| T01 | `.gitignore`, `README.md`, GitHub settings | Protected `main` and `develop`, PR template, README targets `develop` | Direct push is refused |
| T02 | `app/views/dashboard.php`, `app/controllers/` | One file per tab and feature group, no behaviour change | Every tab and form for all roles |
| T03 | `tests/`, `composer.json` | One command checks the main flows on a test database | A deliberately broken rule fails |
| T04 | `database/migrations/`, `README.md` | Numbered migrations; new install and upgrade give the same tables | Run both paths and compare |
| T05 | Sign-in and listing actions, `public/index.php` | Input limits and friendly error handling, to the Lead's private checklist | Invalid and oversized input |
| T06 | Cancel action, expiry function, pickups tab, schema | Cancel cutoff at pickup start, archived listings stay archived, expired status and notice | Before and after pickup start and expiry |
| T07 | Reserve and cancel actions | One notice to the student per event | Check both accounts |
| T08 | Reserve action, student listing queries | Listings follow the provider's account status, to the Lead's private checklist | Change status and retest |
| T09 | Listing save action, listings tab | Corrections allowed after pickup starts, sold-out restock, no lost updates | Edit while reserving |
| T10 | `public/assets/js/app.js`, collection tab | Collection works on Android and iPhone, code entry as fallback | Clear, blurred and wrong images |
| T11 | Collection action, provider home | Agreed points rule shown; totals match reward records | Collect, retry, compare |
| T12 | Role checks, role navigation | Admin rights match the requirements, or requirements are revised | Each action with each role |
| T13 | Forecast query and tab | Sums quantities; shows formula, period and "No estimate available" | Hand calculation, no history |
| T14 | Distribution actions and tab, schema | Only unreserved, eligible portions move; stock never negative | Over-transfer, expired, cancel |
| T15 | `tests/` | No overselling; 95% of pages within 3 s with 1,000 listings | Parallel requests on Apache |
| T16 | `style.css`, views | Core flows work in three browsers, at 360 px and by keyboard | Checklist and accessibility audit |
| T17 | `tests/`, `README.md` | Restored database keeps reservations, reports and feedback | Restore to empty server |
| T18 | Reports (kept outside the repository), `README.md` | Requirements, ERD and test evidence match the app | Second member traces requirements |
| T19 | All | `develop` merged to `main` and tagged | Clean setup on a second computer |

## Coordination

- T05, T06 and T14 change the schema: the Lead assigns migration numbers and merges them one at a time.
- Merge order: T06 before T07 and T14; T12 before T14.
- A and B agree listing rules before T08 and T09.
- Run T16 after feature screens are merged, because `style.css` is shared.
