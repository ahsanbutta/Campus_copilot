-- ============================================================
-- Campus Copilot — Minhaj University Lahore
-- Database: campus_copilot (100% English Schema & Seed Data)
-- ============================================================
-- XAMPP Setup:
--   1. Open phpMyAdmin (http://localhost/phpmyadmin)
--   2. Click Import, select database.sql, and click Go
--   3. Or via CLI: mysql -u root < database.sql
--
-- DATA INTEGRITY NOTE:
-- Only verified real facts are seeded as real records (Minhaj
-- University Lahore, Muhammad Ahsan BSCS 2024-2028 Roll No 050,
-- verified courses/teachers, fee challan due 25-12-2026, CMS
-- cms.mul.edu.pk). Fee amount is unknown and never invented.
-- All unverified demo records are explicitly labelled SAMPLE.
-- ============================================================

CREATE DATABASE IF NOT EXISTS campus_copilot
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE campus_copilot;

-- ---------- Users (Students & Admin) ----------
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    roll_no VARCHAR(20) NOT NULL,
    program VARCHAR(100) NOT NULL DEFAULT 'BSCS',
    batch VARCHAR(20) NOT NULL DEFAULT '',
    email VARCHAR(120) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL COMMENT 'bcrypt hash - plain text passwords are never stored',
    role ENUM('student','admin') NOT NULL DEFAULT 'student',
    pref_email_lectures TINYINT(1) NOT NULL DEFAULT 1,
    pref_email_assignments TINYINT(1) NOT NULL DEFAULT 1,
    pref_email_fees TINYINT(1) NOT NULL DEFAULT 1,
    pref_email_digest TINYINT(1) NOT NULL DEFAULT 1,
    pref_inapp TINYINT(1) NOT NULL DEFAULT 1,
    pref_browser_push TINYINT(1) NOT NULL DEFAULT 1,
    pref_alarm_sound TINYINT(1) NOT NULL DEFAULT 1,
    pref_whatsapp_optin TINYINT(1) NOT NULL DEFAULT 0,
    whatsapp_phone VARCHAR(25) NULL,
    reminder_lead_minutes SMALLINT NOT NULL DEFAULT 10,
    quiet_hours_enabled TINYINT(1) NOT NULL DEFAULT 0,
    quiet_start TIME NOT NULL DEFAULT '22:00:00',
    quiet_end TIME NOT NULL DEFAULT '07:00:00',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Seeded Admin Profile: Muhammad Ahsan, Roll No 050, BSCS 2024-2028
-- NO default password is shipped. Set the admin password once via
-- admin/login.php (First-Time Setup) or CLI: php cron/setup_admin.php
INSERT INTO users (name, roll_no, program, batch, email, password_hash, role) VALUES
('Muhammad Ahsan', '050', 'BSCS', '2024-2028', '2024s-mulbscs-050@mul.edu.pk', '', 'admin');

-- ---------- Courses (Verified MUL BSCS Courses) ----------
CREATE TABLE IF NOT EXISTS courses (
    id INT AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(20) NOT NULL UNIQUE,
    title VARCHAR(150) NOT NULL,
    teacher VARCHAR(100),
    note VARCHAR(255)
);

INSERT INTO courses (code, title, teacher, note) VALUES
('COMP340', 'Parallel & Distributed Computing', 'Mehroz Khalid', NULL),
('COMP336', 'Web Designing and Development', 'M. Ahmad Hanif', NULL),
('COMP338', 'COMP338', 'Samama Abbas', 'Verify full course title on CMS portal (cms.mul.edu.pk).'),
('COMP343', 'COMP343', NULL, 'Verify course title and instructor on CMS portal (cms.mul.edu.pk).'),
('AHSS101', 'Life of Holy Prophet (PBUH)', 'Dr. Muhammad Sarwar Hussain', NULL),
('MNGT204', 'Introduction to Management', 'Dr. Muhammad Khalid Shahid', NULL),
('NAVTTC-AI', 'AI for Everyone - Batch I', NULL, 'NAVTTC course (verified attendance: 85%).');

-- ---------- Assignments ----------
CREATE TABLE IF NOT EXISTS assignments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    course_id INT,
    title VARCHAR(200) NOT NULL,
    description TEXT,
    total_marks INT,
    marks_obtained INT,
    due_date DATE,
    status ENUM('pending','submitted','graded') NOT NULL DEFAULT 'pending',
    workflow_status ENUM('none','draft_ready','ready_to_upload') NOT NULL DEFAULT 'none',
    ai_draft TEXT NULL,
    teacher_confirmed TINYINT(1) NOT NULL DEFAULT 0,
    topic_confirmed TINYINT(1) NOT NULL DEFAULT 0,
    is_sample TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE SET NULL
);

