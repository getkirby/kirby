<?php

namespace Kirby\Cms;

use JsonException;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Tests\MockTime;
use PHPUnit\Framework\Attributes\CoversClass;

class TestResponse extends Response
{
}

#[CoversClass(Responder::class)]
class ResponderTest extends TestCase
{
	protected function setUp(): void
	{
		$this->kirby([
			'urls' => [
				'index' => 'https://getkirby.test'
			]
		]);
	}

	protected function tearDown(): void
	{
		unset($_COOKIE['foo'], $_SERVER['HTTP_AUTHORIZATION']);
	}

	public function testCache(): void
	{
		$responder = new Responder();
		$this->assertTrue($responder->cache());

		$this->assertSame($responder, $responder->cache(false));
		$this->assertFalse($responder->cache());

		$this->assertSame($responder, $responder->cache(true));
		$this->assertTrue($responder->cache());
	}

	public function testCacheHeadersPreservesCustomHeaders(): void
	{
		$this->kirby([
			'options' => [
				'cors' => [
					'allowOrigin' => ['https://app1.com']
				]
			],
			'server' => [
				'HTTP_ORIGIN' => 'https://app1.com'
			]
		]);

		$responder = new Responder();
		$responder->header('X-Custom-Header', 'custom-value');
		$responder->header('Cache-Control', 'public, max-age=3600');

		$cacheable = $responder->toCacheArray()['headers'];

		$this->assertSame('custom-value', $cacheable['X-Custom-Header']);
		$this->assertSame('public, max-age=3600', $cacheable['Cache-Control']);
		$this->assertArrayNotHasKey('Access-Control-Allow-Origin', $cacheable);
	}

	public function testCacheHeadersRemovesAllVaryWhenEmpty(): void
	{
		$this->kirby([
			'options' => [
				'cors' => [
					'allowOrigin' => ['https://app1.com']
				]
			],
			'server' => [
				'HTTP_ORIGIN' => 'https://app1.com'
			]
		]);

		$responder = new Responder();
		$cacheable = $responder->toCacheArray()['headers'];

		$this->assertArrayNotHasKey('Vary', $cacheable);
		$this->assertArrayNotHasKey('Access-Control-Allow-Origin', $cacheable);
	}

	public function testCacheHeadersRemovesCorsEntries(): void
	{
		$this->kirby([
			'options' => [
				'cors' => [
					'allowOrigin'  => ['https://app1.com', 'https://app2.com'],
					'allowHeaders' => true
				]
			],
			'server' => [
				'HTTP_ORIGIN'                        => 'https://app1.com',
				'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'Accept'
			]
		]);

		$responder = new Responder();
		$responder->usesAuth(true);
		$responder->usesCookie('session');

		$cacheable = $responder->toCacheArray()['headers'];

		$this->assertArrayNotHasKey('Access-Control-Allow-Origin', $cacheable);
		$this->assertArrayNotHasKey('Access-Control-Allow-Headers', $cacheable);
		$this->assertSame('Authorization, Cookie', $cacheable['Vary']);
	}

	public function testCacheHeadersVaryNormalization(): void
	{
		$this->kirby([
			'options' => [
				'cors' => [
					'allowOrigin' => ['https://app1.com']
				]
			],
			'server' => [
				'HTTP_ORIGIN' => 'https://app1.com'
			]
		]);

		$responder = new Responder();
		$responder->usesAuth(true);

		$responder->headers([
			'Vary' => ' Authorization ,  Origin,  Accept-Encoding  ',
			'Access-Control-Allow-Origin' => 'https://app1.com'
		]);

		$cacheable = $responder->toCacheArray()['headers'];

		$this->assertSame('Authorization, Accept-Encoding', $cacheable['Vary']);
	}

	public function testCacheHeadersWithNoVaryHeader(): void
	{
		$this->kirby([
			'options' => [
				'cors' => true
			]
		]);

		$responder = new Responder();
		$cacheable = $responder->toCacheArray()['headers'];

		$this->assertArrayNotHasKey('Vary', $cacheable);
		$this->assertArrayNotHasKey('Access-Control-Allow-Origin', $cacheable);
	}

