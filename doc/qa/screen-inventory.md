# Screen inventory: what each role saw

Recorded in the browser on 2026-12-04 by visiting every screen as each of the four roles (QA copy of the local data). Names, phone numbers and amounts are replaced by ‹name›, ‹phone› and ‹amount›.

Legend: ✅ opens · ⛔ 403 · ↪ redirected. "Amounts" is how many money figures were on screen; it must be 0 for Technical.

## Access at a glance

| Screen | Owner | Finance | Manager | Technical |
|---|---|---|---|---|
| `/` | ✅ | ✅ | ✅ | ✅ |
| `/dues` | ✅ | ✅ | ✅ | ↪ / |
| `/renewals` | ✅ | ✅ | ✅ | ⛔ |
| `/dashboard` | ✅ | ✅ | ✅ | ⛔ |
| `/forecast` | ✅ | ✅ | ⛔ | ⛔ |
| `/reports/cash` | ✅ | ✅ | ⛔ | ⛔ |
| `/clients` | ✅ | ✅ | ✅ | ✅ |
| `/clients/1` | ✅ | ✅ | ✅ | ✅ |
| `/clients/4` | ✅ | ✅ | ✅ | ✅ |
| `/clients/import` | ✅ | ✅ | ⛔ | ⛔ |
| `/clients/data-quality` | ✅ | ✅ | ✅ | ⛔ |
| `/contracts` | ✅ | ✅ | ✅ | ⛔ |
| `/contracts/1` | ✅ | ✅ | ✅ | ⛔ |
| `/contracts/current-periods` | ✅ | ✅ | ⛔ | ⛔ |
| `/follow-ups` | ✅ | ✅ | ✅ | ✅ |
| `/catalog` | ✅ | ⛔ | ⛔ | ⛔ |
| `/services` | ✅ | ✅ | ✅ | ✅ |
| `/services/1` | ✅ | ✅ | ✅ | ✅ |
| `/services/classify` | ✅ | ⛔ | ⛔ | ⛔ |
| `/services/non-payment` | ✅ | ✅ | ✅ | ⛔ |
| `/deadlines` | ✅ | ✅ | ✅ | ✅ |
| `/monitors` | ✅ | ✅ | ✅ | ✅ |
| `/vault/access-log` | ✅ | ⛔ | ⛔ | ⛔ |
| `/vault/offboarding/6` | ✅ | ⛔ | ⛔ | ⛔ |
| `/accounts` | ✅ | ✅ | ⛔ | ⛔ |
| `/accounts/1` | ✅ | ✅ | ⛔ | ⛔ |
| `/accounts/transfers` | ✅ | ✅ | ⛔ | ⛔ |
| `/accounts/entries` | ✅ | ✅ | ⛔ | ⛔ |
| `/accounts/reconcile` | ✅ | ✅ | ⛔ | ⛔ |
| `/suppliers` | ✅ | ✅ | ⛔ | ⛔ |
| `/categories` | ✅ | ✅ | ⛔ | ⛔ |
| `/employees` | ✅ | ⛔ | ⛔ | ⛔ |
| `/employees/1` | ✅ | ⛔ | ⛔ | ⛔ |
| `/payroll/close` | ✅ | ⛔ | ⛔ | ⛔ |
| `/payroll/adjustments` | ✅ | ⛔ | ⛔ | ⛔ |
| `/attendance/presence` | ✅ | ✅ | ⛔ | ⛔ |
| `/attendance/sessions` | ✅ | ✅ | ⛔ | ⛔ |
| `/attendance/summary` | ✅ | ✅ | ⛔ | ⛔ |
| `/attendance/corrections` | ✅ | ⛔ | ⛔ | ⛔ |
| `/attendance/leave` | ✅ | ✅ | ⛔ | ⛔ |
| `/attendance/holidays` | ✅ | ✅ | ⛔ | ⛔ |
| `/attendance/settings` | ✅ | ✅ | ⛔ | ⛔ |
| `/users` | ✅ | ⛔ | ⛔ | ⛔ |
| `/offices` | ✅ | ⛔ | ⛔ | ⛔ |
| `/settings` | ✅ | ⛔ | ⛔ | ⛔ |
| `/audit-log` | ✅ | ⛔ | ⛔ | ⛔ |
| `/notifications` | ✅ | ✅ | ✅ | ✅ |
| `/search?q=a` | ✅ | ✅ | ✅ | ✅ |
| `/settings/profile` | ✅ | ✅ | ✅ | ✅ |
| `/settings/security` | ↪ /user/confirm-password | ↪ /user/confirm-password | ↪ /user/confirm-password | ↪ /user/confirm-password |
| `/settings/notifications` | ✅ | ✅ | ✅ | ✅ |
| `/settings/appearance` | ✅ | ✅ | ✅ | ✅ |
| `/work` | ✅ | ✅ | ✅ | ✅ |
| `/dev/ui` | ✅ | ⛔ | ⛔ | ⛔ |

