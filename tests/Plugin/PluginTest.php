<?php

namespace Kirby\Plugin;

use Composer\Autoload\ClassLoader;
use Kirby\Cms\App;
use Kirby\Cms\System\UpdateStatus;
use Kirby\Cms\TestCase;
use Kirby\Cms\Updates;
use Kirby\Cms\Updates\Feed;
use Kirby\Cms\Updates\Status;
use Kirby\Exception\InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;

#[CoversClass(Plugin::class)]
class PluginTest extends TestCase
{
	public const string FIXTURES = __DIR__ . '/fixtures';

	protected static ClassLoader $classLoader;
	protected static string $updatesHost;

	public static function setUpBeforeClass(): void
	{
		static::$updatesHost = Feed::$host;
		Feed::$host = 'file://' . static::FIXTURES . '/updates';

		static::$classLoader = new ClassLoader(static::FIXTURES . '/vendor');
		static::$classLoader->register();
	}

	public static function tearDownAfterClass(): void
	{
		Feed::$host = static::$updatesHost;

		static::$classLoader->unregister();
	}

	protected function setUp(): void
	{
		$this->app = new App([
			'options' => [
				// the fixtures are served from the local filesystem,
				// which the default protocol allowlist blocks
				'remote' => ['protocols' => CURLPROTO_FILE]
			]
		]);
	}

	public function test__call(): void
	{
		$plugin = new Plugin(
			name: 'getkirby/test-plugin',
			root: static::FIXTURES . '/plugin'
		);

		$this->assertSame('https://getkirby.com', $plugin->homepage());
	}

	public function testAsset(): void
	{
		$root   = static::FIXTURES . '/plugin-assets';
		$plugin = new Plugin(
			name: 'getkirby/test-plugin',
			extends: [
				'assets' => [
					'c.css' => $a = $root . '/a.css',
					'd.css' => $b = $root . '/foo/b.css'
				]
			]
		);

		$this->assertSame($a, $plugin->asset('c.css')->root());
		$this->assertSame($b, $plugin->asset('d.css')->root());
	}

	public function testAssets(): void
	{
		$root = static::FIXTURES . '/plugin-assets';

		// assets defined in plugin config
		$plugin = new Plugin(
			name: 'getkirby/test-plugin',
			root: $root,
			extends: [
				'assets' => [
					'c.css' => $root . '/a.css',
				]
			]
		);

		$this->assertInstanceOf(Assets::class, $plugin->assets());
		$this->assertSame($root . '/a.css', $plugin->asset('c.css')->root());
	}

	public function testAuthors(): void
	{
		$plugin = new Plugin(
			name: 'getkirby/test-plugin',
			root:  static::FIXTURES . '/plugin'
		);

		$authors = [
			[
				'name'  => 'A',
				'email' => 'a@getkirby.com'
			],
			[
				'name'  => 'B',
				'email' => 'b@getkirby.com'
			]
		];

		$this->assertSame($authors, $plugin->authors());
	}

	public function testAuthorsNames(): void
	{
		$plugin = new Plugin(
			name: 'getkirby/test-plugin',
			root: static::FIXTURES . '/plugin'
		);

		$this->assertSame('A, B', $plugin->authorsNames());
	}

	public function testExtends(): void
	{
		$plugin = new Plugin(
			name: 'getkirby/test-plugin',
			extends: $extends = [
				'fields' => [
					'test' => []
				]
			]
		);

		$this->assertSame($extends, $plugin->extends());
	}

	public function testId(): void
	{
		$plugin = new Plugin($id = 'abc-1234/DEF-56789');
		$this->assertSame($id, $plugin->id());
	}

	public function testInfo(): void
	{
		$plugin = new Plugin(
			name: 'getkirby/test-plugin',
			root: static::FIXTURES . '/plugin-version'
		);

		$authors = [
			[
				'name'  => 'A',
				'email' => 'a@getkirby.com'
			],
			[
				'name'  => 'B',
				'email' => 'b@getkirby.com'
			]
		];

		$this->assertSame('getkirby/test-plugin', $plugin->info()['name']);
		$this->assertSame('MIT', $plugin->info()['license']);
		$this->assertSame('1.0.0', $plugin->info()['version']);
		$this->assertSame('plugin', $plugin->info()['type']);
		$this->assertSame('Some really nice description', $plugin->info()['description']);
		$this->assertSame($authors, $plugin->info()['authors']);
	}

