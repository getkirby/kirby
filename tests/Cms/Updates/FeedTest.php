<?php

namespace Kirby\Cms\Updates;

use Kirby\Cms\App;
use Kirby\Exception\Exception;
use Kirby\Filesystem\Dir;
use Kirby\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;

#[CoversClass(Feed::class)]
class FeedTest extends TestCase
{
	public const string FIXTURES = __DIR__ . '/fixtures/FeedTest';
	public const string TMP      = KIRBY_TMP_DIR . '/Cms.Updates.Feed';

	protected static string $host;

	public static function setUpBeforeClass(): void
	{
		static::$host = Feed::$host;
		Feed::$host = 'file://' . static::FIXTURES;
	}

	public static function tearDownAfterClass(): void
	{
		Feed::$host = static::$host;
	}

	protected function setUp(): void
	{
		parent::setUp();

		$this->app = new App([
			'roots' => [
				'index' => static::TMP
			],
			'options' => [
				// the fixtures are served from the local filesystem,
				// which the default protocol allowlist blocks
				'remote' => ['protocols' => CURLPROTO_FILE]
			]
		]);
	}

	protected function tearDown(): void
	{
		parent::tearDown();
		Dir::remove(static::TMP);
	}

	protected function messages(Feed $feed): array
	{
		return array_map(fn ($e) => $e->getMessage(), $feed->exceptions());
	}

	/**
	 * Normalizes curl's wording for a missing local file
	 * which differs between versions
	 */
	protected function normalize(string $message): string
	{
		return str_replace('Could not open file', 'Couldn\'t open file', $message);
	}

	public static function compatibilityProvider(): array
	{
		return [
			'installed version is compatible' => [
				'3.0.0',
				[
					['plugin' => '^3.0', 'kirby' => '^4.0 || ^5.0 || ^6.0', 'latest' => '3.0.1'],
					['plugin' => '^2.0', 'kirby' => '4.0-beta.2', 'latest' => '2.1.0']
				],
				Compatibility::Compatible,
				'3.0.0'
			],
			'update is compatible' => [
				'5.7.0',
				[
					['plugin' => '^6.0', 'kirby' => '^6.0', 'latest' => '6.0.1'],
					['plugin' => '^5.0', 'kirby' => '^4.3.1 || ^5.0', 'latest' => '5.7.0']
				],
				Compatibility::Update,
				'6.0.1'
			],
			'smallest update is preferred' => [
				'1.0.0',
				[
					['plugin' => '^3.0', 'kirby' => '^6.0', 'latest' => '3.0.1'],
					['plugin' => '^2.0', 'kirby' => '^5.0 || ^6.0', 'latest' => '2.1.0']
				],
				Compatibility::Update,
				'2.1.0'
			],
			'downgrade is not suggested' => [
				'5.0.0',
				[
					['plugin' => '^2.0', 'kirby' => '>=3.0', 'latest' => '2.1.0']
				],
				Compatibility::Incompatible
			],
			'no compatible version' => [
				'2.1.0',
				[
					['plugin' => '^2.0', 'kirby' => '^3.8 || ^4.0 || ^5.0', 'latest' => '2.1.0']
				],
				Compatibility::Incompatible
			],
			'entry without latest version' => [
				'3.0.0',
				[
					['plugin' => '^3.0', 'kirby' => '^6.0', 'latest' => '']
				],
				Compatibility::Compatible,
				'3.0.0'
			],
			'invalid constraint' => [
				'5.7.0',
				[
					['plugin' => '^6.0', 'kirby' => 'invalid', 'latest' => '6.0.1']
				],
				Compatibility::Unknown
			],
			'compatible entry next to an invalid one' => [
				'3.0.0',
				[
					['plugin' => '^3.0', 'kirby' => 'invalid', 'latest' => '3.0.1'],
					['plugin' => '^3.0', 'kirby' => '^6.0', 'latest' => '3.0.1']
				],
				Compatibility::Compatible,
				'3.0.0'
			],
			'installed version newer than the data' => [
				'3.1.0',
				[
					['plugin' => '^3.0', 'kirby' => '^5.0', 'latest' => '3.0.1']
				],
				Compatibility::Unknown,
				null,
				'3.0.1'
			],
			'installed version newer than the data is compatible' => [
				'3.1.0',
				[
					['plugin' => '^3.0', 'kirby' => '^6.0', 'latest' => '3.0.1']
				],
				Compatibility::Compatible,
				'3.1.0',
				'3.0.1'
			],
			'no compatibility data' => [
				'2.1.0',
				[],
				Compatibility::Unknown
			]
		];
	}

