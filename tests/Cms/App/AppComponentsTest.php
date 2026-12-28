<?php

namespace Kirby\Cms;

use Kirby\Content\Field;
use Kirby\Content\MemoryStorage;
use Kirby\Content\PlainTextStorage;
use Kirby\Email\Email;
use Kirby\Exception\NotFoundException;
use Kirby\Filesystem\F;
use Kirby\Template\Template;
use Kirby\Toolkit\Obj;

class CustomEmailProvider extends Email
{
	public static string|null $apiKey = null;

	public function __construct(array $props = [], bool $debug = false)
	{
		parent::__construct($props, $debug);
	}

	public function send(bool $debug = false): bool
	{
		static::$apiKey = 'KIRBY';
		return true;
	}
}

class AppComponentsTest extends TestCase
{
	public function testCssPlugin(): void
	{
		$this->app->clone([
			'components' => [
				'css' => fn ($kirby, $url, $options) => '/test.css'
			]
		]);

		$expected = '<link href="/test.css" rel="stylesheet">';
		$this->assertSame($expected, css('something.css'));
	}

	public function testEmail(): void
	{
		$app = $this->app->clone([
			'components' => [
				'email' => function ($kirby, $props, $debug) {
					return new CustomEmailProvider($props, $debug);
				}
			]
		]);

		$email = $app->email([
			'from' => 'no-reply@supercompany.com',
			'to' => 'someone@gmail.com',
			'subject' => 'Thank you for your contact request',
			'body' => 'We will never reply'
		], ['debug' => true]);

		$this->assertInstanceOf(CustomEmailProvider::class, $email);
		$this->assertTrue(property_exists($email, 'apiKey'));
		$this->assertSame('no-reply@supercompany.com', $email->from());
		$this->assertSame(['someone@gmail.com' => null], $email->to());
		$this->assertSame('Thank you for your contact request', $email->subject());
		$this->assertSame('We will never reply', $email->body()->text());

		$this->assertNull($email::$apiKey);
		$email->send();
		$this->assertSame('KIRBY', $email::$apiKey);
	}

	public function testJsPlugin(): void
	{
		$this->app->clone([
			'components' => [
				'js' => fn ($kirby, $url, $options) => '/test.js'
			]
		]);

		$expected = '<script src="/test.js"></script>';
		$this->assertSame($expected, js('something.js'));
	}

	public function testKirbyTag(): void
	{
		$tag = $this->app->kirbytag('link', 'https://getkirby.com', ['text' => 'Kirby']);
		$expected = '<a href="https://getkirby.com">Kirby</a>';

		$this->assertSame($expected, $tag);
	}

	public function testKirbyTags(): void
	{
		$tag = $this->app->kirbytags('(link: https://getkirby.com text: Kirby)');
		$expected = '<a href="https://getkirby.com">Kirby</a>';

		$this->assertSame($expected, $tag);
	}

	public function testKirbytext(): void
	{
		$text     = 'Test';
		$expected = '<p>Test</p>';

		$this->assertSame($expected, $this->app->kirbytext($text));
	}

	public function testKirbytextInline(): void
	{
		$text     = 'Test';
		$expected = 'Test';

		$this->assertSame($expected, $this->app->kirbytext($text, [
			'markdown' => [
				'inline' => true
			]
		]));
	}

	public function testKirbytextWithLanguage(): void
	{
		$this->app = $this->app->clone([
			'languages' => [
				[
					'code'        => 'en',
					'default'     => true,
					'smartypants' => [
						'doublequote.open'  => '<',
						'doublequote.close' => '>'
					]
				],
				[
					'code'        => 'de',
					'smartypants' => [
						'doublequote.open'  => '[',
						'doublequote.close' => ']'
					]
				]
			],
			'options' => [
				'smartypants' => true
			]
		]);

		$language = $this->app->language('de');

		$this->assertSame('<p><Test></p>', $this->app->kirbytext('"Test"'));
		$this->assertSame('<p>[Test]</p>', $this->app->kirbytext('"Test"', [
			'smartypants' => ['language' => $language]
		]));
	}

