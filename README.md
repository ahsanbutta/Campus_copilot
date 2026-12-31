# Campus Copilot — Minhaj University Lahore (FYP / Production Portal)

**Live Deployment:** https://campuscopilot-alpha.vercel.app/  
**Positioning:** Independent student project built for **Minhaj University Lahore (MUL)** students. **Not the official university website.** Official CMS portal: https://cms.mul.edu.pk

---

## 1. Problem & Solution
University students constantly check WhatsApp groups and CMS portals for lecture times, room changes, assignment deadlines, attendance thresholds, and fee dates.

**Campus Copilot** solves this with:
- **Zero-Manual Section Schedules:** Admin or verified CR enters a section's timetable & assignments once (`admin/sections.php`). Every student who selects that Program + Semester + Section automatically receives all lectures, deadlines, and change alerts—merged with private `Personal` items.
- **Smart Import (`import.php`):** Upload timetables as CSV, ICS, PDF, or screenshot (Vision AI when `AI_API_KEY` is configured) with an editable confirmation screen and automatic duplicate skipping.
- **Real Server-Side Tool-Calling AI Assistant (`chat.php` + `includes/ai_client.php`):** Reads the student's live schedule, pending assignments, 75% attendance buffer, fee status, and notifications. Write actions always show an on-screen confirmation card. Shows an honest unconfigured state if `AI_API_KEY` is not set.
- **Permission-Gated Assignment Helper (`assignment_helper.php` + `download_assignment.php`):** Before/After review, selective approval, and pure-PHP **PDF & DOCX export with Minhaj University Lahore cover page**, followed by manual upload on `cms.mul.edu.pk`.
- **24/7 Multi-Channel Automation:** In-App, Email (SMTP), WhatsApp Cloud API (opt-in + approved templates), and PWA Web Push (VAPID), governed by quiet hours (`23:00–06:00` `Asia/Karachi`) and unique `dedupe_key`s so nothing is ever sent twice.

---

## 2. Architecture
- **Frontend:** Semantic HTML5, CSS3 design system (Dark/Light mode, mobile-first, minified assets), Vanilla JS, PWA (`manifest.json`, `sw.js`).
- **Backend:** Pure PHP 8.2 (no framework) via single-function Vercel router (`api/index.php`) or Apache/XAMPP (`.htaccess`).
- **Persistent Database:** Hosted **TiDB Cloud Serverless MySQL** (TLS/SSL, `Asia/Karachi` `+05:00` synced, MySQL-backed sessions in `php_sessions`). Data survives every Vercel redeploy.
- **Automation Flow:**
  `External 1-Min Cron (cron-job.org) → /scheduler?key=CRON_SECRET → Automation Jobs → notification_queue (dedupe_key UNIQUE) → SMTP / WhatsApp Cloud API / Web Push / In-App`

### Core AI Assistant Tools (`includes/ai_client.php`)
- **Read tools:** `get_today_lectures`, `get_week_timetable`, `get_pending_assignments`, `get_attendance_status` (with 75% buffer), `get_fee_status`, `get_notifications`
- **Confirmation-gated write tools:** `create_reminder`, `add_personal_task`, `mark_assignment_done` (queued in `ai_pending_actions`, executed only via `api/ai_action.php` after explicit student confirmation)

---

## 3. Environment Variables (Names Only — Never Commit Secrets)
See [.env.example](.env.example) for the full template.

| Variable | Purpose |
|---|---|
| `APP_URL` | Canonical live domain (e.g. `https://campuscopilot-alpha.vercel.app`) for dynamic `sitemap.xml`, `robots.txt`, canonicals, and emails |
| `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`, `DB_SSL` | Persistent MySQL / TiDB Cloud connection |
| `ADMIN_SETUP_TOKEN` | Required one-time token to initialize an empty admin password (permanently disabled once set) |
| `CRON_SECRET` | Protects `/scheduler`, `/db-init`, and `/db-migrate` |
| `SMTP_HOST`, `SMTP_PORT`, `SMTP_SECURE`, `SMTP_USER`, `SMTP_PASS`, `MAIL_FROM_EMAIL`, `MAIL_FROM_NAME` | Live SMTP email delivery |
| `AI_API_KEY`, `AI_MODEL`, `AI_BASE_URL` | Server-side LLM & Vision extraction (optional; honest notice shown if unset) |
| `WHATSAPP_API_TOKEN`, `WHATSAPP_PHONE_NUMBER_ID`, `WHATSAPP_VERIFY_TOKEN`, `WHATSAPP_APP_SECRET`, `WHATSAPP_TEMPLATE_LECTURE`, `WHATSAPP_TEMPLATE_ALERT` | Official Meta WhatsApp Cloud API |
| `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY`, `VAPID_SUBJECT` | PWA Web Push keys |
| `GOOGLE_SITE_VERIFICATION` | Optional Google Search Console verification tag |

### WhatsApp Templates (Outside 24-Hour Window)
- `campus_lecture_reminder`: `"Reminder: Your lecture {{1}} starts in {{2}} minutes in {{3}}."`
- `campus_general_alert`: `"Campus Copilot Alert: {{1}}"`

---

## 4. Deployment & Cron Scheduling
- **Vercel Free Plan:** Deployed via `vercel.json` (`vercel-php@0.7.3`) + `api/index.php` (1 serverless function).
- **Database Migrations:** Run `https://<APP_URL>/db-migrate?key=<CRON_SECRET>` after updates (non-destructive, idempotent).
- **Cron Scheduling (Honest Note):** Vercel Hobby plan restricts native Vercel Cron to once/day. Therefore, **active 1-minute scheduling** is powered by an external cron service (e.g., **cron-job.org**) calling `https://<APP_URL>/scheduler?key=<CRON_SECRET>` every 1 minute. On local XAMPP, Windows Task Scheduler runs `cron/run_scheduler.php`.

---

## 5. 2-Minute Viva Demo Script
1. **Public SEO & Clean URLs:** Visit `/`, `/features`, `/articles`, `/sitemap.xml`, `/robots.txt` (verify zero admin links, real domain, `301` redirect from `/features.php` → `/features`).
2. **Hidden Admin Security:** Open `/admin` directly → show locked/token-protected setup or admin login (with rate-limiting & `admin_audit_log`).
3. **Section-Shared Automation:** In `admin/sections.php`, publish a lecture/assignment for `BSCS Sem 4 Sec A` → register a new student in `BSCS Sem 4 Sec A` → lectures & assignments appear automatically without manual entry.
4. **Smart Import:** Upload a CSV timetable in `import.php` → review editable confirmation screen → save → re-upload same CSV to prove duplicate skipping.
5. **AI Assistant & Doc Export:** Ask AI Chat about today's lectures/deadlines; approve a draft in `assignment_helper.php` and download formatted **PDF** & **DOCX** with cover page, then show the manual `cms.mul.edu.pk` upload flow.
6. **Live Automation:** Trigger `/scheduler?key=...` and verify real SMTP delivery + dedupe prevention.

---

## 6. Honest Limitations & Future Scope
- **No Official MUL CMS API:** `cms.mul.edu.pk` provides no public API; Campus Copilot **never** asks for or stores CMS passwords and **never** auto-uploads.
- **WhatsApp Business Templates:** Outbound reminders outside the 24-hour window require Meta template approval; unapproved/unconfigured sends remain honestly logged/queued.
- **AI Key & Billing:** Live LLM tool calling requires a funded `AI_API_KEY` on the server.
- **Future Scope:** Official university SSO/API integration, native Android/iOS push app, and automated CR verification workflow.
