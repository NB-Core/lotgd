<?php

declare(strict_types=1);

namespace Lotgd\Tests\Stubs;

class DoctrineResult
{
    private array $rows;
    private array $originalRows;
    private int|string|null $rowCountOverride;

    public function __construct(array $rows = [], int|string|null $rowCountOverride = null)
    {
        $this->rows = $rows;
        $this->originalRows = $rows;
        $this->rowCountOverride = $rowCountOverride;
    }

    public function fetchAssociative()
    {
        return array_shift($this->rows) ?: false;
    }

    public function fetchOne()
    {
        $row = array_shift($this->rows);
        if (!is_array($row) || empty($row)) {
            return false;
        }

        return reset($row);
    }

    public function rowCount(): int|string
    {
        if ($this->rowCountOverride !== null) {
            return $this->rowCountOverride;
        }

        return count($this->originalRows);
    }

    public function fetchAllAssociative(): array
    {
        $rows = $this->rows;
        $this->rows = [];

        return $rows;
    }

    public function free(): void
    {
    }
}

class DoctrineConnection
{
    public array $queries = [];
    public array $params = ['charset' => 'utf8mb4'];
    /** @var array<int,int> */
    public array $countResults = [];
    /** @var array<int, int|string|null> */
    public array $rowCountOverrides = [];
    public array $lastInsert = [];
    public array $lastDelete = [];
    public array $fetchAllResults = [];
    public array $lastFetchAllParams = [];
    public array $lastFetchAllTypes = [];
    /**
     * Log of fetchAllAssociative calls so tests can assert specific query parameters
     * even when later calls overwrite "last*" tracking fields.
     *
     * @var array<int, array{sql:string, params:array, types:array}>
     */
    public array $fetchAllLog = [];
    public array $fetchAssociativeResults = [];
    public array $lastFetchAssociativeParams = [];
    public array $lastFetchAssociativeTypes = [];
    public array $fetchAssociativeLog = [];
    public array $executeStatements = [];
    /** @var array<int,int> */
    public array $executeStatementResults = [];
    /**
     * Regex => value executeStatement() returns for a matching statement,
     * checked before everything else.
     *
     * @var array<string,int>
     */
    public array $statementResultsByPattern = [];
    /**
     * Rows answered for a matching query, ahead of every other fixture: for a
     * page whose branch depends on what a lookup finds (an action already in
     * action_log, the version an account row is locked at).
     *
     * @var array<string,list<array<string,mixed>>>
     */
    public array $queryResultsByPattern = [];
    public array $lastExecuteStatementParams = [];
    public array $lastExecuteStatementTypes = [];
    public array $executeQueryParams = [];
    public array $executeQueryTypes = [];
    /** When true, the next fetchAllAssociative() throws instead of returning rows. */
    public bool $throwOnceOnFetchAll = false;

    /**
     * @return list<array<string,mixed>>|null
     */
    private function scriptedRows(string $sql): ?array
    {
        foreach ($this->queryResultsByPattern as $pattern => $rows) {
            if (preg_match($pattern, $sql) === 1) {
                return $rows;
            }
        }

        return null;
    }

    private function makeResult(array $rows): DoctrineResult
    {
        $override = null;
        if (!empty($this->rowCountOverrides)) {
            $override = array_shift($this->rowCountOverrides);
        }

        return new DoctrineResult($rows, $override);
    }

    public function quoteIdentifier(string $identifier): string
    {
        return '`' . str_replace('`', '``', $identifier) . '`';
    }

