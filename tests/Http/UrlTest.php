<?php

namespace Kirby\Http;

use Kirby\Cms\App;
use Kirby\Exception\BadMethodCallException;
use Kirby\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(Url::class)]
class UrlTest extends TestCase
{
	protected string $_docs = 'http://getkirby.com/docs/';
	protected $_SERVER = null;
	protected string $_yts  = 'https://www.youtube.com/watch?v=9q_aXttJduk';

	public function testBase(): void
	{
		$this->assertNull(Url::base());
		$this->assertSame('http://getkirby.com', Url::base('http://getkirby.com/docs/cheatsheet'));
	}

	public function testBuild(): void
	{
		$this->assertSame('/', Url::build());

		Url::$current = $this->_yts;

		// build with defaults
		$this->assertSame('https://www.youtube.com/watch?v=9q_aXttJduk', Url::build());

		// build with different host
		$this->assertSame('https://kirbyvideo.com/watch?v=9q_aXttJduk', Url::build(['host' => 'kirbyvideo.com']));

		// build from parts
		$parts = [
			'path'     => ['hello', 'kitty', 'mickey', 'mouse'],
			'query'    => ['get' => 'kirby'],
			'fragment' => 'foo'
		];
		$result = 'http://getkirby.com/hello/kitty/mickey/mouse?get=kirby#foo';
		$this->assertSame($result, Url::build($parts, 'http://getkirby.com'));
	}

	public function testCallStatic(): void
	{
		// Uri method
		$this->assertTrue(Url::hasQuery('https://getkirby.com?foo=bar'));

		// Uri property
		$this->assertSame('https', Url::scheme('https://getkirby.com'));
	}

	public function testCallStaticWithUnknownMethod(): void
	{
		$this->expectException(BadMethodCallException::class);
		$this->expectExceptionMessage('The method: "to" does not exist');

		Url::to('https://getkirby.com');
	}

	public function testCurrent(): void
	{
		$this->assertSame('/', Url::current());

		Url::$current = $this->_yts;
		$this->assertSame($this->_yts, Url::current());
	}

	public function testCurrentDir(): void
	{
		Url::$current = $this->_yts;
		$this->assertSame('https://www.youtube.com', Url::currentDir());
	}

	public function testEditor(): void
	{
		$file = '/test/index.php';

		$this->assertSame(
			'vscode://file/%2Ftest%2Findex.php:23',
			Url::editor(editor: 'vscode', file: $file, line: 23)
		);

		$this->assertNull(Url::editor(editor: false, file: $file, line: 23));
		$this->assertNull(Url::editor(editor: 'vscode', file: null, line: 23));
	}

	public function testFix(): void
	{
		$this->assertSame('http://', Url::fix());
		$this->assertSame('http://', Url::fix(''));
		$this->assertSame('http://getkirby.com', Url::fix('getkirby.com'));
		$this->assertSame('ftp://getkirby.com', Url::fix('ftp://getkirby.com'));
	}

	public function testHasDangerousScheme(): void
	{
		$this->assertTrue(Url::hasDangerousScheme('javascript:alert(1)'));
		$this->assertTrue(Url::hasDangerousScheme('javascript://comment%0Aalert(1)'));
		$this->assertTrue(Url::hasDangerousScheme('vbscript://x'));
		$this->assertTrue(Url::hasDangerousScheme('data://text/html;base64,PHN2Zz4='));
		$this->assertTrue(Url::hasDangerousScheme('livescript://x'));
		$this->assertTrue(Url::hasDangerousScheme('mocha://x'));
		$this->assertTrue(Url::hasDangerousScheme('jar://x'));
		$this->assertTrue(Url::hasDangerousScheme('JAVASCRIPT://x'));

		// whitespace prefix bypass attempts
		$this->assertTrue(Url::hasDangerousScheme(' javascript://x'));
		$this->assertTrue(Url::hasDangerousScheme("\tjavascript://x"));
		$this->assertTrue(Url::hasDangerousScheme("\njavascript://x"));
		$this->assertTrue(Url::hasDangerousScheme("\rjavascript://x"));

		// whitespace bypass in the middle of the string
		$this->assertTrue(Url::hasDangerousScheme('java script://x'));
		$this->assertTrue(Url::hasDangerousScheme('java script://x'));
		$this->assertTrue(Url::hasDangerousScheme("java\tscript://x"));
		$this->assertTrue(Url::hasDangerousScheme("javas\ncript://x"));
		$this->assertTrue(Url::hasDangerousScheme("javasc\rript://x"));

		$this->assertFalse(Url::hasDangerousScheme('https://getkirby.com'));
		$this->assertFalse(Url::hasDangerousScheme('//getkirby.com'));
		$this->assertFalse(Url::hasDangerousScheme('/relative/path'));
		$this->assertFalse(Url::hasDangerousScheme(null));
	}

	public function testHome(): void
	{
		$this->assertSame('/', Url::home());
	}

	public function testIdn(): void
	{
		$object = Url::idn('https://xn--tst-qla.de');
		$this->assertInstanceOf(Uri::class, $object);
		$this->assertSame('https://täst.de', $object->toString());
	}

