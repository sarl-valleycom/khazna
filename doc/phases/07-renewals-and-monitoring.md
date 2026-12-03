# Phase 07: Renewals, deadlines and monitoring

| | |
|---|---|
| Effort | 2 to 3 weeks |
| Depends on | 06 |
| Outcome | Every renewal is contacted on a schedule and its result recorded. No domain, certificate, hosting plan, store membership or store deadline lapses unnoticed. Websites and email setups are checked automatically. Each person starts the day from a Today page |
| Requirement IDs | REN-01..07, DL-01..06, MON-01..07, NTF-01..05, TOD-01..03, SUS-01..02 |

Two kinds of "expiry" are tracked, on purpose separately (`architecture.md` AD-07):

| | Commercial renewal | Technical deadline |
|---|---|---|
| What | The client's next billing period | An expiry at a provider: registry, host, SSL, Apple, Google |
| Source of truth | Contract and dues | `service_deadlines` (manual or from a monitor) |
| Risk if missed | Unpaid service | The service stops working, even though the client paid |

---

## 07.1 Renewals

- [x] **REN-01** `NextRenewal` support class: for a recurring contract, the start of the period after `PaidThrough`, or the earliest open due. Independent of the dues generation window (dues are still generated 30 days ahead; renewals are visible 90 days ahead). Unit tests with hand-computed dates.
- [x] **REN-02** Renewals page (`billing.view`): tabs Overdue, This month, Next month, In 60–90 days, Declined (last 12 months). Each row: client, the contract's services, amount, renewal date, renewal state, last contact on this renewal, the ladder step due today, actions.
- [x] **REN-03** Notice ladder in settings, per cycle. Default yearly: −60, −30, −7, 0, +7, +15 days; quarterly: −21, −7, 0, +7; monthly: −7, 0, +5. A renewal is "to contact today" when a step has been reached and nobody has sent a reminder or logged an interaction on it since the previous step.
- [x] **REN-04** Actions on a renewal: **Send reminder** (the existing WhatsApp builder, with a template per step), **Mark notified**, **Client confirmed**, **Client declined** (reason: `price`, `not_needed`, `competitor`, `closing_business`, `unhappy`, `other`, plus a note). Declined cancels the renewal's due with that reason, sets `renewal_state = declined`, and schedules the contract's services to end on the paid-through date (`architecture.md` section 6). Payment writes `renewal.paid` on each service.
- [x] **REN-05** Message templates in settings, per ladder step and per language (`fr`, `ar`), with variables `{client}`, `{services}`, `{amount}`, `{renewal_date}`, `{paid_through}`. The client's (or contact's) preferred language picks the template.
- [x] **REN-06** Dashboard card "Renewals this month": paid, declined, still open, and the renewal rate (paid ÷ renewals that came due).
- [x] **REN-07** `services:apply-scheduled-ends` nightly job ends services whose `scheduled_end_on` has passed, with the scheduled reason.

Notes (07.1):
- The renewals page is `/renewals` (`billing.view`). Its tabs are Overdue, This month, Next month, Up to 90 days (everything after next month within the 90-day horizon) and Declined. `/renewals?contact=1` lists only the renewals to contact today.
- Contact on a renewal means a WhatsApp reminder sent from it, or **Mark notified** or **Client confirmed**. A call logged on the client page is not tied to a renewal, so it does not count: after such a call, use Mark notified. A confirmed renewal is not chased before its date, only after it.
- REN-05 deviation: messages are kept per phase of the ladder (before the date, on the day, after it) and per language, not per step. That is 6 messages instead of 26 across the three ladders, and they still fit when the steps change. A language other than `fr` or `ar` gets the French message.
- Declining needs the right to change the contract's status, because it cancels the contract. A due that already has payments cannot be declined. The services end on the paid-through date; with nothing paid, on the day before the renewal; never before today. As when a contract is canceled, a service the person may not manage stays live, and they are told.
- A client who changes their mind keeps the service: the nightly job skips a service that a running contract bills again (a new contract, or the old one active again) and drops its scheduled end.
- REN-06: the rate is paid ÷ (paid + declined + still open after their date), over subscription dues dated this month. A due canceled for another reason (the contract was ended) is not a renewal.
- `renewal.paid` is written for payments recorded now, not for history entered as paid before Khazna.

