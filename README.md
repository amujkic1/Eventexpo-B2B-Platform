# EventExpo B2B Core

WordPress plugin for company accounts, administrator-managed events, event
registrations and B2B meetings. Historical registrations remain available to
administrators.

## Current behavior

- Ultimate Member handles company-account signup, login and password reset. The
  signup form follows PRD §4.2: company details (including a unique company ID /
  tax number) and the representative's details. Accounts get the `company` role,
  must verify their email and receive administrator approval before logging in
  with their business email. The registration hook creates the company from every
  signup field.
- Company users can edit their own profile, products and services, business
  activities and logo. Companies land on Events after login; My company offers
  a retry if the company profile could not be created.
- Only administrators (`manage_options`) can create or edit events, in WordPress
  Admin with the classic editor. Events carry the PRD §4.4 data: short
  description, start and end date and time (site time zone), format, location
  (required unless online), registration deadline, optional maximum number of
  companies, and in-person/online B2B meeting switches. Publishing is refused
  until the data is complete and consistent; a live event keeps its last valid
  details. Historical `organizer_company_id` values no longer grant rights.
- Event lifecycle: Draft, Published, In progress and Completed (from the dates),
  and Cancelled (set by an administrator; final). Events with registrations can
  be cancelled but not deleted.
- All administration lives in WP Admin under EventExpo. Events have Registrations
  and Meetings links; historical registrations and their form fields are separate
  tabs. The frontend `[b2b_manage_event]` workspace is retired; old GET links
  redirect administrators to WP Admin and old POSTs are refused. See
  [administration portal](docs/administration-portal.md).
- Published events are visible only to registered companies (the `company` role,
  or an account that owns its company) and administrators (PRD §9.1). Guests are
  sent to log in and back; other accounts get a 404. Events have no REST routes
  and are left out of search, feeds, sitemaps and embeds.
- Companies register for events (PRD §4.5) from the `[b2b_events]` list (created
  as the Events page; upcoming events, type and date filters, 12 per page) or
  from the event page. Registration is confirmed at once while the event is
  published, before its deadline and below its maximum number of companies; one
  active registration per company and event. Registrations are stored in
  `{prefix}b2b_event_company_registrations`, created when an administrator opens
  WP Admin. Events saved without a registration deadline stay closed.
- Companies see their registrations on the `[b2b_my_registrations]` page (My
  registrations; upcoming first, then past and cancelled) and can cancel one
  until the event starts. The row is kept as history, the place is freed and
  `b2b_registration_cancelled` fires.
- The event page lists participants (search by name, filter by industry, 20 per
  page) for administrators and companies with an active registration. A
  participant profile (`?participant=<company ID>` on the event URL) shows
  business fields only, never email, phone or tax ID; it answers 404 unless both
  companies hold an active registration for that event.
- Administrators see the registered companies in the event workspace, filter by
  status and export them as CSV (formula-like cells are escaped).
- Email notifications: the registering user receives a confirmation; every
  registered company receives email when the event's name, dates, deadline,
  format or location changes, or when it is cancelled. Meeting invitations,
  acceptances, cancellations and reminders also use email.
- Company profiles and industry archives are not publicly queryable or exposed
  through REST. The retired `[b2b_companies_directory]` shortcode renders an
  unavailable message; standalone pages containing it return HTTP 410.
- Existing accounts, companies, events, answers, email claims and migration
  versions are retained. Internal legacy registration storage and migration tools
  remain available; they are not a public submission API.

B2B meetings support admin-defined in-person slots, online invitations, recipient
responses, cross-event conflict prevention, cancellations, meeting links, company
lists and a weekly calendar, admin schedule export, notifications and reminders.
See [docs/b2b-meetings.md](docs/b2b-meetings.md) for rules, tests and the phased
production checklist. No company membership is inferred from legacy emails.
See [docs/cleanup.md](docs/cleanup.md) for the cleanup scope and rollout checklist.

Administrator company management and overview live under EventExpo in WP Admin.
See [docs/administration-portal.md](docs/administration-portal.md) for account
deactivation, paused registrations, overview counts, tests and rollout checks.

Company applications follow email verification → administrator review → approval
or rejection. See [docs/company-account-approval.md](docs/company-account-approval.md)
for review actions, notifications, migration and rollout checks.

The company dashboard has been retired. Events is the company login destination;
old dashboard URLs redirect there. See [docs/events-home.md](docs/events-home.md).

Bosnian and English language preferences, translation catalogs and recipient-language
messages are described in [docs/languages.md](docs/languages.md). Bosnian translations
are drafts pending native-speaker review.

