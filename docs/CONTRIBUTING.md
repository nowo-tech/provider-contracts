# Contributing

Thanks for helping. Many bundles and host applications depend on these interfaces, so the package stays small and changes
slowly. It has no dependencies beyond PHP.

## Table of contents

- [What belongs here](#what-belongs-here)
- [Getting started](#getting-started)
- [Quality gates](#quality-gates)
- [Backward compatibility](#backward-compatibility)
- [Commits and pull requests](#commits-and-pull-requests)
- [Cursor Agent chat](#cursor-agent-chat)

## What belongs here

A question that several bundles ask their host application, in one shape. Before you propose a contract, show at least
three bundle ports that it would replace, with their signatures. A rule of one domain (moving a card, numbering an
invoice, closing a timesheet) stays in its bundle.

If a change would add a `require` entry, it is almost certainly in the wrong repository. Adapters for a framework or a
database live in the bundles or in the host application.

## Getting started

```bash
make setup-hooks     # once: installs .githooks (commit-msg strips AI co-author trailers, REQ-GIT-001)
make up              # PHP 8.2 dev container (Docker)
make qa              # cs-check + phpstan + test
make release-check   # the full chain before a release (REQ-MAKE-002)
```

Without Docker, the same gates run with `composer install && composer qa`.

## Quality gates

- `composer cs-check` / `composer cs-fix` — PHP-CS-Fixer.
- `composer phpstan` — level 8, empty `ignoreErrors` (inline ignores only in tests that pass wrong types on purpose).
- `composer test` — PHPUnit; `composer test-coverage` must stay at 100% of lines and methods (CI enforces it).
- `composer rector-dry` — Rector, no pending changes.
- `composer igor` — Igor worker-state audit (REQ-CS-008).
- `composer validate --strict` and `composer audit`.

CI runs the tests on PHP 8.2–8.5 (and 8.6 apart) plus PHPStan and the style check; all must pass.

## Backward compatibility

From the first release. Releases 0.1.x only add; whatever this list calls a major change waits for 1.0:

- **Never add a method to a published interface.** A new ability is a new interface; the caller checks with `instanceof`.
- A new **optional** argument at the end of a value object's constructor is a minor change. Its default must mean "as
  before", and it must not be a restriction that an older provider would ignore.
- Every method of an interface takes one request object. A required one is a major change.
- Accepting less than before (ids, types, names) or changing `key()` is a major change: bundles store the keys.
- Changing what null means, or catching an exception that goes through today, is a major change.
- A method name must be unique across all the interfaces, so that one class can implement them all.

[DESIGN.md](DESIGN.md) has the reasons.

The example in `docs/USAGE.md` is the file `tests/Fixtures/HostProviders.php`. Change the file, then copy it; a test
compares them.

## Commits and pull requests

- Conventional commit subjects (`feat:`, `fix:`, `docs:`, `refactor:`, `test:`, `chore:`).
- No AI co-author trailers of any kind (REQ-GIT-001). Run `make setup-hooks` before your first commit, and
  `make check-no-cursor-coauthor` after the release commit and **before** `git push`.
- One topic per pull request, with the changelog entry in the same pull request.
- `main` is protected: pull request plus green CI, no force-push, no deletion (REQ-GIT-002).

## Cursor Agent chat

Submit with **Ctrl+Enter** (macOS: **⌘+Enter**) so Enter inserts a newline, and queue follow-up messages instead of
interrupting the running agent:

```json
{
  "cursor.composer.queueMessageDefaultBehavior": "queue"
}
```
