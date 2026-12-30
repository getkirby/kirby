<?php

namespace Kirby\Form\Field;

use Kirby\Form\Mixin;
use Kirby\Form\Validations;
use Kirby\Reflection\Attributes\Prop;
use Kirby\Sane\Sane;

/**
 * Base class for fields backed by the ProseMirror document model
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     6.0.0
 */
abstract class ProseMirrorField extends StringField
{
	use Mixin\After;
	use Mixin\Before;
	use Mixin\Icon;

	/**
	 * Sets the allowed HTML formats. Available formats: `bold`, `italic`, `underline`, `strike`, `code`, `link`, `email`. Activate/deactivate them all by passing `true`/`false`. Default marks are `bold`, `italic`, `underline`, `strike`, `link`, `email`
	 */
	#[Prop]
	protected array|bool|null $marks = null;

	/**
	 * Sets the allowed nodes. Available nodes: `paragraph`, `heading`, `bulletList`, `orderedList`, `quote`. Activate/deactivate them all by passing `true`/`false`. Default nodes are `paragraph`, `heading`, `bulletList`, `orderedList`.
	 */
	#[Prop]
	protected array|bool|null $nodes = null;

	/**
	 * Toolbar options, incl. `marks` (to narrow down which marks should have toolbar buttons), `nodes` (to narrow down which nodes should have toolbar dropdown entries) and `inline` to set the position of the toolbar (false = sticking on top of the field)
	 */
	#[Prop]
	protected array|bool|null $toolbar = null;

	/**
	 * @return $this
	 */
	public function fill(mixed $value): static
	{
		$value = trim($value ?? '');
		$value = Sane::sanitizeProseMirrorFields($value);
		return parent::fill($value);
	}

	public function marks(): array|bool|null
	{
		return $this->marks;
	}

	public function nodes(): array|bool|null
	{
		return $this->nodes;
	}

	public function toolbar(): array|bool|null
	{
		return $this->toolbar;
	}

	protected function validations(): array
	{
		return [
			'minlength' => fn ($value) => Validations::minlength($this, strip_tags($value)),
			'maxlength' => fn ($value) => Validations::maxlength($this, strip_tags($value)),
		];
	}
}