	public function testInfoFromPropAndManifest(): void
	{
		$plugin = new Plugin(
			name: 'getkirby/test-plugin',
			root: static::FIXTURES . '/plugin-version',
			info: [
				'version' => '2.1.0'
			],
			version: '5.3.0'
		);

		$this->assertSame('MIT', $plugin->info()['license']);
		$this->assertSame('2.1.0', $plugin->info()['version']);
		$this->assertSame('5.3.0', $plugin->version());
	}

	public function testInfoFromProps(): void
	{
		$plugin = new Plugin(
			name: 'getkirby/test-plugin',
			info: [
				'license' => 'MIT',
				'authors' => [
					[
						'name'  => 'A',
						'email' => 'a@getkirby.com'
					],
					[
						'name'  => 'B',
						'email' => 'b@getkirby.com'
					]
				]
			]
		);

		$this->assertSame('MIT', $plugin->info()['license']);
		$this->assertSame('A, B', $plugin->authorsNames());
	}

	public function testInfoWhenEmpty(): void
	{
		$plugin = new Plugin(
			name: 'getkirby/test-plugin',
			root: __DIR__
		);

		$this->assertSame([], $plugin->info());
	}

	public function testLicense(): void
	{
		$plugin = new Plugin(name: 'getkirby/test-plugin');
		$this->assertInstanceOf(License::class, $license = $plugin->license());
	}

	public function testLicenseFromInfoList(): void
	{
		$plugin = new Plugin(
			name: 'getkirby/test-plugin',
			info: [
				'license' => ['MIT', 'GPL-3.0-or-later']
			]
		);

		$this->assertSame('MIT, GPL-3.0-or-later', $plugin->license()->name());
	}

	public function testLicenseFromString(): void
	{
		$plugin = new Plugin(name: 'getkirby/test-plugin', license: 'mit');
		$this->assertInstanceOf(License::class, $plugin->license());
		$this->assertSame('mit', $plugin->license()->name());
	}

	public function testLinkFromHomepage(): void
	{
		$plugin = new Plugin(
			name: 'getkirby/test-plugin',
			info: [
				'homepage' => 'https://getkirby.com'
			]
		);

		$this->assertSame('https://getkirby.com', $plugin->link());
	}

	public function testLinkFromInvalidHomepage(): void
	{
		$plugin = new Plugin(
			name: 'getkirby/test-plugin',
			info: [
				'homepage' => 'test'
			]
		);

		$this->assertNull($plugin->link());
	}

	public function testLinkFromSupportDocs(): void
	{
		$plugin = new Plugin(
			name: 'getkirby/test-plugin',
			info: [
				'support' => [
					'docs' => 'https://getkirby.com'
				]
			]
		);

		$this->assertSame('https://getkirby.com', $plugin->link());
	}

	public function testLinkFromSupportSource(): void
	{
		$plugin = new Plugin(
			name: 'getkirby/test-plugin',
			info: [
				'support' => [
					'source' => 'https://getkirby.com'
				]
			]
		);

		$this->assertSame('https://getkirby.com', $plugin->link());
	}

	public function testLinkWhenEmpty(): void
	{
		$plugin = new Plugin('getkirby/test-plugin');
		$this->assertNull($plugin->link());
	}

	public function testManifest(): void
	{
		$plugin = new Plugin(
			name: 'getkirby/test-plugin',
			root: __DIR__
		);

		$this->assertSame(__DIR__ . '/composer.json', $plugin->manifest());
	}

	public function testMediaRoot(): void
	{
		$this->app->clone([
			'roots' => [
				'media' => $media = __DIR__ . '/media'
			]
		]);

		$plugin = new Plugin('getkirby/test-plugin');

		$this->assertSame($media . '/plugins/getkirby/test-plugin', $plugin->mediaRoot());
	}

	public function testMediaUrl(): void
	{
		$this->app->clone([
			'urls' => [
				'index' => '/'
			]
		]);

		$plugin = new Plugin('getkirby/test-plugin');

		$this->assertSame('/media/plugins/getkirby/test-plugin', $plugin->mediaUrl());
	}

	public function testName(): void
	{
		$plugin = new Plugin($name = 'abc-1234/DEF-56789');
		$this->assertSame($name, $plugin->name());
	}