	#[DataProvider('compatibilityProvider')]
	public function testCompatibility(
		string $version,
		array $rows,
		Compatibility $status,
		string|null $compatible = null,
		string|null $latest = null
	): void {
		$feed = new Feed(['compatibility' => $rows, 'latest' => $latest], 'getkirby/test');

		$this->assertSame($status, $feed->compatibility('6.0.0', $version));
		$this->assertSame($compatible, $feed->compatibleVersion('6.0.0', $version));
	}

	public function testCompatibilityInvalidConstraint(): void
	{
		$feed = new Feed([
			'compatibility' => [
				['plugin' => '^6.0', 'kirby' => 'invalid', 'latest' => '6.0.1']
			]
		], 'getkirby/test');

		$this->assertSame([
			'Invalid constraint "invalid" in compatibility for plugin getkirby/test'
		], $this->messages($feed));
		$this->assertSame(Compatibility::Unknown, $feed->compatibility('6.0.0', '5.7.0'));
	}

	public function testCompatibilityInvalidVersion(): void
	{
		$feed = new Feed([
			'compatibility' => [
				['plugin' => '^3.0', 'kirby' => '^6.0', 'latest' => '3.0.1']
			]
		], 'getkirby/test');

		$this->assertSame(Compatibility::Unknown, $feed->compatibility('6.0.0', 'not a version'));
		$this->assertNull($feed->compatibleVersion('6.0.0', 'not a version'));
		$this->assertSame(Compatibility::Unknown, $feed->compatibility('not a version', '2.0.0'));
		$this->assertSame([
			'Invalid version for plugin getkirby/test@not a version'
		], $this->messages($feed));
	}

	public function testCompatibilityMissingConstraint(): void
	{
		$feed = new Feed([
			'compatibility' => [
				['plugin' => '^6.0', 'latest' => '6.0.1']
			]
		], 'getkirby/test');

		$this->assertSame(Compatibility::Unknown, $feed->compatibility('6.0.0', '5.7.0'));
		$this->assertSame([
			'Missing constraint kirby in compatibility for plugin getkirby/test'
		], $this->messages($feed));
	}

	public function testIsPhpEndOfLife(): void
	{
		$feed = new Feed([
			'php' => [
				'8.2' => '2025-12-31',
				'8.3' => '9999-12-31',
				'8.4' => 'not a date',
				'8.5' => 1234
			]
		]);

		$this->assertTrue($feed->isPhpEndOfLife('8.2'));
		$this->assertFalse($feed->isPhpEndOfLife('8.3'));
		$this->assertFalse($feed->isPhpEndOfLife('8.4'));
		$this->assertFalse($feed->isPhpEndOfLife('8.5'));
		$this->assertFalse($feed->isPhpEndOfLife('8.6'));
	}

	public function testLatest(): void
	{
		$this->assertSame('1.2.3', (new Feed(['latest' => '1.2.3']))->latest());
		$this->assertNull((new Feed(['latest' => 123]))->latest());
		$this->assertNull((new Feed([]))->latest());
	}

	public function testLoad(): void
	{
		$feed = Feed::load($this->app, version: '1.0.0');

		$this->assertSame('2.0.0', $feed->latest());
		$this->assertSame(
			['latest' => '2.0.0', '_version' => '1.0.0'],
			$this->app->cache('updates')->get('security')
		);
	}

	public function testLoadCache(): void
	{
		$this->app->cache('updates')->set('security', [
			'latest'   => '3.0.0',
			'_version' => '1.0.0'
		]);

		$feed = Feed::load($this->app, version: '1.0.0');
		$this->assertSame('3.0.0', $feed->latest());

		// the cache is outdated after an update
		$feed = Feed::load($this->app, version: '1.0.1');
		$this->assertSame('2.0.0', $feed->latest());
	}

	public function testLoadCachedError(): void
	{
		$this->app->cache('updates')->set('plugins/getkirby/test', 'Previous error');

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Previous error');

		Feed::load($this->app, 'getkirby/test', '1.0.0');
	}

