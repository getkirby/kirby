<?php

namespace Kirby\Panel;

use Kirby\Exception\InvalidArgumentException;
use Kirby\Filesystem\Dir;
use Kirby\Filesystem\F;
use Kirby\Toolkit\Str;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Assets::class)]
class AssetsTest extends TestCase
{
	public const string VITE_RUNNING_PATH = KIRBY_DIR . '/panel/.vite-running';

	protected string|false $viteRunning;

	protected function setUp(): void
	{
		parent::setUp();

		// initialize development mode to a known state
		$this->viteRunning = F::read(static::VITE_RUNNING_PATH);
		F::remove(static::VITE_RUNNING_PATH);

		Dir::make(static::tmp());
	}

	protected function tearDown(): void
	{
		parent::tearDown();

		// reset development mode
		if ($this->viteRunning !== false) {
			F::write(static::VITE_RUNNING_PATH, $this->viteRunning);
		} else {
			F::remove(static::VITE_RUNNING_PATH);
		}
	}

	public function setCustomUrl()
	{
		// dev mode with custom url
		return $this->app->clone([
			'request' => [
				'url' => 'http://sandbox.test'
			],
			'options' => [
				'panel' => [
					'dev' => 'http://localhost:3000'
				]
			]
		]);
	}

	public function setDevMode(): void
	{
		$this->app->clone([
			'request' => [
				'url' => 'http://sandbox.test'
			],
			'options' => [
				'panel' => [
					'dev' => true
				]
			]
		]);

		// add vite file with the URL of the dev server
		F::write(static::VITE_RUNNING_PATH, 'http://sandbox.test:3000');
	}

	public function setPluginDevMode(): void
	{
		F::write($this->app->root('plugins') . '/test/index.js', 'test');
		F::write($this->app->root('plugins') . '/test/index.dev.js', 'test');

		// app must be created again to load the new plugin
		$this->app->clone();
	}

	public function testCss(): void
	{
		// default asset setup
		$assets  = new Assets();
		$base    = '/media/panel/' . $this->app->versionHash();
		$css     = $assets->css();

		// css
		$this->assertSame(['index' => $base . '/css/style.min.css'], $css);
	}

	public function testCssInDevMode(): void
	{
		$this->setDevMode();

		$assets = new Assets();
		$css    = $assets->css();

		// css
		$this->assertSame([], $css);
	}

	public function testCssWithCustomFile(): void
	{
		touch(static::tmp() . '/panel.css');
		touch(static::tmp() . '/foo.css');

		// single
		$this->app->clone([
			'options' => [
				'panel' => [
					'css' => 'panel.css'
				]
			]
		]);

		$assets = new Assets();
		$assets = $assets->custom('panel.css');
		$this->assertStringContainsString('/panel.css', $assets['custom-0']);

		// multiple
		$this->app->clone([
			'options' => [
				'panel' => [
					'css' => ['panel.css', 'foo.css', $url = 'https://getkirby.com/bar.css']
				]
			]
		]);

		$assets = new Assets();
		$assets = $assets->custom('panel.css');
		$this->assertStringContainsString('/panel.css', $assets['custom-0']);
		$this->assertStringContainsString('/foo.css', $assets['custom-1']);
		$this->assertSame($url, $assets['custom-2']);
	}

	public function testCssWithCustomFileMissing(): void
	{
		$this->app->clone([
			'options' => [
				'panel' => [
					'css' => 'panel.css'
				]
			]
		]);

		$assets = new Assets();
		$this->assertEmpty($assets->custom('panel.css'));
	}

	public function testCssWithCustomUrl(): void
	{
		$this->setDevMode();
		$this->setCustomUrl();

		// default asset setup
		$assets = new Assets();
		$base   = 'http://localhost:3000';
		$css    = $assets->css();

		// css
		$this->assertSame([], $css);
	}

