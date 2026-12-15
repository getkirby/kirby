<?php

namespace Kirby\Panel\Ui\Html;

use Kirby\Panel\TestCase;
use Kirby\Panel\Ui\Component;
use Kirby\Panel\Ui\Element;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Section::class)]
class SectionTest extends TestCase
{
	public function testRender(): void
	{
		$section = new Section(
			headline: 'Security',
			buttons: [new Component(component: 'k-button', icon: 'refresh')],
			children: [new Element('div', ['class' => 'k-items'])]
		);

		$render = $section->render();

		$this->assertSame('section', $render['tag']);
		$this->assertSame(['class' => 'k-section', 'data-invalid' => false], $render['attrs']);

		[$header, $items] = $render['children'];
		$this->assertSame(['class' => 'k-section-header'], $header['attrs']);
		$this->assertSame('Security', $header['children'][0]['attrs']['title']);
		$this->assertSame([
			'tag'      => 'div',
			'attrs'    => ['class' => 'k-button-group k-section-buttons'],
			'children' => [['component' => 'k-button', 'props' => ['icon' => 'refresh']]]
		], $header['children'][1]);
		$this->assertSame(['tag' => 'div', 'attrs' => ['class' => 'k-items']], $items);

		// children keep their position in the tree
		$this->assertSame('root.default.1', $section->slots()['default'][0]->path());
	}

	public function testRenderWithoutHeader(): void
	{
		$render = new Section(children: ['Text'])->render();
		$this->assertSame(['Text'], $render['children']);
	}
}
