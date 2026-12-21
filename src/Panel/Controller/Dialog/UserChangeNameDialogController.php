<?php

namespace Kirby\Panel\Controller\Dialog;

use Kirby\Panel\Field;
use Kirby\Panel\Ui\Dialog;
use Kirby\Panel\Ui\Dialog\FormDialog;

/**
 * Controls the Panel dialog for changing the name of a user
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     6.0.0
 *
 * @unstable
 */
class UserChangeNameDialogController extends UserDialogController
{
	public function load(): Dialog
	{
		return new FormDialog(
			fields: [
				'name' => Field::username([
					'preselect' => true
				])
			],
			submitButton: $this->i18n('rename'),
			value: [
				'name' => $this->user->name()->value()
			]
		);
	}

	public function submit(): array
	{
		$this->user = $this->user->changeName($this->request->body()->string('name', ''));

		return [
			'event' => 'user.changeName'
		];
	}
}
