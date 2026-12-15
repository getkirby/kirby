<?php

namespace Kirby\Panel\Ui\Html;

use Kirby\Panel\Ui\Element;

/**
 * Mirrors `k-icon-frame`
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     7.0.0
 *
 * @unstable
 */
class IconFrame extends Markup
{
	public function __construct(
		public string $icon,
		public string|null $alt = null,
		public string|null $back = null,
		public string|null $class = null,
		public string|null $color = null,
		public bool $cover = false,
		public string|null $fit = null,
		public string|null $ratio = null,
		public string|null $theme = null
	) {
	}

	public function node(): Element
	{
		return new Element('figure', [
			'class'      => ['k-frame', 'k-icon-frame', $this->class],
			'data-ratio' => $this->ratio,
			'data-theme' => $this->theme,
			'style'      => [
				'--fit'   => $this->fit ?? ($this->cover === true ? 'cover' : 'contain'),
				'--ratio' => $this->ratio,
				'--back'  => static::color($this->back)
			]
		], [
			new Icon(type: $this->icon, alt: $this->alt, color: $this->color)
		]);
	}
}
