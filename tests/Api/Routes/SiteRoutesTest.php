<?php

namespace Kirby\Api;

use Kirby\Cms\App;
use Kirby\TestCase;
use PHPUnit\Framework\Attributes\CoversFile;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversFile(KIRBY_DIR . '/config/api/routes/site.php')]
class SiteRoutesTest extends TestCase
{
	protected function setUp(): void
	{
		$this->app = new App([
			'options' => [
				'api.allowImpersonation' => true
			],
			'site' => [
				'content' => [
					'title' => 'Test Site'
				]
			]
		]);

		$this->app->impersonate('kirby');
	}

	public function testChildren(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug' => 'a',
					],
					[
						'slug' => 'b',
					]
				]
			]
		]);

		$app->impersonate('kirby');

		$response = $app->api()->call('site/children', 'GET');

		$this->assertCount(2, $response['data']);
		$this->assertSame('a', $response['data'][0]['id']);
		$this->assertSame('b', $response['data'][1]['id']);
	}

	public function testChildrenWithStatusFilter(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug' => 'child-a',
						'num'  => 1
					],
					[
						'slug' => 'child-b'
					]
				],
				'drafts' => [
					[
						'slug' => 'draft-a'
					]
				]
			]
		]);

		$app->impersonate('kirby');

		// all
		$response = $app->api()->call('site/children', 'GET', [
			'query' => ['status' => 'all']
		]);

		$this->assertCount(3, $response['data']);
		$this->assertSame('child-a', $response['data'][0]['id']);
		$this->assertSame('child-b', $response['data'][1]['id']);
		$this->assertSame('draft-a', $response['data'][2]['id']);

		// published
		$response = $app->api()->call('site/children', 'GET', [
			'query' => ['status' => 'published']
		]);

		$this->assertCount(2, $response['data']);
		$this->assertSame('child-a', $response['data'][0]['id']);
		$this->assertSame('child-b', $response['data'][1]['id']);

		// listed
		$response = $app->api()->call('site/children', 'GET', [
			'query' => ['status' => 'listed']
		]);

		$this->assertCount(1, $response['data']);
		$this->assertSame('child-a', $response['data'][0]['id']);

		// unlisted
		$response = $app->api()->call('site/children', 'GET', [
			'query' => ['status' => 'unlisted']
		]);

		$this->assertCount(1, $response['data']);
		$this->assertSame('child-b', $response['data'][0]['id']);

		// drafts
		$response = $app->api()->call('site/children', 'GET', [
			'query' => ['status' => 'drafts']
		]);

		$this->assertCount(1, $response['data']);
		$this->assertSame('draft-a', $response['data'][0]['id']);
	}

	public function testFile(): void
	{
		$app = $this->app->clone([
			'site' => [
				'files' => [
					[
						'filename' => 'a.jpg',
					],
				]
			]
		]);

		$app->impersonate('kirby');

		$response = $app->api()->call('site/files/a.jpg');

		$this->assertSame('a.jpg', $response['data']['filename']);
	}

	public function testFiles(): void
	{
		$app = $this->app->clone([
			'site' => [
				'files' => [
					[
						'filename' => 'c.jpg',
					],
					[
						'filename' => 'a.jpg',
					],
					[
						'filename' => 'b.jpg',
					]
				]
			]
		]);

		$app->impersonate('kirby');

		$response = $app->api()->call('site/files');

		$this->assertCount(3, $response['data']);
		$this->assertSame('a.jpg', $response['data'][0]['filename']);
		$this->assertSame('b.jpg', $response['data'][1]['filename']);
		$this->assertSame('c.jpg', $response['data'][2]['filename']);
	}

	public function testFilesSearch(): void
	{
		$app = $this->app->clone([
			'site' => [
				'files' => [
					['filename' => 'site-photo.jpg']
				],
				'children' => [
					[
						'slug'  => 'a',
						'files' => [
							['filename' => 'page-photo.jpg'],
							['filename' => 'document.pdf']
						]
					]
				]
			]
		]);

		$app->impersonate('kirby');

		// searches the files of all pages
		$response = $app->api()->call('files/search', 'GET', [
			'query' => ['q' => 'photo']
		]);

		$this->assertCount(1, $response['data']);
		$this->assertSame('page-photo.jpg', $response['data'][0]['filename']);
	}

	public function testFilesSearchWithPostRequest(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug'  => 'a',
						'files' => [
							['filename' => 'page-photo.jpg'],
							['filename' => 'document.pdf']
						]
					],
					[
						'slug'  => 'b',
						'files' => [
							['filename' => 'other-photo.jpg']
						]
					]
				]
			]
		]);

		$app->impersonate('kirby');

		$response = $app->api()->call('files/search', 'POST', [
			'body' => [
				'search' => 'photo'
			]
		]);

		$this->assertCount(2, $response['data']);
		$this->assertSame('page-photo.jpg', $response['data'][0]['filename']);
		$this->assertSame('other-photo.jpg', $response['data'][1]['filename']);

		// further query options from the body
		$response = $app->api()->call('files/search', 'POST', [
			'body' => [
				'search' => 'photo',
				'limit'  => 1
			]
		]);

		$this->assertCount(1, $response['data']);
		$this->assertSame('page-photo.jpg', $response['data'][0]['filename']);
	}

	public function testFilesSorted(): void
	{
		$app = $this->app->clone([
			'site' => [
				'files' => [
					[
						'filename' => 'a.jpg',
						'content'  => [
							'sort' => 2
						]
					],
					[
						'filename' => 'b.jpg',
						'content'  => [
							'sort' => 1
						]
					]
				]
			]
		]);

		$app->impersonate('kirby');

		$response = $app->api()->call('site/files');

		$this->assertSame('b.jpg', $response['data'][0]['filename']);
		$this->assertSame('a.jpg', $response['data'][1]['filename']);
	}

	public function testFind(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug' => 'a',
						'children' => [
							[
								'slug' => 'aa'
							],
							[
								'slug' => 'ab'
							]
						],
					],
					[
						'slug' => 'b'
					]
				]
			],
		]);

		$app->impersonate('kirby');

		// find single
		$result = $app->api()->call('site/find', 'POST', [
			'body' => [
				'a',
			]
		]);

		$this->assertCount(1, $result['data']);
		$this->assertSame('a', $result['data'][0]['id']);

		// find multiple
		$result = $app->api()->call('site/find', 'POST', [
			'body' => [
				'a',
				'a/aa',
				'b'
			]
		]);

		$this->assertCount(3, $result['data']);
		$this->assertSame('a', $result['data'][0]['id']);
		$this->assertSame('a/aa', $result['data'][1]['id']);
		$this->assertSame('b', $result['data'][2]['id']);
	}

	public function testFindOnlyAccessible(): void
	{
		$app = $this->app->clone([
			'blueprints' => [
				'pages/secret' => [
					'options' => ['access' => false],
				],
			],
			'site' => [
				'children' => [
					[
						'slug' => 'a',
						'children' => [
							[
								'slug' => 'aa'
							],
							[
								'slug'     => 'ab',
								'template' => 'secret'
							]
						],
					],
					[
						'slug' => 'b'
					],
					[
						'slug'     => 'c',
						'template' => 'secret'
					],
				]
			],
			'users' => [
				['email' => 'admin@getkirby.com', 'role' => 'admin']
			],
		]);

		$app->impersonate('admin@getkirby.com');

		// find single
		$result = $app->api()->call('site/find', 'POST', [
			'body' => [
				'c',
			]
		]);

		$this->assertCount(0, $result['data']);

		$result = $app->api()->call('site/find', 'POST', [
			'body' => [
				'a/ab',
			]
		]);

		$this->assertCount(0, $result['data']);

		// find multiple
		$result = $app->api()->call('site/find', 'POST', [
			'body' => [
				'a',
				'a/aa',
				'a/ab',
				'b',
				'c'
			]
		]);

		$this->assertCount(3, $result['data']);
		$this->assertSame('a', $result['data'][0]['id']);
		$this->assertSame('a/aa', $result['data'][1]['id']);
		$this->assertSame('b', $result['data'][2]['id']);
	}

	public function testGet(): void
	{
		$response = $this->app->api()->call('site', 'GET');

		$this->assertSame('Test Site', $response['data']['title']);
	}

	public static function malformedInputProvider(): array
	{
		return [
			'title'    => ['site/title', 'PATCH', ['title' => []], 400],
			'search'   => ['site/search', 'POST', ['limit' => [], 'offset' => 'abc'], 200],
			'paginate' => ['site/search', 'POST', ['paginate' => ['limit' => 'abc', 'page' => -1]], 200],
			'query'    => ['site/search', 'POST', ['search' => ['query' => ['a']]], 200],
			'find'     => ['site/find', 'POST', ['a', ['b'], null], 200],
			'nothing'  => ['site/find', 'POST', [], 200],
		];
	}

	#[DataProvider('malformedInputProvider')]
	public function testMalformedInput(string $path, string $method, array $body, int $code): void
	{
		$app = $this->app;

		$response = $app->api()->render($path, $method, ['body' => $body]);
		$this->assertSame($code, $response->code());
	}

	public function testSearchWithGetRequest(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug' => 'parent',
						'content' => [
							'title' => 'Projects'
						],
						'children' => [
							[
								'slug' => 'child',
								'content' => [
									'title' => 'Photography'
								],
							]
						]
					]
				]
			]
		]);

		$app->impersonate('kirby');

		$response = $app->api()->call('site/search', 'GET', [
			'query' => [
				'q' => 'Photo'
			]
		]);

		$this->assertCount(1, $response['data']);
		$this->assertSame('parent/child', $response['data'][0]['id']);
	}

	public function testSearchWithPostRequest(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug' => 'parent',
						'content' => [
							'title' => 'Projects'
						],
						'children' => [
							[
								'slug' => 'child',
								'content' => [
									'title' => 'Photography'
								],
							]
						]
					]
				]
			]
		]);

		$app->impersonate('kirby');

		$response = $app->api()->call('site/search', 'POST', [
			'body' => [
				'search' => 'Photo'
			]
		]);

		$this->assertCount(1, $response['data']);
		$this->assertSame('parent/child', $response['data'][0]['id']);
	}

	public function testSearchWithPostRequestIgnoresFilterBy(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug'    => 'photography',
						'content' => ['title' => 'Photography']
					],
					[
						'slug'    => 'design',
						'content' => ['title' => 'Design']
					]
				]
			]
		]);

		$app->impersonate('kirby');

		// filterBy slug = photography would normally return only 1 page;
		// since filterBy is stripped from the body, both pages are returned
		$response = $app->api()->call('site/search', 'POST', [
			'body' => [
				'filterBy' => [
					['field' => 'slug', 'operator' => '==', 'value' => 'photography']
				]
			]
		]);

		$this->assertCount(2, $response['data']);
	}

	public function testSearchWithPostRequestIgnoresSortBy(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug'    => 'a',
						'content' => ['title' => 'A']
					],
					[
						'slug'    => 'b',
						'content' => ['title' => 'B']
					]
				]
			]
		]);

		$app->impersonate('kirby');

		// sortBy in the body is stripped; default order (a, b) is preserved
		$response = $app->api()->call('site/search', 'POST', [
			'body' => [
				'sortBy' => 'slug desc'
			]
		]);

		$this->assertCount(2, $response['data']);
		$this->assertSame('a', $response['data'][0]['id']);
		$this->assertSame('b', $response['data'][1]['id']);
	}
}
