# Bank & Loan Management Dashboard

A web application for managing customers, loan applications, disbursements, and repayments, with role-based access and full audit tracking.

## Features

- **Authentication:** JWT login with two-factor authentication (2FA)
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
| Auth | JWT + scheb/2fa-bundle |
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
│   │   ├── packages/             # security, doctrine, messenger, mailer, scheb_2fa...
│   │   └── routes.yaml
│   ├── migrations/
│   ├── src/
│   │   ├── Controller/Api/       # AuthController, CustomerController, LoanController,
│   │   │                         # RepaymentController, ReportController, ...
│   │   ├── Entity/               # User, Customer, LoanOffer, LoanApplication, Loan,
│   │   │                         # Installment, Repayment, Collateral, Notification, AuditLog
│   │   ├── Repository/
│   │   ├── Service/
│   │   │   ├── Loan/             # LoanCalculator, AmortizationService, EligibilityService,
│   │   │   │                     # DisbursementService, OverdueService
│   │   │   ├── Export/           # CsvExporter, PdfExporter
│   │   │   ├── Import/           # CsvImporter (+ validation)
│   │   │   ├── Notification/     # NotificationService (in-app + email)
│   │   │   └── Dashboard/        # KpiService, ChartDataService
│   │   ├── Security/
│   │   │   ├── Voter/            # LoanVoter, CustomerVoter (role-based rules)
│   │   │   └── TwoFactor/        # 2FA config / providers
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
│           ├── auth/             # login, 2FA verification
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

## Data sources

Customer form location lists use [`country-json`](https://www.npmjs.com/package/country-json) (MIT) for countries by continent and [`cities.json`](https://github.com/lutangar/cities.json) (CC BY 4.0) for the city list. The city dataset is loaded lazily when the customer form opens.

## Future Improvements

- Credit scoring with ML
- SMS notifications
- Multi-branch support
- Document upload and KYC verification

### NOTE 
If there's any issue, problem or have a recommended improvements, please contact me.