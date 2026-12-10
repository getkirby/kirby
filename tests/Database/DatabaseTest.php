<?php

namespace Kirby\Database;

use Kirby\Database\Sql\Sqlite;
use Kirby\Exception\InvalidArgumentException;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Database::class)]
class DatabaseTest extends TestCase
{
	public const TMP = KIRBY_TMP_DIR . '/Database.Database';

	protected function setUp(): void
	{
		$this->database = new Database([
			'database' => ':memory:',
			'type'     => 'sqlite'
		]);

		// create a dummy user table which we can use for our tests
		$this->database->execute('
            CREATE TABLE "users" (
            "id" INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL UNIQUE,
            "username" TEXT UNIQUE ON CONFLICT FAIL NOT NULL,
            "fname" TEXT,
            "lname" TEXT,
            "password" TEXT NOT NULL,
            "email" TEXT NOT NULL
            );
        ');

		// insert some silly dummy data
		$this->database->table('users')->insert([
			'username' => 'john',
			'fname'    => 'John',
			'lname'    => 'Lennon',
			'email'    => 'john@test.com',
			'password' => 'beatles'
		]);

		$this->database->table('users')->insert([
			'username' => 'paul',
			'fname'    => 'Paul',
			'lname'    => 'McCartney',
			'email'    => 'paul@test.com',
			'password' => 'beatles'
		]);

		$this->database->table('users')->insert([
			'username' => 'george',
			'fname'    => 'George',
			'lname'    => 'Harrison',
			'email'    => 'george@test.com',
			'password' => 'beatles'
		]);
	}

	protected function tearDown(): void
	{
		Database::$connections = [];
		$this->tearDownTmp();
	}

	public function testAffected(): void
	{
		$this->database->table('users')->delete();
		$this->assertSame(3, $this->database->affected());
	}

	public function testConnect(): void
	{
		$db = new Database([
			'database' => ':memory:',
			'type'     => 'sqlite'
		]);

		$this->assertInstanceOf(Database::class, $db);
		$this->expectException(InvalidArgumentException::class);

		new Database([
			'database' => ':memory:',
			'type'     => 'nonexisting'
		]);
	}

	public function testConnectConnection(): void
	{
		$this->assertInstanceOf(PDO::class, $this->database->connection());
	}

	public function testConnectConnectionDriverClass(): void
	{
		// driver-specific methods like `createFunction()`
		// are only available on the driver's subclass
		// TODO: only expect `Pdo\Sqlite` once PHP 8.4 is required
		$expected = PHP_VERSION_ID >= 80400 ? 'Pdo\Sqlite' : PDO::class;
		$this->assertSame($expected, $this->database->connection()::class);
	}

	public function testConnectFailureKeepsState(): void
	{
		$db         = new Database(['database' => ':memory:', 'type' => 'sqlite']);
		$connection = $db->connection();

		try {
			// valid options, but PDO itself cannot open this
			$db->connect([
				'type'     => 'sqlite',
				'database' => '/definitely/not/a/directory/test.sqlite',
				'prefix'   => 'zz_'
			]);
			$this->fail('Expected the connection to fail');
		} catch (PDOException) {
			// expected
		}

		$this->assertSame(':memory:', $db->name());
		$this->assertNull($db->prefix());
		$this->assertSame($connection, $db->connection());
	}

	public function testConnectIncompleteOptions(): void
	{
		$db         = new Database(['database' => ':memory:', 'type' => 'sqlite']);
		$connection = $db->connection();

		try {
			// incomplete options (here: no database)
			$db->connect(['type' => 'sqlite']);
			$this->fail('Expected an exception for incomplete options');
		} catch (InvalidArgumentException $e) {
			$this->assertStringContainsString('requires a "database" parameter', $e->getMessage());
		}

		// the failed connect must not have touched the instance
		$this->assertSame('sqlite', $db->type());
		$this->assertSame(':memory:', $db->name());
		$this->assertSame($connection, $db->connection());
	}

	public function testConnectTypeWithoutValidation(): void
	{
		// plugins can register a type whose connector
		// doesn't validate the required params itself
		Database::$types['memory'] = [
			'sql' => Sqlite::class,
			'dsn' => fn (array $params): string => 'sqlite::memory:'
		];

		try {
			new Database(['type' => 'memory']);
			$this->fail('Expected an exception for the missing database param');
		} catch (InvalidArgumentException $e) {
			$this->assertSame(
				'The memory connection requires a "database" parameter',
				$e->getMessage()
			);
		} finally {
			unset(Database::$types['memory']);
		}
	}

	public function testCreateTable(): void
	{
		$this->assertFalse($this->database->createTable('test'));
		$this->assertTrue($this->database->createTable('test', [
			'id' => [
				'type' => 'int',
				'primary' => true
			]
		]));
	}

	public function testCreateTableWithUnloadedTables(): void
	{
		$database = new Database([
			'database' => ':memory:',
			'type'     => 'sqlite'
		]);

		$database->execute('CREATE TABLE "users" ("id" INTEGER PRIMARY KEY)');

		$this->assertTrue($database->createTable('posts', [
			'id' => [
				'type' => 'int'
			]
		]));

		$this->assertTrue($database->validateTable('users'));
		$this->assertTrue($database->validateTable('posts'));
	}

	public function testDropAndRecreateTable(): void
	{
		$this->assertTrue($this->database->createTable('posts', [
			'id' => [
				'type' => 'int'
			],
			'title' => [
				'type' => 'varchar'
			]
		]));
		$this->assertTrue($this->database->validateColumn('posts', 'title'));

		$this->assertTrue($this->database->dropTable('posts'));
		$this->assertFalse($this->database->validateColumn('posts', 'title'));

		$this->assertTrue($this->database->createTable('posts', [
			'id' => [
				'type' => 'int'
			],
			'headline' => [
				'type' => 'varchar'
			]
		]));
		$this->assertTrue($this->database->validateColumn('posts', 'headline'));
		$this->assertFalse($this->database->validateColumn('posts', 'title'));
	}

	public function testDropTable(): void
	{
		$this->assertTrue($this->database->dropTable('users'));

		$this->expectException(InvalidArgumentException::class);
		$this->database->fail()->dropTable('nonexisting');
	}

	public function testEscape(): void
	{
		$this->assertSame("sql''inject", $this->database->escape("sql'inject"));
	}

	public function testFail(): void
	{
		$this->expectException(PDOException::class);

		$this->database
			->fail()
			->table('users')->select('nonexisting')->all();
	}

	public function testInstance(): void
	{
		$this->assertSame($this->database, Database::instance());
	}

	public function testInstanceById(): void
	{
		$database = new Database([
			'database' => ':memory:',
			'type'     => 'sqlite',
			'id'       => 'custom'
		]);

		$this->assertSame($database, Database::instance('custom'));
		$this->assertNull(Database::instance('missing'));
	}

	public function testInstances(): void
	{
		// create another instance
		$secondInstance = new Database([
			'database' => ':memory:',
			'type'     => 'sqlite'
		]);

		$this->assertSame([
			$this->database,
			$secondInstance
		], array_values(Database::instances()));
	}

	public function testLastError(): void
	{
		$this->assertNull($this->database->lastError());
		$this->database->table('users')->select('nonexisting')->all();
		$this->assertInstanceOf(PDOException::class, $this->database->lastError());
	}

	public function testLastId(): void
	{
		$id = $this->database->table('users')->insert([
			'username' => 'ringo',
			'fname'    => 'Ringo',
			'lname'    => 'Starr',
			'email'    => 'ringo@test.com',
			'password' => 'beatles'
		]);

		$this->assertSame(4, $id);
		$this->assertSame($id, $this->database->lastId());
	}

	public function testLastQuery(): void
	{
		$this->database->users()->all();
		$this->assertSame('SELECT * FROM "users"', $this->database->lastQuery());
	}

	public function testLastQueryAndResultWithoutQuery(): void
	{
		$database = new Database([
			'database' => ':memory:',
			'type'     => 'sqlite'
		]);

		$this->assertNull($database->lastQuery());
		$this->assertNull($database->lastResult());
	}

	public function testLastResult(): void
	{
		$result = $this->database->table('users')->select('*')->all();
		$this->assertSame($result, $this->database->lastResult());
	}

	public function testMagicCall(): void
	{
		$this->assertCount(3, $this->database->users()->all());
	}

	public function testMysqlConnector(): void
	{
		$dsn = Database::$types['mysql']['dsn'];
		$this->assertInstanceOf('Closure', $dsn);

		// valid
		$connectionString = $dsn([
			'host' => 'localhost',
			'database' => 'kirby',
			'charset' => 'iso-8859-1',
			'socket' => '/tmp/mysql.sock',
			'port' => 3306,
		]);

		$expected = 'mysql:host=localhost;port=3306;unix_socket=/tmp/mysql.sock;dbname=kirby;charset=iso-8859-1';
		$this->assertSame($expected, $connectionString);
	}

	public function testMysqlConnectorNoDatabase(): void
	{
		$dsn = Database::$types['mysql']['dsn'];

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The mysql connection requires a "database" parameter');

		$dsn(['host' => 'localhost']);
	}

	public function testMysqlConnectorNoSocketHost(): void
	{
		$dsn = Database::$types['mysql']['dsn'];

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The mysql connection requires either a "host" or a "socket" parameter');

		$dsn([]);
	}

	public function testName(): void
	{
		$this->assertSame(':memory:', $this->database->name());
	}

	public function testPrefixAndSql(): void
	{
		$database = new Database([
			'database' => ':memory:',
			'type'     => 'sqlite',
			'prefix'   => 'kirby_'
		]);

		$database->execute('CREATE TABLE "kirby_users" ("id" INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL UNIQUE)');

		$this->assertSame('kirby_', $database->prefix());
		$this->assertInstanceOf(Sqlite::class, $database->sql());
		$this->assertSame(
			'SELECT * FROM "kirby_users"',
			$database->table('users')->build('select')['query']
		);
	}

	public function testQueryWithArrayResultsAndTrace(): void
	{
		$result = $this->database->query(
			'SELECT * FROM users WHERE username = :username',
			['username' => 'john'],
			[
				'fetch'    => 'array',
				'iterator' => 'array'
			]
		);

		$this->assertSame('john', $result[0]['username']);
		$this->assertSame($result, $this->database->lastResult());

		$trace = $this->database->trace();
		$this->assertSame('SELECT * FROM users WHERE username = :username', $trace[array_key_last($trace)]['query']);
		$this->assertSame(['username' => 'john'], $trace[array_key_last($trace)]['bindings']);
		$this->assertNull($trace[array_key_last($trace)]['error']);
	}

	public function testQueryWithFetchClosureForSingleResult(): void
	{
		$result = $this->database->query(
			'SELECT * FROM users WHERE username = :username',
			['username' => 'john'],
			[
				'method'   => 'fetch',
				'fetch'    => fn (array $row) => $row['fname'] . ' ' . $row['lname'],
				'iterator' => 'array'
			]
		);

		$this->assertSame('John Lennon', $result);

		$result = $this->database->query(
			'SELECT * FROM users WHERE username = :username',
			['username' => 'nobody'],
			[
				'method'   => 'fetch',
				'fetch'    => fn (array $row) => $row['fname'] . ' ' . $row['lname'],
				'iterator' => 'array'
			]
		);

		$this->assertFalse($result);
	}

	public function testSqliteConnector(): void
	{
		$dsn = Database::$types['sqlite']['dsn'];
		$this->assertInstanceOf('Closure', $dsn);

		// valid
		$connectionString = $dsn([
			'database' => 'kirby'
		]);

		$this->assertSame('sqlite:kirby', $connectionString);

		// no database
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The sqlite connection requires a "database" parameter');

		$dsn([]);
	}

	public function testType(): void
	{
		$this->assertSame('sqlite', $this->database->type());
	}

	public function testValidateColumnAndTableCaches(): void
	{
		$this->assertTrue($this->database->validateColumn('users', 'username'));
		$this->assertFalse($this->database->validateColumn('missing', 'username'));

		$this->assertTrue($this->database->createTable('accounts', [
			'id' => [
				'type' => 'int'
			],
			'email' => [
				'type' => 'varchar'
			]
		]));
		$this->assertTrue($this->database->validateTable('accounts'));
		$this->assertTrue($this->database->validateColumn('accounts', 'email'));
		$this->assertTrue($this->database->dropTable('accounts'));
		$this->assertFalse($this->database->validateTable('accounts'));
	}

	public function testValidateTable(): void
	{
		$this->database->validateTable('users');
		$this->assertTrue($this->database->dropTable('users'));
	}

	public function testValidateWhenLocked(): void
	{
		$this->setUpTmp();

		$file     = static::TMP . '/locked.sqlite';
		$database = new Database([
			'database' => $file,
			'type'     => 'sqlite'
		]);

		$database->execute('CREATE TABLE "users" ("id" INTEGER PRIMARY KEY)');
		$database->execute('CREATE TABLE "posts" ("id" INTEGER PRIMARY KEY)');

		// fail right away instead of waiting for the lock
		$database->connection()->setAttribute(PDO::ATTR_TIMEOUT, 0);

		$lock = new PDO('sqlite:' . $file);

		// tables lookup
		$lock->exec('BEGIN EXCLUSIVE');

		try {
			$database->validateColumn('users', 'id');
			$this->fail('Expected an exception for the locked database');
		} catch (PDOException $e) {
			$this->assertStringContainsString('database is locked', $e->getMessage());
		}

		$lock->exec('ROLLBACK');

		// nothing was cached while locked
		$this->assertTrue($database->validateColumn('users', 'id'));

		// columns lookup
		$lock->exec('BEGIN EXCLUSIVE');

		try {
			$database->validateColumn('posts', 'id');
			$this->fail('Expected an exception for the locked database');
		} catch (PDOException $e) {
			$this->assertStringContainsString('database is locked', $e->getMessage());
		}

		$lock->exec('ROLLBACK');

		$this->assertTrue($database->validateColumn('posts', 'id'));
	}
}
