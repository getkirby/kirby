<?php

namespace Kirby\Cms;

use Kirby\Cms\Updates\Compatibility;
use Kirby\Cms\Updates\Feed;
use Kirby\Cms\Updates\MockApp;
use Kirby\Cms\Updates\Status;
use Kirby\Data\Json;
use Kirby\Filesystem\Dir;
use Kirby\Plugin\Plugin;
use Kirby\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;

#[CoversClass(Updates::class)]
class UpdatesTest extends TestCase
{
	public const string FIXTURES = __DIR__ . '/fixtures/UpdatesTest';
	public const string TMP      = KIRBY_TMP_DIR . '/Cms.Updates';

	protected static array $data = [];
	protected static string $host;

	public static function setUpBeforeClass(): void
	{
		static::$host = Feed::$host;
		Feed::$host = 'file://' . static::FIXTURES . '/getkirby.com';
	}

	public static function tearDownAfterClass(): void
	{
		Feed::$host = static::$host;
	}

	protected function tearDown(): void
	{
		parent::tearDown();
		Dir::remove(static::TMP);
	}

	protected function app(string $version, string|null $activation = null): MockApp
	{
		MockApp::$version = $version;
		$app = new MockApp([
			'roots' => [
				'index' => static::TMP
			],
			'options' => [
				// the fixtures are served from the local filesystem,
				// which the default protocol allowlist blocks
				'remote' => ['protocols' => CURLPROTO_FILE]
			]
		]);

		$property = new ReflectionProperty($app->system(), 'license');
		$property->setValue($app->system(), new License(activation: $activation));

		return $app;
	}

	protected static function data(string $name): array
	{
		if (isset(static::$data[$name]) === true) {
			return static::$data[$name];
		}

		$path = static::FIXTURES . '/logic/' . $name . '.json';
		$json = Json::read($path);

		// dynamically insert the current PHP version
		// because we cannot mock it easily
		if (isset($json['php']['<CURRENT>']) === true) {
			$json['php'][PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION] = $json['php']['<CURRENT>'];
			unset($json['php']['<CURRENT>']);
		}

		return static::$data[$name] = $json;
	}

	/**
	 * Returns the exception messages; curl's wording for a missing
	 * local file differs between versions, so it is normalized
	 */
	protected function exceptions(Updates $updates): array
	{
		return array_map(
			fn ($e) => str_replace('Could not open file', 'Couldn\'t open file', $e->getMessage()),
			$updates->exceptions()
		);
	}

	protected function plugin(string|null $version): Plugin
	{
		// ensure a global app object is initialized for message filtering
		$this->app('88888.8.8');

		return new Plugin(
			name: 'getkirby/test',
			info: [
				'version' => $version
			]
		);
	}

	public function testCompatibility(): void
	{
		$updates = new Updates($this->plugin('2.1.0'), data: [
			'compatibility' => [
				['plugin' => '^3.0', 'kirby' => '^6.0', 'latest' => '3.0.1']
			]
		]);

		$this->assertSame(Compatibility::Update, $updates->compatibility('6.0.0'));
	}

	public function testCompatibilityWithoutData(): void
	{
		$updates = new Updates($this->plugin('77777.7.7'));
		$this->assertSame(Compatibility::Unknown, $updates->compatibility('6.0.0'));

		$updates = new Updates($this->plugin(null), data: [
			'compatibility' => [
				['plugin' => '*', 'kirby' => '*', 'latest' => '1.0.0']
			]
		]);
		$this->assertSame(Compatibility::Unknown, $updates->compatibility('6.0.0'));
	}

	public function testCompatibleVersion(): void
	{
		$updates = new Updates($this->plugin('2.1.0'), data: [
			'compatibility' => [
				['plugin' => '^3.0', 'kirby' => '^6.0', 'latest' => '3.0.1']
			]
		]);

		$this->assertSame('3.0.1', $updates->compatibleVersion('6.0.0'));

		// without data
		$updates = new Updates($this->plugin('77777.7.7'));
		$this->assertNull($updates->compatibleVersion('6.0.0'));
	}

	public function testConstruct(): void
	{
		$updates = new Updates($this->app('88888.8.5'));

		$this->assertSame(Status::Update, $updates->status());
		$this->assertSame('88888.8.8', $updates->targetVersion());
		$this->assertSame([], $updates->exceptions());
	}

	public function testConstructWithoutData(): void
	{
		$updates = new Updates($this->plugin('77777.7.7'));

		$this->assertSame(Status::Error, $updates->status());
		$this->assertNull($updates->latestVersion());
		$this->assertNull($updates->messages());
		$this->assertNull($updates->vulnerabilities());
		$this->assertSame([
			'Could not load update data for plugin getkirby/test: Couldn\'t open file ' .
			static::FIXTURES . '/getkirby.com/plugins/getkirby/test.json'
		], $this->exceptions($updates));
	}

