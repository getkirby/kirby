<?php

namespace Kirby\Text\Tag;

use Kirby\Cms\Html;
use Kirby\Reflection\Attributes\Prop;
use Kirby\Text\KirbyTag;

/**
 * Renders the `(tel: …)` tag.
 *
 * @copyright Bastian Allgeier
 * @license   https://opensource.org/licenses/MIT
 * @since     7.0.0
 */
class TelTag extends KirbyTag
{
	#[Prop]
	public string|array|null $class = null;

	#[Prop]
	public string|null $rel = null;

	#[Prop]
	public string|null $text = null;

	#[Prop]
	public string|null $title = null;

	public function render(): string
	{
		return Html::tel($this->value, $this->text, [
			'class' => $this->class,
			'rel'   => $this->rel,
			'title' => $this->title
		]);
	}
}
