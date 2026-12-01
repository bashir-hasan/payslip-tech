# Offline verification spec (payslip.tech/bundle/1)

A genuine payslip or document can be proven valid without calling the verify API, using a signed bundle and a public key.

## Get the bundle
`GET /v/{CODE}/bundle.json` returns, only for a genuine, unrevoked payslip or document:

```json
{
  "payload": { "spec": "payslip.tech/bundle/1", "type": "payslip", "code": "PS-ABCD-1234", "employer": "…", "employee": {"name": "…", "employee_id": "…"}, "period": "2026-10", "issued_at": "2026-10-31T10:00:00+00:00", "fingerprint": "32 hex chars", "issuer": "https://payslip.tech/", "currency": "USD", "gross": "5000.00", "total_deductions": "500.00", "net": "4500.00" },
  "alg": "Ed25519",
  "kid": "8 hex chars",
  "signature": "base64url"
}
```
Amount fields appear only when the employee allows amounts to be shown. Money is always a decimal string with two digits.

## Get the public key
`GET /.well-known/payslip-keys.json` lists the public keys: `{"keys":[{"kid":"…","alg":"Ed25519","public_key":"base64url"}]}`. Pick the key whose `kid` equals the bundle's.

## Verify
1. Canonicalise `payload` (below) to a UTF-8 string.
2. Decode `signature` and `public_key` from base64url (no padding).
3. Check the Ed25519 detached signature of the canonical string.

## Canonical JSON
- Object keys sorted by byte order, recursively. Arrays keep their order.
- No whitespace between tokens.
- Slashes are not escaped. Non-ASCII characters are written as UTF-8, not `\uXXXX`. U+2028 and U+2029 are written as-is.
- Numbers are avoided in the payload; money is a string.

## What a valid signature means
The bundle was produced by this issuer for that code at the time it was signed. It does **not** prove the payslip has not been revoked since. Revocation can only be checked online at `/v/{CODE}` or through a watch (`POST /api/v1/watch`, which sends a signed webhook on revocation).

## Reference implementations
- PHP: `tools/verify-bundle.php`
- Browser (WebCrypto Ed25519): `assets/js/offline.js`, used by `/verify-offline`