    public function executeQuery(string $sql, array $params = [], array $types = []): DoctrineResult
    {
        $this->queries[] = $sql;
        $this->executeQueryParams[] = $params;
        $this->executeQueryTypes[] = $types;

        $scripted = $this->scriptedRows($sql);
        if ($scripted !== null) {
            return $this->makeResult($scripted);
        }

        $accountsTable = Database::prefix('accounts');

        // The whole account row, which is what common.php reads on every
        // request: ForcedNavigation::doForcedNav() replaces $session['user']
        // with it before any page body runs. Without this the harness in
        // tests/Security/PageCsrf could seed a session all it liked and the
        // bootstrap would overwrite it with nothing, decide the account had
        // disappeared, and redirect -- so the page under test never ran and a
        // "nothing happened" assertion would have been about the redirect.
        // Reads the same $accounts_table global the narrower handlers below do,
        // and answers ONLY when that global actually holds the account. An
        // earlier version returned an empty result otherwise, which broke
        // SessionHardeningDoctrineBindingTest: that test supplies its row
        // through the generic queue instead, so intercepting the query and
        // answering "no such account" turned its subject into a redirect.
        // Falling through leaves every existing caller exactly as it was.
        if (preg_match('/SELECT\s+\*\s+FROM\s+' . preg_quote($accountsTable, '/') . '\s+WHERE\s+acctid\s*=\s*:acctid/i', $sql)) {
            global $accounts_table;
            $acctid = (int) ($params['acctid'] ?? 0);
            if (is_array($accounts_table) && isset($accounts_table[$acctid])) {
                return $this->makeResult([$accounts_table[$acctid]]);
            }
        }

        if (preg_match("/SELECT\s+prefs,emailaddress\s+FROM\s+" . preg_quote($accountsTable, '/') . "\s+WHERE\s+acctid=\'?([0-9]+)\'?/i", $sql, $matches)) {
            global $accounts_table;
            $acctid = (int) $matches[1];
            $row = $accounts_table[$acctid] ?? ['prefs' => '', 'emailaddress' => ''];

            return $this->makeResult([$row]);
        }

        if (preg_match("/SELECT\s+prefs\s+FROM\s+" . preg_quote($accountsTable, '/') . "\s+WHERE\s+acctid=\'?([0-9]+)\'?/i", $sql, $matches)) {
            global $accounts_table;
            $acctid = (int) $matches[1];
            $prefs = $accounts_table[$acctid]['prefs'] ?? '';

            return $this->makeResult([['prefs' => $prefs]]);
        }

        if (preg_match('/SELECT\s+prefs\s+FROM\s+' . preg_quote($accountsTable, '/') . '\s+WHERE\s+acctid\s*=\s*:acctid/i', $sql)) {
            global $accounts_table;
            $acctid = (int) ($params['acctid'] ?? 0);
            $prefs = $accounts_table[$acctid]['prefs'] ?? '';

            return $this->makeResult([['prefs' => $prefs]]);
        }

        if (preg_match("/SELECT\s+name\s+FROM\s+" . preg_quote($accountsTable, '/') . "\s+WHERE\s+acctid=\'?([0-9]+)\'?/i", $sql, $matches)) {
            global $accounts_table;
            $acctid = (int) $matches[1];
            $name = $accounts_table[$acctid]['name'] ?? '';

            return $this->makeResult([['name' => $name]]);
        }

        $mailTable = Database::prefix('mail');
        if (preg_match('/SELECT\s+MAX\(messageid\).*SUM\(seen\s*=\s*0\).*\s+FROM\s+' . preg_quote($mailTable, '/') . '\s+WHERE\s+msgto\s*=\s*:acctid/i', $sql)) {
            global $mail_table;
            $acctid = (int) ($params['acctid'] ?? 0);
            $lastId = 0;
            $unread = 0;
            foreach ($mail_table as $row) {
                if ((int) ($row['msgto'] ?? 0) !== $acctid) {
                    continue;
                }
                $messageId = (int) ($row['messageid'] ?? 0);
                if ($messageId > $lastId) {
                    $lastId = $messageId;
                }
                if ((int) ($row['seen'] ?? 0) === 0) {
                    $unread++;
                }
            }

            return $this->makeResult([['lastid' => $lastId, 'unread' => $unread]]);
        }

        if (preg_match("/SELECT\s+count\\(messageid\\)\s+AS\s+count\s+FROM\s+" . preg_quote($mailTable, '/') . "\s+WHERE\s+msgto=\'?([0-9]+)\'?([^;]*)/i", $sql, $matches)) {
            global $mail_table;
            $acctid = (int) $matches[1];
            $onlyUnread = preg_match('/seen\s*=\s*0/i', $matches[2]) === 1;
            $count = 0;
            foreach ($mail_table as $row) {
                if ((int) ($row['msgto'] ?? 0) === $acctid && (! $onlyUnread || (int) ($row['seen'] ?? 0) === 0)) {
                    $count++;
                }
            }

            return $this->makeResult([['count' => $count]]);
        }

        if (preg_match("/SELECT\s+count\\(messageid\\)\s+AS\s+count\s+FROM\s+" . preg_quote($mailTable, '/') . "\s+WHERE\s+msgto\s*=\s*:msgto([^;]*)/i", $sql, $matches)) {
            global $mail_table;
            $acctid = (int) ($params['msgto'] ?? 0);
            $onlyUnread = preg_match('/seen\s*=\s*0/i', $matches[1]) === 1;
            $count = 0;
            foreach ($mail_table as $row) {
                if ((int) ($row['msgto'] ?? 0) === $acctid && (! $onlyUnread || (int) ($row['seen'] ?? 0) === 0)) {
                    $count++;
                }
            }

            return $this->makeResult([['count' => $count]]);
        }

        // The previous/next message ids. This has to sit ahead of the generic
        // mail SELECT below, which ignores every condition but msgto -- it
        // would answer both of these with the whole mailbox, so the first row
        // would come back as both the previous message and the next one, and
        // "there is no previous message" could never be exercised at all.
        $adjacentPattern = '/SELECT\s+messageid\s+FROM\s+' . preg_quote($mailTable, '/')
            . '\s+WHERE\s+msgto\s*=\s*:msgto\s+AND\s+messageid\s*(<|>)\s*:messageid/i';
        if (preg_match($adjacentPattern, $sql, $matches)) {
            global $mail_table;
            $msgto = (int) ($params['msgto'] ?? 0);
            $messageid = (int) ($params['messageid'] ?? 0);
            $wantLower = $matches[1] === '<';

            $ids = [];
            foreach ((array) $mail_table as $row) {
                if ((int) ($row['msgto'] ?? 0) !== $msgto) {
                    continue;
                }
                $candidate = (int) ($row['messageid'] ?? 0);
                if ($wantLower ? $candidate < $messageid : $candidate > $messageid) {
                    $ids[] = $candidate;
                }
            }

            // ORDER BY messageid DESC LIMIT 1 for the previous, ASC LIMIT 1 for
            // the next -- so in both cases the neighbour nearest this message.
            sort($ids);
            $pick = $wantLower ? end($ids) : reset($ids);

            return $this->makeResult($pick === false ? [] : [['messageid' => $pick]]);
        }

        if (preg_match('/SELECT\s+(.+?)\s+FROM\s+' . preg_quote($mailTable, '/') . '\b/i', $sql, $matches)) {
            global $mail_table;
            $columnsExpr = trim($matches[1]);
            $rows = $mail_table ?? [];

            if (stripos($sql, 'WHERE') !== false && preg_match('/msgto\s*=\s*(?::([a-z0-9_]+)|\?)/i', $sql, $whereMatches)) {
                $paramKey = $whereMatches[1] ?? 0;
                $value = $whereMatches[1] !== null ? ($params[$paramKey] ?? null) : ($params[0] ?? null);

                if ($value !== null) {
                    $rows = array_values(array_filter(
                        $rows,
                        static fn (array $row): bool => (int) ($row['msgto'] ?? 0) === (int) $value
                    ));
                }
            }

            $selectedColumns = null;
            if ($columnsExpr !== '*') {
                $selectedColumns = array_map(
                    static function (string $column): string {
                        $column = preg_replace('/\s+AS\s+.*/i', '', trim($column));
                        return str_replace('`', '', $column);
                    },
                    explode(',', $columnsExpr)
                );
            }

            $results = [];
            foreach ($rows as $row) {
                if ($selectedColumns === null) {
                    $results[] = $row;
                    continue;
                }

                $selected = [];
                foreach ($selectedColumns as $column) {
                    $selected[$column] = $row[$column] ?? null;
                }
                $results[] = $selected;
            }

            return $this->makeResult($results);
        }

        if (preg_match("/SELECT\s+\*\s+FROM\s+" . preg_quote(Database::prefix('nastywords'), '/') . "\s+WHERE\s+type='(good|nasty)'/i", $sql)) {
            return $this->makeResult([['words' => '']]);
        }

        if (preg_match('/SELECT\s+\*\s+FROM\s+' . preg_quote(Database::prefix('settings'), '/') . '(_extended)?\b/i', $sql, $matches)) {
            $rows = [];
            $table = isset($matches[1]) ? Database::$settings_extended_table : Database::$settings_table;
            foreach ($table as $setting => $value) {
                $rows[] = [
                    'setting' => (string) $setting,
                    'value'   => $value,
                ];
            }

            return $this->makeResult($rows);
        }

        if (stripos($sql, 'count(') !== false) {
            $value = array_shift($this->countResults);
            if ($value === null) {
                $value = 0;
            }

            return $this->makeResult([["total_count" => $value]]);
        }

        $rows = [];
        if (!empty(Database::$mockResults)) {
            $rows = array_shift(Database::$mockResults);
        } elseif (!empty($this->fetchAllResults)) {
            $rows = array_shift($this->fetchAllResults);
        } else {
            $rows = [["ok" => true]];
        }

        if (!is_array($rows)) {
            $rows = [];
        }

        return $this->makeResult($rows);
    }

