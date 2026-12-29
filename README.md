# OpenHire — White-Label WordPress Recruitment & Resume Manager

An open-source, zero-build-step WordPress plugin for managing job vacancies, collecting resumes securely, previewing PDF/Word documents directly inside WordPress, and bulk-importing CVs with local rule-based auto-fill — **no external APIs or AI subscriptions required**.

Built for **any organisation** (companies, startups, schools, hospitals, NGOs). Rename the app, sidebar label, logo/monogram, departments, role levels, and colors right from the WordPress admin UI.

## Features

- **White-Label Branding (`Branding & Setup`)**
  - Custom **Plugin / App Name** (renames the WP Admin sidebar menu and headers)
  - Custom **Organisation Name**, **Logo Monogram**, or **Logo Image URL**
  - Editable **Careers Page Title & Subtitle**
  - Editable **Departments** and **Role Levels**, with 1-click industry presets (*General / Corporate*, *Tech / Startup*, *Education / School*, *Healthcare*)
- **Theme-Matched & Customizable Colors**
  - Defaults to **Auto-match Active Theme** (reads WordPress `theme.json` / Global Styles & button colors and inherits theme typography)
  - Switch to **Custom Brand Colors** with 10 hex/picker controls, corner radius options, 5 presets, live preview, and optional per-page shortcode overrides
- **Vacancy Management**
  - Create, edit, publish/draft/close, filter, and delete open positions
  - 1-click neutral sample roles for instant testing
- **Public Careers Board (`[openhire_careers]`)**
  - Responsive job board with live search, department filter pills, modal apply form, drag-and-drop resume upload, duplicate check, and honeypot anti-spam
- **Secure Private Resume Storage**
  - Stores PDF, DOC, and DOCX files (up to 5 MB) in `wp-content/uploads/openhire-private/` with randomized UUID filenames, `.htaccess` / `web.config` / `index.php` guards, MIME sniffing, capability + nonce checks, and `realpath()` path-traversal protection
- **Inbuilt Private PDF / DOCX / DOC Viewer**
  - Preview resumes directly inside WP Admin without downloading or sending candidate files to Google Docs / Office Online
  - **PDF:** same-origin inline stream in modal (+ Open Tab)
  - **DOCX:** local PHP `ZipArchive` + `DOMDocument` renderer with headings, bold/italic/underline, lists, links, tables, and zoom (`70%`–`180%`)
  - **DOC:** best-effort local text preview with optional download fallback
- **Bulk Resume Upload & Zero-AI Auto-Fill**
  - Drag & drop multiple PDF/DOC/DOCX files — processed one by one via JS queue to avoid shared-hosting PHP timeouts
  - Locally extracts Email, Phone, Name, Degrees/Certifications, Experience, Current Organisation, and Keyword-Suggested Vacancy into an editable review table
  - Saves extracted `resume_text` in the database
- **Zero-AI ATS Keyword Matching & Candidate Ranking**
  - Automatically scores every resume (`0%–100%`) against each vacancy's optional **ATS Match Keywords**, required qualifications, job description, and minimum experience
  - Whole-word/abbreviation-safe matching (handles `B.Ed.`, `C++`, `C#`, `Node.js`, `HR`, `QA`, plurals/stems)
  - Sort applications by **Highest Match %**, **Lowest Match %**, or **Newest First** with zero page reloads
  - Shows color-coded match bars in the Applications table and full **Matched / Missing keyword chips** inside the Preview CV modal
  - Automatically re-scores applicants when a vacancy is edited, plus a one-click **Recalculate Scores** button
- **Zero Full-Page Reloads**
  - Live debounced search, instant dropdown filters (`history.replaceState` URL sync), AJAX create/edit/delete/upload/seed/branding/appearance saves, inline status toggles, and toast notifications
- **In-Plugin GitHub Updates & Release Automation**
  - Checks GitHub Releases API (cached 6 hrs) and integrates with WordPress's native **Update Now** flow so sites can update in place without losing data
  - Includes a **Check for Updates** button under **Branding & Setup → Plugin Updates**
  - Ships a manual **Release OpenHire** GitHub Actions workflow (`.github/workflows/release.yml`) that lints PHP & JS, bumps the version, tags `vX.Y.Z`, builds `openhire-vX.Y.Z.zip`, and publishes the GitHub Release

