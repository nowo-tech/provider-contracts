# FrankenPHP worker audit

REQ-RUNTIME-002: the package must work under FrankenPHP worker mode with the kernel kept alive and **not** reset between
requests.

## State inventory

None. Every class is final and readonly, or an enum. There are no static properties, no static variables, no caches and
no memos. The default classes hold what their constructor received. `AccessGate`, `ChainAccessDecider` and `People` use
local variables only. A test checks that every property is readonly and not static.

## Boundaries

None are needed: there is nothing to clear.

## What an implementation must do

Read the session, the tenant and the permissions on every call. If you must remember something for a page, keep it in the
request, or clear it at the start and at the end of each request; `kernel.reset` alone is not enough.

## Proof

- `HostProvidersTest::testTheSameObjectServesTwoPeopleInTurn`: one host object and one `AccessGate` answer 2,000 times for
  two people in turn. Each gets only their own scopes and rights, and memory grows by less than 1 MiB.
- `PackageTest::testEveryClassIsFinalAndCannotChange`.
- `composer phpstan` runs the `nowo-tech/phpstan-frankenphp` classic and worker rulesets, and `composer igor` the Igor
  worker-state audit.
