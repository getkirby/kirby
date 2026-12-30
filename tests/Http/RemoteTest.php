<?php

namespace Kirby\Http;

use Exception;
use Kirby\Cms\App;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Filesystem\Dir;
use Kirby\TestCase;
use Kirby\Tests\IniStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;
use WeakReference;

#[CoversClass(Remote::class)]
class RemoteTest extends TestCase
{
	protected string|false $cwd;

	protected function setUp(): void
	{
		parent::setUp();

		$this->cwd = getcwd();

		IniStore::$data['curl.cainfo'] = false;

		Remote::$defaults = [
			...Remote::$defaults,
			'test' => true,
			'key'  => 'value'
		];

		Dir::make(static::tmp());
	}

	protected function tearDown(): void
	{
		chdir($this->cwd);

		parent::tearDown();
	}

	public function testCode(): void
	{
		$request = Remote::put('https://getkirby.com');
		$this->assertNull($request->code());
	}

	public function testContent(): void
	{
		$request = Remote::put('https://getkirby.com');
		$this->assertNull($request->content());
	}

	public function testContentWithoutBody(): void
	{
		$this->expectOutputString('');

		$request = Remote::get('file://' . __FILE__, [
			'body'      => false,
			'protocols' => CURLPROTO_FILE,
			'test'      => false
		]);

		$this->assertNull($request->content());
		$this->assertSame(
			(string)filesize(__FILE__),
			$request->headers()['Content-Length']
		);
	}

	public function testDelete(): void
	{
		$request = Remote::delete('https://getkirby.com');
		$this->assertSame('DELETE', $request->method());
	}

	public function testFetchCollectsHeaders(): void
	{
		// cURL reports headers for `file://` requests as well
		$request = Remote::get('file://' . __FILE__, [
			'protocols' => CURLPROTO_FILE,
			'test'      => false
		]);

		$this->assertSame(
			(string)filesize(__FILE__),
			$request->headers()['Content-Length']
		);
	}

	public function testFetchInvalidCurlOption(): void
	{
		$this->expectException(Exception::class);
		$this->expectExceptionCode(CURLE_BAD_FUNCTION_ARGUMENT);

		Remote::get('file://' . __FILE__, [
			'protocols' => CURLPROTO_FILE,
			'test'      => false,
			'timeout'   => -1
		]);
	}

	public function testFetchLeavesNoReferenceCycle(): void
	{
		$request   = Remote::get('https://getkirby.com');
		$reference = WeakReference::create($request);

		// the object (and with it the cURL handle and its open
		// connection) must be freed as soon as it is no longer used,
		// not only once the garbage collector collects cycles
		unset($request);

		$this->assertNull($reference->get());
	}

	public function testFetchStripsCRLFFromHeaders(): void
	{
		$request = Remote::get('https://getkirby.com', [
			'headers' => [
				// associative form: "X-Foo: bar\r\nX-Injected: evil"
				'X-Foo' => "bar\r\nX-Injected: evil",
				// indexed form: prebuilt header string
				"X-Bar: bar\r\nX-Other: evil",
			],
		]);

		$this->assertSame([
			'X-Foo: barX-Injected: evil',
			'X-Bar: barX-Other: evil',
		], $request->curlopt[CURLOPT_HTTPHEADER]);
	}

	public function testGet(): void
	{
		// default
		$request = Remote::get('https://getkirby.com');
		$this->assertSame('GET', $request->method());

		// url without query string + query options
		$request = Remote::get('https://getkirby.com/a', ['data' => ['b' => 'foo']]);
		$this->assertSame('GET', $request->method());
		$this->assertSame('https://getkirby.com/a?b=foo', $request->url());

		// url with query string + query options
		$request = Remote::get('https://getkirby.com/a?b=c', ['data' => ['d' => 'foo']]);
		$this->assertSame('GET', $request->method());
		$this->assertSame('https://getkirby.com/a?b=c&d=foo', $request->url());
	}

