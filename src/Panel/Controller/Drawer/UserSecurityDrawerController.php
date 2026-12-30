<?php

namespace Kirby\Panel\Controller\Drawer;

use Kirby\Auth\Auth;
use Kirby\Panel\Ui\Button;
use Kirby\Panel\Ui\Drawer;
use Kirby\Toolkit\A;

/**
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     6.0.0
 * @unstable
 */
class UserSecurityDrawerController extends UserDrawerController
{
	public function auth(): Auth
	{
		return $this->kirby->auth();
	}

	/**
	 * Returns the props of all buttons that are not hidden
	 * @since 6.1.0
	 *
	 * @param list<Button> $buttons
	 */
	protected function buttons(array $buttons): array
	{
		$props = A::map(
			$buttons,
			fn (Button $button) => $button->render()['props'] ?? null
		);

		return A::filter($props, fn ($props) => $props !== null);
	}

	public function challenges(): array
	{
		$buttons    = [];
		$challenges = $this->auth()->challenges();

		foreach ($challenges->enabled() as $type) {
			$challenge = $challenges->get(
				type: $type,
				user: $this->user,
				mode: '2fa'
			);

			$buttons = [
				...$buttons,
				...$this->buttons($challenge->settings())
			];
		}

		return $buttons;
	}

	public function load(): Drawer
	{
		return new Drawer(
			component:  'k-user-security-drawer',
			title:      $this->i18n('security'),
			challenges: $this->challenges(),
			methods:    $this->methods(),
			user:       $this->user->panel()->info()
		);
	}

	public function methods(): array
	{
		$buttons = [
			// always feature email as it is needed for most methods
			[
				'text'     => $this->i18n('email'),
				'icon'     => 'email',
				'dialog'   => $this->user->panel()->url(true) . '/changeEmail',
				'disabled' => $this->user->guards()->isAvailable('changeEmail') === false,
			]
		];

		$methods = $this->auth()->methods();

		foreach (array_keys($methods->enabled()) as $type) {
			$buttons = [
				...$buttons,
				...$this->buttons($methods->get($type)->settings($this->user))
			];
		}

		return $buttons;
	}
}
