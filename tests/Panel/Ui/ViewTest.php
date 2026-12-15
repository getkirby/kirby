<?php

namespace Kirby\Panel\Ui;

use Kirby\Panel\TestCase;
use Kirby\Panel\Ui\Button\ViewButtons;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(View::class)]
class ViewTest extends TestCase
{
	public function testButtons(): void
	{
		$view = new View(
			component: 'k-my-view',
			buttons: [
				['text' => 'My Button']
			]
		);

		$buttons = $view->buttons();
		$this->assertInstanceOf(ViewButtons::class, $buttons);
		$buttons = $buttons->render();
		$this->assertCount(1, $buttons);
		$this->assertSame('k-view-button', $buttons[0]['component']);
		$this->assertSame('My Button', $buttons[0]['props']['text']);
	}

	public function testButtonsAsObject(): void
	{
		$buttons = new ViewButtons([
			['text' => 'My Button']
		]);

		$view = new View(
			component: 'k-my-view',
			buttons: $buttons
		);

		$buttons = $view->buttons();
		$this->assertInstanceOf(ViewButtons::class, $buttons);
		$buttons = $buttons->render();
		$this->assertCount(1, $buttons);
		$this->assertSame('k-view-button', $buttons[0]['component']);
		$this->assertSame('My Button', $buttons[0]['props']['text']);
	}

	public function testDefault(): void
	{
		$view = new View(
			component: 'k-panel-inside',
			buttons: [['text' => 'My Button']],
			class: 'k-my-view',
			title: 'My View'
		);

		$view->default(new Element('h1', children: ['My View']));

		$render = $view->render();

		// buttons and title belong to the tree, not the wrapper
		$this->assertSame(['class' => 'k-my-view'], $render['props']);
		$this->assertSame([['tag' => 'h1', 'children' => ['My View']]], $render['slots']['default']);
		$this->assertSame('My View', $render['title']);
		$this->assertArrayNotHasKey('key', $render);
	}

	public function testProps(): void
	{
		$view = new View(
			component: 'k-my-view',
			title: 'My View'
		);

		$this->assertSame([
			'class'   => null,
			'style'   => null,
			'buttons' => [],
			'title'   => 'My View',
		], $view->props());
	}

	public function testRender(): void
	{
		$view = new View(
			component: 'k-my-view',
			breadcrumb: $breadcrumb = [
				['label' => 'My Breadcrumb', 'link' => '/my-breadcrumb']
			],
			search: 'users',
			title: 'My View'
		);

		$result = $view->render();
		$this->assertSame('k-my-view', $result['component']);
		$this->assertSame($breadcrumb, $result['breadcrumb']);
		$this->assertSame('users', $result['search']);
		$this->assertSame('My View', $result['title']);
	}

	public function testRenderOmitSearchAndTitle(): void
	{
		$view = new View(
			component: 'k-my-view',
		);

		$result = $view->render();
		$this->assertArrayNotHasKey('search', $result);
		$this->assertArrayNotHasKey('title', $result);
	}
}
