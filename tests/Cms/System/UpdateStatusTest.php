<?php

namespace Kirby\Cms\System;

use Kirby\Cms\License;
use Kirby\Data\Json;
use Kirby\Filesystem\Dir;
use Kirby\Plugin\Plugin;
use Kirby\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;

#[CoversClass(UpdateStatus::class)]
class UpdateStatusTest extends TestCase
{
	public const FIXTURES = __DIR__ . '/fixtures/UpdateStatusTest';
	public const TMP      = KIRBY_TMP_DIR . '/Cms.System.UpdateStatus';

	protected static string $host;
	protected static array $data = [];

	public static function setUpBeforeClass(): void
	{
		static::$host = UpdateStatus::$host;
		UpdateStatus::$host = 'file://' . static::FIXTURES . '/getkirby.com';
	}

	public static function tearDownAfterClass(): void
	{
		UpdateStatus::$host = static::$host;
	}

	protected function tearDown(): void
	{
		Dir::remove(static::TMP);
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
				['status' => 'compatible', 'version' => null]
			],
			'update is compatible' => [
				'5.7.0',
				[
					['plugin' => '^6.0', 'kirby' => '^6.0', 'latest' => '6.0.1'],
					['plugin' => '^5.0', 'kirby' => '^4.3.1 || ^5.0', 'latest' => '5.7.0']
				],
				['status' => 'update', 'version' => '6.0.1']
			],
			'smallest update is preferred' => [
				'1.0.0',
				[
					['plugin' => '^3.0', 'kirby' => '^6.0', 'latest' => '3.0.1'],
					['plugin' => '^2.0', 'kirby' => '^5.0 || ^6.0', 'latest' => '2.1.0']
				],
				['status' => 'update', 'version' => '2.1.0']
			],
			'downgrade is not suggested' => [
				'5.0.0',
				[
					['plugin' => '^2.0', 'kirby' => '>=3.0', 'latest' => '2.1.0']
				],
				['status' => 'incompatible', 'version' => null]
			],
			'no compatible version' => [
				'2.1.0',
				[
					['plugin' => '^2.0', 'kirby' => '^3.8 || ^4.0 || ^5.0', 'latest' => '2.1.0']
				],
				['status' => 'incompatible', 'version' => null]
			],
			'compatible entry next to an invalid one' => [
				'3.0.0',
				[
					['plugin' => '^3.0', 'kirby' => 'invalid', 'latest' => '3.0.1'],
					['plugin' => '^3.0', 'kirby' => '^6.0', 'latest' => '3.0.1']
				],
				['status' => 'compatible', 'version' => null]
			],
			'entry without latest version' => [
				'3.0.0',
				[
					['plugin' => '^3.0', 'kirby' => '^6.0']
				],
				['status' => 'compatible', 'version' => null]
			],
			'installed version newer than the data' => [
				'3.1.0',
				[
					['plugin' => '^3.0', 'kirby' => '^5.0', 'latest' => '3.0.1']
				],
				['status' => 'unknown', 'version' => null],
				'3.0.1'
			],
			'installed version newer than the data is compatible' => [
				'3.1.0',
				[
					['plugin' => '^3.0', 'kirby' => '^6.0', 'latest' => '3.0.1']
				],
				['status' => 'compatible', 'version' => null],
				'3.0.1'
			],
			'no compatibility data' => [
				'2.1.0',
				[],
				['status' => 'unknown', 'version' => null]
			],
			'no installed version' => [
				null,
				[
					['plugin' => '^6.0', 'kirby' => '^6.0', 'latest' => '6.0.1']
				],
				['status' => 'unknown', 'version' => null]
			]
		];
	}

	#[DataProvider('compatibilityProvider')]
	public function testCompatibility(
		string|null $version,
		array $entries,
		array $expected,
		string|null $latest = null
	): void {
		$updateStatus = new UpdateStatus(
			$this->plugin($version),
			false,
			['compatibility' => $entries, 'latest' => $latest]
		);

		$this->assertSame($expected, $updateStatus->compatibility('6.0.0'));
	}

	public function testCompatibilityInvalidConstraint(): void
	{
		$updateStatus = new UpdateStatus($this->plugin('5.7.0'), false, [
			'compatibility' => [
				['plugin' => '^6.0', 'kirby' => 'invalid', 'latest' => '6.0.1']
			]
		]);

		$this->assertSame(
			['status' => 'unknown', 'version' => null],
			$updateStatus->compatibility('6.0.0')
		);
		$this->assertSame([
			'Error comparing version constraint for plugin getkirby/test while checking compatibility: Could not parse version constraint invalid: Invalid version string "invalid"'
		], $updateStatus->exceptionMessages());
	}

	public function testCompatibilityMissingConstraint(): void
	{
		$updateStatus = new UpdateStatus($this->plugin('5.7.0'), false, [
			'compatibility' => [
				['plugin' => '^6.0', 'latest' => '6.0.1']
			]
		]);

		$this->assertSame(
			['status' => 'unknown', 'version' => null],
			$updateStatus->compatibility('6.0.0')
		);
		$this->assertSame([
			'Missing constraint kirby for plugin getkirby/test while checking compatibility'
		], $updateStatus->exceptionMessages());
	}

	public function testIsSecurityOnly(): void
	{
		$app = $this->app('77777.6.0');

		$this->assertFalse((new UpdateStatus($app, false, []))->isSecurityOnly());
		$this->assertTrue((new UpdateStatus($app, true, []))->isSecurityOnly());
	}

	public function testLoadData(): void
	{
		$app = $this->app('88888.8.5');

		$updateStatus = new UpdateStatus($app);
		$this->assertSame('88888.8.8', $updateStatus->targetVersion());
		$this->assertSame([], $updateStatus->exceptionMessages());

		$this->assertSame([
			'latest' => '99999.9.9',
			'versions' => [
				'99999.9.9' => [
					'description' => 'Latest Kirby release',
					'status' => 'latest'
				],
				'*' => [
					'description' => 'Actively supported',
					'latest' => '88888.8.8',
					'status' => 'active-support',
					'initialRelease' => '2023-11-28'
				]
			],
			'urls' => [
				'*' => [
					'changes' => 'https://getkirby.com/releases/{{ version }}',
					'download' => 'https://repoofthefuture.com/{{ version }}.zip',
					'upgrade' => 'https://getkirby.com/releases/99999'
				]
			],
			'php' => [
				'8.0' => '2023-11-26',
				'8.1' => '2024-11-25',
				'8.2' => '2025-12-08',
				'8.3' => '2026-11-23',
			],
			'incidents' => [],
			'messages' => [],
			'_version' => '88888.8.5'
		], $app->cache('updates')->get('security'));
	}

	public function testLoadDataCacheKirby(): void
	{
		$app = $this->app('88888.8.5');
		$app->cache('updates')->set('security', [
			'_version' => '88888.8.5',
			'versions' => [
				'*' => [
					'latest' => '88888.8.6',
					'status' => 'active-support',
					'initialRelease' => '2023-11-28'
				]
			],
			'php' => [
				'8.0' => '2023-11-26',
				'8.1' => '2024-11-25',
				'8.2' => '2025-12-08',
				'8.3' => '2026-11-23'
			],
			'urls' => [
				'*' => [
					'changes' => 'https://getkirby.com/releases/{{ version }}'
				]
			]
		]);

		$updateStatus = new UpdateStatus($app);
		$this->assertSame('88888.8.6', $updateStatus->targetVersion());
		$this->assertSame([], $updateStatus->exceptionMessages());

		// cache shouldn't be used after an update
		MockApp::$version = '88888.8.6';

		$updateStatus = new UpdateStatus($app);
		$this->assertSame('88888.8.8', $updateStatus->targetVersion());
		$this->assertSame([], $updateStatus->exceptionMessages());

		$this->assertSame([
			'latest' => '99999.9.9',
			'versions' => [
				'99999.9.9' => [
					'description' => 'Latest Kirby release',
					'status' => 'latest'
				],
				'*' => [
					'description' => 'Actively supported',
					'latest' => '88888.8.8',
					'status' => 'active-support',
					'initialRelease' => '2023-11-28'
				]
			],
			'urls' => [
				'*' => [
					'changes' => 'https://getkirby.com/releases/{{ version }}',
					'download' => 'https://repoofthefuture.com/{{ version }}.zip',
					'upgrade' => 'https://getkirby.com/releases/99999'
				]
			],
			'php' => [
				'8.0' => '2023-11-26',
				'8.1' => '2024-11-25',
				'8.2' => '2025-12-08',
				'8.3' => '2026-11-23'
			],
			'incidents' => [],
			'messages' => [],
			'_version' => '88888.8.6'
		], $app->cache('updates')->get('security'));
	}

	public function testLoadDataCachePlugin(): void
	{
		$app = $this->app('88888.8.5');
		$app->cache('updates')->set('plugins/getkirby/public', [
			'_version' => '88888.8.5',
			'versions' => [
				'*' => [
					'latest' => '88888.8.6',
					'status' => 'active-support'
				]
			],
			'urls' => [
				'*' => [
					'changes' => 'https://getkirby.com/releases/{{ version }}'
				]
			]
		]);

		$plugin = new Plugin('getkirby/public', [
			'info' => [
				'version' => '88888.8.5'
			]
		]);

		$updateStatus = new UpdateStatus($plugin);
		$this->assertSame('88888.8.6', $updateStatus->targetVersion());
		$this->assertSame([], $updateStatus->exceptionMessages());

		// the Kirby version shouldn't matter
		MockApp::$version = '88888.8.6';

		$updateStatus = new UpdateStatus($plugin);
		$this->assertSame('88888.8.6', $updateStatus->targetVersion());
		$this->assertSame([], $updateStatus->exceptionMessages());

		// but the plugin version does
		$plugin = new Plugin('getkirby/public', [
			'info' => [
				'version' => '88888.8.6'
			]
		]);

		$updateStatus = new UpdateStatus($plugin);
		$this->assertSame('88888.8.8', $updateStatus->targetVersion());
		$this->assertSame([], $updateStatus->exceptionMessages());

		$this->assertSame([
			'latest' => '99999.9.9',
			'versions' => [
				'99999.9.9' => [
					'description' => 'Latest plugin release',
					'status' => 'latest'
				],
				'*' => [
					'description' => 'Actively supported',
					'latest' => '88888.8.8',
					'status' => 'active-support'
				]
			],
			'urls' => [
				'*' => [
					'changes' => 'https://github.com/getkirby/public-plugin/releases/tag/{{ version }}',
					'download' => 'https://github.com/getkirby/public-plugin/archive/refs/tags/{{ version }}.zip',
					'upgrade' => 'https://getkirby.com/releases/99999'
				]
			],
			'incidents' => [],
			'messages' => [],
			'_version' => '88888.8.6'
		], $app->cache('updates')->get('plugins/getkirby/public'));
	}

	public function testLoadDataCacheInvalid(): void
	{
		$app = $this->app('88888.8.5');
		$app->cache('updates')->set('security', 12345);

		$updateStatus = new UpdateStatus($app);
		$this->assertSame('88888.8.8', $updateStatus->targetVersion());
		$this->assertSame([], $updateStatus->exceptionMessages());

		$this->assertSame([
			'latest' => '99999.9.9',
			'versions' => [
				'99999.9.9' => [
					'description' => 'Latest Kirby release',
					'status' => 'latest'
				],
				'*' => [
					'description' => 'Actively supported',
					'latest' => '88888.8.8',
					'status' => 'active-support',
					'initialRelease' => '2023-11-28'
				]
			],
			'urls' => [
				'*' => [
					'changes' => 'https://getkirby.com/releases/{{ version }}',
					'download' => 'https://repoofthefuture.com/{{ version }}.zip',
					'upgrade' => 'https://getkirby.com/releases/99999'
				]
			],
			'php' => [
				'8.0' => '2023-11-26',
				'8.1' => '2024-11-25',
				'8.2' => '2025-12-08',
				'8.3' => '2026-11-23'
			],
			'incidents' => [],
			'messages' => [],
			'_version' => '88888.8.5'
		], $app->cache('updates')->get('security'));
	}

	public function testLoadDataCacheDisabled(): void
	{
		$app = $this->app('88888.8.5')->clone([
			'options' => [
				'cache' => [
					'updates' => false
				]
			]
		]);

		$updateStatus = new UpdateStatus($app);
		$this->assertNull($updateStatus->targetVersion());
		$this->assertSame([
			'Cannot check for updates without a working "updates" cache'
		], $updateStatus->exceptionMessages());
	}

	public function testLoadDataNotFound(): void
	{
		$app    = $this->app('88888.8.8');
		$plugin = new Plugin('getkirby/test', [
			'info' => [
				'version' => '88888.8.5'
			]
		]);

		// curl's wording for a missing local file differs between
		// versions ("Couldn't open file" vs. "Could not open file"),
		// so normalize it before comparing the full message
		$normalize = fn ($messages) => str_replace(
			'Could not open file',
			'Couldn\'t open file',
			$messages
		);

		$updateStatus = new UpdateStatus($plugin);
		$this->assertNull($updateStatus->targetVersion());
		$this->assertSame([
			'Could not load update data for plugin getkirby/test: Couldn\'t open file ' .
			static::FIXTURES . '/getkirby.com/plugins/getkirby/test.json'
		], $normalize($updateStatus->exceptionMessages()));

		$this->assertSame(
			'Could not load update data for plugin getkirby/test: Couldn\'t open file ' .
			static::FIXTURES . '/getkirby.com/plugins/getkirby/test.json',
			$normalize($app->cache('updates')->get('plugins/getkirby/test'))
		);

		// cached error should be used on subsequent requests
		$updateStatus = new UpdateStatus($plugin);
		$this->assertNull($updateStatus->targetVersion());
		$this->assertSame([
			'Could not load update data for plugin getkirby/test: Couldn\'t open file ' .
			static::FIXTURES . '/getkirby.com/plugins/getkirby/test.json'
		], $normalize($updateStatus->exceptionMessages()));
	}

	public function testLoadDataNotJson(): void
	{
		$app    = $this->app('88888.8.8');
		$plugin = new Plugin('getkirby/invalid-json', [
			'info' => [
				'version' => '88888.8.5'
			]
		]);

		$updateStatus = new UpdateStatus($plugin);
		$this->assertNull($updateStatus->targetVersion());
		$this->assertSame([
			'Could not load update data for plugin getkirby/invalid-json: Invalid JSON data'
		], $updateStatus->exceptionMessages());

		$this->assertSame(
			'Could not load update data for plugin getkirby/invalid-json: Invalid JSON data',
			$app->cache('updates')->get('plugins/getkirby/invalid-json')
		);

		// cached error should be used on subsequent requests
		$updateStatus = new UpdateStatus($plugin);
		$this->assertNull($updateStatus->targetVersion());
		$this->assertSame([
			'Could not load update data for plugin getkirby/invalid-json: Invalid JSON data'
		], $updateStatus->exceptionMessages());
	}

	#[DataProvider('logicProvider')]
	public function testLogic(
		string $packageType,
		array $packageData,
		bool $securityOnly,
		array|null $data,
		array $expected
	): void {
		$package      = $this->$packageType(...$packageData);
		$updateStatus = new UpdateStatus($package, $securityOnly, $data);

		foreach ($expected as $method => $value) {
			$actual = $updateStatus->$method();

			// curl's wording for a missing local file differs between
			// versions ("Couldn't open file" vs. "Could not open file")
			if ($method === 'exceptionMessages') {
				$actual = str_replace(
					'Could not open file',
					'Couldn\'t open file',
					$actual
				);
			}

			$this->assertSame($value, $actual);
		}
	}

	public static function logicProvider(): array
	{
		return [
			// update check (Kirby)
			'Kirby up-to-date' => [
				'app',
				['88888.8.8'],
				false,
				static::data('basic'),
				[
					'currentVersion' => '88888.8.8',
					'icon' => 'check',
					'label' => 'Up to date',
					'latestVersion' => '88888.8.8',
					'messages' => [],
					'status' => 'up-to-date',
					'targetVersion' => null,
					'theme' => 'positive',
					'url' => 'https://getkirby.com/releases/88888.8.8',
					'vulnerabilities' => [],
					'exceptionMessages' => []
				]
			],
			'Kirby unreleased' => [
				'app',
				['88888.8.9-rc.1'],
				false,
				static::data('basic'),
				[
					'currentVersion' => '88888.8.9-rc.1',
					'icon' => 'question',
					'label' => 'Unreleased version',
					'latestVersion' => '88888.8.8',
					'messages' => [],
					'status' => 'unreleased',
					'targetVersion' => null,
					'theme' => 'passive',
					'url' => null,
					'vulnerabilities' => [],
					'exceptionMessages' => []
				]
			],
			'Kirby security-update' => [
				'app',
				['77777.1.2'],
				false,
				static::data('basic'),
				[
					'currentVersion' => '77777.1.2',
					'icon' => 'alert',
					'label' => 'Free security update 77777.5.5 available',
					'latestVersion' => '88888.8.8',
					'messages' => [
						[
							'text' => 'Your installation might be affected by the following vulnerability (high severity): Some incident',
							'link' => 'https://getkirby.com/security/some-incident',
							'icon' => 'bug'
						]
					],
					'status' => 'security-update',
					'targetVersion' => '77777.5.5',
					'theme' => 'negative',
					'url' => 'https://getkirby.com/old-releases/77777.5.5',
					'vulnerabilities' => [
						[
							'affected' => '<=66666.5.4 || 77777.0.0 - 77777.5.4',
							'description' => 'Some incident',
							'fixed' => '66666.5.5, 77777.5.5',
							'link' => 'https://getkirby.com/security/some-incident',
							'severity' => 'high'
						]
					],
					'exceptionMessages' => []
				]
			],
			'Kirby security-upgrade' => [
				'app',
				['55555.1.2'],
				false,
				static::data('basic'),
				[
					'currentVersion' => '55555.1.2',
					'icon' => 'alert',
					'label' => 'Upgrade 88888.8.8 with security fixes available',
					'latestVersion' => '88888.8.8',
					'messages' => [
						[
							'text' => 'Your installation might be affected by the following vulnerability (high severity): Some incident',
							'link' => 'https://getkirby.com/security/some-incident',
							'icon' => 'bug'
						]
					],
					'status' => 'security-upgrade',
					'targetVersion' => '88888.8.8',
					'theme' => 'negative',
					'url' => 'https://getkirby.com/releases/88888',
					'vulnerabilities' => [
						[
							'affected' => '<=66666.5.4 || 77777.0.0 - 77777.5.4',
							'description' => 'Some incident',
							'fixed' => '66666.5.5, 77777.5.5',
							'link' => 'https://getkirby.com/security/some-incident',
							'severity' => 'high'
						]
					],
					'exceptionMessages' => []
				]
			],
			'Kirby not-vulnerable (update "no-vulnerabilities")' => [
				'app',
				['77777.7.6'],
				true,
				static::data('basic'),
				[
					'currentVersion' => '77777.7.6',
					'icon' => 'check',
					'label' => 'No known vulnerabilities',
					'latestVersion' => '88888.8.8',
					'messages' => [],
					'status' => 'not-vulnerable',
					'targetVersion' => null,
					'theme' => 'positive',
					'url' => 'https://getkirby.com/old-releases/77777.7.6',
					'vulnerabilities' => [],
					'exceptionMessages' => []
				]
			],
			'Kirby not-vulnerable (update)' => [
				'app',
				['66666.6.5'],
				true,
				static::data('basic'),
				[
					'currentVersion' => '66666.6.5',
					'icon' => 'check',
					'label' => 'No known vulnerabilities',
					'latestVersion' => '88888.8.8',
					'messages' => [],
					'status' => 'not-vulnerable',
					'targetVersion' => null,
					'theme' => 'positive',
					'url' => 'https://getkirby.com/old-releases/66666.6.5',
					'vulnerabilities' => [],
					'exceptionMessages' => []
				]
			],
			'Kirby not-vulnerable (free major update)' => [
				'app',
				['66666.6.6', '2023-11-28'],
				true,
				static::data('basic'),
				[
					'currentVersion' => '66666.6.6',
					'icon' => 'check',
					'label' => 'No known vulnerabilities',
					'latestVersion' => '88888.8.8',
					'messages' => [],
					'status' => 'not-vulnerable',
					'targetVersion' => null,
					'theme' => 'positive',
					'url' => 'https://getkirby.com/old-releases/66666.6.6',
					'vulnerabilities' => [],
					'exceptionMessages' => []
				]
			],
			'Kirby not-vulnerable (upgrade)' => [
				'app',
				['77777.7.7'],
				true,
				static::data('basic'),
				[
					'currentVersion' => '77777.7.7',
					'icon' => 'check',
					'label' => 'No known vulnerabilities',
					'latestVersion' => '88888.8.8',
					'messages' => [],
					'status' => 'not-vulnerable',
					'targetVersion' => null,
					'theme' => 'positive',
					'url' => 'https://getkirby.com/old-releases/77777.7.7',
					'vulnerabilities' => [],
					'exceptionMessages' => []
				]
			],
			'Kirby update' => [
				'app',
				['77777.7.6'],
				false,
				static::data('basic'),
				[
					'currentVersion' => '77777.7.6',
					'icon' => 'info',
					'label' => 'Free update 77777.7.7 available',
					'latestVersion' => '88888.8.8',
					'messages' => [],
					'status' => 'update',
					'targetVersion' => '77777.7.7',
					'theme' => 'info',
					'url' => 'https://getkirby.com/old-releases/77777.7.7',
					'vulnerabilities' => [],
					'exceptionMessages' => []
				]
			],
			'Kirby free major update' => [
				'app',
				['66666.6.6', '2023-11-28'],
				false,
				static::data('basic'),
				[
					'currentVersion' => '66666.6.6',
					'icon' => 'info',
					'label' => 'Free update 77777.7.7 available',
					'latestVersion' => '88888.8.8',
					'messages' => [],
					'status' => 'update',
					'targetVersion' => '77777.7.7',
					'theme' => 'info',
					'url' => 'https://getkirby.com/old-releases/77777.0',
					'vulnerabilities' => [],
					'exceptionMessages' => []
				]
			],
			'Kirby upgrade (without license)' => [
				'app',
				['77777.7.7'],
				false,
				static::data('basic'),
				[
					'currentVersion' => '77777.7.7',
					'icon' => 'info',
					'label' => 'Upgrade 88888.8.8 available',
					'latestVersion' => '88888.8.8',
					'messages' => [],
					'status' => 'upgrade',
					'targetVersion' => '88888.8.8',
					'theme' => 'info',
					'url' => 'https://getkirby.com/releases/88888',
					'vulnerabilities' => [],
					'exceptionMessages' => []
				]
			],
			'Kirby upgrade (with inactive license)' => [
				'app',
				['77777.7.7', '2023-11-28'],
				false,
				static::data('basic'),
				[
					'currentVersion' => '77777.7.7',
					'icon' => 'info',
					'label' => 'Upgrade 88888.8.8 available',
					'latestVersion' => '88888.8.8',
					'messages' => [],
					'status' => 'upgrade',
					'targetVersion' => '88888.8.8',
					'theme' => 'info',
					'url' => 'https://getkirby.com/releases/88888',
					'vulnerabilities' => [],
					'exceptionMessages' => []
				]
			],

			// update check (plugin)
			'Plugin up-to-date' => [
				'plugin',
				['88888.8.8'],
				false,
				static::data('basic'),
				[
					'messages' => [],
					'status' => 'up-to-date',
					'targetVersion' => null,
					'toArray' => [
						'currentVersion' => '88888.8.8',
						'icon' => 'check',
						'label' => 'Up to date',
						'latestVersion' => '88888.8.8',
						'pluginName' => 'getkirby/test',
						'theme' => 'positive',
						'url' => 'https://getkirby.com/releases/88888.8.8'
					],
					'vulnerabilities' => [],
					'exceptionMessages' => []
				]
			],
			'Plugin unreleased' => [
				'plugin',
				['88888.8.9-rc.1'],
				false,
				static::data('basic'),
				[
					'messages' => [],
					'status' => 'unreleased',
					'targetVersion' => null,
					'toArray' => [
						'currentVersion' => '88888.8.9-rc.1',
						'icon' => 'question',
						'label' => 'Unreleased version',
						'latestVersion' => '88888.8.8',
						'pluginName' => 'getkirby/test',
						'theme' => 'passive',
						'url' => null
					],
					'vulnerabilities' => [],
					'exceptionMessages' => []
				]
			],
			'Plugin security-update' => [
				'plugin',
				['77777.1.2'],
				false,
				static::data('basic'),
				[
					'messages' => [
						[
							'text' => (
								'Your installation might be affected by the following vulnerability ' .
								'in the getkirby/test plugin (high severity): Some incident'
							),
							'link' => 'https://getkirby.com/security/some-incident',
							'icon' => 'bug'
						]
					],
					'status' => 'security-update',
					'targetVersion' => '77777.5.5',
					'toArray' => [
						'currentVersion' => '77777.1.2',
						'icon' => 'alert',
						'label' => 'Free security update 77777.5.5 available',
						'latestVersion' => '88888.8.8',
						'pluginName' => 'getkirby/test',
						'theme' => 'negative',
						'url' => 'https://getkirby.com/old-releases/77777.5.5',
					],
					'vulnerabilities' => [
						[
							'affected' => '<=66666.5.4 || 77777.0.0 - 77777.5.4',
							'description' => 'Some incident',
							'fixed' => '66666.5.5, 77777.5.5',
							'link' => 'https://getkirby.com/security/some-incident',
							'severity' => 'high'
						]
					],
					'exceptionMessages' => []
				]
			],
			'Plugin security-upgrade' => [
				'plugin',
				['55555.1.2'],
				false,
				static::data('basic'),
				[
					'messages' => [
						[
							'text' => (
								'Your installation might be affected by the following vulnerability ' .
								'in the getkirby/test plugin (high severity): Some incident'
							),
							'link' => 'https://getkirby.com/security/some-incident',
							'icon' => 'bug'
						]
					],
					'status' => 'security-upgrade',
					'targetVersion' => '88888.8.8',
					'toArray' => [
						'currentVersion' => '55555.1.2',
						'icon' => 'alert',
						'label' => 'Upgrade 88888.8.8 with security fixes available',
						'latestVersion' => '88888.8.8',
						'pluginName' => 'getkirby/test',
						'theme' => 'negative',
						'url' => 'https://getkirby.com/releases/88888',
					],
					'vulnerabilities' => [
						[
							'affected' => '<=66666.5.4 || 77777.0.0 - 77777.5.4',
							'description' => 'Some incident',
							'fixed' => '66666.5.5, 77777.5.5',
							'link' => 'https://getkirby.com/security/some-incident',
							'severity' => 'high'
						]
					],
					'exceptionMessages' => []
				]
			],
			'Plugin update' => [
				'plugin',
				['77777.7.6'],
				false,
				static::data('basic'),
				[
					'messages' => [],
					'status' => 'update',
					'targetVersion' => '77777.7.7',
					'toArray' => [
						'currentVersion' => '77777.7.6',
						'icon' => 'info',
						'label' => 'Free update 77777.7.7 available',
						'latestVersion' => '88888.8.8',
						'pluginName' => 'getkirby/test',
						'theme' => 'info',
						'url' => 'https://getkirby.com/old-releases/77777.7.7',
					],
					'vulnerabilities' => [],
					'exceptionMessages' => []
				]
			],
			'Plugin upgrade' => [
				'plugin',
				['77777.7.7'],
				false,
				static::data('basic'),
				[
					'messages' => [],
					'status' => 'upgrade',
					'targetVersion' => '88888.8.8',
					'toArray' => [
						'currentVersion' => '77777.7.7',
						'icon' => 'info',
						'label' => 'Upgrade 88888.8.8 available',
						'latestVersion' => '88888.8.8',
						'pluginName' => 'getkirby/test',
						'theme' => 'info',
						'url' => 'https://getkirby.com/releases/88888',
					],
					'vulnerabilities' => [],
					'exceptionMessages' => []
				]
			],
			'Plugin with prefix' => [
				'plugin',
				['v77777.7.7'],
				false,
				static::data('basic'),
				[
					'messages' => [],
					'status' => 'upgrade',
					'targetVersion' => '88888.8.8',
					'toArray' => [
						'currentVersion' => '77777.7.7',
						'icon' => 'info',
						'label' => 'Upgrade 88888.8.8 available',
						'latestVersion' => '88888.8.8',
						'pluginName' => 'getkirby/test',
						'theme' => 'info',
						'url' => 'https://getkirby.com/releases/88888',
					],
					'vulnerabilities' => [],
					'exceptionMessages' => []
				]
			],
			'Plugin with invalid version' => [
				'plugin',
				['not a version'],
				false,
				static::data('basic'),
				[
					'messages' => null,
					'status' => 'error',
					'targetVersion' => null,
					'toArray' => [
						'currentVersion' => '?',
						'icon' => 'question',
						'label' => 'Could not check for updates',
						'latestVersion' => '88888.8.8',
						'pluginName' => 'getkirby/test',
						'theme' => 'passive',
						'url' => 'https://getkirby.com/releases/88888.8.8',
					],
					'vulnerabilities' => null,
					'exceptionMessages' => []
				]
			],
			'Plugin without version' => [
				'plugin',
				[null],
				false,
				static::data('basic'),
				[
					'messages' => null,
					'status' => 'error',
					'targetVersion' => null,
					'toArray' => [
						'currentVersion' => '?',
						'icon' => 'question',
						'label' => 'Could not check for updates',
						'latestVersion' => '88888.8.8',
						'pluginName' => 'getkirby/test',
						'theme' => 'passive',
						'url' => 'https://getkirby.com/releases/88888.8.8',
					],
					'vulnerabilities' => null,
					'exceptionMessages' => []
				]
			],

			// vulnerabilities
			'Vulnerability sorting' => [
				'app',
				['77777.1.2'],
				false,
				static::data('incidents-severity'),
				[
					'currentVersion' => '77777.1.2',
					'icon' => 'alert',
					'label' => 'Free security update 77777.5.5 available',
					'latestVersion' => '88888.8.8',
					'messages' => [
						[
							'text' => 'Your installation might be affected by the following vulnerability (critical severity): Incident 5',
							'link' => 'https://getkirby.com/security/incident-5',
							'icon' => 'bug'
						],
						[
							'text' => 'Your installation might be affected by the following vulnerability (high severity): Incident 1',
							'link' => 'https://getkirby.com/security/incident-1',
							'icon' => 'bug'
						],
						[
							'text' => 'Your installation might be affected by the following vulnerability (medium severity): Incident 4',
							'link' => 'https://getkirby.com/security/incident-4',
							'icon' => 'bug'
						],
						[
							'text' => 'Your installation might be affected by the following vulnerability (low severity): Incident 3',
							'link' => 'https://getkirby.com/security/incident-3',
							'icon' => 'bug'
						],
						[
							'text' => 'Your installation might be affected by the following vulnerability (invalid severity): Incident 2',
							'link' => 'https://getkirby.com/security/incident-2',
							'icon' => 'bug'
						]
					],
					'status' => 'security-update',
					'targetVersion' => '77777.5.5',
					'theme' => 'negative',
					'url' => 'https://getkirby.com/releases/77777.5.5',
					'vulnerabilities' => [
						[
							'affected' => '<=77777.5.4',
							'description' => 'Incident 5',
							'fixed' => '77777.5.5',
							'link' => 'https://getkirby.com/security/incident-5',
							'severity' => 'critical'
						],
						[
							'affected' => '<=77777.5.4',
							'description' => 'Incident 1',
							'fixed' => '77777.5.5',
							'link' => 'https://getkirby.com/security/incident-1',
							'severity' => 'high'
						],
						[
							'affected' => '<=77777.5.4',
							'description' => 'Incident 4',
							'fixed' => '77777.5.5',
							'link' => 'https://getkirby.com/security/incident-4',
							'severity' => 'medium'
						],
						[
							'affected' => '<=77777.5.4',
							'description' => 'Incident 3',
							'fixed' => '77777.5.5',
							'link' => 'https://getkirby.com/security/incident-3',
							'severity' => 'low'
						],
						[
							'affected' => '<=77777.5.4',
							'description' => 'Incident 2',
							'fixed' => '77777.5.5',
							'link' => 'https://getkirby.com/security/incident-2',
							'severity' => 'invalid'
						]
					],
					'exceptionMessages' => []
				]
			],
			'Unstable release' => [
				'app',
				['77777.0.0-rc.1'],
				false,
				static::data('basic'),
				[
					'currentVersion' => '77777.0.0-rc.1',
					'icon' => 'alert',
					'label' => 'Free security update 77777.5.5 available',
					'latestVersion' => '88888.8.8',
					'messages' => [
						[
							'text' => 'Your installation might be affected by the following vulnerability (high severity): Some incident',
							'link' => 'https://getkirby.com/security/some-incident',
							'icon' => 'bug'
						]
					],
					'status' => 'security-update',
					'targetVersion' => '77777.5.5',
					'theme' => 'negative',
					'url' => 'https://getkirby.com/old-releases/77777.5.5',
					'vulnerabilities' => [
						[
							'affected' => '<=66666.5.4 || 77777.0.0 - 77777.5.4',
							'description' => 'Some incident',
							'fixed' => '66666.5.5, 77777.5.5',
							'link' => 'https://getkirby.com/security/some-incident',
							'severity' => 'high'
						]
					],
					'exceptionMessages' => []
				]
			],
			'Minimum security update' => [
				'app',
				['77777.1.2'],
				false,
				static::data('incidents-cascade'),
				[
					'currentVersion' => '77777.1.2',
					'icon' => 'alert',
					'label' => 'Free security update 77777.5.5 available',
					'latestVersion' => '88888.8.8',
					'messages' => [
						[
							'text' => 'Your installation might be affected by the following vulnerability (high severity): Incident 1',
							'link' => 'https://getkirby.com/security/incident-1',
							'icon' => 'bug'
						]
					],
					'status' => 'security-update',
					'targetVersion' => '77777.5.5',
					'theme' => 'negative',
					'url' => 'https://getkirby.com/releases/77777.5.5',
					'vulnerabilities' => [
						[
							'affected' => '<=77777.2.5 || 88888.0.0 - 88888.3.2',
							'description' => 'Incident 1',
							'fixed' => '77777.2.6, 88888.3.3',
							'link' => 'https://getkirby.com/security/incident-1',
							'severity' => 'high'
						]
					],
					'exceptionMessages' => []
				]
			],
			'Incidents with infinite loop' => [
				'app',
				['77777.1.2'],
				false,
				static::data('incidents-loop'),
				[
					'currentVersion' => '77777.1.2',
					'icon' => 'alert',
					'label' => 'Upgrade 88888.8.8 with security fixes available',
					'latestVersion' => '88888.8.8',
					'messages' => [
						[
							'text' => 'Your installation might be affected by the following vulnerability (high severity): Some incident',
							'link' => 'https://getkirby.com/security/some-incident',
							'icon' => 'bug'
						]
					],
					'status' => 'security-upgrade',
					'targetVersion' => '88888.8.8',
					'theme' => 'negative',
					'url' => 'https://getkirby.com/releases/88888',
					'vulnerabilities' => [
						[
							'affected' => '<=66666.5.4 || 77777.0.0 - 88888.5.4',
							'description' => 'Some incident',
							'fixed' => '66666.5.5, 77777.5.5, 88888.5.5',
							'link' => 'https://getkirby.com/security/some-incident',
							'severity' => 'high'
						]
					],
					'exceptionMessages' => []
				]
			],

			// messages
			'Messages' => [
				'app',
				['77777.6.0'],
				false,
				static::data('basic'),
				[
					'currentVersion' => '77777.6.0',
					'icon' => 'info',
					'label' => 'Free update 77777.7.7 available',
					'latestVersion' => '88888.8.8',
					'messages' => [
						[
							'text' => 'Some message that matches',
							'kirby' => '77777.6.0',
							'php' => '*'
						]
					],
					'status' => 'update',
					'targetVersion' => '77777.7.7',
					'theme' => 'info',
					'url' => 'https://getkirby.com/old-releases/77777.7.7',
					'vulnerabilities' => [],
					'exceptionMessages' => []
				]
			],
			'EOL warning (Kirby)' => [
				'app',
				['44444.1.2'],
				false,
				static::data('basic'),
				[
					'currentVersion' => '44444.1.2',
					'icon' => 'alert',
					'label' => 'Upgrade 88888.8.8 with security fixes available',
					'latestVersion' => '88888.8.8',
					'messages' => [
						[
							'text' => 'Your installation might be affected by the following vulnerability (high severity): Some incident',
							'link' => 'https://getkirby.com/security/some-incident',
							'icon' => 'bug'
						],
						[
							'text' => 'Your installed Kirby version has reached end-of-life and will not receive further security updates',
							'link' => 'https://getkirby.com/security/end-of-life',
							'icon' => 'bell'
						]
					],
					'status' => 'security-upgrade',
					'targetVersion' => '88888.8.8',
					'theme' => 'negative',
					'url' => 'https://getkirby.com/releases/88888',
					'vulnerabilities' => [
						[
							'affected' => '<=66666.5.4 || 77777.0.0 - 77777.5.4',
							'description' => 'Some incident',
							'fixed' => '66666.5.5, 77777.5.5',
							'link' => 'https://getkirby.com/security/some-incident',
							'severity' => 'high'
						]
					],
					'exceptionMessages' => []
				]
			],
			'EOL warning (plugin)' => [
				'plugin',
				['44444.1.2'],
				false,
				static::data('basic'),
				[
					'currentVersion' => '44444.1.2',
					'icon' => 'alert',
					'label' => 'Upgrade 88888.8.8 with security fixes available',
					'latestVersion' => '88888.8.8',
					'messages' => [
						[
							'text' => 'Your installation might be affected by the following vulnerability in the getkirby/test plugin (high severity): Some incident',
							'link' => 'https://getkirby.com/security/some-incident',
							'icon' => 'bug'
						],
						[
							'text' => 'Your installed version of the getkirby/test plugin is has reached end-of-life and will not receive further security updates',
							'link' => 'https://getkirby.com/security/end-of-life',
							'icon' => 'bell'
						]
					],
					'status' => 'security-upgrade',
					'targetVersion' => '88888.8.8',
					'theme' => 'negative',
					'url' => 'https://getkirby.com/releases/88888',
					'vulnerabilities' => [
						[
							'affected' => '<=66666.5.4 || 77777.0.0 - 77777.5.4',
							'description' => 'Some incident',
							'fixed' => '66666.5.5, 77777.5.5',
							'link' => 'https://getkirby.com/security/some-incident',
							'severity' => 'high'
						]
					],
					'exceptionMessages' => []
				]
			],
			'EOL warning (PHP)' => [
				'app',
				['88888.8.8'],
				false,
				static::data('php'),
				[
					'currentVersion' => '88888.8.8',
					'icon' => 'check',
					'label' => 'Up to date',
					'latestVersion' => '88888.8.8',
					'messages' => [
						[
							'text' => 'Your installed PHP release ' .
								PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION .
								' has reached end-of-life and will not receive further security updates',
							'link' => 'https://getkirby.com/security/php-end-of-life',
							'icon' => 'bell'
						]
					],
					'status' => 'up-to-date',
					'targetVersion' => null,
					'theme' => 'positive',
					'url' => 'https://getkirby.com/releases/88888.8.8',
					'vulnerabilities' => [],
					'exceptionMessages' => []
				]
			],
			'EOL warning with custom link' => [
				'app',
				['44444.1.2'],
				false,
				static::data('eol-link'),
				[
					'currentVersion' => '44444.1.2',
					'icon' => 'alert',
					'label' => 'Upgrade 88888.8.8 with security fixes available',
					'latestVersion' => '88888.8.8',
					'messages' => [
						[
							'text' => 'Your installation might be affected by the following vulnerability (high severity): Some incident',
							'link' => 'https://getkirby.com/security/some-incident',
							'icon' => 'bug'
						],
						[
							'text' => 'Your installed Kirby version has reached end-of-life and will not receive further security updates',
							'link' => 'https://getkirby.com/44444-is-eol',
							'icon' => 'bell'
						]
					],
					'status' => 'security-upgrade',
					'targetVersion' => '88888.8.8',
					'theme' => 'negative',
					'url' => 'https://getkirby.com/releases/88888',
					'vulnerabilities' => [
						[
							'affected' => '<=66666.5.4 || 77777.0.0 - 77777.5.4',
							'description' => 'Some incident',
							'fixed' => '66666.5.5, 77777.5.5',
							'link' => 'https://getkirby.com/security/some-incident',
							'severity' => 'high'
						]
					],
					'exceptionMessages' => []
				]
			],

			// invalid/incomplete data array
			'No data' => [
				'plugin',
				['77777.7.7'],
				false,
				null,
				[
					'currentVersion' => '77777.7.7',
					'icon' => 'question',
					'label' => 'Could not check for updates',
					'latestVersion' => null,
					'messages' => null,
					'status' => 'error',
					'targetVersion' => null,
					'theme' => 'passive',
					'url' => null,
					'vulnerabilities' => null,
					'exceptionMessages' => [
						'Could not load update data for plugin getkirby/test: Couldn\'t open file ' .
						static::FIXTURES . '/getkirby.com/plugins/getkirby/test.json'
					]
				]
			],
			'Empty data' => [
				'app',
				['77777.7.7'],
				false,
				[],
				[
					'currentVersion' => '77777.7.7',
					'icon' => 'question',
					'label' => 'Could not check for updates',
					'latestVersion' => null,
					'messages' => [],
					'status' => 'error',
					'targetVersion' => null,
					'theme' => 'passive',
					'url' => null,
					'vulnerabilities' => [],
					'exceptionMessages' => [
						'No matching version entry found for Kirby@77777.7.7',
						'No matching URL found for Kirby@77777.7.7'
					]
				]
			],
			'No latest version (update)' => [
				'app',
				['77777.7.5'],
				false,
				static::data('no-latest'),
				[
					'currentVersion' => '77777.7.5',
					'icon' => 'info',
					'label' => 'Free update 77777.7.7 available',
					'latestVersion' => null,
					'messages' => [],
					'status' => 'update',
					'targetVersion' => '77777.7.7',
					'theme' => 'info',
					'url' => 'https://getkirby.com/releases/77777.7.7',
					'vulnerabilities' => [],
					'exceptionMessages' => []
				]
			],
			'No latest version (upgrade)' => [
				'app',
				['77777.7.7'],
				false,
				static::data('no-latest'),
				[
					'currentVersion' => '77777.7.7',
					'icon' => 'info',
					'label' => 'Upgrade ? available',
					'latestVersion' => null,
					'messages' => [],
					'status' => 'upgrade',
					'targetVersion' => null,
					'theme' => 'info',
					'url' => 'https://getkirby.com/releases/88888',
					'vulnerabilities' => [],
					'exceptionMessages' => []
				]
			],
			'No versions' => [
				'app',
				['77777.7.7'],
				false,
				static::data('no-versions'),
				[
					'currentVersion' => '77777.7.7',
					'icon' => 'question',
					'label' => 'Could not check for updates',
					'latestVersion' => '88888.8.8',
					'messages' => [],
					'status' => 'error',
					'targetVersion' => null,
					'theme' => 'passive',
					'url' => 'https://getkirby.com/releases/77777.7.7',
					'vulnerabilities' => [],
					'exceptionMessages' => [
						'No matching version entry found for Kirby@77777.7.7'
					]
				]
			],
			'No URLs' => [
				'app',
				['77777.7.7'],
				false,
				static::data('no-urls'),
				[
					'currentVersion' => '77777.7.7',
					'icon' => 'info',
					'label' => 'Upgrade 88888.8.8 available',
					'latestVersion' => '88888.8.8',
					'messages' => [],
					'status' => 'upgrade',
					'targetVersion' => '88888.8.8',
					'theme' => 'info',
					'url' => null,
					'vulnerabilities' => [],
					'exceptionMessages' => [
						'No matching URL found for Kirby@77777.7.7'
					]
				]
			],
			'No PHP' => [
				'app',
				['77777.7.7'],
				false,
				static::data('no-php'),
				[
					'currentVersion' => '77777.7.7',
					'icon' => 'info',
					'label' => 'Upgrade 88888.8.8 available',
					'latestVersion' => '88888.8.8',
					'messages' => [],
					'status' => 'upgrade',
					'targetVersion' => '88888.8.8',
					'theme' => 'info',
					'url' => 'https://getkirby.com/releases/88888',
					'vulnerabilities' => [],
					'exceptionMessages' => []
				]
			],
			'No incidents' => [
				'app',
				['77777.7.7'],
				false,
				static::data('no-incidents'),
				[
					'currentVersion' => '77777.7.7',
					'icon' => 'info',
					'label' => 'Upgrade 88888.8.8 available',
					'latestVersion' => '88888.8.8',
					'messages' => [],
					'status' => 'upgrade',
					'targetVersion' => '88888.8.8',
					'theme' => 'info',
					'url' => 'https://getkirby.com/releases/88888',
					'vulnerabilities' => [],
					'exceptionMessages' => []
				]
			],
			'No messages' => [
				'app',
				['77777.7.7'],
				false,
				static::data('no-messages'),
				[
					'currentVersion' => '77777.7.7',
					'icon' => 'info',
					'label' => 'Upgrade 88888.8.8 available',
					'latestVersion' => '88888.8.8',
					'messages' => [],
					'status' => 'upgrade',
					'targetVersion' => '88888.8.8',
					'theme' => 'info',
					'url' => 'https://getkirby.com/releases/88888',
					'vulnerabilities' => [],
					'exceptionMessages' => []
				]
			],
			'Missing URL entry' => [
				'app',
				['77777.7.7'],
				false,
				static::data('no-url-entry'),
				[
					'currentVersion' => '77777.7.7',
					'icon' => 'info',
					'label' => 'Upgrade 88888.8.8 available',
					'latestVersion' => '88888.8.8',
					'messages' => [],
					'status' => 'upgrade',
					'targetVersion' => '88888.8.8',
					'theme' => 'info',
					'url' => null,
					'vulnerabilities' => [],
					'exceptionMessages' => [
						'No matching URL found for Kirby@77777.7.7'
					]
				]
			],
			'URL entry without `changes` key' => [
				'app',
				['77777.7.7'],
				false,
				static::data('url-entry-without-changes'),
				[
					'currentVersion' => '77777.7.7',
					'icon' => 'info',
					'label' => 'Upgrade 88888.8.8 available',
					'latestVersion' => '88888.8.8',
					'messages' => [],
					'status' => 'upgrade',
					'targetVersion' => '88888.8.8',
					'theme' => 'info',
					'url' => null,
					'vulnerabilities' => [],
					'exceptionMessages' => [
						'No matching URL found for Kirby@77777.7.7'
					]
				]
			],
			'Missing version entry' => [
				'app',
				['77777.7.7'],
				false,
				static::data('no-version-entry'),
				[
					'currentVersion' => '77777.7.7',
					'icon' => 'question',
					'label' => 'Could not check for updates',
					'latestVersion' => '88888.8.8',
					'messages' => [],
					'status' => 'error',
					'targetVersion' => null,
					'theme' => 'passive',
					'url' => 'https://getkirby.com/releases/77777.7.7',
					'vulnerabilities' => [],
					'exceptionMessages' => [
						'No matching version entry found for Kirby@77777.7.7'
					]
				]
			],
			'Missing version entry (with vulnerability)' => [
				'app',
				['77777.4.3'],
				false,
				static::data('no-version-entry'),
				[
					'currentVersion' => '77777.4.3',
					'icon' => 'question',
					'label' => 'Could not check for updates',
					'latestVersion' => '88888.8.8',
					'messages' => [
						[
							'text' => 'Your installation might be affected by the following vulnerability (high severity): Some incident',
							'link' => 'https://getkirby.com/security/some-incident',
							'icon' => 'bug'
						]
					],
					'status' => 'error',
					'targetVersion' => null,
					'theme' => 'passive',
					'url' => 'https://getkirby.com/releases/77777.4.3',
					'vulnerabilities' => [
						[
							'affected' => '<=66666.5.4 || 77777.0.0 - 77777.5.4',
							'description' => 'Some incident',
							'fixed' => '66666.5.5, 77777.5.5',
							'link' => 'https://getkirby.com/security/some-incident',
							'severity' => 'high'
						]
					],
					'exceptionMessages' => [
						'No matching version entry found for Kirby@77777.4.3'
					]
				]
			],
			'Version entry without `latest` key' => [
				'app',
				['77777.7.5'],
				false,
				static::data('version-entry-without-latest'),
				[
					'currentVersion' => '77777.7.5',
					'icon' => 'info',
					'label' => 'Upgrade 88888.8.8 available',
					'latestVersion' => '88888.8.8',
					'messages' => [],
					'status' => 'upgrade',
					'targetVersion' => '88888.8.8',
					'theme' => 'info',
					'url' => 'https://getkirby.com/releases/88888',
					'vulnerabilities' => [],
					'exceptionMessages' => []
				]
			],
			'Invalid constraint (message)' => [
				'app',
				['77777.7.7'],
				false,
				static::data('invalid-constraint-message'),
				[
					'currentVersion' => '77777.7.7',
					'icon' => 'info',
					'label' => 'Upgrade 88888.8.8 available',
					'latestVersion' => '88888.8.8',
					'messages' => [],
					'status' => 'upgrade',
					'targetVersion' => '88888.8.8',
					'theme' => 'info',
					'url' => 'https://getkirby.com/releases/88888',
					'vulnerabilities' => [],
					'exceptionMessages' => [
						'Error comparing version constraint for Kirby while filtering messages: ' .
						'Could not parse version constraint 77777.6.0-77777.7.9: Invalid version string "77777.6.0-77777.7.9"',
						'Error comparing version constraint for Kirby while filtering messages: ' .
						'Could not parse version constraint 7.4-8.2: Invalid version string "7.4-8.2"'
					]
				]
			],
			'Invalid constraint (incident)' => [
				'app',
				['77777.3.2'],
				false,
				static::data('invalid-constraint-incident'),
				[
					'currentVersion' => '77777.3.2',
					'icon' => 'info',
					'label' => 'Free update 77777.7.7 available',
					'latestVersion' => '88888.8.8',
					'messages' => [],
					'status' => 'update',
					'targetVersion' => '77777.7.7',
					'theme' => 'info',
					'url' => 'https://getkirby.com/releases/77777.7.7',
					'vulnerabilities' => [],
					'exceptionMessages' => [
						'Error comparing version constraint for Kirby while filtering incidents: ' .
						'Could not parse version constraint 77777.0.0-77777.5.4: Invalid version string "77777.0.0-77777.5.4"'
					]
				]
			],
			'Invalid constraint (URL entry)' => [
				'app',
				['77777.7.5'],
				false,
				static::data('invalid-constraint-url'),
				[
					'currentVersion' => '77777.7.5',
					'icon' => 'info',
					'label' => 'Free update 77777.7.7 available',
					'latestVersion' => '88888.8.8',
					'messages' => [],
					'status' => 'update',
					'targetVersion' => '77777.7.7',
					'theme' => 'info',
					'url' => 'https://getkirby.com/old-releases/77777.7.7',
					'vulnerabilities' => [],
					'exceptionMessages' => [
						'Error comparing version constraint for Kirby while finding URL: ' .
						'Could not parse version constraint invalid: Invalid version string "invalid"'
					]
				]
			],
			'Invalid constraint (version entry)' => [
				'app',
				['77777.7.5'],
				false,
				static::data('invalid-constraint-version'),
				[
					'currentVersion' => '77777.7.5',
					'icon' => 'info',
					'label' => 'Free update 77777.7.7 available',
					'latestVersion' => '88888.8.8',
					'messages' => [],
					'status' => 'update',
					'targetVersion' => '77777.7.7',
					'theme' => 'info',
					'url' => 'https://getkirby.com/releases/77777.7.7',
					'vulnerabilities' => [],
					'exceptionMessages' => [
						'Error comparing version constraint for Kirby while finding version entry: ' .
						'Could not parse version constraint invalid: Invalid version string "invalid"'
					]
				]
			],
			'Missing constraint (message)' => [
				'app',
				['77777.7.7'],
				false,
				static::data('missing-constraint-message'),
				[
					'currentVersion' => '77777.7.7',
					'icon' => 'info',
					'label' => 'Upgrade 88888.8.8 available',
					'latestVersion' => '88888.8.8',
					'messages' => [],
					'status' => 'upgrade',
					'targetVersion' => '88888.8.8',
					'theme' => 'info',
					'url' => 'https://getkirby.com/releases/88888',
					'vulnerabilities' => [],
					'exceptionMessages' => [
						'Missing constraint kirby for Kirby while filtering messages',
						'Missing constraint php for Kirby while filtering messages'
					]
				]
			],
			'Missing constraint (incident)' => [
				'app',
				['77777.3.2'],
				false,
				static::data('missing-constraint-incident'),
				[
					'currentVersion' => '77777.3.2',
					'icon' => 'info',
					'label' => 'Free update 77777.7.7 available',
					'latestVersion' => '88888.8.8',
					'messages' => [],
					'status' => 'update',
					'targetVersion' => '77777.7.7',
					'theme' => 'info',
					'url' => 'https://getkirby.com/releases/77777.7.7',
					'vulnerabilities' => [],
					'exceptionMessages' => [
						'Missing constraint affected for Kirby while filtering incidents'
					]
				]
			]
		];
	}

	public function testMessagesCache(): void
	{
		$updateStatus = new UpdateStatus($this->app('77777.6.0'), false, static::data('basic'));

		$expected = [
			[
				'text' => 'Some message that matches',
				'kirby' => '77777.6.0',
				'php' => '*'
			]
		];

		$this->assertSame($expected, $updateStatus->messages());

		// cached result should be the same
		$this->assertSame($expected, $updateStatus->messages());
	}

	public function testSupportsPhp(): void
	{
		$updateStatus = new UpdateStatus($this->app('5.6.4'), false, [
			'versions' => [
				'6.0.0' => ['status' => 'latest'],
				'6.*'   => ['status' => 'active-support', 'php' => '~8.3.0 || ~8.4.0'],
				'5.*'   => ['status' => 'security-support', 'php' => '~8.2.0 || ~8.3.0']
			]
		]);

		$this->assertTrue($updateStatus->supportsPhp('6.0.0', '8.3.10'));
		$this->assertFalse($updateStatus->supportsPhp('6.0.0', '8.2.29'));
		$this->assertTrue($updateStatus->supportsPhp('5.6.4', '8.2.29'));
		$this->assertNull($updateStatus->supportsPhp('4.9.8', '8.2.29'));
	}

	public function testSupportsPhpInvalidConstraint(): void
	{
		$updateStatus = new UpdateStatus($this->app('5.6.4'), false, [
			'versions' => [
				'6.*' => ['status' => 'active-support', 'php' => 'invalid']
			]
		]);

		$this->assertNull($updateStatus->supportsPhp('6.0.0', '8.3.10'));
		$this->assertSame([
			'Error comparing version constraint for Kirby while checking PHP support: Could not parse version constraint invalid: Invalid version string "invalid"'
		], $updateStatus->exceptionMessages());
	}

	public function testSupportsPhpWithoutData(): void
	{
		$updateStatus = new UpdateStatus($this->app('5.6.4'), false, [
			'versions' => [
				'6.*' => ['status' => 'active-support']
			]
		]);

		$this->assertNull($updateStatus->supportsPhp('6.0.0', '8.3.10'));
	}

	protected function app(string $version, string|null $activation = null): MockApp
	{
		MockApp::$version = $version;
		$app = new MockApp([
			'roots' => [
				'index' => static::TMP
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

	protected function plugin(string|null $version): Plugin
	{
		// ensure a global app object is initialized for message filtering
		$this->app('88888.8.8');

		return new Plugin('getkirby/test', [
			'info' => [
				'version' => $version
			]
		]);
	}
}
