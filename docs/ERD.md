# ERD Proposal (Phase 1)

> **Status: proposal only.** No Doctrine migration will be generated until you approve this model.
>
> Target database: **PostgreSQL 16**. Money is stored as `NUMERIC(14,2)` (or integer minor units in service code) and arithmetic uses `brick/math` — never PHP floats. IDs are UUID v7 (`symfony/uid`) for time-ordered, non-enumerable primary keys. Timestamps are UTC `TIMESTAMPTZ`.

## Entity relationship diagram

```mermaid
erDiagram
    USER ||--o{ LOAN_APPLICATION : "creates (officer)"
    USER ||--o{ LOAN_APPLICATION : "reviews (analyst)"
    USER ||--o{ LOAN_APPLICATION : "decides (manager)"
    USER ||--o{ APPLICATION_COMMENT : writes
    USER ||--o{ LOAN : "disburses"
    USER ||--o{ REPAYMENT : records
    USER ||--o{ NOTIFICATION : receives
    USER ||--o{ AUDIT_LOG : performs
    USER ||--o{ TWO_FACTOR_CHALLENGE : verifies
    USER ||--o{ CUSTOMER : "created by"

    CUSTOMER ||--o{ LOAN_APPLICATION : submits
    CUSTOMER ||--o{ LOAN : holds
    CUSTOMER ||--o{ COLLATERAL : owns

    LOAN_OFFER ||--o{ LOAN_APPLICATION : "selected for"

    LOAN_APPLICATION ||--o{ APPLICATION_COMMENT : has
    LOAN_APPLICATION ||--o{ COLLATERAL : secures
    LOAN_APPLICATION ||--o| LOAN : "disbursed as"

    LOAN ||--o{ INSTALLMENT : schedules
    LOAN ||--o{ REPAYMENT : receives
    LOAN ||--o{ COLLATERAL : secures

    REPAYMENT ||--o{ REPAYMENT_ALLOCATION : "allocated via"
    INSTALLMENT ||--o{ REPAYMENT_ALLOCATION : "receives"
```

## Tables

### `app_user`
Application user (staff). The table is named `app_user` because `user` is reserved in PostgreSQL.

| Column | Type | Notes |
|---|---|---|
| id | uuid PK | UUID v7 |
| email | varchar(180) UNIQUE NOT NULL | login identifier, lowercased |
| password_hash | varchar(255) NOT NULL | Symfony password hasher (auto, bcrypt/argon2id) |
| first_name | varchar(100) NOT NULL | |
| last_name | varchar(100) NOT NULL | |
| role | varchar(40) NOT NULL | one of `ROLE_LOAN_OFFICER`, `ROLE_CREDIT_ANALYST`, `ROLE_LENDING_MANAGER`, `ROLE_ADMIN` |
| is_active | boolean NOT NULL default true | deactivated users cannot log in |
| is_two_factor_enabled | boolean NOT NULL default false | true once email two-factor setup is confirmed |
| last_login_at | timestamptz NULL | |
| created_at | timestamptz NOT NULL | |
| updated_at | timestamptz NOT NULL | |

Indexes: `UNIQUE(email)`, `INDEX(role)`, `INDEX(is_active)`.

### `two_factor_challenge`
Short-lived, single-use verification codes for login and account security changes. Plain codes are never stored; only a one-way password hash is persisted.

| Column | Type | Notes |
|---|---|---|
| id | uuid PK | UUID v7 |
| user_id | uuid FK NOT NULL | references `app_user(id)` `ON DELETE CASCADE` |
| purpose | varchar(20) NOT NULL | `LOGIN`, `ENABLE` or `DISABLE` |
| code_hash | varchar(255) NOT NULL | one-way hash of the 6-digit code |
| attempts | smallint NOT NULL default 0 | failed verification attempts |
| max_attempts | smallint NOT NULL default 5 | challenge locks after this many failures |
| expires_at | timestamptz NOT NULL | created_at + 10 minutes |
| consumed_at | timestamptz NULL | set when used, replaced, locked or delivery fails |
| created_at | timestamptz NOT NULL | |

Indexes: `INDEX(user_id, purpose, created_at)`, `INDEX(expires_at)`.

### `customer`
A bank client on whose behalf applications are created.

