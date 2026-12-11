<?php

namespace Kirby\Http;

use Kirby\Cms\App;
use Kirby\Http\Request\Auth\BasicAuth;
use Kirby\Http\Request\Auth\BearerAuth;
use Kirby\Http\Request\Body;
use Kirby\Http\Request\Files;
use Kirby\Http\Request\Query;
use Kirby\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(Request::class)]
class RequestTest extends TestCase
{
	protected function tearDown(): void
	{
		App::destroy();
	}

	public function test__debuginfo(): void
	{
		$request = new Request();
		$info    = $request->__debugInfo();

		$this->assertArrayHasKey('body', $info);
		$this->assertArrayHasKey('query', $info);
		$this->assertArrayHasKey('files', $info);
		$this->assertArrayHasKey('method', $info);
		$this->assertArrayHasKey('url', $info);
	}

	public function testArray(): void
	{
		$request = new Request([
			'body'  => [
				'a'    => ['body'],
				'b'    => ['body'],
				'c'    => 'body',
				'user' => ['roles' => ['admin']]
			],
			'query' => [
				'b' => ['query'],
				'd' => []
			]
		]);

		$this->assertSame(['body'], $request->array('a'));
		$this->assertSame(['query'], $request->array('b'));
		$this->assertNull($request->array('c'));
		$this->assertSame(['fallback'], $request->array('c', ['fallback']));
		$this->assertSame([], $request->array('d', ['fallback']));
		$this->assertSame(['admin'], $request->array('user.roles'));
		$this->assertNull($request->array('missing'));
		$this->assertSame(['fallback'], $request->array('missing', ['fallback']));
	}

	public function testAuthMissing(): void
	{
		$request = new Request();
		$this->assertFalse($request->auth());
	}

	public function testAuthTrack(): void
	{
		$app = new App([
			'roots' => [
				'index' => '/dev/null'
			]
		]);

		$this->assertFalse($app->response()->usesAuth());

		$request = new Request();
		$request->auth();

		$this->assertTrue($app->response()->usesAuth());
	}

	public function testBasicAuth(): void
	{
		new App([
			'server' => [
				'HTTP_AUTHORIZATION' => 'Basic ' . base64_encode($credentials = 'testuser:testpass')
			]
		]);

		$request = new Request();

		$this->assertInstanceOf(BasicAuth::class, $request->auth());
		$this->assertSame('testuser', $request->auth()->username());
		$this->assertSame('testpass', $request->auth()->password());
	}

	public function testBearerAuth(): void
	{
		new App([
			'server' => [
				'HTTP_AUTHORIZATION' => 'Bearer abcd'
			]
		]);

		$request = new Request();

		$this->assertInstanceOf(BearerAuth::class, $request->auth());
		$this->assertSame('abcd', $request->auth()->token());
	}

	public function testBody(): void
	{
		$request = new Request();
		$this->assertInstanceOf(Body::class, $request->body());
	}

	public function testBool(): void
	{
		$request = new Request([
			'body'  => [
				'a'    => true,
				'b'    => 'false',
				'c'    => 'abc',
				'user' => ['active' => 'yes']
			],
			'query' => [
				'b' => 'true',
				'd' => ['1'],
				'e' => ''
			]
		]);

		$this->assertTrue($request->bool('a'));
		$this->assertTrue($request->bool('b'));
		$this->assertNull($request->bool('c'));
		$this->assertTrue($request->bool('c', true));
		$this->assertNull($request->bool('d'));
		$this->assertTrue($request->bool('d', true));
		$this->assertNull($request->bool('e'));
		$this->assertTrue($request->bool('e', true));
		$this->assertTrue($request->bool('user.active'));
		$this->assertNull($request->bool('missing'));
		$this->assertTrue($request->bool('missing', true));
	}

	public function testCli(): void
	{
		$request = new Request();
		$this->assertTrue($request->cli());

		$request = new Request(['cli' => true]);
		$this->assertTrue($request->cli());

		$request = new Request(['cli' => false]);
		$this->assertFalse($request->cli());
	}

	public function testCsrfFromQuery(): void
	{
		$request = new Request(['query' => ['csrf' => 'token']]);
		$this->assertSame('token', $request->csrf());
	}