	public function testHead(): void
	{
		$request = Remote::head('https://getkirby.com');
		$this->assertSame('HEAD', $request->method());
	}

	public function testHeaders(): void
	{
		$request = new Remote('https://getkirby.com');
		$this->assertSame([], $request->headers());
	}

	public function testHeadersParsing(): void
	{
		$request = new Remote('https://getkirby.com');
		$parse   = $request->curlopt[CURLOPT_HEADERFUNCTION];

		$parse(null, "HTTP/1.1 200 OK\r\n");
		$parse(null, "Content-Length: 0\r\n");
		$parse(null, "X-Ip: ::1\r\n");
		$parse(null, "X-Text: a : b\r\n");
		$parse(null, "X-Empty:\r\n");

		$this->assertSame([
			'Content-Length' => '0',
			'X-Ip'           => '::1',
			'X-Text'         => 'a : b',
		], $request->headers());
	}

	public function testInfo(): void
	{
		$request = new Remote('https://getkirby.com');
		$this->assertSame([], $request->info());
	}

	public function testJson(): void
	{
		$request = new Remote('https://getkirby.com');
		$this->assertNull($request->json());

		$request = new Remote('https://getkirby.com');
		$request->content = '{"foo":"bar"}';
		$this->assertSame(['foo' => 'bar'], $request->json(array: true));

		$request = new Remote('https://getkirby.com');
		$request->content = '{"foo":"bar"}';
		$json = $request->json(array: false);
		$this->assertInstanceOf(stdClass::class, $json);
		$this->assertSame('bar', $json->foo);

		$request = new Remote('https://getkirby.com');
		$request->content = '5';
		$this->assertNull($request->json());
	}

	public function testOptionsBasicAuth(): void
	{
		$request = Remote::get('https://getkirby.com', [
			'basicAuth' => 'user:pw'
		]);
		$this->assertSame('user:pw', $request->curlopt[CURLOPT_USERPWD]);
	}

