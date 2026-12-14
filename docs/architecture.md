# EventExpo architecture

EventExpo is a procedural, feature-based WordPress plugin. The bootstrap loads
modules explicitly. Handlers authorize and parse requests; services use native
WordPress persistence. Templates receive prepared context.

## Module map

| Module | Responsibility |
| --- | --- |
| `auth/company-accounts.php` | `company` role, UM email-activation settings, role migration, industry seeds and removal of unverified signups. |
| `auth/company-approval.php` | Explicit company application state, verified-email evidence, enrollment/migration, transactional review service, UM integration, access gates and review emails. |
| `admin/company-review.php` | Confirmation/reason forms, company queue/count, individual and bulk approval, history integration, missing-profile retry and native UM review redirects. |
| `auth/company-auth.php` | Versioned PRD §4.2 signup form, signup validation and tax ID lock, company creation hook with failure recording, company login redirect and login form wording. |
| `companies/companies.php` | Non-public company CPT and industry taxonomy; native company administration requires `manage_options`. |
| `companies/company-service.php` | Company creation from signup values, tax ID normalisation, lookup and locking, link recovery, profile persistence, media uploads and internal reads. |
| `companies/company-profile.php` | Signed-in owner checks, profile validation, rendering and company-setup retry. |
| `companies/companies-directory.php` | Retired shortcode response, HTTP 410 for directory pages, HTTP 403 for unauthorized workspace pages, and private app cache headers. |
| `events/events.php` | Event CPT (no REST, excluded from search) with administrator-only write capabilities; admin-only event types and their seed. |
| `events/event-admin.php` | Event details meta box, validation on save (draft, publish and live-update rules), cancellation, list columns and the no-delete-with-registrations rule. |
| `events/event-service.php` | Event data in site time with UTC timestamps, validation, lifecycle status, cancellation, registration check, administrator-only access and manageable-event query. |
| `events/event-access.php` | Who can see events (PRD §9.1): request guard with login redirect, 404s for feeds, embeds and unauthorised users, oEmbed and sitemap exclusion. |
| `events/event-list.php` | `[b2b_events]` list for companies: upcoming events, type and date filters, 12 per page. Guest login redirect and one-time setup for the company pages (Events, My registrations, Notifications). |
| `events/event-public-profile.php` | Event page for companies and administrators, including status and cancellation; the participant list and participant profiles (`?participant=`), with a 404 guard. |
| `events/manage-event.php` | Administrator-only workspace: registered companies (status filter, CSV link), historical registrations and the field builder. No frontend event lifecycle or detail writes. |
| `registrations/event-registrations.php` | Administrator-only native registration administration, authorized reads/status changes and retained internal writer orchestration. |
| `registrations/event-registration-fields.php` | Admin-only field mutation, stable field identities, snapshots and historical answers. |
| `registrations/registration-requests.php` | Authorized status POSTs and admin-only field-builder POSTs. |
| `registrations/email-identity.php` | Retained legacy normalization, identity index and atomic writer. |
| `registrations/email-migration.php` | Retained legacy inference, migration and result recording. |
| `registrations/registration-tools.php` | Administrator/CLI historical email migration and review. |
| `registrations/company-registrations.php` | Company event registration: table (one active registration per company and event by unique key), registration service under a per-event lock (deadline, capacity, duplicate and status checks), registration states for the UI, the admin-post Register action and the no-delete rule for registered events. Phase 4: cancellation until the event starts, a company's registrations, participant access (REG-08, CMP-08), the participant query and business-only profile. |
| `registrations/my-registrations.php` | `[b2b_my_registrations]` page. |
| `registrations/registration-admin.php` | Registered-company rows for administrators and the nonce-checked CSV export. |
| `notifications/notification-center.php` | `{prefix}b2b_notifications` table, unread count, list, mark read, open (nonce, recipient only) and the `[b2b_notifications]` page. |
| `notifications/event-notifications.php` | Email plus in-app notices on `b2b_company_registered`, `b2b_event_cancelled` and `b2b_event_changed`; best-effort, logged with IDs only. |
| `registrations/notifications.php` | Best-effort attendee notifications after successful persistence; former organizer delivery removed. |
| `meetings/meeting-storage.php` | Versioned InnoDB tables, effective statuses and ordered event/company advisory locks with reconnect suppression. |
| `meetings/meeting-slots.php` | Sarajevo interval parsing/validation, UTC slot generation, draft input, interval persistence and affected-confirmed-meeting counts. |
| `meetings/meeting-service.php` | Invitation and action authorization, cross-event overlap/capacity checks, unique pending invitations and registration/event cancellation cleanup. |
| `meetings/meeting-notifications.php` | Meeting notifications with deep links, email, daily status updates and hourly claimed 24-hour reminders. |
| `meetings/meeting-pages.php` | Registered-participant request route, company-scoped paginated lists/calendar, confirmed actions and POST/redirect/get results. |
| `landing/landing.php` | `[b2b_landing]` public landing page (PRD §4.1): content from the `b2b_landing` option over defaults, sections without content left out, no event listings. One-time setup creates the Home page, makes it the front page unless the administrator chose another one, and moves legacy UM role URLs from the site root or retired dashboard to Events; managed application verification redirects to the login review notice. |
| `landing/landing-admin.php` | EventExpo → Landing page (`manage_options`): texts, media-library photos, event types, gallery and contact details, with sanitizing (image attachments only, Google Maps embed links only). |
| `meetings/meeting-admin.php` | Authorized event meeting queries/counts, filters, cancellation/export UI and DST-aware admin interval previews. |
| `admin/company-status.php` | Owner/status copy and one-time backfill; shared transactional deactivate/reactivate service, UM status-write interception, session/login protection, ordered company/event locking. |
| `admin/companies-admin.php` | Native company columns, combined filters, sorting, count batching, read-only detail, events/history boxes, confirmed nonce-protected row/bulk access actions and notices. |
| `admin/overview.php` | EventExpo menu, administrator login destination, cached aggregate figures, legacy event dates, invalidation and next-event capacity links. |
| `events/company-home.php` | Events as the company login destination, role redirect migration, and retired dashboard URL/shortcode compatibility. |
| `shared/presentation.php` | Template rendering, assets, navigation, country suggestions and display helpers. UM's login and register pages are app routes. |