    /**
     * Fetch the first column of the first row, mirroring DBAL's own fetchOne().
     */
    public function fetchOne(string $sql, array $params = [], array $types = []): mixed
    {
        $rows = $this->fetchAllAssociative($sql, $params, $types);
        $row = $rows[0] ?? null;

        if (!is_array($row) || $row === []) {
            return false;
        }

        return reset($row);
    }

    public function fetchAllAssociative(string $sql, array $params = [], array $types = []): array
    {
        $this->queries[] = $sql;
        $this->lastFetchAllParams = $params;
        $this->lastFetchAllTypes = $types;
        $this->fetchAllLog[] = [
            'sql'    => $sql,
            'params' => $params,
            'types'  => $types,
        ];

        // Lets a test exercise a degradation path -- a query against a column an
        // unmigrated installation does not have, for instance. The statement is
        // still logged above, so the assertion can see what was attempted.
        if ($this->throwOnceOnFetchAll) {
            $this->throwOnceOnFetchAll = false;

            throw new \RuntimeException('simulated query failure');
        }

        $scripted = $this->scriptedRows($sql);
        if ($scripted !== null) {
            return $scripted;
        }

        // Every table of the stub database is InnoDB unless a test scripts
        // otherwise (queryResultsByPattern is consulted first).
        if (str_contains($sql, 'information_schema.TABLES') && isset($params['names']) && is_array($params['names'])) {
            return array_map(static fn ($name): array => ['TABLE_NAME' => (string) $name, 'ENGINE' => 'InnoDB'], $params['names']);
        }

        if (!empty(Database::$mockResults)) {
            $rows = array_shift(Database::$mockResults);

            return is_array($rows) ? $rows : [];
        }

        if (!empty($this->fetchAllResults)) {
            return array_shift($this->fetchAllResults);
        }

        return [];
    }