	public function testExceptions(): void
	{
		$updates = new Updates($this->app('77777.7.7'), data: []);

		$this->assertSame([
			'No matching version entry found for Kirby@77777.7.7',
			'No matching URL found for Kirby@77777.7.7'
		], $this->exceptions($updates));
	}

	public function testExceptionsFromMessages(): void
	{
		// the full check runs on construction, so errors in
		// messages are included without calling `::messages()`
		$updates = new Updates(
			$this->app('77777.7.7'),
			data: static::data('missing-constraint-message')
		);

		$this->assertSame([
			'Missing constraint kirby in messages for Kirby',
			'Missing constraint php in messages for Kirby'
		], $this->exceptions($updates));
	}

	public function testHasMajor(): void
	{
		$this->assertTrue($this->updates('5.6.4')->hasMajor());
		$this->assertFalse($this->updates('6.0.0')->hasMajor());
		$this->assertFalse($this->updates('7.0.0')->hasMajor());
		$this->assertFalse((new Updates($this->plugin('5.6.4')))->hasMajor());
	}

	public function testIsEndOfLife(): void
	{
		$this->assertTrue($this->updates('4.9.8')->isEndOfLife());
		$this->assertFalse($this->updates('5.6.4')->isEndOfLife());
	}

	public function testIsSecurityOnly(): void
	{
		$app = $this->app('77777.6.0');

		$this->assertFalse((new Updates($app, false, []))->isSecurityOnly());
		$this->assertTrue((new Updates($app, true, []))->isSecurityOnly());
	}

	public function testIsUnreleased(): void
	{
		$this->assertTrue($this->updates('7.0.0')->isUnreleased());
		$this->assertFalse($this->updates('6.0.0')->isUnreleased());
	}

	public function testIsUpToDate(): void
	{
		$this->assertTrue($this->updates('6.0.0')->isUpToDate());
		$this->assertFalse($this->updates('5.6.4')->isUpToDate());
	}

	public function testIsVulnerable(): void
	{
		$this->assertTrue((new Updates($this->app('77777.1.2'), data: static::data('basic')))->isVulnerable());
		$this->assertFalse((new Updates($this->app('88888.8.8'), data: static::data('basic')))->isVulnerable());

		// without data
		$this->assertFalse((new Updates($this->plugin('77777.1.2')))->isVulnerable());
	}

	public function testLabel(): void
	{
		$updates = new Updates($this->app('77777.7.6'), data: static::data('basic'));
		$this->assertSame('Free update 77777.7.7 available', $updates->label());

		$updates = new Updates($this->app('88888.8.8'), data: static::data('basic'));
		$this->assertSame('Up to date', $updates->label());
	}

	public static function messagesProvider(): array
	{
		$vulnerability = [
			'text' => 'Your installation might be affected by the following vulnerability (high severity): Some incident',
			'link' => 'https://getkirby.com/security/some-incident',
			'icon' => 'bug'
		];

		$eol = [
			'text' => 'Your installed Kirby version has reached end-of-life and will not receive further security updates',
			'link' => 'https://getkirby.com/security/end-of-life',
			'icon' => 'bell'
		];

		return [
			'Custom message' => [
				'app',
				'77777.6.0',
				'basic',
				[
					[
						'text'  => 'Some message that matches',
						'kirby' => '77777.6.0',
						'php'   => '*'
					]
				]
			],
			'Vulnerability (Kirby)' => [
				'app',
				'77777.1.2',
				'basic',
				[$vulnerability]
			],
			'Vulnerability (plugin)' => [
				'plugin',
				'77777.1.2',
				'basic',
				[
					[
						'text' => 'Your installation might be affected by the following vulnerability ' .
							'in the getkirby/test plugin (high severity): Some incident',
						'link' => 'https://getkirby.com/security/some-incident',
						'icon' => 'bug'
					]
				]
			],
			'Vulnerability without version entry' => [
				'app',
				'77777.4.3',
				'no-version-entry',
				[$vulnerability]
			],
			'EOL (Kirby)' => [
				'app',
				'44444.1.2',
				'basic',
				[$vulnerability, $eol]
			],
			'EOL (Kirby with custom link)' => [
				'app',
				'44444.1.2',
				'eol-link',
				[
					$vulnerability,
					[...$eol, 'link' => 'https://getkirby.com/44444-is-eol']
				]
			],
			'EOL (plugin)' => [
				'plugin',
				'44444.1.2',
				'basic',
				[
					[
						'text' => 'Your installation might be affected by the following vulnerability ' .
							'in the getkirby/test plugin (high severity): Some incident',
						'link' => 'https://getkirby.com/security/some-incident',
						'icon' => 'bug'
					],
					[
						'text' => 'Your installed version of the getkirby/test plugin has reached ' .
							'end-of-life and will not receive further security updates',
						'link' => 'https://getkirby.com/security/end-of-life',
						'icon' => 'bell'
					]
				]
			],
			'EOL (PHP)' => [
				'app',
				'88888.8.8',
				'php',
				[
					[
						'text' => 'Your installed PHP release ' .
							PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION .
							' has reached end-of-life and will not receive further security updates',
						'link' => 'https://getkirby.com/security/php-end-of-life',
						'icon' => 'bell'
					]
				]
			],
		];
	}