| Column | Type | Notes |
|---|---|---|
| id | uuid PK | |
| external_ref | varchar(30) UNIQUE NULL | optional human/reference number (import/export) |
| first_name | varchar(100) NOT NULL | |
| last_name | varchar(100) NOT NULL | |
| email | varchar(180) NULL | |
| phone | varchar(30) NULL | |
| date_of_birth | date NOT NULL | used for min-age eligibility |
| national_id | varchar(50) UNIQUE NOT NULL | ID/passport number |
| address_line1 | varchar(255) NOT NULL | |
| address_line2 | varchar(255) NULL | |
| city | varchar(100) NOT NULL | |
| country | varchar(100) NOT NULL | |
| employment_status | varchar(30) NOT NULL | `EMPLOYED`, `SELF_EMPLOYED`, `UNEMPLOYED`, `RETIRED`, `STUDENT` |
| employer_name | varchar(150) NULL | |
| monthly_income | numeric(14,2) NOT NULL | |
| monthly_debts | numeric(14,2) NOT NULL default 0 | existing debt obligations |
| credit_score | smallint NULL | 300-850; nullable until known |
| status | varchar(20) NOT NULL default 'ACTIVE' | `ACTIVE`, `ARCHIVED` |
| notes | text NULL | |
| created_by_id | uuid FK -> app_user NOT NULL | |
| created_at | timestamptz NOT NULL | |
| updated_at | timestamptz NOT NULL | |
| archived_at | timestamptz NULL | |

Indexes: `UNIQUE(national_id)`, `UNIQUE(external_ref)`, `INDEX(last_name, first_name)`, `INDEX(status)`, `INDEX(created_by_id)`.

### `loan_offer`
A loan product defined by managers/admins.

| Column | Type | Notes |
|---|---|---|
| id | uuid PK | |
| name | varchar(120) NOT NULL | e.g. "Personal Flex" |
| slug | varchar(140) UNIQUE NOT NULL | stable identifier for imports |
| type | varchar(30) NOT NULL | `PERSONAL`, `HOME`, `AUTO`, `BUSINESS` |
| description | text NULL | |
| annual_interest_rate | numeric(5,2) NOT NULL | percent, e.g. 7.50 |
| min_amount | numeric(14,2) NOT NULL | |
| max_amount | numeric(14,2) NOT NULL | |
| min_term_months | smallint NOT NULL | |
| max_term_months | smallint NOT NULL | |
| processing_fee_rate | numeric(5,2) NOT NULL default 0 | percent of principal |
| processing_fee_fixed | numeric(14,2) NOT NULL default 0 | flat fee |
| min_monthly_income | numeric(14,2) NULL | eligibility criterion |
| max_debt_to_income_ratio | numeric(5,2) NULL | percent, e.g. 40.00 |
| min_credit_score | smallint NULL | |
| min_age | smallint NULL | |
| employment_required | boolean NOT NULL default false | |
| collateral_required | boolean NOT NULL default false | |
| is_active | boolean NOT NULL default true | |
| created_at | timestamptz NOT NULL | |
| updated_at | timestamptz NOT NULL | |

Indexes: `UNIQUE(slug)`, `INDEX(type, is_active)`, `INDEX(is_active)`.

Constraint: `min_amount <= max_amount`, `min_term_months <= max_term_months`.

### `loan_application`
An application for a specific customer/offer. This is the workflow record.

| Column | Type | Notes |
|---|---|---|
| id | uuid PK | |
| reference | varchar(30) UNIQUE NOT NULL | human-readable ref, e.g. `LA-2026-00042` |
| customer_id | uuid FK -> customer NOT NULL | |
| loan_offer_id | uuid FK -> loan_offer NOT NULL | |
| submitted_by_id | uuid FK -> app_user NOT NULL | officer/manager who created it |
| reviewed_by_id | uuid FK -> app_user NULL | analyst |
| decided_by_id | uuid FK -> app_user NULL | manager |
| requested_amount | numeric(14,2) NOT NULL | |
| requested_term_months | smallint NOT NULL | |
| purpose | varchar(255) NOT NULL | |
| monthly_income_snapshot | numeric(14,2) NOT NULL | snapshot at application time |
| monthly_debts_snapshot | numeric(14,2) NOT NULL default 0 | snapshot at application time |
| credit_score_snapshot | smallint NULL | |
| status | varchar(30) NOT NULL | `DRAFT`, `SUBMITTED`, `UNDER_REVIEW`, `APPROVED`, `REJECTED`, `DISBURSED` |
| analyst_recommendation | varchar(20) NULL | `APPROVE`, `REJECT` |
| analyst_score | smallint NULL | |
| decision_comment | text NULL | required on rejection |
| submitted_at | timestamptz NULL | |
| reviewed_at | timestamptz NULL | |
| decided_at | timestamptz NULL | |
| created_at | timestamptz NOT NULL | |
| updated_at | timestamptz NOT NULL | |