INSERT INTO assignments (course_id, title, description, total_marks, marks_obtained, due_date, status, is_sample) VALUES
((SELECT id FROM courses WHERE code='COMP340'),
 'COMP340 Assignment 3',
 'Q1 decomposition and overhead; Q2 speedup and Amdahl''s law; Q3 load balancing and scalability; Q4 Work-Span and Gustafson''s law.',
 30, NULL, '2026-11-24', 'pending', 0),
((SELECT id FROM courses WHERE code='COMP340'),
 'COMP340 Lab Task - Flynn''s Taxonomy',
 'Task 1 SISD factorial; Task 2 SIMD NumPy array; Task 3 MISD; Task 4 MIMD. Submitted on CMS portal.',
 20, NULL, '2026-12-01', 'submitted', 0),
((SELECT id FROM courses WHERE code='AHSS101'),
 'AHSS101 Assignment - Honesty in Weights and Measures',
 'Topic: Ethics of fair measurement and honesty in trade. Submitted.',
 8, NULL, NULL, 'submitted', 0),
((SELECT id FROM courses WHERE code='COMP338'),
 'COMP338 Assignment #1',
 'Submitted after full review and formatting.',
 25, 23, NULL, 'graded', 0),
((SELECT id FROM courses WHERE code='MNGT204'),
 'MNGT204 Monograph - Engro Fertilizers Limited (EFERT)',
 'Monograph on PSX-listed firm Engro Fertilizers Limited (EFERT). Emailed to instructor on 04-12-2026 for class hand-in (not a CMS submission).',
 NULL, NULL, NULL, 'submitted', 0),
((SELECT id FROM courses WHERE code='COMP336'),
 '[SAMPLE] COMP336 Final Project (Web Technologies)',
 'SAMPLE entry for demonstration. Confirm actual project details and due date with your instructor.',
 50, NULL, '2026-12-18', 'pending', 1);

-- ---------- FAQs (Knowledge Base for FAQ Page & AI Agents) ----------
CREATE TABLE IF NOT EXISTS faqs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    question VARCHAR(255) NOT NULL,
    answer TEXT NOT NULL,
    keywords VARCHAR(255) NOT NULL,
    category VARCHAR(50) DEFAULT 'general'
);

INSERT INTO faqs (question, answer, keywords, category) VALUES
('How do I submit an assignment on the CMS portal?',
 'Sign in at cms.mul.edu.pk, open your course, select the assignment, and upload your finalized PDF manually. Double-check your file before submitting because CMS locks submissions afterward. Campus Copilot never uploads files automatically.',
 'cms,submit,assignment,upload,portal',
 'cms'),
('Where do I upload my paid fee challan?',
 'After paying your semester fee via Meezan Bank, Finja, or Easypaisa (through Finja), upload the paid challan receipt directly on the official CMS portal (cms.mul.edu.pk).',
 'challan,fee,upload,paid,payment,meezan,finja,easypaisa',
 'fee'),
('What should I do if an assignment deadline has passed?',
 'Contact your course instructor promptly with a brief, clear explanation and request an extension. Do not attempt to upload late work without instructor approval.',
 'deadline,late,extension,overdue,missed',
 'assignments'),
('How do I sign in to the university CMS portal?',
 'Visit cms.mul.edu.pk and sign in using your Minhaj University Lahore student ID (for example, 2024s-mulbscs-050) and password.',
 'cms,login,sign in,password,username',
 'cms'),
('When is the semester fee challan due?',
 'The semester fee challan is due on 25-12-2026. Check your exact payable amount on cms.mul.edu.pk — Campus Copilot does not display or estimate fee amounts. Payment is accepted via Meezan Bank, Finja, and Easypaisa.',
 'fee,challan,due,date,when,amount',
 'fee'),
('Where can I check my assignment marks and grades?',
 'Official marks are posted on cms.mul.edu.pk alongside your submitted work. You can also record your scores in the GPA Calculator & Grade Predictor to estimate final exam targets.',
 'marks,grades,result,score,gpa',
 'marks'),
('Why is my timetable empty after registering?',
 'Every student manages a private timetable. After signing in, open the Timetable page and add your weekly lectures (Monday to Saturday). Your Dashboard and 10-minute lecture reminders will automatically use your schedule.',
 'timetable,empty,schedule,add,classes,lectures',
 'timetable'),