    public function fetchAssociative(string $sql, array $params = [], array $types = []): array|false
    {
        $this->queries[] = $sql;
        $this->lastFetchAssociativeParams = $params;
        $this->lastFetchAssociativeTypes = $types;
        $this->fetchAssociativeLog[] = [
            'sql'    => $sql,
            'params' => $params,
            'types'  => $types,
        ];

        $scripted = $this->scriptedRows($sql);
        if ($scripted !== null) {
            return $scripted[0] ?? false;
        }

        $accountsTable = Database::prefix('accounts');

        if (preg_match('/SELECT\s+prefs\s*,\s*emailaddress\s+FROM\s+' . preg_quote($accountsTable, '/') . '\s+WHERE\s+acctid\s*=\s*:acctid/i', $sql)) {
            global $accounts_table;
            $acctid = (int) ($params['acctid'] ?? 0);
            $row = $accounts_table[$acctid] ?? [];

            return [
                'prefs' => $row['prefs'] ?? '',
                'emailaddress' => $row['emailaddress'] ?? '',
            ];
        }

        if (preg_match('/SELECT\s+name\s+FROM\s+' . preg_quote($accountsTable, '/') . '\s+WHERE\s+acctid\s*=\s*:acctid/i', $sql)) {
            global $accounts_table;
            $acctid = (int) ($params['acctid'] ?? 0);
            $row = $accounts_table[$acctid] ?? [];

            return ['name' => $row['name'] ?? ''];
        }

        // One message with its sender joined on, which is what the mail read
        // view opens with -- Mail::getMessage(). Answered from $mail_table and
        // $accounts_table so a test seeds rows rather than queueing results
        // positionally: the read view issues four queries, and a queue makes
        // the test depend on the order they happen to be issued in.
        //
        // Answers only when the message is actually seeded. Falling through
        // otherwise leaves the generic queue below to serve every existing
        // caller exactly as before, and lets a test seed "no such message" by
        // simply not seeding it.
        $mailTableName = preg_quote(Database::prefix('mail'), '/');
        $messagePattern = '/SELECT\s+' . $mailTableName . '\.\*.*FROM\s+' . $mailTableName . '\s+LEFT\s+JOIN/is';
        if (preg_match($messagePattern, $sql)) {
            global $mail_table, $accounts_table;
            $msgto = (int) ($params['msgto'] ?? 0);
            $messageid = (int) ($params['messageid'] ?? 0);

            foreach ((array) $mail_table as $row) {
                if ((int) ($row['msgto'] ?? 0) !== $msgto || (int) ($row['messageid'] ?? 0) !== $messageid) {
                    continue;
                }

                // The LEFT JOIN, done by hand. A message from the system has
                // msgfrom 0 and no account to join, and the read view keys its
                // whole System branch off exactly that -- so the columns have
                // to be absent rather than empty, the way a real LEFT JOIN
                // leaves them.
                $sender = $accounts_table[(int) ($row['msgfrom'] ?? 0)] ?? null;

                return $row + [
                    'name' => $sender['name'] ?? null,
                    'acctid' => $sender['acctid'] ?? null,
                    'login' => $sender['login'] ?? null,
                ];
            }
        }

        if (!empty($this->fetchAssociativeResults)) {
            $row = array_shift($this->fetchAssociativeResults);

            return is_array($row) ? $row : false;
        }

        if (!empty(Database::$mockResults)) {
            $rows = array_shift(Database::$mockResults);
            if (is_array($rows)) {
                return array_is_list($rows) ? ($rows[0] ?? false) : $rows;
            }
        }

        return false;
    }

