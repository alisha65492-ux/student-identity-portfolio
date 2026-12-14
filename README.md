# Student Identity & Portfolio System

A BIM final-year web application giving students one secure place for their academic
records, skills, certifications, projects, internships, achievements, and a
shareable digital portfolio with QR verification — built with PHP, MySQL, and
Bootstrap 5, with a Python AI microservice for skill-gap analysis and recommendations.

## ⚠️ Build Status (Stage 2 of N — see roadmap below)

This is being built in stages, as requested.

**Stage 1 (complete):**
- ✅ Database schema (17 tables, foreign keys, sample data)
- ✅ Config layer (`config/config.php`, `config/db.php`) — env-var driven, no hard-coded secrets
- ✅ Security layer (`includes/security.php`) — CSRF tokens, input sanitization, password strength
  rules, file-upload validation (extension + MIME check), activity logging
- ✅ Session/RBAC layer (`includes/session.php`) — hardened cookies, idle timeout, role guards,
  per-student ownership guard
- ✅ Full authentication module: register, login (with brute-force throttling), logout,
  forgot/reset password (real bcrypt hashing via `password_hash`/`password_verify`)
- ✅ Student dashboard — pulls real counts and status from the database
- ✅ Admin dashboard — pulls real system statistics from the database

**Stage 2 (complete):**
- ✅ Student profile module (`student/profile.php`) — view/edit all profile fields, validated
  profile-photo upload (extension + MIME check, 2MB limit), URL validation for social links
- ✅ Academic records CRUD (`student/academic_records.php`) — add/edit/delete own records via
  Bootstrap modals; editing a verified/rejected record automatically resets it to "Pending" so
  it goes back through review (preserves verification integrity)
- ✅ Admin verification workflow (`admin/verifications.php`) — real approve/reject actions that
  update the database, require a rejection reason, write a notification row for the student
  (`notify()` helper added to `includes/security.php`), and log the action

**Stage 3 (complete):**
- ✅ Skills module (`student/skills.php`) — add technical/soft skills with proficiency level,
  reuses an existing entry in the shared `skills` master table (case-insensitive match) or
  creates a new one, prevents duplicate skills per student, inline proficiency editing, delete
- ✅ Certifications CRUD (`student/certifications.php`) — add/edit/delete with secure file
  upload (PDF/JPG/PNG, extension + MIME check, 5MB limit, old file deleted on replace/delete),
  optional external verification URL, per-certification portfolio visibility toggle, same
  "editing resets to pending" rule as academic records
- ✅ `admin/verifications.php` rewritten to be **generic** — it now queues pending items from
  both `academic_records` and `certifications` in one merged, time-sorted table, with the
  approve/reject logic driven by a small `$typeConfig` array so adding projects/internships in
  a later stage means adding one config entry, not duplicating the page

**Stage 4 (complete):**
- ✅ Projects CRUD (`student/projects.php`) — add/edit/delete with **two independent uploads**
  (project image + project document), comma-separated technology tags rendered as badges,
  GitHub/demo URL validation, per-project portfolio visibility toggle, admin verification with
  the same "edit resets to pending" rule as academic records/certifications

**Stage 5 (complete):**
- ✅ Internships CRUD (`student/internships.php`) — organization/position/dates/responsibilities/
  skills gained, optional certificate upload, admin verification workflow
- ✅ Achievements CRUD (`student/achievements.php`) — categorized (award, competition, hackathon,
  leadership, volunteer, academic, other) with optional supporting document upload and portfolio
  visibility toggle. **Self-reported, no admin verification** — matches the spec, which only
  lists academic records/certifications/projects/internships as verifiable
- ✅ Extracurricular Activities CRUD (`student/extracurricular.php`) — clubs/sports/events/
  volunteering/leadership/community, also self-reported with a visibility toggle, no file upload
  needed per the spec
- ✅ `admin/verifications.php` refactored again — the pending-queue and recently-reviewed queries
  are now generated **generically by looping over `$typeConfig`** instead of one copy-pasted
  block per type, so it now covers all four verifiable record types (academic records,
  certifications, projects, internships) with the same amount of code as when it covered two
- ✅ Admin dashboard now also shows a live **Total Internships** count

**Stage 6 (complete):**
- ✅ `includes/portfolio_renderer.php` — a **single shared function** that renders the public
  portfolio HTML, used identically by both the student's own preview and the real public page.
  This is deliberate: the privacy rules (which sections show, which records qualify) live in
  exactly one place instead of being duplicated and potentially drifting out of sync.
