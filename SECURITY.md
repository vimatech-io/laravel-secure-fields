# Security Policy

## Supported Versions

| Version | Supported          |
|---------|--------------------|
| 2.x     | Yes                |

## Reporting a Vulnerability

Found a vulnerability in Laravel Secure Fields? Email **hello@adelzemzemi.com**.

**Do not report it in a public GitHub issue.** Every report is read.

## What to include

- What the vulnerability is
- Steps to reproduce it
- Its impact
- A suggested fix, if you have one

## Response timeline

This package is maintained on a best-effort basis. These timings are targets, not guarantees.

- **Acknowledgement:** within 5 business days.
- **First assessment:** within 10 business days of acknowledgement.
- **Fix:** scheduled by severity. We keep you updated.

No acknowledgement after 10 business days? Send a follow-up to the same address.

## Disclosure policy

We follow coordinated disclosure. Give us reasonable time to release a fix before you go public, and we will agree the timing with you.

## Known limits

A value is only encrypted if it goes through the `SecureField` or `SecureJson` cast. A set mutator on an encrypted field replaces the cast, so the package refuses that combination when you assign the field. A mutator on another attribute that writes the encrypted column directly, or a raw query, bypasses the cast. The package cannot detect either.

## Stored payload format

For forensics and manual recovery. `SecureField`, `SecureJson` and the `SecureFields` facade all store a value as:

```
base64( {"iv":base64(iv),"ciphertext":base64(ciphertext),"tag":base64(tag)} )
```

The outer layer is base64 over the JSON document. Inside it, each of the three components is base64-encoded on its own. The cipher is AES-256-GCM with a fresh random 12-byte IV per encryption and a 16-byte authentication tag. The same plaintext never produces the same payload twice, and any change to the IV, ciphertext or tag makes decryption fail instead of returning altered plaintext. No associated data is authenticated, so a payload is not bound to its row or column: one copied elsewhere under the same key decrypts without error.

The 32-byte AES key is `base64_decode(SECURE_FIELDS_KEY)`. If that variable is unset and `derive_keys_from_app_key` is on, the key is `hash_hkdf('sha256', <decoded APP_KEY>, 32, 'secure-fields-encryption')` instead.

Blind index columns (`<field>_hash`) hold `hash_hmac('sha256', mb_strtolower(trim($value), 'UTF-8'), $hashKey)` as lowercase hex. The HMAC key is `SECURE_FIELDS_HASH_KEY` as is, or `hash_hkdf('sha256', <decoded APP_KEY>, 32, 'secure-fields-hashing')` if it is unset and `derive_keys_from_app_key` is on. With no key and no derivation, the package refuses to encrypt or hash.
