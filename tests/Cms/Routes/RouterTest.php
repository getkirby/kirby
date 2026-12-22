<?php

namespace Kirby\Cms;

use InvalidArgumentException;
use Kirby\Exception\LogicException;
use Kirby\Filesystem\F;
use Kirby\Http\Response;
use Kirby\Toolkit\I18n;
use PHPUnit\Framework\Attributes\DataProvider;

class RouterTest extends TestCase
{
	public function testBadMethodRoute(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('Invalid routing method: WURST');
		$this->expectExceptionCode(400);

		$this->app->call('/', 'WURST');
	}

	public function testCorsRequest(): void
	{
		$server = $_SERVER;

		$_SERVER['HTTP_ACCESS_CONTROL_REQUEST_METHOD'] = 'GET';

		$app = new App([
			'options' => [
				'cors' => true
			]
		]);

		$response = $app->call('/some/url', 'OPTIONS');

		$this->assertInstanceOf(Response::class, $response);
		$this->assertSame(204, $response->code());
		$this->assertSame([
			'Access-Control-Allow-Origin'  => '*',
			'Access-Control-Allow-Methods' => 'GET, HEAD, PUT, POST, DELETE, PATCH'
		], $response->headers());

		$_SERVER = $server;
	}

	public function testCorsRequestDisabled(): void
	{
		$server = $_SERVER;

		$_SERVER['HTTP_ACCESS_CONTROL_REQUEST_METHOD'] = 'GET';

		$app = new App();

		$response = $app->call('/some/url', 'OPTIONS');

		$this->assertNull($response);

		$_SERVER = $server;
	}

	public function testCorsRequestWithoutRequestMethod(): void
	{
		$app = new App();

		$response = $app->call('/some/url', 'OPTIONS');

		$this->assertNull($response);
	}

	public function testCustomMediaFolder(): void
	{
		$app = new App([
			'urls' => [
				'index' => 'https://getkirby.com',
				'media' => $media = 'https://getkirby.com/thumbs'
			]
		]);

		$this->assertSame($media, $app->url('media'));

		// call custom media route
		$route = $app->router()->find('thumbs/pages/a/b/1234-5678/test.jpg', 'GET');
		$this->assertStringContainsString('thumbs/pages/(.*)', $route->pattern());

		$route = $app->router()->find('thumbs/site/1234-5678/test.jpg', 'GET');
		$this->assertStringContainsString('thumbs/site/([a-z', $route->pattern());

		$route = $app->router()->find('thumbs/users/test@getkirby.com/1234-5678/test.jpg', 'GET');
		$this->assertStringContainsString('thumbs/users/([a-z', $route->pattern());

		// default media route should result in the fallback route
		$route = $app->router()->find('media/pages/a/b/1234-5678/test.jpg', 'GET');
		$this->assertSame('(.*)', $route->pattern());

		$route = $app->router()->find('media/site/1234-5678/test.jpg', 'GET');
		$this->assertSame('(.*)', $route->pattern());

		$route = $app->router()->find('media/users/test@getkirby.com/1234-5678/test.jpg', 'GET');
		$this->assertSame('(.*)', $route->pattern());
	}

	public static function customRouteProvider(): array
	{
		return [
			// home
			['/', ''],
			['/', '/'],
			['', ''],
			['', '/'],

			// main page
			['(:any)', 'test'],
			['(:any)', '/test'],
			['/(:any)', 'test'],
			['/(:any)', '/test'],

			// subpages
			['(:all)', 'foo/bar'],
			['(:all)', '/foo/bar'],
			['/(:all)', 'foo/bar'],
			['/(:all)', '/foo/bar'],
		];
	}

	#[DataProvider('customRouteProvider')]
	public function testCustomRoute($pattern, $path): void
	{
		$app = $this->app->clone([
			'routes' => [
				[
					'pattern' => $pattern,
					'action'  => fn () => 'test'
				]
			]
		]);

		$this->assertSame('test', $app->call($path));
	}

	public function testDisabledApi(): void
	{
		$app = $this->app->clone([
			'options' => [
				'api' => false
			]
		]);

		$this->assertNull($app->call('api'));
		$this->assertNull($app->call('api/something'));

		// the api route should still be there (after CORS preflight route)
		$patterns = array_column($app->routes(), 'pattern');
		$this->assertSame('api/(:all)', $patterns[1]);
	}