Indexes: `UNIQUE(reference)`, `INDEX(status)`, `INDEX(customer_id)`, `INDEX(loan_offer_id)`, `INDEX(submitted_by_id)`, `INDEX(created_at)`.

### `application_comment`
Review/decision comments on an application.

| Column | Type | Notes |
|---|---|---|
| id | uuid PK | |
| application_id | uuid FK -> loan_application NOT NULL | |
| author_id | uuid FK -> app_user NOT NULL | |
| body | text NOT NULL | |
| type | varchar(30) NOT NULL | `COMMENT`, `RECOMMENDATION`, `DECISION` |
| created_at | timestamptz NOT NULL | |

Indexes: `INDEX(application_id, created_at)`.

### `loan`
The actual disbursed loan. Created once, on disbursement of an approved application.

| Column | Type | Notes |
|---|---|---|
| id | uuid PK | |
| reference | varchar(30) UNIQUE NOT NULL | e.g. `LN-2026-00042` |
| application_id | uuid FK -> loan_application UNIQUE NOT NULL | 1:1 with application |
| customer_id | uuid FK -> customer NOT NULL | denormalized for fast lookups |
| loan_offer_id | uuid FK -> loan_offer NOT NULL | |
| disbursed_by_id | uuid FK -> app_user NOT NULL | manager/admin |
| principal_amount | numeric(14,2) NOT NULL | |
| annual_interest_rate | numeric(5,2) NOT NULL | rate frozen at disbursement |
| term_months | smallint NOT NULL | |
| payment_method | varchar(20) NOT NULL default 'ANNUITY' | `ANNUITY`, `DECLINING_BALANCE` |
| monthly_payment | numeric(14,2) NOT NULL | calculated at disbursement |
| total_interest | numeric(14,2) NOT NULL | |
| total_cost | numeric(14,2) NOT NULL | principal + interest + fees |
| outstanding_principal | numeric(14,2) NOT NULL | reduced as repayments allocate to principal |
| outstanding_interest | numeric(14,2) NOT NULL | |
| outstanding_fees | numeric(14,2) NOT NULL default 0 | late fees / penalties |
| status | varchar(20) NOT NULL | `ACTIVE`, `CLOSED`, `OVERDUE`, `DEFAULTED` |
| disbursed_at | timestamptz NOT NULL | |
| next_due_date | date NULL | cached for dashboards/reminders |
| closed_at | timestamptz NULL | |
| created_at | timestamptz NOT NULL | |
| updated_at | timestamptz NOT NULL | |

Indexes: `UNIQUE(application_id)`, `UNIQUE(reference)`, `INDEX(customer_id)`, `INDEX(status)`, `INDEX(next_due_date)`, `INDEX(disbursed_at)`.

### `installment`
One amortization schedule row.

| Column | Type | Notes |
|---|---|---|
| id | uuid PK | |
| loan_id | uuid FK -> loan NOT NULL | |
| sequence_number | smallint NOT NULL | 1..n |
| due_date | date NOT NULL | |
| principal_due | numeric(14,2) NOT NULL | |
| interest_due | numeric(14,2) NOT NULL | |
| fee_due | numeric(14,2) NOT NULL default 0 | late fee added when overdue |
| total_due | numeric(14,2) NOT NULL | principal + interest + fee |
| principal_paid | numeric(14,2) NOT NULL default 0 | |
| interest_paid | numeric(14,2) NOT NULL default 0 | |
| fee_paid | numeric(14,2) NOT NULL default 0 | |
| remaining_balance | numeric(14,2) NOT NULL | balance after this installment (schedule value) |
| status | varchar(20) NOT NULL | `PENDING`, `PARTIAL`, `PAID`, `OVERDUE` |
| paid_at | timestamptz NULL | when fully settled |
| days_overdue | smallint NOT NULL default 0 | recalculated by overdue command |
| created_at | timestamptz NOT NULL | |
| updated_at | timestamptz NOT NULL | |

