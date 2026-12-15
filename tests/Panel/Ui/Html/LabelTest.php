<?php

namespace Kirby\Panel\Ui\Html;

use Kirby\Panel\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Label::class)]
class LabelTest extends TestCase
{
	public function testRender(): void
	{
		$this->assertSame([
			'tag'   => 'h2',
			'attrs' => [
				'class'         => 'k-label k-section-label',
				'data-has-diff' => false,
				'title'         => 'Plugins'
			],
			'children' => [
				['tag' => 'span', 'attrs' => ['class' => 'k-label-text'], 'children' => ['Plugins']],
				[
					'tag'   => 'abbr',
					'attrs' => [
						'title'      => 'section.invalid',
						'data-theme' => 'negative',
						'class'      => 'k-label-invalid'
					],
					'children' => ['×']
				]
			]
		], new Label(text: 'Plugins', title: 'Plugins')->render());
	}

	public function testRenderWithLink(): void
	{
		$label = new Label(text: 'Plugins', link: 'https://getkirby.com/plugins');
		$link  = $label->render()['children'][0];

		$this->assertSame('a', $link['tag']);
		$this->assertSame('https://getkirby.com/plugins', $link['attrs']['href']);
		$this->assertSame('k-label-text', $link['children'][0]['attrs']['class']);
	}
}