('How does the permission-gated assignment workflow work?',
 'On the Assignments page, confirm both the assignment topic and instructor to generate an AI study draft. After reviewing and finalizing your own work, request upload permission, approve it in the queue, upload manually on cms.mul.edu.pk, and then mark it as uploaded.',
 'workflow,draft,ai,permission,queue,upload',
 'assignments');

-- ---------- Timetable (Per-student; user_id NULL = SAMPLE demo seed, hidden from students) ----------
CREATE TABLE IF NOT EXISTS timetable (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL COMMENT 'NULL = SAMPLE demo row (never shown to logged-in students)',
    course_id INT,
    day_of_week TINYINT NOT NULL COMMENT '1=Mon, 2=Tue, 3=Wed, 4=Thu, 5=Fri, 6=Sat, 7=Sun',
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    room VARCHAR(50),
    is_sample TINYINT(1) NOT NULL DEFAULT 1,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE SET NULL
);

INSERT INTO timetable (user_id, course_id, day_of_week, start_time, end_time, room, is_sample) VALUES
(NULL, (SELECT id FROM courses WHERE code='COMP340'), 1, '09:00:00', '10:30:00', 'Sample Room 1', 1),
(NULL, (SELECT id FROM courses WHERE code='COMP336'), 1, '11:00:00', '12:30:00', 'Sample Room 1', 1),
(NULL, (SELECT id FROM courses WHERE code='COMP338'), 2, '09:00:00', '10:30:00', 'Sample Room 2', 1),
(NULL, (SELECT id FROM courses WHERE code='MNGT204'), 2, '11:00:00', '12:30:00', 'Sample Room 2', 1),
(NULL, (SELECT id FROM courses WHERE code='COMP343'), 3, '09:00:00', '10:30:00', 'Sample Room 1', 1),
(NULL, (SELECT id FROM courses WHERE code='AHSS101'), 3, '11:00:00', '12:30:00', 'Sample Room 1', 1),
(NULL, (SELECT id FROM courses WHERE code='COMP340'), 4, '09:00:00', '10:30:00', 'Lab (Sample)', 1),
(NULL, (SELECT id FROM courses WHERE code='COMP336'), 4, '11:00:00', '12:30:00', 'Lab (Sample)', 1),
(NULL, (SELECT id FROM courses WHERE code='COMP338'), 5, '09:00:00', '10:30:00', 'Sample Room 2', 1),
(NULL, (SELECT id FROM courses WHERE code='COMP336'), 6, '09:00:00', '10:30:00', 'Sample Room 1', 1),
(NULL, (SELECT id FROM courses WHERE code='COMP343'), 6, '11:00:00', '12:30:00', 'Sample Room 2', 1);

-- ---------- Fees ----------
CREATE TABLE IF NOT EXISTS fees (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(150) NOT NULL,
    due_date DATE NOT NULL,
    pay_via VARCHAR(255) NOT NULL,
    amount_note VARCHAR(255) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'unpaid'
);

INSERT INTO fees (title, due_date, pay_via, amount_note, status) VALUES
('Semester Fee Challan', '2026-12-25', 'Meezan Bank / Finja / Easypaisa',
 'Amount is not stored here — check your exact payable amount on cms.mul.edu.pk.',
 'unpaid');

-- ---------- Attendance (Per-student) ----------
CREATE TABLE IF NOT EXISTS attendance (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL COMMENT 'NULL = shared/SAMPLE seed row',
    course_id INT,
    attended INT NOT NULL DEFAULT 0,
    total INT NOT NULL DEFAULT 0,
    is_sample TINYINT(1) NOT NULL DEFAULT 0,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE SET NULL
);

INSERT INTO attendance (user_id, course_id, attended, total, is_sample) VALUES
(1, (SELECT id FROM courses WHERE code='NAVTTC-AI'), 17, 20, 0),
(NULL, (SELECT id FROM courses WHERE code='COMP340'), 18, 24, 1),
(NULL, (SELECT id FROM courses WHERE code='COMP336'), 20, 24, 1);

-- ---------- Per-lecture Attendance Log ----------
CREATE TABLE IF NOT EXISTS attendance_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    course_id INT,
    lecture_date DATE NOT NULL,
    status ENUM('present','absent') NOT NULL,
    note VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE SET NULL
);

-- ---------- Grades (GPA Calculator & Grade Predictor — SAMPLE) ----------
CREATE TABLE IF NOT EXISTS grades (
    id INT AUTO_INCREMENT PRIMARY KEY,
    course_id INT,
    assessment VARCHAR(50) NOT NULL COMMENT 'midterm, quiz, assignment, final',
    marks_obtained DECIMAL(5,2),
    total_marks DECIMAL(5,2) NOT NULL,
    weightage DECIMAL(5,2) NOT NULL COMMENT 'percentage, e.g. 30 = 30%',
    is_sample TINYINT(1) NOT NULL DEFAULT 0,
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE SET NULL
);

