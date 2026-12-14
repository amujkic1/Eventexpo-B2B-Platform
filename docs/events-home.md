# Events as company home

Company login now opens Events. The company dashboard, profile-completeness
cards and Dashboard navigation have been removed. The Events link appears first,
the application logo opens Events, and signed-in landing-page calls to action
say View events. My company breadcrumbs also point to Events.

This applies to company accounts. The administrator Overview and its login
behavior remain available in WP Admin.

## Login and existing links

Native WordPress and Ultimate Member company login use the published Events
shortcode page, including a custom page slug. Explicit safe return URLs, such as
an event opened before login, are preserved. External return URLs and company
returns to WP Admin fall back to Events.

Published pages containing the former `[b2b_dashboard]` shortcode redirect to
Events, including custom dashboard slugs. Guests then pass through the normal
Events login guard. The old shortcode is retained as an Events alias for embedded
content, and old `b2b_page_url()` lookups also resolve to Events. The old WordPress
pages are retained as redirects; no company or event data is deleted.

## Setup and recovery

The first administrator visit applies company-account setup version 3 and
`b2b_company_events_home_version = 1`. These set the company role's after-login
and legacy after-activation URLs to Events. Runtime login filters apply the new
destination before the first setup visit too. Email verification still goes to
the approval notice and never grants access on its own.

Approved accounts whose company creation failed can use Try again in My company.
The form retains the owner/access checks and nonce. Pending accounts still use
the existing administrator retry on the account's user screen.

## Verification and rollout

Run the affected signup, workflow, event-management, landing and administration
suites, plus:

```sh
python3 tests/events-home-http.py
```

The focused suite checks native and Ultimate Member login, custom Events and
legacy dashboard slugs, explicit/unsafe return URLs, guest redirects, navigation,
role migration, My company recovery, forged nonces and the administrator default.

After deployment, sign in as an administrator once and verify:

- Companies land on Events through both login forms.
- A saved event URL still returns to that event after login.
- Old dashboard bookmarks reach Events; guests must log in first.
- Navigation, logo, landing-page links and company breadcrumb point to Events.
- My company can recover a failed company setup.
- Administrator login still opens Overview, with Companies and Landing page available.

Legacy `includes/dashboard/dashboard.php` and `templates/dashboard/dashboard.php`
files may remain on hosting because deployment does not delete files; they are no
longer loaded or rendered by this plugin version.
