# Payments: Viva Smart Checkout

Phase 1 integrates **Viva (Viva Wallet) Smart Checkout**. Each installation uses the vendor's
own Viva account. Other gateways come later behind the same interface.

> **Reference implementation.** The patterns below follow the Viva integration of an earlier
> in-house booking platform (shared by the owner on 2026-12-11; only its payment part was
> reviewed, nothing else is reused). That code is proven in production, so we port its
> behaviour, not just the docs. Endpoints were cross-checked with Viva's developer docs
> (<https://developer.viva.com/smart-checkout/smart-checkout-integration/>), December 2026.
> See [ADR 0004](adr/0004-viva-integration-patterns.md).

## 1. What is charged online

| Package payment rule | Buyer chooses | Charged online now | Remaining |
|---|---|---|---|
| Full only | n/a | Total | 0 |
| Deposit allowed | Pay in full | Total | 0 |
| Deposit allowed | Pay deposit | Deposit (e.g. 150 × persons) | Balance, **settled offline with the vendor** and recorded by staff |

The platform never charges a balance online (client decision, 2026-12-11).

## 2. Configuration (Settings → Payments)

| Setting | Notes |
|---|---|
| Environment | `demo` or `live` |
| Client ID / Client secret | Smart Checkout OAuth2 credentials (for orders and transaction lookup) |
| Merchant ID / API key | Basic-auth credentials (webhook verification key, refunds later) |
| Source code | 4-digit payment source; its Success URL is `/payments/viva/success` and its Failure URL `/payments/viva/failure` |
| Time to pay | Minutes the buyer has on Viva's page (Viva `paymentTimeout`), 5–120, default 30 |
| Brand colour / logo | Optional, configured on the Viva side |
| Max installments | Optional, default 0 |

Stored in the `settings` table (`viva.*` keys); the API key and client secret are encrypted with
`App\Core\Crypto`. An empty secret field on save keeps the stored one.

## 3. Hosts and auth

| | Demo | Live |
|---|---|---|
| OAuth token (`accounts`) | `https://demo-accounts.vivapayments.com/connect/token` | `https://accounts.vivapayments.com/connect/token` |
| Checkout v2 API (`api`, Bearer) | `https://demo-api.vivapayments.com` | `https://api.vivapayments.com` |
| Checkout page + legacy API (`www`, Basic) | `https://demo.vivapayments.com` | `https://www.vivapayments.com` |

- **Bearer** (OAuth2 client credentials, `grant_type=client_credentials`, HTTP Basic with client
  id/secret): `POST /checkout/v2/orders`, `DELETE /checkout/v2/orders/{orderCode}`,
  `GET /checkout/v2/transactions/{transactionId}`.
- **Basic** (Merchant ID + API key): `GET /api/messages/config/token` (webhook key),
  `GET /api/transactions?ordercode={orderCode}` (find the paid transaction of an order).
- The token is cached in `storage/cache/viva-token-<env>-<hash>.json` (mode 0600) until 60 s
  before expiry. On a 401 the cache is dropped and the call retried once.
- `VivaClient` is a small static class over `HttpClient` (cURL), no SDK. The `viva.fake_base`
  config key (tests and local development only) points every host at one fake server, so the
  whole flow runs in tests.
- `VivaClient::missing()` lists the settings still empty; the error shown to buyers is generic,
  and only a superadmin sees which keys are missing.

## 4. Flow

```
Buyer submits form (POST /e/<slug>/book, rate-limited, terms required)
  → server re-quotes, holds quota, creates booking + pending payment (payment_expires_at = now + timeout)
      · a double click / back button reuses the same pending payment and Viva order
  → VivaClient::createOrder(amount_cents, ref, description, customer, timeout, locale)
       POST /checkout/v2/orders {
         amount, customerTrns: "IDF27-0142 · 5-Day Pass ×2",
         customer { email, fullName, phone, countryCode, requestLang: el-GR|en-US },
         paymentTimeout (seconds), sourceCode, merchantTrns: booking ref,
         allowRecurring: false, preauth: false }
       ← orderCode (16 digits, stored as STRING)
      · if Viva fails: the payment row is marked failed, the booking keeps its hold, and the buyer
        lands on the booking page with a friendly error and a "Pay" button to try again
      · once the order exists, the booking's hold is extended to the order's expiry + 5 min
  → 302 to {www}/web/checkout?ref={orderCode}&lang={el-GR|en-US}
    (Viva's www hosts are in the CSP form-action list, because the redirect follows a form POST)

Return pages (they only SHOW state; they never confirm a payment):
  GET /payments/viva/success?s={orderCode}&t=…
      → asks Viva once (GET /api/transactions?ordercode=…, server to server) and confirms if a
        finished transaction exists; then /bookings/{ref}?paying=1, which polls
        GET /bookings/{ref}/status (owner only) until the status changes (about 2 minutes)
  GET /payments/viva/failure?s={orderCode}
      → ask Viva GET /api/transactions?ordercode=…; if a finished (F) transaction exists, confirm and
        redirect to success; otherwise DELETE the Viva order (so it can no longer be paid), mark the
        payment cancelled and show the booking with "Pay" again: a new Viva order at the same
        price while the hold lasts. Once the hold is over the booking expires and the buyer books
        again (re-quoted at the current tier).

Confirmation (every path fetches the transaction from Viva; none trusts what the browser or the
webhook body says):
  1. Webhook POST /payments/viva/webhook (EventTypeId 1796, Transaction Payment Created)
       → payload is only a hint: fetch GET /checkout/v2/transactions/{TransactionId} from Viva
  2. Cron reconcile (every minute or five), for pending payments whose window ended > 2 min ago
       → GET /api/transactions?ordercode=… ; paid → confirm, none → expire and release hold
  3. The success and failure returns above (a lookup by order code)
  all → PaymentService::confirm(payment, verifiedTx)
```

`confirm()` checks `statusId === 'F'`, amount (Viva reports **euros**, convert to cents with
rounding) equals the expected amount, and order code matches; otherwise it logs
`payment_rejected` and changes nothing. Inside one `BEGIN IMMEDIATE` transaction (network calls
stay outside) it is idempotent (`already` if done), records the transaction id, sets
`deposit_paid` or `paid`, converts quota holds to usage, increments code usage. If a quota was
lost meanwhile (e.g. the last bootcamp spot went to someone else after the hold expired), it
tries to take it back; if impossible the booking becomes **`conflict`**: it keeps the money
(`paid_cents`) but takes no quota, the buyer gets `booking_conflict` ("we received your payment,
the organiser will contact you") and staff get `staff_payment_problem` to resolve by hand. If a
second Viva order of an already confirmed booking is paid (an old tab), the money is recorded and
staff are asked to refund it. When a payment succeeds, the booking's other pending Viva orders are
cancelled at Viva. Emails are sent after the commit; a mail failure never undoes a payment.

## 5. Webhooks

- Endpoint `/payments/viva/webhook`, excluded from CSRF. During an update (maintenance mode) it
  answers 503 like every page, and Viva retries later.
- **GET**: returns `{"Key": "…"}` from `GET {www}/api/messages/config/token` (Basic auth);
  503 if Viva cannot be reached. Viva calls this when the webhook is registered in its panel.
- **POST**: body read with a 64 KB cap and stored in `webhook_log` (source, event type, payload,
  processed_at, error) before anything else.
  - Only `EventTypeId = 1796` is processed; other types (failed, reversal…) are logged and
    answered 200.
  - `EventData.TransactionId` must match `^[A-Za-z0-9-]{8,64}$`, else 422.
  - Viva does not know the transaction → 422 (forged). Transaction belongs to an order that is
    not ours (shared Viva account) → 200 `ignored`.
  - Viva unreachable → **503**, so Viva retries; `processed_at` stays empty.
- The settings page shows the exact webhook URL and Success/Failure URLs to paste into the Viva
  source, plus a "Test connection" button (`checkOAuth()` + webhook key fetch).
- Settings → Payments lists the last 20 `webhook_log` rows (time, event type, result, error).

## 6. Refunds and cancellations

**Not in v1 (client decision, 2026-12-11).** Buyers cancel by contacting the organiser (phone or
email); there is no cancel or refund button for buyers. Staff can set a booking to `cancelled`
(which frees any quota), and any money is returned by the organiser outside the platform. The
policy text ("deposit refunded if cancelled by 31 March") is display-only.

Later (phase 3): refunds through Viva's cancel-transaction endpoint, recorded as `refund`
payments, and webhook 1797 (reversal) handling.

## 7. Gateway interface (for later gateways)

```php
interface PaymentGateway {
    public function createPayment(Booking $b, int $amountCents, string $currency, array $customer): PaymentIntent; // returns redirect URL + external id
    public function verifyReturn(array $query): ?VerifiedPayment;
    public function handleWebhook(Request $r): WebhookResult;
    public function fetchStatus(string $externalId): ?VerifiedPayment;
    public function refund(Payment $p, int $amountCents): RefundResult;   // phase 3
}
```

`VivaGateway` is the first implementation; `ManualGateway` (bank transfer instructions) is the
second and also covers staff-recorded payments.

## 8. Testing

- Tests run the full flow against an in-memory fake Viva (`tests/FakeViva.php`, behind
  `HttpClient::fake()` and `viva.fake_base`): order creation,
  success/failure returns, webhook 1796 (valid, duplicate, forged, foreign order, Viva down →
  503), amount mismatch, reconcile paid/expired, and the quota `conflict` path.
- Manual end-to-end on the Viva demo environment with demo cards before every release that
  touches payments.