	public function testCacheUsesAuth(): void
	{
		$this->kirby([
			'server' => [
				'HTTP_AUTHORIZATION' => 'Bearer brown-bearer'
			]
		]);

		$responder = new Responder();
		$this->assertTrue($responder->cache());

		$responder->usesAuth(true);
		$this->assertFalse($responder->cache());
	}

	public function testCacheUsesCookies(): void
	{
		$_COOKIE['foo'] = 'bar';

		$responder = new Responder();
		$this->assertTrue($responder->cache());

		$responder->usesCookie('foo');
		$this->assertFalse($responder->cache());
	}

	public function testCustomVolatileHeaderIsRemoved(): void
	{
		$responder = new Responder();
		$responder->header('X-Private', 'secret');
		$responder->volatileHeaders()->mark('X-Private');

		$cacheable = $responder->toCacheArray()['headers'];

		$this->assertArrayNotHasKey('X-Private', $cacheable);
	}

	public function testExpires(): void
	{
		$responder = new Responder();
		$this->assertNull($responder->expires());

		// minutes
		$this->assertSame($responder, $responder->expires(60 * 24));
		$this->assertSame(MockTime::$time + 60 * 60 * 24, $responder->expires());

		// explicit timestamp
		$this->assertSame($responder, $responder->expires(1234567890));
		$this->assertSame(1234567890, $responder->expires());

		// shorter expiry is always possible
		$this->assertSame($responder, $responder->expires(1234567889));
		$this->assertSame(1234567889, $responder->expires());

		// longer expiry only explicitly
		$this->assertSame($responder, $responder->expires(1234567890));
		$this->assertSame(1234567889, $responder->expires());

		$this->assertSame($responder, $responder->expires(1234567890, true));
		$this->assertSame(1234567890, $responder->expires());

		// getter on null input
		$this->assertSame(1234567890, $responder->expires(null));
		$this->assertSame(1234567890, $responder->expires());

		// but unset explicitly
		$this->assertSame($responder, $responder->expires(null, true));
		$this->assertNull($responder->expires());

		// string value parsing
		$this->assertSame($responder, $responder->expires('2021-01-01'));
		$this->assertSame(1609459200, $responder->expires());

		// rules still apply to string values
		$this->assertSame($responder, $responder->expires('2020-12-31'));
		$this->assertSame(1609372800, $responder->expires());
		$this->assertSame($responder, $responder->expires('2021-01-01'));
		$this->assertSame(1609372800, $responder->expires());
		$this->assertSame($responder, $responder->expires('2021-01-01', true));
		$this->assertSame(1609459200, $responder->expires());
	}

	public function testExpiresInvalidString(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Invalid time string "abcde"');

		$responder = new Responder();
		$responder->expires('abcde');
	}

	public function testFromArray(): void
	{
		$responder = new Responder();
		$responder->fromArray([
			'body'        => 'Lorem ipsum',
			'cache'       => false,
			'code'        => 301,
			'expires'     => 1234567890,
			'headers'     => ['Location' => 'https://example.com'],
			'type'        => 'text/plain',
			'usesAuth'    => true,
			'usesCookies' => ['foo'],
		]);

		$this->assertSame('Lorem ipsum', $responder->body());
		$this->assertSame(301, $responder->code());
		$this->assertFalse($responder->cache());
		$this->assertSame(1234567890, $responder->expires());
		$this->assertSame([
			'Vary' => 'Authorization, Cookie',
			'Location' => 'https://example.com'
		], $responder->headers());
		$this->assertSame('text/plain', $responder->type());
		$this->assertTrue($responder->usesAuth());
		$this->assertSame(['foo'], $responder->usesCookies());
	}