	public function testOptionsCa(): void
	{
		// default: internal CA
		$request = Remote::get('https://getkirby.com');
		$this->assertTrue($request->curlopt[CURLOPT_SSL_VERIFYPEER]);
		$this->assertSame(dirname(__DIR__, 2) . '/cacert.pem', $request->curlopt[CURLOPT_CAINFO]);
		$this->assertArrayNotHasKey(CURLOPT_CAPATH, $request->curlopt);

		// default with php.ini setting (invalid): internal CA
		IniStore::$data['curl.cainfo'] = __DIR__ . '/does-not-exist.pem';
		$request = Remote::get('https://getkirby.com');
		$this->assertTrue($request->curlopt[CURLOPT_SSL_VERIFYPEER]);
		$this->assertSame(dirname(__DIR__, 2) . '/cacert.pem', $request->curlopt[CURLOPT_CAINFO]);
		$this->assertArrayNotHasKey(CURLOPT_CAPATH, $request->curlopt);

		// default with php.ini setting (valid): system CA
		IniStore::$data['curl.cainfo'] = __FILE__;
		$request = Remote::get('https://getkirby.com');
		$this->assertTrue($request->curlopt[CURLOPT_SSL_VERIFYPEER]);
		$this->assertArrayNotHasKey(CURLOPT_CAINFO, $request->curlopt);
		$this->assertArrayNotHasKey(CURLOPT_CAPATH, $request->curlopt);
		unset(IniStore::$data['curl.cainfo']);

		// explicit internal CA
		$request = Remote::get('https://getkirby.com', [
			'ca' => Remote::CA_INTERNAL
		]);
		$this->assertTrue($request->curlopt[CURLOPT_SSL_VERIFYPEER]);
		$this->assertSame(dirname(__DIR__, 2) . '/cacert.pem', $request->curlopt[CURLOPT_CAINFO]);
		$this->assertArrayNotHasKey(CURLOPT_CAPATH, $request->curlopt);

		// explicit internal CA with php.ini setting
		IniStore::$data['curl.cainfo'] = __FILE__;
		$request = Remote::get('https://getkirby.com', [
			'ca' => Remote::CA_INTERNAL
		]);
		$this->assertTrue($request->curlopt[CURLOPT_SSL_VERIFYPEER]);
		$this->assertSame(dirname(__DIR__, 2) . '/cacert.pem', $request->curlopt[CURLOPT_CAINFO]);
		$this->assertArrayNotHasKey(CURLOPT_CAPATH, $request->curlopt);
		unset(IniStore::$data['curl.cainfo']);

		// explicit internal CA with an existing file named like the constant
		chdir(static::tmp());
		touch(Remote::CA_INTERNAL);
		$request = Remote::get('https://getkirby.com', [
			'ca' => Remote::CA_INTERNAL
		]);
		$this->assertTrue($request->curlopt[CURLOPT_SSL_VERIFYPEER]);
		$this->assertSame(dirname(__DIR__, 2) . '/cacert.pem', $request->curlopt[CURLOPT_CAINFO]);
		$this->assertArrayNotHasKey(CURLOPT_CAPATH, $request->curlopt);

		// CA file
		$request = Remote::get('https://getkirby.com', [
			'ca' => __FILE__
		]);
		$this->assertTrue($request->curlopt[CURLOPT_SSL_VERIFYPEER]);
		$this->assertSame(__FILE__, $request->curlopt[CURLOPT_CAINFO]);
		$this->assertArrayNotHasKey(CURLOPT_CAPATH, $request->curlopt);

		// CA directory
		$request = Remote::get('https://getkirby.com', [
			'ca' => __DIR__
		]);
		$this->assertTrue($request->curlopt[CURLOPT_SSL_VERIFYPEER]);
		$this->assertArrayNotHasKey(CURLOPT_CAINFO, $request->curlopt);
		$this->assertSame(__DIR__, $request->curlopt[CURLOPT_CAPATH]);

		// system CA
		$request = Remote::get('https://getkirby.com', [
			'ca' => Remote::CA_SYSTEM
		]);
		$this->assertTrue($request->curlopt[CURLOPT_SSL_VERIFYPEER]);
		$this->assertArrayNotHasKey(CURLOPT_CAINFO, $request->curlopt);
		$this->assertArrayNotHasKey(CURLOPT_CAPATH, $request->curlopt);

		// system CA with an existing file named like the constant
		chdir(static::tmp());
		touch(Remote::CA_SYSTEM);
		$request = Remote::get('https://getkirby.com', [
			'ca' => Remote::CA_SYSTEM
		]);
		$this->assertTrue($request->curlopt[CURLOPT_SSL_VERIFYPEER]);
		$this->assertArrayNotHasKey(CURLOPT_CAINFO, $request->curlopt);
		$this->assertArrayNotHasKey(CURLOPT_CAPATH, $request->curlopt);

		// disabled
		$request = Remote::get('https://getkirby.com', [
			'ca' => false
		]);
		$this->assertFalse($request->curlopt[CURLOPT_SSL_VERIFYPEER]);
		$this->assertArrayNotHasKey(CURLOPT_CAINFO, $request->curlopt);
		$this->assertArrayNotHasKey(CURLOPT_CAPATH, $request->curlopt);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('Invalid "ca" option for the Remote class');
		$request = Remote::get('https://getkirby.com', [
			'ca' => 'does-not-exist'
		]);
	}

	public function testOptionsEncoding(): void
	{
		// default: accept all encodings curl supports
		$request = Remote::get('https://getkirby.com');
		$this->assertSame('', $request->curlopt[CURLOPT_ENCODING]);

		$request = Remote::get('https://getkirby.com', [
			'encoding' => 'gzip'
		]);
		$this->assertSame('gzip', $request->curlopt[CURLOPT_ENCODING]);
	}

