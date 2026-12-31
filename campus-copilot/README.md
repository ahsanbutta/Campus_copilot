# Campus Copilot — Minhaj University Lahore Student Portal

**Web Technologies Semester Project** · Plain HTML + CSS + JavaScript, PHP (no framework), MySQL (PDO), XAMPP-ready

Campus Copilot is a complete, multi-page university student portal and automated LMS workspace for **Minhaj University Lahore, Pakistan**, featuring a Dark/Light UI design system, hardened security (CSRF, bcrypt, external `.env` secrets, no default admin password), multi-channel background automation (In-App, SMTP Email, Official WhatsApp Cloud API, Browser Push/Alarm with Quiet Hours & Retries), a ChatGPT-style AI Assistant + Assignment Helper (Before/After diff), and a transparent MUL CMS Hub with a SHA-256 Submission Audit Log.

> **Honesty & Data Integrity Notice:**
> - **Verified Seed Data Only:** Minhaj University Lahore, Muhammad Ahsan (BSCS 2024–2028, Roll No 050), verified courses/instructors, fee challan due date `25-12-2026` (exact amount unknown — never invented), and CMS `cms.mul.edu.pk`.
> - **Sample Data:** Everything unverified (sample timetable seed, rooms, date sheet, scholarships, events, lost & found) is explicitly labelled **`SAMPLE`**.
> - **MUL CMS API Research Finding:** `cms.mul.edu.pk` has **no official public student API**. Campus Copilot **never** asks for or stores CMS passwords and **never** auto-uploads assignments. Students prepare their verified final file (with SHA-256 checksum), upload manually on `cms.mul.edu.pk`, and confirm submission in the Audit Log.
> - **Email/WhatsApp vs. Browser Alarm:** Scheduled Email/WhatsApp jobs run even when your laptop is off on live hosting with cron. Browser Push + soft chime (`assets/alarm.wav`) fire while the website is open in the browser (and respect Quiet Hours and the Profile mute toggle).

---

## 1. XAMPP Setup & Database Import

1. Install **XAMPP** and start **Apache** and **MySQL**.
2. Copy the `campus-copilot` folder into `C:\xampp\htdocs\campus-copilot`.
3. Open **phpMyAdmin** (`http://localhost/phpmyadmin`), click **Import**, select `database.sql`, and click **Go** (import **once** only).
4. Open `http://localhost/campus-copilot` in your browser.

---

## 2. Security & External Secrets Setup (`.env`)

All secrets are loaded from an external `.env` file **outside** the public webroot — never stored in public PHP files.
1. Copy `.env.example` outside `htdocs`:
   - On XAMPP: `C:\xampp\campus-copilot.env`
   - Or one level above `campus-copilot`: `../.env`
2. Configure optional integrations inside that file:
   - **SMTP Email (PHPMailer / Native SMTP):** `SMTP_HOST`, `SMTP_PORT`, `SMTP_SECURE`, `SMTP_USER`, `SMTP_PASS`, `MAIL_FROM_EMAIL`
   - **Official WhatsApp Cloud API:** `WHATSAPP_TOKEN`, `WHATSAPP_PHONE_ID`, `WHATSAPP_TEMPLATE_LECTURE`, `WHATSAPP_TEMPLATE_ALERT`
   - **Server-Side AI Key (Optional):** `OPENAI_API_KEY` (never exposed to the browser; portal works offline without it)
3. **No Default Admin Password:** `database.sql` ships with an empty admin password hash. Initialize the administrator password (`2024s-mulbscs-050@mul.edu.pk`) once via:
   - Direct hidden URL: `http://localhost/campus-copilot/admin/login.php` (**Set Administrator Password** — disables itself permanently once set), OR
   - CLI: `C:\xampp\php\php.exe "C:\xampp\htdocs\campus-copilot\cron\setup_admin.php" "YourStrongPassword"`

---

## 3. Scheduling Background Automation (`/cron`)

Master scheduler script: `cron/run_scheduler.php` (runs all due enabled jobs, enforces quiet-hours deferral, deduplicates via `sent_reminders`, and runs `retry_deliveries` with 5m → 15m → 45m exponential backoff up to 3 retries).

- **XAMPP (Windows Task Scheduler):** Repeat every 1 minute → Program `C:\xampp\php\php.exe`, Arguments `"C:\xampp\htdocs\campus-copilot\cron\run_scheduler.php"`.
- **Live Hosting (cPanel / Linux Cron):**
  ```cron
  * * * * * /usr/bin/php /home/USER/public_html/campus-copilot/cron/run_scheduler.php >> /home/USER/campus_cron.log 2>&1
  ```
- **Manual Single-Job Test:** `C:\xampp\php\php.exe "C:\xampp\htdocs\campus-copilot\cron\run_job.php" lecture_reminders`

---

## 4. Page Map

### Public Website (Top Navigation, Dark/Light Toggle, Zero Admin Links)
- `index.php` — Home (hero, capabilities, 4 AI agents, automation overview, how it works, FAQ teaser, CTA)
- `features.php`, `about.php`, `faq.php`, `contact.php`, `login.php`, `register.php`

### Authenticated LMS Workspace (Sidebar Navigation)
- `dashboard.php` — Animated KPI cards, Today's Lectures, Pending Deadlines with countdowns, Attendance % with 75% warnings, Fee Due Date, Recent Alerts, and Dark/Light SVG charts
- `chat.php` — ChatGPT-style AI Assistant with persistent threads (`chat_threads` / `chat_messages`) answering from the student's own timetable, attendance, assignments, and fees
- `assignment_helper.php` — Upload `.txt`/`.md`/`.docx` + explicit permission → Grammar/Structure/Formatting suggestions → Before/After diff comparison → selective save & download
- `timetable.php` — Private per-student weekly view (Mon–Sat), live In Progress / Next Lecture indicator
- `attendance.php` — Per-lecture Present/Absent marking, per-subject %, 75% warnings
- `assignments.php` — Due-date countdowns & permission-gated workflow
- `notifications.php` — Unified read/unread inbox + Service Worker (`sw.js`) browser push & soft chime
- `automation.php` — Automation Dashboard (8 jobs, on/off switches, Run Now, Multi-Channel Delivery Log & Retry Queue)
- `cms.php` — MUL CMS Hub (Final File Preparation with SHA-256 checksum, Submission Audit Log, official `cms.mul.edu.pk` links, safe CSV/TXT importer)
- `courses.php`, `resources.php`, `portal.php`, `profile.php` (channels, WhatsApp opt-in, lead timing 5/10/15/30 min, quiet hours, mute chime)
- `tools.php` — Tools Hub: `gpa.php`, `planner.php`, `analyzer.php`, `explainer.php`, `fyp.php`, `scholarships.php`, `rooms.php`, `lostfound.php`, `events.php`, `complaints.php`, `digest.php`

### Protected Administration (Direct URL Only)
- `admin/login.php` — Hidden administrator sign-in / first-time password setup
- `admin.php` — At-risk students, submission stats, announcements composer, FAQ/assignment/resource CRUD, automation status