	public function testKirbytextWithSafeMode(): void
	{
		$text     = '<h1>**Test**</h1>';
		$expected = '&lt;h1&gt;<strong>Test</strong>&lt;/h1&gt;';

		$this->assertSame($expected, $this->app->kirbytext($text, [
			'markdown' => [
				'safe'   => true,
				'inline' => true
			]
		]));
	}

	public function testMarkdown(): void
	{
		$text     = 'Test';
		$expected = '<p>Test</p>';

		$this->assertSame($expected, $this->app->markdown($text));
	}

	public function testMarkdownCachedInstance(): void
	{
		$text     = '1st line
2nd line';
		$expected = '<p>1st line<br />
2nd line</p>';

		$this->assertSame($expected, $this->app->component('markdown')($this->app, $text, []));

		$expected = '<p>1st line
2nd line</p>';
		$this->assertSame($expected, $this->app->component('markdown')($this->app, $text, ['breaks' => false]));
	}

	public function testMarkdownInline(): void
	{
		$text     = 'Test';
		$expected = 'Test';

		$this->assertSame($expected, $this->app->markdown($text, ['inline' => true]));
	}

	public function testMarkdownPlugin(): void
	{
		$this->app = $this->app->clone([
			'components' => [
				'markdown' => function (App $kirby, string|null $text = null, array $options = []) {
					$result = Html::encode($text);

					if (($options['inline'] ?? false) === false) {
						$result = '<p>' . $result . '</p>';
					}

					return '<pre><code>' . $result . '</pre></code>';
				}
			]
		]);

		$text     = 'Test _case_';

		$expected = '<pre><code><p>Test _case_</p></pre></code>';
		$this->assertSame($expected, $this->app->markdown($text));

		$expected = '<pre><code>Test _case_</pre></code>';
		$this->assertSame($expected, $this->app->markdown($text, ['inline' => true]));
	}

	public function testMarkdownWithSafeMode(): void
	{
		$text     = '<div>Test</div>';
		$expected = '<p>&lt;div&gt;Test&lt;/div&gt;</p>';

		$this->assertSame($expected, $this->app->markdown($text, ['safe' => true]));
	}

	public function testSmartypants(): void
	{
		$text     = '"Test"';
		$expected = '“Test”';

		$this->assertSame($expected, $this->app->smartypants($text));
	}

	public function testSmartypantsCachedInstance(): void
	{
		$text     = '"Test"';
		$expected = '“Test”';

		$this->assertSame($expected, $this->app->component('smartypants')($this->app, $text, []));

		$expected = 'TestTest”';
		$this->assertSame($expected, $this->app->component('smartypants')($this->app, $text, ['doublequote.open' => 'Test']));
	}

	public function testSmartypantsDefaultOptionsOnMultiLang(): void
	{
		$this->app = $this->app->clone([
			'options' => [
				'languages'     => true,
				'smartypants'   => true
			],
			'languages' => [
				[
					'code'          => 'en',
					'name'          => 'English',
					'default'       => true,
					'locale'        => 'en_US',
					'url'           => '/'
				],
				[
					'code'          => 'de',
					'name'          => 'Deutsch',
					'locale'        => 'de_DE',
					'url'           => '/de'
				]
			]
		]);

		$text     = '"Test"';
		$expected = '“Test”';

		$this->assertSame($expected, $this->app->smartypants($text));
	}

	public function testSmartypantsDisabled(): void
	{
		$this->app = $this->app->clone([
			'options' => [
				'smartypants'   => false
			]
		]);

		$text     = '"Test"';
		$expected = '"Test"';

		$this->assertSame($expected, $this->app->smartypants($text));

		// null text is coerced to empty string
		$this->assertSame('', $this->app->smartypants(null));
	}

	public function testSmartypantsMultiLang(): void
	{
		$this->app = $this->app->clone([
			'options' => [
				'languages'     => true,
				'smartypants'   => true
			],
			'languages' => [
				[
					'code'          => 'en',
					'name'          => 'English',
					'default'       => true,
					'locale'        => 'en_US',
					'url'           => '/',
					'smartypants'   => [
						'doublequote.open'  => '<',
						'doublequote.close' => '>'
					]
				],
				[
					'code'          => 'de',
					'name'          => 'Deutsch',
					'locale'        => 'de_DE',
					'url'           => '/de',
					'smartypants'   => [
						'doublequote.open'  => '<<',
						'doublequote.close' => '>>'
					]
				]
			]
		]);

		$text     = '"Test"';
		$expected = '<Test>';

		$this->assertSame($expected, $this->app->smartypants($text));
	}