	public function testLoadCacheDisabled(): void
	{
		$app = $this->app->clone([
			'options' => [
				'cache' => ['updates' => false]
			]
		]);

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Cannot check for updates without a working "updates" cache');

		Feed::load($app, version: '1.0.0');
	}

	public function testLoadInvalidJson(): void
	{
		$message = 'Could not load update data for plugin getkirby/invalid-json: Invalid JSON data';

		try {
			Feed::load($this->app, 'getkirby/invalid-json', '1.0.0');
		} catch (Exception $e) {
			$this->assertSame($message, $e->getMessage());
		}

		// the error is cached to avoid repeated requests
		$this->assertSame(
			$message,
			$this->app->cache('updates')->get('plugins/getkirby/invalid-json')
		);
	}

	public function testLoadNotFound(): void
	{
		$message = 'Could not load update data for plugin getkirby/missing: Couldn\'t open file ' .
			static::FIXTURES . '/plugins/getkirby/missing.json';

		try {
			Feed::load($this->app, 'getkirby/missing', '1.0.0');
		} catch (Exception $e) {
			$this->assertSame($message, $this->normalize($e->getMessage()));
		}

		// the error is cached to avoid repeated requests
		$this->assertSame(
			$message,
			$this->normalize($this->app->cache('updates')->get('plugins/getkirby/missing'))
		);
	}

	public function testLoadPlugin(): void
	{
		$feed = Feed::load($this->app, 'getkirby/public', '1.0.0');

		$this->assertSame('99999.9.9', $feed->latest());
		$this->assertSame(
			'1.0.0',
			$this->app->cache('updates')->get('plugins/getkirby/public')['_version']
		);
	}

	public function testMessages(): void
	{
		$feed = new Feed([
			'messages' => [
				['text' => 'A', 'kirby' => '>=1.0.0', 'php' => '*'],
				['text' => 'B', 'kirby' => '<1.0.0', 'php' => '*'],
				['text' => 'C', 'kirby' => '*', 'php' => '8.*']
			]
		]);

		$this->assertSame([
			['text' => 'A', 'kirby' => '>=1.0.0', 'php' => '*'],
			['text' => 'C', 'kirby' => '*', 'php' => '8.*']
		], $feed->messages(['kirby' => '1.0.0', 'php' => '8.3.0']));

		// without a version for each constraint
		$this->assertSame([], $feed->messages(['kirby' => '1.0.0']));

		$this->assertSame([], (new Feed([]))->messages(['kirby' => '1.0.0']));
	}

	public function testMessagesInvalidConstraint(): void
	{
		$feed = new Feed([
			'messages' => [
				['text' => 'A', 'kirby' => '1.0.0-1.0.9', 'php' => '*']
			]
		]);

		$this->assertSame([], $feed->messages(['kirby' => '1.0.0', 'php' => '8.3.0']));
		$this->assertSame([
			'Invalid constraint "1.0.0-1.0.9" in messages for Kirby'
		], $this->messages($feed));
	}

	public function testMessagesMissingConstraint(): void
	{
		$feed = new Feed([
			'messages' => [
				['text' => 'A', 'kirby' => '*']
			]
		]);

		$this->assertSame([], $feed->messages(['kirby' => '1.0.0', 'php' => '8.3.0']));
		$this->assertSame([
			'Missing constraint php in messages for Kirby'
		], $this->messages($feed));
	}

	public function testMessagesPlugin(): void
	{
		$feed = new Feed([
			'messages' => [
				['text' => 'A', 'kirby' => '*', 'php' => '*', 'plugin' => '<2.0.0'],
				['text' => 'B', 'kirby' => '*', 'php' => '*']
			]
		], 'getkirby/test');

		$this->assertSame([
			['text' => 'A', 'kirby' => '*', 'php' => '*', 'plugin' => '<2.0.0']
		], $feed->messages(['kirby' => '6.0.0', 'php' => '8.3.0', 'plugin' => '1.0.0']));

		$this->assertSame([
			'Missing constraint plugin in messages for plugin getkirby/test'
		], $this->messages($feed));
	}

	public function testRelease(): void
	{
		$feed = new Feed(static::versions());

		$release = $feed->release('2.1.0');
		$this->assertTrue($release->isLatest());

		// skips the entry for versions without vulnerabilities
		$release = $feed->release('2.0.0');
		$this->assertFalse($release->isLatest());
		$this->assertSame('2.1.0', $release->latest());

		$release = $feed->release('1.0.0');
		$this->assertTrue($release->isEndOfLife());
		$this->assertSame('https://getkirby.com/1-is-eol', $release->link());

		$this->assertSame([], $feed->exceptions());
	}