INSERT INTO grades (course_id, assessment, marks_obtained, total_marks, weightage, is_sample) VALUES
((SELECT id FROM courses WHERE code='COMP340'), 'midterm', 18, 30, 30, 1),
((SELECT id FROM courses WHERE code='COMP340'), 'quiz', 8, 10, 10, 1),
((SELECT id FROM courses WHERE code='COMP340'), 'assignment', 25, 30, 20, 1),
((SELECT id FROM courses WHERE code='COMP340'), 'final', NULL, 100, 40, 1);

-- ---------- Exams (Date-Sheet Study Planner — SAMPLE) ----------
CREATE TABLE IF NOT EXISTS exams (
    id INT AUTO_INCREMENT PRIMARY KEY,
    course_id INT,
    exam_title VARCHAR(150) NOT NULL,
    exam_date DATE NOT NULL,
    topics TEXT COMMENT 'Comma-separated topics',
    is_sample TINYINT(1) NOT NULL DEFAULT 1,
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE SET NULL
);

INSERT INTO exams (course_id, exam_title, exam_date, topics, is_sample) VALUES
((SELECT id FROM courses WHERE code='COMP340'), '[SAMPLE] COMP340 Final Exam', '2026-12-18', 'Amdahl Law, Speedup, Flynn Taxonomy, Load Balancing, Work-Span, Gustafson Law', 1),
((SELECT id FROM courses WHERE code='COMP336'), '[SAMPLE] COMP336 Final Exam', '2026-12-20', 'HTML Forms, CSS Grid & Flexbox, JavaScript DOM, PHP PDO & Sessions', 1),
((SELECT id FROM courses WHERE code='COMP338'), '[SAMPLE] COMP338 Final Exam', '2026-12-22', 'Core Concepts, String Operations, Token Generation', 1);

-- ---------- Topics (Past-Paper Analyzer — SAMPLE) ----------
CREATE TABLE IF NOT EXISTS topics (
    id INT AUTO_INCREMENT PRIMARY KEY,
    course_id INT,
    topic VARCHAR(150) NOT NULL,
    frequency INT NOT NULL DEFAULT 0,
    sample_question TEXT,
    is_sample TINYINT(1) NOT NULL DEFAULT 1,
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE SET NULL
);

INSERT INTO topics (course_id, topic, frequency, sample_question, is_sample) VALUES
((SELECT id FROM courses WHERE code='COMP340'), 'Amdahl Law', 5, 'Explain Amdahl''s Law and calculate maximum speedup when 20% of a program is sequential.', 1),
((SELECT id FROM courses WHERE code='COMP340'), 'Flynn Taxonomy', 4, 'Compare all four architectures in Flynn''s Taxonomy (SISD, SIMD, MISD, MIMD) with examples.', 1),
((SELECT id FROM courses WHERE code='COMP340'), 'Speedup & Efficiency', 4, 'Define parallel speedup and efficiency. How does communication overhead affect scalability?', 1),
((SELECT id FROM courses WHERE code='COMP340'), 'Load Balancing', 3, 'Differentiate between static and dynamic load balancing in distributed systems.', 1),
((SELECT id FROM courses WHERE code='COMP340'), 'Work-Span Model', 2, 'Explain the Work-Span model and critical path length in parallel algorithms.', 1),
((SELECT id FROM courses WHERE code='COMP336'), 'JavaScript DOM', 5, 'How does event delegation work in the DOM? Write a clean JavaScript example.', 1),
((SELECT id FROM courses WHERE code='COMP336'), 'HTML Forms', 4, 'Compare HTTP GET and POST in HTML forms and explain server-side validation.', 1),
((SELECT id FROM courses WHERE code='COMP336'), 'CSS Layout', 3, 'When should you use CSS Grid versus Flexbox for responsive web layouts?', 1),
((SELECT id FROM courses WHERE code='COMP336'), 'PHP Sessions & PDO', 3, 'Explain how PHP sessions and PDO prepared statements protect against SQL injection.', 1);

-- ---------- Scholarships (SAMPLE — verify official criteria on HEC/PEEF/MUL websites) ----------
CREATE TABLE IF NOT EXISTS scholarships (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    provider VARCHAR(100) NOT NULL,
    min_marks INT,
    max_income INT,
    amount_note VARCHAR(255),
    deadline DATE,
    is_sample TINYINT(1) NOT NULL DEFAULT 1
);