	public function testCssWithPlugins(): void
	{
		// a plugin with only a stylesheet
		F::write(static::tmp() . '/site/plugins/a/index.css', 'a');

		// app must be created again to load the new plugin
		$this->app->clone();

		$css = (new Assets())->css();

		$this->assertSame([
			'/media/panel/' . $this->app->versionHash() . '/css/style.min.css',
			'/media/plugins/plugins/a.' . hash('xxh3', 'a') . '.css'
		], array_values($css));
	}

	public function testExternalWithCustomCssJs(): void
	{
		// custom panel css and js
		$app = $this->app->clone([
			'options' => [
				'panel' => [
					'css' => '/assets/panel.css',
					'js'  => '/assets/panel.js',
				]
			]
		]);

		// create dummy assets
		F::write(static::tmp() . '/assets/panel.css', 'test');
		F::write(static::tmp() . '/assets/panel.js', 'test');

		$assets   = new Assets();
		$external = $assets->external();

		$this->assertTrue(Str::contains($external['css']['custom-0'], 'assets/panel.css'));
		$this->assertTrue(Str::contains($external['js']['custom-0']['src'], 'assets/panel.js'));
	}

	public function testFavicons(): void
	{
		// default asset setup
		$assets  = new Assets();
		$base    = '/media/panel/' . $this->app->versionHash();
		$favicons = $assets->favicons();

		// icons
		$this->assertSame($base . '/apple-touch-icon.png', $favicons[0]['href']);
		$this->assertSame($base . '/favicon.png', $favicons[1]['href']);
		$this->assertSame($base . '/favicon.svg', $favicons[2]['href']);
		$this->assertSame($base . '/apple-touch-icon-dark.png', $favicons[3]['href']);
		$this->assertSame($base . '/favicon-dark.png', $favicons[4]['href']);
	}

	public function testFaviconsInDevMode(): void
	{
		$this->setDevMode();

		$assets   = new Assets();
		$base     = 'http://sandbox.test:3000';
		$favicons = $assets->favicons();

		$this->assertSame($base . '/apple-touch-icon.png', $favicons[0]['href']);
		$this->assertSame($base . '/favicon.png', $favicons[1]['href']);
		$this->assertSame($base . '/favicon.svg', $favicons[2]['href']);
		$this->assertSame($base . '/apple-touch-icon-dark.png', $favicons[3]['href']);
		$this->assertSame($base . '/favicon-dark.png', $favicons[4]['href']);
	}

	public function testFaviconsWithCustomArraySetup(): void
	{
		// array
		$this->app->clone([
			'options' => [
				'panel' => [
					'favicon' => [
						[
							'rel'  => 'shortcut icon',
							'type' => 'image/svg+xml',
							'href' => 'assets/my-favicon.svg',
						],
						[
							'rel'  => 'alternate icon',
							'type' => 'image/png',
							'href' => 'assets/my-favicon.png',
						]
					]
				]
			]
		]);

		// default asset setup
		$assets  = new Assets();
		$favicons = $assets->favicons();

		// icons
		$this->assertSame('/assets/my-favicon.svg', $favicons[0]['href']);
		$this->assertSame('/assets/my-favicon.png', $favicons[1]['href']);
	}

	public function testFaviconsWithCustomInvalidSetup(): void
	{
		// array
		$this->app->clone([
			'options' => [
				'panel' => [
					'favicon' => 5
				]
			]
		]);

		$assets = new Assets();

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Invalid panel.favicon option');

		$assets->favicons();
	}

	public function testFaviconsWithCustomStringSetup(): void
	{
		// array
		$this->app->clone([
			'options' => [
				'panel' => [
					'favicon' => 'assets/favicon.ico'
				]
			]
		]);

		// default asset setup
		$assets  = new Assets();
		$favicons = $assets->favicons();

		// icons
		$this->assertSame('shortcut icon', $favicons[0]['rel']);
		$this->assertSame('image/x-icon', $favicons[0]['type']);
		$this->assertSame('/assets/favicon.ico', $favicons[0]['href']);
	}