	public function testNameWithInvalidInput(): void
	{
		$this->expectException(InvalidArgumentException::class);
		new Plugin('äöü/!!!');
	}

	public function testOption(): void
	{
		App::plugin(
			name: 'developer/plugin',
			extends: [
				'options' => [
					'foo' => 'bar'
				]
			]
		);

		$app = $this->app->clone();

		$this->assertSame('bar', $app->plugin('developer/plugin')->option('foo'));
		$this->assertSame('bar', $app->option('developer.plugin.foo'));
	}

	public function testPrefix(): void
	{
		$plugin = new Plugin('getkirby/test-plugin');
		$this->assertSame('getkirby.test-plugin', $plugin->prefix());
	}

	public function testRoot(): void
	{
		$plugin = new Plugin('getkirby/test-plugin');
		$this->assertSame(__DIR__, $plugin->root());
	}

	public function testRootWithCustomSetup(): void
	{
		$plugin = new Plugin(
			name: 'getkirby/test-plugin',
			root: $custom = __DIR__ . '/test'
		);

		$this->assertSame($custom, $plugin->root());
	}

	public function testToArray(): void
	{
		$plugin = new Plugin(
			name: 'getkirby/test-plugin',
			root: $root = static::FIXTURES . '/plugin-version'
		);

		$expected = [
			'authors' => [
				['name' => 'A', 'email' => 'a@getkirby.com'],
				['name' => 'B', 'email' => 'b@getkirby.com']
			],
			'description' => 'Some really nice description',
			'name'        => 'getkirby/test-plugin',
			'license'     => [
				'link'   => null,
				'name'   => 'MIT',
				'status' => [
					'dialog' => null,
					'drawer' => null,
					'icon'   => 'check',
					'label'  => 'Valid license',
					'link'   => null,
					'theme'  => 'positive',
					'value'  => 'active',
				]
			],
			'link'        => 'https://getkirby.com',
			'root'        => $root,
			'version'     => '1.0.0'
		];

		$this->assertSame($expected, $plugin->toArray());
	}

	public function testUpdates(): void
	{
		$plugin = new Plugin(
			name: 'getkirby/public',
			root: static::FIXTURES . '/plugin-version'
		);
		$updates = $plugin->updates();

		$this->assertInstanceOf(Updates::class, $updates);

		// instance should be cached
		$this->assertSame($updates, $plugin->updates());

		// should use the requested data and
		// suggest feature updates by default
		$this->assertSame(Status::Update, $updates->status());
		$this->assertSame('1.0.0', $updates->currentVersion());
		$this->assertSame('88888.8.8', $updates->targetVersion());
	}

	public function testUpdatesDisabled1(): void
	{
		$this->app->clone([
			'options' => [
				'updates' => [
					'plugins' => false
				]
			]
		]);

		$plugin = new Plugin(
			name: 'getkirby/public',
			root: static::FIXTURES . '/plugin-version'
		);
		$updates = $plugin->updates();

		$this->assertNull($updates);
	}

	public function testUpdatesDisabled2(): void
	{
		$this->app->clone([
			'options' => [
				'updates' => [
					'plugins' => [
						'*' => true,
						'getkirby/*' => true,
						'getkirby/something' => true,
						'getkirby/pub*' => false
					]
				]
			]
		]);

		$plugin = new Plugin(
			name: 'getkirby/public',
			root: static::FIXTURES . '/plugin-version'
		);

		$updates = $plugin->updates();

		$this->assertNull($updates);
	}

	public function testUpdatesDisabled3(): void
	{
		$this->app->clone([
			'options' => [
				'updates' => false
			]
		]);

		$plugin = new Plugin(
			name: 'getkirby/public',
			root: static::FIXTURES . '/plugin-version'
		);

		$updates = $plugin->updates();

		$this->assertNull($updates);
	}

	public function testUpdatesDisabled4(): void
	{
		// the plugin update check does not support the
		// security mode yet because the hub is missing
		// where plugin devs can manage the security status
		// of their plugins
		$this->app->clone([
			'options' => [
				'updates' => 'security'
			]
		]);

		$plugin = new Plugin(
			name: 'getkirby/public',
			root: static::FIXTURES . '/plugin-version'
		);

		$updates = $plugin->updates();

		$this->assertNull($updates);
	}