INSERT INTO scholarships (name, provider, min_marks, max_income, amount_note, deadline, is_sample) VALUES
('[SAMPLE] HEC Need-Based Scholarship', 'HEC Pakistan', 60, 100000, 'SAMPLE criteria — verify official eligibility and amounts on hec.gov.pk.', '2027-01-15', 1),
('[SAMPLE] PEEF Scholarship', 'Punjab Educational Endowment Fund', 60, 100000, 'SAMPLE criteria — verify official eligibility on peef.org.pk.', '2027-01-31', 1),
('[SAMPLE] MUL Merit Scholarship', 'Minhaj University Lahore', 85, NULL, 'SAMPLE criteria — verify official merit thresholds with the MUL Financial Aid Office.', '2027-02-15', 1);

-- ---------- Rooms (Free-Room Finder — SAMPLE) ----------
CREATE TABLE IF NOT EXISTS rooms (
    id INT AUTO_INCREMENT PRIMARY KEY,
    room_name VARCHAR(50) NOT NULL UNIQUE,
    capacity INT,
    is_sample TINYINT(1) NOT NULL DEFAULT 1
);

INSERT INTO rooms (room_name, capacity, is_sample) VALUES
('Sample Room 1', 60, 1),
('Sample Room 2', 60, 1),
('Lab (Sample)', 40, 1),
('Library Hall (Sample)', 100, 1);

-- ---------- Lost & Found (SAMPLE) ----------
CREATE TABLE IF NOT EXISTS lost_found (
    id INT AUTO_INCREMENT PRIMARY KEY,
    type ENUM('lost','found') NOT NULL,
    item VARCHAR(150) NOT NULL,
    description TEXT,
    location VARCHAR(100),
    contact VARCHAR(100),
    date_reported DATE NOT NULL,
    status ENUM('open','resolved') NOT NULL DEFAULT 'open',
    is_sample TINYINT(1) NOT NULL DEFAULT 1
);

INSERT INTO lost_found (type, item, description, location, contact, date_reported, status, is_sample) VALUES
('lost', '[SAMPLE] Black Wallet', 'Black leather wallet containing a student ID card.', 'Campus Cafeteria', 'Sample contact — verify with Student Affairs', '2026-12-03', 'open', 1),
('found', '[SAMPLE] 32GB USB Flash Drive', 'Blue USB flash drive found near the main reading area.', 'Central Library', 'Submitted at Library Front Desk (Sample)', '2026-12-02', 'open', 1);

-- ---------- Campus Events & Registrations (SAMPLE) ----------
CREATE TABLE IF NOT EXISTS events (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(150) NOT NULL,
    event_date DATE NOT NULL,
    venue VARCHAR(100),
    description TEXT,
    is_sample TINYINT(1) NOT NULL DEFAULT 1
);

CREATE TABLE IF NOT EXISTS event_registrations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    event_id INT,
    student_name VARCHAR(100) NOT NULL,
    roll_no VARCHAR(20) NOT NULL,
    certificate VARCHAR(20) NOT NULL DEFAULT 'pending',
    registered_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE
);

INSERT INTO events (title, event_date, venue, description, is_sample) VALUES
('[SAMPLE] Web Technologies & AI Agents Workshop', '2026-12-16', 'Main Seminar Hall (Sample)', 'SAMPLE event — confirm actual campus events with the Department of Computer Science.', 1),
('[SAMPLE] Annual Qiraat & Naat Competition', '2026-12-20', 'University Auditorium (Sample)', 'SAMPLE event — confirm official schedule with Student Affairs.', 1);

-- ---------- Complaints (Auto-routed, 3-day SLA, auto-escalate) ----------
CREATE TABLE IF NOT EXISTS complaints (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_name VARCHAR(100) NOT NULL,
    roll_no VARCHAR(20) NOT NULL,
    category ENUM('hostel','transport','admin','other') NOT NULL,
    title VARCHAR(150) NOT NULL,
    details TEXT,
    department VARCHAR(100) NOT NULL,
    status ENUM('open','in_progress','resolved','escalated') NOT NULL DEFAULT 'open',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    sla_due DATETIME NOT NULL COMMENT 'created_at + 3 days',
    is_sample TINYINT(1) NOT NULL DEFAULT 0
);