	public function testSmartypantsOptions(): void
	{
		$this->app = $this->app->clone([
			'options' => [
				'languages'   => true,
				'smartypants' => [
					'doublequote.open'  => '<',
					'doublequote.close' => '>'
				]
			]
		]);

		$text     = '"Test"';
		$expected = '<Test>';

		$this->assertSame($expected, $this->app->smartypants($text));
	}

	public function testSmartypantsWithLanguage(): void
	{
		$this->app = $this->app->clone([
			'languages' => [
				[
					'code'        => 'en',
					'default'     => true,
					'smartypants' => [
						'doublequote.open'  => '<',
						'doublequote.close' => '>'
					]
				],
				[
					'code'        => 'de',
					'smartypants' => [
						'doublequote.open'  => '[',
						'doublequote.close' => ']'
					]
				]
			],
			'options' => [
				'smartypants' => true
			]
		]);

		$language = $this->app->language('de');

		$this->assertSame('<Test>', $this->app->smartypants('"Test"'));
		$this->assertSame('[Test]', $this->app->smartypants('"Test"', language: $language));
	}

	public function testSmartypantsWithLocale(): void
	{
		$language = fn (string $code) => [
			'code'        => $code,
			'default'     => $code === 'en',
			'smartypants' => ['doublequote.open' => $code . ':']
		];

		$this->app = $this->app->clone([
			'languages' => array_map($language, ['en', 'fr', 'sv']),
			'options'   => ['smartypants' => true]
		]);

		$this->app->setCurrentLanguage('fr');

		$this->assertSame('sv:Test”', $this->app->smartypants('"Test"', 'sv_SE'));

		// the default language is the fallback
		$this->assertSame('en:Test”', $this->app->smartypants('"Test"', 'de'));
	}

	public function testSmartypantsWithLocaleOnSingleLanguageSite(): void
	{
		$this->assertSame('“Test”', $this->app->smartypants('"Test"', 'fr'));
	}

	public function testSnippet(): void
	{
		$app = $this->app->clone([
			'roots' => [
				'snippets' => static::tmp()
			],
			'snippets' => [
				'plugin' => static::tmp() . '/plugin-snippet.php' // explicitly different filename
			]
		]);

		F::write(static::tmp() . '/variable.php', '<?= $message;');
		F::write(static::tmp() . '/item.php', '<?= $item->method();');
		F::write(static::tmp() . '/test.php', 'test');
		F::write(static::tmp() . '/fallback.php', 'fallback');
		F::write(static::tmp() . '/plugin-snippet.php', 'plugin');

		// simple string
		$this->assertSame('test', $app->snippet('test'));

		// field
		$this->assertSame('test', $app->snippet(new Field(null, 'test', 'test')));

		// fallback
		$this->assertSame('fallback', $app->snippet(['does-not-exist', 'fallback']));

		// fallback from field
		$this->assertSame('fallback', $app->snippet(['does-not-exist', new Field(null, 'test', 'fallback')]));

		// from plugin
		$this->assertSame('plugin', $app->snippet('plugin'));

		// from plugin with field
		$this->assertSame('plugin', $app->snippet(new Field(null, 'test', 'plugin')));

		// fallback from plugin
		$this->assertSame('plugin', $app->snippet(['does-not-exist', 'plugin']));

		// fallback from plugin with field
		$this->assertSame('plugin', $app->snippet(['does-not-exist', new Field(null, 'test', 'plugin')]));

		// inject data
		$this->assertSame('test', $app->snippet('variable', ['message' => 'test']));

		// with a passed object that becomes $item
		$result = $app->snippet('item', new Obj(['method' => 'Hello world']));
		$this->assertSame('Hello world', $result);

		// with direct output
		$this->expectOutputString('test');
		$app->snippet('variable', ['message' => 'test'], false);
	}

