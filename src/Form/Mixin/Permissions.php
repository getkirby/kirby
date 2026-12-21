<?php

namespace Kirby\Form\Mixin;

use Kirby\Form\FieldPermissions;
use Kirby\Reflection\Attributes\Prop;

/**
 * Provides the `permissions` prop to restrict the field per role
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     6.1.0
 */
trait Permissions
{
	/**
	 * Restricts who can `access` and `update` the field. Rules are grouped by role, `*` applies to all other roles.
	 */
	#[Prop(export: false, setter: 'setPermissions')]
	protected FieldPermissions|null $permissions = null;

	/**
	 * Checks if the current user may see the field and its value
	 */
	public function isAccessible(): bool
	{
		return $this->permissions()->may('access');
	}

	/**
	 * Checks if the current user may change the value of the field.
	 * This does not include the permissions of the model.
	 */
	public function isUpdatable(): bool
	{
		return $this->permissions()->may('update');
	}

	public function permissions(): FieldPermissions
	{
		return $this->permissions ??= new FieldPermissions();
	}

	protected function setPermissions(mixed $permissions): void
	{
		$this->permissions = new FieldPermissions($permissions);
	}
}
