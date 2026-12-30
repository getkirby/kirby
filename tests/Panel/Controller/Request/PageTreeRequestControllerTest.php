<?php

namespace Kirby\Panel\Controller\Request;

use Kirby\Cms\App;
use Kirby\Exception\ErrorPageException;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Filesystem\F;
use Kirby\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(PageTreeRequestController::class)]
class PageTreeRequestControllerTest extends TestCase
{
	protected function setUp(): void
	{
		$this->app = new App([
			'site' => [
				'children' => [
					[
						'slug'     => 'articles',
						'content'  => [
							'title' => 'Blog articles',
							'uuid'  => 'articles'
						],
						'children' => [
							[
								'slug'     => 'article-1',
								'template' => 'note',
								'content'  => [
									'uuid'  => 'article-1'
								],
							],
							[
								'slug' => 'article-2',
								'content'  => [
									'uuid'  => 'article-2'
								],
								'children' => [
									['slug' => 'subarticle']
								]
							],
							[
								'slug'     => 'article-3',
								'content'  => [
									'uuid'  => 'article-3'
								],
							],
						]
					]
				]
			],
			'blueprints' => [
				'pages/note' => [
					'fields' => [
						'albums' => [
							'type' => 'pagelist',
						],
					]
				]
			]
		]);

		$this->app->impersonate('kirby');
	}

	/**
	 * Returns the ids of the loaded articles and the pagination
	 */
	protected function loadArticles(array $query): array
	{
		$this->app = $this->app->clone([
			'request' => [
				'query' => [
					'parent' => '/pages/articles',
					...$query
				],
			]
		]);

		$this->app->impersonate('kirby');

		$controller = new PageTreeRequestController();
		$data       = $controller->load();

		return [
			array_column($data['items'], 'id'),
			$data['pagination']
		];
	}

	public function testConstructWithInvalidMove(): void
	{
		$this->app = $this->app->clone([
			'request' => [
				'query' => [
					'move' => '/site'
				],
			]
		]);

		$this->app->impersonate('kirby');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Only pages can be moved');

		new PageTreeRequestController();
	}

	public function testConstructWithInvalidParent(): void
	{
		$this->app = $this->app->clone([
			'request' => [
				'query' => [
					'parent' => '/users/test'
				],
			],
			'users' => [
				['id' => 'test']
			]
		]);

		$this->app->impersonate('kirby');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The parent must be the site or a page');

		new PageTreeRequestController();
	}

	public function testEntryWhenUuidsDisabled(): void
	{
		$this->app = $this->app->clone([
			'options' => [
				'content' => [
					'uuid' => false
				]
			]
		]);

		$controller = new PageTreeRequestController();
		$entry      = $controller->entry($this->app->page('articles'));

		$this->assertSame('articles', $entry['id']);
		$this->assertNull($entry['uuid']);
		$this->assertSame('articles', $entry['value']);
	}

	public function testEntryWithMoving(): void
	{
		$this->app = $this->app->clone([
			'request' => [
				'query' => [
					'move' => '/pages/articles+article-2+subarticle',
				],
			]
		]);

		$this->app->impersonate('kirby');

		$controller = new PageTreeRequestController();
		$entry      = $controller->entry($this->app->page('articles/article-1'));
		$this->assertFalse($entry['disabled']);

		$entry = $controller->entry($this->app->page('articles/article-3'));
		$this->assertTrue($entry['disabled']);
	}

	public function testEntryWithPage(): void
	{
		$controller = new PageTreeRequestController();
		$entry      = $controller->entry($this->app->page('articles'));

		$this->assertSame('/pages/articles', $entry['children']);
		$this->assertFalse($entry['disabled']);
		$this->assertTrue($entry['hasChildren']);
		$this->assertSame('page', $entry['icon']);
		$this->assertSame('articles', $entry['id']);
		$this->assertFalse($entry['open']);
		$this->assertSame('Blog articles', $entry['label']);
		$this->assertSame('/articles', $entry['url']);
		$this->assertSame('page://articles', $entry['uuid']);
		$this->assertSame('page://articles', $entry['value']);
	}

