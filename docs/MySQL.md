# MySQL Namespace

The `\Lotgd\MySQL` namespace contains the database layer used by legacy code and modules. It has four classes: `Database`, `DbMysqli`, `TableDescriptor` and `StorageEngine`. New core code should use the Doctrine connection returned by `Database::getDoctrineConnection()` with bound parameters (see [Doctrine.md](Doctrine.md#prepared-statements)).

## Database

`Database` exposes static methods. It keeps two connections: a `DbMysqli` wrapper (`ext-mysqli`) and the shared Doctrine DBAL connection (`pdo_mysql`). Typical usage:

```php
$result = Lotgd\MySQL\Database::query('SELECT * FROM ' . Lotgd\MySQL\Database::prefix('accounts'));
while ($row = Lotgd\MySQL\Database::fetchAssoc($result)) {
    // work with $row
}
```

### `query()`

```php
Database::query(string $sql, bool $die = true): array|bool|\mysqli_result|\Doctrine\DBAL\Result
```

The statement runs on the Doctrine connection when one is already set or `dbconnect.php` exists in the game root; otherwise on the `mysqli` link. On the Doctrine path the first keyword (leading parentheses ignored) decides the return value:

| First keyword | Return value |
| --- | --- |
| `select`, `show`, `describe`, `desc`, `explain`, `pragma`, `optimize`, `analyze` | `Doctrine\DBAL\Result` |
| anything else (`insert`, `update`, `delete`, `replace`, DDL) | `true`; read the row count with `affectedRows()` |

A statement that starts with another word, for example `WITH` or an SQL comment, is run as a write, so its rows are not returned.

`query()` takes no parameters: the SQL string is sent as it is. It counts the query (`getQueryCount()`), adds its run time to the `querytime` statistic and stores the affected row count. A query that takes one second or longer is shown in the debug output of users with `SU_DEBUG_OUTPUT`.

### Method reference

| Method | Returns / effect |
| --- | --- |
| `query(string $sql, bool $die = true)` | See above. |
| `queryCached(string $sql, string $name, int $duration = 900): array` | All rows, from the data cache when possible. See [Caching Results](#caching-results). |
| `fetchAssoc(array\|\mysqli_result\|Result &$result)` | Next row. For arrays (cached rows) it returns the next element and `false` at the end; a non-list array is treated as one row. For a Doctrine result `false` at the end, for `mysqli_result` `null`. |
| `numRows($result): int` | Row count of an array or result. |
| `affectedRows(): int` | Row count stored by the last `query()`; `-1` after a `queryCached()` cache hit. |
| `setAffectedRows(int $affected): void` | Overwrites that counter. |
| `insertId(): int\|string` | Last auto-increment value. Uses the Doctrine connection when set, otherwise `mysqli`. |
| `freeResult($result): bool` | Frees a result; `true` for arrays. |
| `escape(string $string): string` | Escapes a value for a quoted SQL literal (Doctrine `quote()` without the outer quotes when the Doctrine connection is set, otherwise `mysqli_real_escape_string`). The caller adds the quotes. |
| `error(): string` | Last error of the `mysqli` link only. It does not report errors of the Doctrine connection, and throws `RuntimeException` if the link was never opened. |
| `tableExists(string $tablename): bool` | Takes the full (prefixed) table name. |
| `prefix(string $tablename, string\|false\|null $force = null): string` | Prefixed table name. See [Table prefix](#table-prefix). |
| `setPrefix(string $prefix): void` | Sets the configured prefix (done by `common.php` and `Doctrine\Bootstrap`). |
| `connect()` / `pconnect(string $host, string $user, string $pass): bool` | Opens the `mysqli` link. `pconnect()` currently opens an ordinary, non-persistent connection. |
| `selectDb(string $dbname): bool` | Selects the database on the `mysqli` link. |
| `setCharset(string $charset): bool` | Client character set of the `mysqli` link (`common.php` sets `utf8mb4`). |
| `getServerVersion(): string` | From Doctrine or `mysqli`; `RuntimeException` when neither exists. |
| `getInstance(): DbMysqli` / `setInstance(?DbMysqli $instance): void` | The `mysqli` wrapper singleton; `setInstance()` is used by tests. |
| `releaseLegacyLink(): void` | Closes the `mysqli` link during a long request (`async/stream.php`). It is reopened on the next use. |
| `getDoctrineConnection(): Connection` | The shared DBAL connection, built on first use by `Doctrine\Bootstrap`. |
| `hasDoctrineConnection()`, `setDoctrineConnection(Connection $conn)`, `resetDoctrineConnection()` | Inspect, replace or drop the shared DBAL connection. |
| `getInfo(string $key, mixed $default = null): mixed` | Statistics: `querytime`, `affected_rows`. |
| `getQueryCount(): int` | Number of `query()` calls in this request. |

The public static property `$lastCacheName` exists for tests.

### Table prefix

Every table name in SQL must go through `Database::prefix()`:

```php
$table = Lotgd\MySQL\Database::prefix('accounts');   // configured prefix + "accounts"
$other = Lotgd\MySQL\Database::prefix('accounts', 'old_'); // "old_accounts"
```

The configured prefix is `DB_PREFIX` from `dbconnect.php`. A string as `$force` replaces it; `null` or `false` use it. A file `prefixes.php` in the working directory may set `$special_prefixes['tablename'] = 'prefix_';` for single tables. Because the file is included with `require_once` inside the method, this override only applies to the first `prefix()` call of a request.

### Parameter binding

Do not build SQL from request or player data with string concatenation. Use the Doctrine connection:

```php
use Doctrine\DBAL\ParameterType;
use Lotgd\MySQL\Database;

$rows = Database::getDoctrineConnection()->fetchAllAssociative(
    'SELECT acctid, name FROM ' . Database::prefix('accounts') . ' WHERE login = :login',
    ['login' => $login],
    ['login' => ParameterType::STRING]
);
```

Table names cannot be bound; use `prefix()`.

### Running without a database (`DB_NODB`)

`common.php` defines `DB_NODB` when the game is not installed or cannot reach the database. While `DB_NODB` is true and no `LINK` constant is defined: `query()` returns `[]`, `insertId()` returns `-1`, `tableExists()` and `freeResult()` of a `mysqli` result return `false`, and `affectedRows()` returns the stored counter or `0`. `error()` returns "The database connection was never established" when the link reports no error. `DataCache` is disabled.

## DbMysqli

A wrapper around one `mysqli` link with the instance methods `connect()`, `pconnect()`, `selectDb()`, `setCharset()`, `query()`, `fetchAssoc()`, `insertId()`, `numRows()`, `affectedRows()`, `error()`, `escape()`, `freeResult()`, `tableExists()`, `getServerVersion()` and `release()`. It is normally used through `Database`.

- `connect()` returns `false` and prints the `mysqli` error text when the connection fails without an exception.
- `release()` closes the link. The next method that needs it reconnects with the same credentials, database and character set. Without a previous `connect()` these methods throw `RuntimeException`.
- `tableExists()` runs `SHOW TABLES LIKE` with the name inserted unescaped; pass only trusted table names. `_` and `%` act as wildcards.

## TableDescriptor

`TableDescriptor` synchronises database tables with a descriptor array. It is used by the installer, the migrations and modules with their own tables. Table names passed to it must already be prefixed.

| Method | Purpose |
| --- | --- |
| `synctable(string $tablename, array $descriptor, bool $nodrop = false): ?int` | Creates the table or alters it to match. Returns the number of changes (`1` for a new table), `null` when nothing changed. |
| `tableCreateFromDescriptor(string $tablename, array $descriptor): string` | Returns a `CREATE TABLE` statement; does not run it (it does query the server to validate character sets). |
| `tableCreateDescriptor(string $tablename): array` | Reads an existing table into a descriptor. |
| `descriptorCreateSql(array $input): string` | SQL fragment for one column or key. |
| `descriptorSanitizeType(string $type): string` | Lowercases the type; maps `primary`/`primary index` to `primary key`, `index` to `key`, `unique index` to `unique key`. |

`synctable()`, `table_create_from_descriptor()`, `table_create_descriptor()`, `descriptor_createsql()` and `descriptor_sanitize_type()` in `lib/tabledescriptor.php` are the legacy wrappers.

### Descriptor format

Each column entry has `type` and usually `name` (default: the array key), plus optional `null` (`true` allows `NULL`; otherwise `NOT NULL`), `default` (string, number or `null`; an upper-case string such as `CURRENT_TIMESTAMP` is not quoted), `extra` (for example `auto_increment`), `charset` and `collation`. Keys have `type` `primary key`, `key` or `unique key`, `columns` (string or array) and are named by the array key `key-<name>`. Key prefixes are shortened when the index would exceed 767 bytes (1000 for MyISAM).

`synctable()` **drops columns and keys that are not in the descriptor**. Pass `$nodrop = true` to keep them, for example when your module adds columns to a table it does not own. Before altering, it replaces older or zero values in existing `datetime`/`timestamp` columns whose default is `DATETIME_DATEMIN`.

### Example – Creating a Table

```php
use Lotgd\MySQL\Database;
use Lotgd\MySQL\TableDescriptor;

$desc = [
    'id'   => ['name' => 'id', 'type' => 'int(11) unsigned', 'extra' => 'auto_increment'],
    'name' => ['name' => 'name', 'type' => 'varchar(255)', 'default' => ''],
    'key-PRIMARY' => ['type' => 'primary key', 'columns' => 'id'],
];
TableDescriptor::synctable(Database::prefix('mytable'), $desc);
```

The engine uses these tools during installation and migrations, and modules call `synctable()` to keep their schema up to date.

### Connection Flow

1. `common.php` reads the credentials from `dbconnect.php` and sets the table prefix.
2. It opens the `mysqli` link with `Database::connect()`, sets `utf8mb4` and selects the database.
3. The first `Database::query()` (or `getDoctrineConnection()`) builds the Doctrine connection, which `query()` then uses. A request therefore normally holds two database connections.

For a separate connection (as the installer does), use the instance methods:

```php
$db = new Lotgd\MySQL\DbMysqli();
$db->connect($host, $user, $password);
$db->selectDb($database);
```

### Caching Results

`queryCached($sql, $name, $duration)` returns the rows of a `SELECT` as an array and stores them in `DataCache` under `$name`. The SQL text is **not** part of the key: use a distinct name for every distinct query (include ids and filters). `$duration` is the maximum age in seconds (default 900). Caching needs the `usedatacache` setting; without it every call runs the query. Invalidate with `DataCache::getInstance()->invalidatedatacache($name)` or `massinvalidate($prefix)` after writing.

```php
$rows = Lotgd\MySQL\Database::queryCached(
    'SELECT * FROM ' . Lotgd\MySQL\Database::prefix('armor'),
    'armor-all',
    3600
);
```

### Error Handling

- Through Doctrine, a failed statement throws a `Doctrine\DBAL\Exception`; `$die` has no effect. Catch it if the page can continue. Uncaught exceptions are handled by `Lotgd\ErrorHandler`.
- On the `mysqli` path, PHP 8.1+ throws `mysqli_sql_exception` by default. If `mysqli_query()` returns `false` instead and `$die` is true, the request ends with a generic message (users with `SU_DEVELOPER` also see the SQL, the error and a backtrace); during installation `[]` is returned.

## StorageEngine

```php
Lotgd\MySQL\StorageEngine::nonTransactional(array $tables): array
```

Takes table names without prefix and returns those that are missing or not stored in InnoDB/XtraDB (MyISAM and Aria cannot roll back). Guarded features such as game actions, grants, encounters and realtime updates use it to check that their tables support transactions.

### Using TableDescriptor

Modules that define their own tables **must** call `TableDescriptor::synctable()` in their install routine (which also runs on upgrades). New tables get the `utf8mb4` charset and `utf8mb4_unicode_ci` collation unless the descriptor says otherwise.

#### Detecting default values

`TableDescriptor::tableCreateDescriptor()` reads column metadata with
`SHOW FULL COLUMNS` and stores each column's default value in the descriptor under the
`default` key. Defaults such as `'0'` are preserved; a column without a default
is read as `default => null`.

### Collation and Encoding

All core tables are created using the `utf8mb4` character set and `utf8mb4_unicode_ci` collation.
`synctable()` now enforces the `utf8mb4` character set and
`utf8mb4_unicode_ci` collation for tables and columns by default. This
combination supports the full Unicode range, including emoji, and in
practice is the only sensible choice. Other collations may break foreign
text or symbols, so only override them when you fully understand the
consequences:

```php
$desc = [
    // Apply a different charset and collation to the whole table (discouraged)
    'charset'   => 'latin1',
    'collation' => 'latin1_swedish_ci',
    'id'   => ['name' => 'id', 'type' => 'int unsigned auto_increment'],
    // Column‑specific override back to utf8mb4
    'name' => [
        'name' => 'name',
        'type' => 'varchar(255)',
        'charset' => 'utf8mb4',
        'collation' => 'utf8mb4_unicode_ci',
    ],
    'key-PRIMARY' => ['type' => 'primary key', 'columns' => 'id'],
];
synctable(\Lotgd\MySQL\Database::prefix('mytable'), $desc);
```

Both `charset` and `collation` keys can appear at the top level to affect the
entire table or within individual column definitions to override the defaults.
If you omit `charset` but provide `collation`, the engine will infer the
character set from the collation name automatically. If only `charset` is
provided, `synctable()` assumes `<charset>_unicode_ci` when supported or falls
back to the server's default collation for that charset. Unsupported
combinations must be specified explicitly. Because `utf8mb4_unicode_ci` sorts
and compares virtually all scripts and emoji correctly, choosing a different
collation is rarely sensible. If you change it, be certain you understand why.

Ensure that the application's output encoding matches the database encoding to
avoid memory errors when strings are converted between PHP and MySQL. The engine
always outputs UTF-8, so configure your database with UTF-8 compatible encodings
such as `utf8mb4`.

`synctable()` and `TableDescriptor::tableCreateFromDescriptor()` validate the
provided charset and collation and throw an `InvalidArgumentException` for
unknown or incompatible pairs. A failing statement throws a
`Doctrine\DBAL\Exception`, or a `RuntimeException` on the old mysqli path. Installation scripts can catch these exceptions to
surface clearer error messages:

```php
try {
    synctable(\Lotgd\MySQL\Database::prefix('mytable'), $desc);
} catch (\InvalidArgumentException $e) {
    // unsupported charset/collation
} catch (\Doctrine\DBAL\Exception | \RuntimeException $e) {
    // SQL query failed
}
```

## Database Migrations

Core schema changes are [Doctrine Migrations](https://www.doctrine-project.org/projects/migrations.html) classes in `migrations/`, configured by `src/Lotgd/Config/migrations.php` and `src/Lotgd/Config/migrations-db.php`. The list of migrations, the configuration and how to write one are described in [Doctrine.md](Doctrine.md#running-migrations).

### Running Migrations

An installed game applies pending migrations by itself on the next page request. From the command line, in the game root:

```bash
php bin/doctrine migrations:migrate
```

See [Doctrine.md](Doctrine.md#running-migrations) for the options and limits of the command line; it must not be used with a table prefix.

## Session Persistence

`Lotgd\Accounts::saveUser()` writes the changed fields of `$session['user']` to the accounts table through the Doctrine `Account` entity. See [Doctrine.md](Doctrine.md#persisting-an-account).
