# Bosnian and English

Bosnian Latin (ijekavian) is the visitor and new-account default. The BS / EN
header control saves a one-year, HTTP-only SameSite=Lax cookie for visitors and
the standard WordPress `locale` user preference for signed-in accounts. Signup
copies the visitor preference before activation mail is built. Login refreshes
the cookie from the account. My company also includes a language field.
Application URLs stay unchanged. Native WordPress administration retains its
normal account/site language rules, including the event registration and meeting screens. App pages send no-cache headers; exclude them
from any host/CDN page cache as well.

The plugin loads `languages/eventexpo-bs_BA.mo`; English is the source language.
Ultimate Member has no Bosnian pack for the locally installed release, so the
plugin includes a company-facing `ultimate-member-bs_BA.po/.mo` fallback. An
official pack in WordPress's language directory takes precedence. This fallback
covers signup/login validation, password reset, account fields and country names;
it does not translate Ultimate Member's full configuration interface.

Registration and event emails, meeting invitations, responses and reminders
are built inside a recipient locale scope and restore the previous locale even
if construction fails. UM activation, welcome, password reset and password-change
messages have bilingual subjects/content. Existing approval-email suppression
still applies. Administrator-written reasons remain as originally saved.

Landing page main text fields are Bosnian; `_en` fields hold English. Images,
phone numbers, email and map URLs are shared. Existing content is retained and is
the fallback when a translation is missing. Industries and event types have
Bosnian and English name fields (`b2b_name_bs`, `b2b_name_en` term metadata).
Names, slugs, IDs and signup option values retain their identities. Add translated
names to existing terms; missing names fall back to the current name. Event
names/descriptions and registration question text remain as authored.

## Release steps

1. Review both Bosnian PO files with a native speaker. They are drafts; automated
   coverage checks do not constitute language review.
2. Before deploying, install WordPress's Bosnian core pack: `wp language core
   install bs_BA`. Then set Settings → General → Site Language to Bosnian, or run
   `wp site switch-language bs_BA`. The core pack is required for recipient locale
   switching, dates, numbers and core screens. Core translation completeness
   depends on the official pack. The plugin displays an admin notice if it is missing.
3. Populate/review landing page and taxonomy translations under EventExpo. Legacy
   authored English content is preserved and needs a Bosnian editorial pass.
4. Run the checks below and review the screen list on desktop and mobile.
5. Deploy normally; the upload script now includes `languages/`. No production
   deployment or site setting is changed by this branch.

German is deferred. Adding another locale also requires exposing it in
`b2b_languages()` and providing its content/email translations, date conventions
and WordPress core pack; a catalog alone does not supply authored content.

## Checks

Regenerate catalogs from the plugin root with WP-CLI before release:

```sh
wp i18n make-pot . languages/eventexpo.pot --exclude=vendor,local,tests,tools
wp i18n update-po languages/eventexpo.pot languages/eventexpo-bs_BA.po
wp i18n make-mo languages
php tools/i18n-audit.php
python3 tools/check-translations.py
```

The audit tokenizes PHP, checks display-like strings and HTML accessibility
attributes outside gettext, and rejects source messages missing from the POT. The documented allowlist contains protocol, SQL,
markup and date-parsing syntax; it must not be used for display text. Like any
static heuristic, the audit supplements screen review. Catalog checks reject
missing translations, changed placeholders, incorrect plurals and stale MO files.

The ignored local Docker configuration must mount `./languages` at the plugin's
`languages` directory, just as it mounts `includes` and `templates`. Mount `tools`
and `tests` too to run standalone checks in the PHP container. Some WordPress CLI
images require `wp` explicitly in `local/wp.sh` before its arguments, including
for `language` and `i18n` commands.

```sh
./tests/run-regressions.sh
./local/wp.sh eval-file - < tests/languages.php
python3 tests/languages-http.py
```

The legacy runner temporarily installs a local-only English fixture helper and
removes it on exit. Existing assertions run in English, with full English month
names and authentication forms selected by their UM form ID. The language suites
run without the helper and capture all mail locally.

## Native-speaker and layout review (pending)

Check both languages at desktop width and at 375px, keyboard navigation, visible
focus, wrapped buttons/table headings and browser document titles:

- Landing page, navigation, mobile menu and footer.
- Login, invalid login, company signup, validation and check-email steps.
- Password reset request, invalid/expired link and new password.
- Events list/filters, event page, registration/full/closed/cancelled states.
- My company, profile save, logo preview and language preference.
- Participants, participant profile, meeting request and live summary.
- My registrations, cancellation confirmation, and confirmation notices.
- My meetings, list/calendar, actions, invitations, reminders and meeting links.
- Administrator overview, company list/detail, approval/rejection/access actions.
- Event editor, meeting intervals, registration fields/export and landing settings.
- Activation, reset, approval/rejection, registration, event change/cancellation
  and meeting emails, triggered by an account using the other language.