	public function testHeader(): void
	{
		$responder = new Responder();

		// getter for non-existing header
		$this->assertNull($responder->header('Cache-Control'));

		// simple setter and getter
		$this->assertSame($responder, $responder->header('Cache-Control', 'private'));
		$this->assertSame('private', $responder->header('Cache-Control'));

		// unset existing header
		$this->assertSame($responder, $responder->header('Cache-Control', false));
		$this->assertNull($responder->header('Cache-Control'));

		// unset non-existing header
		$this->assertSame($responder, $responder->header('Location', false));
		$this->assertNull($responder->header('Location'));

		// lazy setter
		$this->assertSame($responder, $responder->header('Cache-Control', 'private', true));
		$this->assertSame('private', $responder->header('Cache-Control'));
		$this->assertSame($responder, $responder->header('Cache-Control', 'no-cache', true));
		$this->assertSame('private', $responder->header('Cache-Control'));

		// modified caching behavior (not active)
		$responder->headers([]);
		$responder->usesAuth(true);
		$responder->usesCookie('foo');
		$this->assertNull($responder->header('Cache-Control'));
		$this->assertSame('Authorization, Cookie', $responder->header('Vary'));

		// modified caching behavior (active)
		$_COOKIE['foo'] = 'bar';
		$this->assertSame('no-store, private', $responder->header('Cache-Control'));
		$this->assertNull($responder->header('Vary'));

		// never override custom header value
		$responder->header('Cache-Control', 'private');
		$this->assertSame('private', $responder->header('Cache-Control'));
	}

	public function testHeaders(): void
	{
		$responder = new Responder();
		$this->assertSame([], $responder->headers());

		$this->assertSame($responder, $responder->headers($headers = ['Foo' => 'foo', 'Bar' => 'bar']));
		$this->assertSame($headers, $responder->headers());

		$this->assertSame($responder, $responder->headers($headers = ['Foo' => 'bar']));
		$this->assertSame($headers, $responder->headers());
	}

	public function testHeadersCacheBehavior(): void
	{
		$responder = new Responder();
		$this->assertSame([], $responder->headers());

		// non-active (auth)
		$responder->usesAuth(true);
		$responder->usesCookies([]);
		$this->assertSame(['Vary' => 'Authorization'], $responder->headers());

		// non-active (cookies)
		$responder->usesAuth(false);
		$responder->usesCookies(['foo']);
		$this->assertSame(['Vary' => 'Cookie'], $responder->headers());

		// non-active (both)
		$responder->usesAuth(true);
		$responder->usesCookies(['foo']);
		$this->assertSame(['Vary' => 'Authorization, Cookie'], $responder->headers());

		// active
		$_COOKIE['foo'] = 'bar';
		$this->assertSame(['Cache-Control' => 'no-store, private'], $responder->headers());

		// never override custom header value
		$responder->header('Cache-Control', 'private');
		$this->assertSame(['Cache-Control' => 'private'], $responder->headers());
	}

	public function testHeadersMergesCustomVary(): void
	{
		$this->kirby([
			'options' => [
				'cors' => [
					'allowOrigin' => ['https://app.test']
				]
			],
			'server' => [
				'HTTP_ORIGIN' => 'https://app.test'
			]
		]);

		$responder = new Responder();
		$responder->usesAuth(true);
		$responder->usesCookie('foo');
		$responder->header('Vary', 'accept-encoding, cookie');

		$this->assertSame(
			'Authorization, Cookie, Origin, accept-encoding',
			$responder->headers()['Vary']
		);
	}

	public function testHeadersMergesCustomVaryCaseInsensitive(): void
	{
		$responder = new Responder();
		$responder->usesCookie('foo');
		$responder->vary('Accept');
		$responder->header('vary', 'Accept-Encoding');
		$responder->header('Cache-Control', 'public');

		$this->assertSame(
			[
				'Vary'          => 'Cookie, Accept, Accept-Encoding',
				'Cache-Control' => 'public'
			],
			$responder->headers()
		);
	}

