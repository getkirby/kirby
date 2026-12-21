<?php

namespace Kirby\Cms;

use Kirby\Cms\System\UpdateStatus;
use Kirby\Cms\Updates\Feed;
use Kirby\Cms\Updates\Status;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Exception\PermissionException;
use Kirby\Filesystem\Dir;
use Kirby\Filesystem\F;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;

#[CoversClass(System::class)]
class SystemTest extends TestCase
{
	public const string FIXTURES = __DIR__ . '/fixtures/SystemTest';

	protected static string $updatesHost;

	protected string|null $subTmp = null;

	public static function setUpBeforeClass(): void
	{
		static::$updatesHost = Feed::$host;
		Feed::$host = 'file://' . static::FIXTURES;
	}

	public static function tearDownAfterClass(): void
	{
		Feed::$host = static::$updatesHost;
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

	protected function tearDown(): void
	{
		if ($this->subTmp !== null) {
			chmod($this->subTmp, 0o755);
			Dir::remove($this->subTmp);
		}

		parent::tearDown();
	}

	public static function providerForServerNames(): array
	{
		return [
			['localhost', true],
			['mydomain.local', true],
			['mydomain.test', true],
			['mydomain.com', false],
			['mydomain.dev', false],
		];
	}

	public function testExtensions(): void
	{
		$system = new System($this->app);

		$expected = [
			'ctype'     => true,
			'curl'      => true,
			'dom'       => true,
			'filter'    => true,
			'hash'      => true,
			'iconv'     => true,
			'json'      => true,
			'libxml'    => true,
			'mbstring'  => true,
			'openssl'   => true,
			'SimpleXML' => true,
		];
		$this->assertSame($expected, $system->extensions());
	}

	public function testFolderUrlForContentFolder(): void
	{
		$system = new System($this->app->clone([
			'roots' => [
				'content' => static::tmp() . '/content'
			]
		]));

		Dir::remove(static::tmp() . '/content');

		$this->assertNull($system->folderUrl('content'));
		$this->assertNull($system->exposedFileUrl('content'));

		Dir::make(static::tmp() . '/content');

		$this->assertSame('/content', $system->folderUrl('content'));
		$this->assertSame('/content/site.txt', $system->exposedFileUrl('content'));
	}

	public function testFolderUrlForGitFolder(): void
	{
		$system = new System($this->app->clone([]));

		Dir::remove(static::tmp() . '/.git');

		$this->assertNull($system->folderUrl('git'));
		$this->assertNull($system->exposedFileUrl('git'));

		Dir::make(static::tmp() . '/.git');

		$this->assertSame('/.git', $system->folderUrl('git'));
		$this->assertSame('/.git/config', $system->exposedFileUrl('git'));
	}

	public function testFolderUrlForInsignificantFolder(): void
	{
		$system = new System($this->app->clone([
			'roots' => [
				'media' => static::tmp() . '/media'
			]
		]));

		Dir::make(static::tmp() . '/media');

		$this->assertSame('/media', $system->folderUrl('media'));
		$this->assertNull($system->exposedFileUrl('media'));
	}

	public function testFolderUrlForKirbyFolder(): void
	{
		$system = new System($this->app->clone([
			'roots' => [
				'kirby' => static::tmp() . '/kirby'
			]
		]));

		Dir::remove(static::tmp() . '/kirby');

		$this->assertNull($system->folderUrl('kirby'));
		$this->assertNull($system->exposedFileUrl('kirby'));

		Dir::make(static::tmp() . '/kirby');

		$this->assertSame('/kirby', $system->folderUrl('kirby'));
		$this->assertSame('/kirby/LICENSE.md', $system->exposedFileUrl('kirby'));
	}

	public function testFolderUrlForSiteFolder(): void
	{
		$system = new System($this->app->clone([
			'roots' => [
				'site'  => static::tmp() . '/site'
			]
		]));

		Dir::remove(static::tmp() . '/site');

		$this->assertNull($system->folderUrl('site'));

		// with blueprints
		Dir::remove(static::tmp() . '/site');
		F::write(static::tmp() . '/site/blueprints/site.yml', 'test');

		$this->assertSame('/site', $system->folderUrl('site'));
		$this->assertSame('/site/blueprints/site.yml', $system->exposedFileUrl('site'));

		// with templates
		Dir::remove(static::tmp() . '/site');
		F::write(static::tmp() . '/site/templates/default.php', 'test');

		$this->assertSame('/site', $system->folderUrl('site'));
		$this->assertSame('/site/templates/default.php', $system->exposedFileUrl('site'));

		// with snippets
		Dir::remove(static::tmp() . '/site');
		F::write(static::tmp() . '/site/snippets/header.php', 'test');

		$this->assertSame('/site', $system->folderUrl('site'));
		$this->assertSame('/site/snippets/header.php', $system->exposedFileUrl('site'));
	}

	public function testFolderUrlForUnknownFolder(): void
	{
		$system = new System($this->app->clone([]));

		$this->assertNull($system->folderUrl('unknown'));
		$this->assertNull($system->exposedFileUrl('unknown'));
	}

	public static function indexUrlsProvider(): array
	{
		return [
			['http://getkirby.com', 'getkirby.com'],
			['https://getkirby.com', 'getkirby.com'],
			['https://getkirby.com/test', 'getkirby.com/test'],
			['/', '/'],
			['/test', '/test']
		];
	}

	#[DataProvider('indexUrlsProvider')]
	public function testIndexUrl($indexUrl, $expected): void
	{
		$system = new System($this->app->clone([
			'options' => [
				'url' => $indexUrl
			]
		]));
		$this->assertSame($expected, $system->indexUrl($indexUrl));
	}

	public function testInfo(): void
	{
		$app = $this->app->clone([
			'languages' => [
				'en' => [
					'code' => 'en'
				],
				'de' => [
					'code' => 'de'
				]
			],
		]);
		$system = new System($app);
		$info   = $system->info();
		$this->assertSame(['en', 'de'], $info['languages']);
	}

	public static function rootsProvider(): array
	{
		return [
			['accounts'],
			['content'],
			['media'],
			['sessions'],
		];
	}

	/**
	 * @throws PermissionException
	 */
	#[DataProvider('rootsProvider')]
	public function testInitPermission($root): void
	{
		$this->subTmp = static::tmp() . '/' . ucfirst($root) . 'Test';

		$app = $this->app->clone([
			'roots' => [
				$root   => $this->subTmp . '/' . $root,
			]
		]);

		// create test roots
		Dir::make($this->subTmp);

		// set no writable
		chmod($this->subTmp, 0o444);

		// /site/accounts
		$this->expectException(PermissionException::class);
		$this->expectExceptionMessageIs('The ' . $root . ' directory could not be created');

		new System($app);
	}

	public function testIs2FA(): void
	{
		$app = $this->app->clone([
			'options' => [
				'auth' => [
					'methods' => ['password']
				]
			]
		]);
		$system = new System($app);
		$this->assertFalse($system->is2FA());

		$app = $this->app->clone([
			'options' => [
				'auth' => [
					'methods' => ['password' => ['2fa' => true]]
				]
			]
		]);
		$system = new System($app);
		$this->assertTrue($system->is2FA());
	}

	public function testIs2FAWithTOTP(): void
	{
		$app = $this->app->clone([
			'options' => [
				'auth' => [
					'methods' => ['password']
				]
			]
		]);
		$system = new System($app);
		$this->assertFalse($system->is2FAWithTOTP());

		$app = $this->app->clone([
			'options' => [
				'auth' => [
					'methods' => ['password' => ['2fa' => true]]
				]
			]
		]);
		$system = new System($app);
		$this->assertTrue($system->is2FAWithTOTP());

		$app = $this->app->clone([
			'options' => [
				'auth' => [
					'challenges' => ['email'],
					'methods' => ['password' => ['2fa' => true]]
				]
			]
		]);
		$system = new System($app);
		$this->assertFalse($system->is2FAWithTOTP());
	}

	public function testIsInstallableOnLocalhost(): void
	{
		$app = $this->app->clone([
			'server' => [
				'REMOTE_ADDR' => '127.0.0.1',
			]
		]);

		$system = new System($app);

		$this->assertTrue($system->isInstallable());
	}

	public function testIsInstallableOnPublicServer(): void
	{
		$app = $this->app->clone([
			'server' => [
				'REMOTE_ADDR' => '1.2.3.4',
			]
		]);

		$system = new System($app);

		$this->assertFalse($system->isInstallable());
	}

	public function testIsInstallableOnPublicServerWithOverride(): void
	{
		$app = $this->app->clone([
			'options' => [
				'panel' => [
					'install' => true
				]
			],
			'server' => [
				'REMOTE_ADDR' => '1.2.3.4',
			]
		]);

		$system = new System($app);

		$this->assertTrue($system->isInstallable());
	}

	public function testIsInstalled(): void
	{
		$system = new System($this->app);
		$this->assertFalse($system->isInstalled());

		$this->app->users()->create([
			'email'    => 'test@getkirby.com',
			'password' => 'test123456',
			'role'     => 'admin'
		]);

		$this->assertTrue($system->isInstalled());
	}

	public function testIsLocal(): void
	{
		// yep
		$app = $this->app->clone([
			'server' => [
				'REMOTE_ADDR' => '127.0.0.1',
			]
		]);

		$system = new System($app);

		$this->assertTrue($system->isLocal());

		// nope
		$app = $this->app->clone([
			'server' => [
				'REMOTE_ADDR' => '1.2.3.4',
			]
		]);

		$system = new System($app);

		$this->assertFalse($system->isLocal());
	}

	public function testIsOk(): void
	{
		$app = $this->app->clone([
			'server' => [
				'REMOTE_ADDR'     => '127.0.0.1',
				'SERVER_SOFTWARE' => 'Apache'
			]
		]);

		$system = new System($app);

		$this->assertTrue($system->isOk());
	}

	public function testIsOkContentMissingPermissions(): void
	{
		// reset permissions in `tearDown()`
		$this->subTmp = static::tmp() . '/content';

		$system = new System($this->app);

		chmod($this->app->root('content'), 0o000);

		$this->assertFalse($system->isOk());
	}

	public function testLicense(): void
	{
		$system = new System($this->app);
		$this->assertInstanceOf(License::class, $system->license());
	}

	public function testLicenseTriggersReissue(): void
	{
		$root = static::tmp() . '/license/.license';

		Dir::make(dirname($root));
		F::write($root, json_encode([
			'code'    => LicenseType::Free->prefix(),
			'domain'  => 'sandbox.test',
			'expires' => '2000-01-01 00:00:00',
		]));

		$app = $this->app->clone([
			'options' => [
				'url' => 'https://sandbox.test',
			],
			'server' => [
				'REMOTE_ADDR' => '127.0.0.1',
			],
			'roots' => [
				'license' => $root
			]
		]);

		$this->subTmp = dirname($root);

		// the stored license is expired before it is loaded
		$this->assertTrue(License::read()->isExpired());

		// loading it triggers the reissue (here a free + local
		// self-sign), so it is no longer expired afterwards
		$license = new System($app)->license();
		$this->assertFalse($license->isExpired());
	}

	public function testLoginMethods(): void
	{
		$this->assertSame(['password' => []], $this->app->system()->loginMethods());
	}

	public static function loginMethodsProvider(): array
	{
		return [
			[
				'password',
				['password' => []]
			],
			[
				'password-reset',
				['password-reset' => []]
			],
			[
				['password-reset'],
				['password-reset' => []]
			],
			[
				['password-reset' => true],
				['password-reset' => []]
			],
			[
				['password-reset' => []],
				['password-reset' => []]
			],
			[
				['password-reset' => ['option' => 'test']],
				['password-reset' => ['option' => 'test']]
			],
			[
				['password', 'password-reset'],
				['password' => [], 'password-reset' => []]
			],
			[
				['code', 'password'],
				['code' => [], 'password' => []]
			],
			[
				['code', 'password-reset'],
				['password-reset' => []]
			],
			[
				['password' => ['2fa' => true], 'code'],
				['password' => ['2fa' => true]]
			],
			[
				['password' => ['2fa' => true], 'password-reset'],
				['password' => ['2fa' => true]]
			],
			[
				['password' => ['2fa' => true], 'code', 'password-reset'],
				['password' => ['2fa' => true]]
			]
		];
	}

	#[DataProvider('loginMethodsProvider')]
	public function testLoginMethodsCustom($option, $expected): void
	{
		$app = $this->app->clone([
			'options' => [
				'auth.debug'   => false,
				'auth.methods' => $option
			]
		]);
		$this->assertSame($expected, $app->system()->loginMethods());
	}

	public function testLoginMethodsDebug1(): void
	{
		$app = $this->app->clone([
			'options' => [
				'debug' => true,
				'auth.methods' => ['code', 'password-reset']
			]
		]);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('The "code" and "password-reset" login methods cannot be enabled together');
		$app->system()->loginMethods();
	}

	public function testLoginMethodsDebug2(): void
	{
		$app = $this->app->clone([
			'options' => [
				'debug' => true,
				'auth.methods' => [
					'password' => ['2fa' => true],
					'code'
				]
			]
		]);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('The "code" login method cannot be enabled when 2FA is required');
		$app->system()->loginMethods();
	}

	public function testLoginMethodsDebug3(): void
	{
		$app = $this->app->clone([
			'options' => [
				'debug' => true,
				'auth.methods' => [
					'password' => ['2fa' => true],
					'password-reset'
				]
			]
		]);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('The "password-reset" login method cannot be enabled when 2FA is required');
		$app->system()->loginMethods();
	}

	public function testPlugins(): void
	{
		$system = new System($this->app);
		$this->assertInstanceOf(Collection::class, $system->plugins());
	}

	public function testServerSoftware(): void
	{
		$app = $this->app->clone([
			'server' => [
				'SERVER_SOFTWARE' => $software = 'Apache'
			]
		]);

		$system = new System($app);
		$this->assertSame($software, $system->serverSoftware());
	}

	public function testServerSoftwareInvalid(): void
	{
		$app = $this->app->clone([
			'server' => [
				'SERVER_SOFTWARE' => null
			]
		]);

		$system = new System($app);
		$this->assertSame('–', $system->serverSoftware());
	}

	public function testServerSoftwareShort(): void
	{
		$app = $this->app->clone([
			'server' => [
				'SERVER_SOFTWARE' => $software = 'nginx/1.25.4'
			]
		]);

		$system = new System($app);
		$this->assertSame($software, $system->serverSoftwareShort());

		$app = $this->app->clone([
			'server' => [
				'SERVER_SOFTWARE' => $software = 'Apache/2.4.7 (Ubuntu)'
			]
		]);

		$system = new System($app);
		$this->assertSame('Apache/2.4.7', $system->serverSoftwareShort());
	}

	public function testStatus(): void
	{
		$system = new System($this->app);

		$expected = [
			'accounts' => true,
			'content'  => true,
			'media'    => true,
			'sessions' => true,
		];
		$this->assertSame($expected, $system->status());
		$this->assertSame($expected, $system->toArray());
		$this->assertSame($expected, $system->__debugInfo());
	}

	public function testStatusContentMissingPermissions(): void
	{
		// reset permissions in `tearDown()`
		$this->subTmp = static::tmp() . '/content';

		$system = new System($this->app);

		chmod($this->app->root('content'), 0o000);
		$this->assertFalse($system->status()['content']);
	}

	public function testTitle(): void
	{
		$app = $this->app->clone([
			'blueprints' => [
				'site' => [
					'title' => $expected = 'Great site'
				]
			]
		]);

		$this->assertSame($expected, $app->system()->title());

		$app = $app->clone([
			'site' => [
				'content' => [
					'title' => $expected = 'Better site'
				]
			]
		]);

		$this->assertSame($expected, $app->system()->title());
	}

	public function testUpdates(): void
	{
		$system  = new System($this->app);
		$updates = $system->updates();

		$this->assertInstanceOf(Updates::class, $updates);

		// instance should be cached
		$this->assertSame($updates, $system->updates());

		// should use the requested data and
		// suggest feature updates by default
		$this->assertSame(Status::Update, $updates->status());
		$this->assertSame('88888.8.8', $updates->targetVersion());
	}

	public function testUpdatesDisabled1(): void
	{
		$app = $this->app->clone([
			'options' => [
				'updates' => [
					'kirby' => false
				]
			]
		]);

		$system  = new System($app);
		$updates = $system->updates();

		$this->assertNull($updates);
	}

	public function testUpdatesDisabled2(): void
	{
		$app = $this->app->clone([
			'options' => [
				'updates' => false
			]
		]);

		$system  = new System($app);
		$updates = $system->updates();

		$this->assertNull($updates);
	}

	public function testUpdatesSecurity1(): void
	{
		$app = $this->app->clone([
			'options' => [
				'updates' => [
					'kirby' => 'security'
				]
			]
		]);

		$system  = new System($app);
		$updates = $system->updates();

		$this->assertInstanceOf(Updates::class, $updates);

		// instance should be cached
		$this->assertSame($updates, $system->updates());

		// should use the requested data and
		// only suggest security updates
		$this->assertSame(Status::NotVulnerable, $updates->status());
		$this->assertNull($updates->targetVersion());
	}

	public function testUpdatesSecurity2(): void
	{
		$app = $this->app->clone([
			'options' => [
				'updates' => 'security'
			]
		]);

		$system  = new System($app);
		$updates = $system->updates();

		$this->assertInstanceOf(Updates::class, $updates);

		// instance should be cached
		$this->assertSame($updates, $system->updates());

		// should use the requested data and
		// only suggest security updates
		$this->assertSame(Status::NotVulnerable, $updates->status());
		$this->assertNull($updates->targetVersion());
	}

	public function testUpdateStatus(): void
	{
		$system = new System($this->app);

		$status = $system->updateStatus();

		$this->assertInstanceOf(UpdateStatus::class, $status);
		$this->assertSame('update', $status->status());
		$this->assertSame('88888.8.8', $status->targetVersion());
	}

	public function testUpdateStatusDisabled(): void
	{
		$app = $this->app->clone([
			'options' => [
				'updates' => false
			]
		]);

		$system = new System($app);

		$this->assertNull($system->updateStatus());
	}

	public function testUpdateStatusWithData(): void
	{
		$system = new System($this->app);

		$status = $system->updateStatus([
			'latest' => '87654.3.2',
			'versions' => [
				'*' => [
					'latest' => $this->app->version(),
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
		$this->assertSame('87654.3.2', $system->updateStatus()->targetVersion());
		$this->assertSame('87654.3.2', $system->updates()->targetVersion());
	}

	public function testUpdateStatusWithDataAfterUpdates(): void
	{
		$system  = new System($this->app);
		$updates = $system->updates();
		$status  = $system->updateStatus(['latest' => '87654.3.2']);

		// the existing instance should not be replaced
		$this->assertSame('99999.9.9', $status->latestVersion());
		$this->assertSame($updates, $system->updates());
	}

	#[TestWith([false])]
	#[TestWith([['kirby' => false]])]
	public function testUpdateStatusWithDataDisabled(array|bool $option): void
	{
		$app = $this->app->clone([
			'options' => [
				'updates' => $option
			]
		]);

		$system = new System($app);

		$this->assertNull($system->updateStatus(['latest' => '87654.3.2']));
		$this->assertNull($system->updates());
	}
}
