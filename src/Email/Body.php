<?php

namespace Kirby\Email;

use Kirby\Cms\App;
use Kirby\Exception\NotFoundException;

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
	 * Renders the body from the `emails/{name}.html` and
	 * `emails/{name}.text` or `emails/{name}` templates
	 * @since 7.0.0
	 *
	 * @throws NotFoundException If neither template exists
	 */
	public static function template(string $name, array $data = []): static
	{
		$kirby = App::instance();
		$body  = [];

		foreach (['html', 'text'] as $type) {
			$template = $kirby->template('emails/' . $name, $type, 'text');

			if ($template->exists() === true) {
				$body[$type] = $template->render($data);
			}
		}

		if ($body === []) {
			throw new NotFoundException(
				message: 'The email template "' . $name . '" cannot be found'
			);
		}

		return new static(...$body);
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
