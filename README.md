# Global Reciprocal Colleges Evaluation (GRC Eval / EvalPro)

This project now includes a role-based evaluation platform with separate forms, weighted composite scoring, superadmin security controls, reporting, and reminder automation.

## Tech Stack

- PHP (session-based auth)
- MySQL (XAMPP)
- HTML/CSS

## Project Structure

- `app/config` - application and database configuration
- `app/core` - auth, security, audit, database bootstrap, evaluation services
- `public/superadmin` - security dashboard, manage users, audit logs, exports, reminders
- `public/student`, `public/program_head`, `public/dean` - role dashboards + evaluation forms
- `database/schema.sql` - platform schema for users, teachers, criteria, submissions, scores, audit logs, reminders

## First Run

1. Start **Apache** and **MySQL** in XAMPP.
2. Open `http://localhost/GRCEval/` in your browser.
3. The app auto-creates database `grc_eval` and applies `database/schema.sql` on first request.
4. Runtime bootstrap applies schema only. Create users, programs, criteria, teachers, and evaluation periods from admin workflows.

## System Modules

- User Authentication & Role Management
- User Management
- Evaluation Form Management
- Teacher Evaluation Submission
- Composite Scoring & Analytics
- AI Insight Generation (OpenAI + rule-based fallback)
- Dashboard & Reporting
- Notification & Email Reminder
- Audit Trail & Activity Log
- Data Export & Report Generation

## Notes

- If your environment has MySQL credentials other than XAMPP defaults, edit `app/config/config.php`.
- PDF export is implemented as print-friendly report pages (browser Print/Save as PDF).
- `process_reminders.php` currently marks reminders as sent; replace this with SMTP/API integration for real email delivery.
