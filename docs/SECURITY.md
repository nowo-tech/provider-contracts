# Security

Security posture of `nowo-tech/provider-contracts`.

## Table of contents

- [Scope](#scope)
- [Reporting a vulnerability](#reporting-a-vulnerability)
- [What the package guarantees](#what-the-package-guarantees)
- [What an implementation must do](#what-an-implementation-must-do)
- [What it cannot protect](#what-it-cannot-protect)
- [Dependencies and update policy](#dependencies-and-update-policy)
- [Release security checklist (12.4.1)](#release-security-checklist-1241)

## Scope

Interfaces, value objects and small default classes. No I/O, no database, no files, no network, no configuration. But the
contracts carry **access decisions and secrets**, so mistakes here would reach every bundle that uses them.

## Reporting a vulnerability

Report privately to <hectorfranco@nowo.tech>. Do not open a public issue for an unfixed vulnerability.

## What the package guarantees

- **Access is denied when nobody answers.** `AccessGate` grants only on `true`. For a page it also ignores subjects it did
  not ask about and answers that are not booleans.
- **An exception is never a yes.** Nothing here catches exceptions. A chain stops at the first failure instead of asking
  the next provider, which might allow what the failed one would have refused.
- **References cannot collide.** A type has no `:`, so `type:id` is unique. Ids that look alike (control or invisible
  characters, spaces at the ends) are refused, and comparison is byte for byte.
- **Long input is refused before any pattern runs.**
- **A value is not shown** by `var_dump()`, `var_export()`, `print_r()`, `json_encode()`, an array cast or a stack trace,
  and it cannot be serialised.
- **Error messages never repeat a value.**
- **There is no "allow all" class.**

## What an implementation must do

- In `resolveScope()`, check the requested scope and every parameter again: both come from the browser.
- Give the same answer for "does not exist" and "not allowed", so nobody can probe ids.
- Return null from `actorOf()` and `actingActor()` for a disabled account.
- Keep nothing between calls. In worker mode the next call is another person.
- Never put a value in the message of an exception.
- Compare ids exactly in the database too (binary collation, or `===` on the row).

A bundle must also: pass the scope that is stored with a subject and not the one in the URL; keep its own access checks;
escape names and labels; check an avatar URL; validate each configuration value.

## What it cannot protect

- `ProvidedValue::value()` returns the plain value. After that call it is an ordinary variable.
- `Person::$email` and names are personal data and appear in a dump of the object.
- PHP itself turns the number 0 into the string `'0'` in files without `strict_types`. Pass ids as strings.

## Dependencies and update policy

`require` is `php: >=8.2 <8.7` and nothing else, so there is no third-party supply chain to track. Development tooling is
`require-dev` and never ships.

## Release security checklist (12.4.1)

| Item | Status (0.1.0) |
| --- | --- |
| `docs/SECURITY.md` and `.github/SECURITY.md` present | ✅ |
| `.env` files ignored; no secrets in the repository | ✅ |
| Safe defaults | ✅ (deny when nobody answers; no "allow all") |
| Input validation | ✅ (ids, types, names, parameters) |
| `composer audit` clean | ✅ (checked in CI) |
| No secrets / personal data in logs | ✅ (no logging; values hidden) |
| Cryptography, permissions, limits | Permissions: see above. No cryptography |
| REQ-SEC-004 AI audit recorded | ⏳ to do before the tag |
