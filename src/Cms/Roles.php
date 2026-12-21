<?php

namespace Kirby\Cms;

use Closure;

/**
 * Extension of the Collection class that
 * introduces `Roles::factory()` to convert an
 * array of role definitions into a proper
 * collection with Role objects. It also has
 * a `Roles::load()` method that handles loading
 * role definitions from disk.
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 *
 * @extends Collection<Role>
 */
class Roles extends Collection
{
	/**
	 * All registered roles methods
	 *
	 * @var array<string, Closure>
	 */
	public static array $methods = [];

	/**
	 * Returns a filtered list of all
	 * roles that can be changed by the
	 * current user
	 *
	 * Use with `$kirby->roles()`. For retrieving
	 * which roles are available for a specific user,
	 * use `$user->assignableRoles()` without additional filters.
	 *
	 * @deprecated 6.1.0 Use `$user->assignableRoles()` to get the roles that can be assigned to a specific user
	 *
	 * @return $this|static
	 */
	public function canBeChanged(): static
	{
		return $this->filterByAvailableAction(
			action: 'changeRole',
			user: User::ensure()
		);
	}

	/**
	 * Returns a filtered list of all
	 * roles that can be created by the
	 * current user.
	 *
	 * Use with `$kirby->roles()`.
	 *
	 * @return $this|static
	 */
	public function canBeCreated(): static
	{
		return $this->canBeCreatedBy(User::ensure());
	}

	/**
	 * Returns a filtered list of all
	 * roles that can be created by the
	 * given user
	 * @since 6.1.0
	 *
	 * @return $this|static
	 */
	public function canBeCreatedBy(User $user): static
	{
		return $this->filterByAvailableAction(
			action: 'create',
			user: $user
		);
	}

	/**
	 * Creates a roles collection from the given role definitions
	 * and always includes the admin role
	 *
	 * @param array<array<string, mixed>> $roles
	 * @param array<string, mixed> $inject Props to add to each role if not defined
	 */
	public static function factory(array $roles, array $inject = []): static
	{
		$collection = new static();

		// read all user blueprints
		foreach ($roles as $props) {
			$role = Role::factory($props, $inject);
			$collection->set($role->id(), $role);
		}

		// always include the admin role
		if ($collection->find('admin') === null) {
			$collection->set('admin', Role::defaultAdmin());
		}

		// return the collection sorted by name
		return $collection->sort('name', 'asc');
	}

	/**
	 * Filters the roles by the accessible ones and by those
	 * for which the action is available to the given user
	 * on a user with that role. Admins get all roles.
	 * @since 6.1.0
	 *
	 * @return $this|static
	 */
	protected function filterByAvailableAction(
		string $action,
		User $user
	): static {
		if ($user->isAdmin() === true) {
			return $this;
		}

		return $this->filter(
			fn (Role $role): bool =>
				$role->isAccessibleBy($user) === true &&
				$role->isAvailableAction(action: $action, user: $user) === true
		);
	}

	/**
	 * Loads all roles from plugins and the given blueprints
	 * directory and always includes the admin role
	 *
	 * @param array<string, mixed> $inject Props to add to each role if not defined
	 */
	public static function load(string|null $root = null, array $inject = []): static
	{
		$kirby = App::instance();
		$roles = new static();

		// load roles from plugins
		foreach ($kirby->extensions('blueprints') as $name => $blueprint) {
			if (str_starts_with($name, 'users/') === false) {
				continue;
			}

			// the callback can return an array or a blueprint file path
			if (is_callable($blueprint) === true) {
				$blueprint = $blueprint($kirby);
			}

			$role = match (is_array($blueprint)) {
				true  => Role::factory($blueprint, $inject),
				false => Role::load($blueprint, $inject)
			};

			$roles->set($role->id(), $role);
		}

		// load roles from directory
		if ($root !== null) {
			foreach (glob($root . '/*.yml') as $file) {
				if (basename($file) === 'default.yml') {
					continue;
				}

				$role = Role::load($file, $inject);
				$roles->set($role->id(), $role);
			}
		}

		// always include the admin role
		if ($roles->find('admin') === null) {
			$roles->set('admin', Role::defaultAdmin($inject));
		}

		// return the collection sorted by name
		return $roles->sort('name', 'asc');
	}
}
