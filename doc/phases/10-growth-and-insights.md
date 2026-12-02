# Phase 10: Growth and insights

| | |
|---|---|
| Effort | 3 weeks |
| Depends on | 07 (renewals, deadlines, monitors), 09 (tickets, time, warranty) |
| Outcome | Khazna tells us which clients are at risk and why, where the next sales are, what each service type earns, and how the business is trending month by month |
| Requirement IDs | OPP-01..06, SIG-01..03, WS-01..02, HLT-01..04, REV-01..07, PRF-01..02, RPT-01 |

Every number and every suggestion on these screens explains itself: which rule, which data. No unexplained scores (`architecture.md` AD-10).

---

## 10.1 Opportunities

- [ ] **OPP-01** `opportunities` table. Pipeline board (one column per stage) and a list view. Filters: kind, source, owner, expected close month.
- [ ] **OPP-02** Create from the client page: kind, catalog type, related service, expected amount and cycle, expected close date, owner.
- [ ] **OPP-03** Default probability per stage: identified 10%, contacted 20%, proposal sent 40%, negotiation 60%. Pipeline value is weighted (amount × probability), with recurring amounts counted as one year.
- [ ] **OPP-04** **Won** opens the "Add service" flow from 06 prefilled from the opportunity, in one transaction. The opportunity keeps links to the service and contract it produced. Writes `opportunity.won`.
- [ ] **OPP-05** **Lost** requires a reason (`price`, `competitor`, `no_budget`, `no_response`, `not_needed`, `timing`, `other`) and writes `opportunity.lost`.
- [ ] **OPP-06** A `change_request` ticket with an estimate gets a "Quote it" action that creates a `project` opportunity linked to the ticket.

## 10.2 Signals: opportunities Khazna suggests

- [ ] **SIG-01** `opportunities:signals` nightly job. Each rule creates at most one suggestion per subject, using `source_key`:

  | Signal | Suggested opportunity |
  |---|---|
  | Android app whose store target-API deadline is within 120 days and no maintenance plan covers it | "Yearly Android update" |
  | Warranty ends within 30 days and no maintenance plan | Maintenance plan |
  | Domain or website with us, no email service | Email hosting |
  | Website with us, hosted elsewhere (`managed_by = third_party`) | Hosting |
  | Android app without the iOS version, or the reverse | Second platform |
  | Maintenance usage over 100% two periods in a row | Bigger plan |
  | Renewal declined 6 months ago, or client `former` for 6 months | Win-back call |

- [ ] **SIG-02** Suggestions appear in a "Suggested" column. One click accepts (stage `identified`) or dismisses with a reason; a dismissed suggestion does not come back for 12 months.
- [ ] **SIG-03** Each suggestion shows the fact that triggered it, with a link (the deadline, the warranty date, the usage meter).

## 10.3 Cross-sell grid

- [ ] **WS-01** Grid of active clients (rows) × service kinds (columns). A cell shows "has" (a live service), "had" (only ended ones) or nothing. Filters: tag, wilaya, lifecycle. Each column shows the share of clients that have that kind.
- [ ] **WS-02** Clicking an empty cell creates an opportunity prefilled with the client and kind. Selecting several empty cells in a column creates them in bulk.

## 10.4 Client health

- [ ] **HLT-01** Score from 100, minus points per rule. Each applied rule is stored with its points, so the client page can say why:

  | Rule | Points |
  |---|---|
  | A due overdue by more than 30 days | −30 |
  | A due overdue by 1 to 30 days | −10 |
  | Average lateness over the last 4 paid dues above 15 days | −10 |
  | Active client with no interaction for 120 days | −15 |
  | A renewal declined in the last 12 months | −15 |
  | A service ended in the last 6 months without a replacement | −10 |
  | `monitor.moved_away` in the last 90 days | −20 |
  | 3 or more `high` or `urgent` tickets in the last 30 days | −10 |
  | A service added in the last 6 months | +5 (capped at 100) |

  Bands: 75 and above green, 50 to 74 amber, under 50 red.
- [ ] **HLT-02** `insights:health` writes a daily snapshot per client. The client page shows the band, the reasons and a 90-day trend line.
- [ ] **HLT-03** At-risk list: red clients, and clients that lost 20 points or more in 30 days.
- [ ] **HLT-04** Attention lists: active clients without an interaction for 90 days; former clients worth a win-back call (from SIG-01); clients whose only contact with us in a year was a payment reminder.

## 10.5 Revenue

- [ ] **REV-01** ARR: the sum of current recurring contract lines, each times 12 ÷ its cycle in months. MRR = ARR ÷ 12. Paused and canceled contracts are excluded. Broken down by service kind (from the lines' services), and by client.
- [ ] **REV-02** Monthly movements from contract and line history: new, expansion, contraction and churned ARR. Net revenue retention over 12 months = (starting ARR + expansion − contraction − churn) ÷ starting ARR.
- [ ] **REV-03** Renewal rate trend per month (from REN-06).
- [ ] **REV-04** Lifetime value per client: everything paid, History account included. Average per client, and per cohort (year of `client_since`).
- [ ] **REV-05** Concentration: share of ARR from the top 5 clients, with a warning above 40%.
- [ ] **REV-06** `insights:monthly-snapshot` stores the month's figures on the 1st. Charts read snapshots for past months and live data for the current one. If a later correction changes a past month, the chart keeps the snapshot and shows a note with the recomputed value.
- [ ] **REV-07** Referrals: for each client, the clients they brought and those clients' ARR.

## 10.6 Profitability (owner only)

- [ ] **PRF-01** Per service and per client, per year: revenue (each line's share of the paid dues) − linked costs (supplier contract lines pointing at the service) − time cost (minutes × an internal hourly cost set by the owner) = margin.
- [ ] **PRF-02** Margin per service kind. Costs not linked to a service are shown apart as "shared costs".

## 10.7 Relationship report

- [ ] **RPT-01** Client relationship PDF for account reviews and renewal meetings, in the client's language: client since, services, key moments from the timeline, tickets and releases of the year, uptime. An internal version adds amounts paid per year and the health reasons. The person generating it picks the version.

---

## Acceptance scenarios

1. The signal job suggests "Yearly Android update" once for each Android app without a maintenance plan. A dismissed suggestion does not come back on the next run.
2. Winning an opportunity creates the service and contract; next month's snapshot shows the new ARR; the timeline shows `opportunity.won` and `service.ordered` in one batch.
3. Clicking an empty cell in the cross-sell grid opens a prefilled opportunity.
4. A client with a due 45 days overdue and no interaction for 130 days scores 55 (amber), with both reasons listed.
5. Hand-computed ARR on a fixture: yearly lines of 12,000, 24,000 and 6,000 DA plus a monthly line of 1,000 DA give ARR 54,000 DA and MRR 4,500 DA.
6. Hand-computed net revenue retention on a fixture with one expansion, one contraction and one churn.
7. A technician cannot open Insights. An account manager sees revenue but not margins.
8. Correcting a payment from two months ago leaves that month's snapshot unchanged and shows the recomputed value as a note.

## Exit checklist

- [ ] The owner reviews the health score of the ten largest clients and agrees with the bands (adjust the points if not).
- [ ] The first monthly snapshot is stored.
- [ ] One relationship report used in a real renewal meeting.

## Open questions

| # | Question | Default |
|---|---|---|
| 1 | Health score points | As in HLT-01, reviewed after the first month |
| 2 | Internal hourly cost for margins | Set by the owner; never shown to other roles |
| 3 | Do account managers see revenue insights? | Yes, without margins |
