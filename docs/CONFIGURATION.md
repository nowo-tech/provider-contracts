# Configuration

This package has **no configuration**: it contains interfaces, value objects and small default classes. There are no
environment variables, no service definitions and no files to edit.

What you can choose is in the constructors of the default classes:

| Class | Argument | Default |
| --- | --- | --- |
| `SingleTenantProvider` | the tenant | `ScopeRef('tenant', 'default')` |
| `PersonalScopeProvider` | label (translated by you), type, icon, description | type `personal` |
| `FixedActorProvider` | the actor | nobody |
| `FixedFeatureGate` | feature name => on or off | no feature known |
| `ArrayPeopleDirectory` | people; it does not look at the viewer, so list only what everybody may see | nobody known |
| `ArrayValueProvider` | `namespace.key` => value | — |

How a bundle finds your provider (an alias or a key of its own) is in the documentation of that bundle. See
[USAGE.md](USAGE.md#register-it) for the aliases.