- ✅ `portfolio/manage.php` — visibility settings (Private / Public via Link / Public via QR),
  a Publish/Unpublish switch, per-section visibility toggles (About, Education, Skills,
  Certifications, Projects, Internships, Achievements, Extracurricular, Contact), a
  **"Reset Link"** action that generates a fresh random token and invalidates the old
  link/QR entirely, and a real QR code (via the `qrcodejs` library) pointing at the
  student's actual public verification URL
- ✅ QR codes can be **downloaded as PNG** directly from the browser, or **saved to the
  student's account** via `api/save_qr.php`, which validates the PNG by its real magic
  bytes (not just trusting the upload's claimed type), stores it in `uploads/qr/`, and
  records it in the `qr_codes` table
- ✅ `portfolio/preview.php` — lets the student see exactly what a visitor would see,
  even before publishing, using the same renderer as the real public page
- ✅ `verification/verify.php` — the actual public, **unauthenticated** page a QR code or
  shared link opens. Reachable as the spec's pretty URL `/verify/student/{token}` (via the
  new root `.htaccess` rewrite rule) or the plain `verification/verify.php?token=...` fallback
- ✅ Root `.htaccess` added for the pretty verification URL (requires `mod_rewrite` and
  `AllowOverride All` — see the updated XAMPP setup steps below)

**Privacy rules enforced by the renderer/public page (Section 16 of the spec):**
- A portfolio is only ever shown publicly if it is **both** `is_published = 1` **and**
  its visibility is `public_link` or `public_qr` — a private or unpublished portfolio behaves
  exactly like an unknown/invalid token (same generic "not available" message), so the page
  can't be used to fingerprint which tokens exist
- Access is entirely token-based — the public URL never contains a database ID
- Only sections the student explicitly turned on in **Section Visibility** are rendered
- Certifications, Projects, and Internships only appear publicly if **both** `is_visible = 1`
  **and** `verification_status = 'verified'` — pending or rejected items are never shown to
  the public, even if the student marked them visible
- Achievements and Extracurricular Activities only need `is_visible = 1` (no verification
  concept for these, matching the spec)
- Private fields — address, date of birth, phone, uploaded raw documents, admin-only data —
  are never included in the renderer at all, regardless of any visibility flag

**Stage 7 (complete):**
- ✅ `ai/skill_engine.py` — the actual analysis logic: a hand-curated knowledge base mapping
  10 career paths to expected skills with priorities, plus gap-analysis and recommendation
  functions. **Honestly documented as a rule-based/knowledge-based expert system**, not an LLM —
  see the design note at the top of that file for why, and how to swap in a real LLM call later
  without touching any other file
- ✅ `ai/app.py` — a small Flask microservice exposing `/api/skill-gap`, `/api/recommendations`,
  and `/api/health`, kept completely separate from the PHP app per the spec's architecture
- ✅ `includes/ai_client.php` — the PHP-side HTTP client. Every function returns `null` on any
  failure (timeout, connection refused, bad JSON) instead of throwing, using the
  `AI_SERVICE_TIMEOUT` from `config/config.php` (default 4s) so a dead AI service can never hang
  the main app
- ✅ `ai/skill_gap.php` (student-facing) — gathers the student's actual skills and career
  interest, calls the AI service, **persists results** to `ai_skill_analysis` and
  `skill_recommendations`, always displays the most recently saved analysis (even across
  sessions), and shows a friendly "AI service currently unavailable" message with **no broken
  page** if the Python service isn't running
- ✅ `ai/portfolio_suggestions.php` (student-facing) — a checklist covering everything the spec
  lists (missing descriptions, few certifications, missing tech tags, missing links, weak bio,
  etc.). **Deliberately implemented entirely in PHP** as completeness checks over the student's
  own data rather than calling the Python service — so this feature keeps working even if the AI
  microservice is completely down, which is a real resilience story worth mentioning in a viva
- ✅ Both AI pages cross-link to each other and are reachable from the sidebar

