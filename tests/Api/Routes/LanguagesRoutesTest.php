<?php

namespace Kirby\Api;

use Exception;
use Kirby\Cms\App;
use Kirby\TestCase;

class LanguagesRoutesTest extends TestCase
{
	protected function setUp(): void
	{
		$this->app = new App([
			'options' => [
				'api.allowImpersonation' => true,
				'languages' => true
			],
			'languages' => [
				[
					'code'    => 'en',
					'name'    => 'English',
					'default' => true
				],
				[
					'code'    => 'de',
					'name'    => 'Deutsch',
				]
			]
		]);

		$this->app->impersonate('kirby');
	}

	public function testCreate(): void
	{
		$app = $this->app;

		$response = $app->api()->call('languages', 'POST', [
			'body' => [
				'code' => 'fr',
				'name' => 'Français'
			]
		]);

		$this->assertSame('fr', $response['data']['code']);
		$this->assertSame('Français', $app->language('fr')->name());
	}

	public function testCreateDisabled(): void
	{
		$app = $this->app->clone([
			'options' => [
				'languages' => false
			]
		]);

		$this->expectException(Exception::class);
		$this->expectExceptionMessageIs('No route found for path: "languages" and request method: "POST"');

		$response = $app->api()->call('languages', 'POST');
	}

	public function testDeleteDisabled(): void
	{
		$app = $this->app->clone([
			'options' => [
				'languages' => false
			]
		]);

		$this->expectException(Exception::class);
		$this->expectExceptionMessageIs('No route found for path: "languages/de" and request method: "DELETE"');

		$response = $app->api()->call('languages/de', 'DELETE');
	}

	public function testGet(): void
	{
		$app = $this->app;

		$response = $app->api()->call('languages/de');

		$this->assertSame('de', $response['data']['code']);
	}

	public function testGetDisabled(): void
	{
		$app = $this->app->clone([
			'options' => [
				'languages' => false
			]
		]);

		$this->expectException(Exception::class);
		$this->expectExceptionMessageIs('No route found for path: "languages/de" and request method: "GET"');

		$response = $app->api()->call('languages/de');
	}

	public function testList(): void
	{
		$app = $this->app;

		$response = $app->api()->call('languages');

		$this->assertSame('en', $response['data'][0]['code']);
		$this->assertSame('de', $response['data'][1]['code']);
	}

	public function testListDisabled(): void
	{
		$app = $this->app->clone([
			'options' => [
				'languages' => false
			]
		]);

		$this->expectException(Exception::class);
		$this->expectExceptionMessageIs('No route found for path: "languages" and request method: "GET"');

		$response = $app->api()->call('languages');
	}

	public function testListInSingleLanguageSite(): void
	{
		$app = new App([
			'options' => [
				'api.allowImpersonation' => true,
				'languages' => true
			]
		]);

		$app->impersonate('kirby');

		$response = $app->api()->call('languages');

		$this->assertSame(['en'], array_column($response['data'], 'code'));
	}

	public function testUpdate(): void
	{
		$app = $this->app;

		$response = $app->api()->call('languages/de', 'PATCH', [
			'body' => [
				'name' => 'German'
			]
		]);

		$this->assertSame('German', $response['data']['name']);
	}

	public function testUpdateDisabled(): void
	{
		$app = $this->app->clone([
			'options' => [
				'languages' => false
			]
		]);

		$this->expectException(Exception::class);
		$this->expectExceptionMessageIs('No route found for path: "languages/de" and request method: "PATCH"');

		$response = $app->api()->call('languages/de', 'PATCH');
	}
}
