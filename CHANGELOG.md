# Changelog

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
