<?php

namespace Kirby\Panel\Ui\Html;

use Kirby\Panel\Ui\Element;

/**
 * Mirrors `k-items`
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     7.0.0
 *
 * @unstable
 */
class Items extends Markup
{
	/**
	 * @param array<Item> $items
	 */
	public function __construct(
		public array $items,
		public string|null $class = null,
		public string $layout = 'list',
		public string $size = 'medium'
	) {
	}

	public function node(): Element
	{
		return new Element('div', [
			'class'       => ['k-items', 'k-' . $this->layout . '-items', $this->class],
			'data-layout' => $this->layout,
			'data-size'   => $this->size
		], $this->items);
	}
}