## 07.2 Technical deadlines

- [x] **DL-01** `service_deadlines` table. Activating a service creates its kind's default deadlines (`architecture.md` section 5); the activation form asks for each date (for a domain: "registry expiry date").
- [x] **DL-02** Deadlines page: open deadlines by date (Overdue, Within 7 days, Within 30 days, Within 90 days); filters kind, assigned person, client. **Handled** asks for the new expiry date and a note, then creates the next instance for yearly deadlines and writes `deadline.handled` ("Domain renewed at the registrar until 10 Jan 2028"). **Dismiss** asks for a reason ("the client renews it himself").
- [x] **DL-03** Google Play target-API deadline: one setting (date, default 31 August, yearly). Every active `android_app` service gets a `store_target_api` deadline on that date. Changing the setting moves the open ones.
- [x] **DL-04** Apple Developer membership: stored on `ios_app` services whose Apple team is ours, with the team id in details. Handling the deadline on one app handles it on every app with the same team id.
- [x] **DL-05** Mismatch warning on the service page and the Today page when a provider expiry falls **before** the client's paid-through date ("Client paid through 1 Jun 2027, but the domain expires at the registrar on 10 Jan 2027").
- [x] **DL-06** `deadlines:refresh` nightly job: marks passed deadlines `missed` (writes `deadline.missed`, a key moment) and creates missing yearly instances.

Notes (07.2):
- Defaults per kind: domain → registry expiry; hosting → hosting plan expiry; email → licence renewal for Google Workspace, Microsoft 365 and Zoho only; Android app → Google Play target API (automatic, from the setting); iOS app → Apple membership, only when the Apple team is ours (its 10-character team id is in the service details). All yearly.
- A date left empty at activation is listed under the deadlines page's **Missing** tab, with a link that opens the service on the date to enter.
- The next yearly instance is created when a deadline is handled. The nightly job gives every live Android app its target API deadline if it has none, and also announces deadlines 30 and 7 days ahead (NTF-02).
- A missed deadline stays on the deadlines page under Overdue until it is handled or dismissed. Moved to a new date, it is announced and reported missed again for that date.
- A dismissed deadline stays settled: the nightly job and the certificate monitor do not bring it back for the same date, and a kind dismissed since the service went live is not listed as missing.
- Ending a service closes its pending deadlines (status `closed`), so they are never reported missed. A service live again is asked for its dates afresh. Replacing a service gives the successor the dates typed into the replace form.
- Changing the Google Play date keeps each open deadline in its own year; a date already past in that year moves to the next.

## 07.3 Monitors

- [x] **MON-01** `monitors` and `monitor_results` tables. Activating a service creates its kind's default monitors (`architecture.md` section 5), which can be edited or disabled.
- [x] **MON-02** Runners:
  - `http`: GET with at most 3 redirects and a 10 s timeout. Under 400 is up. Records latency.
  - `ssl`: reads the certificate (peer certificate capture on a TLS socket). Warning under 21 days, down when expired or invalid. Creates or updates the service's `ssl_expiry` deadline with source `monitor`.
  - `dns_mx`, `dns_a`: compares records with the expected values. A mismatch is a warning and writes `monitor.moved_away` (a key moment: the client may have moved email or the site to someone else).
  - `rdap_expiry`: for domains whose registry has an RDAP server (found through the IANA bootstrap file). Proposes an update to the `registry_expiry` deadline when the registry date changed. `.dz` domains stay manual until a reliable source is confirmed.
  - `app_store_version`: the public iTunes lookup by bundle id. Updates the service's current version and last release date. No result means "not on the store", which is down.