**Stage 8, partial (Admin Student Management + Shared JS Module — complete):**
- ✅ `assets/js/main.js` — a real, reusable JS module (not framework-dependent) covering:
  auto-dismissing success alerts, live character counters (wired into the profile bio field),
  a generic `data-confirm="..."` attribute for form confirmations (replacing scattered inline
  `onsubmit="return confirm(...)"` calls in the new admin pages), a debounced live-filter helper
  for client-side table narrowing, file-input preview labels, and live password-match validation
  (wired into `auth/register.php` and `auth/reset_password.php` — mismatched passwords now show
  an inline warning as you type, not just after submitting)
- ✅ `admin/students.php` — full student search/management (Section 22 & 25 of the spec):
  search by name/student ID/email, filter by program/semester/account status, a live pending-
  verification-count badge per student pulled from all four verifiable tables in one query, and
  **Suspend/Reactivate** account actions that actually work — a suspended student's `users.status`
  flips to `'suspended'`, which `auth/login.php` already checks (from Stage 1), so a suspended
  account is truly locked out immediately, not just labeled differently in the UI
- ✅ `admin/student_view.php` — a full read-only profile view (academic records, skills,
  certifications, projects, internships, all with verification badges) plus the ability to
  **remove inappropriate Achievement/Extracurricular entries** specifically, per the spec's
  "Remove inappropriate records" requirement — deliberately scoped to only those two self-reported
  modules, since verified/rejected records already go through the proper verification workflow
  and shouldn't be silently deleted by an admin outside that process
- Both suspend/reactivate and record removal write a real `notifications` row to the affected
  student and a real `activity_logs` entry, consistent with every other admin action in the app

**Not yet built** (remaining piece of Stage 8): a dedicated notifications bell/list UI for
students (notifications are correctly created by every module — verification decisions, account
status changes, AI analysis completion, record removal — but a student currently has no in-app
place to read them beyond the dashboard's "Recent Notifications" card; checking the `notifications`
table directly in phpMyAdmin still works as a stopgap). Stage 9 (final security pass, test
documentation) is also still open.

**Landing Page (added on request, outside the numbered stages):**
- ✅ `index.php` now shows a real public **landing page** to guests (hero section, feature
  overview, "how it works" steps, and separate Student/Admin call-to-action cards) instead of
  redirecting straight to the login form. Logged-in users still skip it entirely and go straight
  to their dashboard, same as before. The login/register pages now link back to it.
- ✅ Updated with a more dynamic multi-color palette (purple → blue → cyan hero gradient,
  distinct accent colors per feature icon, colorful step-number circles, and colored role-card
  accents) instead of the original flat single-blue theme.

## Why this stack

- **PHP** — directly matches the proposal, runs natively on XAMPP, and is easy to explain
  line-by-line in a viva without a build step or framework "magic."
- **MySQL / phpMyAdmin** — relational integrity for verification workflows (foreign keys,
  cascading deletes) and a GUI you can show in a defense.
- **Bootstrap 5** — fast, responsive, no custom CSS framework to justify.
- **Python (Flask/FastAPI) for AI** — kept as a *separate* service so a student can explain
  "the PHP app calls a small Python API over HTTP" as one clean diagram, and so the AI service
  failing never takes down the main app (see `AI_SERVICE_TIMEOUT` in `config/config.php`).
- **PDO with prepared statements everywhere** — the standard, teachable way to prevent SQL
  injection in PHP.

## Folder Structure

```
student-identity-portfolio/
├── admin/              # Admin-only pages (dashboard.php built; others pending)
├── student/            # Student-only pages (dashboard.php built; others pending)
├── auth/               # register, login, logout, forgot/reset password (COMPLETE)
├── portfolio/          # Public portfolio generator + QR (pending)
├── verification/       # Public /verify/student/{token} page (pending)
├── api/                # Internal JSON endpoints for AJAX actions (pending)
├── ai/                 # Python AI microservice (pending)
├── config/             # config.php, db.php (COMPLETE)
├── database/           # schema.sql (COMPLETE)
├── uploads/            # student-uploaded files, organized by type
├── assets/css, js, images
├── includes/           # session.php, security.php, sidebar partials (COMPLETE)
├── index.php           # entry point, redirects by role (COMPLETE)
└── README.md
```

## Database

17 tables: `users`, `students`, `admin`, `academic_records`, `skills`, `student_skills`,
`certifications`, `projects`, `internships`, `achievements`, `extracurricular_activities`,
`portfolio`, `portfolio_sections`, `verification_requests`, `qr_codes`, `ai_skill_analysis`,
`skill_recommendations`, `notifications`, `activity_logs`.

