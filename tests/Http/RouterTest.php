<?php

namespace Kirby\Http;

use Exception;
use InvalidArgumentException;
use Kirby\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use TypeError;

#[CoversClass(Router::class)]
class RouterTest extends TestCase
{
	public function testAfterEach(): void
	{
		$hooks = [
			'afterEach' => function ($route, $path, $method, $result, $final) {
				$this->assertInstanceOf(Route::class, $route);
				$this->assertSame('/', $path);
				$this->assertSame('GET', $method);
				$this->assertSame('test', $result);
				$this->assertTrue($final);

				return $result . ':after';
			}
		];

		$router = new Router(
			[
				[
					'pattern' => '/',
					'action'  => fn (): string => 'test'
				]
			],
			$hooks
		);

		$this->assertSame('test:after', $router->call('/', 'GET'));
	}

	public function testBeforeEach(): void
	{
		$hooks = [
			'beforeEach' => function ($route, $path, $method): void {
				$this->assertInstanceOf(Route::class, $route);
				$this->assertSame('/', $path);
				$this->assertSame('GET', $method);
			}
		];

		$router = new Router(
			[
				[
					'pattern' => '/',
					'action'  => function (): void {
					}
				]
			],
			$hooks
		);

		$router->call('/', 'GET');
	}

	public function testCallWithCallback(): void
	{
		$router = new Router([
			[
				'pattern' => '(:any)',
				'action'  => function ($slug): void {
					// does not really get called
				}
			],
		]);

		$phpunit = $this;
		$result  = $router->call('test', 'GET', function ($route) use ($phpunit) {
			$phpunit->assertInstanceOf(Route::class, $route);
			return $route->arguments()[0];
		});

		$this->assertSame('test', $result);
	}

	public function testFindNonexistingRoute(): void
	{
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('No route found for path: "a" and request method: "GET"');
		$this->expectExceptionCode(404);

		$router = new Router();
		$router->find('a', 'GET');
	}

	public function testFindWithNonexistingMethod(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Invalid routing method: KIRBY');
		$this->expectExceptionCode(400);

		$router = new Router();
		$router->find('a', 'KIRBY');
	}

	public function testNext(): void
	{
		$router = new Router([
			[
				'pattern' => '(:any)',
				'action'  => function ($slug) {
					if ($slug === 'a') {
						return 'a';
					}

					/** @var Route $this */
					$this->next();
				}
			],
			[
				'pattern' => '(:any)',
				'action'  => function ($slug) {
					if ($slug === 'b') {
						return 'b';
					}

					/** @var Route $this */
					$this->next();
				}
			],
			[
				'pattern' => '(:any)',
				'action'  => function ($slug) {
					if ($slug === 'c') {
						return 'c';
					}

					/** @var Route $this */
					$this->next();
				}
			]
		]);

		$result = $router->call('a');
		$this->assertSame('a', $result);

		$result = $router->call('b');
		$this->assertSame('b', $result);

		$result = $router->call('c');
		$this->assertSame('c', $result);

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('No route found for path: "d" and request method: "GET"');

		$result = $router->call('d');
	}

	public function testNextAfterEach(): void
	{
		$numTotal = 0;
		$numFinal = 0;

		$hooks = [
			'afterEach' => function ($route, $path, $method, $result, $final) use (&$numTotal, &$numFinal): void {
				$numTotal++;

				if ($final === true) {
					$numFinal++;
				}
			}
		];

		$router = new Router(
			[
				[
					'pattern' => 'a',
					'action'  => function (): void {
						/** @var Route $this */
						$this->next();
					}
				],
				[
					'pattern' => 'a',
					'action'  => fn (): string => 'a'
				]
			],
			$hooks
		);

		$router->call('a');
		$this->assertSame(2, $numTotal);
		$this->assertSame(1, $numFinal);
	}

	public function testRegisterInvalidData(): void
	{
		$this->expectException(TypeError::class);

		new Router('route');
	}

	public function testRegisterInvalidRoute(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Invalid route parameters');

		$router = new Router([
			'test' => 'test'
		]);
	}

	public function testRegisterMultipleRoutes(): void
	{
		$router = new Router([
			[
				'pattern' => 'a',
				'method'  => 'GET',
				'action'  => function (): void {
				}
			],
			[
				'pattern' => 'b',
				'method'  => 'POST',
				'action'  => function (): void {
				}
			]
		]);

		$resultA = $router->find('a', 'GET');
		$resultB = $router->find('b', 'POST');

		$this->assertInstanceOf(Route::class, $resultA);
		$this->assertSame('a', $resultA->pattern());
		$this->assertSame('GET', $resultA->method());

		$this->assertInstanceOf(Route::class, $resultB);
		$this->assertSame('b', $resultB->pattern());
		$this->assertSame('POST', $resultB->method());
	}

	public function testRegisterSingleRoute(): void
	{
		$router = new Router([
			[
				'pattern' => '/',
				'method'  => 'GET',
				'action'  => function (): void {
				}
			]
		]);

		$result = $router->find('/', 'GET');

		$this->assertInstanceOf(Route::class, $result);
		$this->assertSame('', $result->pattern());
		$this->assertSame('GET', $result->method());
	}
}