	public function testOptionsFromApp(): void
	{
		new App([
			'options' => [
				'remote' => [
					'key'       => 'different-value',
					'body'      => false,
					'protocols' => CURLPROTO_FILE
				]
			]
		]);

		$request = Remote::get('https://getkirby.com');

		$options = $request->options();
		$this->assertSame('different-value', $options['key']);
		$this->assertFalse($options['body']);
		$this->assertSame(CURLPROTO_FILE, $request->curlopt[CURLOPT_PROTOCOLS]);
		$this->assertSame(CURLPROTO_FILE, $request->curlopt[CURLOPT_REDIR_PROTOCOLS]);

		// reset app options
		new App(
			[
				'options' => [
					'remote' => []
				]
			]
		);
	}

	public function testOptionsHeaders(): void
	{
		$request = Remote::get('https://getkirby.com', [
			'headers' => [
				'Accept' => 'application/json',
				'Accept-Charset: utf8'
			]
		]);
		$this->assertSame([
			'Accept: application/json',
			'Accept-Charset: utf8'
		], $request->curlopt[CURLOPT_HTTPHEADER]);
	}

	public function testOptionsInterface(): void
	{
		$request = Remote::get('https://getkirby.com', [
			'interface' => 'eth0'
		]);
		$this->assertSame('eth0', $request->curlopt[CURLOPT_INTERFACE]);
	}

	public function testOptionsProtocols(): void
	{
		// default: only HTTP and HTTPS
		$request = Remote::get('https://getkirby.com');
		$this->assertSame(CURLPROTO_HTTP | CURLPROTO_HTTPS, $request->curlopt[CURLOPT_PROTOCOLS]);
		$this->assertSame(CURLPROTO_HTTP | CURLPROTO_HTTPS, $request->curlopt[CURLOPT_REDIR_PROTOCOLS]);

		// custom protocols are applied to redirects as well
		$request = Remote::get('https://getkirby.com', [
			'protocols' => CURLPROTO_HTTPS
		]);
		$this->assertSame(CURLPROTO_HTTPS, $request->curlopt[CURLOPT_PROTOCOLS]);
		$this->assertSame(CURLPROTO_HTTPS, $request->curlopt[CURLOPT_REDIR_PROTOCOLS]);
	}

	public function testOptionsProtocolsDisallowedScheme(): void
	{
		$this->expectException(Exception::class);
		$this->expectExceptionCode(CURLE_UNSUPPORTED_PROTOCOL);

		// `file://` is supported by cURL,
		// but default Remote protocols do not allow it
		Remote::get('file://' . __FILE__, ['test' => false]);
	}

	public function testOptionsSafe(): void
	{
		// disabled by default: redirects are followed, nothing pinned
		$request = Remote::get('https://getkirby.com');
		$this->assertTrue($request->curlopt[CURLOPT_FOLLOWLOCATION]);
		$this->assertArrayNotHasKey(CURLOPT_RESOLVE, $request->curlopt);

		// enabled: the resolved addresses are pinned to the host
		// and port, and redirects are refused
		$request = new class ('https://api.example.com/data', [
			'safe' => true,
			'test' => true
		]) extends Remote {
			protected function resolveHost(string $host): array
			{
				return ['93.184.216.34', '2606:2800:220:1::1'];
			}
		};

		$this->assertSame(
			['api.example.com:443:93.184.216.34,2606:2800:220:1::1'],
			$request->curlopt[CURLOPT_RESOLVE]
		);
		$this->assertFalse($request->curlopt[CURLOPT_FOLLOWLOCATION]);
	}