Key relationships:
- `users` (1) → (1) `students` OR `admin`, split by `role`
- `students` (1) → (many) academic_records / certifications / projects / internships /
  achievements / extracurricular_activities / student_skills
- `students` (1) → (1) `portfolio` → (many) `portfolio_sections`
- `portfolio` (1) → (many) `qr_codes` (in practice usually one active QR per portfolio)
- Every verifiable record (`academic_records`, `certifications`, `projects`, `internships`)
  carries its own `verification_status` ENUM and an FK to the `admin` who reviewed it

### Import into phpMyAdmin

1. Open phpMyAdmin (`http://localhost/phpmyadmin`)
2. Click **Import**
3. Choose `database/schema.sql`
4. Click **Go** — this creates the `student_portfolio_system` database, all tables, and demo data

## XAMPP Setup

1. Install XAMPP (Apache + MySQL + PHP 8+)
2. Start **Apache** and **MySQL** from the XAMPP control panel
3. Copy the `student-identity-portfolio` folder into `C:\xampp\htdocs\` (or `/opt/lampp/htdocs/` on Linux)
4. Import `database/schema.sql` via phpMyAdmin (see above)
5. Open `config/config.php` and confirm `DB_USER`/`DB_PASS` match your MySQL setup
   (default XAMPP MySQL: user `root`, empty password — already the fallback)
6. Visit **http://localhost/student-identity-portfolio/**
7. You'll be redirected to the login page

**For the QR/pretty-URL verification links to work (`/verify/student/{token}`):** make sure
`mod_rewrite` is enabled in Apache (it is by default in XAMPP) and that `AllowOverride All` is
set for your `htdocs` directory in `httpd.conf` (XAMPP's default is usually already permissive
enough for this to work out of the box). If it doesn't, the portfolio page shows a fallback
`verification/verify.php?token=...` link that always works regardless of `.htaccess` support.

## AI Service Setup (Stage 7)

The AI features need a second, separate process running alongside XAMPP:

```bash
cd student-identity-portfolio/ai
pip install -r requirements.txt
python app.py
```

This starts the Flask service on `http://127.0.0.1:5000`, matching the default `AI_SERVICE_URL`
in `config/config.php`. Leave it running in its own terminal window. See `ai/README.md` for
details, including an honest explanation of what kind of "AI" this actually is (a rule-based
knowledge system, not an LLM) and how to swap in a real LLM call later if you want to extend it.

If this service isn't running, the main app still works — `ai/skill_gap.php` shows a graceful
"AI service currently unavailable" message instead of breaking, and `ai/portfolio_suggestions.php`
doesn't depend on this service at all.

## Demo Accounts (DEVELOPMENT ONLY — change before any real deployment)

| Role    | Email                 | Password     |
|---------|------------------------|--------------|
| Admin   | admin@example.com      | Admin@123    |
| Student | student@example.com    | Student@123  |

These hashes in `database/schema.sql` are real bcrypt hashes generated for these exact
passwords — login works immediately after import, no manual hashing needed.

## How to Test What's Built So Far

1. Import the database (above)
2. Go to `/auth/login.php`, log in as the demo student → you land on a dashboard showing
   real profile-completion %, verification counts, and module counts (all zero/low since
   the demo student has minimal seed data)
3. Log out, log in as the demo admin → dashboard shows real system-wide statistics
4. Try `/auth/register.php` to create a brand-new student account — it actually inserts
   into `users`, `students`, `portfolio`, and `portfolio_sections`
5. Try `/auth/forgot_password.php` with the demo student's email — it generates a real
   token and shows the reset link on-screen (no mail server configured in this environment)

## Security Checklist (Stage 1)

- [x] Passwords hashed with `password_hash()` (bcrypt), verified with `password_verify()`
- [x] All SQL uses PDO prepared statements (`PDO::ATTR_EMULATE_PREPARES => false`)
- [x] CSRF token required on every POST form
- [x] Session cookies: `httponly`, `SameSite=Lax`, `secure` when HTTPS
- [x] Session regenerated on login (fixation prevention)
- [x] Idle session timeout (2 hours, configurable)
- [x] Brute-force login throttling (5 attempts / 60s)
- [x] Role-based guards (`require_student_login()`, `require_admin_login()`)
- [x] Per-student ownership guard (`require_owns_student_record()`) — ready for use in
      upcoming CRUD modules
