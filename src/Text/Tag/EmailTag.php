<?php

namespace Kirby\Text\Tag;

use Kirby\Cms\Html;
use Kirby\Reflection\Attributes\Prop;
use Kirby\Text\KirbyTag;

/**
 * Renders the `(email: …)` tag.
 *
 * @copyright Bastian Allgeier
 * @license   https://opensource.org/licenses/MIT
 * @since     7.0.0
 */
class EmailTag extends KirbyTag
{
	#[Prop]
	public string|array|null $class = null;

	#[Prop]
	public string|null $rel = null;

	#[Prop]
	public string|null $target = null;

	#[Prop]
	public string|null $text = null;

	#[Prop]
	public string|null $title = null;

	public function render(): string
	{
		return Html::email($this->value, $this->text, [
			'class'  => $this->class,
			'rel'    => $this->rel,
			'target' => $this->target,
			'title'  => $this->title,
		]);
	}
}
