<?php

namespace Kirby\Panel\Ui\Button;

use Kirby\Cms\HasStringTemplate;
use Kirby\Cms\ModelWithContent;
use Kirby\Http\Url;
use Kirby\Panel\Ui\Button;
use Kirby\Panel\Ui\HasModals;

/**
 * UI button that belongs to a model
 * and can resolve string templates based on the model
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     6.0.0
 *
 * @unstable
 */
class ModelButton extends Button
{
	use HasModals;
	use HasStringTemplate;

	public function __construct(
		public readonly ModelWithContent|null $model = null,
		mixed ...$attrs
	) {
		parent::__construct(...$attrs);
	}

	public function dialog(): array|string|null
	{
		return $this->modal($this->dialog);
	}

	public function drawer(): array|string|null
	{
		return $this->modal($this->drawer);
	}

	public function icon(): string|null
	{
		return $this->stringTemplate($this->icon);
	}

	public function link(): string|null
	{
		$link = $this->stringTemplate($this->link);

		if (Url::hasDangerousScheme($link) === true) {
			return null;
		}

		return $link;
	}

	public function model(): ModelWithContent|null
	{
		return $this->model;
	}

	public function props(): array
	{
		return [
			...parent::props(),
			'dialog'  => $this->dialog(),
			'drawer'  => $this->drawer(),
			'icon'    => $this->icon(),
			'link'    => $this->link(),
			'request' => $this->request(),
			'text'    => $this->text(),
			'theme'   => $this->theme(),
			'title'   => $this->title(),
		];
	}

	/**
	 * @since 6.1.0
	 */
	public function request(): array|string|null
	{
		if (is_array($this->request) === false) {
			return $this->stringTemplate($this->request);
		}

		if (isset($this->request['url']) === true) {
			return [
				...$this->request,
				'url' => $this->stringTemplate($this->request['url'])
			];
		}

		return $this->request;
	}

	public function text(): string|null
	{
		// the Panel already escapes the plain text
		return $this->stringTemplateI18n(string: $this->text, safe: false);
	}

	public function theme(): string|null
	{
		return $this->stringTemplate($this->theme);
	}

	public function title(): string|null
	{
		// the Panel already escapes the plain text
		return $this->stringTemplateI18n(string: $this->title, safe: false);
	}
}
