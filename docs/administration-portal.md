# Administration portal

Implemented on `feat/administration-portal`, branched from `main`. All four phases
share this branch, following the implementation request. The implementation uses
the recommendations in the December 11, 2026 plan's seven decision items.

## Administrator screens

EventExpo contains Overview, Events, Companies, Landing page, Industries and Event Types. The standard WP Admin
home and default administrator login destination open Overview; explicit login
return URLs remain usable. Company accounts land on the front-end Events page.
All screens and account actions require `manage_options`.

Companies uses the native WordPress list with 20 rows per page, name search,
industry/country/account-status filters, and sortable name, country and account
registration date (newest first by default). Filters remain in the URL. Country
choices come from stored company data. Logos accompany company names. Unlinked
legacy companies display No account and remain in the database.

Company detail is read only: profile, owner, all registration states, confirmed
meeting counts and access history. Upcoming events come first; past events sort
newest first. The first 20 registrations include a Show all link when necessary.
The WP Admin event registration screen and CSV export also support paused registrations.

Company signup now also requires administrator approval after email verification.
See [company account approval](company-account-approval.md) for the review queue,
decision notices and migration.

## Account access

Row links, bulk actions and the account box open a confirmation screen with an
optional reason (1,000 characters maximum). A nonce binds the submitted action
to the selected company IDs. The service also checks administrator permission
and protects accounts with `manage_options`.

Ultimate Member calls Deactivated `inactive`. The shared lifecycle service:

- Deactivates the owner, destroys all sessions and refuses native/UM login and
  stale authenticated requests. The company loses event and participant access;
  other participants receive 404 for its profile and cannot invite it.
- Pauses active event registrations, clears their active unique-key value and
  frees their capacity. Cancelled registrations remain cancelled.
- Cancels future pending and accepted meetings through the existing meeting
  cancellation service. Only the other company receives the cancellation notices.
- Reactivates the owner and restores paused registrations if the event is
  published or in progress and has capacity. Ended, cancelled, unpublished and
  full events stay paused, with a notice and an entry in the action history.
  The registration deadline does not block restoring an existing registration.
  Meetings stay cancelled.
- Records actor, UTC time, reason, previous status and any unrestored registrations
  as `_b2b_access_history` company meta. Sends the owner a plain-text account
  email from `info@eventexpo.ba` with that contact address.

Access transitions and new registrations share a per-company advisory lock.
Transitions then take all relevant event locks in numeric order, using the same
locks as registration and meeting writers. Status, registrations, meeting
cancellations and history commit in one database transaction. Sessions and
notifications follow the commit; a delivery failure does not reverse it.

Ultimate Member's status write is intercepted before it changes company access,
so its user screen follows the same service and reports unrestored registrations.
Other status changes (including email activation) update the company status copy.
No account or registration data is deleted by deactivation.

## Overview counts

Figures are cached for five minutes. Registration/meeting writes, company status
changes and event changes invalidate the cache. There is no chart dependency.

- Registered companies: active owner accounts, with awaiting confirmation, awaiting review and
  deactivated counts below. No-account and trashed companies are excluded.
- Upcoming events: published, not cancelled, with an end time after now; includes
  events in progress. Legacy date-only events use the site's timezone and 23:59
  as their end time. Undated events are excluded.
- Event registrations: active registrations for upcoming events, plus active
  registrations across all dates as the all-time figure. Paused and cancelled
  registrations do not count.
- Confirmed B2B meetings: accepted meetings which have not ended for upcoming
  events. The all-time figure includes accepted and completed meetings; pending,
  expired, declined and cancelled meetings do not count.

Next events lists the next five upcoming events, with active registrations,
remaining capacity, and links to their registration and meeting workspaces.

## Local verification

Run the existing suites documented in README, followed by:

```sh
./local/wp.sh eval-file - < tests/administration-portal.php
python3 tests/administration-portal-http.py
python3 tests/administration-portal-performance.py
```

Run sequentially against the local Docker site. All suites create and remove
disposable fixtures and the local mail interceptor suppresses actual delivery.
The PHP suite checks lifecycle effects, UM status synchronization, notices,
protected administrators, history and cache invalidation. The HTTP suite checks
all filter combinations with search, sorting, paging, detail, Show all, permissions,
nonces, explicit confirmation, bulk actions, login and real session termination.
The performance suite generates 1,000 companies with owner accounts and 5,000
meetings, compares all four figures to direct database counts, and requires cold
and warm overview HTTP responses below one second on the local environment.

## Production checklist

