<?php

namespace Kirby;

use Closure;
use Kirby\Cms\App;
use Kirby\Cms\Core;
use Kirby\Cms\File;
use Kirby\Cms\Page;
use Kirby\Cms\Site;
use Kirby\Cms\User;
use Kirby\Data\Data;
use Kirby\Filesystem\Dir;
use Kirby\Toolkit\I18n;
use Kirby\Toolkit\Locale;
use Kirby\Toolkit\Str;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\TestCase as BaseTestCase;
use ReflectionClass;
use ReflectionProperty;

abstract class TestCase extends BaseTestCase
{
	protected int $activeErrorHandlers = 0;
	protected App $app;

	/**
	 * Static properties and their values before the test
	 */
	private array $staticProps = [];

	#[Before]
	final protected function setUpApp(): void
	{
		// after the hooks with higher priority have
		// set the defaults that the app picks up
		App::destroy();

		$this->app = new App();
	}

	#[Before(priority: 1)]
	final protected function setUpI18n(): void
	{
		Locale::set('C');

		Str::$language      = [];
		I18n::$translations = [];
		I18n::$locale       = 'en';
		I18n::$fallback     = 'en';
		I18n::$load         = fn (string $locale): array => Data::read(
			dirname(__DIR__) . '/i18n/translations/' . basename($locale) . '.json',
			fail: false
		);
	}

	#[Before(priority: 2)]
	final protected function setUpStaticProps(): void
	{
		// shared by all test classes,
		// as they inherit this final method
		static $props = [];
		static $count = 0;

		$classes = get_declared_classes();

		// only reflect the classes declared since the last test,
		// e.g. by a test file just loaded
		foreach (array_slice($classes, $count) as $class) {
			$reflection = new ReflectionClass($class);
			$file       = $reflection->getFileName();

			if (
				$file === false ||
				(
					str_starts_with($file, KIRBY_DIR . '/src/') === false &&
					str_starts_with($file, KIRBY_DIR . '/tests/') === false
				)
			) {
				continue;
			}

			foreach ($reflection->getProperties(ReflectionProperty::IS_STATIC) as $property) {
				if ($property->getDeclaringClass()->getName() === $class) {
					$props[] = $property;
				}
			}
		}

		$count = count($classes);

		// before the other hooks change any of them
		foreach ($props as $property) {
			if ($property->isInitialized() === true) {
				$this->staticProps[] = [$property, $property->getValue()];
			}
		}
	}

	#[Before(priority: 1)]
	final protected function setUpTmp(): void
	{
		// apps without an explicit index root use the test's tmp folder
		Core::$indexRoot = static::tmp();
	}

	#[After]
	final protected function tearDownApp(): void
	{
		// sessions in write mode would commit into
		// the removed tmp folder on shutdown
		foreach ([$this->app, App::instance(lazy: true)] as $app) {
			if ($app === null) {
				continue;
			}

			$sessions = (new ReflectionProperty(App::class, 'sessions'))->getValue($app);

			if ($sessions === null) {
				continue;
			}

			foreach ((new ReflectionProperty($sessions, 'cache'))->getValue($sessions) as $session) {
				$session->destroy();
			}
		}

		App::destroy();
	}

	#[After]
	final protected function tearDownErrorHandlers(): void
	{
		while ($this->activeErrorHandlers > 0) {
			restore_error_handler();
			$this->activeErrorHandlers--;
		}
	}

	#[After(priority: -1)]
	final protected function tearDownStaticProps(): void
	{
		foreach ($this->staticProps as [$property, $value]) {
			$property->setValue(null, $value);
		}

		$this->staticProps = [];
	}

	#[After(priority: -2)]
	final protected function tearDownTmp(): void
	{
		// after mocked filesystem functions have been restored
		Dir::remove(static::tmp());
	}

	public function assertError(
		int $expectedErrorType,
		string $expectedErrorMessage,
		Closure $callback,
		bool $expectedFailure = true
	) {
		$this->activeErrorHandlers++;

		$called = false;

		set_error_handler(
			function (int $errno, string $errstr) use ($expectedErrorType, $expectedErrorMessage, &$called) {
				$called = true;
				$this->assertSame($expectedErrorType, $errno);
				$this->assertSame($expectedErrorMessage, $errstr);
			}
		);

		$result = $callback();

		if ($expectedFailure === false) {
			$this->assertFalse($called);
			return $result;
		}

		$this->assertTrue($called);
	}

	/**
	 * Whether $actual is a File object
	 * and optionally if it matches $expected (by reference or ID)
	 */
	public function assertIsFile($expected, $actual = null): void
	{
		$this->assertInstanceOf(File::class, $actual ?? $expected);

		if ($actual !== null) {
			if (is_string($expected) === true) {
				$this->assertSame($expected, $actual->id());
			}

			if ($expected instanceof File) {
				$this->assertSame($expected, $actual);
			}
		}
	}

	/**
	 * Whether $actual is a Page object
	 * and optionally if it matches $expected (by reference or ID)
	 */
	public function assertIsPage($expected, $actual = null): void
	{
		$this->assertInstanceOf(Page::class, $actual ?? $expected);

		if ($actual !== null) {
			if (is_string($expected) === true) {
				$this->assertSame($expected, $actual->id());
			}

			if ($expected instanceof Page) {
				$this->assertSame($expected, $actual);
			}
		}
	}

	/**
	 * Whether $actual is a Site object
	 */
	public function assertIsSite($expected, $actual = null): void
	{
		$this->assertInstanceOf(Site::class, $actual ?? $expected);

		if ($actual !== null) {
			$this->assertSame($expected, $actual);
		}
	}

	/**
	 * Whether $actual is a User object
	 * and optionally if it matches $expected (by reference or ID)
	 */
	public function assertIsUser($expected, $actual = null): void
	{
		$this->assertInstanceOf(User::class, $actual ?? $expected);

		if ($actual !== null) {
			if (is_string($expected) === true) {
				$this->assertSame($expected, $actual->id());
			}

			if ($expected instanceof User) {
				$this->assertSame($expected, $actual);
			}
		}
	}

	/**
	 * Set up a new multi language app instance with
	 * English and German pre-installed
	 */
	public function setUpMultiLanguage(
		array|null $site = null
	): void {
		$this->app = new App([
			'languages' => [
				[
					'code'    => 'en',
					'default' => true
				],
				[
					'code' => 'de'
				]
			],
			'site' => $site ?? []
		]);
	}

	/**
	 * Set up a new single language app instance
	 */
	public function setUpSingleLanguage(
		array|null $site = null
	): void {
		$this->app = new App([
			'site' => $site ?? []
		]);
	}

	/**
	 * Temporary directory of the test class,
	 * removed after each test
	 */
	protected static function tmp(): string
	{
		return KIRBY_TMP_DIR . '/' . str_replace('\\', '.', static::class);
	}
}