- [x] File upload validation: extension allow-list + real MIME-type check
- [x] Generic error messages to users; details go to `error_log()`, never to the browser
- [ ] Full file-upload wiring into certifications/projects/internships (next stage)

## Next Stages (in planned order)

1. ~~Student profile module (view/edit, photo upload)~~ ✅ Stage 2
2. ~~Academic records CRUD + admin verify/reject workflow~~ ✅ Stage 2
3. ~~Skills CRUD (technical + soft, proficiency levels)~~ ✅ Stage 3
4. ~~Certifications CRUD + secure document upload + admin verification~~ ✅ Stage 3
5. ~~Projects CRUD + image/document upload + visibility toggle~~ ✅ Stage 4
6. ~~Internships, Achievements, Extracurricular modules~~ ✅ Stage 5
7. ~~Portfolio generator + visibility settings + QR code generation + public verification page~~ ✅ Stage 6
8. ~~Python AI microservice (Flask) + PHP integration with graceful fallback~~ ✅ Stage 7
9. Notifications bell/list UI (admin student search & management ✅ done — see above)
10. Final security pass, test cases, viva documentation

## How to Test Stage 2

1. Log in as the demo student → go to **My Profile**, edit some fields, upload a photo → save →
   reload the page and confirm the changes persisted
2. Go to **Academic Records** → click **+ Add Record** → fill it in → it appears in the table
   with a yellow "Pending" badge
3. Log out, log in as the demo admin → go to **Verification Requests** → the new record appears
   in the pending queue → click **Verify** (or **Reject** with a reason)
4. Log back in as the student → the dashboard's verification counts and the record's badge have
   updated → a notification was created (visible via a future notifications UI; for now you can
   confirm it landed by checking the `notifications` table in phpMyAdmin)
5. Back in Academic Records, click **Edit** on the now-verified record and change something →
   save → note the status resets to "Pending," matching the spec's re-review requirement

## How to Test Stage 3

1. Log in as the demo student → go to **Skills** → **+ Add Skill** → try adding "Python" (it
   already exists in the master `skills` table from the seed data, so it links to the existing
   row instead of creating a duplicate) → add a new custom skill like "Docker" → confirm both
   appear under the correct Technical/Soft column with a proficiency dropdown
2. Change a skill's proficiency using the dropdown — it saves immediately (no separate save button)
3. Go to **Certifications** → **+ Add Certification** → fill in the details and upload a PDF or
   image file → it appears as a card with a "Pending" badge and a working "View uploaded file" link
4. Log in as admin → **Verification Requests** → both the pending academic record (from Stage 2
   testing) and the new certification appear together in one merged queue, correctly labeled
5. Verify or reject the certification → log back in as the student → badge and dashboard counts
   updated, notification recorded
6. Try uploading a non-PDF/image file (e.g. a `.txt` renamed to `.pdf`) to confirm the MIME-type
   check rejects it rather than trusting the file extension alone

## How to Test Stages 4 & 5

1. Log in as the demo student → **Projects** → **+ Add Project** → upload both an image and a
   document, add comma-separated technologies (e.g. `PHP, MySQL, Bootstrap`) → confirm the tech
   tags render as separate badges and both files are viewable/downloadable from the card
2. Toggle a project's visibility with the **Hide/Show** button → confirm the badge flips between
   "Visible" and "Hidden" immediately (this drives what will appear in the public portfolio once
   Stage 6 is built)
3. **Internships** → add one with only a start date (no end date) → confirm it displays as
   "... to Present"
4. **Achievements** → add one in each category to see the category icons/badges; try adding one
   with no document — confirm it's optional and doesn't block submission
5. **Extracurricular** → add a club or event; note there's no verification badge here, only a
   visibility toggle, since this module is self-reported by design
6. Log in as admin → **Verification Requests** → confirm the pending project and pending
   internship both show up in the same merged queue as academic records/certifications, each
   correctly labeled → verify one, reject another with a reason
7. Log back in as the student → check the dashboard's project/certification/internship counts
   and the individual module badges reflect the admin's decisions

## How to Test Stage 6

1. Log in as the demo student → verify at least one certification/project (via the admin
   account) so there's something that will actually show up publicly (remember: unverified
   items never appear on the public portfolio, even if marked visible)
