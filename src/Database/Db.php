<?php

namespace Kirby\Database;

use Kirby\Exception\InvalidArgumentException;
use Kirby\Toolkit\Config;

/**
 * Database shortcuts
 *
 * @copyright Bastian Allgeier
 * @license   https://opensource.org/licenses/MIT
 *
 * @deprecated 6.1.0 Use a dedicated library instead, e.g. `doctrine/dbal`
 */
class Db
{
	/**
	 * The singleton Database object
	 */
	public static Database|null $connection = null;

	/**
	 * Query shortcuts
	 *
	 * @var array<string, \Closure>
	 */
	public static array $queries = [];

	/**
	 * Magic calls for other static Db methods are
	 * redirected to either a predefined query or
	 * the respective method of the Database object
	 *
	 * @throws InvalidArgumentException
	 */
	public static function __callStatic(string $method, $arguments)
	{
		if (isset(static::$queries[$method]) === true) {
			return (static::$queries[$method])(...$arguments);
		}

		if (
			static::$connection !== null &&
			method_exists(static::$connection, $method) === true
		) {
			return call_user_func_array([static::$connection, $method], $arguments);
		}

		throw new InvalidArgumentException(
			message: 'Invalid static Db method: ' . $method
		);
	}

	/**
	 * (Re)connect the database
	 *
	 * @param $params Connection params; without them, the current connection
	 *               is returned or a new one is created from the `db.*` options
	 */
	public static function connect(array|null $params = null): Database
	{
		if ($params === null && static::$connection !== null) {
			return static::$connection;
		}

		// try to connect with the default
		// connection settings if no params are set
		$params ??= [
			'type'     => Config::get('db.type', 'mysql'),
			'host'     => Config::get('db.host', 'localhost'),
			'user'     => Config::get('db.user', 'root'),
			'password' => Config::get('db.password', ''),
			'database' => Config::get('db.database', ''),
			'prefix'   => Config::get('db.prefix', ''),
			'port'     => Config::get('db.port', ''),
			'charset'  => Config::get('db.charset')
		];

		return static::$connection = new Database($params);
	}

	/**
	 * Returns the current database connection
	 */
	public static function connection(): Database|null
	{
		return static::$connection;
	}

	/**
	 * Executes a raw SQL query which expects
	 * no set of results (i.e. update, insert, delete)
	 */
	public static function execute(string $query, array $bindings = []): bool
	{
		$db = static::connect();
		return $db->execute($query, $bindings);
	}

	/**
	 * Executes a raw SQL query which expects a set of results
	 */
	public static function query(string $query, array $bindings = [], array $params = [])
	{
		$db = static::connect();
		return $db->query($query, $bindings, $params);
	}

	/**
	 * Sets the current table which should be queried. Returns a
	 * Query object, which can be used to build a full query for
	 * that table.
	 */
	public static function table(string $table): Query
	{
		$db = static::connect();
		return $db->table($table);
	}
}

// @codeCoverageIgnoreStart

/**
 * Shortcut for SELECT clauses
 *
 * @param $table The name of the table which should be queried
 * @param $columns Either a string with columns or an array of column names
 * @param $where The WHERE clause; can be a string or an array
 */
Db::$queries['select'] = function (
	string $table,
	mixed $columns = '*',
	mixed $where = null,
	string|null $order = null,
	int $offset = 0,
	int|null $limit = null
) {
	return Db::table($table)
		->select($columns)
		->where($where)
		->order($order)
		->offset($offset)
		->limit($limit)
		->all();
};

/**
 * Shortcut for selecting a single row in a table
 *
 * @param $table The name of the table which should be queried
 * @param $columns Either a string with columns or an array of column names
 * @param $where The WHERE clause; can be a string or an array
 */
Db::$queries['first'] = Db::$queries['row'] = Db::$queries['one'] = function (
	string $table,
	mixed $columns = '*',
	mixed $where = null,
	string|null $order = null
) {
	return Db::table($table)
		->select($columns)
		->where($where)
		->order($order)
		->first();
};

/**
 * Returns only values from a single column
 *
 * @param $table The name of the table which should be queried
 * @param $column The name of the column to select from
 * @param $where The WHERE clause; can be a string or an array
 */
Db::$queries['column'] = function (
	string $table,
	string $column,
	mixed $where = null,
	string|null $order = null,
	int $offset = 0,
	int|null $limit = null
) {
	return Db::table($table)
		->where($where)
		->order($order)
		->offset($offset)
		->limit($limit)
		->column($column);
};

/**
 * Shortcut for inserting a new row into a table
 *
 * @param $table The name of the table which should be queried
 * @param $values An array of values which should be inserted
 * @return mixed Returns the last inserted id on success or false
 */
Db::$queries['insert'] = function (string $table, array $values): mixed {
	return Db::table($table)->insert($values);
};

/**
 * Shortcut for updating a row in a table
 *
 * @param $table The name of the table which should be queried
 * @param $values An array of values which should be updated
 * @param $where An optional WHERE clause
 */
Db::$queries['update'] = function (
	string $table,
	array $values,
	mixed $where = null
): bool|array {
	return Db::table($table)->where($where)->update($values);
};

/**
 * Shortcut for deleting rows in a table
 *
 * @param $table The name of the table which should be queried
 * @param $where An optional WHERE clause
 */
Db::$queries['delete'] = function (string $table, mixed $where = null): bool|array {
	return Db::table($table)->where($where)->delete();
};

/**
 * Shortcut for counting rows in a table
 *
 * @param $table The name of the table which should be queried
 * @param $where An optional WHERE clause
 */
Db::$queries['count'] = function (string $table, mixed $where = null): int {
	return Db::table($table)->where($where)->count();
};

/**
 * Shortcut for calculating the minimum value in a column
 *
 * @param $table The name of the table which should be queried
 * @param $column The name of the column of which the minimum should be calculated
 * @param $where An optional WHERE clause
 */
Db::$queries['min'] = function (
	string $table,
	string $column,
	mixed $where = null
): float {
	return Db::table($table)->where($where)->min($column);
};

/**
 * Shortcut for calculating the maximum value in a column
 *
 * @param $table The name of the table which should be queried
 * @param $column The name of the column of which the maximum should be calculated
 * @param $where An optional WHERE clause
 */
Db::$queries['max'] = function (
	string $table,
	string $column,
	mixed $where = null
): float {
	return Db::table($table)->where($where)->max($column);
};

/**
 * Shortcut for calculating the average value in a column
 *
 * @param $table The name of the table which should be queried
 * @param $column The name of the column of which the average should be calculated
 * @param $where An optional WHERE clause
 */
Db::$queries['avg'] = function (
	string $table,
	string $column,
	mixed $where = null
): float {
	return Db::table($table)->where($where)->avg($column);
};

/**
 * Shortcut for calculating the sum of all values in a column
 *
 * @param $table The name of the table which should be queried
 * @param $column The name of the column of which the sum should be calculated
 * @param $where An optional WHERE clause
 */
Db::$queries['sum'] = function (
	string $table,
	string $column,
	mixed $where = null
): float {
	return Db::table($table)->where($where)->sum($column);
};

// @codeCoverageIgnoreEnd
