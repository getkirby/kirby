<?php

namespace Kirby\Cms;

use Kirby\Exception\Exception;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Toolkit\Obj;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;

#[CoversClass(Helpers::class)]
class HelpersTest extends TestCase
{
	#[IgnoreDeprecations]
	public function testDeprecated(): void
	{
		$this->expectUserDeprecationMessage('The xyz method is deprecated.');

		Helpers::deprecated('The xyz method is deprecated.');
	}

	#[IgnoreDeprecations]
	public function testDeprecatedActivated(): void
	{
		$this->expectUserDeprecationMessage('The xyz method is deprecated.');

		Helpers::$deprecations = ['my-key' => true];
		Helpers::deprecated('The xyz method is deprecated.', 'my-key');
	}

	public function testDeprecatedKeyDeactivated(): void
	{
		Helpers::$deprecations = ['my-key' => false];
		$result = Helpers::deprecated('The xyz method is deprecated.', 'my-key');

		$this->assertFalse($result);
	}

	#[IgnoreDeprecations]
	public function testDeprecatedKeyUndefined(): void
	{
		$this->expectUserDeprecationMessage('The xyz method is deprecated.');

		Helpers::deprecated('The xyz method is deprecated.', 'my-key');
	}

	public function testDumpOnCli(): void
	{
		$this->app = $this->app->clone([
			'cli' => true
		]);

		$this->assertSame("test\n", Helpers::dump('test', false));

		$this->expectOutputString("test\ntest\n");
		Helpers::dump('test');
		Helpers::dump('test', true);
	}

	public function testDumpOnServer(): void
	{
		$this->app = $this->app->clone([
			'cli' => false
		]);

		$this->assertSame('<pre>test</pre>', Helpers::dump('test', false));

		$this->expectOutputString('<pre>test1</pre><pre>test2</pre>');
		Helpers::dump('test1');
		Helpers::dump('test2', true);
	}

	public function testHandleErrorsException(): void
	{
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Exception inside the action');

		Helpers::handleErrors(
			fn (): never => throw new Exception(
				message: 'Exception inside the action'
			),
			fn (): never => $this->fail(
				'Condition handler should not be called because no warning was triggered'
			)
		);
	}

	public function testHandleErrorsLocaleReset(): void
	{
		setlocale(LC_MESSAGES, 'de_DE.UTF-8');

		try {
			Helpers::handleErrors(
				function (): void {
					$this->assertSame('C', setlocale(LC_MESSAGES, 0));
					throw new Exception(message: 'Exception inside the action');
				},
				fn (): never => $this->fail('Condition handler should not be called because no warning was triggered')
			);
		} catch (Exception $e) {
			$this->assertSame('Exception inside the action', $e->getMessage());
			$this->assertSame('de_DE.UTF-8', setlocale(LC_MESSAGES, 0));
		}
	}

	public function testHandleErrorsNoWarning(): void
	{
		$this->assertSame('return', Helpers::handleErrors(
			fn (): string => 'return',
			fn (): never => $this->fail('Condition handler should not be called because no warning was triggered')
		));
	}

	public function testHandleErrorsWarningCaught1(): void
	{
		$this->activeErrorHandlers++;

		$called = false;
		set_error_handler(function (int $errno, string $errstr) use (&$called): void {
			$called = true;
		});

		$this->assertSame('handled', Helpers::handleErrors(
			fn () => trigger_error('Some warning', E_USER_WARNING),
			function (int $errno, string $errstr) {
				$this->assertSame(E_USER_WARNING, $errno);
				$this->assertSame('Some warning', $errstr);
				// drop error
				return true;
			},
			'handled'
		));

		$this->assertFalse($called);
	}

	public function testHandleErrorsWarningCaught2(): void
	{
		$this->activeErrorHandlers++;

		$called = false;
		set_error_handler(function (int $errno, string $errstr) use (&$called): void {
			$called = true;

			$this->assertSame(E_USER_WARNING, $errno);
			$this->assertSame('Some warning', $errstr);
		});

		$this->assertTrue(Helpers::handleErrors(
			fn () => trigger_error('Some warning', E_USER_WARNING),
			function (int $errno, string $errstr) {
				$this->assertSame(E_USER_WARNING, $errno);
				$this->assertSame('Some warning', $errstr);

				// continue the handler chain
				return false;
			},
			'handled'
		));

		$this->assertTrue($called);
	}

	public function testHandleErrorsWarningCaughtCallbackValue(): void
	{
		$this->assertSame('handled', Helpers::handleErrors(
			fn () => trigger_error('Some warning', E_USER_WARNING),
			fn (int $errno, string $errstr) => true,
			fn (): string => 'handled'
		));
	}

	public function testHandleErrorsWarningNotCaught(): void
	{
		$this->assertError(
			E_USER_WARNING,
			'Some warning',
			function (): void {
				Helpers::handleErrors(
					fn () => trigger_error('Some warning', E_USER_WARNING),
					function (int $errno, string $errstr) {
						$this->assertSame(E_USER_WARNING, $errno);
						$this->assertSame('Some warning', $errstr);

						// continue the handler chain
						return false;
					},
					'handled'
				);
			}
		);
	}

	public function testSize(): void
	{
		// number
		$this->assertSame(3, Helpers::size(3));

		// string
		$this->assertSame(3, Helpers::size('abc'));

		// array
		$this->assertSame(3, Helpers::size(['a', 'b', 'c']));

		// collection
		$this->assertSame(3, Helpers::size(new Collection(['a', 'b', 'c'])));

		// invalid type
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Could not determine the size of the given value');
		Helpers::size(new Obj());
	}
}
