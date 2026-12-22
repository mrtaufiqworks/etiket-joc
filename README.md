# eTiketJoC

Student helpdesk ticketing system with an FAQ and AI chatbot.

> **Demo version.** All people, organisations' records and accounts in this repository are fictional. Production keys, uploads and logs are not included. The interface is mainly in Bahasa Melayu.

## Overview

Students ask the chatbot first and open a ticket if they still need help. Staff handle tickets by category, with service-level targets and reminders. Personal details and attachments are kept apart from the main database, in a Google Apps Script vault.

## Features

- Chatbot that answers from the FAQ, with optional AI (Gemini or Groq) and answer caching
- Unanswered questions can be turned into new FAQ entries
- Tickets with categories, custom fields, attachments, status and an action log
- Automatic assignment, SLA targets, reminders and auto-close through a cron job
- Student login by one-time email code; rate limiting and strict security headers

## Tech stack

| Layer | Technology |
|---|---|
| Backend | PHP 8.1+, no framework |
| Database | MySQL / MariaDB |
| Private data | Google Apps Script vault with HMAC-signed requests |
| AI | Gemini / Groq |

## Project structure

```
app/      configuration and core libraries (outside the web root)
cron/     daily job
public/   web root: chatbot, tickets and staff panel
sql/      database schema
vault/    Google Apps Script source
```

## Run locally (Windows + XAMPP)

The setup scripts use fixed local paths, so clone into this exact folder:

```bash
git clone <repository-url> C:\xampp\htdocs\zz_etiketjoc
```

1. Start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Run `zz_setup.bat`. It creates the `zz_etiketjoc` database and fictional data.
3. Open <http://localhost/zz_etiketjoc/public/> for students or <http://localhost/zz_etiketjoc/public/staf/> for staff.

## Demo accounts

These work only on your local copy.

| Role | Login | Password |
|---|---|---|
| Admin | `admin@demo.local` | `Demo-eTiket-2027` |
| Officer | `pic.hep@demo.local` | `Demo-eTiket-2027` |
| Student | `60111000000` | One-time code written to `app/zz-emel-demo.log` |

The demo sends no email, uses a local file instead of the Google vault, and has AI switched off. Add your own API key in `app/config.php` to enable it.

## Author

Muhammad Taufiq bin Rosdan
