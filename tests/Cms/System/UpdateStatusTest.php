<?php

namespace Kirby\Cms\System;

use Kirby\Cms\Updates;
use Kirby\Cms\Updates\Feed;
use Kirby\Cms\Updates\MockApp;
use Kirby\Exception\Exception;
use Kirby\Filesystem\Dir;
use Kirby\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(UpdateStatus::class)]
class UpdateStatusTest extends TestCase
{
	protected const array DATA = [
		'latest'   => '88888.8.8',
		'versions' => [
			'*' => [
				'latest' => '77777.7.7',
				'status' => 'active-support'
			]
		],
		'urls' => [
			'*' => [
				'changes' => 'https://getkirby.com/releases/{{ version }}',
				'upgrade' => 'https://getkirby.com/releases/88888'
			]
		],
		'incidents' => [
			[
				'affected'    => '<77777.7.7',
				'fixed'       => '77777.7.7',
				'severity'    => 'high',
				'description' => 'Some incident',
				'link'        => 'https://getkirby.com/security/some-incident'
			]
		],
		'messages' => []
	];
	public const string TMP = KIRBY_TMP_DIR . '/Cms.System.UpdateStatus';

	protected string $host;

	protected function setUp(): void
	{
		parent::setUp();
		$this->host = Feed::$host;
	}

	protected function tearDown(): void
	{
		parent::tearDown();
		Feed::$host         = $this->host;
		UpdateStatus::$host = 'https://getkirby.com';
		Dir::remove(static::TMP);
	}

	protected function app(): MockApp
	{
		MockApp::$version = '77777.1.2';

		return new MockApp([
			'roots' => [
				'index' => static::TMP
			]
		]);
	}

	public function testCompatibility(): void
	{
		$status = $this->updateStatus([
			...static::DATA,
			'compatibility' => [
				['plugin' => '^77777.7', 'kirby' => '^88888.0', 'latest' => '77777.7.7']
			]
		]);

		$this->assertSame(
			['status' => 'update', 'version' => '77777.7.7'],
			$status->compatibility('88888.0.0')
		);
	}

	public function testConstruct(): void
	{
		$status = new UpdateStatus($this->app(), false, static::DATA);
		$this->assertSame('security-update', $status->status());
	}

	public function testConstructWithUpdates(): void
	{
		$updates = new Updates($this->app(), false, static::DATA);
		$status  = new UpdateStatus($updates);
		$this->assertSame('security-update', $status->status());
	}

	public function testCurrentVersion(): void
	{
		$this->assertSame('77777.1.2', $this->updateStatus()->currentVersion());
	}

	public function testExceptionMessages(): void
	{
		$status = $this->updateStatus([...static::DATA, 'urls' => []]);

		$this->assertSame(
			['No matching URL found for Kirby@77777.7.7'],
			$status->exceptionMessages()
		);
	}

	public function testExceptions(): void
	{
		$status     = $this->updateStatus([...static::DATA, 'urls' => []]);
		$exceptions = $status->exceptions();

		$this->assertCount(1, $exceptions);
		$this->assertInstanceOf(Exception::class, $exceptions[0]);
		$this->assertSame('No matching URL found for Kirby@77777.7.7', $exceptions[0]->getMessage());
	}

	public function testHost(): void
	{
		UpdateStatus::$host = 'file://' . dirname(__DIR__) . '/Updates/fixtures/FeedTest';
		Feed::$host         = 'file://' . static::TMP . '/missing';

		MockApp::$version = '1.0.0';

		$app = new MockApp([
			'roots' => [
				'index' => static::TMP
			],
			'options' => [
				'remote' => ['protocols' => CURLPROTO_FILE]
			]
		]);

		// the deprecated host is still used by the new classes
		$updates = new Updates($app);
		$this->assertSame('2.0.0', $updates->latestVersion());
	}

	public function testIcon(): void
	{
		$this->assertSame('alert', $this->updateStatus()->icon());
	}

	public function testIsSecurityOnly(): void
	{
		$app = $this->app();

		$this->assertFalse((new UpdateStatus($app, false, []))->isSecurityOnly());
		$this->assertTrue((new UpdateStatus($app, true, []))->isSecurityOnly());
	}

	public function testLabel(): void
	{
		$this->assertSame(
			'Free security update 77777.7.7 available',
			$this->updateStatus()->label()
		);
	}

	public function testLatestVersion(): void
	{
		$this->assertSame('88888.8.8', $this->updateStatus()->latestVersion());
	}

	public function testMessages(): void
	{
		$this->assertSame([
			[
				'text' => 'Your installation might be affected by the following vulnerability (high severity): Some incident',
				'link' => 'https://getkirby.com/security/some-incident',
				'icon' => 'bug'
			]
		], $this->updateStatus()->messages());
	}

	public function testStatus(): void
	{
		$this->assertSame('security-update', $this->updateStatus()->status());
	}

	public function testSupportsPhp(): void
	{
		$status = $this->updateStatus([
			...static::DATA,
			'versions' => [
				'*' => ['latest' => '77777.7.7', 'status' => 'active-support', 'php' => '<5.0']
			]
		]);

		$this->assertFalse($status->supportsPhp('77777.7.7', '8.3.10'));
	}

	public function testTargetVersion(): void
	{
		$this->assertSame('77777.7.7', $this->updateStatus()->targetVersion());
	}

	public function testTheme(): void
	{
		$this->assertSame('negative', $this->updateStatus()->theme());
	}

	public function testToArray(): void
	{
		$this->assertSame([
			'currentVersion' => '77777.1.2',
			'icon'           => 'alert',
			'label'          => 'Free security update 77777.7.7 available',
			'latestVersion'  => '88888.8.8',
			'pluginName'     => null,
			'theme'          => 'negative',
			'url'            => 'https://getkirby.com/releases/77777.7.7',
		], $this->updateStatus()->toArray());
	}

	public function testUrl(): void
	{
		$this->assertSame(
			'https://getkirby.com/releases/77777.7.7',
			$this->updateStatus()->url()
		);
	}

	public function testVulnerabilities(): void
	{
		$this->assertSame(
			static::DATA['incidents'],
			$this->updateStatus()->vulnerabilities()
		);
	}

	protected function updateStatus(array $data = self::DATA): UpdateStatus
	{
		return new UpdateStatus(new Updates($this->app(), false, $data));
	}
}