## Downloads

| File | Owner | Finance | Manager | Technical |
|---|---|---|---|---|
| `/dues/export` | ✅ vnd.openxmlf | ✅ vnd.openxmlf | ✅ vnd.openxmlf | ⛔ |
| `/contracts/export` | ✅ vnd.openxmlf | ✅ vnd.openxmlf | ✅ vnd.openxmlf | ⛔ |
| `/clients/export` | ✅ vnd.openxmlf | ✅ vnd.openxmlf | ✅ vnd.openxmlf | ✅ vnd.openxmlf |
| `/services/export` | ✅ vnd.openxmlf | ✅ vnd.openxmlf | ✅ vnd.openxmlf | ✅ vnd.openxmlf |
| `/clients/import/template` | ✅ csv | ✅ csv | ⛔ | ⛔ |
| `/clients/1/statement` | ✅ pdf | ✅ pdf | ✅ pdf | ⛔ |
| `/accounts/1/statement` | ✅ pdf | ✅ pdf | ⛔ | ⛔ |
| `/accounts/1/statement/export` | ✅ vnd.openxmlf | ✅ vnd.openxmlf | ⛔ | ⛔ |
| `/reports/cash/export` | ✅ vnd.openxmlf | ✅ vnd.openxmlf | ⛔ | ⛔ |
| `/reports/monthly-summary` | ✅ pdf | ✅ pdf | ⛔ | ⛔ |
| `/attendance/sessions/export` | ✅ vnd.openxmlf | ✅ vnd.openxmlf | ⛔ | ⛔ |
| `/attendance/summary/export` | ✅ vnd.openxmlf | ✅ vnd.openxmlf | ⛔ | ⛔ |
| `/attendance/summary/1/export` | ✅ vnd.openxmlf | ✅ vnd.openxmlf | ⛔ | ⛔ |
| `/attendance/summary/1/pdf` | ✅ pdf | ✅ pdf | ⛔ | ⛔ |
| `/employees/1/payslip` | ✅ pdf | ⛔ | ⛔ | ⛔ |
| `/contracts/1/past-periods` | ✅ json | ✅ json | ⛔ | ⛔ |
| `/clients/1/timeline` | ✅ json | ✅ json | ✅ json | ✅ json |
| `/services/options` | ✅ json | ✅ json | ✅ json | ✅ json |

## Screen by screen

For each screen: what the owner sees, then what each other role sees **less** (hidden) or **more**.

### `/` · Good evening, QA
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications, Send a WhatsApp renewal reminder to ‹name›, More
- **Amounts on screen (owner):** 12
- **Finance:** same as owner (amounts 12)
- **Manager:** same as owner (amounts 12)
- **Technical:** hidden buttons: More, Send a WhatsApp renewal reminder to ‹name› (amounts 0)

### `/dues` · Triage
- **Tabs:** Overdue 2, Today 0, This week 0, This month 1, Needs attention 0
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications, Export to Excel, Direction, Kind, Client, Pay, Postpone, Send a WhatsApp reminder to ‹name›
- **Fields / filters:** Direction, Kind, Client
- **Amounts on screen (owner):** 3
- **Finance:** same as owner (amounts 3)
- **Manager:** same as owner (amounts 3)
- **Technical:** redirected to /