	public function testStorage(): void
	{
		$this->app = $this->app->clone([
			'site' => [
				'children' => [
					['slug' => 'test']
				]
			]
		]);

		$this->assertInstanceOf(PlainTextStorage::class, $this->app->storage($this->app->page('test')));
	}

	public function testStorageWithModifiedComponent(): void
	{
		$this->app = $this->app->clone([
			'components' => [
				'storage' => function (App $app, ModelWithContent $model) {
					return new MemoryStorage($model);
				}
			],
			'site' => [
				'children' => [
					['slug' => 'test']
				]
			]
		]);

		$this->assertInstanceOf(MemoryStorage::class, $this->app->storage($this->app->page('test')));
	}

	public function testTemplate(): void
	{
		$this->assertInstanceOf(Template::class, $this->app->template('default'));
	}

	public function testUrlInvalidUuid(): void
	{
		$this->app->clone([]);

		$this->expectException(NotFoundException::class);
		$this->expectExceptionMessage('The model could not be found for "page://invalid" uuid');

		url('page://invalid');
	}

	public function testUrlPlugin(): void
	{
		$this->app->clone([
			'components' => [
				'url' => fn ($kirby, $path, $options) => 'test'
			]
		]);

		$this->assertSame('test', url('anything'));
	}

	public function testUrlPluginWithNativeComponent(): void
	{
		$this->app->clone([
			'components' => [
				'url' => function ($kirby, $path, $options) {
					if ($path === 'test') {
						return 'test-path';
					}

					return $kirby->nativeComponent('url')($kirby, $path, $options);
				}
			]
		]);

		$this->assertSame('test-path', url('test'));
		$this->assertSame('/any/page', url('any/page'));
	}

	public function testUrlPreservesExtensionOnMultilangSite(): void
	{
		$this->app->clone([
			'urls' => [
				'index' => 'https://getkirby.com'
			],
			'languages' => [
				[
					'code'    => 'en',
					'name'    => 'English',
					'default' => true,
					'url'     => '/'
				],
				[
					'code'    => 'de',
					'name'    => 'Deutsch',
					'url'     => '/de'
				]
			],
			'site' => [
				'children' => [
					['slug' => 'articles']
				]
			]
		]);

		// extension is preserved for the default language
		$this->assertSame(
			'https://getkirby.com/articles.xml',
			url('articles.xml')
		);

		// extension is preserved for a secondary language
		$this->assertSame(
			'https://getkirby.com/de/articles.xml',
			url('articles.xml', 'de')
		);

		// works without extension as before
		$this->assertSame(
			'https://getkirby.com/articles',
			url('articles')
		);

		// fragment is still appended correctly alongside the extension
		$this->assertSame(
			'https://getkirby.com/articles.xml#section',
			url('articles.xml#section')
		);
	}

	public function testUrlWithAbsoluteUrlOnMultilangSite(): void
	{
		$app = $this->app->clone([
			'urls' => [
				'index' => 'https://getkirby.com'
			],
			'languages' => [
				[
					'code'    => 'en',
					'default' => true,
					'url'     => '/'
				],
				[
					'code'    => 'de',
					'url'     => '/de'
				]
			],
			'site' => [
				'children' => [
					[
						'slug'         => 'contact',
						'translations' => [
							[
								'code' => 'en',
								'slug' => 'contact'
							],
							[
								'code' => 'de',
								'slug' => 'mailto:mail@example'
							]
						]
					]
				]
			]
		]);

		$app->setCurrentLanguage('de');

		// absolute urls are never matched against page slugs
		$this->assertSame('mailto:mail@example.com', url('mailto:mail@example.com'));
		$this->assertSame('https://example.com/contact', url('https://example.com/contact'));
		$this->assertSame('tel:+49123456', url('tel:+49123456'));
	}