	public function testFaviconsWithCustomUrl(): void
	{
		$this->setDevMode();
		$this->setCustomUrl();

		// default asset setup
		$assets   = new Assets();
		$base     = 'http://localhost:3000';
		$favicons = $assets->favicons();

		// favicons
		$this->assertSame($base . '/apple-touch-icon.png', $favicons[0]['href']);
		$this->assertSame($base . '/favicon.png', $favicons[1]['href']);
		$this->assertSame($base . '/favicon.svg', $favicons[2]['href']);
	}

	public function testIcons(): void
	{
		$assets = new Assets();

		$this->assertSame(
			'/panel/assets/' . $this->app->versionHash() . '/icons.svg',
			$assets->icons()
		);
	}

	public function testIconsInDevMode(): void
	{
		$this->setDevMode();

		$assets   = new Assets();
		$modified = F::modified($this->app->root('panel') . '/public/img/icons.svg');

		$this->assertSame(
			'/panel/assets/' . $modified . '/icons.svg',
			$assets->icons()
		);
	}

	public function testIconsRoot(): void
	{
		$assets = new Assets();

		$this->assertSame(
			$this->app->root('panel') . '/dist/img/icons.svg',
			$assets->iconsRoot()
		);
	}

	public function testIconsRootInDevMode(): void
	{
		$this->setDevMode();

		$assets = new Assets();

		$this->assertSame(
			$this->app->root('panel') . '/public/img/icons.svg',
			$assets->iconsRoot()
		);
	}

	public function testIconsWithCustomMediaUrl(): void
	{
		$this->app = $this->app->clone([
			'urls' => [
				'media' => 'https://cdn.getkirby.com/media'
			]
		]);

		// the sprite must stay on the Panel origin, even if
		// the media folder is served from a CDN
		$assets = new Assets();

		$this->assertSame(
			'/panel/assets/' . $this->app->versionHash() . '/icons.svg',
			$assets->icons()
		);
	}

	public function testIconsWithCustomPanelSlug(): void
	{
		$this->app = $this->app->clone([
			'options' => [
				'panel' => [
					'slug' => 'admin'
				]
			]
		]);

		$assets = new Assets();

		$this->assertSame(
			'/admin/assets/' . $this->app->versionHash() . '/icons.svg',
			$assets->icons()
		);
	}

	public function testImportMaps(): void
	{
		$assets = new Assets();
		$importMaps = $assets->importMaps();

		$this->assertSame('/media/panel/' . $this->app->versionHash() . '/js/vue.esm-browser.prod.js', $importMaps['vue']);
	}

	public function testIsDev(): void
	{
		$this->assertFalse((new Assets())->isDev());
		$this->setDevMode();
		$this->assertTrue((new Assets())->isDev());
	}

	public function testJs(): void
	{
		// default asset setup
		$assets  = new Assets();
		$base    = '/media/panel/' . $this->app->versionHash();
		$js     = $assets->js();

		// js
		$this->assertSame($base . '/js/rolldown-runtime.min.js', $js['runtime']['src']);
		$this->assertSame('module', $js['runtime']['type']);

		$this->assertSame($base . '/js/vendor.min.js', $js['vendor']['src']);
		$this->assertSame('module', $js['vendor']['type']);

		$this->assertSame($base . '/js/plugins.js', $js['plugin-registry']['src']);
		$this->assertSame($base . '/js/index.min.js', $js['index']['src']);
		$this->assertSame([], $js['index']['plugins']);
		$this->assertSame('module', $js['index']['type']);
	}

	public function testJsInDevMode(): void
	{
		$this->setDevMode();

		$assets = new Assets();
		$base   = 'http://sandbox.test:3000';
		$js     = $assets->js();

		$this->assertSame([
			'plugin-registry' => $base . '/js/plugins.js',
			'index'           => $base . '/src/index.ts',
			'vite'            => $base . '/@vite/client'
		], array_map(fn ($js) => $js['src'], $js));
	}