	public function testIsPrivate(): void
	{
		$responder = new Responder();

		// no dynamic data in environment
		$this->assertFalse($responder->isPrivate(true, []));
		$this->assertFalse($responder->isPrivate(true, ['foo']));
		$this->assertFalse($responder->isPrivate(true, ['bar']));
		$this->assertFalse($responder->isPrivate(true, ['foo', 'bar']));
		$this->assertFalse($responder->isPrivate(false, ['foo']));
		$this->assertFalse($responder->isPrivate(false, ['foo', 'bar']));
		$this->assertFalse($responder->isPrivate(false, ['bar']));
		$this->assertFalse($responder->isPrivate(false, []));

		// with dynamic data in environment
		$_COOKIE['foo'] = 'bar';
		$this->kirby([
			'server' => [
				'HTTP_AUTHORIZATION' => 'Bearer brown-bearer'
			]
		]);

		$this->assertTrue($responder->isPrivate(true, []));
		$this->assertTrue($responder->isPrivate(true, ['foo']));
		$this->assertTrue($responder->isPrivate(true, ['bar']));
		$this->assertTrue($responder->isPrivate(true, ['foo', 'bar']));
		$this->assertTrue($responder->isPrivate(false, ['foo']));
		$this->assertTrue($responder->isPrivate(false, ['foo', 'bar']));
		$this->assertFalse($responder->isPrivate(false, ['bar']));
		$this->assertFalse($responder->isPrivate(false, []));
	}

	public function testJson(): void
	{
		$responder = new Responder();
		$this->assertSame($responder, $responder->json(['foo' => 'bar']));
		$this->assertSame('{"foo":"bar"}', $responder->body());
		$this->assertSame('application/json', $responder->type());

		$responder = new Responder();
		$this->assertSame($responder, $responder->json());
		$this->assertSame('application/json', $responder->type());
		$this->assertNull($responder->body());
	}

	public function testJsonWithInvalidUtf8(): void
	{
		$this->expectException(JsonException::class);
		(new Responder())->json(['bad' => "\xC3\x28"]);
	}

	public function testRedirect(): void
	{
		$this->kirby([
			'request' => ['url' => 'https://getkirby.test/notes/tag:foo?bar=baz'],
			'urls'    => ['index' => 'https://getkirby.test']
		]);

		$responder = new Responder();
		$responder->redirect('/de');
		$this->assertSame(302, $responder->code());
		$this->assertSame('https://getkirby.test/de', $responder->header('Location'));

		$responder->redirect('/de', 301, inherit: true);
		$this->assertSame(301, $responder->code());
		$this->assertSame('https://getkirby.test/de/tag:foo?bar=baz', $responder->header('Location'));
	}

	public function testSend(): void
	{
		$responder = new Responder();
		$responder->header('a', 'b');
		$response = $responder->send();
		$this->assertInstanceOf(Response::class, $response);
		$this->assertSame('', $response->body());
		$this->assertSame(['a' => 'b'], $response->headers());
	}

	public function testSendWithBody(): void
	{
		$responder = new Responder();
		$responder->header('a', 'b');
		$response = $responder->send('foo');
		$this->assertInstanceOf(Response::class, $response);
		$this->assertSame('foo', $response->body());
		$this->assertSame(['a' => 'b'], $response->headers());
	}

	public function testSendWithResponse(): void
	{
		$responder = new Responder();
		$responder->header('a', 'b');
		$response = new TestResponse([
			'headers' => ['a' => 'c']
		]);
		$response = $responder->send($response);
		$this->assertInstanceOf(TestResponse::class, $response);
		$this->assertSame(['a' => 'c'], $response->headers());
	}

	public function testToArray(): void
	{
		$responder = new Responder();
		$responder->fromArray([
			'body'        => 'Lorem ipsum',
			'cache'       => false,
			'code'        => 301,
			'expires'     => 1234567890,
			'headers'     => ['Location' => 'https://example.com'],
			'type'        => 'text/plain',
			'usesAuth'    => true,
			'usesCookies' => ['foo'],
		]);

		$this->assertSame([
			'body'    => 'Lorem ipsum',
			'code'    => 301,
			'headers' => [
				'Vary'     => 'Authorization, Cookie',
				'Location' => 'https://example.com'
			],
			'type'    => 'text/plain'
		], $responder->toArray());
	}

