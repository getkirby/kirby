<?php

namespace Kirby\Api;

use Kirby\Cms\App;
use PHPUnit\Framework\Attributes\CoversFile;

#[CoversFile(KIRBY_DIR . '/config/api/collections.php')]
class RolesCollectionTest extends CollectionTestCase
{
	protected function setUp(): void
	{
		$this->app = new App([
			'roots' => [
				'index' => static::tmp()
			],
			'roles' => [
				[
					'name' => 'admin',
				],
				[
					'name' => 'editor',
				]
			]
		]);

		$this->api = $this->app->api();
	}

	public function testCollection(): void
	{
		$collection = $this->api->collection('roles', $this->app->roles());
		$result     = $collection->toArray();

		$this->assertCount(2, $result);
		$this->assertSame('admin', $result[0]['name']);
		$this->assertSame('editor', $result[1]['name']);
	}
}
