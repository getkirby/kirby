<?php

namespace Kirby\Database;

use Closure;
use Kirby\Database\Sql\Mysql;
use Kirby\Database\Sql\Sqlite;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Exception\LogicException;
use Kirby\Toolkit\A;
use Kirby\Toolkit\Collection;
use Kirby\Toolkit\Obj;
use Kirby\Toolkit\Str;
use PDO;
use PDOStatement;
use Throwable;

/**
 * A simple database class
 *
 * @copyright Bastian Allgeier
 * @license   https://opensource.org/licenses/MIT
 *
 * @deprecated 6.2.0 Use a dedicated library instead, e.g. `doctrine/dbal`
 */
class Database
{
	/**
	 * A global array of started connections
	 *
	 * @var array<string, Database>
	 */
	public static array $connections = [];

	/**
	 * Available database types with their Sql class and DSN builder
	 *
	 * @var array<string, array{sql: class-string<Sql>, dsn: Closure(array): string}>
	 */
	public static array $types = [];

	/**
	 * The number of affected rows for the last query
	 */
	protected int|null $affected = null;

	/**
	 * Whitelist for column names
	 *
	 * @var array<string, list<string>>
	 */
	protected array $columnWhitelist = [];

	/**
	 * The established connection
	 */
	protected PDO|null $connection = null;

	/**
	 * Database name
	 */
	protected string $database;
	protected string $dsn;

	/**
	 * Set to true to throw exceptions on failed queries
	 */
	protected bool $fail = false;

	/**
	 * The connection id
	 */
	protected string $id;

	/**
	 * The last error
	 */
	protected Throwable|null $lastError = null;

	/**
	 * The last insert id
	 */
	protected int|null $lastId = null;

	/**
	 * The last query
	 */
	protected string|null $lastQuery = null;

	/**
	 * The last result set
	 */
	protected mixed $lastResult = null;

	/**
	 * Optional prefix for table names
	 */
	protected string|null $prefix = null;

	/**
	 * The PDO query statement
	 */
	protected PDOStatement|null $statement = null;

	/**
	 * List of existing tables in the database
	 *
	 * @var array<int, string>|null
	 */
	protected array|null $tables = null;

	/**
	 * An array with all queries which are being made
	 *
	 * @var list<array>
	 */
	protected array $trace = [];

	/**
	 * The database type (mysql, sqlite)
	 */
	protected string $type;

	/**
	 * Creates a new Database instance
	 */
	public function __construct(array $params = [])
	{
		$this->connect($params);
	}

	/**
	 * Magic way to start queries for tables by
	 * using a method named like the table.
	 * I.e. $db->users()->all()
	 */
	public function __call(string $method, mixed $arguments = null): Query
	{
		return $this->table($method);
	}

	/**
	 * Returns the number of affected rows for the last query
	 */
	public function affected(): int|null
	{
		return $this->affected;
	}

	/**
	 * Connects to a database
	 *
	 * @throws InvalidArgumentException
	 */
	public function connect(array $params = []): PDO|null
	{
		$options = [
			'database' => null,
			'type'     => 'mysql',
			'prefix'   => null,
			'user'     => null,
			'password' => null,
			'id'       => uniqid(),
			...$params
		];

		if (isset(static::$types[$options['type']]) === false) {
			throw new InvalidArgumentException(
				message: 'Invalid database type: ' . $options['type']
			);
		}

		// fetch the dsn; the connectors validate their own required params
		$dsn = (static::$types[$options['type']]['dsn'])($options);

		// backstop for connectors registered by plugins, which might not
		// validate; the property below is a plain string
		if ($options['database'] === null) {
			throw new InvalidArgumentException(
				message: 'The ' . $options['type'] . ' connection requires a "database" parameter'
			);
		}

		// try to connect; `PDO::connect()` returns the driver's
		// subclass, e.g. `Pdo\Sqlite` with `createFunction()`
		// TODO: only use `PDO::connect()` once PHP 8.4 is required
		$connection = method_exists(PDO::class, 'connect')
			? PDO::connect($dsn, $options['user'], $options['password'])
			: new PDO($dsn, $options['user'], $options['password']);
		$connection->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		$connection->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);