	public static function scriptNameProvider(): array
	{
		return [
			[null, 'index.php', '/'],
			[null, '/index.php', '/'],
			[null, '', '/'],
			[null, '/', '/'],
			[null, '/kirby/index.php', '/kirby'],
			[null, 'kirby/index.php', '/kirby'],
			[null, '/kirby/super.php', '/kirby'],
			[null, 'kirby/super.php', '/kirby'],
			[null, 'kirby\super.php', '/kirby'],

			['localhost', 'index.php', 'http://localhost'],
			['localhost', '/index.php', 'http://localhost'],
			['localhost', '', 'http://localhost'],
			['localhost', '/', 'http://localhost'],
			['localhost', '/kirby/index.php', 'http://localhost/kirby'],
			['localhost', 'kirby/index.php', 'http://localhost/kirby'],
			['localhost', '/kirby/super.php', 'http://localhost/kirby'],
			['localhost', 'kirby/super.php', 'http://localhost/kirby'],
			['localhost', 'kirby\super.php', 'http://localhost/kirby'],
		];
	}

	#[DataProvider('scriptNameProvider')]
	public function testIndex($host, $scriptName, $expected): void
	{
		new App([
			'cli' => false,
			'server' => [
				'SERVER_NAME' => $host,
				'SCRIPT_NAME' => $scriptName
			]
		]);

		$this->assertSame($expected, Url::index());
	}

	public function testIsAbsolute(): void
	{
		$this->assertTrue(Url::isAbsolute('http://getkirby.com/docs'));
		$this->assertTrue(Url::isAbsolute('https://getkirby.com/docs'));
		$this->assertTrue(Url::isAbsolute('//getkirby.com/docs'));
		$this->assertTrue(Url::isAbsolute('mailto:mail@getkirby.com'));
		$this->assertTrue(Url::isAbsolute('tel:1234567'));
		$this->assertTrue(Url::isAbsolute('geo:49.0158,8.3239?z=11'));
		$this->assertFalse(Url::isAbsolute('../getkirby.com/docs'));
		$this->assertFalse(Url::isAbsolute('javascript:alert("XSS")'));
		$this->assertFalse(Url::isAbsolute('javascript://comment%0Aalert(1)'));
		$this->assertFalse(Url::isAbsolute('vbscript://x'));
		$this->assertFalse(Url::isAbsolute('data://text/html;base64,PHN2Zz4='));
	}

	public function testLast(): void
	{
		$this->assertSame('', Url::last());
	}

	public function testMakeAbsolute(): void
	{
		$this->assertSame('http://getkirby.com', Url::makeAbsolute('http://getkirby.com'));
		$this->assertSame('/docs/cheatsheet', Url::makeAbsolute('docs/cheatsheet'));
		$this->assertSame('http://getkirby.com/docs/cheatsheet', Url::makeAbsolute('docs/cheatsheet', 'http://getkirby.com'));
		$this->assertSame('http://getkirby.com', Url::makeAbsolute('', 'http://getkirby.com'));
	}

	public static function normalizeProvider(): array
	{
		return [
			// unchanged
			['', ''],
			['https://getkirby.com', 'https://getkirby.com'],
			['#fragment', '#fragment'],

			// leading/trailing C0 control characters and spaces are trimmed
			[' //test', '//test'],
			["\x00//test", '//test'],
			["\x0c//test", '//test'],
			['//test  ', '//test'],
			["  //test\x1f", '//test'],

			// ASCII tab and newlines are removed from anywhere
			["\t//test", '//test'],
			["\n//test", '//test'],
			["\r//test", '//test'],
			["/\t/test", '//test'],
			["..\t/some/path", '../some/path'],
			["java\tscript:alert()", 'javascript:alert()'],

			// a leading run of slashes is folded, as the browser
			// treats a backslash like a forward slash there
			['/\\test', '//test'],
			['\\/test', '//test'],
			['\\\\test', '//test'],
			["/\t\\test", '//test'],
			['/\\/test', '///test'],

			// a single leading backslash does not open an authority
			['\\test', '\\test'],
			['some\\path', 'some\\path'],

			// spaces inside the URL are kept, just like in the browser
			['tel:+49 (0) 1234 5678', 'tel:+49 (0) 1234 5678'],
			[' some/pa th ', 'some/pa th'],
		];
	}

	#[DataProvider('normalizeProvider')]
	public function testNormalize(string $url, string $expected): void
	{
		$this->assertSame($expected, Url::normalize($url));
	}

