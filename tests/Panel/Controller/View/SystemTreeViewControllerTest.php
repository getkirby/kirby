<?php

namespace Kirby\Panel\Controller\View;

use Kirby\Cms\App;
use Kirby\Cms\System\UpdateStatus;
use Kirby\Panel\TestCase;
use Kirby\Panel\Ui\View;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(SystemTreeViewController::class)]
class SystemTreeViewControllerTest extends TestCase
{
	public const string FIXTURES = __DIR__ . '/fixtures/system';
	public const string TMP = KIRBY_TMP_DIR . '/Panel.Controller.View.SystemTreeViewController';

	protected static string $host;

	public static function setUpBeforeClass(): void
	{
		static::$host = UpdateStatus::$host;
		UpdateStatus::$host = 'file://' . static::FIXTURES;
	}

	public static function tearDownAfterClass(): void
	{
		UpdateStatus::$host = static::$host;
	}

	protected function setUp(): void
	{
		parent::setUp();

		$this->app = $this->app->clone([
			'options' => [
				'url'    => 'https://example.com',
				'remote' => ['protocols' => CURLPROTO_FILE]
			]
		]);
	}

	protected function installPlugins(): void
	{
		App::plugin(
			name: 'getkirby/public',
			extends: [],
			info: [
				'authors'  => [['name' => 'A'], ['name' => 'B']],
				'homepage' => 'https://getkirby.com',
				'version'  => '1.0.0',
			]
		);

		App::plugin(
			name: 'getkirby/evil',
			extends: [],
			info: [
				'authors' => [['name' => '<script>alert(1)</script>{{ constructor.constructor("alert(2)")() }}']],
				'version' => '1.0.0'
			]
		);
	}

	/**
	 * Returns all nodes of a rendered tree
	 */
	protected function nodes(array|string $node): array
	{
		if (is_string($node) === true) {
			return [$node];
		}

		$nodes = [$node];

		foreach ($node['slots'] ?? ['default' => $node['children'] ?? []] as $children) {
			foreach ($children as $child) {
				$nodes = [...$nodes, ...$this->nodes($child)];
			}
		}

		return $nodes;
	}

	public function testCopy(): void
	{
		$this->installPlugins();

		$copy = new SystemTreeViewController()->copy();

		$this->assertSame($this->app->system()->info(), $copy['info']);
		$this->assertContains('The content salt has not been changed from its default value', $copy['security']);
		$this->assertSame(['name' => 'getkirby/public', 'version' => '1.0.0'], $copy['plugins'][1]);
	}

	public function testLoad(): void
	{
		$view = new SystemTreeViewController()->load();

		$this->assertInstanceOf(View::class, $view);

		$render = $view->render();
		$this->assertSame('k-panel-inside', $render['component']);
		$this->assertSame(['class' => 'k-system-view'], $render['props']);

		// header, environment and security; no plugins
		$this->assertCount(3, $render['slots']['default']);
		$this->assertSame('header', $render['slots']['default'][0]['tag']);
	}

	public function testSectionEnvironment(): void
	{
		$nodes = $this->nodes(new SystemTreeViewController()->section('environment')->render());

		$components = array_column($nodes, 'component');
		$this->assertSame(['k-system-copy-button', 'k-stat'], $components);

		// the missing license opens the registration dialog
		$stat = array_values(array_filter($nodes, fn ($node) => ($node['component'] ?? null) === 'k-stat'))[0];
		$this->assertSame('registration', $stat['props']['dialog']);

		$this->assertContains(phpversion(), $nodes);
	}

	public function testSectionPlugins(): void
	{
		$this->installPlugins();

		$render = new SystemTreeViewController()->section('plugins')->render();
		$nodes  = $this->nodes($render);

		$this->assertContains([
			'tag'   => 'a',
			'attrs' => [
				'href'  => 'https://plugins.getkirby.com/getkirby/public',
				'class' => 'k-link'
			],
			'children' => [['tag' => 'span', 'children' => ['getkirby/public']]]
		], $nodes);

		// content stays text
		$this->assertContains('<script>alert(1)</script>{{ constructor.constructor("alert(2)")() }}', $nodes);
		$this->assertNotContains('script', array_column($nodes, 'tag'));
		$this->assertNotContains('html', array_merge(...array_map('array_keys', array_filter($nodes, 'is_array'))));
	}

	public function testSectionPluginsWithoutPlugins(): void
	{
		$this->assertNull(new SystemTreeViewController()->section('plugins'));
	}

	public function testSectionSecurity(): void
	{
		$render = new SystemTreeViewController()->section('security')->render();

		// exposed URLs need the checks of the Vue component
		$this->assertSame('k-system-security', $render['component']);
		$this->assertArrayHasKey('git', $render['props']['urls']);
	}

	public function testSectionSecurityLocal(): void
	{
		$controller = new class () extends SystemTreeViewController {
			public function urls(): array
			{
				return [];
			}
		};

		$nodes = $this->nodes($controller->section('security')->render());

		$this->assertSame('section', $nodes[0]['tag']);
		$this->assertContains('notice', array_column(array_column(array_filter($nodes, 'is_array'), 'attrs'), 'data-theme'));

		$retry = array_values(array_filter($nodes, fn ($node) => ($node['component'] ?? null) === 'k-link'))[0];
		$this->assertSame('/system', $retry['props']['to']);
	}

	public function testSectionSecurityWithoutIssuesOrUrls(): void
	{
		$controller = new class () extends SystemTreeViewController {
			public function security(): array
			{
				return [];
			}

			public function urls(): array
			{
				return [];
			}
		};

		$this->assertNull($controller->section('security'));
	}
}
