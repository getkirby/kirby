<?php

namespace Kirby\Panel\Ui\Html;

use Kirby\Panel\Ui\Component;
use Kirby\Panel\Ui\Element;
use Kirby\Panel\Ui\Node;

/**
 * Mirrors `k-stat`; stats that open a dialog
 * or drawer are rendered by `k-stat` itself
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     7.0.0
 *
 * @unstable
 */
class Stat extends Markup
{
	public function __construct(
		public string|null $label = null,
		public string|null $value = null,
		public array|string|null $dialog = null,
		public array|string|null $drawer = null,
		public string|null $icon = null,
		public string|null $info = null,
		public string|null $link = null,
		public string|null $theme = null
	) {
	}

	public function node(): Node
	{
		if ($this->dialog !== null || $this->drawer !== null) {
			return new Component(...array_filter([
				'component' => 'k-stat',
				'dialog'    => $this->dialog,
				'drawer'    => $this->drawer,
				'icon'      => $this->icon,
				'info'      => $this->info,
				'label'     => $this->label,
				'link'      => $this->link,
				'theme'     => $this->theme,
				'value'     => $this->value
			], fn ($prop) => $prop !== null));
		}

		$children = [
			$this->label !== null && $this->label !== '' ? new Element('dt', ['class' => 'k-stat-label'], [
				$this->icon !== null && $this->icon !== '' ? new Icon(type: $this->icon) : null,
				$this->label
			]) : null,
			$this->value !== null && $this->value !== '' ? new Element('dd', ['class' => 'k-stat-value'], [$this->value]) : null,
			$this->info !== null && $this->info !== '' ? new Element('dd', ['class' => 'k-stat-info'], [$this->info]) : null
		];

		if ($this->link !== null && $this->link !== '') {
			return new Link(
				to: $this->link,
				attrs: ['class' => 'k-stat', 'data-theme' => $this->theme],
				children: $children
			);
		}

		return new Element('div', ['class' => 'k-stat', 'data-theme' => $this->theme], $children);
	}
}