INSERT INTO complaints (student_name, roll_no, category, title, details, department, status, created_at, sla_due, is_sample) VALUES
('Sample Student', '000', 'hostel', '[SAMPLE] Water Supply Maintenance Request', 'SAMPLE complaint entry for SLA and auto-escalation demonstration.', 'Hostel Office', 'open', '2026-12-03 10:00:00', '2026-12-06 10:00:00', 1);

-- ---------- Announcements ----------
CREATE TABLE IF NOT EXISTS announcements (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(150) NOT NULL,
    body TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO announcements (title, body, created_at) VALUES
('Attendance Policy Notice', 'Official Attendance Policy notification issued on 02-11-2026. Please review the complete notice on the CMS portal (cms.mul.edu.pk).', '2026-11-02 09:00:00');

-- ---------- FYP Ideas & Supervisors ----------
CREATE TABLE IF NOT EXISTS fyp_ideas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(150) NOT NULL,
    description TEXT NOT NULL,
    skills VARCHAR(255),
    tech_stack VARCHAR(255),
    scope VARCHAR(100),
    category VARCHAR(50)
);

INSERT INTO fyp_ideas (title, description, skills, tech_stack, scope, category) VALUES
('Campus Copilot — Multi-Agent University Portal', 'Student portal for Minhaj University Lahore combining private timetables, attendance alerts, permission-gated assignment workflows, and specialist AI agents.', 'PHP, MySQL, JavaScript, AI Agents', 'HTML, CSS, JS, PHP, MySQL', 'Semester / FYP', 'AI'),
('Smart Campus Queue Management System', 'Digital token and live queue tracker for university administrative offices, reducing wait times during registration and fee clearance.', 'PHP, MySQL, REST API, UI Design', 'HTML, CSS, JS, PHP, MySQL', 'Semester / FYP', 'Web'),
('Academic Integrity & Study Companion', 'Structured revision planner, past-paper topic frequency analyzer, and interactive quiz builder for computer science undergraduates.', 'Data Analysis, NLP, Web Development', 'HTML, CSS, JS, PHP, MySQL', 'FYP', 'AI'),
('Energy Consumption & Tariff Advisor', 'Appliance-level power analytics dashboard that forecasts monthly electricity slabs and suggests load-shifting schedules.', 'Analytics, Dashboards, Forecasting', 'HTML, CSS, JS, PHP, MySQL', 'FYP', 'Data'),
('Accessible Citizen Services Guide', 'Step-by-step multilingual assistant for common civic documentation workflows (CNIC, domicile, passport) with document checklists.', 'Web Accessibility, Search, Agents', 'HTML, CSS, JS, PHP, MySQL', 'FYP', 'AI');

CREATE TABLE IF NOT EXISTS supervisors (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    expertise VARCHAR(200),
    email VARCHAR(120),
    is_sample TINYINT(1) NOT NULL DEFAULT 0
);

INSERT INTO supervisors (name, expertise, email, is_sample) VALUES
('Mehroz Khalid', 'Parallel & Distributed Computing', NULL, 0),
('M. Ahmad Hanif', 'Web Designing and Development', NULL, 0),
('Samama Abbas', 'COMP338', NULL, 0),
('Dr. Muhammad Sarwar Hussain', 'AHSS101 — Life of Holy Prophet (PBUH)', NULL, 0),
('Dr. Muhammad Khalid Shahid', 'Introduction to Management', 'Khalid@ibitpu.edu.pk', 0),
('[SAMPLE] Dr. Ayesha Khan', 'Machine Learning & Data Science (Sample)', NULL, 1);

-- ---------- Notifications Inbox (Per-student or Global when user_id IS NULL) ----------
CREATE TABLE IF NOT EXISTS notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL COMMENT 'NULL = global notification visible to all students',
    type ENUM('lecture','attendance','assignment','fee','complaint','announcement','system') NOT NULL DEFAULT 'system',
    title VARCHAR(200) NOT NULL,
    body TEXT NOT NULL,
    link VARCHAR(200),
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    is_sample TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

INSERT INTO notifications (user_id, type, title, body, link, is_read, is_sample, created_at) VALUES
(NULL, 'announcement', 'Attendance Policy — University Notice',
 'Official Attendance Policy notification (02-11-2026). Check full details on cms.mul.edu.pk.',
 'notifications.php', 0, 0, '2026-11-02 09:00:00');

-- ---------- Assignment Upload Queue (Permission-Gated, Never Auto-Uploads) ----------
CREATE TABLE IF NOT EXISTS upload_queue (
    id INT AUTO_INCREMENT PRIMARY KEY,
    assignment_id INT NOT NULL,
    action VARCHAR(50) NOT NULL DEFAULT 'upload_to_cms',
    status ENUM('pending_approval','approved','rejected','done_manual') NOT NULL DEFAULT 'pending_approval',
    note TEXT,
    requested_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    decided_at TIMESTAMP NULL,
    FOREIGN KEY (assignment_id) REFERENCES assignments(id) ON DELETE CASCADE
);

