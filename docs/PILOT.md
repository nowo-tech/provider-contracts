# Pilot: TaskBoardBundle, port by port

What a pilot in TaskBoardBundle would do with each port the bundle has today. **Nothing in TaskBoardBundle has been
changed.** It was read at commit `04505ea` (version 3.34.1).

## Table of contents

- [Result in short](#result-in-short)
- [How the bundle would use the contracts](#how-the-bundle-would-use-the-contracts)
- [Ports that map to a contract](#ports-that-map-to-a-contract)
- [The adapters](#the-adapters)
- [Ports that stay in the bundle](#ports-that-stay-in-the-bundle)
- [Interfaces a host application does not implement](#interfaces-a-host-application-does-not-implement)
- [What the pilot must prove](#what-the-pilot-must-prove)

## Result in short

- **17 ports** map to a contract, 12 of them completely and 5 in part. The others stay.
- The scope step of the *New board* dialog is where most host code disappears: the host class no longer builds forms.
- **Stored keys are the real work.** A host application that already has boards may use tenant keys of its own. The pilot
  needs a small map between those keys and `ScopeRef`.
- Most ports stay because they are about tasks: moving a card, who may answer a question, time periods, imports.

## How the bundle would use the contracts

1. The bundle requires `nowo-tech/provider-contracts` in a **minor** release.
2. New optional keys name the shared services, for example `providers.scope`, `providers.access`, `providers.people`. All
   are null by default, and then nothing changes.
3. For each key that is set, the bundle registers an adapter that implements the bundle's **present** port and asks the
   contract.
4. A port the host application has configured itself always wins over the adapter.
5. The bundle keeps every check it makes today. A contract can only narrow what a person sees.

Action, feature, purpose and setting names below are proposals. They become public API of the bundle when released.

## Ports that map to a contract

"Complete" means the host application needs no TaskBoard class for it. "Part" means something remains, in the last column.

| TaskBoard port | Contract | | What the adapter does, or what remains |
| --- | --- | --- | --- |
| `BoardScopeProviderInterface` | `ScopeProviderInterface`, purpose `task_board.create_board` | complete | [Scope step](#scope-step) |
| `BoardTenantLabelProviderInterface` | `ScopeDirectoryInterface` | complete | keys to `ScopeRef`, one call per list, `Scope` to `TaskBoardTenant` |
| `TaskBoardTenantResolverInterface` | `ScopeDirectoryInterface` and `AccessDeciderInterface` | part | [Tenant of a URL](#tenant-of-a-url): the slug stays in the bundle |
| `MultiBoardScopeProviderInterface` | `ScopeProviderInterface`, purpose `task_board.all_tasks` | part | asks which scopes this person may see together; the bundle finds the boards of those tenants with one query of its own and checks each board, as today. The port can also return single boards with their order, label and slug: a host application that uses these keeps it |
| `TaskBoardAccessCheckerInterface`, `TenantAwareTaskBoardAccessCheckerInterface` | `AccessDeciderInterface` | complete | `canAccess` → `task_board.access`; `canListBoards` → `task_board.board.list`; `canCreateBoard` → `task_board.board.create`, with the tenant as scope |
| `TaskBoardRestructurePolicyInterface` | `AccessDeciderInterface` | complete | `mayManageFolders` → `task_board.folder.manage`; `mayRestructureBoard` → `task_board.board.restructure`, subject `board` |
| `TaskBoardTrashPurgePermissionInterface` | `AccessDeciderInterface` | complete | `task_board.trash.purge`, with the scope and board of the trash entry |
| `TaskTemplatePermissionInterface` | `AccessDeciderInterface` | complete | `canManage` → `task_board.template.manage`; `canUse` → `task_board.template.use`, subject `task_template`, related `board` |
| `TaskTabVisibilityInterface` | `AccessDeciderInterface` | complete | `task_board.tab.view`, subject `task`, related `tab` |
| `TaskObjectLinkVisibilityInterface` | `AccessDeciderInterface`, in batch | part | `task_board.link.view`, subject = type and id of the linked object. A link type with a hyphen or a dot is not a valid subject type and is refused |
| `TaskApiPlanGateInterface` | `FeatureGateInterface`, feature `task_board` | part | with a tenant: complete. Without one the port asks "on any account of this person". A feature request without a scope means the whole installation, so the adapter must not send that: it asks once for each tenant of the person, or the host application keeps the port for this case |
| `TaskMemberAvatarResolverInterface` | `PeopleDirectoryInterface`, field `Avatar` | complete | user objects to `ActorRef` through `ActorMapperInterface`; the port has no viewer, so the adapter takes the signed-in person from `ActorProviderInterface`; `urlFor()` is a list of one; `AvatarUrlPolicy` still checks the URL |
| `MemberCardDirectoryInterface` | `PeopleDirectoryInterface`, fields `Name`, `Avatar` | complete | `TaskBoardUserRef` to `ActorRef`, `Person` to `MemberCard`. The viewer comes from `ActorProviderInterface`, as for avatars; a visitor who is not signed in sees no card. Never asks for the e-mail address, as the port demands |
| `TaskBoardTeamMembershipResolverInterface` | `PeopleDirectoryInterface`, field `Teams` | complete | a list of one, as an internal request, because the ids are used for a decision and not shown; `idIfType('team')`. These ids open boards: null means no team, and an exception goes through |
| `TaskBoardTrashRetentionInterface` | `ValueProviderInterface`, `task_board` / `trash.retention_days` | complete | the tenant as scope; not known → `trash.retention_days` of the configuration; 1 to 3650 is checked by the bundle, as today |
| `WeekStartResolverInterface` | `ValueProviderInterface`, `task_board` / `gantt.week_start` | part | works per installation or tenant. A preference per person needs the person in the request, so a host application that has one keeps the port |

The rows count one port each, except the access checkers, which are two.

`ActorProviderInterface` maps to no port: TaskBoard passes the signed-in user to every port as an object and never asks for
it. The pilot uses `ActorMapperInterface` for that. The adapters for avatars and member cards do need `ActorProviderInterface`, to
name the viewer.

`TenantProviderInterface` maps to no port either: TaskBoard gets its tenant from the URL.

## The adapters

### User to actor

Every port takes the host's user object (`object $user`). One adapter turns it into an `ActorRef`:

- the host's `ActorMapperInterface` when it is configured. It answers for disabled accounts too, so the author of an old
  task keeps a name and a picture. Null means the object is not a person: no avatar, no name, and access refused;
- without it, the user's `getId()`, which the bundle already reads for its own rows. It is not a fallback for null.

When both exist and differ, the bundle must refuse: board members are stored by `getId()`, and access would be asked for
somebody else.

### Tenant key

`tenant_key` has at most 191 characters and holds what the host application chose. The adapter needs both directions:

```php
// In TaskBoardBundle, a sketch.
interface BoardTenantKeyMapInterface
{
    public function keyOf(ScopeRef $scope): ?string;   // null: this scope has no boards

    public function scopeOf(string $tenantKey): ?ScopeRef;
}
```

- **Default, for new installations:** `keyOf()` is `ScopeRef::key()`, refused above 191 characters; `scopeOf()` is
  `ScopeRef::tryFromKey()`.
- **Host applications with boards** implement it when their rows have keys of another form.

It stays in the bundle: it is about this bundle's rows. The pilot measures how much code it takes.

### Scope step

`BoardScopeProviderInterface::scopes()` returns one entry per level, each with form fields.
`ScopeProviderInterface::availableScopes()` returns a flat list. The adapter builds the first from the second:

| `BoardScope` | From |
| --- | --- |
| `id` | the scope type (always valid: the grammar of a type is narrower) |
| `label` | `Scope::$group`, or `$label` when there is no group |
| `icon`, `description` | of the first scope of that type |
| `fields` | none for a level without a group; else one choice field `id` with label => scope id. The adapter makes equal labels different |
| `preselected` | the scope equals `$context->current`, or `personal` when there is no current scope |

`resolve($user, $scopeId, $values)` becomes `ScopeGate::chosenScope()` with a `ScopeChoiceRequest` for `ScopeRef($scopeId, $values['id'])`; for a level without a
field the id is the one of the only scope of that type. A malformed pair or a nested value is a refusal, not an error 500: use
`ScopeRef::tryFromKey()` and `ProviderContext::tryFrom()`. The label and
icon of the `TaskBoardTenant` returned come from `ScopeDirectoryInterface`, or from the list.

Two rules of the present port do not come for free:

- On the page of a tenant where the person may not create boards, `scopes()` must return an empty list. The adapter does
  this itself: with a `$current` that is not among the scopes, it returns `[]`.
- `[]` is not a refusal there: the bundle then asks `canCreateBoard()`. This stays as it is.

What host code this removes: the form fields, the labels made unique, the preselection and the rule above. What stays: which
organizations and projects this person may create in.

A host application whose dialog has more than one field per level (an organization and then a customer) keeps its own port.

### Tenant of a URL

`resolve($slug, $user)` does two things: slug to tenant, and "may this person open it". With the default key map the slug is
the key; the adapter asks for access (`task_board.board.list`) and for the label.

The route requirement of `{tenantSlug}` is `[A-Za-z0-9_-]+` by default, and a key such as `organization:42` has a `:`. The
pilot sets `slug_requirement` so that it accepts keys.

### Access

One adapter implements the five access ports with one `AccessGate`. It gives the tenant **stored** with the board, and the
board or template as `SubjectRef`. Three details:

- `task_board.template.use` and `task_board.tab.view` have a related subject. A host decider must declare `board` and
  `tab` in `knownRelatedNames()`, or the answer is no.
- `canCreateBoard()` without a tenant sends no scope. A decider must not read that as "in every scope".
- The bundle's configuration `security.access_roles` stays the default when no shared decider is set.

## Ports that stay in the bundle

| Ports | Why |
| --- | --- |
| `TaskBoardUserDirectoryInterface` | returns the host's user object, which the bundle needs for Symfony security |
| `TaskMentionCandidatesProviderInterface`, `TaskAssigneePolicyInterface`, `TaskQuestionRecipientResolverInterface` | which people fit a task; the list depends on the board, and search is not in the contracts |
| `MemberBadgeProviderInterface` | badges are a presentation of this bundle |
| `ColumnTransitionPolicyInterface`, `ColumnTransitionRequirementsInterface`, `TaskTransitionRequirementsInterface` | rules of a board, with a reason and missing fields in the answer |
| `TaskBoardDefaultViewPolicyInterface`, `TaskBoardColumnWidthPreferenceInterface` | preferences of a person on one board; a value request has no person and no board |
| `TaskSectionProviderInterface`, `CalendarEventSourceInterface`, `CalendarEventReschedulerInterface`, `CalendarDayAnnotationProviderInterface`, `TaskObjectLinkResolverInterface`, `TaskImportLinkFinderInterface`, `ImportHelpLinkUrlResolverInterface` | content for a page, with types of the bundle |
| `TaskChangeCauseTextInterface`, `TaskCommentCauseTextInterface`, `TaskTextRendererInterface`, `TaskTextSearchInterface`, `WriteProvenanceProviderInterface` | text, search and history of tasks |
| `FirstBoardProvisioningInterface`, `TaskTimerStarterInterface`, `TaskBoardChangePublisherInterface`, `TaskQuestionDecisionPublisherInterface`, `TaskQuestionExternalAnswerInterface` | they do something; the contracts only answer |
| `TaskTimeHostStoreInterface`, `TaskTimePeriodLockInterface`, `TaskTimeBillableDefaultProviderInterface`, `TimeTrackEntryStateReaderInterface` | time entries and their periods |
| `TaskApiRequestAuthenticatorInterface`, `TaskApiUsersInterface`, `TaskApiMembersInterface`, `TaskApiWorkspaceInterface`, `TaskApiRateLimiterInterface`, `TaskApiKindRateLimiterInterface`, `TaskApiIdempotencyStoreInterface`, `TaskApiAttachmentStoreInterface`, `TaskApiTimeStoreInterface`, `TaskApiTimeEntryBillableInterface`, `TaskApiTimeEntryVoidInterface` | the shape of a public API, with its own ids and errors |
| `TaskApiCommentEditPolicyInterface` | a yes or no, but it needs the comment's author and the API principal, which an access request does not carry |
| `TaskClientPrincipalResolverInterface`, `TaskClientContextPolicyInterface`, `TaskClientTokenRevokerInterface`, `TaskClientRealtimeInterface`, `TaskClientReferenceResolverInterface`, `TaskClientSourceLinkInterface`, `TaskClientFileResolverInterface`, `TaskClientFileUrlResolverInterface`, `TaskBoardWebUrlResolverInterface` | the client API; its principal and the web address were left out of 0.1.0 ([DESIGN.md](DESIGN.md#what-was-left-out)) |
| `ProviderCredentialSourceInterface`, `TenantCredentialSourceInterface`, `TenantCredentialReturnAwareSourceInterface`, `OAuthConnectionStartInterface` | credentials with a connection, a form and an expiry; not a configuration value |
| `SyncActorProviderInterface`, `SyncPersonDirectoryInterface`, `AttributionOnlyPolicyInterface`, `PeopleInvitationInterface`, `TaskImportUserResolverInterface`, `BoardScopedTaskImportUserResolverInterface` | who a remote person is; matching by e-mail has its own rules |
| `SyncQuotaPolicyInterface`, `ImportedTimeEntryReceiverInterface`, `OwnerlessTimeEntryReceiverInterface`, `SyncedFileStorageInterface`, `SyncedImageRewriterInterface`, `SyncRunnerInterface`, `SyncRawArchiveInterface`, `ResponseCaptureInterface`, `UrlGuardInterface`, `SleeperInterface` | import and synchronisation |

## Interfaces a host application does not implement

They are services of the bundle that others call, storage, or parts of an importer, so there is nothing to map:

- everything in `Port/Internal`, `Repository`, `Service` (except the four time ports above), `Sync/Provider` and
  `Sync/Plan`;
- `BoardTemplatesConfigurationInterface`, `TaskBoardRestructureInterface`, `TaskBoardRestructureViaInterface`,
  `TaskImporterInterface`, `TaskBoardTargetIdsInterface`, `TaskMoverInterface`, `MultiBoardTaskListInterface`,
  `MultiBoardTaskHierarchyInterface`, `MultiBoardLabelFacetInterface`, `TaskBoardPersonalDataExporterInterface`,
  `TaskQuestionCountsInterface`, `TaskBoardTrashInterface`, `TaskReparenterInterface`, `TaskTreeStoreInterface`.

## What the pilot must prove

1. **Host code.** Count the lines of the host classes behind the ports in the table, before and after, with the key map
   included. If they do not go down clearly, stop before more bundles.
2. **Nothing changes without the new keys**, and a port the host application configured still wins.
3. **The same answers.** Run the bundle's access tests with the adapter and with the present checker.
4. **No more queries** on the board index and the board page than today.
5. **A malformed choice** (`organization:`, another person's `personal`, an array in place of a value) is a refusal.
6. **Open questions to answer:** how much code the key map takes, and whether a value request needs the person (week start,
   default view).

Suggested order: scopes and labels first, then access, then people, then values.
