# Automatic deployment

Pushes to `main` upload the plugin to the existing hosting folder over explicit
FTPS (FTP with TLS, usually port 21). The hosting server must support FTPS and
present a trusted TLS certificate matching the hostname you supply.

## One-time setup

1. In cPanel, open **FTP Accounts → Configure FTP Client** for the deployment
   account. Find the FTP hostname and username. Set/reset the FTP password there
   if needed. Use the certificate-matching hostname rather than the server IP.
2. In the GitHub repository, open **Settings → Secrets and variables → Actions →
   New repository secret** and add:

   | Secret | Value |
   | --- | --- |
   | `FTP_HOST` | FTP server hostname from your hosting provider |
   | `FTP_USERNAME` | `b2bdev@eventexpo.ba` (confirm in cPanel) |
   | `FTP_PASSWORD` | Password for that FTP account |
   | `FTP_REMOTE_PATH` | Existing plugin directory as seen by that FTP account |
   | `FTP_PORT` | Optional; defaults to `21` |

   The editor configuration uses `/wp-content/plugins/eventexpo-b2b-core`.
   Confirm this path: an FTP account restricted directly to the plugin folder
   may need `/`, while a full hosting account may need
   `/public_html/wp-content/plugins/eventexpo-b2b-core`.
3. Back up the live plugin once, then commit and merge the workflow, script, and
   plugin changes into `main`.
4. Open the repository's **Actions → Deploy WordPress plugin** to inspect the run.
   You can also use **Run workflow** on `main` to retry a deployment.

The workflow checks PHP syntax before uploading the entry point and files under
`assets`, `includes`, and `templates`. It excludes local editor settings, Git
metadata, credentials, and development dependencies in `vendor`. Commit any new
plugin files (including `assets`) so GitHub can deploy them.

Uploads replace matching files but do not delete remote files. A failed upload
can leave a partially updated plugin; fix the error and rerun the workflow.
Renamed or removed files must be cleaned up separately. This workflow updates
plugin code only; it does not migrate the WordPress database.

Feature folders under `includes` and `templates`, and the `assets/css` and
`assets/js` folders, are uploaded recursively. The plugin entry point uploads
last so that newly referenced files are present before switching the bootstrap.
After the folder reorganization, legacy files at the old paths remain on the
server but are no longer loaded by the plugin.

## Administrator-only cleanup release

Follow [docs/cleanup.md](docs/cleanup.md) for staging checks and the exact list of
obsolete remote files to remove after upload. This release makes company profiles
non-public and pauses public event registration. It preserves existing data and
requires a rewrite-rule refresh, cache purge and removal of old links from
WordPress/theme menus. Existing external integrations using retired organizer
functions or template paths must be updated. Deployment is not performed by
local source changes.

## B2B meetings release

Use the phase-by-phase [meeting rollout checklist](docs/b2b-meetings.md#production-rollout-checklist).
An administrator visit installs the meeting tables and creates My meetings. Configure server cron to invoke WP-Cron every
15 minutes for timely reminders; verify real email delivery separately.

## Administration portal release

Follow the [administration portal checklist](docs/administration-portal.md#production-checklist).
An administrator visit backfills company account status and signup dates once.
Companies and Landing page settings move under EventExpo alongside Overview.
Deactivation pauses registrations and cancels future meetings; verify both
account emails and meeting notices with controlled accounts before general use.

## Company approval release

Follow the [company account approval checklist](docs/company-account-approval.md#production-checklist).
An administrator visit applies account setup version 2 and enrolls existing
unactivated company accounts. Active/deactivated accounts retain their lifecycle.
Verify existing activation links, the pending queue, decision emails, required
rejection reasons, bulk approval and SMTP delivery with controlled accounts.

## Events as company home

Follow [docs/events-home.md](docs/events-home.md). An administrator visit applies
company account setup version 3 and the Events-home redirect migration. Existing
company dashboard URLs redirect to Events; company setup retry moves to My company.

## Language support

Before deploying language support, install the Bosnian WordPress core language pack
and review the draft translations and authored content. See [docs/languages.md](docs/languages.md)
for setup, cache exclusions, catalog checks and the screen review list. Translation
catalogs ship through the normal upload workflow.

## In-app notification removal

See [docs/removed-notifications.md](docs/removed-notifications.md). The next administrator
visit removes old notification history and retires its pages. Email delivery and
meeting reminders remain enabled.

### WP Admin event workspace consolidation

The frontend event administration workspace is retired; see
[administration portal](docs/administration-portal.md#event-administration-in-wp-admin).
Deploy the full change together. No database migration is required. After the
new bootstrap is installed, the obsolete `includes/events/manage-event.php`,
`templates/events/manage-event.php` and `templates/events/manage-event-list.php`
can be deleted from the remote plugin. The uploader does not delete remote files.
Old management pages and all business data remain intact.
