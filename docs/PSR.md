# PSR evaluation (REQ-CS-007)

| PSR | Status | Notes |
| --- | --- | --- |
| PSR-1 / PSR-12 (coding style) | Adopted | PHP-CS-Fixer `@PER-CS` + `@Symfony` (`.php-cs-fixer.dist.php`), CI gate. |
| PSR-4 (autoloading) | Adopted | `Nowo\ProviderContracts\` → `src/`. |
| PSR-3 (logger) | N/A | Nothing is logged; bundles and host applications choose their logging. |
| PSR-6 / PSR-16 (cache) | N/A | Nothing is cached, on purpose: a permission or a tenant must be read each time. |
| PSR-11 (container) | N/A | No services; host applications bind the interfaces in their own container. |
| PSR-14 (events) | N/A | No events. |
| PSR-20 (clock) | N/A | No time-dependent code. |
| PSR-7/15/17/18 (HTTP) | N/A | No HTTP. |

Adding a PSR dependency would break the "nothing but PHP" promise of this package and needs a major release.