### `/renewals` · Renewals
- **Tabs:** Overdue 2, This month 0, Next month 7, Up to 90 days 5, Declined 0
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications, Only those to contact today (10), Send a WhatsApp renewal reminder to ‹name›, More
- **Amounts on screen (owner):** 2
- **Finance:** same as owner (amounts 2)
- **Manager:** same as owner (amounts 2)
- **Technical:** 403

### `/dashboard` · Dashboard
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications
- **Amounts on screen (owner):** 11
- **Finance:** same as owner (amounts 10)
- **Manager:** same as owner (amounts 5)
- **Technical:** 403

### `/forecast` · Forecast
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications, 30 days, 60 days, 90 days, Also count overdue money in, as if collected on day one
- **Columns:** Week, In, Out, Balance
- **Amounts on screen (owner):** 21
- **Finance:** same as owner (amounts 21)
- **Manager:** 403
- **Technical:** 403

### `/reports/cash` · Cash report
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications, Export to Excel, Monthly summary PDF, 01 Jan 2026, 03 Dec 2026, Office, Account
- **Columns:** Category, Jan 2026, Feb 2026, Mar 2026, Apr 2026, May 2026, Jun 2026, Jul 2026, Aug 2026, Sept 2026, Oct 2026, Nov 2026, Dec 2026, Total, Office, In, Out, Cash result, Balance now, Inter-office sent, Inter-office received
- **Fields / filters:** Office, Account
- **Amounts on screen (owner):** 54
- **Finance:** same as owner (amounts 54)
- **Manager:** 403
- **Technical:** 403

### `/clients` · Clients
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications, Export to Excel, New client, CLIENT, STATUS, Delete ‹name›, Previous page, Next page
- **Columns:** CLIENT, STATUS, PHONE, OWES, NEXT DUE, LAST CONTACT
- **Fields / filters:** Name, code, NIF, contact or phone, Status, Tag, Wilaya, Source, Missing data, 10 25 50
- **Empty states seen:** No real phone, No contact person
- **Amounts on screen (owner):** 10
- **Finance:** same as owner (amounts 10)
- **Manager:** same as owner (amounts 10)
- **Technical:** hidden buttons: Delete ‹name›, New client; hidden columns: NEXT DUE, OWES (amounts 0)

### `/clients/1` · ‹name›
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications, Edit, Statement PDF, Overview, Timeline, Services (1), Billing, Contacts (0), Files (0), Credentials (0), Called, WhatsApp, Meeting, Note, Decision, Warning, Past event, Full timeline
- **Empty states seen:** No key moments yet
- **Amounts on screen (owner):** 3
- **Finance:** same as owner (amounts 3)
- **Manager:** same as owner (amounts 3)
- **Technical:** hidden buttons: Billing, Edit, Statement PDF (amounts 0)

### `/clients/4` · ‹name›
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications, Edit, Statement PDF, Overview, Timeline, Services (1), Billing, Contacts (0), Files (0), Credentials (1), Called, WhatsApp, Meeting, Note, Decision, Warning, Past event, Full timeline
- **Empty states seen:** No key moments yet
- **Amounts on screen (owner):** 3
- **Finance:** same as owner (amounts 3)
- **Manager:** same as owner (amounts 3)
- **Technical:** hidden buttons: Billing, Edit, Statement PDF (amounts 0)

### `/clients/import` · Import clients
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications, Preview import
- **Amounts on screen (owner):** 0
- **Finance:** same as owner (amounts 0)
- **Manager:** 403
- **Technical:** 403

### `/clients/data-quality` · Data quality
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications, Remove from all
- **Amounts on screen (owner):** 0
- **Finance:** same as owner (amounts 0)
- **Manager:** same as owner (amounts 0)
- **Technical:** 403