	public function testEntryWithPageImage(): void
	{
		$app = new App([
			'blueprints' => [
				'pages/gallery' => [
					'icon' => 'image'
				]
			],
			'components' => [
				'file::version' => fn () => $this->fail('The icon must not create thumbnails')
			],
			'site' => [
				'children' => [
					[
						'slug'     => 'gallery',
						'template' => 'gallery',
						'files'    => [
							['filename' => 'a.jpg']
						]
					]
				]
			]
		]);

		$app->impersonate('kirby');

		// copy a real image so the file is resizable and a srcset could be built
		$page = $app->page('gallery');
		F::copy(__DIR__ . '/../../fixtures/image/test.jpg', $page->root() . '/a.jpg');

		$controller = new PageTreeRequestController();
		$this->assertSame('image', $controller->entry($page)['icon']);
	}

	public function testEntryWithSite(): void
	{
		$controller = new PageTreeRequestController();
		$entry      = $controller->entry($this->app->site());

		$this->assertSame('/site', $entry['children']);
		$this->assertFalse($entry['disabled']);
		$this->assertTrue($entry['hasChildren']);
		$this->assertSame('home', $entry['icon']);
		$this->assertSame('/', $entry['id']);
		$this->assertFalse($entry['open']);
		$this->assertSame('Site', $entry['label']);
		$this->assertSame('/', $entry['url']);
		$this->assertSame('site://', $entry['uuid']);
		$this->assertSame('site://', $entry['value']);
	}

	public function testEntryWithUnlistableChildren(): void
	{
		$uuid = uuid();

		$app = new App([
			'blueprints' => [
				'pages/secret-' . $uuid => [
					'options' => ['list' => false]
				]
			],
			'roles' => [
				['name' => 'editor-' . $uuid]
			],
			'site' => [
				'children' => [
					[
						'slug'     => 'a',
						'children' => [
							['slug' => 'b', 'template' => 'secret-' . $uuid]
						],
						'drafts'   => [
							['slug' => 'c', 'template' => 'secret-' . $uuid]
						]
					],
					[
						'slug'   => 'd',
						'drafts' => [
							['slug' => 'e']
						]
					]
				]
			],
			'users' => [
				[
					'email' => 'editor@getkirby.com',
					'role'  => 'editor-' . $uuid
				]
			]
		]);

		$app->impersonate('editor@getkirby.com');

		$controller = new PageTreeRequestController();

		$this->assertFalse($controller->entry($app->page('a'))['hasChildren']);
		$this->assertTrue($controller->entry($app->page('d'))['hasChildren']);
	}

	public function testLoadForPage(): void
	{
		$this->app = $this->app->clone([
			'request' => [
				'query' => [
					'parent' => '/pages/articles'
				],
			]
		]);

		$this->app->impersonate('kirby');

		$controller = new PageTreeRequestController();
		$data       = $controller->load()['items'];

		$this->assertCount(3, $data);
		$this->assertSame('page://article-1', $data[0]['value']);
		$this->assertSame('page://article-2', $data[1]['value']);
		$this->assertSame('page://article-3', $data[2]['value']);
		$this->assertFalse($data[0]['disabled']);
		$this->assertFalse($data[1]['disabled']);
		$this->assertFalse($data[2]['disabled']);
	}

	public function testLoadForSite(): void
	{
		$this->app = $this->app->clone([
			'request' => [
				'query' => [
					'parent' => null
				],
			]
		]);

		$this->app->impersonate('kirby');

		$controller = new PageTreeRequestController();
		$data       = $controller->load();

		$this->assertCount(1, $data['items']);
		$this->assertSame('site://', $data['items'][0]['value']);
		$this->assertArrayNotHasKey('pagination', $data);
	}

