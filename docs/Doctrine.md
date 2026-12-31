# Doctrine Namespace

The `\Lotgd\Doctrine` namespace connects the game to Doctrine DBAL 4, ORM 3 and Migrations 3. It reads
connection settings from `dbconnect.php`.

| Class | Purpose |
| --- | --- |
| `Bootstrap` | Builds the `EntityManager`. |
| `DbconnectPath` | `resolve(string $rootDir, ?string $statePath): ?string` locates `dbconnect.php`. |
| `TablePrefixSubscriber` | Adds `DB_PREFIX` to entity table names and join tables. |
| `EntityFingerprint` | `of(string $entityDir): string`, a hash of the entity files used in the metadata cache namespace. |
| `MigrationRunner` | Runs the migrations for the installer and the automatic upgrade. |

## Configuration: `dbconnect.php`

`dbconnect.php` in the game root returns an array:

```php
<?php
return [
    'DB_HOST' => 'localhost',
    'DB_USER' => 'lotgd_user',
    'DB_PASS' => 'change-me',
    'DB_NAME' => 'lotgd',
    'DB_PREFIX' => '',              // prefix of every game table
    'DB_USEDATACACHE' => 0,
    'DB_DATACACHEPATH' => '',       // writable directory, outside the web root
];
```

The installer writes it; `Bootstrap` also accepts the old form that sets the `$DB_*` globals. The file must resolve (after following links) to a place inside the game root or inside the directory named by `LOTGD_STATE_PATH`, otherwise it is treated as missing.

### Environment variables

The running game does not take database credentials from the environment. These variables are read:

| Variable | Read by | Use |
| --- | --- | --- |
| `LOTGD_STATE_PATH` | `Bootstrap`, installer, upgrade checks | State directory of the container; `dbconnect.php` may be a link into it. |
| `MYSQL_HOST`, `MYSQL_USER`, `MYSQL_PASSWORD`, `MYSQL_DATABASE` | installer, `bin/install` | Values written into a new `dbconnect.php`. `bin/install` requires all four. |
| `MYSQL_USEDATACACHE`, `MYSQL_DATACACHEPATH` | installer, `bin/install` | Data cache options for the new file. |

## Obtaining an EntityManager

Call `Lotgd\Doctrine\Bootstrap::getEntityManager()`. Each call builds a new `EntityManager` and connection; for plain SQL use the shared `Lotgd\MySQL\Database::getDoctrineConnection()`.

```php
use Lotgd\Doctrine\Bootstrap;

$entityManager = Bootstrap::getEntityManager();
```

What it does:

1. Loads `dbconnect.php` (`RuntimeException` if not found), sets the `$DB_*` globals and `Database::setPrefix()`.
2. Creates a `pdo_mysql` connection with `utf8mb4` and buffered queries.
3. Configures attribute metadata for `src/Lotgd/Entity`. The metadata cache lives in `<DB_DATACACHEPATH>/doctrine` (system temp directory if the path is empty). Its namespace holds the table prefix and a fingerprint of the entity files, so a changed entity is read again. ORM development mode is on unless `DB_USEDATACACHE` and `DB_DATACACHEPATH` are both set.
4. Throws `RuntimeException` if the cache directory cannot be created or written, or the cached `Account` metadata has no identifier (clear the directory).

## Entities and Repositories

| Entity (`src/Lotgd/Entity`) | Table (before prefix) | Repository (`src/Lotgd/Repository`) |
| --- | --- | --- |
| `Account` | `accounts` | `AccountRepository`: `findByLogin(string $login): ?Account` |
| `Setting` (`setting`, `value` up to 255 characters) | `settings` | `SettingRepository`: `findValue(string $setting): ?string` |
| `ExtendedSetting` (`setting`, `value` text) | `settings_extended` | `ExtendedSettingRepository`: `findValue(string $setting): ?string` |

`Account` provides `get<Property>()` and `set<Property>()` for its properties (partly through `__call()`); magic setters cast to the property's `bool`, `int` or `float` type and turn `null` into `''` for strings. Other methods throw `BadMethodCallException`. Its date fields start at `1970-01-01 00:00:00`.

`Lotgd\Repository\ClanRepository` is not an ORM repository. It has static DBAL methods: `fetchAccountName(int $acctid): ?string`, `countMembersByRank(int $clanId): array`, `getHighestRankingMember(int $clanId): ?array` (excluding applicants) and `promoteToLeader(int $acctid): void`.

```php
$repo = $entityManager->getRepository(Lotgd\Entity\Account::class);
$account = $repo->findByLogin($login);
```

The other tables have no entity; access them through DBAL.

## Prepared Statements