	public function testUpdatesNoCustomConfig(): void
	{
		$this->app->clone([
			'options' => [
				'updates' => [
					'plugins' => [
						'getkirby/something' => false
					]
				]
			]
		]);

		$plugin = new Plugin(
			name: 'getkirby/public',
			root: static::FIXTURES . '/plugin-version'
		);
		$updates = $plugin->updates();

		$this->assertInstanceOf(Updates::class, $updates);

		// instance should be cached
		$this->assertSame($updates, $plugin->updates());

		// should use the requested data and
		// suggest feature updates by default
		$this->assertSame(Status::Update, $updates->status());
		$this->assertSame('1.0.0', $updates->currentVersion());
		$this->assertSame('88888.8.8', $updates->targetVersion());
	}

	public function testUpdateStatus(): void
	{
		$plugin = new Plugin(
			name: 'getkirby/public',
			root: static::FIXTURES . '/plugin-version'
		);

		$status = $plugin->updateStatus();

		$this->assertInstanceOf(UpdateStatus::class, $status);
		$this->assertSame('update', $status->status());
		$this->assertSame('1.0.0', $status->currentVersion());
		$this->assertSame('88888.8.8', $status->targetVersion());
	}

	public function testUpdateStatusDisabled(): void
	{
		$this->app->clone([
			'options' => [
				'updates' => false
			]
		]);

		$plugin = new Plugin(
			name: 'getkirby/public',
			root: static::FIXTURES . '/plugin-version'
		);

		$this->assertNull($plugin->updateStatus());
	}

	public function testUpdateStatusWithData(): void
	{
		$plugin = new Plugin(
			name: 'getkirby/public',
			root: static::FIXTURES . '/plugin-version'
		);

		$status = $plugin->updateStatus([
			'latest' => '87654.3.2',
			'versions' => [
				'*' => [
					'latest' => $plugin->version(),
					'status' => 'active-support'
				]
			],
			'urls' => [
				'*' => [
					'changes' => 'https://other-domain.com/releases/{{ version }}',
					'upgrade' => 'https://other-domain.com/releases/87654'
				]
			],
			'incidents' => [],
			'messages' => []
		]);

		$this->assertSame('upgrade', $status->status());
		$this->assertSame('87654.3.2', $status->targetVersion());
		$this->assertSame('https://other-domain.com/releases/87654', $status->url());

		// the custom data should be used for all later calls
		$this->assertSame('87654.3.2', $plugin->updateStatus()->targetVersion());
		$this->assertSame('87654.3.2', $plugin->updates()->targetVersion());
	}

	public function testUpdateStatusWithDataAfterUpdates(): void
	{
		$plugin = new Plugin(
			name: 'getkirby/public',
			root: static::FIXTURES . '/plugin-version'
		);

		$updates = $plugin->updates();
		$status  = $plugin->updateStatus(['latest' => '87654.3.2']);

		// the existing instance should not be replaced
		$this->assertSame('99999.9.9', $status->latestVersion());
		$this->assertSame($updates, $plugin->updates());
	}

	#[TestWith([false])]
	#[TestWith([['plugins' => false]])]
	#[TestWith([['plugins' => ['getkirby/*' => false]]])]
	public function testUpdateStatusWithDataDisabled(array|bool $option): void
	{
		$this->app->clone([
			'options' => [
				'updates' => $option
			]
		]);

		$plugin = new Plugin(
			name: 'getkirby/public',
			root: static::FIXTURES . '/plugin-version'
		);

		$this->assertNull($plugin->updateStatus(['latest' => '87654.3.2']));
		$this->assertNull($plugin->updates());
	}

	public function testUpdatesUnknownPlugin(): void
	{
		$plugin = new Plugin(
			name: 'getkirby/unknown',
			root: static::FIXTURES . '/plugin-version'
		);

		$updates = $plugin->updates();

		$this->assertInstanceOf(Updates::class, $updates);

		// instance should be cached
		$this->assertSame($updates, $plugin->updates());

		// should use the requested data;
		// error (because getkirby.com provides no data)
		$this->assertSame(Status::Error, $updates->status());
		$this->assertSame('1.0.0', $updates->currentVersion());
		$this->assertNull($updates->targetVersion());

		// curl's wording for a missing local file differs between
		// versions ("Couldn't open file" vs. "Could not open file")
		$this->assertSame([
			'Could not load update data for plugin getkirby/unknown: Couldn\'t open file ' .
			static::FIXTURES . '/updates/plugins/getkirby/unknown.json'
		], array_map(
			fn ($e) => str_replace('Could not open file', 'Couldn\'t open file', $e->getMessage()),
			$updates->exceptions()
		));
	}

