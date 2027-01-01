# Bank & Loan Management Dashboard

A web application for managing customers, loan applications, disbursements, and repayments, with role-based access and full audit tracking.

## Features

- **Authentication:** JWT login with email two-factor authentication (6-digit code)
- **Role-based access:** Loan Officer, Credit Analyst, Lending Manager, Admin
- **Dashboard:** KPI cards, charts, and a recent activity feed
- **Customer management:** Profiles, search, and filters
- **Loan management:**
  - Available loan offers and pending applications
  - Loan application form for staff
  - Offer comparator based on eligibility criteria
  - Loan calculator and amortization schedule
  - Disbursement, repayment tracking, overdue detection, and collateral
- **Notifications:** In-app notifications and email reminders
- **Import / Export:** CSV and PDF for data and reports
- **Audit log:** Tracks who did what and when

## Tech Stack

| Layer | Technology |
|---|---|
| Frontend | Angular, Angular Material, ng2-charts |
| Backend | PHP 8.3, Symfony 7, Doctrine ORM |
| Database | MySQL / PostgreSQL |
| Auth | JWT + email one-time-code 2FA |
| Mail | Symfony Mailer + Messenger (MailHog for dev) |
| DevOps | Docker, Docker Compose |

## Project Structure

```
backend/    Symfony REST API
frontend/   Angular application
docker-compose.yml
```

## Detailed Project Structure

```
Bank-Loan-Management-Web-App/
├── backend/                      # Symfony 7 (REST API)
│   ├── config/
│   │   ├── packages/             # security, doctrine, messenger, mailer, rate limiter...
│   │   └── routes.yaml
│   ├── migrations/
│   ├── src/
│   │   ├── Controller/Api/       # AuthController, CustomerController, LoanController,
│   │   │                         # RepaymentController, ReportController, ...
│   │   ├── Entity/               # User, TwoFactorChallenge, Customer, LoanOffer, LoanApplication,
│   │   │                         # Loan, Installment, Repayment, Collateral, Notification, AuditLog
│   │   ├── Repository/
│   │   ├── Service/
│   │   │   ├── Loan/             # LoanCalculator, AmortizationService, EligibilityService,
│   │   │   │                     # DisbursementService, OverdueService
│   │   │   ├── Export/           # CsvExporter, PdfExporter
│   │   │   ├── Import/           # CsvImporter (+ validation)
│   │   │   ├── Notification/     # NotificationService (in-app + email)
│   │   │   ├── TwoFactor/        # TwoFactorService (hashed email codes, cooldowns)
│   │   │   └── Dashboard/        # KpiService, ChartDataService
│   │   ├── Security/
│   │   │   ├── Voter/            # LoanVoter, CustomerVoter (role-based rules)
│   │   │   └── TwoFactor/        # opaque pending-login token service
│   │   ├── EventSubscriber/      # AuditLogSubscriber (Doctrine events)
│   │   ├── Command/              # app:check-overdue, app:send-reminders (cron)
│   │   ├── Message/ + MessageHandler/   # async emails (Messenger)
│   │   ├── DTO/                  # request/response objects
│   │   └── DataFixtures/         # demo data
│   ├── templates/                # email + PDF templates (Twig)
│   └── tests/
│
├── frontend/                     # Angular 17+
│   └── src/app/
│       ├── core/                 # auth.service, interceptors (JWT), guards (role guard),
│       │                         # api.service, notification.service
│       ├── shared/               # table, KPI card, chart wrapper, pipes, dialogs
│       ├── layout/               # sidebar, navbar, notification bell
│       └── features/             # lazy-loaded feature modules
│           ├── auth/             # login, email 2FA verification
│           ├── dashboard/        # KPI cards, charts, activity feed
│           ├── customers/        # list, profile, form
│           ├── loans/
│           │   ├── offers/       # available loan offers
│           │   ├── applications/ # pending applications + application form
│           │   ├── comparator/   # offers vs. eligibility criteria
│           │   ├── calculator/   # calculator + amortization table
│           │   ├── disbursement/
│           │   ├── repayments/   # repayment tracking + overdue
│           │   └── collateral/
│           ├── notifications/
│           ├── reports/          # export/import CSV and PDF
│           ├── audit-log/
│           └── admin/            # user and role management
│
├── docker-compose.yml            # php, nginx, mysql/postgres, mailhog
├── .gitignore
└── README.md
```

## Getting Started

### Prerequisites
Docker and Docker Compose (or PHP 8.3, Composer, Node 20+, and a database).

### Installation

```bash
git clone https://github.com/zahidiali1/Bank-Loan-Management-Web-App.git
cd Bank-Loan-Management-Web-App
docker compose up -d
```

**Backend**
```bash
cd backend
composer install
php bin/console doctrine:migrations:migrate
php bin/console doctrine:fixtures:load
symfony serve
```

**Frontend**
```bash
cd frontend
npm install
ng serve
```

Frontend: http://localhost:4200
API: http://localhost:8000/api
MailHog: http://localhost:8025

### Scheduled tasks

```bash
php bin/console app:check-overdue
php bin/console app:send-reminders
```

## Roles & Permissions

| Feature | Officer | Analyst | Manager | Admin |
|---|:--:|:--:|:--:|:--:|
| Create loan application | yes | no | yes | yes |
| Review / score application | no | yes | yes | yes |
| Approve / disburse loan | no | no | yes | yes |
| Manage users and roles | no | no | no | yes |
| View audit log | no | no | yes | yes |

## Two-factor authentication

Each user can turn email two-factor authentication on or off from **Settings → Sign-in security**. Enabling or disabling requires the current password plus a 6-digit code sent to the account email. Once enabled, every role receives a fresh code by email after a correct password login.

- Codes expire after 10 minutes, are single-use, allow at most 5 failed attempts, and are stored only as one-way password hashes.
- Resend requests are rate-limited with a 60-second cooldown; requesting a new code invalidates older codes for the same action.
- The pending login token returned between password and code verification is an opaque HMAC-signed token with a separate key derivation; it is not a JWT and cannot be used as an API access token.
- Production deployments must set a unique `APP_SECRET`, serve the app over HTTPS, and use TLS for `MAILER_DSN`. Development uses MailHog at http://localhost:8025.
- In development only, every code is also written as a plain-text file in `2fa-email-codes/` at the repository root (ignored by Git), named `YYYY-MM-DD_HH-MM-SS_<email>.txt`. The file records the recipient, subject, whether SMTP delivery succeeded, the code and its expiry. If local SMTP delivery fails in development, the code remains usable and can be read from this folder; this file capture is disabled outside the `dev` environment.

## Data sources

Customer form location lists use [`country-json`](https://www.npmjs.com/package/country-json) (MIT) for countries by continent and [`cities.json`](https://github.com/lutangar/cities.json) (CC BY 4.0) for the city list. The city dataset is loaded lazily when the customer form opens.

## Future Improvements

- Credit scoring with ML
- SMS notifications
- Multi-branch support
- Document upload and KYC verification

### NOTE 
If there's any issue, problem or have a recommended improvements, please contact me.