Indexes: `UNIQUE(loan_id, sequence_number)`, `INDEX(loan_id, status)`, `INDEX(due_date, status)`, `INDEX(status)`.

### `repayment`
A payment event recorded against a loan.

| Column | Type | Notes |
|---|---|---|
| id | uuid PK | |
| loan_id | uuid FK -> loan NOT NULL | |
| recorded_by_id | uuid FK -> app_user NOT NULL | |
| reference | varchar(40) UNIQUE NOT NULL | receipt/reference number |
| amount | numeric(14,2) NOT NULL | total amount received |
| principal_allocated | numeric(14,2) NOT NULL default 0 | sum of allocations |
| interest_allocated | numeric(14,2) NOT NULL default 0 | |
| fee_allocated | numeric(14,2) NOT NULL default 0 | |
| unallocated_amount | numeric(14,2) NOT NULL default 0 | overpayment / early-pay remainder |
| payment_date | date NOT NULL | effective date |
| method | varchar(30) NOT NULL | `CASH`, `BANK_TRANSFER`, `CARD`, `CHECK`, `MOBILE_MONEY` |
| note | varchar(255) NULL | |
| created_at | timestamptz NOT NULL | |

Indexes: `UNIQUE(reference)`, `INDEX(loan_id, payment_date)`, `INDEX(recorded_by_id)`.

### `repayment_allocation`
How a repayment was split across installments (supports partial and over-payments with a clear audit trail).

| Column | Type | Notes |
|---|---|---|
| id | uuid PK | |
| repayment_id | uuid FK -> repayment NOT NULL | |
| installment_id | uuid FK -> installment NOT NULL | |
| principal_amount | numeric(14,2) NOT NULL default 0 | |
| interest_amount | numeric(14,2) NOT NULL default 0 | |
| fee_amount | numeric(14,2) NOT NULL default 0 | |
| created_at | timestamptz NOT NULL | |

Indexes: `INDEX(repayment_id)`, `INDEX(installment_id)`, `UNIQUE(repayment_id, installment_id)`.

### `collateral`
An asset pledged against an application/loan.

| Column | Type | Notes |
|---|---|---|
| id | uuid PK | |
| customer_id | uuid FK -> customer NOT NULL | owner |
| application_id | uuid FK -> loan_application NULL | pledged during application |
| loan_id | uuid FK -> loan NULL | linked once disbursed |
| type | varchar(30) NOT NULL | `PROPERTY`, `VEHICLE`, `DEPOSIT`, `EQUIPMENT` |
| description | varchar(255) NOT NULL | |
| estimated_value | numeric(14,2) NOT NULL | |
| currency | varchar(3) NOT NULL default 'MAD' | |
| status | varchar(20) NOT NULL | `PLEDGED`, `RELEASED`, `SEIZED` |
| pledged_at | date NOT NULL | |
| released_at | date NULL | set on release / loan closure |
| created_at | timestamptz NOT NULL | |
| updated_at | timestamptz NOT NULL | |

Indexes: `INDEX(loan_id)`, `INDEX(application_id)`, `INDEX(customer_id)`, `INDEX(status)`.

Constraint: at least one of `application_id` or `loan_id` must be set.

### `notification`
In-app notification (and source record for email delivery).

| Column | Type | Notes |
|---|---|---|
| id | uuid PK | |
| recipient_id | uuid FK -> app_user NOT NULL | |
| type | varchar(50) NOT NULL | e.g. `APPLICATION_SUBMITTED`, `PAYMENT_DUE`, `INSTALLMENT_OVERDUE` |
| title | varchar(160) NOT NULL | |
| message | text NOT NULL | |
| related_entity_type | varchar(60) NULL | `LoanApplication`, `Loan`, `Installment`, ... |
| related_entity_id | uuid NULL | |
| channel | varchar(20) NOT NULL default 'IN_APP' | `IN_APP`, `EMAIL`, `BOTH` |
| is_read | boolean NOT NULL default false | |
| read_at | timestamptz NULL | |
| email_sent_at | timestamptz NULL | |
| created_at | timestamptz NOT NULL | |

