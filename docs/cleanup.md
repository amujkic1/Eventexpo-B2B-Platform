# Administrator-only event cleanup

This is the first stage of the revised company-participant model. Public event
registration is intentionally unavailable until authenticated company-event
participation is implemented. B2B meetings and participant lists are not included.

## Removed behavior

- Company-created drafts, submission for event approval, review edit locks and
  frontend event-detail saves.
- Event management rights derived from `organizer_company_id`.
- Anonymous event registration form and its public POST handler.
- Global company directory query, public company profiles and company/industry
  REST and archive exposure.
- Organizer navigation, dashboard event lists and organizer email recipients.
- Unused templates, account compatibility aliases and directory JavaScript/CSS.

## Kept behavior and data

- Ultimate Member account signup/login/reset and automatic company creation.
- Owned-company profile editing, logo uploads and profile completeness.
- Native WordPress administrator event creation/editing and public event details.
- Administrator-only historical registration list/search/filter/pagination,
  status actions and registration field builder.
- Attendee status emails, legacy storage, uniqueness index and migration tools.
- All existing records, answers, snapshots, email claims, metadata and version
  markers. There is no database deletion/migration in this release.

The old directory shortcode remains a data-free unavailable response, so existing
pages do not display raw shortcode text. Pages containing it return HTTP 410.
Administrators reach registration tools from event administration navigation or
from the native event detail meta box. Company users cannot open this workspace.

## Rollout

1. Back up the production database and plugin files. Test this branch against a
   staging copy and check any theme/custom integration calling retired functions.
2. Run the README regression suites. Check company signup/login/reset, own-profile
   editing, native admin event editing and legacy registration review.
3. Deploy in a controlled maintenance window: uploads are not atomic. Keep the
   entry filename and upload the bootstrap last. Do not push to `main` to preview;
   it triggers production deployment.
4. Remove the following obsolete remote files **after** the complete new version
   is installed. The current FTPS script deliberately does not delete them:

   ```text
   includes/auth/organizer-auth.php
   includes/companies/company-public-profile.php
   includes/registrations/registration.php
   templates/auth/organizer-signup.php
   templates/companies/companies-directory.php
   templates/companies/company-public.php
   templates/companies/single-company.php
   templates/registrations/event-registration-form.php
   templates/registrations/organizer-signup.php
   ```

5. Refresh WordPress permalinks/rewrite rules, purge page/CDN/object caches and
   remove obsolete company/organizer links from theme menus and external pages.
   Authenticated app pages must be excluded from shared caching. Existing media
   file URLs remain normal public WordPress uploads.
6. Confirm direct company URLs, REST search, feeds and sitemaps do not expose
   profiles. Confirm old POSTs create nothing, including with old valid nonces.
   Verify admin field/status operations and that company users are denied.

Production deletion of obsolete files, cache purges and deployment are operational
steps; local source changes do not perform them automatically.
