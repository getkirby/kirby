<?php

namespace Kirby\Cms\App;

use Kirby\Cms\App;
use Kirby\Cms\File;
use Kirby\Cms\Page;
use Kirby\Cms\Responder;
use Kirby\Cms\TestCase;
use Kirby\Exception\LogicException;
use Kirby\Exception\NotFoundException;
use Kirby\Filesystem\F;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Resolver::class)]
class ResolverTest extends TestCase
{
	public const string FIXTURES = __DIR__ . '/fixtures';

	/**
	 * Asserts that resolving the given path throws a NotFoundException
	 */
	protected function assertResolveNotFound(App $app, string|null $path): void
	{
		try {
			(new Resolver($app))->resolve($path);
			$this->fail('Expected a NotFoundException for path: ' . ($path ?? 'null'));
		} catch (NotFoundException) {
			$this->assertTrue(true);
		}
	}

	protected function resolve(App $app, string|null $path = null): mixed
	{
		return (new Resolver($app))->resolve($path);
	}

	public function testIsResolvableFile(): void
	{
		$props = [
			'site' => [
				'files' => [
					[
						'content'  => ['public' => 'true'],
						'filename' => 'public.jpg'
					],
					[
						'content'  => ['public' => 'false'],
						'filename' => 'private.jpg'
					]
				]
			]
		];

		// disabled by default
		$app = $this->app->clone($props);
		$this->assertFalse((new Resolver($app))->isResolvableFile($app->site()->file('public.jpg')));

		// enabled for all files
		$app = $this->app->clone([
			...$props,
			'options' => ['content' => ['fileRedirects' => true]]
		]);
		$this->assertTrue((new Resolver($app))->isResolvableFile($app->site()->file('public.jpg')));

		// enabled per file through a closure
		$app = $this->app->clone([
			...$props,
			'options' => [
				'content' => [
					'fileRedirects' => fn (File $file): bool => $file->public()->toBool()
				]
			]
		]);
		$resolver = new Resolver($app);
		$this->assertTrue($resolver->isResolvableFile($app->site()->file('public.jpg')));
		$this->assertFalse($resolver->isResolvableFile($app->site()->file('private.jpg')));
	}