2. Go to **My Portfolio** → note the visibility is "Private" and unpublished by default →
   turn on a few sections in **Section Visibility**, select **Public via QR / Link**, check
   **Publish portfolio**, and click **Save Settings**
3. A real QR code should now render, pointing at your actual public verification URL. Click
   **Download QR (PNG)** — a real, scannable PNG downloads. Click **Save QR to My Account** —
   confirm the success message, then check `uploads/qr/` and the `qr_codes` table to see the
   file and DB row it created
4. Click **Open public portfolio in a new tab** — confirm you see a clean, unauthenticated page
   showing only the sections/records you made visible (and only *verified* certs/projects/
   internships), with no address, DOB, phone, or admin-only info anywhere
5. Go back to **My Portfolio**, uncheck **Publish portfolio**, save, then reload the public link
   — confirm it now shows the generic "Portfolio Not Available" message rather than any error
   that would reveal the token was once valid
6. Click **Preview My Portfolio** from the sidebar/portfolio page while still logged in — it
   should render your portfolio even though it's unpublished, since only you can see the preview
7. Click **Reset Link** — confirm the old public URL and QR now show "Portfolio Not Available,"
   and a fresh link/QR must be generated to share again

## How to Test Stage 7

1. Start the AI service (see "AI Service Setup" above) in its own terminal
2. Log in as the demo student → make sure a career interest is set in **My Profile** (e.g. "Web
   Development") and a few skills are added (try HTML, CSS, PHP, MySQL to match the seed data)
3. Go to **AI Skill Analysis** → click **Run Analysis** → confirm real results appear: matched
   strengths with categories, prioritized gaps with color-coded badges, a written summary, and a
   recommendations table with reasons and suggested learning directions
4. Reload the page (or log out and back in) — confirm the same analysis is still shown, proving
   it was actually saved to the database rather than only existing for one request
5. Click **Run Analysis** again — confirm it replaces the old recommendations rather than piling
   up duplicates (check the `skill_recommendations` table row count in phpMyAdmin if curious)
6. **Stop the Python service** (Ctrl+C in its terminal) → click **Run Analysis** again → confirm
   you get a friendly "AI service currently unavailable" message, the page doesn't crash, and the
   previous analysis is still displayed below the message
7. Go to **Portfolio Improvement Suggestions** → confirm this page still works perfectly even
   with the AI service stopped, since it doesn't depend on it — try adding/removing a project
   description and reloading to see a checklist item flip between ⬜ and ✅
8. Restart the Python service and confirm **AI Skill Analysis** works again without needing to
   restart Apache/PHP — the two are fully independent processes, as designed

## How to Test the Landing Page

1. Log out (or open an incognito window) → visit `http://localhost/student-identity-portfolio/`
   → confirm you see the landing page (hero, features, "how it works", role cards) rather than
   being redirected straight to the login form
2. Click **Login** or **Get Started** in the top nav → confirm they go to the right pages
3. Log in as either demo account → visit the root URL again → confirm you're redirected straight
   to your dashboard this time, skipping the landing page entirely
4. From the login or register page, click the small "← Student Identity & Portfolio System" link
   above the form title → confirm it takes you back to the landing page

## How to Test Admin Student Management

1. Log in as admin → **Manage Students** → confirm the demo student appears in the list with a
   pending-items badge if you have any unverified records sitting around from earlier testing
2. Try each filter: search "Aashish" (or whatever name you registered), filter by program,
   filter by account status → confirm the result list narrows correctly, and combine two filters
   at once to confirm they AND together rather than override each other
3. Click **View** on a student → confirm you see their full academic records, skills,
   certifications, projects, and internships with verification badges, read-only
4. Add an achievement and an extracurricular activity as the student first (if you don't have
   any), then as admin click **Remove** next to one of them → confirm it disappears from the
   student view and that a notification was created for the student (check the `notifications`
   table, or the student dashboard's "Recent Notifications" card)
5. Click **Suspend Account** → confirm the badge flips to "Suspended" → log out → try logging in
   as that student → confirm login is rejected with "Invalid email or password" (suspended
   accounts fail the same way as wrong credentials, so a suspended student can't tell the
   difference — this avoids leaking account status to someone who might not be the account owner)
6. Log back in as admin → **Reactivate Account** → confirm the student can log in again
7. On the register or reset-password page, type mismatched passwords → confirm the inline "Passwords
   do not match" warning appears live, before you even submit the form (powered by
   `assets/js/main.js`)