	public static function addressProvider(): array
	{
		return [
			// private and reserved ranges are rejected
			['127.0.0.1', false],
			['127.1.2.3', false],
			['10.0.0.5', false],
			['172.16.9.9', false],
			['192.168.1.1', false],
			['169.254.169.254', false],
			['0.0.0.0', false],
			['0.1.2.3', false],
			['240.0.0.1', false],
			['255.255.255.255', false],
			['[::]', false],
			['[::1]', false],
			['[fc00::1]', false],
			['[fd12:3456::1]', false],
			['[fe80::1]', false],
			['[::ffff:127.0.0.1]', false],
			['[::ffff:169.254.169.254]', false],

			// public addresses are allowed
			['1.2.3.4', true],
			['8.8.8.8', true],
			['99.255.255.255', true],
			['223.255.255.255', true],
			['[2606:4700:4700::1111]', true],

			// deliberately out of scope, in line with
			// what other SSRF guards cover
			['100.64.0.1', true],      // shared address space (CGNAT)
			['100.100.100.200', true], // Alibaba Cloud metadata service
			['198.18.0.1', true],      // benchmarking
			['192.0.0.1', true],       // IETF protocol assignments
			['[2001:db8::1]', true],   // documentation
			['224.0.0.1', true],       // multicast, unreachable over TCP
			['[ff02::1]', true],       // multicast, unreachable over TCP
		];
	}

	#[DataProvider('addressProvider')]
	public function testOptionsSafeAddresses(string $host, bool $allowed): void
	{
		$url = 'http://' . $host . '/metadata';

		if ($allowed === false) {
			$this->expectException(InvalidArgumentException::class);
			$this->expectExceptionMessageIs('The URL "' . $url . '" is not allowed in safe mode');
		}

		$request = Remote::get($url, ['safe' => true]);

		// an IP address is validated directly, so nothing is pinned
		$this->assertArrayNotHasKey(CURLOPT_RESOLVE, $request->curlopt);
		$this->assertFalse($request->curlopt[CURLOPT_FOLLOWLOCATION]);
	}

	public function testOptionsSafeBlocksResolvedHost(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('The URL "https://internal.example.com" is not allowed in safe mode');

		new class ('https://internal.example.com', ['safe' => true, 'test' => true]) extends Remote {
			protected function resolveHost(string $host): array
			{
				return ['10.0.0.5'];
			}
		};
	}

	public function testOptionsSafePort(): void
	{
		// the port is taken from the URL, and the scheme is
		// matched case-insensitively for the default port
		foreach ([
			'HTTPS://api.example.com/x'      => 'api.example.com:443:1.2.3.4',
			'http://api.example.com/x'       => 'api.example.com:80:1.2.3.4',
			'https://api.example.com:8443/x' => 'api.example.com:8443:1.2.3.4',
		] as $url => $expected) {
			$request = new class ($url, ['safe' => true, 'test' => true]) extends Remote {
				protected function resolveHost(string $host): array
				{
					return ['1.2.3.4'];
				}
			};

			$this->assertSame([$expected], $request->curlopt[CURLOPT_RESOLVE]);
		}
	}

	public function testOptionsSafeRejectsNonAsciiHost(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('The non-ASCII URL "https://faß.example.com" is not allowed in safe mode');

		new class ('https://faß.example.com', ['safe' => true, 'test' => true]) extends Remote {
			protected function resolveHost(string $host): array
			{
				return ['1.2.3.4'];
			}
		};
	}

	public function testOptionsSafeRequiresHost(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('The "safe" option can only be used with an absolute URL');

		Remote::get('/relative/path', ['safe' => true]);
	}

	public function testPatch(): void
	{
		$request = Remote::patch('https://getkirby.com');
		$this->assertSame('PATCH', $request->method());
	}

	public function testPost(): void
	{
		$request = Remote::post('https://getkirby.com');
		$this->assertSame('POST', $request->method());
	}

	public function testPut(): void
	{
		$request = Remote::put('https://getkirby.com');
		$this->assertSame('PUT', $request->method());
	}

	public function testRequest(): void
	{
		$request = new Remote($url = 'https://getkirby.com');

		$this->assertSame($url, $request->url());
		$this->assertSame('GET', $request->method());
	}
}
