# Installation

```bash
composer require nowo-tech/provider-contracts
```

Requirements: PHP 8.2 – 8.6. No other dependency: no Symfony, no Doctrine, no PSR package.

A bundle that uses the contracts requires this package, so a host application installs it by itself only when its own
code implements an interface and no bundle brings it yet.

There is nothing to enable. Next step: [write your host class](USAGE.md#one-host-class-for-every-bundle).
