# Masking and serialization

How to keep encrypted fields out of API responses and show a masked value when you need one.

Encrypted fields are hidden from `toArray()` and `toJson()` by default. They do not leak into API responses or logs.

```php
$user->toArray();        // email, phone and ssn are left out
$user->toSecureArray();  // same, and always leaves out every encrypted field
$user->toMaskedArray();  // encrypted strings masked, encrypted JSON left out
```

## Mask one field

```php
$user->masked('phone');       // "*******7890"
$user->masked('ssn');         // "*******6789"
$user->masked('phone', 2);    // "*********90"
$user->masked('phone', 0);    // "***********" (fully masked)
$user->masked('phone', -2);   // throws SecureFieldsException
```

Both arguments default to `masking.visible_end` and `masking.character` from the config. Pass an argument to override them for one call:

```php
$user->masked('phone', visibleEnd: 4, maskChar: '#'); // "#######7890"
```

## Mask a whole model

`toMaskedArray()` returns all model fields, with encrypted strings replaced by their masked value:

```php
$user->toMaskedArray(); // ['id' => 1, 'phone' => '*******7890', ...]
```

A `SecureJson` field has no string to mask, so `toMaskedArray()` leaves it out, as `toArray()` does.