### `/contracts` · Contracts
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications, Export to Excel, New contract, Status: all, AMOUNT, PERIOD, STATUS, Edit, Pause, Cancel, Previous page, Next page
- **Columns:** CLIENT, AMOUNT, CYCLE, PERIOD, STATUS
- **Fields / filters:** Search by client name, Status: all, 10 25 50
- **Amounts on screen (owner):** 10
- **Finance:** same as owner (amounts 10)
- **Manager:** same as owner (amounts 10)
- **Technical:** 403

### `/contracts/1` · SaaS renewal · ‹name›
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications, Edit, Pause, Cancel
- **Empty states seen:** No attachment yet.
- **Amounts on screen (owner):** 5
- **Finance:** same as owner (amounts 5)
- **Manager:** same as owner (amounts 5)
- **Technical:** 403

### `/contracts/current-periods` · Periods before Khazna
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications
- **Empty states seen:** Nothing to record
- **Amounts on screen (owner):** 0
- **Finance:** same as owner (amounts 0)
- **Manager:** 403
- **Technical:** 403

### `/follow-ups` · Follow-ups
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications
- **Fields / filters:** Whose follow-ups
- **Empty states seen:** Nothing overdue., Nothing planned for today., Nothing planned yet.
- **Amounts on screen (owner):** 0
- **Finance:** hidden fields: Whose follow-ups (amounts 0)
- **Manager:** hidden fields: Whose follow-ups (amounts 0)
- **Technical:** hidden fields: Whose follow-ups (amounts 0)

### `/catalog` · Service catalog
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications, New product, Add, Move Domain name up, Move Domain name down, Edit, Deactivate, Move Shared hosting up, Move Shared hosting down, Move Email hosting up, Move Email hosting down, Move Website up, Move Website down, Move Web application up, Move Web application down, Move Android app up, Move Android app down, Move iOS app up, Move iOS app down, Move Software subscription up, Move Software subscription down, Move Maintenance plan up, Move Maintenance plan down, Move SEO and social media up, Move SEO and social media down, Move Other service up, Move Other service down, Move Legacy subscription up, Move Legacy subscription down
- **Amounts on screen (owner):** 0
- **Finance:** 403
- **Manager:** 403
- **Technical:** 403

### `/services` · Services
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications, My services, Export to Excel, SERVICE, CLIENT, KIND, STATUS, Previous page, Next page
- **Columns:** SERVICE, CLIENT, KIND, STATUS, LOOKED AFTER BY, PAID THROUGH
- **Fields / filters:** Name, reference, domain, package name or client, Status, Kind, Looked after by, Managed by, 10 25 50
- **Amounts on screen (owner):** 0
- **Finance:** extra buttons: Show them (amounts 0)
- **Manager:** extra buttons: Show them (amounts 0)
- **Technical:** extra buttons: Show them (amounts 0)

### `/services/1` · ‹name›
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications, Suspend, End, Replace, Edit, Overview, Monitors (0), Timeline, Notes (0), Files (0), Credentials (0), Add
- **Fields / filters:** Looked after by
- **Empty states seen:** No details recorded yet., No supplier contract line points to this service., No deadline at a provider.
- **Amounts on screen (owner):** 2
- **Finance:** hidden buttons: Add, Edit, End, Replace, Suspend; hidden fields: Looked after by (amounts 2)
- **Manager:** hidden buttons: Add, Edit, End, Replace, Suspend; hidden fields: Looked after by (amounts 2)
- **Technical:** same as owner (amounts 0)

### `/services/classify` · Classify services from old contracts
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications, Save rows, It covers several services
- **Fields / filters:** Product for ‹name›, Name for ‹name›, Domain or identifier
- **Amounts on screen (owner):** 31
- **Finance:** 403
- **Manager:** 403
- **Technical:** 403

### `/services/non-payment` · Unpaid services
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications
- **Empty states seen:** No service is that late.
- **Amounts on screen (owner):** 0
- **Finance:** same as owner (amounts 0)
- **Manager:** same as owner (amounts 0)
- **Technical:** 403