	public function testReleaseInvalidConstraint(): void
	{
		$feed = new Feed([
			'versions' => [
				'invalid' => ['status' => 'latest'],
				'*'       => ['status' => 'active-support']
			]
		]);

		$this->assertFalse($feed->release('1.0.0')->isLatest());
		$this->assertSame([
			'Invalid constraint "invalid" in versions for Kirby'
		], $this->messages($feed));
	}

	#[TestWith([null])]
	#[TestWith(['latest'])]
	public function testReleaseInvalidEntry(string|null $entry): void
	{
		$feed = new Feed([
			'versions' => [
				'1.*' => $entry,
				'*'   => ['status' => 'latest']
			]
		]);

		// the invalid entry should be skipped
		$this->assertCount(1, $feed->releases());
		$this->assertTrue($feed->release('1.0.0')->isLatest());
		$this->assertSame([
			'Invalid entry "1.*" in versions for Kirby'
		], $this->messages($feed));
	}

	public function testReleaseNotFound(): void
	{
		$feed = new Feed(static::versions());

		$this->assertNull($feed->release('0.5.0'));
		$this->assertSame([
			'No matching version entry found for Kirby@0.5.0'
		], $this->messages($feed));
	}

	public function testReleases(): void
	{
		$feed     = new Feed(static::versions());
		$releases = $feed->releases();

		// without the entry for versions without vulnerabilities
		$this->assertCount(3, $releases);
		$this->assertContainsOnlyInstancesOf(Release::class, $releases);
		$this->assertSame('1.9.0', $releases[2]->latest());

		$this->assertSame([], (new Feed([]))->releases());
	}

	public function testSupportsPhp(): void
	{
		$feed = new Feed([
			'versions' => [
				'6.0.0' => ['status' => 'latest'],
				'6.*'   => ['status' => 'active-support', 'php' => '~8.3.0 || ~8.4.0'],
				'5.*'   => ['status' => 'security-support', 'php' => '~8.2.0 || ~8.3.0']
			]
		]);

		// entries without PHP versions are skipped
		$this->assertTrue($feed->supportsPhp('6.0.0', '8.3.10'));
		$this->assertFalse($feed->supportsPhp('6.0.0', '8.2.29'));
		$this->assertTrue($feed->supportsPhp('5.6.4', '8.2.29'));
		$this->assertNull($feed->supportsPhp('4.9.8', '8.2.29'));
		$this->assertSame([], $feed->exceptions());
	}

	public function testSupportsPhpInvalidConstraint(): void
	{
		$feed = new Feed([
			'versions' => [
				'6.0.0' => ['status' => 'latest', 'php' => 'invalid'],
				'6.*'   => ['status' => 'active-support', 'php' => '~8.3.0']
			]
		]);

		// entries with an invalid constraint are skipped
		$this->assertTrue($feed->supportsPhp('6.0.0', '8.3.10'));
		$this->assertSame([
			'Invalid constraint "invalid" in versions for Kirby'
		], $this->messages($feed));
	}

	public function testSupportsPhpWithoutData(): void
	{
		$feed = new Feed([
			'versions' => [
				'6.*' => ['status' => 'active-support']
			]
		]);

		$this->assertNull($feed->supportsPhp('6.0.0', '8.3.10'));
	}

	public function testUrl(): void
	{
		$feed = new Feed([
			'urls' => [
				'>=2.0.0' => [
					'upgrade' => 'https://getkirby.com/upgrade/{{ current }}'
				],
				'*' => [
					'changes' => 'https://getkirby.com/releases/{{ version }}',
					'upgrade' => 'https://getkirby.com/old-upgrade'
				]
			]
		]);

		// falls through to the next entry with the purpose
		$this->assertSame('https://getkirby.com/releases/2.1.0', $feed->url('2.1.0', 'changes'));
		$this->assertSame('https://getkirby.com/upgrade/1.0.0', $feed->url('2.1.0', 'upgrade', '1.0.0'));
		$this->assertSame('https://getkirby.com/old-upgrade', $feed->url('1.0.0', 'upgrade'));
		$this->assertSame([], $feed->exceptions());
	}

