<?php

use Kirby\Cms\Find;

/**
 * Roles Routes
 */
return [
	[
		'pattern' => 'roles',
		'method'  => 'GET',
		'action'  => function () {
			return match ($this->request()->query()->string('canBe')) {
				// @deprecated 6.1.0 Use the `users/(:any)/roles` route to get the roles that can be assigned to a specific user
				'changed' => Find::roles()->canBeChanged(),
				'created' => Find::roles()->canBeCreated(),
				default   => Find::roles()
			};
		}
	],
	[
		'pattern' => 'roles/(:any)',
		'method'  => 'GET',
		'action'  => function (string $name) {
			return Find::role($name);
		}
	]
];
