# ADR 0005: Balances after a deposit are settled offline

- Status: accepted (owner decision)
- Date: 2026-12-11

## Context
Packages may allow a deposit. The first client collects the rest directly.

## Decision
Online payment covers only the full amount or the deposit. The balance is always paid offline to
the vendor and recorded by staff ("Mark balance paid"). The price tier is fixed by the booking
date; a booking only counts once its online payment is verified.

## Consequences
No second online checkout, no stored cards. The admin needs fast manual-payment recording, an
"outstanding balance" filter and optional reminder emails with offline payment instructions.
