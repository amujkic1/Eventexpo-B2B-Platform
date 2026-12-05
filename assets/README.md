# UI Assets

The interface follows the supplied EventExpo B2B redesign. Styles and JavaScript
are scoped to the plugin's `ee-app` container; app routes use the standalone document template while retaining WordPress hooks.

Poppins fonts are bundled from the supplied reference and use the license in
`fonts/OFL.txt`. The SVG sprite contains the selected icons from
`lucide-static` 1.61.0; its license is in `icons/LICENSE`.

There is no asset build step or external runtime dependency. WordPress enqueues
`css/ui.css`, `css/global.css` and `js/ui.js`, using file modification times for cache invalidation.

Directory, public-company and organizer-dashboard styles and directory autosubmit
handlers were removed in the administrator-only cleanup. Shared profile, event
and administrator registration components remain.