INSERT INTO upload_queue (assignment_id, action, status, note) VALUES
((SELECT id FROM assignments WHERE title LIKE '%COMP336 Final Project%' LIMIT 1),
 'upload_to_cms', 'pending_approval',
 '[SAMPLE] Demo upload permission request — generate an AI draft first, approve, then upload manually on cms.mul.edu.pk.');

-- ---------- Course Resources Download Centre ----------
CREATE TABLE IF NOT EXISTS course_resources (
    id INT AUTO_INCREMENT PRIMARY KEY,
    course_id INT,
    title VARCHAR(200) NOT NULL,
    kind ENUM('question_paper','notes','challan','other') NOT NULL DEFAULT 'other',
    source VARCHAR(255) NOT NULL DEFAULT 'CMS — cms.mul.edu.pk',
    file_path VARCHAR(255) NULL COMMENT 'NULL = no local file; student downloads from CMS',
    note TEXT,
    is_sample TINYINT(1) NOT NULL DEFAULT 0,
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE SET NULL
);

INSERT INTO course_resources (course_id, title, kind, source, file_path, note, is_sample) VALUES
((SELECT id FROM courses WHERE code='COMP340'),
 'COMP340 Assignment 3 — Question Paper', 'question_paper', 'CMS — cms.mul.edu.pk', NULL,
 'Official question paper is hosted under COMP340 on cms.mul.edu.pk.', 0),
((SELECT id FROM courses WHERE code='COMP338'),
 'COMP338 Assignment #02 — Question Paper (String Operations & Token Generation)', 'question_paper', 'CMS — cms.mul.edu.pk', NULL,
 'Official question paper is hosted under COMP338 on cms.mul.edu.pk.', 0),
((SELECT id FROM courses WHERE code='COMP340'),
 'Semester Fee Challan', 'challan', 'CMS — cms.mul.edu.pk', NULL,
 'Due 25-12-2026. Download your official challan and verify the exact payable amount on cms.mul.edu.pk.', 0),
((SELECT id FROM courses WHERE code='COMP336'),
 '[SAMPLE] COMP336 Web Technologies Lecture Notes', 'notes', 'SAMPLE — Download from CMS', NULL,
 'SAMPLE resource entry. Obtain official course materials from your instructor or cms.mul.edu.pk.', 1);

-- ---------- Contact Messages (Public Contact Page) ----------
CREATE TABLE IF NOT EXISTS contact_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(150) NOT NULL,
    subject VARCHAR(200) NOT NULL,
    message TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ============================================================
-- AUTOMATION ENGINE TABLES
-- Tracks scheduled background jobs, deduplicated sent reminders,
-- and every email delivery attempt (real metrics for dashboard).
-- ============================================================

-- ---------- Automation Jobs Registry ----------
CREATE TABLE IF NOT EXISTS automation_jobs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    job_key VARCHAR(60) NOT NULL UNIQUE,
    title VARCHAR(150) NOT NULL,
    description VARCHAR(255) NOT NULL,
    schedule_label VARCHAR(80) NOT NULL,
    interval_minutes INT NOT NULL DEFAULT 60,
    is_enabled TINYINT(1) NOT NULL DEFAULT 1,
    last_run_at DATETIME NULL,
    next_run_at DATETIME NULL,
    emails_sent_total INT NOT NULL DEFAULT 0,
    last_status VARCHAR(255) DEFAULT 'Never run yet',
    last_error TEXT NULL
);

