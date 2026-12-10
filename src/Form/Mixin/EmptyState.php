<?php

namespace Kirby\Form\Mixin;

use Kirby\Reflection\Attributes\Prop;

/**
 * Provides the `empty` prop to customize the empty state message
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */
trait EmptyState
{
	/**
	 * Sets the text for the empty state box
	 */
	#[Prop]
	protected array|string|null $empty = null;

	public function empty(): string|null
	{
		// the Panel already escapes the plain text
		return $this->stringTemplateI18n(string: $this->empty, safe: false);
	}
}