	public function testJsWithCustomFile(): void
	{
		touch(static::tmp() . '/panel.js');
		touch(static::tmp() . '/foo.js');

		// single
		$this->app->clone([
			'options' => [
				'panel' => [
					'js' => 'panel.js'
				]
			]
		]);

		$assets = new Assets();
		$assets = $assets->custom('panel.js');
		$this->assertStringContainsString('/panel.js', $assets['custom-0']);

		// multiple
		$this->app->clone([
			'options' => [
				'panel' => [
					'js' => ['panel.js', 'foo.js', $url = 'https://getkirby.com/bar.js']
				]
			]
		]);

		$assets = new Assets();
		$assets = $assets->custom('panel.js');
		$this->assertStringContainsString('/panel.js', $assets['custom-0']);
		$this->assertStringContainsString('/foo.js', $assets['custom-1']);
		$this->assertSame($url, $assets['custom-2']);
	}

	public function testJsWithCustomFileMissing(): void
	{
		$this->app->clone([
			'options' => [
				'panel' => [
					'js' => 'panel.js'
				]
			]
		]);

		$assets = new Assets();
		$this->assertEmpty($assets->custom('panel.js'));
	}

	public function testJsWithCustomUrl(): void
	{
		$this->setDevMode();
		$this->setCustomUrl();

		// default asset setup
		$assets = new Assets();
		$base   = 'http://localhost:3000';
		$js     = $assets->js();

		// js
		$this->assertSame([
			'plugin-registry' => $base . '/js/plugins.js',
			'index'           => $base . '/src/index.ts',
			'vite'            => $base . '/@vite/client'
		], array_map(fn ($js) => $js['src'], $js));
	}

	public function testJsWithPlugins(): void
	{
		F::write(static::tmp() . '/site/plugins/a/index.php', '<?php Kirby::plugin("test/a", []);');
		F::write(static::tmp() . '/site/plugins/a/index.js', 'a');

		// app must be created again to load the new plugin
		$this->app->clone();

		$js = (new Assets())->js();

		$this->assertSame([
			'/media/plugins/test/a.' . hash('xxh3', 'a') . '.js'
		], $js['index']['plugins']);
	}

	public function testLink(): void
	{
		$assets = new Assets();

		// create links
		$link = $assets->link();
		$this->assertTrue($link);

		// try again to create links, should be return false
		$link = $assets->link();
		$this->assertFalse($link);
	}

	public function testLinkWithLinkedMediaRoot(): void
	{
		$root   = $this->app->root('media') . '/panel';
		$target = static::tmp() . '/target';

		Dir::make($target . '/old-version');
		Dir::make(dirname($root));
		symlink($target, $root);

		$this->assertTrue((new Assets())->link());

		// the link stays in place, only previous versions are removed
		$this->assertTrue(is_link($root));
		$this->assertDirectoryDoesNotExist($target . '/old-version');
		$this->assertDirectoryExists($target . '/' . $this->app->versionHash());
	}

	public function testUrlInDevMode(): void
	{
		$this->setDevMode();
		F::write(static::VITE_RUNNING_PATH, 'https://localhost:3001');

		$assets = new Assets();
		$this->assertSame('https://localhost:3001', $assets->url());
	}

	public function testVue(): void
	{
		$assets = new Assets();
		$vue    = $assets->vue();

		$this->assertSame('/media/panel/' . $this->app->versionHash() . '/js/vue.esm-browser.prod.js', $vue);
	}

	public function testVueInDevMode(): void
	{
		$this->setDevMode();

		$assets = new Assets();
		$vue    = $assets->vue();

		$this->assertSame('http://sandbox.test:3000/node_modules/vue/dist/vue.esm-browser.js', $vue);
	}

	public function testVueInPluginDevMode(): void
	{
		$this->setPluginDevMode();

		$assets = new Assets();
		$vue    = $assets->vue();

		$this->assertSame('/media/panel/' . $this->app->versionHash() . '/js/vue.esm-browser.js', $vue);
	}
}