	public function testLoadWithCurrent(): void
	{
		[$ids, $pagination] = $this->loadArticles([
			'current' => 'page://article-3',
			'limit'   => '1'
		]);

		$this->assertSame([
			'articles/article-1',
			'articles/article-2',
			'articles/article-3'
		], $ids);
		$this->assertSame(3, $pagination['page']);
		$this->assertSame(3, $pagination['pages']);
	}

	public function testLoadWithCurrentBeforePage(): void
	{
		[$ids, $pagination] = $this->loadArticles([
			'current' => 'articles/article-1',
			'limit'   => '1',
			'page'    => '2'
		]);

		$this->assertSame(['articles/article-2'], $ids);
		$this->assertSame(2, $pagination['page']);
	}

	public function testLoadWithCurrentDescendant(): void
	{
		[$ids, $pagination] = $this->loadArticles([
			'current' => 'articles/article-2/subarticle',
			'limit'   => '1'
		]);

		$this->assertSame([
			'articles/article-1',
			'articles/article-2'
		], $ids);
		$this->assertSame(2, $pagination['page']);
	}

	public function testLoadWithCurrentFromPage(): void
	{
		[$ids, $pagination] = $this->loadArticles([
			'current' => 'articles/article-3',
			'limit'   => '1',
			'page'    => '2'
		]);

		$this->assertSame([
			'articles/article-2',
			'articles/article-3'
		], $ids);
		$this->assertSame(3, $pagination['page']);
	}

	public function testLoadWithCurrentOutside(): void
	{
		[$ids, $pagination] = $this->loadArticles([
			'current' => 'articles',
			'limit'   => '1'
		]);

		$this->assertSame(['articles/article-1'], $ids);
		$this->assertSame(1, $pagination['page']);
	}

	public function testLoadWithInvalidLimitAndPage(): void
	{
		[$ids, $pagination] = $this->loadArticles([
			'limit' => '0',
			'page'  => '-1'
		]);

		$this->assertSame(['articles/article-1'], $ids);
		$this->assertSame(1, $pagination['limit']);
		$this->assertSame(1, $pagination['page']);
	}

	public function testLoadWithLimit(): void
	{
		[$ids, $pagination] = $this->loadArticles([
			'limit' => '2'
		]);

		$this->assertSame([
			'articles/article-1',
			'articles/article-2'
		], $ids);
		$this->assertSame(1, $pagination['page']);
		$this->assertSame(2, $pagination['pages']);
		$this->assertSame(3, $pagination['total']);
	}

	public function testLoadWithMove(): void
	{
		$this->app = $this->app->clone([
			'request' => [
				'query' => [
					'parent' => '/pages/articles',
					'move'   => '/pages/articles+article-2',
				],
			]
		]);

		$this->app->impersonate('kirby');

		$controller = new PageTreeRequestController();
		$data       = $controller->load()['items'];

		$this->assertCount(3, $data);
		$this->assertSame('page://article-1', $data[0]['value']);
		$this->assertSame('page://article-2', $data[1]['value']);
		$this->assertSame('page://article-3', $data[2]['value']);
		$this->assertFalse($data[0]['disabled']);
		$this->assertTrue($data[1]['disabled']);
		$this->assertTrue($data[2]['disabled']);
	}

	public function testLoadWithPage(): void
	{
		[$ids, $pagination] = $this->loadArticles([
			'limit' => '2',
			'page'  => '2'
		]);

		$this->assertSame(['articles/article-3'], $ids);
		$this->assertSame(2, $pagination['page']);
		$this->assertSame(2, $pagination['pages']);
	}

	public function testLoadWithPageOutOfRange(): void
	{
		$this->expectException(ErrorPageException::class);

		$this->loadArticles([
			'limit' => '2',
			'page'  => '3'
		]);
	}
}