INSERT INTO automation_jobs (job_key, title, description, schedule_label, interval_minutes, is_enabled, next_run_at, last_status) VALUES
('lecture_reminders', 'Lecture Reminder Job', 'Checks every student timetable and emails + notifies 10 minutes before each lecture starts.', 'Every 1 minute', 1, 1, NOW(), 'Ready'),
('assignment_alerts', 'Assignment Alert Job', 'Emails students when a new assignment is posted and sends 3-day, 1-day, and due-day reminders.', 'Every 1 hour', 60, 1, NOW(), 'Ready'),
('fee_reminders', 'Fee Reminder Job', 'Emails students 7 days, 3 days, 1 day before, and on the fee challan due date.', 'Daily', 1440, 1, NOW(), 'Ready'),
('attendance_warnings', 'Attendance Warning Job', 'Emails a warning whenever any student drops below the 75% attendance threshold in a course.', 'Daily', 1440, 1, NOW(), 'Ready'),
('daily_digest', 'Daily Morning Digest Job', 'Sends each student a 7:00 AM summary of today''s lectures, upcoming assignments, fees, notices, and resources.', 'Daily at 07:00 AM', 1440, 1, NOW(), 'Ready'),
('resource_alerts', 'New Resource Alert Job', 'Emails students whenever new course notes, slides, or past papers are added.', 'On new resource / Hourly', 60, 1, NOW(), 'Ready'),
('complaint_escalation', 'Complaint Escalation Job', 'Auto-escalates complaints unresolved for 3+ days to the next department and emails the student.', 'Daily', 1440, 1, NOW(), 'Ready'),
('retry_deliveries', 'Delivery Retry Queue Job', 'Retries failed or quiet-hours-deferred Email and WhatsApp deliveries with exponential backoff (max 3 retries).', 'Every 5 minutes', 5, 1, NOW(), 'Ready');

-- ---------- Sent Reminders Deduplication Table ----------
-- Ensures the exact same reminder is NEVER sent twice.
CREATE TABLE IF NOT EXISTS sent_reminders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    reminder_key VARCHAR(190) NOT NULL UNIQUE,
    job_key VARCHAR(60) NOT NULL,
    user_id INT NULL,
    sent_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- ---------- Email Delivery Log (Legacy / Email-specific view) ----------
CREATE TABLE IF NOT EXISTS email_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    recipient_email VARCHAR(150) NOT NULL,
    job_key VARCHAR(60) NOT NULL,
    subject VARCHAR(220) NOT NULL,
    status ENUM('sent','failed') NOT NULL,
    error_message TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);

-- ---------- Unified Multi-Channel Delivery Log & Retry Queue ----------
-- Tracks every in-app, email, WhatsApp, and browser delivery with retries & quiet-hours deferral.
CREATE TABLE IF NOT EXISTS notification_deliveries (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    job_key VARCHAR(60) NOT NULL,
    channel ENUM('in_app','email','whatsapp','browser') NOT NULL,
    recipient VARCHAR(150) NOT NULL,
    subject VARCHAR(220) NOT NULL,
    body_text TEXT NOT NULL,
    template_name VARCHAR(100) NULL,
    template_params JSON NULL,
    status ENUM('sent','retrying','deferred','failed') NOT NULL DEFAULT 'sent',
    retry_count TINYINT NOT NULL DEFAULT 0,
    max_retries TINYINT NOT NULL DEFAULT 3,
    next_retry_at DATETIME NULL,
    error_message TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);

-- ============================================================
-- PHASE 3 — AI ASSISTANT THREADS & ASSIGNMENT HELPER REVIEWS
-- ============================================================

CREATE TABLE IF NOT EXISTS chat_threads (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    title VARCHAR(160) NOT NULL DEFAULT 'New Conversation',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS chat_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    thread_id INT NOT NULL,
    role ENUM('user','assistant') NOT NULL,
    agent VARCHAR(40) NULL,
    content TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (thread_id) REFERENCES chat_threads(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS assignment_reviews (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    assignment_id INT NULL,
    original_filename VARCHAR(200) NOT NULL,
    original_text LONGTEXT NOT NULL,
    suggestions_json LONGTEXT NOT NULL,
    accepted_ids_json TEXT NULL,
    final_text LONGTEXT NULL,
    permission_granted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (assignment_id) REFERENCES assignments(id) ON DELETE SET NULL
);

-- ============================================================
-- PHASE 4 — CMS FINAL FILE PREPARATION & SUBMISSION AUDIT LOG
-- MUL CMS has no official public API, so uploads are always
-- manual. This table logs prepared final files (SHA-256) and
-- explicit student confirmation after manual CMS upload.
-- ============================================================

CREATE TABLE IF NOT EXISTS cms_submissions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    assignment_id INT NULL,
    review_id INT NULL,
    prepared_filename VARCHAR(220) NOT NULL,
    file_sha256 CHAR(64) NOT NULL,
    status ENUM('prepared','confirmed_manual') NOT NULL DEFAULT 'prepared',
    cms_url VARCHAR(255) NOT NULL DEFAULT 'https://cms.mul.edu.pk',
    prepared_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    confirmed_at DATETIME NULL,
    notes VARCHAR(255) NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (assignment_id) REFERENCES assignments(id) ON DELETE SET NULL,
    FOREIGN KEY (review_id) REFERENCES assignment_reviews(id) ON DELETE SET NULL
);
