<?php

namespace Kirby\Cms;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(Response::class)]
class ResponseTest extends TestCase
{
	protected function setUp(): void
	{
		$this->kirby([
			'urls' => [
				'index' => 'https://getkirby.test'
			]
		]);
	}

	public function testRedirect(): void
	{
		$response = Response::redirect();
		$this->assertSame('', $response->body());
		$this->assertSame(302, $response->code());
		$this->assertEquals(['Location' => 'https://getkirby.test'], $response->headers()); // cannot use strict assertion (Uri object)
	}

	public function testRedirectWithInherit(): void
	{
		$this->kirby([
			'request' => ['url' => 'https://getkirby.test/notes/tag:foo?bar=baz'],
			'urls'    => ['index' => 'https://getkirby.test']
		]);

		$response = Response::redirect('/de', inherit: true);
		$this->assertEquals(['Location' => 'https://getkirby.test/de/tag:foo?bar=baz'], $response->headers()); // cannot use strict assertion (Uri object)
	}

	public function testRedirectWithInternationalLocation(): void
	{
		$response = Response::redirect('https://täst.de');
		$this->assertSame('', $response->body());
		$this->assertSame(302, $response->code());
		$this->assertEquals(['Location' => 'https://xn--tst-qla.de'], $response->headers()); // cannot use strict assertion (Uri object)
	}

	public function testRedirectWithLocation(): void
	{
		$response = Response::redirect('https://getkirby.com');
		$this->assertSame('', $response->body());
		$this->assertSame(302, $response->code());
		$this->assertEquals(['Location' => 'https://getkirby.com'], $response->headers()); // cannot use strict assertion (Uri object)
	}

	public static function relativeUrlProvider(): array
	{
		return [
			// already includes the subfolder
			['/subfolder', '/subfolder'],
			['/subfolder/a', '/subfolder/a'],
			['/subfolder?foo=bar', '/subfolder?foo=bar'],
			['/subfolder#foo', '/subfolder#foo'],

			// still needs the subfolder
			['/', '/subfolder'],
			['/a', '/subfolder/a'],
			['subfolder/a', '/subfolder/subfolder/a'],
			['/subfolder-a', '/subfolder/subfolder-a'],

			['https://getkirby.com/a', 'https://getkirby.com/a'],
		];
	}

	#[DataProvider('relativeUrlProvider')]
	public function testRedirectWithRelativeUrl(string $location, string $expected): void
	{
		$this->kirby([
			'options' => ['url' => '/subfolder']
		]);

		$response = Response::redirect($location);
		$this->assertSame($expected, (string)$response->header('Location'));

		$responder = (new Responder())->redirect($location);
		$this->assertSame($expected, $responder->header('Location'));
	}

	public function testRedirectWithResponseCodeAndUri(): void
	{
		$response = Response::redirect('/uri', 301);
		$this->assertSame('', $response->body());
		$this->assertSame(301, $response->code());
		$this->assertEquals(['Location' => 'https://getkirby.test/uri'], $response->headers()); // cannot use strict assertion (Uri object)
	}

	public function testRedirectWithRootRelativeUrl(): void
	{
		$this->kirby([
			'options'   => ['url' => '/'],
			'languages' => [
				['code' => 'en', 'default' => true],
				['code' => 'de']
			],
			'site' => [
				'children' => [['slug' => 'a']]
			]
		]);

		// must still be resolved to the page, not to another host
		$response = Response::redirect('//a');
		$this->assertSame('/en/a', (string)$response->header('Location'));
	}
}