	public function testCsrfFromQueryArray(): void
	{
		$request = new Request(['query' => ['csrf' => ['token']]]);
		$this->assertNull($request->csrf());
	}

	public function testCsrfMissing(): void
	{
		$request = new Request(['query' => []]);
		$this->assertNull($request->csrf());
	}

	public function testCustomProps(): void
	{
		$file = [
			'name'     => 'test.txt',
			'tmp_name' => '/tmp/abc',
			'size'     => 123,
			'error'    => 0
		];

		// simple
		$request = new Request([
			'method' => 'POST',
			'body'   => ['a' => 'a'],
			'query'  => ['b' => 'b'],
			'files'  => ['upload' => $file],
			'url'    => 'https://getkirby.com'
		]);

		$this->assertTrue($request->is('POST'));
		$this->assertSame('a', $request->body()->get('a'));
		$this->assertSame('b', $request->query()->get('b'));
		$this->assertSame($file, $request->file('upload'));
		$this->assertSame('https://getkirby.com', $request->url()->toString());

		// with instances
		$request = new Request([
			'method' => 'POST',
			'body'   => new Body(['a' => 'a']),
			'query'  => new Query(['b' => 'b']),
			'files'  => new Files(['upload' => $file]),
			'url'    => new Uri('https://getkirby.com')
		]);

		$this->assertTrue($request->is('POST'));
		$this->assertSame('a', $request->body()->get('a'));
		$this->assertSame('b', $request->query()->get('b'));
		$this->assertSame($file, $request->file('upload'));
		$this->assertSame('https://getkirby.com', $request->url()->toString());
	}

	public function testData(): void
	{
		$request = new Request([
			'body'   => ['a' => 'a'],
			'query'  => ['b' => 'b'],
		]);

		$this->assertSame(['a' => 'a', 'b' => 'b'], $request->data());
		$this->assertSame('a', $request->get('a'));
		$this->assertSame('b', $request->get('b'));
		$this->assertNull($request->get('c'));
	}

	public function testDataNumeric(): void
	{
		$request = new Request([
			'body'   => [1 => 'a'],
			'query'  => [
				'0' => 'b',
				2   => 'c'
			]
		]);

		$this->assertSame([1 => 'a', 0 => 'b', 2 => 'c'], $request->data());
		$this->assertSame('b', $request->get(0));
		$this->assertSame('b', $request->get('0'));
		$this->assertSame('a', $request->get(1));
		$this->assertSame('a', $request->get('1'));
		$this->assertSame('c', $request->get(2));
		$this->assertSame('c', $request->get('2'));
	}

	public function testDomain(): void
	{
		$request = new Request([
			'url' => 'https://getkirby.com/a/b'
		]);

		$this->assertSame('getkirby.com', $request->domain());
	}

	public function testFile(): void
	{
		$request = new Request();
		$this->assertNull($request->file('test'));
	}

	public function testFiles(): void
	{
		$request = new Request();
		$this->assertInstanceOf(Files::class, $request->files());
	}

	public static function hasAuthProvider(): array
	{
		return [
			[null, null, false],
			[null, '', false],
			['', null, false],
			['', '', false],
			['Basic abc', '', true],
			['', 'Basic abc', true],
			['Basic abc', null, true],
			[null, 'Basic abc', true],
			['Basic abc', 'Basic def', true],
		];
	}

	#[DataProvider('hasAuthProvider')]
	public function testHasAuth($option, $header, $expected): void
	{
		new App([
			'server' => [
				'HTTP_AUTHORIZATION' => $header
			]
		]);

		$request = new Request([
			'auth' => $option
		]);

		$this->assertSame($expected, $request->hasAuth());
	}

	public function testHeaders(): void
	{
		new App([
			'server' => [
				'HTTP_X_HTTP_METHOD_OVERRIDE' => 'PUT',
				'REDIRECT_HTTP_X_FOO'         => 'bar'
			]
		]);

		$headers = (new Request())->headers();

		$this->assertSame('PUT', $headers['X-Http-Method-Override']);
		$this->assertSame('bar', $headers['X-Foo']);
	}

