<?php

namespace Kirby\Http;

use Kirby\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(Route::class)]
class RouteTest extends TestCase
{
	public function createRoute()
	{
		return new Route(
			'a',
			'GET',
			function (): void {
			}
		);
	}

	public function testAttributes(): void
	{
		$route = new Route('a', 'GET', function (): void {
		}, $attributes = [
			'a' => 'a',
			'b' => 'b'
		]);

		$this->assertSame($attributes, $route->attributes());
	}

	public function testAttributesGetter(): void
	{
		$route = new Route('a', 'GET', function (): void {
		}, [
			'a' => 'a'
		]);

		$this->assertSame('a', $route->a());
		$this->assertNull($route->b());
	}

	public function testConstruct(): void
	{
		$route = new Route('/', 'POST', $func = fn () => 'test');

		$this->assertSame('', $route->pattern());
		$this->assertSame('POST', $route->method());
		$this->assertSame($func, $route->action());
		$this->assertSame('test', $route->action()->call($route));
	}

	public function testMethod(): void
	{
		$route = $this->createRoute();
		$this->assertSame('GET', $route->method());
	}

	public function testName(): void
	{
		$route = new Route('a', 'GET', function (): void {
		}, [
			'name' => 'test'
		]);

		$this->assertSame('test', $route->name());
	}

	public static function patternProvider(): array
	{
		return [
			// simple strings
			[':any', 'abc', true],
			// @
			[':any', 'test@company.com', true],
			// +
			[':any', 'projects+test', true],
			// ( )
			[':any', 'metallica_(band).jpg', true],
			// spaces
			[':any', 'a b c', true],
			// alpha
			[':alpha', 'abc', true],
			// invalid alpha
			[':alpha', '123', false],
			// alphanum
			[':alphanum', 'abc123', true],
			// invalid alphanum
			[':alphanum', 'äbc123', false],
			// numbers
			[':num', '15', true],
			// negative numbers
			[':num', '-15', true],
			// invalid number
			[':num', 'a', false],
			// invalid pattern
			[':kirby', 'kirby', false]
		];
	}

	#[DataProvider('patternProvider')]
	public function testParse($pattern, $input, $match): void
	{
		$route = $this->createRoute();

		if ($match === true) {
			// required
			$this->assertSame([$input], $route->parse('(' . $pattern . ')', $input));
			// optional
			$this->assertSame([$input], $route->parse('/(' . $pattern . '?)', '/' . $input));
		} else {
			// required
			$this->assertFalse($route->parse('(' . $pattern . ')', $input));
			// optional
			$this->assertFalse($route->parse('/(' . $pattern . '?)', '/' . $input));
		}
	}

	public function testParseWithNamedGroup(): void
	{
		$route = $this->createRoute();
		$this->assertSame(
			['en', 'foo'],
			$route->parse('(?<lang>[a-z]+)/(:any)', 'en/foo')
		);
	}

	public function testPattern(): void
	{
		$route = $this->createRoute();
		$this->assertSame('a', $route->pattern());
	}

	public function testRegex(): void
	{
		$route = $this->createRoute();
		$this->assertSame('a/(-?[0-9]+)/b', $route->regex('a/(:num)/b'));
		$this->assertSame('a/([a-zA-Z]+)/b', $route->regex('a/(:alpha)/b'));
		$this->assertSame('a/([a-zA-Z0-9]+)/b', $route->regex('a/(:alphanum)/b'));
		$this->assertSame('a/([a-zA-Z0-9\.\-_%= \+\@\(\)]+)/b', $route->regex('a/(:any)/b'));
		$this->assertSame('a/(.*)', $route->regex('a/(:all)'));
		$this->assertSame('a(?:/(-?[0-9]+))?', $route->regex('a/(:num?)'));
		$this->assertSame('a(?:/([a-zA-Z]+))?', $route->regex('a/(:alpha?)'));
		$this->assertSame('a(?:/([a-zA-Z0-9]+))?', $route->regex('a/(:alphanum?)'));
		$this->assertSame('a(?:/([a-zA-Z0-9\.\-_%= \+\@\(\)]+))?', $route->regex('a/(:any?)'));
		$this->assertSame('a(?:/(.*))?', $route->regex('a/(:all?)'));
	}
}