The legacy `Lotgd\MySQL\Database::query()` helper sends an SQL string without
parameters. Replace calls that concatenate values (often with `addslashes`) with Doctrine DBAL prepared statements using
`Lotgd\MySQL\Database::getDoctrineConnection()`, which returns the shared
`Doctrine\DBAL\Connection` instance. Prepared statements automatically escape and
quote parameters once they are bound, so additional manual escaping is no longer
required.

```php
use Lotgd\MySQL\Database;

$conn = Database::getDoctrineConnection();

$sql = 'SELECT acctid, name FROM ' . Database::prefix('accounts') . ' WHERE login = :login';
$stmt = $conn->prepare($sql);
$stmt->bindValue('login', $login);
$result = $stmt->executeQuery();
```

`executeQuery()` is designed for `SELECT` statements and returns a `Doctrine\DBAL\Result`
that you can iterate or fetch from. For write operations, call
`executeStatement()` with the same placeholder syntax to receive the affected row
count:

```php
$updated = $conn->executeStatement(
    'UPDATE ' . Database::prefix('accounts') . ' SET dragonkills = dragonkills + 1 WHERE acctid = :acctid',
    ['acctid' => $acctId]
);
```

Both workflows support positional or named placeholders. Doctrine will cast
values based on the parameter type if you supply a third argument to
`bindValue()` or pass a types array to `executeQuery()` / `executeStatement()`.
See the official [Doctrine DBAL prepared statements documentation](https://www.doctrine-project.org/projects/doctrine-dbal/en/latest/reference/data-retrieval-and-manipulation.html#prepared-statements)
for more background.

### Dynamic `IN (...)` Lists with `ArrayParameterType`

For legacy migrations that previously concatenated comma-separated ID lists,
bind the full list as a DBAL array parameter instead of manually quoting values:

```php
use Doctrine\DBAL\ArrayParameterType;
use Lotgd\MySQL\Database;

$commentIds = [101, 102, 103];
$conn = Database::getDoctrineConnection();

$rows = $conn->fetchAllAssociative(
    'SELECT commentid, section FROM ' . Database::prefix('commentary') . ' WHERE commentid IN (?)',
    [$commentIds],
    [ArrayParameterType::INTEGER]
);
```

Use `ArrayParameterType::INTEGER` for numeric IDs and
`ArrayParameterType::STRING` for string lists. This preserves SQL semantics
while removing ad-hoc quoting/escaping logic.


## Legacy Request SQL Refactor Checklist

When converting legacy request-driven SQL to DBAL in place:

1. Keep the SQL semantics unchanged (same table, predicates, grouping, ordering).
2. Use named placeholders instead of concatenating request values.
3. Pass an explicit `$types` array (`ParameterType::STRING` / `ParameterType::INTEGER`) for request values.
4. Add/adjust regression tests with quote-containing payloads to ensure values stay in params, not SQL text.

## Running Migrations

Schema migrations reside in the `migrations/` directory (namespace `Lotgd\Migrations`) and are configured
through two files in `src/Lotgd/Config/`:

* `src/Lotgd/Config/migrations.php` – migration paths and the metadata table, `<prefix>doctrine_migration_versions`.
* `src/Lotgd/Config/migrations-db.php` – connection parameters.

Both read `dbconnect.php`; you do not edit them to set credentials.

```php
<?php
// src/Lotgd/Config/migrations.php
use Lotgd\MySQL\Database;

$db     = require dirname(__DIR__, 3) . '/dbconnect.php';
$prefix = $db['DB_PREFIX'] ?? '';

return [
    'migrations_paths' => [
        'Lotgd\\Migrations' => dirname(__DIR__, 3) . '/migrations',
    ],
    'table_storage' => [
        'table_name' => Database::prefix('doctrine_migration_versions', $prefix),
    ],
];
```

`migrations-db.php` returns `driver` (`DB_DRIVER`, default `pdo_mysql`), `host`, `dbname`, `user`, `password` and `charset`.

### Automatically

On a page request, `common.php` upgrades an installed game when the `installer_version` setting differs from the code version, or the `schema_migration` setting differs from `Lotgd\Upgrade\SchemaUpgrade::LATEST_MIGRATION`, and the migrations table exists (a 1.x database and a fresh install go through the installer).

- `SchemaUpgrade::run()` takes a MySQL named lock (`GET_LOCK`, `lotgd_schema_upgrade.<database>`, no waiting), runs all pending migrations, then saves both settings. The server frees the lock when the connection closes.
- While the upgrade is not complete (another request holds the lock, it failed, or files are missing) every request gets a 503 page. AJAX requests never start an upgrade.
- A failure is logged to the game log (category `maintenance`) and PHP's error log, and retried after 60 seconds at the earliest.

The superuser **Diagnostics** page (`diagnostics.php`, `SU_MEGAUSER`) lists pending migrations and can apply them; it takes the same lock.

### Command line

Run from the game root:

```bash
php bin/doctrine migrations:migrate
```

`bin/doctrine` passes its arguments to `vendor/bin/doctrine-migrations` and adds the two configuration options unless given:

```bash
php bin/doctrine \
    --configuration=src/Lotgd/Config/migrations.php \
    --db-configuration=src/Lotgd/Config/migrations-db.php migrations:migrate
```

Other commands of Doctrine Migrations work the same way, for example `migrations:status`. `--from-version=<version>` first runs `bin/legacy-upgrade`, which executes the 1.x SQL from `install/data/legacy_sql.php`.

Limits of the command line:

- It does not take the upgrade lock. Do not run it while page requests may be upgrading the same database.
- It does not set the table prefix used inside the migrations (`Database::prefix()`), only the name of the metadata table. On an installation with a non-empty `DB_PREFIX`, let the game upgrade itself instead.

### The migrations

| Migration | What it does |
| --- | --- |
| `Version20250724000000` | Creates or synchronises all tables of `install/data/tables.php`. |
| `Version20250724000001`–`000013` | Placeholders for the releases 0.9 to 1.2.6 +nb; no statements (1.x SQL is in `bin/legacy-upgrade` and the installer). |
| `Version20250724000014` | Rewrites a `dbconnect.php` that sets globals into the array form. |
| `Version20250724000015` | Drops the index `clanname` from `clans`. |
| `Version20250724000016` | No statements (handled by `000018`). |
| `Version20250724000017` | Sets the `charset` setting to `UTF-8`. |
| `Version20250724000018` | Converts the core tables to `utf8mb4` with `synctable()`. |
| `Version20250724000019` | Renames `module_hooks.function` to `hook_callback`. |
| `Version20250724000020` | Adds `gamelog.severity`. |
| `Version20250724000021` | Widens `accounts.password` to `VARCHAR(255)`, adds `password_algo`. |
| `Version20250724000022` | Creates `twofactorauth_passkeys`. |
| `Version20250724000023` | Widens `settings.setting` to `VARCHAR(50)`. |
| `Version20250724000024` | Adds `debug.date` with an index. |
| `Version20250724000025` | Empties `faillog.post`, which held passwords. |
| `Version20261020000001` | Adds `accounts.page_revision`. |
| `Version20261021000001` | Adds `accounts.version` and the `action_log` table. |
| `Version20261022000001` | Creates `events`, `event_deliveries`, `relay_sequence`. |
| `Version20261023000001` | Creates `granted_navs`. |
| `Version20261024000001` | Creates `realtime_streams`. |
| `Version20261025000001` | Creates `presence`, `encounters`, `encounter_slots`. |
| `Version20261026000001` | Adds `encounters.stakes` and `encounters.data`, creates `encounter_rounds`. |
| `Version20261027000001` | Adds `encounters.winner` and `encounters.loser` with keys. |
| `Version20261028000001` | Adds `modules.filehash`. |
| `Version20261029000001` | Adds `modules.partial`. |

### Writing a migration

1. Create `migrations/VersionYYYYMMDDNNNNNN.php`, a `final class` extending `Doctrine\Migrations\AbstractMigration` in `Lotgd\Migrations`, with `getDescription()`, `up()` and `down()`. The name must sort after the newest one.
2. Call `Database::setDoctrineConnection($this->connection)` before using `Database` helpers, and `Database::prefix()` for table names.
3. Add statements with `$this->addSql()`. Check first whether the table or column already exists, as the existing migrations do, so that it is safe on fresh and partly upgraded databases.
4. Set `Lotgd\Upgrade\SchemaUpgrade::LATEST_MIGRATION` to the new class name. `tests/Upgrade/SchemaUpgradeTest.php` fails until you do; this is what makes a game apply the migration without a version change.
5. Update `install/data/tables.php` too if the change concerns a table defined there.

### Upgrade Notes

Earlier versions used a single `config/doctrine.php`. It has been replaced by the split
configuration above.

## Persisting an Account

`Lotgd\Accounts::saveUser()` does nothing for anonymous requests or when `NO_SAVE_USER` is defined. Otherwise it writes the fields of `$session['user']` that differ from the values loaded for the request, sets `laston`, and flushes the `Account` entity. Columns without a property on the entity are not written this way. It then stores the page output in `accounts_output` and reduces the session user to `acctid` and `login`.

```php
Lotgd\Accounts::saveUser();
```

A change to anything but bookkeeping fields raises `accounts.version`. `Accounts::persist(true)`, used inside `Lotgd\Action::run()`, writes only if the version is unchanged and throws `VersionConflict` otherwise. See `src/Lotgd/Entity/Account.php` for the mapped fields.