	public function testUrlNotFound(): void
	{
		$feed = new Feed([
			'urls' => [
				'invalid' => ['changes' => 'https://getkirby.com']
			]
		], 'getkirby/test');

		$this->assertNull($feed->url('1.0.0', 'changes'));
		$this->assertSame([
			'Invalid constraint "invalid" in urls for plugin getkirby/test',
			'No matching URL found for plugin getkirby/test@1.0.0'
		], $this->messages($feed));
	}

	public function testVulnerabilities(): void
	{
		$feed = new Feed([
			'incidents' => [
				['affected' => '<=1.0.0', 'description' => 'A', 'severity' => 'low'],
				['affected' => '<=2.0.0', 'description' => 'B', 'severity' => 'critical'],
				['affected' => '<=0.5.0', 'description' => 'C', 'severity' => 'high'],
			]
		]);

		$vulnerabilities = $feed->vulnerabilities('1.0.0');

		$this->assertContainsOnlyInstancesOf(Vulnerability::class, $vulnerabilities);
		$this->assertSame(
			['B', 'A'],
			array_map(fn ($vulnerability) => $vulnerability->toArray()['description'], $vulnerabilities)
		);
		$this->assertSame([], $feed->exceptions());
		$this->assertSame([], (new Feed([]))->vulnerabilities('1.0.0'));
	}

	public function testVulnerabilitiesForMarkedVersions(): void
	{
		$incidents = [
			['affected' => '<=2.1.0', 'description' => 'A']
		];

		$feed = new Feed([...static::versions(), 'incidents' => $incidents]);

		$this->assertSame([], $feed->vulnerabilities('2.1.0'));
		$this->assertSame([], $feed->vulnerabilities('2.0.0'));
		$this->assertSame([], $feed->vulnerabilities('1.5.0'));
		$this->assertCount(1, $feed->vulnerabilities('1.4.9'));

		// markers apply regardless of their position
		$feed = new Feed([
			'versions' => [
				'*'       => ['status' => 'active-support'],
				'>=1.5.0' => ['status' => 'no-vulnerabilities']
			],
			'incidents' => $incidents
		]);

		$this->assertSame([], $feed->vulnerabilities('1.5.0'));
		$this->assertCount(1, $feed->vulnerabilities('1.4.9'));
	}

	public function testVulnerabilitiesInvalidConstraint(): void
	{
		$feed = new Feed([
			'incidents' => [
				['affected' => 'invalid'],
				['severity' => 'high']
			]
		], 'getkirby/test');

		// constraints are checked when parsing the data
		$this->assertSame([
			'Invalid constraint "invalid" in incidents for plugin getkirby/test',
			'Missing constraint affected in incidents for plugin getkirby/test'
		], $this->messages($feed));

		$this->assertSame([], $feed->vulnerabilities('1.0.0'));
		$this->assertSame([], $feed->vulnerabilities('2.0.0'));
		$this->assertCount(2, $feed->exceptions());
	}

	public function testVulnerabilitiesInvalidVersion(): void
	{
		$feed = new Feed([
			'incidents' => [
				['affected' => '<=1.0.0'],
				['affected' => '<=2.0.0']
			]
		]);

		$this->assertSame([], $feed->vulnerabilities('not a version'));
		$this->assertSame([], $feed->vulnerabilities('not a version'));
		$this->assertSame([
			'Invalid version for Kirby@not a version'
		], $this->messages($feed));
	}

	public function testVulnerabilitiesUnstable(): void
	{
		$feed = new Feed([
			'versions' => [
				'2.0.0' => ['status' => 'latest']
			],
			'incidents' => [
				['affected' => '<=2.0.0', 'description' => 'A']
			]
		]);

		// unstable releases count like their stable release,
		// but markers only apply to the exact version
		$this->assertCount(1, $feed->vulnerabilities('2.0.0-rc.1'));
		$this->assertSame([], $feed->vulnerabilities('2.0.0'));
	}

	protected static function versions(): array
	{
		return [
			'latest'   => '2.1.0',
			'versions' => [
				'2.1.0'   => ['status' => 'latest'],
				'>=1.5.0' => ['status' => 'no-vulnerabilities'],
				'2.*'     => ['status' => 'active-support', 'latest' => '2.1.0'],
				'1.*'     => [
					'status'      => 'end-of-life',
					'latest'      => '1.9.0',
					'status-link' => 'https://getkirby.com/1-is-eol'
				]
			]
		];
	}
}