	public function testResolveDraft(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug'   => 'test',
						'drafts' => [
							['slug' => 'a-draft']
						]
					]
				]
			]
		]);

		$this->assertResolveNotFound($app, 'test/a-draft');
	}

	public function testResolveDraftFileWithoutAccess(): void
	{
		$app = $this->app->clone([
			'site' => [
				'drafts' => [
					[
						'slug'  => 'a-draft',
						'files' => [
							['filename' => 'test.jpg']
						],
					]
				]
			],
			'options' => [
				'content' => [
					'fileRedirects' => true
				]
			]
		]);

		// a file on a draft page must not be exposed to
		// anonymous visitors through clean file URLs
		$this->assertResolveNotFound($app, 'a-draft/test.jpg');
	}

	public function testResolveDraftFileWithToken(): void
	{
		$app = $this->app->clone([
			'site' => [
				'drafts' => [
					[
						'slug'  => 'a-draft',
						'files' => [
							['filename' => 'test.jpg']
						],
					]
				]
			],
			'options' => [
				'content' => [
					'fileRedirects' => true
				]
			]
		]);

		$token = $app->page('a-draft')->version()->previewToken();
		$app   = $app->clone([
			'request' => [
				'query' => ['_token' => $token]
			]
		]);

		$result = $this->resolve($app, 'a-draft/test.jpg');
		$this->assertInstanceOf(File::class, $result);
		$this->assertSame('a-draft/test.jpg', $result->id());
	}

	public function testResolveDraftFileWithUser(): void
	{
		$app = $this->app->clone([
			'site' => [
				'drafts' => [
					[
						'slug'  => 'a-draft',
						'files' => [
							['filename' => 'test.jpg']
						],
					]
				]
			],
			'users' => [
				['email' => 'admin@getkirby.com', 'role' => 'admin']
			],
			'options' => [
				'content' => [
					'fileRedirects' => true
				]
			]
		]);

		$app->impersonate('admin@getkirby.com');

		$result = $this->resolve($app, 'a-draft/test.jpg');
		$this->assertInstanceOf(File::class, $result);
		$this->assertSame('a-draft/test.jpg', $result->id());
	}

	public function testResolveDraftFileWithUserDeniedByPermission(): void
	{
		$app = $this->app->clone([
			'site' => [
				'drafts' => [
					[
						'slug'  => 'a-draft',
						'files' => [
							['filename' => 'test.jpg']
						],
					]
				]
			],
			'roles' => [
				[
					'name'        => 'editor',
					'permissions' => [
						'pages' => ['access' => false]
					]
				]
			],
			'users' => [
				['email' => 'editor@getkirby.com', 'role' => 'editor']
			],
			'options' => [
				'content' => [
					'fileRedirects' => true
				]
			]
		]);

		$app->impersonate('editor@getkirby.com');

		$this->assertResolveNotFound($app, 'a-draft/test.jpg');
	}

	public function testResolveDraftWithToken(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug'   => 'test',
						'drafts' => [
							['slug' => 'a-draft']
						]
					]
				]
			]
		]);

		$token = $app->page('test/a-draft')->version()->previewToken();
		$app   = $app->clone([
			'request' => [
				'query' => ['_token' => $token]
			]
		]);

		$result = $this->resolve($app, 'test/a-draft');

		$this->assertInstanceOf(Page::class, $result);
		$this->assertSame('test/a-draft', $result->id());
	}

	public function testResolveDraftWithTokenBypassesPermission(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug'   => 'test',
						'drafts' => [
							['slug' => 'a-draft']
						]
					]
				]
			],
			'roles' => [
				[
					'name'        => 'editor',
					'permissions' => [
						'pages' => ['access' => false]
					]
				]
			],
			'users' => [
				['email' => 'editor@getkirby.com', 'role' => 'editor']
			]
		]);

		$token = $app->page('test/a-draft')->version()->previewToken();
		$app   = $app->clone([
			'request' => [
				'query' => ['_token' => $token]
			]
		]);

		$app->impersonate('editor@getkirby.com');

		$result = $this->resolve($app, 'test/a-draft');

		$this->assertInstanceOf(Page::class, $result);
		$this->assertSame('test/a-draft', $result->id());
	}

	public function testResolveDraftWithUser(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug'   => 'test',
						'drafts' => [
							['slug' => 'a-draft']
						]
					]
				]
			],
			'users' => [
				['email' => 'admin@getkirby.com', 'role' => 'admin']
			]
		]);

		$app->impersonate('admin@getkirby.com');

		$result = $this->resolve($app, 'test/a-draft');

		$this->assertInstanceOf(Page::class, $result);
		$this->assertSame('test/a-draft', $result->id());
	}

	public function testResolveDraftWithUserDeniedByPermission(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug'   => 'test',
						'drafts' => [
							['slug' => 'a-draft']
						]
					]
				]
			],
			'roles' => [
				[
					'name'        => 'editor',
					'permissions' => [
						'pages' => ['access' => false]
					]
				]
			],
			'users' => [
				['email' => 'editor@getkirby.com', 'role' => 'editor']
			]
		]);

		$app->impersonate('editor@getkirby.com');

		$this->assertResolveNotFound($app, 'test/a-draft');
	}

	public function testResolveFileClosure(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug'  => 'test',
						'files' => [
							[
								'content'  => ['public' => 'true'],
								'filename' => 'test-public.jpg'
							],
							[
								'content'  => ['public' => 'false'],
								'filename' => 'test-private.jpg'
							]
						],
					]
				]
			],
			'options' => [
				'content' => [
					'fileRedirects' => fn (File $file): bool => $file->public()->toBool()
				]
			]
		]);

		// missing file
		$this->assertResolveNotFound($app, 'test/test.png');

		// existing file (allowed)
		$result = $this->resolve($app, 'test/test-public.jpg');
		$this->assertInstanceOf(File::class, $result);
		$this->assertSame('test/test-public.jpg', $result->id());

		// existing file (not allowed)
		$this->assertResolveNotFound($app, 'test/test-private.jpg');
	}

	public function testResolveFileDefault(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug'  => 'test',
						'files' => [
							['filename' => 'test.jpg']
						],
					]
				]
			]
		]);

		// missing file
		$this->assertResolveNotFound($app, 'test/test.png');

		// existing file, but file redirects are disabled by default
		$this->assertResolveNotFound($app, 'test/test.jpg');
	}

	public function testResolveFileDisabled(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug'  => 'test',
						'files' => [
							['filename' => 'test.jpg']
						],
					]
				]
			],
		]);

		// missing file
		$this->assertResolveNotFound($app, 'test/test.png');

		// existing file, but file redirects are disabled
		$this->assertResolveNotFound($app, 'test/test.jpg');
	}

	public function testResolveFileEnabled(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug'  => 'test',
						'files' => [
							['filename' => 'test.jpg']
						],
					]
				]
			],
			'options' => [
				'content' => [
					'fileRedirects' => true
				]
			]
		]);

		// missing file
		$this->assertResolveNotFound($app, 'test/test.png');

		// existing file
		$result = $this->resolve($app, 'test/test.jpg');
		$this->assertInstanceOf(File::class, $result);
		$this->assertSame('test/test.jpg', $result->id());
	}

	public function testResolveHomePage(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					['slug' => 'home']
				]
			]
		]);

		$result = $this->resolve($app, null);

		$this->assertInstanceOf(Page::class, $result);
		$this->assertTrue($result->isHomePage());
	}

	public function testResolveHomePageMissing(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => []
			]
		]);

		$this->expectException(LogicException::class);
		$this->expectExceptionMessage('The home page does not exist');

		$this->resolve($app, null);
	}

	public function testResolveMainPage(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					['slug' => 'test']
				]
			]
		]);

		$result = $this->resolve($app, 'test');

		$this->assertInstanceOf(Page::class, $result);
		$this->assertSame('test', $result->id());
	}

	public function testResolvePageContentNegotiation(): void
	{
		F::write(static::tmp() . '/test.php', 'html');
		F::write(static::tmp() . '/test.md.php', '# Markdown');

		$app = $this->app->clone([
			'roots' => [
				'templates' => static::tmp()
			],
			'site' => [
				'children' => [
					[
						'slug'     => 'test',
						'template' => 'test'
					]
				]
			]
		]);

		// the visitor prefers markdown and a representation exists
		$app->visitor()->acceptedMimeType('text/markdown');
		$result = $this->resolve($app, 'test');
		$this->assertInstanceOf(Responder::class, $result);
		$this->assertSame('text/markdown', $result->type());
		$this->assertSame('# Markdown', $result->body());
		$this->assertSame('Accept', $app->response()->header('Vary'));

		// the visitor prefers HTML: render the page as usual,
		// but the response still varies by the Accept header
		$app = $app->clone();
		$app->visitor()->acceptedMimeType('text/html');
		$result = $this->resolve($app, 'test');
		$this->assertInstanceOf(Page::class, $result);
		$this->assertSame('Accept', $app->response()->header('Vary'));

		// a wildcard Accept header resolves to HTML
		$app->visitor()->acceptedMimeType('*/*');
		$this->assertInstanceOf(Page::class, $this->resolve($app, 'test'));

		// a preferred type without a representation falls back
		// to the next accepted type (HTML)
		$app->visitor()->acceptedMimeType('application/xml, text/html');
		$this->assertInstanceOf(Page::class, $this->resolve($app, 'test'));

		// a preferred type without a representation and without
		// HTML acceptance still renders the page as HTML
		$app->visitor()->acceptedMimeType('application/json');
		$this->assertInstanceOf(Page::class, $this->resolve($app, 'test'));
	}

	public function testResolvePageContentNegotiationFromCache(): void
	{
		F::write(static::tmp() . '/test.php', 'html');
		F::write(static::tmp() . '/test.json.php', '{}');

		$props = [
			'options' => [
				'cache.pages' => true
			],
			'roots' => [
				'templates' => static::tmp()
			],
			'site' => [
				'children' => [
					[
						'slug'     => 'test',
						'template' => 'test'
					]
				]
			]
		];

		// the explicit representation URL fills the pages cache first
		$app    = $this->app->clone($props);
		$result = $this->resolve($app, 'test.json');
		$this->assertSame('{}', $result->body());
		$this->assertNull($app->response()->header('Vary'));

		// the negotiated representation is served from the
		// cache, but must still vary by the Accept header
		$app = $this->app->clone($props);
		$app->visitor()->acceptedMimeType('application/json');
		$result = $this->resolve($app, 'test');
		$this->assertSame('{}', $result->body());
		$this->assertSame('Accept', $app->response()->header('Vary'));

		// the Accept value is not persisted in the cache for
		// the explicit representation URL
		$app    = $this->app->clone($props);
		$result = $this->resolve($app, 'test.json');
		$this->assertSame('{}', $result->body());
		$this->assertNull($app->response()->header('Vary'));

		// the HTML response at the clean URL varies by Accept
		// as well, both on the initial render and from the cache
		for ($i = 0; $i < 2; $i++) {
			$app = $this->app->clone($props);
			$app->visitor()->acceptedMimeType('text/html');
			$result = $this->resolve($app, 'test');
			$this->assertSame('html', $result->render());
			$this->assertSame('Accept', $app->response()->header('Vary'));
		}
	}

	public function testResolvePageContentNegotiationMergesVary(): void
	{
		F::write(static::tmp() . '/test.php', 'html');
		F::write(
			static::tmp() . '/test.json.php',
			'<?php $kirby->response()->header("Vary", "Accept-Language"); ?>{}'
		);

		$app = $this->app->clone([
			'options' => [
				'cors' => [
					'allowOrigin' => ['https://app.test']
				]
			],
			'roots' => [
				'templates' => static::tmp()
			],
			'server' => [
				'HTTP_ORIGIN' => 'https://app.test'
			],
			'site' => [
				'children' => [
					[
						'slug'     => 'test',
						'template' => 'test'
					]
				]
			]
		]);

		$app->response()->usesCookie('foo');
		$app->visitor()->acceptedMimeType('application/json');

		$this->resolve($app, 'test');

		// neither the negotiation nor the template drops
		// the Cookie and Origin values or each other's values
		$this->assertSame(
			'Cookie, Origin, Accept, Accept-Language',
			$app->response()->header('Vary')
		);
	}

	public function testResolvePageContentNegotiationWithPluginTemplate(): void
	{
		$app = $this->app->clone([
			'templates' => [
				'test'     => static::FIXTURES . '/templates/test.php',
				'test.rss' => static::FIXTURES . '/templates/test.php',
			],
			'site' => [
				'children' => [
					[
						'slug'     => 'test',
						'template' => 'test'
					]
				]
			]
		]);

		// representation templates registered by plugins
		// are detected as well
		$app->visitor()->acceptedMimeType('text/html');
		$this->assertInstanceOf(Page::class, $this->resolve($app, 'test'));
		$this->assertSame('Accept', $app->response()->header('Vary'));
	}

	public function testResolvePageFile(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug'  => 'test',
						'files' => [
							['filename' => 'test.jpg']
						],
					]
				],
				'files' => [
					['filename' => 'test-site.jpg']
				]
			],
			'options' => [
				'content' => [
					'fileRedirects' => true
				]
			]
		]);

		// missing file
		$this->assertResolveNotFound($app, 'test/test.png');

		// file that only exists on the site
		$this->assertResolveNotFound($app, 'another-page/test-site.jpg');

		// existing file
		$result = $this->resolve($app, 'test/test.jpg');
		$this->assertInstanceOf(File::class, $result);
		$this->assertSame('test/test.jpg', $result->id());
	}

	public function testResolvePageHtmlRepresentation(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug'     => 'test',
						'template' => 'test'
					]
				],
			]
		]);

		$response = $this->resolve($app, 'test.html');
		$this->assertSame(301, $response->code());
		$this->assertSame('/test', $response->header('Location'));

		// keeps query and params
		$app = $app->clone([
			'request' => ['url' => 'https://getkirby.com/test.html/tag:foo?bar=baz']
		]);

		$response = $this->resolve($app, 'test.html');
		$this->assertSame('/test/tag:foo?bar=baz', $response->header('Location'));
	}

	public function testResolvePageRepresentation(): void
	{
		F::write(static::tmp() . '/test.php', 'html');
		F::write(static::tmp() . '/test.xml.php', 'xml');
		F::write(
			static::tmp() . '/test.png.php',
			'<?php $kirby->response()->type("image/jpeg"); ?>png'
		);

		$app = $this->app->clone([
			'roots' => [
				'templates' => static::tmp()
			],
			'site' => [
				'children' => [
					[
						'slug'     => 'test',
						'template' => 'test'
					]
				],
			]
		]);

		// missing representation
		$this->assertResolveNotFound($app, 'test.json');

		// incomplete content representation
		$this->assertResolveNotFound($app, 'test.');

		// xml representation
		$result = $this->resolve($app->clone(), 'test.xml');
		$this->assertInstanceOf(Responder::class, $result);
		$this->assertSame('application/xml', $result->type());
		$this->assertSame('xml', $result->body());

		// representation with custom MIME type
		$result = $this->resolve($app->clone(), 'test.png');
		$this->assertInstanceOf(Responder::class, $result);
		$this->assertSame('image/jpeg', $result->type());
		$this->assertSame('png', $result->body());
	}

	public function testResolvePageWithoutRepresentations(): void
	{
		F::write(static::tmp() . '/test.php', 'html');

		$app = $this->app->clone([
			'roots' => [
				'templates' => static::tmp()
			],
			'site' => [
				'children' => [
					[
						'slug'     => 'test',
						'template' => 'test'
					]
				]
			]
		]);

		// the page has no content representations, so the response
		// never depends on the Accept header and must not vary by it
		$app->visitor()->acceptedMimeType('application/json');
		$result = $this->resolve($app, 'test');
		$this->assertInstanceOf(Page::class, $result);
		$this->assertNull($app->response()->header('Vary'));
	}

	public function testResolveRepresentationErrorType(): void
	{
		$app = $this->app->clone([
			'templates' => [
				'blog' => static::FIXTURES . '/templates/test.php',
			],
			'site' => [
				'children' => [
					[
						'slug'     => 'blog',
						'template' => 'blog'
					]
				]
			]
		]);

		$this->assertResolveNotFound($app, 'blog.php');

		// there must be no forced php response type if the
		// representation cannot be found
		$this->assertNull($app->response()->type());
	}

	public function testResolveSiteFile(): void
	{
		$app = $this->app->clone([
			'site' => [
				'files' => [
					['filename' => 'test.jpg']
				],
			],
			'options' => [
				'content' => [
					'fileRedirects' => true
				]
			]
		]);

		// missing file
		$this->assertResolveNotFound($app, 'test.png');

		// existing file
		$result = $this->resolve($app, 'test.jpg');
		$this->assertInstanceOf(File::class, $result);
		$this->assertSame('test.jpg', $result->id());
	}

	public function testResolveSubPage(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug' => 'test',
						'children' => [
							['slug' => 'subpage']
						]
					]
				]
			]
		]);

		$result = $this->resolve($app, 'test/subpage');

		$this->assertInstanceOf(Page::class, $result);
		$this->assertSame('test/subpage', $result->id());
	}
}
