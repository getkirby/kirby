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
	/**
	 * Class name(s) for the link
	 */
	#[Prop]
	public string|array|null $class = null;

	/**
	 * The `rel` attribute of the link
	 */
	#[Prop]
	public string|null $rel = null;

	/**
	 * Link text, defaults to the phone number
	 */
	#[Prop]
	public string|null $text = null;

	/**
	 * The `title` attribute of the link
	 */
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