	public function testUrlWithBaseUrlIncluded(): void
	{
		$app = $this->app->clone([
			'options' => ['url' => '/subfolder'],
			'site'    => [
				'children' => [
					['slug' => 'a', 'content' => ['uuid' => 'my-page']]
				]
			]
		]);

		$this->assertSame('/subfolder', Url::to('/subfolder'));
		$this->assertSame('/subfolder/a', Url::to('/subfolder/a'));
		$this->assertSame('/subfolder?foo=bar', Url::to('/subfolder?foo=bar'));
		$this->assertSame('/subfolder/subfolder/a', Url::to('subfolder/a'));
		$this->assertSame('/subfolder/subfolder-a', Url::to('/subfolder-a'));
		$this->assertSame('/subfolder/a?foo=bar', $app->page('a')->url(['query' => ['foo' => 'bar']]));
		$this->assertSame('<a href="/subfolder/a">x</a>', $app->kirbytag('link', 'page://my-page', ['text' => 'x']));
	}

	public function testUrlWithBaseUrlIncludedOnMultilangSite(): void
	{
		$app = $this->app->clone([
			'options'   => ['url' => '/subfolder'],
			'languages' => [
				['code' => 'en', 'default' => true, 'url' => '/'],
				['code' => 'de']
			],
			'site' => [
				'children' => [
					['slug' => 'a'],
					['slug' => 'subfolder', 'children' => [['slug' => 'a']]]
				]
			]
		]);

		// must not be mistaken for the page `subfolder/a`
		$this->assertSame('/subfolder/a', Url::to($app->page('a')->url()));
		$this->assertSame('/subfolder/subfolder/a', Url::to('subfolder/a'));
		$this->assertSame('/subfolder/a?foo=bar', $app->page('a')->url(['query' => ['foo' => 'bar']]));
	}

	public function testUrlWithModelsAndRelativeUrl(): void
	{
		$app = $this->app->clone([
			'options' => ['url' => '/subfolder'],
			'site'    => [
				'children' => [
					[
						'slug'    => 'a',
						'content' => ['uuid' => 'my-page'],
						'files'   => [
							[
								'filename' => 'test.jpg',
								'content'  => ['uuid' => 'my-file']
							]
						]
					],
					[
						'slug'    => 'b',
						'url'     => '/custom',
						'content' => ['uuid' => 'my-custom-page']
					]
				]
			]
		]);

		$file = $app->file('a/test.jpg');

		$this->assertSame('/subfolder/a', Url::to('page://my-page'));
		$this->assertSame('/subfolder/a?foo=bar', Url::to('page://my-page', ['query' => ['foo' => 'bar']]));
		$this->assertStringStartsWith('/subfolder/media/', $file->url());
		$this->assertSame($file->url(), Url::to('file://my-file'));

		// custom model URL without the base URL
		$this->assertSame('/subfolder/custom', Url::to('page://my-custom-page'));
	}

	public function testUrlWithModelsAndRelativeUrlOnMultilangSite(): void
	{
		$this->app->clone([
			'options'   => ['url' => '/subfolder'],
			'languages' => [
				['code' => 'en', 'default' => true],
				['code' => 'de']
			],
			'site' => [
				'children' => [
					[
						'slug'    => 'a',
						'content' => ['uuid' => 'my-page']
					]
				]
			]
		]);

		$this->assertSame('/subfolder/en/a', Url::to('/a'));
		$this->assertSame('/subfolder/de/a', Url::to('/a', 'de'));
		$this->assertSame('/subfolder/en/a#foo', Url::to('/a#foo'));
		$this->assertSame('/subfolder/en/a.json', Url::to('/a.json'));
		$this->assertSame('/subfolder/en/a', Url::to('page://my-page'));

		// no page
		$this->assertSame('/subfolder/b', Url::to('/b'));
	}

	public function testUrlWithUuidAndProtocolRelativePathOnMultilangSite(): void
	{
		$app = $this->app->clone([
			'urls' => [
				'index' => 'https://getkirby.com'
			],
			'languages' => [
				[
					'code'    => 'en',
					'default' => true,
					'url'     => '/'
				],
				[
					'code'    => 'de',
					'url'     => '/de'
				]
			],
			'site' => [
				'children' => [
					[
						'slug'    => 'articles',
						'content' => [
							'uuid' => 'articles'
						]
					]
				]
			]
		]);

		$app->setCurrentLanguage('de');

		$this->assertSame('https://getkirby.com/de/articles', url('page://articles'));
		$this->assertSame('https://getkirby.com/de/articles', url('//articles'));
	}
}