		// TODO: behavior without this attribute would be preferrable
		// (actual types instead of all strings) but would be a breaking change
		if ($options['type'] === 'sqlite') {
			$connection->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true);
		}

		// only mutate the instance once the connection actually succeeded
		$this->database   = $options['database'];
		$this->type       = $options['type'];
		$this->prefix     = $options['prefix'];
		$this->id         = $options['id'];
		$this->dsn        = $dsn;
		$this->connection = $connection;

		static::$connections[$this->id] = $this;

		return $this->connection;
	}

	/**
	 * Returns the currently active connection
	 */
	public function connection(): PDO|null
	{
		return $this->connection;
	}

	/**
	 * Creates a new table
	 */
	public function createTable(string $table, array $columns = []): bool
	{
		$sql     = $this->sql()->createTable($table, $columns);
		$queries = Str::split($sql['query'], ';');

		foreach ($queries as $query) {
			$query = trim($query);

			if ($this->execute($query, $sql['bindings']) === false) {
				return false;
			}
		}

		// update cache
		if (
			$this->tables !== null &&
			in_array($table, $this->tables, true) !== true
		) {
			$this->tables[] = $table;
		}

		unset($this->columnWhitelist[$table]);

		return true;
	}

	/**
	 * Drops a table
	 */
	public function dropTable(string $table): bool
	{
		$sql = $this->sql()->dropTable($table);

		if ($this->execute($sql['query'], $sql['bindings']) !== true) {
			return false;
		}

		// update cache
		$key = array_search($table, $this->tables ?? []);

		if ($key !== false) {
			unset($this->tables[$key]);
		}

		unset($this->columnWhitelist[$table]);

		return true;
	}

	/**
	 * Escapes a value to be used for a safe query
	 * NOTE: Prepared statements using bound parameters are more secure and solid
	 */
	public function escape(string $value): string
	{
		return substr($this->connection()->quote($value), 1, -1);
	}

	/**
	 * Executes a sql query, which is expected
	 * to not return a set of results
	 */
	public function execute(string $query, array $bindings = []): bool
	{
		return $this->lastResult = $this->hit($query, $bindings);
	}

	/**
	 * Sets the exception mode
	 *
	 * @return $this
	 */
	public function fail(bool $fail = true): static
	{
		$this->fail = $fail;
		return $this;
	}

	/**
	 * Private method to execute database queries.
	 * This is used by the query() and execute() methods
	 */
	protected function hit(string $query, array $bindings = []): bool
	{
		// try to prepare and execute the sql
		try {
			$this->statement = $this->connection->prepare($query);

			// bind parameters to statement
			foreach ($bindings as $parameter => $value) {
				// positional parameters start at 1
				if (is_int($parameter) === true) {
					$parameter++;
				}

				$type = match (gettype($value)) {
					'integer' => PDO::PARAM_INT,
					'boolean' => PDO::PARAM_BOOL,
					'NULL'    => PDO::PARAM_NULL,
					default   => PDO::PARAM_STR
				};

				$this->statement->bindValue($parameter, $value, $type);
			}

			$this->statement->execute();

			$this->affected  = $this->statement->rowCount();
			$this->lastError = null;

			if (Str::startsWith($query, 'insert ', true) === true) {
				$lastId = $this->connection->lastInsertId();

				if ($lastId === false) {
					$this->lastId = null;
				} elseif (is_numeric($lastId) === true) {
					$this->lastId = (int)$lastId;
				} else {
					// @codeCoverageIgnoreStart
					throw new LogicException(
						message: 'Database::lastId() only supports integer primary keys, got "' . $lastId . '"'
					);
					// @codeCoverageIgnoreEnd
				}
			} else {
				$this->lastId = null;
			}

			// store the final sql to add it to the trace later
			$this->lastQuery = $this->statement->queryString;

		} catch (Throwable $e) {
			// store the error
			$this->affected  = 0;
			$this->lastError = $e;
			$this->lastId    = null;
			$this->lastQuery = $query;

			// only throw the extension if failing is allowed
			if ($this->fail === true) {
				throw $e;
			}
		}

		// add a new entry to the singleton trace array
		$this->trace([
			'query'    => $this->lastQuery,
			'bindings' => $bindings,
			'error'    => $this->lastError
		]);

		// return true or false on success or failure
		return $this->lastError === null;
	}

	/**
	 * Returns one of the started instances
	 */
	public static function instance(string|null $id = null): static|null
	{
		if ($id === null) {
			return A::last(static::$connections);
		}

		return static::$connections[$id] ?? null;
	}

	/**
	 * Returns all started instances
	 *
	 * @return array<string, Database>
	 */
	public static function instances(): array
	{
		return static::$connections;
	}

	/**
	 * Returns the last db error
	 */
	public function lastError(): Throwable|null
	{
		return $this->lastError;
	}

	/**
	 * Returns the last id if available
	 */
	public function lastId(): int|null
	{
		return $this->lastId;
	}

	/**
	 * Returns the last query
	 */
	public function lastQuery(): string|null
	{
		return $this->lastQuery;
	}

	/**
	 * Returns the last set of results
	 */
	public function lastResult()
	{
		return $this->lastResult;
	}

	/**
	 * Returns the name of the database
	 */
	public function name(): string|null
	{
		return $this->database;
	}

	/**
	 * Returns the used table name prefix
	 */
	public function prefix(): string|null
	{
		return $this->prefix;
	}

	/**
	 * Executes a sql query, which is expected to return a set of results
	 */
	public function query(
		string $query,
		array $bindings = [],
		array $params = []
	) {
		$options = [
			'flag'     => null,
			'method'   => 'fetchAll',
			'fetch'    => Obj::class,
			'iterator' => Collection::class,
			...$params
		];

		if ($this->hit($query, $bindings) === false) {
			return false;
		}

		// define the default flag for the fetch method
		if (
			$options['fetch'] instanceof Closure ||
			$options['fetch'] === 'array'
		) {
			$flags = PDO::FETCH_ASSOC;
		} else {
			$flags = PDO::FETCH_CLASS | PDO::FETCH_PROPS_LATE;
		}

		// add optional flags
		if (empty($options['flag']) === false) {
			$flags |= $options['flag'];
		}

		// set the fetch mode
		if (
			$options['fetch'] instanceof Closure ||
			$options['fetch'] === 'array'
		) {
			$this->statement->setFetchMode($flags);
		} else {
			$this->statement->setFetchMode($flags, $options['fetch']);
		}

		// fetch that stuff
		$results = $this->statement->{$options['method']}();

		// apply the fetch closure to all results if given
		if ($options['fetch'] instanceof Closure) {
			if ($options['method'] === 'fetchAll') {
				// fetching multiple records
				foreach ($results as $key => $result) {
					$results[$key] = $options['fetch']($result, $key);
				}
			} elseif ($options['method'] === 'fetch' && $results !== false) {
				// fetching a single record
				$results = $options['fetch']($results, null);
			}
		}

		if ($options['iterator'] === 'array') {
			return $this->lastResult = $results;
		}

		return $this->lastResult = new $options['iterator']($results);
	}

	/**
	 * Returns the correct Sql generator instance
	 * for the type of database
	 */
	public function sql(): Sql
	{
		$className = static::$types[$this->type]['sql'];
		return new $className($this);
	}

	/**
	 * Sets the current table, which should be queried. Returns a
	 * Query object, which can be used to build a full query
	 * for that table
	 */
	public function table(string $table): Query
	{
		return new Query($this, $this->prefix() . $table);
	}

	/**
	 * Adds a value to the db trace and also
	 * returns the entire trace if nothing is specified
	 *
	 * @return list<array>
	 */
	public function trace(array|null $data = null): array
	{
		// return the full trace
		if ($data === null) {
			return $this->trace;
		}

		// add a new entry to the trace
		$this->trace[] = $data;

		return $this->trace;
	}

	/**
	 * Returns the used database type
	 */
	public function type(): string
	{
		return $this->type;
	}

	/**
	 * Checks if a column exists in a specified table
	 *
	 * @throws \PDOException if the tables or columns cannot be listed
	 */
	public function validateColumn(string $table, string $column): bool
	{
		if (isset($this->columnWhitelist[$table]) === false) {
			if ($this->validateTable($table) === false) {
				$this->columnWhitelist[$table] = [];
				return false;
			}

			// Get the column whitelist from the database
			$sql     = $this->sql()->columns($table);
			$results = $this->query($sql['query'], $sql['bindings']);

			// a failed lookup doesn't mean the column is missing
			if ($this->lastError !== null) {
				throw $this->lastError;
			}

			$this->columnWhitelist[$table] = $results->pluck('name');
		}

		return in_array($column, $this->columnWhitelist[$table], true) === true;
	}

	/**
	 * Checks if a table exists in the current database
	 *
	 * @throws \PDOException if the tables cannot be listed
	 */
	public function validateTable(string $table): bool
	{
		if ($this->tables === null) {
			// Get the list of tables from the database
			$sql     = $this->sql()->tables();
			$results = $this->query($sql['query'], $sql['bindings']);

			// a failed lookup doesn't mean the table is missing
			if ($this->lastError !== null) {
				throw $this->lastError;
			}

			$this->tables = $results->pluck('name');
		}

		return in_array($table, $this->tables, true) === true;
	}
}

