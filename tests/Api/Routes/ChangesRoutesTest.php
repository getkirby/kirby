<?php

namespace Kirby\Api;

use Kirby\Cms\App;
use Kirby\Exception\InvalidArgumentException;
use Kirby\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class ChangesRoutesTest extends TestCase
{
	protected function setUp(): void
	{
		$this->app = new App([
			'options' => [
				'api.allowImpersonation' => true
			],
			'site' => [
				'children' => [
					[
						'slug' => 'a'
					]
				]
			]
		]);

		$this->app->impersonate('kirby');
	}

	public function testPublishIgnoresQuery(): void
	{
		$this->app->api()->call(
			path: 'pages/a/changes/publish',
			method: 'POST',
			requestData: [
				'body'  => ['title' => 'Test'],
				'query' => ['language' => 'en']
			]
		);

		$content = $this->app->page('a')->version('latest')->read('default');

		$this->assertSame('Test', $content['title']);
		$this->assertArrayNotHasKey('language', $content);
	}

	public function testSaveIgnoresQuery(): void
	{
		$this->app->api()->call(
			path: 'pages/a/changes/save',
			method: 'POST',
			requestData: [
				'body'  => ['title' => 'Test'],
				'query' => ['language' => 'en']
			]
		);

		$content = $this->app->page('a')->version('changes')->read('default');

		$this->assertSame('Test', $content['title']);
		$this->assertArrayNotHasKey('language', $content);
	}

	public function testUnlock(): void
	{
		$response = $this->app->api()->call(
			path: 'pages/a/changes/unlock',
			method: 'POST'
		);

		$this->assertSame(['status' => 'ok'], $response);
	}

	public function testUnlockWithInvalidModelType(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Invalid model type: foo');

		$this->app->api()->call(
			path: 'foo/bar/changes/unlock',
			method: 'POST'
		);
	}

	public static function missingModelProvider(): array
	{
		return [
			'file' => ['pages/a/files/missing.jpg'],
			'page' => ['pages/missing'],
			'user' => ['users/missing'],
		];
	}

	#[DataProvider('missingModelProvider')]
	public function testUnlockWithMissingModel(string $path): void
	{
		$response = $this->app->api()->call(
			path: $path . '/changes/unlock',
			method: 'POST'
		);

		$this->assertSame(['status' => 'ok'], $response);
	}
}