	public function testPath(): void
	{
		// stripped
		$this->assertSame('', Url::path('https://getkirby.com'));
		$this->assertSame('', Url::path('https://getkirby.com/'));
		$this->assertSame('a/b', Url::path('a/b'));
		$this->assertSame('a/b', Url::path('https://getkirby.com/a/b'));
		$this->assertSame('a/b', Url::path('https://getkirby.com/a/b/'));

		// leading slash
		$this->assertSame('', Url::path('https://getkirby.com', true));
		$this->assertSame('', Url::path('https://getkirby.com/', true));
		$this->assertSame('/a/b', Url::path('a/b', true));
		$this->assertSame('/a/b', Url::path('https://getkirby.com/a/b', true));
		$this->assertSame('/a/b', Url::path('https://getkirby.com/a/b/', true));

		// trailing slash
		$this->assertSame('', Url::path('https://getkirby.com', false, true));
		$this->assertSame('', Url::path('https://getkirby.com/', false, true));
		$this->assertSame('a/b/', Url::path('a/b', false, true));
		$this->assertSame('a/b/', Url::path('https://getkirby.com/a/b', false, true));
		$this->assertSame('a/b/', Url::path('https://getkirby.com/a/b/', false, true));

		// leading and trailing slash
		$this->assertSame('', Url::path('https://getkirby.com', true, true));
		$this->assertSame('', Url::path('https://getkirby.com/', true, true));
		$this->assertSame('/a/b/', Url::path('a/b', true, true));
		$this->assertSame('/a/b/', Url::path('https://getkirby.com/a/b', true, true));
		$this->assertSame('/a/b/', Url::path('https://getkirby.com/a/b/', true, true));

		// array of URL parts
		$this->assertSame('a/b', Url::path(['path' => 'a/b']));
		$this->assertSame('/a/b/', Url::path(['path' => 'a/b'], true, true));
	}

	public function testPathAndQueryWithArray(): void
	{
		$url = ['path' => 'a/b', 'query' => ['c' => 'd']];

		$this->assertSame('a/b', Url::path($url));
		$this->assertSame('c=d', Url::query($url));
	}

	public function testQuery(): void
	{
		$this->assertSame('', Url::query('https://getkirby.com'));
		$this->assertSame('a=b', Url::query('?a=b'));
		$this->assertSame('a=b', Url::query('https://getkirby.com?a=b'));
		$this->assertSame('a=b', Url::query('https://getkirby.com/?a=b'));
		$this->assertSame('a=b', Url::query(['query' => 'a=b']));
		$this->assertSame('a=b', Url::query(['query' => ['a' => 'b']]));
	}

	public function testSameHost(): void
	{
		$this->assertTrue(Url::sameHost('https://getkirby.com/a', 'https://getkirby.com/b'));
		$this->assertTrue(Url::sameHost('https://getkirby.com', 'http://getkirby.com:8080'));
		$this->assertTrue(Url::sameHost('https://api.example.test/x', 'https://api.example.test/{{ page.slug }}'));

		$this->assertFalse(Url::sameHost('https://getkirby.com', 'https://example.com'));
		$this->assertFalse(Url::sameHost('https://getkirby.com@evil.com', 'https://getkirby.com'));
		$this->assertFalse(Url::sameHost('https://evil.com', 'https://{{ page.host }}'));

		// a missing or unparsable host never counts as a match
		$this->assertFalse(Url::sameHost('/relative', '/relative'));
		$this->assertFalse(Url::sameHost(null, null));
		$this->assertFalse(Url::sameHost('https://getkirby.com', null));
	}

	public function testShort(): void
	{
		$this->assertSame('getkirby.com/docs', Url::short($this->_docs));
		$this->assertSame('getkirby.com/docs', Url::short($this->_docs, 100));
		$this->assertSame('getkirby.com…', Url::short($this->_docs, 12));
		$this->assertSame('getkirby.com', Url::short($this->_docs, 20, true));
		$this->assertSame('getkirby.com###', Url::short($this->_docs, 12, false, '###'));
	}

	public function testShortWww(): void
	{
		// only the `www.` prefix of the host is removed
		$this->assertSame('getkirby.com/docs', Url::short('https://www.getkirby.com/docs'));
		$this->assertSame('getkirby.com', Url::short('https://www.getkirby.com/docs', 0, true));
		$this->assertSame('awww.getkirby.com/docs', Url::short('https://awww.getkirby.com/docs'));
		$this->assertSame('sub.www.getkirby.com/docs', Url::short('https://sub.www.getkirby.com/docs'));
		$this->assertSame('getkirby.com/docs/www.png', Url::short('https://getkirby.com/docs/www.png'));
		$this->assertSame('getkirby.com/awww.png', Url::short('https://getkirby.com/awww.png'));
	}

	public function testStripFragment(): void
	{
		$this->assertSame('https://getkirby.com', Url::stripFragment('https://getkirby.com#a/b'));
		$this->assertSame('https://getkirby.com/', Url::stripFragment('https://getkirby.com/#a/b'));
	}

	public function testStripPath(): void
	{
		$this->assertSame('https://getkirby.com', Url::stripPath('https://getkirby.com/a/b'));
		$this->assertSame('https://getkirby.com/', Url::stripPath('https://getkirby.com/a/b/'));
	}

	public function testStripQuery(): void
	{
		$this->assertSame('https://getkirby.com', Url::stripQuery('https://getkirby.com?a=b'));
		$this->assertSame('https://getkirby.com/', Url::stripQuery('https://getkirby.com/?a=b'));
	}
}
