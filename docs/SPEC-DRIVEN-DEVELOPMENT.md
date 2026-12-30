# Spec-driven development

## Table of contents

- [Layers](#layers)
- [User stories](#user-stories)
- [Validation](#validation)

## Layers

1. **Product behaviour** — what `nowo-tech/provider-contracts` guarantees: the README table, [USAGE.md](USAGE.md) and
   [DESIGN.md](DESIGN.md). PHPUnit and PHPStan enforce it in CI.
2. **Spec Kit baseline** — [`specs/001-baseline/spec.md`](../specs/001-baseline/spec.md) and the 100% code inventory
   [`specs/001-baseline/code-inventory.md`](../specs/001-baseline/code-inventory.md); the operator manual is
   [SPEC-KIT.md](SPEC-KIT.md).
3. **Repository REQs** — the nowo-tech bundle standards (`BUNDLES_FULL_SPECS_DETAILS.md`: Makefile, CI, docs,
   security) mapped to Makefile targets: `release-check` (REQ-MAKE-002), `check-no-cursor-coauthor` (REQ-GIT-001),
   `igor` (REQ-CS-008), `test-coverage` / `test-coverage-100` (REQ-TEST-003/006/008).

## User stories

- **US-01** — A host application answers the questions of every bundle in one class.
- **US-02** — A bundle checks access for one thing or for a page, and a missing answer is a refusal.
- **US-03** — A person chooses where something belongs, and the server checks the choice again.
- **US-04** — A bundle reads a setting without knowing where it is kept, and the value is not shown by accident.
- **US-05** — A bundle shows people by name with one question per page, and reads no field it did not name.

## Validation

```bash
make release-check
git ls-files src | wc -l   # must equal the inventory count
```
