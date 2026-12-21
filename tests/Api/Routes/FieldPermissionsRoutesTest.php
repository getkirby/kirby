<?php

namespace Kirby\Api;

use Kirby\Exception\NotFoundException;
use Kirby\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class FieldPermissionsRoutesTest extends TestCase
{
	protected function setUp(): void
	{
		$content   = ['open' => 'a', 'readonly' => 'b', 'secret' => 'c'];
		$blueprint = [
			'fields' => [
				'open'     => ['type' => 'text'],
				'readonly' => [
					'type'        => 'text',
					'permissions' => ['editor' => ['update' => false]]
				],
				'secret'   => [
					'type'        => 'text',
					'permissions' => ['editor' => false]
				]
			]
		];

		$this->setUpSingleLanguage();

		$this->app = $this->app->clone([
			'blueprints' => [
				'files/test'   => $blueprint,
				'pages/test'   => $blueprint,
				'site'         => $blueprint,
				'users/editor' => ['name' => 'editor', ...$blueprint]
			],
			'options' => [
				'api.allowImpersonation' => true
			],
			'site' => [
				'content'  => $content,
				'children' => [
					[
						'slug'     => 'test',
						'template' => 'test',
						'content'  => $content,
						'files'    => [
							[
								'filename' => 'test.jpg',
								'template' => 'test',
								'content'  => ['template' => 'test', ...$content]
							]
						]
					]
				]
			],
			'users' => [
				[
					'id'      => 'editor',
					'email'   => 'editor@getkirby.com',
					'role'    => 'editor',
					'content' => $content
				]
			]
		]);
	}

	public function testFieldRoute(): void
	{
		$this->app->impersonate('editor@getkirby.com');

		$this->expectException(NotFoundException::class);
		$this->expectExceptionMessage('The field could not be found');

		$this->app->api()->call('pages/test/fields/secret/test');
	}

	public static function modelProvider(): array
	{
		return [
			'account' => ['account'],
			'file'    => ['pages/test/files/test.jpg'],
			'page'    => ['pages/test'],
			'site'    => ['site'],
			'user'    => ['users/editor'],
		];
	}

	#[DataProvider('modelProvider')]
	public function testGet(string $path): void
	{
		$this->app->impersonate('editor@getkirby.com');

		$content = $this->app->api()->call($path)['data']['content'];

		$this->assertSame('a', $content['open']);
		$this->assertSame('b', $content['readonly']);
		$this->assertArrayNotHasKey('secret', $content);
	}

	#[DataProvider('modelProvider')]
	public function testUpdate(string $path): void
	{
		$this->app->impersonate('editor@getkirby.com');

		$this->app->api()->call($path, 'PATCH', [
			'body' => [
				'open'     => 'changed',
				'readonly' => 'hacked',
				'secret'   => 'hacked'
			]
		]);

		$this->app->impersonate('kirby');

		$content = $this->app->api()->call($path === 'account' ? 'users/editor' : $path)['data']['content'];

		$this->assertSame('changed', $content['open']);
		$this->assertSame('b', $content['readonly']);
		$this->assertSame('c', $content['secret']);
	}
}
