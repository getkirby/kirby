<?php

namespace Kirby\Form\Mixin;

use Kirby\Reflection\Attributes\Prop;
use Kirby\Toolkit\HtmlString;
use Kirby\Toolkit\I18n;

/**
 * Provides the `help` prop for optional help text below the field
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */
trait Help
{
	/**
	 * Optional help text below the field
	 */
	#[Prop]
	protected array|string|null $help = null;

	public function help(): HtmlString|null
	{
		if ($this->help !== null && $this->help !== [] && $this->help !== '') {
			$help = $this->stringTemplateI18n($this->help);
			$help = $this->kirby()->kirbytext($help, [
				'smartypants' => ['language' => I18n::locale()]
			]);
			return new HtmlString($help);
		}

		return null;
	}
}
