# Doctrine DBAL 4 Migration Guide Notes

This summary is based on the Doctrine DBAL 4 migration guide (`UPGRADE.md`) from the upstream Doctrine DBAL repository.

## Breaking changes called out for DBAL 4.0

* Removed legacy execute and fetch APIs: `Result::fetch()`, `Result::fetchAll()`, `Connection::exec()`, `Connection::executeUpdate()`, and `Connection::query()`. The `FetchMode` class is also removed.
* Removed lock-related platform helpers: `AbstractPlatform::getReadLockSQL()`, `getWriteLockSQL()`, and `getForUpdateSQL()`. Use `QueryBuilder::forUpdate()` instead of `getForUpdateSQL()`.
* Removed `AbstractMySQLPlatform::getColumnTypeSQLSnippets()` and `getDatabaseNameSQL()`.
* BIGINT values are now cast to `int` when they fit within PHP's integer range (previously always `string`).
* `DateTime`-related type changes: mutable `DateTime` types no longer accept or return `DateTimeImmutable`; `*ImmutableType` classes no longer extend the mutable types.
* The `url` connection parameter is removed. Use `DsnParser` to parse database URLs for `DriverManager` instead.
* Removed `Connection::PARAM_*_ARRAY` constants in favor of the `ArrayParameterType` enum.
* A MariaDB server version must contain `major.minor.patch`; otherwise `InvalidPlatformVersion` is thrown.
* The MariaDB platform is chosen only when the version string contains `mariadb`; give it as the server reports it (for example `10.11.2-MariaDB`).
* `SchemaDiff::$orphanedForeignKeys` support is removed.
* DBAL no longer registers SQLite user-defined functions (`locate`, `mod`, `sqrt`) or the `userDefinedFunctions` driver option; register functions on the native SQLite connection instead.

## State of this repository

* The installed versions are DBAL 4.4, ORM 3 and Migrations 3 (`composer.json`).
* The game sets no `serverVersion` and no `url` parameter; `src/Lotgd/Doctrine/Bootstrap.php` passes discrete connection parameters.
* `Lotgd\MySQL\Database::query()` uses `executeQuery()` and `executeStatement()`. How to use them is described in [Doctrine.md](Doctrine.md#prepared-statements).
