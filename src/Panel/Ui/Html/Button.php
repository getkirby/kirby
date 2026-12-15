<?php

namespace Kirby\Panel\Ui\Html;

use Kirby\Panel\Ui\Element;
use Kirby\Panel\Ui\Node;

/**
 * Mirrors `k-button` without an action: a link or a
 * static element. Buttons that act, e.g. open a dialog,
 * need the `k-button` component.
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     7.0.0
 *
 * @unstable
 */
class Button extends Markup
{
	/**
	 * @param $children Content in place of the text
	 */
	public function __construct(
		public string|null $class = null,
		public string|null $element = null,
		public string|null $icon = null,
		public string|null $link = null,
		public string|null $rel = null,
		public bool $responsive = false,
		public string|null $size = null,
		public string|null $target = null,
		public string|null $text = null,
		public string|null $theme = null,
		public string|null $title = null,
		public string|null $variant = null,
		array $children = []
	) {
		$this->slot('default', $children);
	}

	public function node(): Node
	{
		$children = $this->slots['default'] ?? [];
		$hasText  = $this->text !== null || $children !== [];

		$inner = [
			$this->icon !== null ? new Element('span', ['class' => 'k-button-icon'], [
				new Icon(type: $this->icon)
			]) : null,
			$hasText === true ? new Element('span', ['class' => 'k-button-text'], [
				...($children ?: [$this->text])
			]) : null
		];

		$attrs = [
			'aria-label'      => $this->text ?? $this->title,
			'data-responsive' => $this->responsive,
			'data-size'       => $this->size,
			'data-theme'      => $this->theme,
			'data-variant'    => $this->variant,
			'title'           => $this->title,
			'class'           => ['k-button', $this->class],
			'data-has-icon'   => $this->icon !== null,
			'data-has-text'   => $hasText
		];

		if ($this->element === null && $this->link !== null) {
			unset($attrs['title']);

			return new Link(
				to: $this->link,
				attrs: $attrs,
				children: $inner,
				rel: $this->rel,
				target: $this->target,
				title: $this->title
			);
		}

		$element = $this->element ?? 'button';

		if ($element === 'button') {
			$attrs['type'] = 'button';
		}

		return new Element($element, $attrs, $inner);
	}
}