Indexes: `INDEX(recipient_id, is_read, created_at DESC)`, `INDEX(type)`.

### `audit_log`
Immutable record of sensitive actions.

| Column | Type | Notes |
|---|---|---|
| id | uuid PK | |
| actor_id | uuid FK -> app_user NULL | null for system/console actions |
| action | varchar(40) NOT NULL | `CREATE`, `UPDATE`, `DELETE`, `STATUS_CHANGE`, `LOGIN`, `DISBURSE`, `REPAYMENT` |
| entity_type | varchar(60) NOT NULL | short class name |
| entity_id | varchar(36) NULL | UUID/string of the affected record |
| old_values | jsonb NULL | before snapshot (sensitive fields redacted) |
| new_values | jsonb NULL | after snapshot |
| ip_address | varchar(45) NULL | IPv4/IPv6 |
| user_agent | varchar(255) NULL | truncated |
| created_at | timestamptz NOT NULL | |

Indexes: `INDEX(actor_id, created_at DESC)`, `INDEX(entity_type, entity_id)`, `INDEX(action)`, `INDEX(created_at DESC)`.

No UPDATE/DELETE at application level (append-only).

## Enum/status reference

| Field | Values |
|---|---|
| user.role | `ROLE_LOAN_OFFICER`, `ROLE_CREDIT_ANALYST`, `ROLE_LENDING_MANAGER`, `ROLE_ADMIN` |
| customer.employment_status | `EMPLOYED`, `SELF_EMPLOYED`, `UNEMPLOYED`, `RETIRED`, `STUDENT` |
| customer.status | `ACTIVE`, `ARCHIVED` |
| loan_offer.type | `PERSONAL`, `HOME`, `AUTO`, `BUSINESS` |
| loan_application.status | `DRAFT`, `SUBMITTED`, `UNDER_REVIEW`, `APPROVED`, `REJECTED`, `DISBURSED` |
| loan.status | `ACTIVE`, `CLOSED`, `OVERDUE`, `DEFAULTED` |
| installment.status | `PENDING`, `PARTIAL`, `PAID`, `OVERDUE` |
| collateral.status | `PLEDGED`, `RELEASED`, `SEIZED` |
| repayment.method | `CASH`, `BANK_TRANSFER`, `CARD`, `CHECK`, `MOBILE_MONEY` |

## Design notes

- **Money correctness:** `NUMERIC(14,2)` in the database; calculations in services use `brick/math` (or integer cents) and round half-up only at payment-allocation boundaries.
- **Snapshotting:** application stores income/debt/credit-score snapshots so later customer edits do not rewrite decision history. Loan stores the rate/term frozen at disbursement.
- **Allocation table:** `repayment_allocation` makes partial/over payments explainable and auditable (allocation order: fee -> interest -> principal, oldest installment first).
- **1:1 disbursement guard:** `loan.application_id` is unique, which prevents double disbursement at the database level in addition to service checks.
- **Soft archive for customers:** customers with loans/applications are archived, not hard-deleted.
- **Audit immutability:** audit rows are insert-only; the subscriber redacts secrets (passwords, verification codes and hashes, tokens).
- **Two-factor security:** email codes are single-use, expire after 10 minutes, allow 5 attempts, and are stored as one-way hashes. Pending login tokens are opaque HMAC tokens separate from API JWTs so they can never authenticate API requests.
- **PostgreSQL-specific:** JSONB for audit snapshots, `timestamptz` for all timestamps, `messenger_messages` table managed by Symfony Messenger transport.

## Migration plan (after approval)

1. Phase 2 migration: `app_user`.
2. Phase 3 migration: `customer`, `loan_offer`.
3. Phase 5 migration: `loan_application`, `application_comment`, `collateral` (application side).
4. Phase 6 migration: `loan`, `installment`, `repayment`, `repayment_allocation`, collateral loan link.
5. Phase 7/9 migrations: `notification`, `audit_log` (can also be introduced earlier if preferred).

If you want any of these brought forward or combined differently (e.g. a single initial migration), say so when approving the ERD.
