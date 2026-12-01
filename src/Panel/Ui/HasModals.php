<?php

namespace Kirby\Panel\Ui;

/**
 * Resolves the string templates of the `dialog`
 * and `drawer` props of UI components
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     6.0.1
 *
 * @unstable
 */
trait HasModals
{
	/**
	 * Resolves the string template of a dialog or drawer,
	 * which can be a URL or an options array with a URL
	 */
	protected function modal(
		array|string|null $modal,
		bool $safe = true
	): array|string|null {
		if (is_array($modal) === false) {
			return $this->stringTemplate($modal, safe: $safe);
		}

		if (isset($modal['url']) === true) {
			$modal['url'] = $this->stringTemplate($modal['url'], safe: $safe);
		}

		return $modal;
	}
}
