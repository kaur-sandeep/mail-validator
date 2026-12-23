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

The response contains saved signal fields, a final status, remarks, and remaining credits. Repeating the same request with the same key returns the saved result without another deduction. A new logical check must use a new UUID.

## Queue a bulk list

```http
POST /api/v1/verifications/bulk
Authorization: Bearer mg_live_YOUR_KEY
Idempotency-Key: 601f30b1-4e77-45a4-9526-b4690e19f1ac
Content-Type: application/json

{"emails":["one@example.com","two@example.com"]}
```

Send 1 to 500 email strings. The response is `202 Accepted` with a `list_id`. Poll `GET /api/v1/lists/{list_id}` for persisted queue progress and `GET /api/v1/lists/{list_id}/results?per_page=50` for paginated rows. Bulk duplicates are retained as rows and do not incur an additional credit.

## Signals and billing

Each unique submitted address costs one credit, including invalid syntax. Duplicate bulk rows are not charged again. Insufficient credits return `402`; malformed input returns `422`; missing/revoked keys return `401`. The current engine checks syntax, domain DNS, MX/fallback routing, a configurable disposable-domain list, and common role prefixes. SMTP, mailbox existence, catch-all, and spam-trap intelligence are not confirmed, so positive DNS alone never means `Clean`.
