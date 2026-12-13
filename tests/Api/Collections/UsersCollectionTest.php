<?php

namespace Kirby\Api;

use Kirby\Cms\App;

class UsersCollectionTest extends CollectionTestCase
{
	protected function setUp(): void
	{
		$this->app = new App([
			'roots' => [
				'index' => static::tmp()
			],
			'users' => [
				['email' => 'a@getkirby.com'],
				['email' => 'b@getkirby.com']
			]
		]);

		$this->api = $this->app->api();

		$this->app->impersonate('kirby');
	}

	public function testDefaultCollection(): void
	{
		$collection = $this->api->collection('users');
		$result     = $collection->toArray();

		$this->assertCount(2, $result);
		$this->assertSame('a@getkirby.com', $result[0]['email']);
		$this->assertSame('b@getkirby.com', $result[1]['email']);
	}

	public function testPassedCollection(): void
	{
		$collection = $this->api->collection('users', $this->app->users()->offset(1));
		$result     = $collection->toArray();

		$this->assertCount(1, $result);
		$this->assertSame('b@getkirby.com', $result[0]['email']);
	}
}
