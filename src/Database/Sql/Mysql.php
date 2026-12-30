<?php

namespace Kirby\Database\Sql;

use Kirby\Database\Sql;

/**
 * MySQL query builder
 *
 * @copyright Bastian Allgeier
 * @license   https://opensource.org/licenses/MIT
 *
 * @deprecated 6.1.0 Use a dedicated library instead, e.g. `doctrine/dbal`
 */
class Mysql extends Sql
{
	/**
	 * Returns a query to list the columns of a specified table;
	 * the query needs to return rows with a column `name`
	 */
	public function columns(string $table): array
	{
		$databaseBinding = $this->bindingName('database');
		$tableBinding    = $this->bindingName('table');

		$query  = 'SELECT COLUMN_NAME AS name FROM INFORMATION_SCHEMA.COLUMNS ';
		$query .= 'WHERE TABLE_SCHEMA = ' . $databaseBinding . ' AND TABLE_NAME = ' . $tableBinding;

		return [
			'query'    => $query,
			'bindings' => [
				$databaseBinding => $this->database->name(),
				$tableBinding    => $table,
			]
		];
	}

	/**
	 * Returns a query to list the tables of the current database;
	 * the query needs to return rows with a column `name`
	 */
	public function tables(): array
	{
		$binding = $this->bindingName('database');

		return [
			'query'    => 'SELECT TABLE_NAME AS name FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = ' . $binding,
			'bindings' => [
				$binding => $this->database->name()
			]
		];
	}
}
