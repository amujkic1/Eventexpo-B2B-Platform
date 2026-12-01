# EventExpo B2B Core

WordPress plugin for company accounts, administrator-managed events and historical
registrations. This release removes the former company-organizer workflow before
introducing company participation and B2B meetings.

## Current behavior

- Ultimate Member handles company-account signup, login and password reset. The
  registration hook creates and links the company's profile.
- Company users can edit their own profile and upload a logo. Their dashboard
  shows the company and profile completeness.
- Only administrators (`manage_options`) can create or edit events through
  WordPress Admin. Historical `organizer_company_id` values no longer grant rights.
- `[b2b_manage_event]` remains an administrator-only workspace for historical
  registration review, status changes and registration-field editing. Event
  details are edited in WordPress Admin, which links back to this workspace.
- Published event pages remain public. Event registration is temporarily
  unavailable: the anonymous submission handler and form have been removed.
- Company profiles and industry archives are not publicly queryable or exposed
  through REST. The retired `[b2b_companies_directory]` shortcode renders an
  unavailable message; standalone pages containing it return HTTP 410.
- Existing accounts, companies, events, answers, email claims and migration
  versions are retained. Internal legacy registration storage and migration tools
  remain available; they are not a public submission API.

Company-to-event participation, participant directories and B2B meetings are the
next implementation stage. No company membership is inferred from legacy emails.
See [docs/cleanup.md](docs/cleanup.md) for the cleanup scope and rollout checklist.

## Folder structure

```text
eventexpo-b2b-core.php       Plugin metadata and explicit module loading
includes/
  auth/                    Company-account signup and login integration
  companies/               Private company profiles and retired directory response
  events/                  Event CPT, administration, public pages and admin workspace
  registrations/           Historical answers, fields, statuses, storage and migration
  dashboard/               Company dashboard
  shared/                  Rendering, navigation, assets and display helpers
templates/                 Views grouped by feature
assets/                    CSS, JavaScript, fonts and icons
tests/                     Local regression checks
.github/                   Production deployment workflow and upload script
```

See [docs/architecture.md](docs/architecture.md) for module responsibilities and
[assets/README.md](assets/README.md) for assets.

## Company registration

With Ultimate Member active and its registration page assigned, the first
administrator visit to WordPress Admin applies a one-time signup update. It
renames the existing page to `/register-company/`, keeps its page and form IDs,
and configures native account and company fields. New accounts use Subscriber.
Later administrator form changes are preserved. The existing setup marker is not
reset by this release. An occupied target slug is left untouched with a notice.

## Local regression checks

Start Docker Desktop and the existing local WordPress environment. Ultimate
Member and the seeded `localadmin`/`organizer` accounts must be configured; the
legacy `organizer` fixture now represents an ordinary company user.

Run sequentially (the storage suite temporarily changes migration state):

```sh
./local/wp.sh eval-file - < tests/registration-email.php
./local/wp.sh eval-file - < tests/company-registration-setup.php
./local/wp.sh eval-file - < tests/mvp-workflows.php
DOCKER_CONTEXT=desktop-linux python3 tests/event-management-http.py
```

Tests use disposable fixtures and suppress outgoing mail. The storage suite
exercises the retained internal writer and legacy migration, not public signup.
The HTTP suite covers profile/logo saves, company data privacy, retired POSTs,
parallel anonymous submission denial, admin-only field/status operations, native
REST event creation and native WP Admin detail saves. Real email delivery needs
separate SMTP acceptance checks.

See [DEPLOYMENT.md](DEPLOYMENT.md) before rollout. Pushing to `main` deploys to
production; local verification does not require a push.