## Folder structure

```text
eventexpo-b2b-core.php       Plugin metadata and explicit module loading
includes/
  auth/                    Company-account signup and login integration
  companies/               Private company profiles and retired directory response
  events/                  Event CPT, administration, public pages and admin workspace
  registrations/           Company event registrations, participants, admin export; historical answers and fields
  notifications/           Company emails for registrations and event changes
  meetings/                Slots, invitations, responses, company/admin views and reminders
  admin/                   Company database, account lifecycle and administrator overview
  shared/                  Rendering, navigation, assets and display helpers
templates/                 Views grouped by feature
assets/                    CSS, JavaScript, fonts and icons
tests/                     Local regression checks
.github/                   Production deployment workflow and upload script
```

See [docs/architecture.md](docs/architecture.md) for module responsibilities and
[assets/README.md](assets/README.md) for assets.

## Company registration

With Ultimate Member active and its registration page assigned, an administrator
visit to WordPress Admin applies the signup setup. It is versioned
(`b2b_company_registration_version`, currently 2): each version runs once.

- Version 1 renamed the page to `/register-company/` (an occupied slug is left
  untouched with a notice) and added the company name.
- Version 2 replaces the form's fields with the PRD §4.2 form and assigns new
  accounts the `company` role. Administrator edits made to the fields before
  version 2 are replaced once; later edits are preserved. The Industry options
  follow the Industry taxonomy.

The account setup (`b2b_company_accounts_version`) creates the `company` role,
requires Ultimate Member email verification without automatic login, moves existing company owners
from Subscriber to Company, and seeds a starting industry list when none exists.

Company ID / tax numbers are compared without spaces, punctuation or case and must
be 5–20 letters or digits. A tax ID is locked from validation until its company is
saved, so simultaneous signups cannot register it twice. If company creation
still fails, the account records the error code, administrators are emailed (IDs
and codes only) and the user can retry from My company. Terms acceptance is
stored as `b2b_terms_accepted_at` and `b2b_terms_version` user meta.

A daily task removes accounts created by this signup that have not activated
within 7 days (filter `b2b_unverified_account_days`), with their company.
Accounts created before this release are never removed.

## Local regression checks

Start Docker Desktop and the existing local WordPress environment. Ultimate
Member and the seeded `localadmin`/`organizer` accounts must be configured; the
legacy `organizer` fixture now represents an ordinary company user.

Run sequentially (the storage suite temporarily changes migration state):

```sh
./local/wp.sh eval-file - < tests/registration-email.php
./local/wp.sh eval-file - < tests/company-registration-setup.php
./local/wp.sh eval-file - < tests/company-signup.php
./local/wp.sh eval-file - < tests/mvp-workflows.php
./local/wp.sh eval-file - < tests/event-details.php
./local/wp.sh eval-file - < tests/company-registration.php
./local/wp.sh eval-file - < tests/company-participation.php
./local/wp.sh eval-file - < tests/b2b-meetings.php
DOCKER_CONTEXT=desktop-linux python3 tests/event-management-http.py
DOCKER_CONTEXT=desktop-linux python3 tests/company-signup-http.py
DOCKER_CONTEXT=desktop-linux python3 tests/event-visibility-http.py
DOCKER_CONTEXT=desktop-linux python3 tests/company-registration-http.py
DOCKER_CONTEXT=desktop-linux python3 tests/company-participation-http.py
DOCKER_CONTEXT=desktop-linux python3 tests/b2b-meetings-http.py
DOCKER_CONTEXT=desktop-linux python3 tests/landing-http.py
./local/wp.sh eval-file - < tests/administration-portal.php
python3 tests/administration-portal-http.py
python3 tests/administration-portal-performance.py
./local/wp.sh eval-file - < tests/company-approval.php
python3 tests/company-approval-http.py
python3 tests/events-home-http.py
```

Tests use disposable fixtures and suppress outgoing mail. The storage suite
exercises the retained internal writer and legacy migration, not public signup.
The HTTP suite covers profile/logo saves, company data privacy, retired POSTs,
parallel legacy submission denial, admin-only field/status operations, the
absent events REST route and native WP Admin detail saves. The event suites cover
validation, time zones, lifecycle, deletion and who can see which event, by URL,
REST, feed, embed, sitemap and search. Real email delivery needs
separate SMTP acceptance checks.

See [DEPLOYMENT.md](DEPLOYMENT.md) before rollout. Pushing to `main` deploys to
production; local verification does not require a push.

The in-app notification feature has been removed. See [docs/removed-notifications.md](docs/removed-notifications.md)
for retirement of the old pages and stored history.