## Publishing a New Release

1. Go to **Actions → Release OpenHire → Run workflow** on GitHub.
2. Enter the new SemVer version (e.g. `1.0.2`), optional extra notes, and click **Run workflow**.
3. The workflow runs `php -l` on all PHP files and `node --check` on all JS files, bumps `openhire.php`, tags `v1.0.2`, builds `openhire-v1.0.2.zip`, and publishes the GitHub Release.
4. Existing WordPress installs can then click **Check for Updates → Update Now** directly inside the plugin (or in **Dashboard → Updates**).

## Requirements

- WordPress **5.8+**
- PHP **7.4+** (compatible through PHP 8.4)
- Optional recommended PHP extensions for DOCX parsing/preview: `php-zip` (`ZipArchive`) and `php-xml` (`DOMDocument`)
- No Composer, Node, or external API keys required

## Installation

1. Download **`releases/openhire-v1.0.0.zip`** (or zip the `openhire/` directory).
2. In WordPress Admin, go to **Plugins → Add New → Upload Plugin** and upload the zip.
3. Activate **OpenHire**.
4. Open **OpenHire → Branding & Setup** to set your own app name, organisation name, departments, and colors.
5. Create a WordPress page (e.g. `/careers/`) and add:
   ```text
   [openhire_careers]
   ```

### Shortcode Options

```text
[openhire_careers department="Engineering"]
[openhire_careers title="Join Our Team" subtitle="Remote & on-site roles"]
[openhire_careers mode="custom" primary="#1e3a8a" button="#d97706" button_text="#ffffff" radius="8"]
```

## Security Notes (Nginx Users)

For Apache and IIS, the plugin automatically creates `.htaccess` and `web.config` inside `wp-content/uploads/openhire-private/`. **Nginx ignores `.htaccess`** — add this block to your site configuration:

```nginx
location ~* ^/wp-content/uploads/openhire-private/ {
    deny all;
    return 403;
}
```

## Data Safety & Uninstall

- Updating the plugin preserves all vacancies, applications, settings, and uploaded resumes (stored outside the plugin folder in `wp-content/uploads/openhire-private/`).
- Database migrations only run when `OPENHIRE_SCHEMA_VERSION` changes.
- Uninstalling the plugin **preserves** database tables by default. To purge plugin tables and options on uninstall, add this to `wp-config.php`:
  ```php
  define( 'OPENHIRE_REMOVE_ALL_DATA', true );
  ```

## Repository Structure

```text
openhire/
├── openhire.php              # Plugin bootstrap & schema-versioned upgrade hook
├── uninstall.php             # Opt-in safe uninstall
├── includes/
│   ├── class-branding.php    # White-label app name, logo, org, departments & levels
│   ├── class-appearance.php  # Theme auto-detect, color presets & CSS variables
│   ├── class-db.php          # Custom tables (dbDelta), CRUD & stats
│   ├── class-security.php    # Capabilities, private upload dir, validation
│   ├── class-viewer.php      # Local PDF/DOCX/DOC inline previewer
│   ├── class-parser.php      # Local zero-AI PDF/DOCX/DOC text & field extractor
│   ├── class-ajax.php        # AJAX, bulk upload, live filter & stream handlers
│   ├── class-admin.php       # Admin dashboard, tables, bulk upload & settings UI
│   └── class-frontend.php    # Public [openhire_careers] shortcode
└── assets/
    ├── css/ (admin.css, frontend.css)
    └── js/  (admin.js, frontend.js)
```

## Roadmap Ideas

- Optional BYO-key AI JD-to-resume Match % scoring & candidate ranking (reusing stored `resume_text`)
- Gmail / IMAP resume ingestion
- CSV / Excel exports & email notifications
- Role-based interviewer notes & scorecards

## License

MIT — see [LICENSE](LICENSE).