### `/deadlines` · Deadlines
- **Tabs:** Overdue 0, Within 7 days 0, Within 30 days 0, Within 90 days 1, Missing dates 1
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications, Handled, Dismiss
- **Fields / filters:** Kind, Person, Client
- **Amounts on screen (owner):** 0
- **Finance:** hidden buttons: Dismiss, Handled (amounts 0)
- **Manager:** hidden buttons: Dismiss, Handled (amounts 0)
- **Technical:** same as owner (amounts 0)

### `/monitors` · Monitors
- **Tabs:** All, Down 1, Warning 0, Up 1, Not checked yet 0
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications
- **Amounts on screen (owner):** 0
- **Finance:** same as owner (amounts 0)
- **Manager:** same as owner (amounts 0)
- **Technical:** same as owner (amounts 0)

### `/vault/access-log` · Vault access log
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications, Everyone, All clients, All credentials, Everything, From, To, Apply, Previous page, Next page
- **Columns:** WHEN, WHO, WHAT, CREDENTIAL, REASON, IP
- **Fields / filters:** Everyone, All clients, All credentials, Everything, 10 25 50
- **Amounts on screen (owner):** 0
- **Finance:** 403
- **Manager:** 403
- **Technical:** 403

### `/vault/offboarding/6` · Secrets ‹name› saw
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications
- **Empty states seen:** Nothing to change
- **Amounts on screen (owner):** 0
- **Finance:** 403
- **Manager:** 403
- **Technical:** 403

### `/accounts` · Accounts
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications, New account, Edit
- **Amounts on screen (owner):** 7
- **Finance:** hidden buttons: Edit, New account (amounts 7)
- **Manager:** 403
- **Technical:** 403

### `/accounts/1` · ‹name›
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications, Export to Excel, Statement PDF, Edit, From, To
- **Empty states seen:** No entries
- **Amounts on screen (owner):** 5
- **Finance:** hidden buttons: Edit (amounts 5)
- **Manager:** 403
- **Technical:** 403

### `/accounts/transfers` · Transfers
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications, New transfer
- **Empty states seen:** No transfers yet
- **Amounts on screen (owner):** 0
- **Finance:** same as owner (amounts 0)
- **Manager:** 403
- **Technical:** 403

### `/accounts/entries` · Manual entries
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications, New entry
- **Empty states seen:** No manual entries yet
- **Amounts on screen (owner):** 0
- **Finance:** same as owner (amounts 0)
- **Manager:** 403
- **Technical:** 403

### `/accounts/reconcile` · Reconcile
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications, ‹name› ‹name› · never counted due, 03 Dec 2026, Save the count
- **Fields / filters:** Counted or read from the statement, Note (optional)
- **Empty states seen:** No counts yet
- **Amounts on screen (owner):** 1
- **Finance:** same as owner (amounts 1)
- **Manager:** 403
- **Technical:** 403

### `/suppliers` · Suppliers
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications, New supplier
- **Fields / filters:** Search suppliers
- **Empty states seen:** No suppliers yet
- **Amounts on screen (owner):** 0
- **Finance:** same as owner (amounts 0)
- **Manager:** 403
- **Technical:** 403

### `/categories` · Categories
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications, New category, Rename, Deactivate
- **Amounts on screen (owner):** 0
- **Finance:** same as owner (amounts 0)
- **Manager:** 403
- **Technical:** 403

### `/employees` · Employees
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications, New employee
- **Amounts on screen (owner):** 3
- **Finance:** 403
- **Manager:** 403
- **Technical:** 403

### `/employees/1` · ‹name›
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications, Payslip PDF, Advance, Edit, Make a new code, Remove, Add a raise
- **Amounts on screen (owner):** 2
- **Finance:** 403
- **Manager:** 403
- **Technical:** 403

### `/payroll/close` · Month-close
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications, Close November 2026
- **Columns:** Employee, Salary, Bonuses, Deductions, Advances, Salary due, State
- **Fields / filters:** Month
- **Empty states seen:** No salary is set for this month.
- **Amounts on screen (owner):** 15
- **Finance:** 403
- **Manager:** 403
- **Technical:** 403

