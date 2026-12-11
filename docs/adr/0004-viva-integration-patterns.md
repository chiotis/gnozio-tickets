# ADR 0004: Port the proven Viva integration patterns

- Status: accepted
- Date: 2026-12-11

## Context
An earlier in-house booking platform has a production Viva Smart Checkout integration. The owner
shared it only as a reference for payments.

## Decision
Reimplement (not copy wholesale) its behaviour: cURL `VivaClient` with cached OAuth token and
one retry on 401; Bearer for checkout v2, Basic for webhook key and transactions-by-order;
return pages that never confirm; confirmation only by webhook (payload re-fetched from Viva) or
cron reconcile; idempotent confirm inside one DB transaction with network calls outside;
`conflict` status when capacity was lost; webhook 200/422/503 semantics with a `webhook_log`;
fake-server base URL for tests. Differences: amounts may be a deposit rather than the full total,
and capacity is quota-based rather than seat-based.

## Consequences
Fewer surprises in production. The fake Viva server must be built early (M3) to test it.
