# In-app notifications removed

The company notification inbox, header bell, unread counts, read/open handlers,
shortcode, storage API and table installer have been removed. Registrations,
event changes/cancellations, meeting invitations/acceptances/cancellations and
reminders still send email in the recipient's chosen language. Declines retain
their existing policy: they update My meetings without sending email.

On the next administrator visit, `b2b_retire_in_app_notifications()`:

- Trashes pages containing only the retired `[b2b_notifications]` shortcode.
- Removes that shortcode from pages containing other content, retaining the rest
  of their content and status. Escaped shortcode examples are preserved.
- Drops the current site's `{prefix}b2b_notifications` table, permanently deleting
  its old in-app history, and removes the old schema option.
- Records completion only after cleanup succeeds; interrupted cleanup can retry.

Account, event, company, registration and meeting records are unaffected by this
migration. After cleanup, old notification page URLs use the normal WordPress
404 response, and the retired admin-post actions are unavailable.

Before deployment, review the migration against a staging database and keep the
normal database backup. Visit WP Admin after deployment to finish cleanup, remove
notification links from any custom theme menus and purge page/CDN caches. The
uploader preserves unrelated remote files, so remove these two obsolete files
from the deployed plugin after the new bootstrap is installed:

```text
includes/notifications/notification-center.php
templates/notifications/notifications.php
```

Run `./tests/run-regressions.sh`, the language suites in `docs/languages.md`, and
PHP/JavaScript syntax and translation catalog checks. `tests/removed-notifications.php`
covers migration authorization, safe page retirement, database cleanup, retries,
idempotence and the absence of the old handlers. Participation and meeting tests
continue to capture and verify email delivery without notification storage.
