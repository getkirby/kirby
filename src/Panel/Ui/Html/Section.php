<?php

namespace Kirby\Panel\Ui\Html;

use Kirby\Panel\Ui\Element;
use Kirby\Panel\Ui\Node;

/**
 * Mirrors `k-section`
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     7.0.0
 *
 * @unstable
 */
class Section extends Markup
{
	/**
	 * @param array<Node> $buttons Size `xs` and variant `filled` like `k-section` passes them
	 * @param $children Content of the section
	 */
	public function __construct(
		public string|null $headline = null,
		public array $buttons = [],
		array $children = [],
		public string|null $link = null
	) {
		$this->slot('default', $children);
	}

	public function node(): Element
	{
		$header = null;

		if ($this->headline !== null || $this->buttons !== []) {
			$header = new Element('header', ['class' => 'k-section-header'], [
				new Label(
					text: $this->headline ?? '',
					link: $this->link,
					title: $this->headline
				),
				$this->buttons !== [] ? new Element(
					'div',
					['class' => 'k-button-group k-section-buttons'],
					$this->buttons
				) : null
			]);
		}

		return new Element('section', ['class' => 'k-section', 'data-invalid' => false], [
			$header,
			...($this->slots['default'] ?? [])
		]);
	}
}