	public function testUpdatesWithKirbyOption(): void
	{
		$this->app->clone([
			'options' => [
				'updates' => ['kirby' => 'security']
			]
		]);

		$plugin = new Plugin(
			name: 'getkirby/public',
			root: static::FIXTURES . '/plugin-version'
		);

		$this->assertInstanceOf(Updates::class, $plugin->updates());
	}

	public function testUpdatesWithoutVersion(): void
	{
		$plugin = new Plugin(
			name: 'getkirby/public',
			root: static::FIXTURES . '/plugin'
		);

		$updates = $plugin->updates();

		$this->assertInstanceOf(Updates::class, $updates);

		// instance should be cached
		$this->assertSame($updates, $plugin->updates());

		// should use the requested data;
		// error (because no current version is known)
		$this->assertSame(Status::Error, $updates->status());
		$this->assertNull($updates->currentVersion());
		$this->assertNull($updates->targetVersion());
		$this->assertSame([], $updates->exceptions());
	}

	public function testUpdatesWithPrefix(): void
	{
		$plugin = new Plugin(
			name: 'getkirby/public',
			root: static::FIXTURES . '/plugin-version-prefix'
		);
		$updates = $plugin->updates();

		$this->assertInstanceOf(Updates::class, $updates);

		// instance should be cached
		$this->assertSame($updates, $plugin->updates());

		// should use the requested data and
		// suggest feature updates by default
		$this->assertSame(Status::Update, $updates->status());
		$this->assertSame('1.0.0', $updates->currentVersion());
		$this->assertSame('88888.8.8', $updates->targetVersion());
	}

	public function testVersion(): void
	{
		$plugin = new Plugin(
			name: 'getkirby/test-plugin',
			root: static::FIXTURES . '/plugin-version'
		);

		$this->assertSame('1.0.0', $plugin->version());
	}

	public function testVersionComposer(): void
	{
		$plugin = new Plugin(
			name: 'getkirby/test-plugin-composer',
			root: static::FIXTURES . '/plugin-version-composer'
		);

		$this->assertSame('5.2.3', $plugin->version());
	}

	public function testVersionComposerNoVersionSet(): void
	{
		$plugin = new Plugin(
			name: 'getkirby/test-plugin',
			root: static::FIXTURES . '/plugin-version-composer-noversionset'
		);

		$this->assertNull($plugin->version());
	}

	public function testVersionComposerOverride(): void
	{
		$plugin = new Plugin(
			name: 'getkirby/test-plugin-composer',
			root: static::FIXTURES . '/plugin-version-composer-override'
		);

		$this->assertSame('5.2.3', $plugin->version());
	}

	public function testVersionFromArgument(): void
	{
		$plugin = new Plugin(
			name: 'getkirby/test-plugin',
			root: static::FIXTURES . '/plugin-version',
			version: '1.2.0'
		);

		$this->assertSame('1.2.0', $plugin->version());
	}

	public function testVersionFromInfo(): void
	{
		$plugin = new Plugin(
			name: 'getkirby/test-plugin',
			root: static::FIXTURES . '/plugin-version',
			info: [
				'version' => '1.1.0'
			]
		);

		$this->assertSame('1.1.0', $plugin->version());
	}

	public function testVersionInvalid(): void
	{
		$plugin = new Plugin(
			name: 'getkirby/test-plugin',
			root: static::FIXTURES . '/plugin-version-invalid'
		);

		$this->assertNull($plugin->version());
	}

	public function testVersionMissing(): void
	{
		$plugin = new Plugin(
			name: 'getkirby/test-plugin',
			root: static::FIXTURES . '/plugin'
		);

		$this->assertNull($plugin->version());
	}

	public function testVersionPrefixed(): void
	{
		$plugin = new Plugin(
			name: 'getkirby/test-plugin',
			root: static::FIXTURES . '/plugin-version-prefix'
		);

		$this->assertSame('1.0.0', $plugin->version());
	}
}