- [x] **MON-03** Down after 2 consecutive failures, recovered after 1 success. Only status changes write timeline events and notifications, never individual checks.
- [x] **MON-04** Throttling: the dispatcher runs every minute and starts at most 20 checks, one at a time per host. A generic user agent (`KhaznaMonitor/1.0`) with no company or client details.
- [x] **MON-05** Monitors tab on the service page: status, last check, last 7 days, 30-day uptime percentage.
- [x] **MON-06** `monitors:prune` deletes results older than 90 days.
- [x] **MON-07** Quiet first week: monitor notifications stay off for 7 days after a monitor is created (a setting), to remove false alarms before people learn to ignore them.

Notes (07.3):
- Defaults per kind: domain → `dns_a`, plus `rdap_expiry` except for `.dz`; hosting → `http`; email → `dns_mx`; website and web app → `http` and `ssl`; iOS app → `app_store_version`. "Add the usual monitors" on the service page creates any that are missing.
- A DNS monitor with no expected value learns it from its first good check; the value can be edited.
- RDAP never changes a deadline by itself: the date the registry gives is offered in the **Handled** dialog, and a person confirms it.
- The dispatcher picks the due monitors in SQL (`next_check_at`), soonest first, and stops after 50 seconds, so one slow minute never overlaps the next. Checking intervals run from 1 minute to 1 day. A run killed mid-check holds its lock for 5 minutes at most.
- A DNS monitor moved to a new address forgets the old expected records (unless new ones are typed) and learns the new address's first good answer, so moving it is never reported as "moved away".
- A failed read of the IANA RDAP list is retried after 10 minutes instead of being kept for a day.
- Results are pruned every Sunday at 03:00. The quiet period is a setting (default 7 days); events are still written during it, only the notifications wait.

## 07.4 Notifications

- [x] **NTF-01** Laravel database notifications. A bell with the unread count; mark one or all as read.
- [x] **NTF-02** Who gets what:

  | Event | Recipients |
  |---|---|
  | Renewal ladder step reached | Users with `billing.view` who follow renewals (a preference) |
  | Deadline in 30 days, in 7 days, missed | The deadline's assigned person, else the service's; the owner for missed |
  | Monitor down, recovered, moved away | The service's assigned person and the owner |
  | Follow-up due | Its person |
  | Due overdue | Users with `billing.manage` |
  | Suspension proposal (07.6) | The owner |

- [x] **NTF-03** Preferences per user and per type: in-app on or off, daily digest on or off.
- [x] **NTF-04** Daily digest email at 07:30, sent only when it has content, one section per type, each line linking into Khazna. Needs an SMTP account (open question 4).
- [x] **NTF-05** Notifications and emails follow the same rules as page props: no amounts for users without `billing.view`, never a secret.

Notes (07.4):
- The bell is in the page header. Preferences are under Settings › Notifications; every type starts on, and a type someone may not receive is never offered.
- Each notification is written for its recipient, so its text has amounts only for people with `billing.view`. The same notification is never sent twice (one key per event and person).
- "The owner" means every active user with the owner role.
- Overdue-due notifications cover dues that went overdue in the last 7 days, so the first run does not flood people with old dues.
- The digest goes through the application mailer (`MAIL_*` in `.env`). Until the SMTP account of open question 4 is set, use `notifications:digest --no-mail` to fill the bell without sending emails.
- SUS-02 is sent for every suspended service on the contract whose due was paid, with a **Resume service** action.

## 07.5 Today page

- [x] **TOD-01** `/` becomes the Today page. The current triage page moves to Billing › Dues (`/dues`) with all its tabs and filters unchanged.
- [x] **TOD-02** Sections, each shown only with the capability it needs: follow-ups, renewals to contact today, deadlines overdue or within 7 days, monitors not up, mismatches (DL-05), overdue dues, tickets assigned to me (from 09), credential rotations due (from 08).
- [x] **TOD-03** Ten rows per section with "see all". The sidebar shows counts for renewals, deadlines and monitors.