	#[DataProvider('messagesProvider')]
	public function testMessages(
		string $type,
		string $version,
		string $data,
		array $expected
	): void {
		$updates = new Updates($this->$type($version), data: static::data($data));
		$this->assertSame($expected, $updates->messages());
	}

	public function testMessagesTranslation(): void
	{
		$app     = $this->app('44444.1.0');
		$updates = new Updates($app, data: static::data('basic'));

		// the translation is set after the update check
		$app->setCurrentTranslation('de');

		$this->assertSame([
			'Deine Installation könnte von folgender Sicherheitslücke betroffen sein (high severity): Some incident',
			'Deine Kirby Installation ist veraltet und erhält keine weiteren Sicherheitsupdates'
		], array_column($updates->messages(), 'text'));

		// later changes should be respected as well
		$app->setCurrentTranslation('en');

		$this->assertSame([
			'Your installation might be affected by the following vulnerability (high severity): Some incident',
			'Your installed Kirby version has reached end-of-life and will not receive further security updates'
		], array_column($updates->messages(), 'text'));
	}

	public static function statusProvider(): array
	{
		$basic = static::data('basic');

		return [
			'Up to date' => [
				'app', ['88888.8.8'], false, $basic,
				Status::UpToDate, null, 'https://getkirby.com/releases/88888.8.8'
			],
			'Unreleased' => [
				'app', ['88888.8.9-rc.1'], false, $basic,
				Status::Unreleased, null, null
			],
			'Security update' => [
				'app', ['77777.1.2'], false, $basic,
				Status::SecurityUpdate, '77777.5.5', 'https://getkirby.com/old-releases/77777.5.5'
			],
			'Security update (unstable release)' => [
				'app', ['77777.0.0-rc.1'], false, $basic,
				Status::SecurityUpdate, '77777.5.5', 'https://getkirby.com/old-releases/77777.5.5'
			],
			'Security update (cascading incidents)' => [
				'app', ['77777.1.2'], false, static::data('incidents-cascade'),
				Status::SecurityUpdate, '77777.5.5', 'https://getkirby.com/releases/77777.5.5'
			],
			'Security update (plugin)' => [
				'plugin', ['77777.1.2'], false, $basic,
				Status::SecurityUpdate, '77777.5.5', 'https://getkirby.com/old-releases/77777.5.5'
			],
			'Security upgrade' => [
				'app', ['55555.1.2'], false, $basic,
				Status::SecurityUpgrade, '88888.8.8', 'https://getkirby.com/releases/88888'
			],
			'Security upgrade (incidents loop)' => [
				'app', ['77777.1.2'], false, static::data('incidents-loop'),
				Status::SecurityUpgrade, '88888.8.8', 'https://getkirby.com/releases/88888'
			],
			'Security update (fix marked as without vulnerabilities)' => [
				'app', ['77777.1.2'], false, [
					...static::data('incidents-loop'),
					'versions' => [
						'>=77777.5.5' => ['status' => 'no-vulnerabilities'],
						...static::data('incidents-loop')['versions']
					]
				],
				Status::SecurityUpdate, '77777.5.5', 'https://getkirby.com/releases/77777.5.5'
			],
			'Security upgrade (version entry without latest)' => [
				'app', ['77777.4.0'], false, static::data('version-entry-without-latest'),
				Status::SecurityUpgrade, '88888.8.8', 'https://getkirby.com/releases/88888'
			],
			'Not vulnerable (marked as without vulnerabilities)' => [
				'app', ['77777.7.6'], true, $basic,
				Status::NotVulnerable, null, 'https://getkirby.com/old-releases/77777.7.6'
			],
			'Not vulnerable (not affected)' => [
				'app', ['66666.6.5'], true, $basic,
				Status::NotVulnerable, null, 'https://getkirby.com/old-releases/66666.6.5'
			],
			'Update' => [
				'app', ['77777.7.6'], false, $basic,
				Status::Update, '77777.7.7', 'https://getkirby.com/old-releases/77777.7.7'
			],
			'Update (free major)' => [
				'app', ['66666.6.6', '2023-11-28'], false, $basic,
				Status::Update, '77777.7.7', 'https://getkirby.com/old-releases/77777.0'
			],
			'Upgrade (without license)' => [
				'app', ['77777.7.7'], false, $basic,
				Status::Upgrade, '88888.8.8', 'https://getkirby.com/releases/88888'
			],
			'Upgrade (with inactive license)' => [
				'app', ['77777.7.7', '2023-11-28'], false, $basic,
				Status::Upgrade, '88888.8.8', 'https://getkirby.com/releases/88888'
			],
			'Upgrade (version entry without latest)' => [
				'app', ['77777.7.5'], false, static::data('version-entry-without-latest'),
				Status::Upgrade, '88888.8.8', 'https://getkirby.com/releases/88888'
			],
			'Upgrade (without latest version)' => [
				'app', ['77777.7.7'], false, static::data('no-latest'),
				Status::Upgrade, null, 'https://getkirby.com/releases/88888'
			],
			'Error (empty data)' => [
				'app', ['77777.7.7'], false, [],
				Status::Error, null, null
			],
			'Error (without version entry)' => [
				'app', ['77777.7.7'], false, static::data('no-version-entry'),
				Status::Error, null, 'https://getkirby.com/releases/77777.7.7'
			],
			'Error (plugin without version)' => [
				'plugin', [null], false, $basic,
				Status::Error, null, 'https://getkirby.com/releases/88888.8.8'
			],
		];
	}

