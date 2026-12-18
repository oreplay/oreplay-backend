# Working with plugins
Plugins allow to code functionalities with a logical separation between them.

Follow cakephp [plugin](https://book.cakephp.org/4/en/plugins.html) documentation:
- Bake a plugin with `bin/cake bake plugin Thename`
- Add new directories to `composer.json` and refresh autoload cache with `composer dumpautoload`
  (remind the team to run this in every local laptop, or they may get errors)
- Remember to add the new route to tests in `phpunit.xml`
- Add new plugin to `migrationList()` in `app_rest/config/bootstrap.php`
- Add new plugin to `app_rest/config/plugins.php`, which also makes its `bootstrap()` run in the tests

## Access control

Every plugin declares the access of its own endpoints, see [access-control.md](./access-control.md):
- Add the plugin's roles to `config/rbac/policy.csv` in the plugin, and register the file in the plugin's
  `bootstrap()` with `RbacRegistry::instance()->addPolicyFile($this->getPath() . 'config/rbac/policy.csv')`
- Register each object the plugin owns with the domain type it is checked on, with
  `RbacRegistry::instance()->addObject(...)` in the same `bootstrap()`; add `AUTHORIZATION_OBJECT` and
  `AUTHORIZATION_DOMAIN` constants to the table for it
- Put one access attribute (`PublicAccess`, `SignedIn`, `Granted`, ...) on every handler of every controller;
  `AccessDeclarationsTest` fails otherwise