## Visual theme

`assets/css/global.css` defines the base tokens (`--ee-*`) on `.ee-app`, taken from
the Furniro UI kit: Poppins (bundled in `assets/fonts`), gold accent `#b88e2f`
for large type and decoration, darker gold `#8f6d22` for buttons and small text
(contrast with white), cream surfaces and status colours. `ui.css` holds
component structure and reads every colour from these tokens.

The login and company signup pages share `templates/auth/layout.php`: public
header, cream banner with breadcrumb, the UM form beside an aside, and footer.
UM keeps its form, validation, nonces and honeypot; the `.ee-auth-form` styles
restyle its markup. Other pages keep their layout and only use the new tokens.

## Permissions and public surfaces

`b2b_user_can_manage_event()` requires an event and `manage_options`.
`organizer_company_id` is historical metadata only. A matching company never
grants event, registration or field-editor permissions. Native event, company and
registration write capabilities also require `manage_options`.

`b2b_user_can_view_event()` decides who sees an event: administrators see every
event; registered companies (`b2b_user_is_company()`) see published ones,
including cancelled events. Every event route runs through
`b2b_guard_event_requests()`, and the event page checks again. Draft previews
remain administrator-only.

Company users edit only their own company through `[b2b_my_company]`. Companies
and industry terms have no public query, search, REST or archive exposure. The
former single-company templates and global directory query have been removed.
Company uploads still use normal WordPress media storage; file URLs are not
private document storage.

The old event create/submit/detail handlers and anonymous registration handler
are unregistered and removed. Posting old form fields cannot invoke them. The
internal `b2b_save_event_registration()` and `b2b_save_unique_registration()`
functions remain for trusted PHP integrations and storage/migration regression
coverage. They do not establish authenticated company participation.

## Retained data and storage rules

This release does not delete data or introduce a data migration. Existing posts,
metadata, field snapshots/archives, email claims, setup markers and migration
versions are preserved. Historical organizer metadata is no longer exposed or
updated by the event detail box.

The legacy unique `(event_id, email_hash)` index, InnoDB checks, transactions,
rollback, advisory locks, cache handling and reconnect suppression remain intact.
Mail runs after persistence and lock release. A delivery failure does not undo
an administrator's status change. There is no queue or automatic retry yet.

The account modules/templates are now named `company-auth.php` and
`company-signup.php`; callbacks use company names. The unused former registration
compatibility loader and signup template alias have been removed. External PHP
integrations using retired paths/functions need updating before rollout.

## Verification and next stage

Run the four sequential suites documented in the README. Local Docker/helper
files are ignored and the test environment is not self-contained CI. Tests
intercept mail and cannot establish external delivery.

Company participation is the registration row: event, company and the user who
registered. Participant lists and profiles require an active registration for
the same event, checked on every request (`b2b_user_can_view_participant()`).
Historical emails never grant access. Meeting scheduling is the next stage; it
should listen to `b2b_registration_cancelled` to cancel a company's meetings.
See [cleanup.md](cleanup.md) for rollout and removed remote paths.