### `/payroll/adjustments` · Payroll adjustments
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications, New adjustment
- **Fields / filters:** Month
- **Empty states seen:** Nothing for this month
- **Amounts on screen (owner):** 0
- **Finance:** 403
- **Manager:** 403
- **Technical:** 403

### `/attendance/presence` · Who is working now
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications
- **Amounts on screen (owner):** 0
- **Finance:** same as owner (amounts 0)
- **Manager:** 403
- **Technical:** 403

### `/attendance/sessions` · Attendance
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications, Export to Excel, Add session, Employee, Status, From, To, EMPLOYEE, STARTED, STATUS, Approve, Edit, Delete session for ‹name›, Previous page, Next page
- **Columns:** EMPLOYEE, STARTED, ENDED, WORKED, STATUS, REVIEW, SOURCE
- **Fields / filters:** Search by employee, Employee, Status, 10 25 50
- **Amounts on screen (owner):** 0
- **Finance:** hidden buttons: Add session, Approve, Delete session for ‹name›, Edit (amounts 0)
- **Manager:** 403
- **Technical:** 403

### `/attendance/summary` · Monthly summary
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications, Export to Excel, Previous month, Next month, Excel, PDF
- **Columns:** Employee, Worked, Expected, To make up, Extra, Days worked, Days off, Sessions
- **Amounts on screen (owner):** 0
- **Finance:** same as owner (amounts 0)
- **Manager:** 403
- **Technical:** 403

### `/attendance/corrections` · Correction requests
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications
- **Empty states seen:** No correction requests
- **Amounts on screen (owner):** 0
- **Finance:** 403
- **Manager:** 403
- **Technical:** 403

### `/attendance/leave` · Leave
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications, Add leave, Previous year, Next year
- **Empty states seen:** No leave this year
- **Amounts on screen (owner):** 0
- **Finance:** hidden buttons: Add leave (amounts 0)
- **Manager:** 403
- **Technical:** 403

### `/attendance/holidays` · Holidays
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications, Add a holiday, Previous year, Next year
- **Empty states seen:** No holidays this year
- **Amounts on screen (owner):** 0
- **Finance:** hidden buttons: Add a holiday (amounts 0)
- **Manager:** 403
- **Technical:** 403

### `/attendance/settings` · Attendance settings
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications, Allow self-correction, Save settings
- **Fields / filters:** Auto-close time, Paid break allowance (minutes), Self-correction window (hours)
- **Amounts on screen (owner):** 0
- **Finance:** hidden buttons: Save settings (amounts 0)
- **Manager:** 403
- **Technical:** 403

### `/users` · Users
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications, New user, USER, Edit, Previous page, Next page
- **Columns:** USER, EMAIL, ROLE, OFFICE, STATUS, VAULT
- **Fields / filters:** 10 25 50
- **Empty states seen:** No 2FA
- **Amounts on screen (owner):** 0
- **Finance:** 403
- **Manager:** 403
- **Technical:** 403

### `/offices` · Offices
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications, New office, OFFICE, Edit, Deactivate, Previous page, Next page
- **Columns:** OFFICE, CITY, USERS, STATUS
- **Fields / filters:** 10 25 50
- **Amounts on screen (owner):** 0
- **Finance:** 403
- **Manager:** 403
- **Technical:** 403

### `/settings` · Settings
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications, Saturday, Month, Save settings
- **Fields / filters:** Saturday, Currency label, Salary due day, Milestone payment term (days), WhatsApp reminder, Yearly notice ladder, Quarterly notice ladder, Monthly notice ladder, French, Arabic, Google Play target API deadline, Month, Suspension proposal after (days unpaid), Quiet days for a new monitor
- **Amounts on screen (owner):** 0
- **Finance:** 403
- **Manager:** 403
- **Technical:** 403

### `/audit-log` · Audit log
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications, All users, All entities, From, To, Apply, Previous page, Next page
- **Columns:** WHEN, USER, EVENT, ENTITY, REASON, CHANGES
- **Fields / filters:** All users, All entities, 10 25 50
- **Amounts on screen (owner):** 0
- **Finance:** 403
- **Manager:** 403
- **Technical:** 403

