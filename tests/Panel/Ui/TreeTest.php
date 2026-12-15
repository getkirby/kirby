<?php

namespace Kirby\Panel\Ui;

use Kirby\Cms\App;
use Kirby\Exception\PermissionException;
use Kirby\Panel\TestCase;
use Kirby\Toolkit\I18n;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Tree::class)]
class TreeTest extends TestCase
{
	public const string TMP = KIRBY_TMP_DIR . '/Panel.Ui.Tree';

	protected function setUpApp(bool $login = true): void
	{
		$this->app = $this->app->clone([
			'areas' => [
				'test' => fn () => [
					'dialogs' => [
						'test' => [
							'load' => fn () => new View(component: 'k-dialog')
						]
					],
					'views' => [
						'legacy' => [
							'pattern' => 'legacy',
							'action'  => fn () => new View(component: 'k-legacy-view')
						],
						'tree' => [
							'pattern' => 'tree',
							'action'  => fn () => new View(component: 'k-panel-inside')->default(
								App::instance()->request()->query()->get('tab', 'none'),
								I18n::locale()
							)
						]
					]
				]
			],
			'blueprints' => [
				'users/editor' => [
					'name'        => 'editor',
					'permissions' => ['access' => ['test' => false]]
				]
			],
			'users' => [
				['id' => 'test', 'email' => 'test@getkirby.com', 'role' => 'admin'],
				['id' => 'editor', 'email' => 'editor@getkirby.com', 'role' => 'editor']
			]
		]);

		if ($login === true) {
			$this->app->impersonate('test@getkirby.com');
		}
	}

	public function testBuild(): void
	{
		$this->setUpApp();
		$app = App::instance();

		$this->assertSame(
			['none', 'en'],
			Tree::build('tree')['slots']['default']
		);

		// the request is served by the same app as before
		$this->assertSame($app, App::instance());
	}

	public function testBuildWithLocale(): void
	{
		$this->setUpApp();
		$this->app->setCurrentTranslation('de');

		$this->assertSame('de', Tree::build('tree')['slots']['default'][1]);
		$this->assertSame('de', I18n::locale());
	}

	public function testBuildWithOtherRoute(): void
	{
		$this->setUpApp();
		$this->assertNull(Tree::build('dialogs/test'));
	}

	public function testBuildWithoutAccess(): void
	{
		$this->setUpApp();
		$this->app->impersonate('editor@getkirby.com');

		$this->expectException(PermissionException::class);
		Tree::build('tree');
	}

	public function testBuildWithoutTree(): void
	{
		$this->setUpApp();
		$this->assertNull(Tree::build('legacy'));
	}

	public function testBuildWithoutUser(): void
	{
		$this->setUpApp(login: false);
		$this->assertNull(Tree::build('tree'));
	}

	public function testBuildWithQuery(): void
	{
		$this->setUpApp();

		$this->assertSame(
			'b',
			Tree::build('/tree?tab=b')['slots']['default'][0]
		);
	}

	public function testCompare(): void
	{
		$tree = $this->tree();
		$this->assertSame([], Tree::compare($tree, $tree));
	}

	public function testCompareWithChangedAttrs(): void
	{
		$after = $this->tree();
		$after['slots']['default'][1]['children'][0]['attrs']['class'] = 'k-b';

		$this->assertSame(
			['root.default.1.default.0' => $after['slots']['default'][1]['children'][0]],
			Tree::compare($this->tree(), $after)
		);
	}

	public function testCompareWithChangedChildren(): void
	{
		$after = $this->tree();
		$after['slots']['default'][1]['children'][] = 'More';

		$this->assertSame(
			['root.default.1' => $after['slots']['default'][1]],
			Tree::compare($this->tree(), $after)
		);
	}

	public function testCompareWithChangedComponent(): void
	{
		$after = $this->tree();
		$after['slots']['default'][0]['component'] = 'k-other';

		$this->assertSame(
			['root.default.0' => $after['slots']['default'][0]],
			Tree::compare($this->tree(), $after)
		);
	}

	public function testCompareWithChangedProps(): void
	{
		$after = $this->tree();
		$after['props']['class'] = 'k-b';

		$this->assertSame(['root' => $after], Tree::compare($this->tree(), $after));
	}

	public function testCompareWithChangedTag(): void
	{
		$after = $this->tree();
		$after['slots']['default'][1]['children'][0]['tag'] = 'em';

		$this->assertSame(
			['root.default.1.default.0' => $after['slots']['default'][1]['children'][0]],
			Tree::compare($this->tree(), $after)
		);
	}

	public function testCompareWithChangedTexts(): void
	{
		$after = $this->tree();
		$after['slots']['default'][0]['slots']['default'][0] = 'B';
		$after['slots']['default'][1]['children'][0]['children'][0] = 'D';

		$this->assertSame([
			'root.default.0.default.0'           => 'B',
			'root.default.1.default.0.default.0' => 'D',
		], Tree::compare($this->tree(), $after));
	}

	protected function tree(): array
	{
		return [
			'component' => 'k-panel-inside',
			'props'     => ['class' => 'k-a'],
			'slots'     => [
				'default' => [
					[
						'component' => 'k-header',
						'props'     => [],
						'slots'     => ['default' => ['A']]
					],
					[
						'tag'      => 'div',
						'children' => [
							['tag' => 'p', 'attrs' => ['class' => 'k-a'], 'children' => ['C']]
						]
					]
				]
			]
		];
	}
}
