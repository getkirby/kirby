<?php

namespace Kirby\Panel\Controller\Dialog;

use Kirby\Panel\Field;
use Kirby\Panel\Ui\Dialog;
use Kirby\Panel\Ui\Dialog\ErrorDialog;
use Kirby\Panel\Ui\Dialog\FormDialog;

/**
 * Controls the Panel dialog for changing the status of a page
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     6.0.0
 *
 * @unstable
 */
class PageChangeStatusDialogController extends PageDialogController
{
	public function fields(): array
	{
		$blueprint = $this->page->blueprint();
		$states    = [];

		foreach ($blueprint->status() as $key => $state) {
			$states[] = [
				'value' => $key,
				'text'  => $state['label'],
				'info'  => $state['text'],
				'icon'  => $state['icon'],
				'theme' => $state['theme'],
			];
		}

		$fields = [
			'status' => [
				'label'    => $this->i18n('page.changeStatus.select'),
				'type'     => 'radio',
				'required' => true,
				'options'  => $states
			]
		];

		if ($blueprint->num() === 'default') {
			$fields['position'] = Field::pagePosition($this->page, [
				'when' => ['status' => 'listed']
			]);
		}

		return $fields;
	}

	public function load(): Dialog
	{
		if ($this->page->status() === 'draft') {
			$errors = $this->page->errors();

			// switch to the error dialog if there are
			// errors and the draft cannot be published
			if (count($errors) > 0) {
				return new ErrorDialog(
					message: $this->i18n('error.page.changeStatus.incomplete'),
					details: $errors,
				);
			}
		}

		return new FormDialog(
			fields: $this->fields(),
			submitButton: $this->i18n('change'),
			value: [
				'status'   => $this->status(),
				'position' => $this->position()
			]
		);
	}

	protected function position(): int|null
	{
		if ($this->page->blueprint()->num() === 'default') {
			return $this->page->panel()->position();
		}

		return null;
	}

	protected function status(): string|null
	{
		$status = $this->page->status();

		if (isset($this->page->blueprint()->status()[$status]) === true) {
			return $status;
		}

		return null;
	}

	public function submit(): array|true
	{
		$body       = $this->request->body();
		$this->page = $this->page->changeStatus(
			$body->string('status', ''),
			$body->int('position')
		);

		return [
			'event' => 'page.changeStatus',
		];
	}
}
