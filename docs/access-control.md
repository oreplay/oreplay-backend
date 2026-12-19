# Access control

Every action of every controller declares who may call it, with one PHP attribute on the handler. An action
without one is refused. This page explains the model behind those attributes and what to do when adding or
changing an endpoint.

## The model

Access is checked with [php-casbin](https://github.com/php-casbin/php-casbin) as RBAC with domains
(`app_rest/config/rbac/model.conf`). A request asks whether a **subject** (`user:{id}`) may perform an
**action** on an **object** (`events`, `rankings`, ...) in a **domain** (`event:{id}`, `ranking:{id}`, ...).
There are three actions, each including the ones below it: `f` (full) includes `e` (edit), which includes `r`
(read) (`Action::includes`).

- A **role** is granted object/action pairs by the rows of a `policy.csv`, e.g. `p, event_manager, events, f`.
  A policy row has no domain: the role grants the same everywhere it is held.
- **Who holds which role where** is the `assignments` table (`user_id`, `role`, `domain_type`, `domain_id`,
  `subtree`), read by `AssignmentRoleManager`, which only loads the user's rows on the requested domain and its
  ancestors. Write them with `AssignmentsTable::assign()` and `AssignmentsTable::revoke()`; casbin's own
  `addLink` is refused.
- Domains come in three kinds (`Domain`):
  - a **resource domain**, e.g. `event:{id}` or `ranking:{id}`, for one resource;
  - a **collection domain**, e.g. `event`, `ranking`, `organizer` or `runner` (stored with an empty
    `domain_id`), for listing and creating resources of that type. A role on a collection covers **no single
    resource**: `ranking_manager` on `ranking` lets the user create rankings, not edit someone else's;
  - the **global domain** `*`, which only `superadmin` may be held on (`AssignmentsTable::assign()` refuses any
    other role there).
- A role held on an ancestor domain covers its descendants only when the assignment has `subtree` set. Today
  the only ancestor of a resource or a collection is `*`, so in practice `subtree` matters for `superadmin` on
  `*`, which is assigned with `subtree = true`.

## Roles

| Role                  | Policy file (under `app_rest/`)           | Grants       | Usually held on                                                             |
|-----------------------|-------------------------------------------|--------------|-----------------------------------------------------------------------------|
| `superadmin`          | `config/rbac/policy.csv`                  | `*:f`        | `*` with `subtree`                                                          |
| `event_manager`       | `plugins/Results/config/rbac/policy.csv`  | `events:f`   | `event:{id}`, given to an event's creator; `event`, given to every new user |
| `ranking_manager`     | `plugins/Rankings/config/rbac/policy.csv` | `rankings:f` | `ranking:{id}`, given to a ranking's creator; `ranking` to create rankings  |
| `ranking_coordinator` | `plugins/Rankings/config/rbac/policy.csv` | `rankings:e` | `ranking:{id}`; `ranking` to see the management list                        |

The role names are constants: `CoreRole::SUPERADMIN`, `ResultsRole::EVENT_MANAGER`,
`RankingsRole::RANKING_MANAGER` and `RankingsRole::RANKING_COORDINATOR`.

The `organizers` and `runners` objects are registered but granted by no plugin policy, so only `superadmin`
reaches them through `*`.

A plugin may give every new user a role with `RbacRegistry::addRoleOfNewUsers()`, which `UsersTable` assigns
when it saves a new user. `Results` gives `event_manager` on `event`, so every new user may create events; a
user without it may not. `GiveEveryAccountButSuperadminsTheEventCollection` gives the same role to every
account that existed when the rule came in, except superadmins, who already hold `*:f`. Creating rankings needs
`ranking_manager` on `ranking`, which a superadmin assigns as a row in `assignments`, since no endpoint assigns
roles yet.

## How a request is checked

1. `ApiController::main()` asks `AccessGuard::handlerFor()` which handler the HTTP method and the presence of
   an id will dispatch to:

   | HTTP method   | Without id | With id   | Action checked |
   |---------------|------------|-----------|----------------|
   | GET, HEAD     | `getList`  | `getData` | `r`            |
   | POST          | `addNew`   |           | `f`            |
   | PATCH         |            | `edit`    | `e`            |
   | PUT           |            | `put`     | `e`            |
   | DELETE        |            | `delete`  | `f`            |

   The action column is `Action::forHttpMethod()`, the default action of `Granted` and `GrantedOnCollection`.
   Note that creating (POST) needs `f`, not `e`. A request with a second route parameter, or a method with no
   handler (OPTIONS), runs no handler in the library, so the guard does not check it.
   `AccessGuardMatchesDispatchTest` keeps the guard's map in step with the library's real dispatch.
2. `AccessGuard::enforce()` reads the one `AccessRule` attribute on that handler and enforces it before the
   handler runs. A refusal is usually a 401 (not signed in) or a 403 (signed in, not allowed); `EventSecret`
   answers with its own `DetailedException`.
3. **Deny by default.** A handler the controller implements with no rule throws a `LogicException`, and so does
   a handler with more than one. Only the OAuth library's controllers (namespace `RestOauth\`) are exempt
   (`AccessGuard::isExempt()`), since they check access themselves.

`AccessDeclarationsTest` fails when an implemented handler of a controller has no rule, or when a
`Granted` or `GrantedOnCollection` (also inside `AnyOf`) names an object no plugin registers, so both are
caught by the tests instead of on the first request.

## Access attributes

Core attributes live in `App\Lib\Rbac\Access`, plugin ones in each plugin's `Lib\Rbac\Access`. Object names
are the `AUTHORIZATION_OBJECT` constant of the table that owns them.

### `PublicAccess`

Anyone, signed in or not, as long as the controller's `isPublicController()` returns true (see
[Adding an endpoint](#adding-an-endpoint)).

```php
#[PublicAccess]
protected function getData($id) // StagesController, PingController, ...
```

### `SignedIn`

Any signed-in user, nothing more. For actions on the user's own data, or that use no stored resource.

```php
#[SignedIn]
protected function getList() // MeController
```

### `Granted(object, idFrom, action)`

The user needs `action` on `object` in the resource domain whose id is the route parameter `idFrom`. `idFrom`
defaults to the resource id of the URL (`AccessRequest::RESOURCE_ID`), `action` to the HTTP method's action.
Use it for anything that reads or changes one existing resource.

```php
#[Granted(EventsTable::AUTHORIZATION_OBJECT)]                              // PATCH /events/{id}: events:e on event:{id}
#[Granted(EventsTable::AUTHORIZATION_OBJECT, 'eventID')]                   // StagesController: the stage's event
#[Granted(RankingsTable::AUTHORIZATION_OBJECT, 'rankingID', Action::FULL)] // RankingClassMergerController
```

Pass the action explicitly when the HTTP method does not say how much the endpoint can change, e.g.
`EventTokensController` asks `events:f` even to read a token.

### `GrantedOnCollection(object, action)`

The user needs `action` on `object` in the collection domain of its type. Use it to create a resource or to
list resources. Organizers management also uses it on `edit` and `delete`, where a role on the collection
(today only `superadmin`) may act on any organizer.

```php
#[GrantedOnCollection(EventsTable::AUTHORIZATION_OBJECT)]                 // POST /events: events:f on event
#[GrantedOnCollection(RankingsTable::AUTHORIZATION_OBJECT)]               // POST /rankings: rankings:f on ranking
#[GrantedOnCollection(RankingsTable::AUTHORIZATION_OBJECT, Action::EDIT)] // the rankings management list
```

A list protected this way still has to filter its rows to what the user may reach (see
[Listing what a user may reach](#listing-what-a-user-may-reach)).

### `AnyOf(...rules)`

Passes when any of at least two rules passes, tried in order. When all refuse, the first refusal is thrown, so
put the rule whose refusal should be answered first. Only refusals (`HttpException`) move on to the next rule;
any other exception, such as a missing route parameter, is thrown at once.

```php
#[AnyOf(new GrantedOnRankingReadingItsSource(), new InternalRankingSecret())]
protected function addNew($data) // RankingComputeClassController: a user, or the stage computation's fan-out
```

### `EventToken(eventIdFrom)` (Results)

A valid event token as `Authorization: Bearer {token}` for the event in route parameter `eventIdFrom`
(default `eventID`). For the desktop clients that upload results.

```php
#[EventToken]
protected function addNew($data) // RawUploadsController
```

### `EventSecret(secretFrom)` (Results)

The route parameter `secretFrom` (default `eventID`) carries the event id followed by its token, as shared in
links. `EventSecret::eventIdIn()` takes the event id out of it in the handler.

```php
#[EventSecret]
protected function getList() // RawUploadsController
```

### `InternalRankingSecret` (Rankings)

The `secret` field of the body matches the secret the Rankings plugin generates for its own internal calls.
Only used inside the `AnyOf` above.

### `GrantedOnRankingReadingItsSource(rankingIdFrom, eventIdFrom, stageIdFrom)` (Rankings)

The user holds the request's action on the ranking in route parameter `rankingIdFrom` (default `rankingID`),
and may read the source the ranking computes from: the stage in `stageIdFrom` must be a live stage of the event
in `eventIdFrom`, and a hidden event needs `events:r` (`EventsTable::assertStageReadableBy`).

```php
#[GrantedOnRankingReadingItsSource] // RankingComputeStageController
```

### `GrantedOnRankingOfStage(eventIdFrom, stageIdFrom)` (Rankings)

The user holds the request's action on `rankings` for at least one ranking whose event and stage are the
route's. It lets a ranking's roles manage the stage orders of the ranking's own stage, next to the event's
managers:

```php
#[AnyOf(new Granted(EventsTable::AUTHORIZATION_OBJECT, 'eventID'), new GrantedOnRankingOfStage())] // StageOrdersController
```

### `ChecksAccessItself(whatItChecks)`

The guard does nothing and the handler checks access on its own. Use it **only** when the decision needs data
the handler loads (the event being hidden, the ranking shown in a stage, the event inside an upload), and say
in `whatItChecks` what the handler checks. Current uses:

| Controller and handler                     | What it checks                                                                  |
|--------------------------------------------|---------------------------------------------------------------------------------|
| `EventsController::getList`                | hidden events are listed only to who may read them                              |
| `EventsController::getData`                | a hidden event needs its event token or `events:r` on it                        |
| `ResultsController::getList`               | removing a runner from a ranking needs `rankings:f` on the ranking of the stage |
| `ResultsByClassController::getList`        | the same as `ResultsController::getList`                                        |
| `UploadsController::addNew`                | the event token                                                                 |
| `UploadsV2Controller::addNew`              | the event token, or `events:f` on the event                                     |
| `CpiServerController::addNew` (RadioRelay) | the event token in the payload, and that the stage belongs to its event         |

Inside the handler, use `$this->authorizer()` (`ApiController::authorizer()`), e.g.
`$this->authorizer()->authorize($userId, RankingDomain::of($ranking->id), RankingsTable::AUTHORIZATION_OBJECT, Action::FULL)`,
or `EventsTable::getAuthorizedEvent()`, which loads the event and throws a 403 unless the user holds the action
on it. `Authorizer::can()` returns a boolean instead of throwing.

## Registering an object

A plugin owns its objects, and registers each one with the domain type it is checked on in its `bootstrap()`,
together with its policy file:

```php
public function bootstrap(PluginApplicationInterface $app): void
{
    parent::bootstrap($app);
    $registry = RbacRegistry::instance();
    $registry->addPolicyFile($this->getPath() . 'config/rbac/policy.csv');
    $registry->addObject(RankingsTable::AUTHORIZATION_OBJECT, RankingsTable::AUTHORIZATION_DOMAIN);
}
```

The domain type is never written in an attribute: `Granted` and `GrantedOnCollection` look it up with
`RbacRegistry::domainTypeOfOrFail()`. `Authorizer` refuses a check of an unregistered object, of an object on
a domain of another type, and on `*` for any object but `*`, since such a check would grant every resource of
that type.

`RbacRegistry::addAncestors()` takes an `AncestorContributor` that names further ancestors of a domain (e.g. a
federation above its events). No plugin registers one yet.

## Building domains

- `Domain::of($type, $id)`: one resource. Refuses an empty id, and an empty or `*` type, so a missing id is an
  error instead of silently becoming the collection.
- `Domain::collection($type)`: the collection of a type.
- `Domain::global()`: `*`.
- `EventDomain::of($eventId)`, `EventDomain::collection()`, `RankingDomain::of($rankingId)` and
  `RankingDomain::collection()` build the plugins' domains without repeating the type.

## Listing what a user may reach

A list must show exactly the resources the single-resource check would allow. `Authorizer::reach($userId,
$object, $action)` returns a `DomainReach`: `coversEveryDomain` when a role above the type (`superadmin` on `*`)
grants the action, and `assignedIds`, a subquery of the resource ids the user holds a granting role on. A
table finder applies it:

```php
public function findWithin(DomainReach $reach): SelectQuery // RankingsTable
{
    $query = $this->find();
    if (!$reach->coversEveryDomain) {
        $query->where([$this->aliasField('id') . ' IN' => $reach->assignedIds]);
    }
    return $query;
}
```

`RankingSettingsController::getList` passes `Authorizer::reach()` for `rankings:e` to `RankingsTable::findWithin()`,
and `EventsTable::findPaginatedEvents()` uses `reach` for the hidden events and the `user_id` filter.

## Permissions in `/me`

`GET /me` returns `permissions`, a list of `object:action` strings from
`Authorizer::permissionsOutsideResources()`: the grants of the roles the user holds on `*` and on collections,
e.g. `*:f` for a superadmin, `events:f` for a user who may create events, or `rankings:f` for a
`ranking_manager` on `ranking`. Roles held on single events or rankings are not listed: there is one per event
or ranking, so they belong with each resource. The older `scope` field stays for clients that still read it:
`*` for a superadmin, empty for everyone else.

## Linking a ranking to an event

A ranking computes points into its event and stage, merges classes and removes runners there, so pointing a
ranking at an event is a write into that event. Creating a ranking with an event and stage, or changing a
ranking to another event and stage, needs `events:f` on that event as well as the ranking grant, and the stage
must belong to the event (`RankingSettingsController::addNew` and `edit`). An edit that keeps the event and
stage needs only the ranking role. The frontend creates the ranking's own event and stage just before the
ranking, so a `ranking_manager` who does that also needs `event_manager` on `event`. A stage holds at most one
ranking, since it shows one ranking's standings: saving a ranking onto a stage another ranking holds answers
400, so every lookup of a stage's ranking finds the same one.

Computing a ranking reads the results of the event and stage in its route, which may belong to any organizer, so
the stage must belong to that event and be live, and a hidden event needs `events:r` on it
(`GrantedOnRankingReadingItsSource`), so a ranking cannot republish the results of an event kept out of the
lists by someone who may not read it. `RankingComputeClassController` also accepts the internal fan-out instead,
since the stage computation that sends it has already checked the same event and stage.

The other way round, the ranking's roles reach the parts of its event the ranking itself is made of: the stage
orders of its stage (`GrantedOnRankingOfStage`) and the organizers of those stage orders
(`RankingOrganizersController`, `Granted` on `rankingID` next to `events:f`). As everywhere, the HTTP method
sets the action, so a `ranking_coordinator` (`rankings:e`) may read and edit them but not create or delete.
The frontend creates the ranking's own event just before the ranking, so its
creator already manages it.

## Adding an endpoint

- The controller extends `App\Controller\ApiController` (or its plugin's `ApiController`) and sits directly in
  `src/Controller` or the plugin's `src/Controller`: the guard runs in `ApiController::main()`, and
  `AccessDeclarationsTest` only scans those folders.
- When the controller's `isPublicController()` returns false, the user is signed in before the guard runs, so
  even `PublicAccess` needs a session there. Endpoints anyone may call (`PublicAccess`, `EventToken`,
  `EventSecret`, `InternalRankingSecret`) go in a controller whose `isPublicController()` returns true; there
  `SignedIn` and `Granted` sign the user in themselves, and a handler that checks access itself reads the user
  through `getManualOauth()`.
- Put exactly one access attribute on every handler the controller implements (`getList`, `getData`,
  `addNew`, `edit`, `put`, `delete`).
- One existing resource: `Granted`, with `idFrom` naming the route parameter that holds its id. Creating or
  listing: `GrantedOnCollection`, and filter the list with `Authorizer::reach()` and a `findWithin`-style
  finder.
- Remember that POST and DELETE ask `f`, PATCH and PUT `e`, GET `r`; pass the action when that is not what the
  endpoint needs.
- A new object: add `AUTHORIZATION_OBJECT` and `AUTHORIZATION_DOMAIN` to its table, register it with
  `RbacRegistry::addObject()` in the plugin's `bootstrap()`, and grant it to a role in the plugin's
  `policy.csv`.
- Creating a resource: build it with `AppTable::patchFromNewWithUuid()`, and give the creator a role on it with
  `AssignmentsTable::assign()` in the same transaction as the save, as `EventsController::addNew` and
  `RankingSettingsController::addNew` do. A client may choose the UUID of a new resource, but an id that is
  already taken, even by a deleted row, answers 409: a create checks only who may create, so it must never
  land on a resource that already exists.
- `ChecksAccessItself` only when the rule needs data the handler loads; check it in the handler with
  `$this->authorizer()` and test the refusal.
- Run `AccessDeclarationsTest`.