    public function executeStatement(string $sql, array $params = [], array $types = []): int
    {
        $this->queries[] = $sql;
        $this->executeStatements[] = [
            'sql'    => $sql,
            'params' => $params,
            'types'  => $types,
        ];
        $this->lastExecuteStatementParams = $params;
        $this->lastExecuteStatementTypes = $types;
        foreach ($this->statementResultsByPattern as $pattern => $result) {
            if (preg_match($pattern, $sql) === 1) {
                return (int) $result;
            }
        }
        if ($this->executeStatementResults !== []) {
            return (int) array_shift($this->executeStatementResults);
        }
        if (preg_match('/^INSERT INTO\s+`?mail`?/i', $sql)) {
            global $mail_table;
            $mail_table ??= [];
            $from   = $params['msgfrom'] ?? ($params[0] ?? 0);
            $to     = $params['msgto'] ?? ($params[1] ?? 0);
            $subject = $params['subject'] ?? ($params[2] ?? '');
            $body    = $params['body'] ?? ($params[3] ?? '');
            $sent    = $params['sent'] ?? ($params[4] ?? '');
            $mail_table[] = [
                'messageid' => count($mail_table) + 1,
                'msgfrom'   => $from,
                'msgto'     => $to,
                'subject'   => $subject,
                'body'      => $body,
                'sent'      => $sent,
                'seen'      => 0,
            ];
            Database::setAffectedRows(1);

            return 1;
        }
        $table = null;
        if (preg_match('/^INSERT INTO\s+`?([^`\s(]+)`?/i', $sql, $matches)) {
            $table = strtolower($matches[1]);
        }

        $isExtended = false;
        if ($table !== null) {
            if (str_ends_with($table, 'settings_extended')) {
                $isExtended = true;
            } elseif (! str_ends_with($table, 'settings')) {
                $table = null;
            }
        }

        if ($table !== null) {
            $setting = $params['setting'] ?? ($params[0] ?? null);
            $value   = $params['value'] ?? ($params[1] ?? null);

            if ($setting === null) {
                return 0;
            }

            if ($isExtended) {
                $target =& Database::$settings_extended_table;
            } else {
                $target =& Database::$settings_table;
            }

            $exists   = array_key_exists($setting, $target);
            $previous = $target[$setting] ?? null;
            $target[$setting] = $value;

            if (! $exists) {
                $affected = 1;
            } elseif ($previous !== $value) {
                $affected = 2;
            } else {
                $affected = 0;
            }

            Database::setAffectedRows($affected);

            return $affected;
        }

        return 1;
    }