Notes (07.5):
- The tickets (09) and credential rotations (08) sections arrive with those phases.
- The sidebar counts are kept for 5 minutes per person and recounted as soon as that person changes something.

## 07.6 Suspension for non-payment

- [x] **SUS-01** A list of active services whose contract has a due overdue for at least N days (setting, default 30). "Suspend for non-payment" opens the suspend form with reason `non_payment` and a prefilled message for the client. Never automatic.
- [x] **SUS-02** When that due is paid, the owner is notified with a "Resume service" action.

Notes (07.6):
- The list is `/services/non-payment` (`billing.view`). The **Suspend…** button needs `services.manage`. It opens the service with the suspend form prefilled ("Suspended for non-payment: the amount due on 03/11/2026 is 30 days overdue…"); a person still confirms.
- The morning run sends the owner one suspension proposal per service and due.

Scheduled jobs (Algiers time): `services:apply-scheduled-ends` 01:45, `deadlines:refresh` 02:00, `monitors:run` every minute, `monitors:prune` Sunday 03:00, `notifications:digest` 07:30.

Settings added to the admin Settings page: the notice ladder per cycle, the renewal messages, the Google Play target API date (changing it moves the open deadlines), the suspension delay and the monitors' quiet days.

---

## Acceptance scenarios

1. A yearly contract renews on 1 Feb 2027. On 3 Dec 2026 (step −60) it appears in "to contact today". After a reminder is sent it disappears, and comes back on 2 Jan 2027 (step −30).
2. The client declines: the due is canceled with the reason, the services are scheduled to end on the paid-through date, the nightly job ends them that day, and the client becomes `former` if nothing else is live. The timeline shows `renewal.declined`, then `service.ended`, then `client.lifecycle_changed`.
3. A domain's registry expiry is 10 Jan 2027. It shows under "Within 30 days" from 11 Dec 2026. Handled with a new date of 10 Jan 2028: the next deadline exists and the timeline reads "Domain renewed at the registrar until 10 Jan 2028".
4. A client paid through 1 Jun 2027 with a registry expiry of 10 Jan 2027 shows the mismatch warning on the service page and on Today.
5. A website answers 500 twice in a row: the monitor is down, one event, one notification to the assigned person. One success later: recovered, one event.
6. An email service's MX records no longer match the expected hosts: `monitor.moved_away` appears as a key moment and the owner is notified.
7. A certificate expiring in 14 days: the monitor is in warning, and the `ssl_expiry` deadline exists with the certificate's date.
8. A technician's digest lists deadlines and monitors and contains no amount.
9. A due 30 days overdue puts its service on the suspension list. After suspension and then payment, the owner gets the "Resume service" notification.

Tested in `tests/Feature/Phase7`: scenarios 1 and 2 in `RenewalsTest`, 3 and 4 in `DeadlinesTest` (4 also on Today in `TodayTest`), 5 to 7 in `MonitorsTest`, 8 in `NotificationsTest`, 9 in `TodayTest`.

## Exit checklist

- [ ] Every active domain, hosting, iOS and Android service has its deadlines with real dates.
- [ ] Monitors run for every website and email service; one week passed with no false alarm left unexplained.
- [ ] The digest is received by the owner and at least one technician.
- [ ] The team uses the Today page as its start page for a week.

## Open questions

| # | Question | Default |
|---|---|---|
| 1 | Notice ladder steps | As in REN-03 |
| 2 | Who renews domains and hosting at the providers? | The service's assigned person; the owner if none |
| 3 | Do we renew at the registrar before the client pays? | Khazna shows the mismatch; the decision stays human |
| 4 | Which SMTP account sends the digest? | A dedicated `no-reply@` mailbox on the company domain |
| 5 | Is there a reliable source for `.dz` expiry dates? | No; entered by hand |
| 6 | Non-payment suspension threshold | 30 days |