	public function testUsesAuth(): void
	{
		$responder = new Responder();
		$this->assertFalse($responder->usesAuth());

		$this->assertSame($responder, $responder->usesAuth(true));
		$this->assertTrue($responder->usesAuth());

		$this->assertSame($responder, $responder->usesAuth(false));
		$this->assertFalse($responder->usesAuth());
	}

	public function testUsesCookie(): void
	{
		$responder = new Responder();
		$this->assertSame([], $responder->usesCookies());

		$responder->usesCookie('foo');
		$this->assertSame(['foo'], $responder->usesCookies());

		$responder->usesCookie('bar');
		$this->assertSame(['foo', 'bar'], $responder->usesCookies());

		// deduplication
		$responder->usesCookie('bar');
		$this->assertSame(['foo', 'bar'], $responder->usesCookies());
	}

	public function testUsesCookies(): void
	{
		$responder = new Responder();
		$this->assertSame([], $responder->usesCookies());

		$this->assertSame($responder, $responder->usesCookies($cookies = ['foo', 'bar']));
		$this->assertSame($cookies, $responder->usesCookies());

		$this->assertSame($responder, $responder->usesCookies($cookies = ['bar']));
		$this->assertSame($cookies, $responder->usesCookies());
	}

	public function testVary(): void
	{
		$responder = new Responder();
		$this->assertSame([], $responder->vary());
		$this->assertSame($responder, $responder->vary('Accept'));
		$this->assertSame(['Accept'], $responder->vary());
		$this->assertSame(['Vary' => 'Accept'], $responder->headers());

		// values are merged without duplicates
		$responder->vary('accept', 'Accept-Language');
		$this->assertSame(['Accept', 'Accept-Language'], $responder->vary());
		$this->assertSame(['Vary' => 'Accept, Accept-Language'], $responder->headers());

		// setting the header directly does not drop the values
		$responder->header('Vary', 'X-Custom');
		$this->assertSame(['Vary' => 'Accept, Accept-Language, X-Custom'], $responder->headers());

		$responder->headers(['Vary' => 'X-Other']);
		$this->assertSame(['Vary' => 'Accept, Accept-Language, X-Other'], $responder->headers());

		// merged with the injected values
		$responder->usesCookie('foo');
		$this->assertSame(
			['Vary' => 'Cookie, Accept, Accept-Language, X-Other'],
			$responder->headers()
		);
	}

	public function testVaryVolatile(): void
	{
		$responder = new Responder();
		$responder->vary('Accept', 'Accept-Language');
		$responder->volatileHeaders()->mark('Vary', ['Accept']);

		$this->assertSame(['Vary' => 'Accept, Accept-Language'], $responder->toArray()['headers']);
		$this->assertSame(['Vary' => 'Accept-Language'], $responder->toCacheArray()['headers']);
	}

	public function testVolatileHeadersResetOnFromArray(): void
	{
		$this->kirby([
			'options' => [
				'cors' => true
			]
		]);

		$responder = new Responder();
		$responder->headers();

		$responder->fromArray([
			'headers' => ['X-Custom' => 'value']
		]);

		$cacheable = $responder->toCacheArray()['headers'];

		$this->assertSame(['X-Custom' => 'value'], $cacheable);
	}

	public function testVolatileHeadersResetOnHeadersSetter(): void
	{
		$this->kirby([
			'options' => [
				'cors' => true
			]
		]);

		$responder = new Responder();
		$responder->headers();

		$responder->headers(['X-Custom' => 'value']);

		$cacheable = $responder->toCacheArray()['headers'];

		$this->assertSame(['X-Custom' => 'value'], $cacheable);
	}
}