    public function delete(string $table, array $criteria, array $types = []): int
    {
        $this->lastDelete = [
            'table'    => $table,
            'criteria' => $criteria,
            'types'    => $types,
        ];

        $conditions = [];
        foreach ($criteria as $column => $_value) {
            $conditions[] = $column . ' = ?';
        }

        $where = $conditions ? implode(' AND ', $conditions) : '1 = 1';
        $this->queries[] = sprintf('DELETE FROM %s WHERE %s', $table, $where);

        return 1;
    }

    public function insert(string $table, array $data, array $types = []): int
    {
        $this->lastInsert = [
            'table' => $table,
            'data'  => $data,
            'types' => $types,
        ];

        $columns      = implode(', ', array_keys($data));
        $placeholders = implode(', ', array_fill(0, count($data), '?'));
        $this->queries[] = sprintf('INSERT INTO %s (%s) VALUES (%s)', $table, $columns, $placeholders);

        return 1;
    }

    public function lastInsertId(): string
    {
        return '1';
    }

    public function quote(string $string): string
    {
        return "'" . addslashes($string) . "'";
    }

    public function createSchemaManager()
    {
        return new class {
            public function tablesExist(array $tables): bool
            {
                return true;
            }
        };
    }

    public function getParams(): array
    {
        return $this->params;
    }

    private bool $inTransaction = false;

    public function beginTransaction(): void
    {
        $this->queries[] = 'START TRANSACTION';
        $this->inTransaction = true;
    }

    public function commit(): void
    {
        $this->queries[] = 'COMMIT';
        $this->inTransaction = false;
    }

    public function rollBack(): void
    {
        $this->queries[] = 'ROLLBACK';
        $this->inTransaction = false;
    }

    public function isTransactionActive(): bool
    {
        return $this->inTransaction;
    }
}

class DoctrineEntityManager
{
    public DoctrineConnection $connection;
    public ?object $entity = null;

    public function __construct(DoctrineConnection $connection)
    {
        $this->connection = $connection;
    }

    public function getConnection(): DoctrineConnection
    {
        return $this->connection;
    }

    public function find(string $class, $id)
    {
        $this->entity = new $class();
        if (method_exists($this->entity, 'setAcctid')) {
            $this->entity->setAcctid($id);
        }
        return $this->entity;
    }

    public function contains(object $entity): bool
    {
        return $this->entity === $entity;
    }

    public function detach(object $entity): void
    {
        if ($this->entity === $entity) {
            $this->entity = null;
        }
        $this->connection->queries[] = 'DETACH ENTITY';
    }

    public function clear(): void
    {
        $this->entity = null;
        $this->connection->queries[] = 'CLEAR ENTITY MANAGER';
    }

    public function flush(): void
    {
        // Simulate persisting the entity's state to a mock storage
        if ($this->entity) {
            if (method_exists($this->entity, 'toArray')) {
                $data = $this->entity->toArray();
            } else {
                $data = get_object_vars($this->entity);
            }
            $this->connection->queries[] = sprintf(
                'PERSIST ENTITY: %s',
                json_encode($data)
            );
        }
    }
}

class DoctrineBootstrap
{
    public static ?DoctrineConnection $conn = null;

    public static function getEntityManager(): DoctrineEntityManager
    {
        if (!self::$conn) {
            self::$conn = new DoctrineConnection();
        }

        return new DoctrineEntityManager(self::$conn);
    }
}

if (!class_exists('Lotgd\\Doctrine\\Bootstrap', false)) {
    class_alias(DoctrineBootstrap::class, 'Lotgd\\Doctrine\\Bootstrap');
}
if (!class_exists('Doctrine\\DBAL\\Connection')) {
    class_alias(DoctrineConnection::class, 'Doctrine\\DBAL\\Connection');
}
if (!class_exists('Doctrine\\DBAL\\Result')) {
    class_alias(DoctrineResult::class, 'Doctrine\\DBAL\\Result');
}
