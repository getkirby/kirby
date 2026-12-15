<?php

namespace Kirby\Panel\Ui\Html;

use Kirby\Panel\Ui\Element;

/**
 * Mirrors `k-text-field-preview`
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     7.0.0
 *
 * @unstable
 */
class TextPreview extends Markup
{
	public function __construct(
		public string|null $value = null
	) {
	}

	public function node(): Element
	{
		return new Element('p', ['class' => 'k-text-field-preview'], [$this->value]);
	}
}