	#[DataProvider('statusProvider')]
	public function testStatus(
		string $type,
		array $package,
		bool $securityOnly,
		array $data,
		Status $status,
		string|null $target,
		string|null $url
	): void {
		$updates = new Updates($this->$type(...$package), $securityOnly, $data);

		$this->assertSame($status, $updates->status());
		$this->assertSame($target, $updates->targetVersion());
		$this->assertSame($url, $updates->url());
	}

	public function testSupportsPhp(): void
	{
		$updates = new Updates($this->app('88888.8.8'), data: [
			'versions' => [
				'99999.*' => ['status' => 'active-support', 'php' => '<5.0']
			]
		]);

		$this->assertFalse($updates->supportsPhp('99999.0.0', '8.3.10'));
		$this->assertNull($updates->supportsPhp('77777.0.0', '8.3.10'));

		// without data
		$updates = new Updates($this->plugin('77777.7.7'));
		$this->assertNull($updates->supportsPhp('77777.7.7', '8.3.10'));
	}

	public function testToArray(): void
	{
		$updates = new Updates($this->app('77777.7.6'), data: static::data('basic'));

		$this->assertSame([
			'currentVersion' => '77777.7.6',
			'icon'           => 'info',
			'label'          => 'Free update 77777.7.7 available',
			'latestVersion'  => '88888.8.8',
			'pluginName'     => null,
			'theme'          => 'info',
			'url'            => 'https://getkirby.com/old-releases/77777.7.7'
		], $updates->toArray());

		$updates = new Updates($this->plugin(null), data: []);

		$this->assertSame([
			'currentVersion' => '?',
			'icon'           => 'question',
			'label'          => 'Could not check for updates',
			'latestVersion'  => '?',
			'pluginName'     => 'getkirby/test',
			'theme'          => 'passive',
			'url'            => null
		], $updates->toArray());
	}

	public function testVulnerabilities(): void
	{
		$incident = [
			'affected'    => '<=66666.5.4 || 77777.0.0 - 77777.5.4',
			'description' => 'Some incident',
			'fixed'       => '66666.5.5, 77777.5.5',
			'link'        => 'https://getkirby.com/security/some-incident',
			'severity'    => 'high'
		];

		$updates = new Updates($this->app('77777.1.2'), data: static::data('basic'));
		$this->assertSame([$incident], $updates->vulnerabilities());

		// also without a matching version entry
		$updates = new Updates($this->app('77777.4.3'), data: static::data('no-version-entry'));
		$this->assertSame([$incident], $updates->vulnerabilities());

		// marked as without vulnerabilities
		$updates = new Updates($this->app('77777.7.6'), data: static::data('basic'));
		$this->assertSame([], $updates->vulnerabilities());
	}

	protected function updates(string $version): Updates
	{
		return new Updates($this->app($version), data: [
			'latest'   => '6.0.0',
			'versions' => [
				'6.0.0' => ['status' => 'latest'],
				'6.*'   => ['status' => 'active-support', 'latest' => '6.0.0'],
				'5.*'   => ['status' => 'security-support', 'latest' => '5.6.4'],
				'4.*'   => ['status' => 'end-of-life', 'latest' => '4.9.8']
			]
		]);
	}
}
