# Facade

How to encrypt, decrypt and hash a value by hand, outside a model.

```php
use VimaTech\SecureFields\Facades\SecureFields;

// Encrypt and decrypt by hand
$encrypted = SecureFields::encrypt('sensitive data');
$decrypted = SecureFields::decrypt($encrypted);

// Hash for searching
$hash = SecureFields::hash('john@example.com');
$matches = SecureFields::verifyHash('john@example.com', $hash); // true
```

`verifyHash()` compares in constant time. `encrypt()` and `decrypt()` need `SECURE_FIELDS_KEY`. `hash()` and `verifyHash()` need `SECURE_FIELDS_HASH_KEY`.
