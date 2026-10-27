<?php

namespace Kirby\Api;

use Kirby\Cms\App;
use Kirby\TestCase;
use PHPUnit\Framework\Attributes\CoversFile;

#[CoversFile(KIRBY_DIR . '/config/api/routes/roles.php')]
class RolesRoutesTest extends TestCase
{
	protected function setUp(): void
	{
		$this->app = new App([
			'options' => [
				'api.allowImpersonation' => true
			],
			'roots' => [
				'index' => '/dev/null'
			],
			'roles' => [
				[
					'name'  => 'admin',
					'title' => 'Admin',
				],
				[
					'name'  => 'editor',
					'title' => 'Editor',
				]
			]
		]);

		$this->app->impersonate('kirby');
	}

	public function testGet(): void
	{
		$app = $this->app;

		$response = $app->api()->call('roles/editor');

		$this->assertSame('editor', $response['data']['name']);
		$this->assertSame('Editor', $response['data']['title']);
	}

	public function testList(): void
	{
		$app = $this->app;

		$response = $app->api()->call('roles');

		$this->assertSame('admin', $response['data'][0]['name']);
		$this->assertSame('editor', $response['data'][1]['name']);
	}
}