### `/notifications` · 
- **Amounts on screen (owner):** 0
- **Finance:** same as owner (amounts 0)
- **Manager:** same as owner (amounts 0)
- **Technical:** same as owner (amounts 0)

### `/search?q=a` · 
- **Amounts on screen (owner):** 0
- **Finance:** same as owner (amounts 0)
- **Manager:** same as owner (amounts 0)
- **Technical:** same as owner (amounts 0)

### `/settings/profile` · Profile settings
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications, Save, Delete account
- **Fields / filters:** Name, Email address
- **Amounts on screen (owner):** 0
- **Finance:** same as owner (amounts 0)
- **Manager:** same as owner (amounts 0)
- **Technical:** same as owner (amounts 0)

### `/settings/security` · Confirm password
- **Buttons:** Show password, Confirm password
- **Fields / filters:** Password
- **Amounts on screen (owner):** 0
- **Finance:** redirected to /user/confirm-password
- **Manager:** redirected to /user/confirm-password
- **Technical:** redirected to /user/confirm-password

### `/settings/notifications` · Notification settings
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications, Renewals to contact in the bell, Renewals to contact in the daily email, Deadlines coming up in the bell, Deadlines coming up in the daily email, Missed deadlines in the bell, Missed deadlines in the daily email, Monitors in the bell, Monitors in the daily email, Follow-ups in the bell, Follow-ups in the daily email, Overdue dues in the bell, Overdue dues in the daily email, Suspension proposals in the bell, Suspension proposals in the daily email, Services to resume in the bell, Services to resume in the daily email, Secrets to change in the bell, Secrets to change in the daily email, Vault offboarding in the bell, Vault offboarding in the daily email, Save preferences
- **Columns:** Type, Bell, Daily email
- **Amounts on screen (owner):** 0
- **Finance:** hidden buttons: Secrets to change in the bell, Secrets to change in the daily email, Vault offboarding in the bell, Vault offboarding in the daily email (amounts 0)
- **Manager:** hidden buttons: Overdue dues in the bell, Overdue dues in the daily email, Secrets to change in the bell, Secrets to change in the daily email, Vault offboarding in the bell, Vault offboarding in the daily email (amounts 0)
- **Technical:** hidden buttons: Overdue dues in the bell, Overdue dues in the daily email, Renewals to contact in the bell, Renewals to contact in the daily email, Secrets to change in the bell, Secrets to change in the daily email, Suspension proposals in the bell, Suspension proposals in the daily email, Vault offboarding in the bell, Vault offboarding in the daily email (amounts 0)

### `/settings/appearance` · Appearance settings
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications, Light, Dark, System
- **Amounts on screen (owner):** 0
- **Finance:** same as owner (amounts 0)
- **Manager:** same as owner (amounts 0)
- **Technical:** same as owner (amounts 0)

### `/work` · 
- **Buttons:** Continue
- **Fields / filters:** Code
- **Amounts on screen (owner):** 0
- **Finance:** same as owner (amounts 0)
- **Manager:** same as owner (amounts 0)
- **Technical:** same as owner (amounts 0)

### `/dev/ui` · Shared UI kit
- **Tabs:** All 8, Incoming 5, Outgoing 3, Paid 3
- **Buttons:** Toggle sidebar, Search Ctrl K, Notifications, Light, Dark, System, 13 Nov 2026, Status: all, From, To, All offices, Account, CLIENT, DUE, AMOUNT, Previous page, Next page, Open form dialog, Open confirm dialog, Show toast, Add due
- **Columns:** CLIENT, ARABIC, DUE, STATUS, AMOUNT
- **Fields / filters:** Money input, Search client, Arabic name or phone, Status: all, All offices, Account, 10 25 50
- **Empty states seen:** No dues yet
- **Amounts on screen (owner):** 13
- **Finance:** 403
- **Manager:** 403
- **Technical:** 403