/**
 * MySQL database connector
 */
Database::$types['mysql'] = [
	'sql' => Mysql::class,
	'dsn' => function (array $params): string {
		if (
			isset($params['host']) === false &&
			isset($params['socket']) === false
		) {
			throw new InvalidArgumentException(
				message: 'The mysql connection requires either a "host" or a "socket" parameter'
			);
		}

		if (isset($params['database']) === false) {
			throw new InvalidArgumentException(
				message: 'The mysql connection requires a "database" parameter'
			);
		}

		$parts = [];

		if (empty($params['host']) === false) {
			$parts[] = 'host=' . $params['host'];
		}

		if (empty($params['port']) === false) {
			$parts[] = 'port=' . $params['port'];
		}

		if (empty($params['socket']) === false) {
			$parts[] = 'unix_socket=' . $params['socket'];
		}

		if (empty($params['database']) === false) {
			$parts[] = 'dbname=' . $params['database'];
		}

		$parts[] = 'charset=' . ($params['charset'] ?? 'utf8mb4');

		return 'mysql:' . implode(';', $parts);
	}
];

/**
 * SQLite database connector
 */
Database::$types['sqlite'] = [
	'sql' => Sqlite::class,
	'dsn' => function (array $params): string {
		if (isset($params['database']) === false) {
			throw new InvalidArgumentException(
				message: 'The sqlite connection requires a "database" parameter'
			);
		}

		return 'sqlite:' . $params['database'];
	}
];