Deploy through the existing merge-to-main workflow after review. This branch
has no production deployment side effects.

- [ ] Back up the database and plugin before deployment.
- [ ] An administrator opens WP Admin once. Setup version
      `b2b_admin_company_version = 1` copies account status and registration date
      onto existing companies in batches; unlinked companies get No account.
- [ ] Overview, Companies and Landing page appear under EventExpo; the landing
      settings and media picker still save correctly.
- [ ] Check list filters together with search, sorting, 20-row paging, a company
      without an owner, and a company logo.
- [ ] Check every detail field, active/paused/cancelled registrations, cancellation
      dates, meeting counts and Show all against the event workspaces.
- [ ] On a controlled company, deactivate with a reason; verify login refusal,
      session termination, participant/profile hiding, freed capacity, cancelled
      meetings and notices to the other company.
- [ ] Reactivate; verify login, listing and eligible registrations return while
      meetings stay cancelled. Fill an event first and verify its registration
      remains paused with an administrator notice.
- [ ] Repeat a status change from Ultimate Member's user screen and check the
      same effects, status badge and action history.
- [ ] Verify real account emails from info@eventexpo.ba in both directions and
      the meeting cancellation notices with the site's SMTP configuration.
- [ ] Compare dashboard figures and next-event capacity with database/workspace
      counts; check invalidation after a registration, meeting and status change.
- [ ] Confirm companies cannot open admin screens and land on front-end
      Events after login.

## Event administration in WP Admin

The December 17, 2026 consolidation moves the remaining event tools into WP Admin.
Overview stays the administrator home; company login still opens the app's Events.
The Events list offers Edit, Registrations and Meetings row actions. Event details
and meeting intervals retain their native editor and existing validation.

Event registration screens use `admin.php?page=b2b-event-registrations&event_id=ID`
with `section=companies`, `historical` or `fields`. Meetings use
`admin.php?page=b2b-event-meetings&event_id=ID&section=meetings`. Use
`b2b_get_admin_event_url($event_id, $section)` for links; the retained
`b2b_get_manage_event_url($event_id)` points to registered companies.

- Registered companies supports active, paused, cancelled and all filters and CSV.
  Current company registrations remain automatically confirmed.
- Historical registrations supports answer/number search, status filtering,
  pagination, review and status changes. The separate Registration form tab edits
  the historical field definitions; removed fields retain their submitted answers.
- Meetings supports status/type/company filters, pagination, schedule CSV and
  confirmed-meeting cancellation with a reason and confirmation. Cancellation
  returns to the same filtered/paged admin list and keeps the existing emails.
- All screens and actions require `manage_options` and a valid event. Writes and
  exports keep resource-bound nonce checks. Status and field POSTs are handled
  before admin output: success redirects with HTTP 303, validation failures retain
  the form input and display an error. Refreshing a successful redirect cannot
  repeat the write.

The shortcode/controller and app navigation item for `b2b_manage_event` are gone.
The compatibility redirect recognizes `/manage-event/`, the existing
`b2b_manage_event_page_path` filter, and published pages containing the unescaped
retired shortcode, including mixed content and custom slugs. GET requests from
administrators go to registered companies for the event, or Events if no event ID
is supplied. A missing/malformed event returns 404; guests and companies get 403.
Non-GET requests to retired routes get 405. Old URL fragments cannot select an
admin tab: bookmarks initially open registered companies. Escaped shortcode
examples are not treated as management pages. No pages, registrations or other
business data are deleted, and no schema migration is needed.

Signed-out requests to native WP Admin pages follow WordPress's login redirect.
Signed-in company accounts receive 403 before Ultimate Member's admin redirect.
Admin pages use native WordPress styles, the administrator's account/site locale,
and normal links for tab navigation; they do not load the app shell or its script.
The legacy standalone registration CPT menu is hidden; its native detail screens
remain available for existing links.

Verification: `tests/admin-event-workspace.php` covers canonical links, rendering,
resource ownership and handler permissions. The HTTP suites cover real forms,
filter retention, old custom routes, retired POST rejection, exports and meeting
cancellation. The language suites also cover the native admin tabs in BS and EN.
After deployment, check the menu order, event row actions, one filtered registration
list/CSV, a historical status change, and a controlled meeting cancellation.
Deploy as one reviewed PR through the existing merge-to-main workflow. Rollback is
a plugin code rollback; the consolidation changes no stored business data. The
uploader preserves obsolete remote files, so delete the three retired controller
and view files listed in DEPLOYMENT.md after the new bootstrap is installed.
