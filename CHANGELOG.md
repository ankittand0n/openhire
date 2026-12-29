# Changelog

## v1.0.1

- Added **In-Plugin GitHub Updates** (`includes/class-updater.php`) wired into WordPress's native Plugins updater and details modal.
- Added **Plugin Updates** panel with live **Check for Updates** button and one-click **Update Now** under **Branding & Setup** (plus a subtle update indicator dot on the tab).
- Added manual & tag-triggered GitHub Actions workflow (`.github/workflows/release.yml`) that lints PHP & JS, bumps versions, builds `openhire-vX.Y.Z.zip`, and publishes GitHub Releases automatically.
- Updated `Plugin URI` to `https://github.com/ankittand0n/openhire`.

## v1.0.0 — Initial Public Release

- General, company-agnostic open-source release (**OpenHire**).
- User-configurable **Branding & Identity** panel: custom app name (renames WP Admin sidebar), organisation name, monogram or logo image URL, careers page title/subtitle, and editable departments & role levels with industry presets (*General / Corporate*, *Tech / Startup*, *Education / School*, *Healthcare*).
- Theme auto-matching (`theme.json` / Global Styles) + custom color picker with live preview and per-shortcode overrides.
- Vacancy CRUD with neutral sample roles seeder.
- Public `[openhire_careers]` shortcode with live search, department pills, modal application form, duplicate detection, and honeypot anti-spam.
- Private resume storage (`wp-content/uploads/openhire-private/`) with Apache/IIS deny rules and authenticated inline view/download endpoints.
- Inbuilt local PDF, DOCX, and legacy DOC previewer with zoom controls and inline status switching.
- Bulk resume upload with zero-AI local rule-based auto-fill, sequential upload queue, editable review table, and stored `resume_text`.
- Zero full-page reloads across admin actions with live debounced filtering, URL sync (`history.replaceState`), event-delegated status selects, and toast notifications.
- Separate `OPENHIRE_SCHEMA_VERSION` guard and opt-in-only uninstall cleanup.
