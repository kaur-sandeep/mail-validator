# MailGauge API

Base URL: `/api/v1`. Send the generated key as `Authorization: Bearer mg_live_...`. POST endpoints require a UUID `Idempotency-Key` header. Requests are limited to 60 per minute per API key.

## Verify one address

```http
POST /api/v1/verifications
Authorization: Bearer mg_live_YOUR_KEY
Idempotency-Key: 2ea36ee3-9b2b-4b44-8f04-638b6939b59e
Content-Type: application/json

{"email":"person@example.com"}
```

The response contains saved signal fields, per-layer evidence (source, status, timestamp, response, error, and conclusiveness), a final quality status, separate `mailbox_confidence` (`confirmed`, `rejected`, or `unconfirmed`), remarks, remaining credits, and `unlimited_verifications`. Admin accounts have unlimited verifications and do not consume credits; regular accounts use one credit per unique address. `Clean` means no known negative signals were found after syntax, domain, and usable MX checks; it does not mean mailbox existence was confirmed. SMTP acceptance is inconclusive. SMTP is queued for single-address requests when enabled. Repeating the same request with the same key returns the saved result without another deduction. A new logical check must use a new UUID.

## Queue a bulk list

```http
POST /api/v1/verifications/bulk
Authorization: Bearer mg_live_YOUR_KEY
Idempotency-Key: 601f30b1-4e77-45a4-9526-b4690e19f1ac
Content-Type: application/json

{"emails":["one@example.com","two@example.com"]}
```

Send 1 to 500 email strings. The response is `202 Accepted` with a `list_id`. Poll `GET /api/v1/lists/{list_id}` for persisted queue progress and `GET /api/v1/lists/{list_id}/results?per_page=50` for paginated rows, including mailbox confidence. Bulk duplicates are retained as rows and do not incur an additional credit.

## Signals and billing

Each unique submitted address costs one credit for regular accounts, including invalid syntax. Duplicate bulk rows are not charged again. Admin accounts can verify without consuming credits. Insufficient credits return `402`; malformed input returns `422`; missing/revoked keys return `401`. Checks use local syntax, DNS, MX/fallback, CC0 disposable-domain data, role prefixes, and owner/global suppression data. Optional self-hosted SMTP probes are rate-limited, queued for single checks, and never send DATA. SMTP acceptance and inconclusive catch-all checks do not confirm mailbox existence. Missing syntax, domain, or usable MX evidence remains `Unknown`; reliable known negative signals determine `Dirty` or `Risky`.