	public function testDisabledPanel(): void
	{
		$app = $this->app->clone([
			'options' => [
				'panel' => false
			]
		]);

		$this->assertNull($app->call('panel'));
		$this->assertNull($app->call('panel/something'));
	}

	public function testHomeCustomFolderRoute(): void
	{
		$app = $this->app->clone([
			'options' => [
				'home' => 'homie'
			],
			'site' => [
				'children' => [
					[
						'slug' => 'homie'
					]
				]
			]
		]);

		$response = $app->call('homie');
		$this->assertInstanceOf(Responder::class, $response);
		$this->assertSame(302, $response->code());
	}

	public function testHomeFolderRoute(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					['slug' => 'home']
				]
			]
		]);

		$response = $app->call('home');
		$this->assertInstanceOf(Responder::class, $response);
		$this->assertSame(302, $response->code());
	}

	public function testHomeFolderRouteWithQueryAndParams(): void
	{
		$app = $this->app->clone([
			'request' => ['url' => 'https://getkirby.com/home/tag:foo?bar=baz'],
			'site'    => ['children' => [['slug' => 'home']]],
			'urls'    => ['index' => 'https://getkirby.com']
		]);

		$response = $app->call('home');
		$this->assertSame(
			'https://getkirby.com/tag:foo?bar=baz',
			$response->header('Location')
		);

		// params must not turn into a host with a relative index URL
		$app = $app->clone([
			'request' => ['url' => 'https://getkirby.com/home/evil.com:443'],
			'urls'    => ['index' => '/']
		]);

		$response = $app->call('home');
		$this->assertSame('/evil.com:443/', $response->header('Location'));
	}

	public function testHomeRoute(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					['slug' => 'home']
				]
			]
		]);

		$page = $app->call('');
		$this->assertInstanceOf(Page::class, $page);
		$this->assertSame('home', $page->id());
	}

	public function testHomeRouteWithoutHomePage(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => []
			]
		]);

		$this->expectException(LogicException::class);
		$this->expectExceptionMessageIs('The home page does not exist');

		$app->call('/');
	}

	public function testMultiLangHomeFolderRoute(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					['slug' => 'home']
				]
			],
			'languages' => [
				[
					'code'    => 'en',
					'default' => true
				],
				[
					'code' => 'de'
				]
			]
		]);

		$response = $app->call('de/home');
		$this->assertInstanceOf(Responder::class, $response);
		$this->assertSame(302, $response->code());
		$this->assertSame('/de', $response->header('Location'));
	}

	public function testMultiLangHomeRoute(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug' => 'home'
					]
				]
			],
			'options' => [
				'languages' => true
			],
			'languages' => [
				[
					'code'    => 'en',
				],
				[
					'code' => 'fr',
					'default' => true
				]
			]
		]);

		// fr
		$page = $app->call('fr');

		$this->assertInstanceOf(Page::class, $page);
		$this->assertSame('home', $page->id());
		$this->assertSame('fr', $app->language()->code());
		$this->assertSame('fr', I18n::locale());

		// en
		$page = $app->call('en');

		$this->assertInstanceOf(Page::class, $page);
		$this->assertSame('home', $page->id());
		$this->assertSame('en', $app->language()->code());
		$this->assertSame('en', I18n::locale());

		// redirect
		$result = $app->call('/');

		$this->assertInstanceOf(Responder::class, $result);
	}

	public function testMultiLangHomeRouteWithoutHomePage(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => []
			],
			'options' => [
				'languages' => true
			],
			'languages' => [
				[
					'code'    => 'fr',
					'default' => true,
					'url'     => '/'
				],
				[
					'code' => 'en',
				]
			]
		]);

		$this->expectException(LogicException::class);
		$this->expectExceptionMessageIs('The home page does not exist');

		$app->call('/');
	}

	public function testMultiLangHomeRouteWithoutLanguageCode(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug' => 'home'
					]
				]
			],
			'options' => [
				'languages' => true
			],
			'languages' => [
				[
					'code'    => 'fr',
					'default' => true,
					'url'     => '/'
				],
				[
					'code' => 'en',
					'url'  => '/en'
				],
			]
		]);

		// fr
		$page = $app->call('/');

		$this->assertInstanceOf(Page::class, $page);
		$this->assertSame('home', $page->id());
		$this->assertSame('fr', $app->language()->code());
		$this->assertSame('fr', I18n::locale());

		// en
		$page = $app->call('en');

		$this->assertInstanceOf(Page::class, $page);
		$this->assertSame('home', $page->id());
		$this->assertSame('en', $app->language()->code());
		$this->assertSame('en', I18n::locale());
	}

	public static function acceptedLanguageProvider(): array
	{
		return [
			['fr,en;q=0.8', '/fr'],
			['en', '/en'],
			['de', '/fr']
		];
	}

	#[DataProvider('acceptedLanguageProvider')]
	public function testMultiLangHomeRouteWithoutLanguageCodeAndLanguageDetection($accept, $redirect): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug' => 'home'
					]
				]
			],
			'options' => [
				'languages' => true,
				'languages.detect' => true
			],
			'languages' => [
				[
					'code'    => 'fr',
					'default' => true,
				],
				[
					'code' => 'en',
				]
			]
		]);

		$acceptedLanguage = $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? null;

		// set the accepted visitor language
		$_SERVER['HTTP_ACCEPT_LANGUAGE'] = $accept;
		$app = $app->clone();

		$response = $app->call('/');

		$this->assertInstanceOf(Responder::class, $response);
		$this->assertSame(['Location' => $redirect], $response->headers());

		// reset the accepted visitor language
		$_SERVER['HTTP_ACCEPT_LANGUAGE'] = $acceptedLanguage;
	}

	public static function multiDomainProvider(): array
	{
		return [
			['https://getkirby.fr', 'fr'],
			['https://getkirby.com', 'en'],
		];
	}

	#[DataProvider('multiDomainProvider')]
	public function testMultiLangHomeWithDifferentDomains($domain, $language): void
	{
		$app = $this->app->clone([
			'urls' => [
				'index' => $domain
			],
			'site' => [
				'children' => [
					[
						'slug' => 'home'
					]
				]
			],
			'options' => [
				'languages' => true
			],
			'languages' => [
				[
					'code'    => 'fr',
					'default' => true,
					'url'     => 'https://getkirby.fr'
				],
				[
					'code' => 'en',
					'url'  => 'https://getkirby.com'
				]
			]
		]);

		// home
		$page = $app->call('');

		$this->assertInstanceOf(Page::class, $page);
		$this->assertSame('home', $page->id());
		$this->assertSame($language, $app->language()->code());
		$this->assertSame($language, I18n::locale());
	}

	#[DataProvider('multiDomainProvider')]
	public function testMultiLangHomeWithDifferentDomainsAndPath($domain, $language): void
	{
		$app = $this->app->clone([
			'urls' => [
				'index' => $domain
			],
			'site' => [
				'children' => [
					[
						'slug' => 'home'
					]
				]
			],
			'options' => [
				'languages' => true
			],
			'languages' => [
				[
					'code'    => 'fr',
					'default' => true,
					'url'     => 'https://getkirby.fr/subfolder'
				],
				[
					'code' => 'en',
					'url'  => 'https://getkirby.com/subfolder'
				]
			]
		]);

		// redirect
		$redirect = $app->call('');
		$this->assertInstanceOf(Responder::class, $redirect);

		// home
		$page = $app->call('subfolder');

		$this->assertInstanceOf(Page::class, $page);
		$this->assertSame('home', $page->id());
		$this->assertSame($language, $app->language()->code());
		$this->assertSame($language, I18n::locale());
	}

	public static function multiLangNotFoundLanguageProvider(): array
	{
		return [
			// `Languages::load()` sorts languages by code, so the
			// prefix-less default language can come after the requested one
			'default language listed last' => [
				[
					['code' => 'en'],
					['code' => 'fr', 'default' => true, 'url' => '/']
				],
				'en/does-not-exist',
				'en'
			],
			'default language listed first' => [
				[
					['code' => 'de', 'default' => true, 'url' => '/'],
					['code' => 'en']
				],
				'en/does-not-exist',
				'en'
			],
			'default language with URL prefix' => [
				[
					['code' => 'en'],
					['code' => 'fr', 'default' => true]
				],
				'en/does-not-exist',
				'en'
			],
			'path of the default language' => [
				[
					['code' => 'en'],
					['code' => 'fr', 'default' => true, 'url' => '/']
				],
				'does-not-exist',
				'fr'
			],
		];
	}

	#[DataProvider('multiLangNotFoundLanguageProvider')]
	public function testMultiLangNotFoundLanguage(
		array $languages,
		string $path,
		string $expected
	): void {
		$app = $this->app->clone([
			'options'   => ['languages' => true],
			'languages' => $languages
		]);

		$this->assertNull($app->call($path));
		$this->assertSame($expected, $app->language()->code());
	}

	public function testMultilangPageRepresentationRoute(): void
	{
		F::write($template = static::tmp() . '/test.php', 'html');
		F::write($template = static::tmp() . '/test.xml.php', 'xml');

		$app = new App([
			'roots' => [
				'index'     => '/dev/null',
				'templates' => static::tmp()
			],
			'site' => [
				'children' => [
					[
						'slug'     => 'test',
						'template' => 'test'
					]
				],
			],
			'languages' => [
				[
					'code'    => 'fr',
					'default' => true
				],
				[
					'code' => 'en',
				]
			]
		]);

		// DE

		// missing representation
		$result = $app->call('fr/test.json');
		$this->assertNull($result);

		// xml presentation
		$result = $app->call('fr/test.xml');

		$this->assertInstanceOf(Responder::class, $result);
		$this->assertSame('xml', $result->body());
		$this->assertSame('fr', $app->language()->code());
		$this->assertSame('fr', I18n::locale());

		// EN

		// missing representation
		$result = $app->call('en/test.json');
		$this->assertNull($result);

		// xml presentation
		$result = $app->call('en/test.xml');

		$this->assertInstanceOf(Responder::class, $result);
		$this->assertSame('xml', $result->body());
		$this->assertSame('en', $app->language()->code());
		$this->assertSame('en', I18n::locale());
	}

	public function testMultilangPageRepresentationRouteWithoutLanguageCode(): void
	{
		F::write($template = static::tmp() . '/test.php', 'html');
		F::write($template = static::tmp() . '/test.xml.php', 'xml');

		$app = new App([
			'roots' => [
				'index'     => '/dev/null',
				'templates' => static::tmp()
			],
			'site' => [
				'children' => [
					[
						'slug'     => 'test',
						'template' => 'test'
					]
				],
			],
			'languages' => [
				[
					'code'    => 'fr',
					'default' => true,
					'url'     => '/'
				],
				[
					'code' => 'en',
				]
			]
		]);

		// FR

		// missing representation
		$result = $app->call('test.json');
		$this->assertNull($result);

		// xml presentation
		$result = $app->call('test.xml');

		$this->assertInstanceOf(Responder::class, $result);
		$this->assertSame('xml', $result->body());
		$this->assertSame('fr', $app->language()->code());
		$this->assertSame('fr', I18n::locale());

		// EN

		// missing representation
		$result = $app->call('en/test.json');
		$this->assertNull($result);

		// xml presentation
		$result = $app->call('en/test.xml');

		$this->assertInstanceOf(Responder::class, $result);
		$this->assertSame('xml', $result->body());
		$this->assertSame('en', $app->language()->code());
		$this->assertSame('en', I18n::locale());
	}

	public function testMultiLangPageRoute(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug' => 'projects'
					]
				]
			],
			'options' => [
				'languages' => true
			],
			'languages' => [
				[
					'code'    => 'fr',
					'default' => true
				],
				[
					'code' => 'en',
				]
			]
		]);

		// en
		$page = $app->call('en/projects');

		$this->assertInstanceOf(Page::class, $page);
		$this->assertSame('projects', $page->id());
		$this->assertSame('en', $app->language()->code());
		$this->assertSame('en', I18n::locale());

		// fr
		$page = $app->call('fr/projects');

		$this->assertInstanceOf(Page::class, $page);
		$this->assertSame('projects', $page->id());
		$this->assertSame('fr', $app->language()->code());
		$this->assertSame('fr', I18n::locale());
	}

	public function testNestedPageRoute(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug'  => 'projects',
						'children' => [
							[
								'slug' => 'project-a'
							]
						]
					]
				]
			]
		]);

		$page = $app->call('projects/project-a');
		$this->assertInstanceOf(Page::class, $page);
		$this->assertSame('projects/project-a', $page->id());
	}

	public function testNotFoundRoute(): void
	{
		$page = $this->app->call('not-found');
		$this->assertNull($page);
	}

	public function testPageFileRouteDefault(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug'  => 'projects',
						'files' => [
							[
								'filename' => 'cover.jpg'
							]
						]
					]
				]
			]
		]);

		$file = $app->call('projects/cover.jpg');
		$this->assertNull($file);
	}

	public function testPageFileRouteEnabled(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug'  => 'projects',
						'files' => [
							[
								'filename' => 'cover.jpg'
							]
						]
					]
				]
			],
			'options' => [
				'content' => [
					'fileRedirects' => true
				]
			]
		]);

		$file = $app->call('projects/cover.jpg');
		$this->assertInstanceOf(File::class, $file);
		$this->assertSame('projects/cover.jpg', $file->id());
	}

	public function testPageMediaRoute(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug'  => 'projects',
						'files' => [
							[
								'filename' => 'cover.jpg'
							]
						]
					]
				]
			]
		]);

		$mediaHash = $app->file('projects/cover.jpg')->mediaHash();

		$response = $app->call('media/pages/projects/' . $mediaHash . '/cover.jpg');
		$this->assertInstanceOf(Response::class, $response);
	}

	public function testPageRepresentationRoute(): void
	{
		F::write($template = static::tmp() . '/test.php', 'html');
		F::write($template = static::tmp() . '/test.xml.php', 'xml');

		$app = new App([
			'roots' => [
				'index'     => '/dev/null',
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
		$result = $app->call('test.json');
		$this->assertNull($result);

		// xml presentation
		$result = $app->call('test.xml');

		$this->assertInstanceOf(Responder::class, $result);
		$this->assertSame('xml', $result->body());
	}

	public function testPageRoute(): void
	{
		$app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug' => 'projects'
					]
				]
			]
		]);

		$page = $app->call('projects');
		$this->assertInstanceOf(Page::class, $page);
		$this->assertSame('projects', $page->id());
	}

	public function testSiteFileRouteDefault(): void
	{
		$app = $this->app->clone([
			'site' => [
				'files' => [
					[
						'filename' => 'background.jpg'
					]
				]
			]
		]);

		$file = $app->call('background.jpg');
		$this->assertNull($file);
	}

	public function testSiteFileRouteEnabled(): void
	{
		$app = $this->app->clone([
			'site' => [
				'files' => [
					[
						'filename' => 'background.jpg'
					]
				]
			],
			'options' => [
				'content' => [
					'fileRedirects' => true
				]
			]
		]);

		$file = $app->call('background.jpg');
		$this->assertInstanceOf(File::class, $file);
		$this->assertSame('background.jpg', $file->id());
	}

	public function testSiteMediaRoute(): void
	{
		$app = $this->app->clone([
			'site' => [
				'files' => [
					[
						'filename' => 'background.jpg'
					]
				]
			]
		]);

		$mediaHash = $app->file('background.jpg')->mediaHash();

		$response = $app->call('media/site/' . $mediaHash . '/background.jpg');
		$this->assertInstanceOf(Response::class, $response);
	}

	public function testUserMediaRoute(): void
	{
		$app = $this->app->clone([
			'users' => [
				[
					'id'    => 'test',
					'email' => 'admin@getkirby.com',
					'files' => [
						[
							'filename' => 'test.jpg'
						]
					]
				]
			]
		]);

		$mediaHash = $app->user('test')->file('test.jpg')->mediaHash();

		$response = $app->call('media/users/test/' . $mediaHash . '/test.jpg');
		$this->assertInstanceOf(Response::class, $response);
	}

	public function testUUIDRouteWithQueryAndParams(): void
	{
		$app = $this->app->clone([
			'request' => ['url' => 'https://getkirby.com/@/page/notes/tag:foo?bar=baz'],
			'site'    => [
				'children' => [
					[
						'slug'    => 'notes',
						'content' => ['uuid' => 'notes'],
						'files'   => [
							[
								'filename' => 'test.jpg',
								'content'  => ['uuid' => 'test']
							]
						]
					]
				]
			],
			'urls' => ['index' => 'https://getkirby.com']
		]);

		$page = $app->page('notes');
		$page->uuid()->populate();

		$response = $app->call('@/page/notes');
		$this->assertSame(
			'https://getkirby.com/notes/tag:foo?bar=baz',
			$response->header('Location')
		);

		// files point to the media folder and don't inherit
		$file = $page->file('test.jpg');
		$file->uuid()->populate();

		$response = $app->call('@/file/test');
		$this->assertSame($file->url(), $response->header('Location'));
	}
}
