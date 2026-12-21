<?php

namespace Kirby\Form;

use Kirby\Cms\User;
use Kirby\Exception\InvalidArgumentException;

/**
 * Role-based rules for a single field. The rules can only
 * restrict what the model permissions already allow.
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     6.1.0
 * @unstable
 */
class FieldPermissions
{
	/**
	 * Actions that can be restricted
	 */
	public const array ACTIONS = ['access', 'update'];

	/**
	 * Normalized rules per role
	 *
	 * @var array<string, array<string, bool>>
	 */
	protected array $rules;

	/**
	 * @param $rules Raw value from the blueprint. It is not typed more strictly, because PHP would convert invalid strings to `true`
	 * @throws InvalidArgumentException if the rules are invalid
	 */
	public function __construct(mixed $rules = null)
	{
		$this->rules = $this->normalize($rules);
	}

	/**
	 * Checks if there are any rules
	 */
	public function isEmpty(): bool
	{
		return $this->rules === [];
	}

	/**
	 * Checks if the user may execute the action.
	 * The current user is used by default.
	 */
	public function may(string $action, User|null $user = null): bool
	{
		if ($this->isEmpty() === true) {
			return true;
		}

		$user ??= User::ensure();
		$role   = $user->role();

		if ($role->isNobody() === true) {
			return false;
		}

		// the almighty `kirby` user can execute anything
		if ($user->isKirby() === true) {
			return true;
		}

		// a field that cannot be seen cannot be updated either
		if (
			$action !== 'access' &&
			$this->rule($role->id(), 'access') === false
		) {
			return false;
		}

		return $this->rule($role->id(), $action);
	}

	/**
	 * Expands all shortcuts and validates the rules
	 *
	 * @return array<string, array<string, bool>>
	 * @throws InvalidArgumentException if the rules are invalid
	 */
	protected function normalize(mixed $rules): array
	{
		if ($rules === null) {
			return [];
		}

		if (is_bool($rules) === true) {
			$rules = ['*' => $rules];
		}

		if (is_array($rules) === false) {
			throw new InvalidArgumentException(
				message: 'The field permissions must be a boolean or a list of rules per role'
			);
		}

		$normalized = [];

		foreach ($rules as $role => $actions) {
			// catch actions without a role. They would be mistaken for
			// a role and the field would silently stay accessible.
			if (
				is_int($role) === true ||
				in_array($role, static::ACTIONS, true) === true
			) {
				throw new InvalidArgumentException(
					message: 'The field permissions must be grouped by role. "' . $role . '" is not a valid role'
				);
			}

			$normalized[$role] = $this->normalizeActions($role, $actions);
		}

		return $normalized;
	}

	/**
	 * Expands and validates the actions for a single role
	 *
	 * @return array<string, bool>
	 * @throws InvalidArgumentException if the actions are invalid
	 */
	protected function normalizeActions(string $role, mixed $actions): array
	{
		if (is_bool($actions) === true) {
			return array_fill_keys(static::ACTIONS, $actions);
		}

		if (is_array($actions) === false) {
			throw new InvalidArgumentException(
				message: 'The field permissions for the role "' . $role . '" must be a boolean or a list of actions'
			);
		}

		foreach ($actions as $action => $value) {
			if (in_array($action, static::ACTIONS, true) === false) {
				throw new InvalidArgumentException(
					message: 'Invalid field permission "' . $action . '" for the role "' . $role . '". Available permissions: ' . implode(', ', static::ACTIONS)
				);
			}

			if (is_bool($value) === false) {
				throw new InvalidArgumentException(
					message: 'The field permission "' . $action . '" for the role "' . $role . '" must be a boolean'
				);
			}
		}

		return $actions;
	}

	/**
	 * Resolves the rule for a single action
	 */
	protected function rule(string $role, string $action): bool
	{
		return
			$this->rules[$role][$action] ??
			$this->rules['*'][$action] ??
			true;
	}
}
