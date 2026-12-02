# Phase 11: Invoicing

| | |
|---|---|
| Effort | 3 weeks |
| Depends on | 06 (contract lines and services). Gated by the accountant's answers (11.0) |
| Outcome | Khazna issues quotes, proformas, invoices and credit notes that meet Algerian requirements, numbered without gaps, impossible to alter once issued, and linked to the dues they bill. The accountant receives a monthly sales journal |
| Requirement IDs | INV-00..18 |

This phase can move right after 06 if clients start requiring invoices before the rest is done. It must not start before 11.0 is answered: the tax regime changes what an invoice contains.

---

## 11.0 Gate: questions for the accountant

- [ ] **INV-00** Get written answers to:
  1. Tax regime of the company: IFU (no VAT on invoices) or the real regime (VAT, 19% standard and 9% reduced)?
  2. Mandatory mentions on our invoices (check against executive decree 05-468 on invoice requirements and any later change), for the company and for business clients.
  3. Stamp duty (droit de timbre) on cash payments: current rates and brackets from the finance law in force, and whether it is shown on the invoice.
  4. Numbering: one series per year (`FA-2027-0001`)? Separate series for proformas, quotes and credit notes?
  5. Languages: French only, or Arabic too? Is a stamp and signature image required on the PDF?
  6. VAT rounding: per line or on the total?
  7. What the accountant wants each month: a sales journal in Excel? Which columns?

  Record the answers in this file under "Notes" before starting 11.1.

## 11.1 Company identity

- [ ] **INV-01** Settings section (owner): legal name, legal form, capital, address, NIF, NIS, RC, AI, RIB and bank, phone, email, logo, stamp image, default payment terms, invoice footer text, in French and Arabic.
- [ ] **INV-02** Issuing to a company requires the client's legal identity (name, NIF, RC at least; the exact list comes from 11.0). Missing fields block issuing, with a link to the client form.

## 11.2 Documents

- [ ] **INV-03** Tables: `billing_documents` (type `quote`, `proforma`, `invoice`, `credit_note`; number; status; client; issue date; due date; language; totals HT, VAT, stamp duty, TTC; notes; `client_snapshot` JSON with the client's legal identity frozen at issue; `pdf_path`; `pdf_sha256`; `issued_by`; `issued_at`; `credits_document_id` for a credit note), `billing_document_lines` (description, service, due, quantity, unit price HT, VAT rate, line totals), `document_sequences` (type, year, last number).
- [ ] **INV-04** Drafts are editable and have no number. **Issue** takes the next number from `document_sequences` with a row lock, in the same transaction as the status change, renders the PDF, stores it with its SHA-256, and writes `document.issued`. A failed issue leaves no number used.
- [ ] **INV-05** An issued document is never edited or deleted (the model refuses). A mistake on an invoice is corrected with a credit note that references it, then a new invoice.
- [ ] **INV-06** Quotes: `draft → sent → accepted`, `declined` or `expired` (after the validity date). An accepted quote converts to a proforma or an invoice in one click. Quotes and proformas have their own series and never take an invoice number.
- [ ] **INV-07** Totals computed on the server with `Money`, using the rounding answered in 11.0, and unit-tested with hand-computed amounts (including a VAT-exempt case if the company is under IFU).

## 11.3 Links to dues and payments

- [ ] **INV-08** Invoice lines bill dues: "Invoice these dues" on the client's Billing tab, or from a renewal. A due can be on only one live invoice.
- [ ] **INV-09** Payments stay on dues, as today. An invoice's paid status is derived from its dues (unpaid, partly paid, paid).
- [ ] **INV-10** A credit note reduces or cancels the dues it covers through `AdjustDueAmount` or `CancelDue`, with the credit note as the reason, in the same transaction.
- [ ] **INV-11** The client statement (phase 04 PDF) shows invoice numbers next to the dues they billed.

## 11.4 Renewals and sending

- [ ] **INV-12** At the −30 renewal step (07), Khazna drafts the renewal's proforma. The renewal page shows "Proforma ready" with a preview.
- [ ] **INV-13** Send: a WhatsApp link with the message template and a signed, time-limited link to the PDF (no login needed, expires after 30 days), or an email with the PDF attached. Writes `document.sent`.
- [ ] **INV-14** PDF templates in French and Arabic (right to left), rendered with the library chosen in phase 04. Amount in words in the document's language.

## 11.5 For the accountant

- [ ] **INV-15** Monthly sales journal (Excel): one row per issued invoice and credit note with number, date, client, client NIF, HT, VAT per rate, stamp duty, TTC, payment status. Columns as agreed in 11.0.
- [ ] **INV-16** VAT summary per rate per month (skipped under IFU).

## 11.6 Tests

- [ ] **INV-17** Two invoices issued at the same moment get consecutive numbers with no gap and no duplicate (a concurrency test).
- [ ] **INV-18** An issued document cannot be updated or deleted through the model or any route; its stored PDF matches its hash.

---

## Acceptance scenarios

1. Issuing an invoice for a client company without a NIF is refused with a link to the client form.
2. Two renewal dues are invoiced together: one invoice, two lines, numbered `FA-2027-0001`. Paying one due shows the invoice as partly paid.
3. An invoice with a wrong amount is corrected with a credit note and a new invoice. The original stays unchanged and readable; the due amounts follow the credit note.
4. A proforma drafted at −30 days is sent by WhatsApp; the link opens the PDF without a login and stops working after 30 days.
5. The sales journal for the month matches the issued documents to the centime.
6. An accepted quote converts to an invoice; the quote keeps its own number.

## Exit checklist

- [ ] The accountant has reviewed a sample invoice, credit note and sales journal and approved them in writing.
- [ ] The first real invoices issued and paid.

## Open questions

The questions are in 11.0. This phase does not start until they are answered.
