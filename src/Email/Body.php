<?php

namespace Kirby\Email;

/**
 * Representation of an email body
 * with a text and optional html version
 *
 * @copyright Bastian Allgeier
 * @license   https://opensource.org/licenses/MIT
 */
class Body
{
	public function __construct(
		protected string|null $html = null,
		protected string|null $text = null
	) {
	}

	/**
	 * Returns the HTML content of the email body
	 */
	public function html(): string
	{
		return $this->html ?? '';
	}

	/**
	 * Checks if the body has an HTML version
	 * @since 7.0.0
	 */
	public function isHtml(): bool
	{
		return $this->html() !== '';
	}

	/**
	 * Returns the plain text content of the email body
	 */
	public function text(): string
	{
		return $this->text ?? '';
	}

	/**
	 * @since 4.0.0
	 *
	 * @return array{html: string, text: string}
	 */
	public function toArray(): array
	{
		return [
			'html' => $this->html(),
			'text' => $this->text()
		];
	}
}
