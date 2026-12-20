<?php

namespace Kirby\Panel\Controller\Dialog;

use Kirby\Panel\Ui\Dialog;
use Kirby\Panel\Ui\Dialog\FormDialog;

/**
 * Controls the Panel dialog for changing the email of a user
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     6.0.0
 *
 * @unstable
 */
class UserChangeEmailDialogController extends UserDialogController
{
	/**
	 * The email challenge opt-in is reset by `$user->changeEmail()`,
	 * because it only ever proved the old address was reachable
	 */
	protected function help(): string|null
	{
		if ($this->user->secret('email') !== true) {
			return null;
		}

		return $this->i18n('login.challenge.email.reset');
	}

	public function load(): Dialog
	{
		return new FormDialog(
			fields: [
				'email' => [
					'label'     => $this->i18n('email'),
					'required'  => true,
					'type'      => 'email',
					'preselect' => true,
					'help'      => $this->help()
				]
			],
			submitButton: $this->i18n('change'),
			value: [
				'email' => $this->user->email()
			]
		);
	}

	public function submit(): array
	{
		$this->user = $this->user->changeEmail($this->request->body()->string('email', ''));

		return [
			'event' => 'user.changeEmail'
		];
	}
}