	public function testHeadersOption(): void
	{
		new App([
			'server' => [
				'HTTP_X_FOO' => 'server'
			]
		]);

		$request = new Request([
			'headers' => $headers = [
				'X-Language' => 'de'
			]
		]);

		$this->assertSame($headers, $request->headers());
		$this->assertSame('de', $request->header('x-language'));
		$this->assertNull($request->header('x-foo'));

		// an empty option doesn't fall back to the server
		$request = new Request(['headers' => []]);
		$this->assertSame([], $request->headers());
	}

	public function testInt(): void
	{
		$request = new Request([
			'body'  => [
				'a'    => 1,
				'b'    => 'body',
				'user' => ['age' => '42']
			],
			'query' => [
				'b' => '2',
				'c' => 'abc',
				'd' => ['3'],
				'e' => '-4'
			]
		]);

		$this->assertSame(1, $request->int('a'));
		$this->assertSame(2, $request->int('b'));
		$this->assertNull($request->int('c'));
		$this->assertSame(5, $request->int('c', 5));
		$this->assertNull($request->int('d'));
		$this->assertSame(5, $request->int('d', 5));
		$this->assertSame(-4, $request->int('e'));
		$this->assertSame(42, $request->int('user.age'));
		$this->assertNull($request->int('missing'));
		$this->assertSame(5, $request->int('missing', 5));
	}

	public function testIs(): void
	{
		$request = new Request();
		$this->assertTrue($request->is('GET'));
	}

	public function testIsWithLowerCaseInput(): void
	{
		$request = new Request();
		$this->assertTrue($request->is('get'));
	}

	public function testMethod(): void
	{
		$request = new Request();

		$this->assertInstanceOf(Query::class, $request->query());
		$this->assertInstanceOf(Body::class, $request->body());
		$this->assertInstanceOf(Files::class, $request->files());
	}

	public function testPath(): void
	{
		$request = new Request();
		$this->assertInstanceOf(Path::class, $request->path());
	}

	public function testQuery(): void
	{
		$request = new Request();
		$this->assertInstanceOf(Query::class, $request->query());
	}

	public function testString(): void
	{
		$request = new Request([
			'body'  => [
				'a'    => 'body',
				'b'    => 'body',
				'c'    => 1,
				'user' => ['name' => 'Homer']
			],
			'query' => [
				'b' => 'query',
				'd' => ['foo'],
				'e' => ''
			]
		]);

		$this->assertSame('body', $request->string('a'));
		$this->assertSame('query', $request->string('b'));
		$this->assertNull($request->string('c'));
		$this->assertSame('fallback', $request->string('c', 'fallback'));
		$this->assertNull($request->string('d'));
		$this->assertSame('fallback', $request->string('d', 'fallback'));
		$this->assertSame('', $request->string('e', 'fallback'));
		$this->assertSame('Homer', $request->string('user.name'));
		$this->assertNull($request->string('user'));
		$this->assertNull($request->string('missing'));
		$this->assertSame('fallback', $request->string('missing', 'fallback'));
	}

	public function testToArrayAndToJson(): void
	{
		$request = new Request([
			'body'  => ['a' => 'body', 'b' => 'body'],
			'query' => ['b' => 'query'],
		]);

		$this->assertSame(['a' => 'body', 'b' => 'query'], $request->toArray());
		$this->assertSame('{"a":"body","b":"query"}', $request->toJson());
	}

	public function testUnknownAuth(): void
	{
		new App([
			'server' => [
				'HTTP_AUTHORIZATION' => 'Unknown abcd'
			]
		]);

		$request = new Request();

		$this->assertFalse($request->auth());
	}

	public function testUrl(): void
	{
		$request = new Request();
		$this->assertInstanceOf(Uri::class, $request->url());
	}

	public function testUrlUpdates(): void
	{
		$request = new Request();

		$uriBefore = $request->url();

		$clone = $request->url([
			'host'  => 'getkirby.com',
			'path'  => 'yay',
			'query' => ['foo' => 'bar'],
			'slash' => false,
		]);

		$uriAfter = $request->url();

		$this->assertNotSame($uriBefore, $clone);
		$this->assertSame($uriBefore, $uriAfter);
		$this->assertSame('http://getkirby.com/yay?foo=bar', $clone->toString());
	}
}
