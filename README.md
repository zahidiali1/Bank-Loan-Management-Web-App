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

## Getting Started

### Prerequisites
Docker and Docker Compose (or PHP 8.3, Composer, Node 20+, and a database).

### Installation

```bash
git clone https://github.com/<your-username>/bank-loan-management.git
cd bank-loan-management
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

## Demo Accounts

| Role | Email | Password |
|---|---|---|
| Admin | admin@demo.com | password |
| Lending Manager | manager@demo.com | password |
| Credit Analyst | analyst@demo.com | password |
| Loan Officer | officer@demo.com | password |

## Roles & Permissions

| Feature | Officer | Analyst | Manager | Admin |
|---|:--:|:--:|:--:|:--:|
| Create loan application | yes | no | yes | yes |
| Review / score application | no | yes | yes | yes |
| Approve / disburse loan | no | no | yes | yes |
| Manage users and roles | no | no | no | yes |
| View audit log | no | no | yes | yes |

## Future Improvements

- Credit scoring with ML
- SMS notifications
- Multi-branch support
- Document upload and KYC verification

## License

MIT