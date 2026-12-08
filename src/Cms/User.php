<?php

namespace Kirby\Cms;

use Closure;
use Exception;
use Kirby\Auth\Passwords;
use Kirby\Blueprint\UserBlueprint;
use Kirby\Content\Field;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Exception\NotFoundException;
use Kirby\Exception\PermissionException;
use Kirby\Filesystem\F;
use Kirby\Guards\UserGuards;
use Kirby\Panel\User as Panel;
use Kirby\Session\Session;
use Kirby\Toolkit\BlockCollectionAccess;
use Kirby\Toolkit\Str;
use Kirby\Uuid\UserUuid;
use SensitiveParameter;

/**
 * The `$user` object represents a
 * single Panel or frontend user.
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 *
 * @use HasSiblings<Users>
 * @method UserUuid|null uuid()
 */
class User extends ModelWithContent
{
	use HasFiles;
	use HasMethods;
	use HasModels;
	use HasSiblings;
	use UserActions;

	public const string CLASS_ALIAS = 'user';

	protected UserBlueprint|null $blueprint = null;
	protected array|null $credentials = null;
	protected string|null $email;
	protected string $hash;
	protected string $id;
	protected Inventory|null $inventory = null;
	protected string|null $language;
	protected Field|string|null $name;
	protected string|null $password;
	protected Role|string|null $role;

	/**
	 * Creates a new User object
	 */
	public function __construct(array $props)
	{
		// helper function to easily edit values (if not null)
		// before assigning them to their properties
		$set = static function (string $key, Closure $callback) use ($props) {
			if ($value = $props[$key] ?? null) {
				$value = $callback($value);
			}

			return $value;
		};

		// if no ID passed, generate one;
		// do so before calling parent constructor
		// so it also gets stored in propertyData prop
		$props['id'] ??= $this->createId();

		$this->id       = $props['id'];
		$this->email    = $set('email', fn ($email) => Str::lower(trim($email)));
		$this->language = $set('language', fn ($language) => trim($language));
		$this->name     = $set('name', fn ($name) => trim(strip_tags($name)));
		$this->password = $props['password'] ?? null;
		$this->role     = $set('role', fn ($role) => Str::lower(trim($role)));

		if (isset($props['credentials'])) {
			$this->credentials = $props['credentials'];
		}

		// Set blueprint before setting content
		// or translations in the parent constructor.
		// Otherwise, the blueprint definition cannot be
		// used when creating the right field values
		// for the content.
		$this->setBlueprint($props['blueprint'] ?? null);

		parent::__construct($props);

		$this->setFiles($props['files'] ?? null);
	}

	/**
	 * Modified getter to also return fields
	 * from the content
	 */
	public function __call(string $method, array $arguments = []): mixed
	{
		// public property access
		if (isset($this->$method) === true) {
			return $this->$method;
		}

		// user methods
		if ($this->hasMethod($method)) {
			return $this->callMethod($method, $arguments);
		}

		// return site content otherwise
		return $this->content()->get($method);
	}

	/**
	 * Improved `var_dump` output
	 * @codeCoverageIgnore
	 */
	public function __debugInfo(): array
	{
		return [
			...$this->toArray(),
			'avatar'  => $this->avatar(),
			'content' => $this->content(),
			'role'    => $this->role()
		];
	}

	/**
	 * Returns the url to the api endpoint
	 * @internal
	 */
	#[BlockCollectionAccess]
	public function apiUrl(bool $relative = false): string
	{
		if ($relative === true) {
			return 'users/' . $this->id();
		}

		return $this->kirby()->url('api') . '/users/' . $this->id();
	}

	/**
	 * Like `::assignableRolesBy()`, but returns the roles that the
	 * authenticated user may assign to this user via a role change
	 * @since 6.1.0
	 */
	public function assignableRoles(): Roles
	{
		return $this->assignableRolesBy(User::ensure());
	}

	/**
	 * Returns the roles that the given user
	 * may assign to this user via a role change.
	 *
	 * The result is intentionally scoped to the context
	 * of this specific user — it answers the question
	 * "which roles can the given user give to *this* user
	 * right now?" rather than "which roles exist in the system?".
	 * It is primarily used to populate the role dropdown
	 * in the Panel and to validate role changes.
	 *
	 * Two scenarios are possible:
	 *
	 * 1. The given user does not have the
	 *    `changeRole` permission for this user:
	 *    Only the user's current role is returned,
	 *    provided it is accessible. This keeps the
	 *    dropdown functional (a role must be selected)
	 *    without exposing any other options.
	 *
	 * 2. The given user has the `changeRole`
	 *    permission: All roles that are accessible and
	 *    that the given user is allowed to create
	 *    are returned via `Roles::canBeCreatedBy()`.
	 *    The create-permission check is used here because
	 *    assigning a role to a user is equivalent to
	 *    creating a user with that role.
	 *
	 * In both cases inaccessible roles are excluded,
	 * because `Roles::canBeCreatedBy()` checks
	 * `Role::isAccessibleBy()` internally and
	 * the no-permission branch checks it explicitly.
	 *
	 * For all roles the given user can assign
	 * independent of a specific user context,
	 * use `$kirby->roles()->canBeCreatedBy($user)`.
	 *
	 * @since 6.1.0
	 */
	public function assignableRolesBy(User $user): Roles
	{
		$kirby = $this->kirby();

		// if the user doesn't have the permission to change
		// the role of this user, only the current role is available
		if ($this->guards()->withUser($user)->isAvailable('changeRole') === false) {
			return $kirby->roles()
				->filter(fn (Role $role): bool => $role->isAccessibleBy($user))
				->filter('id', $this->role()->id());
		}

		return $kirby->roles()->canBeCreatedBy($user);
	}

	/**
	 * Returns the File object for the avatar or null
	 */
	public function avatar(): File|null
	{
		return $this->files()->template('avatar')->first();
	}

	/**
	 * Returns the UserBlueprint object
	 */
	public function blueprint(): UserBlueprint
	{
		try {
			/** @var UserBlueprint */
			return $this->blueprint ??= UserBlueprint::factory(
				$this,
				'users/' . $this->role(),
				'users/default'
			);
		} catch (Exception $e) {
			UserBlueprint::throwUnlessMissing($e);

			return $this->blueprint ??= new UserBlueprint([
				'model' => $this,
				'name'  => 'default',
				'title' => 'Default',
			]);
		}
	}

	/**
	 * Creates a new instance with the same initial properties,
	 * but lets it read the credentials again from disk
	 */
	#[BlockCollectionAccess]
	public function clone(array $props = []): static
	{
		$props['credentials'] ??= null;

		return parent::clone($props);
	}

	/**
	 * Prepares the content for the write method
	 * @internal
	 *
	 * @param $languageCode Not used so far
	 */
	public function contentFileData(
		array $data,
		string|null $languageCode = null
	): array {
		// remove stuff that has nothing to do in the text files
		unset(
			$data['email'],
			$data['language'],
			$data['name'],
			$data['password'],
			$data['role']
		);

		return $data;
	}

	protected function credentials(): array
	{
		return $this->credentials ??= $this->readCredentials();
	}

	/**
	 * Returns the user email address
	 */
	public function email(): string|null
	{
		return $this->email ??= $this->credentials()['email'] ?? null;
	}

	public static function ensure(): self
	{
		return App::instance()->user() ?? static::nobody();
	}

	/**
	 * Checks if the user exists
	 */
	public function exists(): bool
	{
		return $this->version('latest')->exists('default');
	}

	/**
	 * Constructs a User object and also
	 * takes User models into account
	 */
	public static function factory(mixed $props): static
	{
		return static::model($props['model'] ?? $props['role'] ?? 'default', $props);
	}

	/**
	 * Returns the guards object for this user
	 */
	public function guards(): UserGuards
	{
		return UserGuards::for($this);
	}

	/**
	 * Hashes the provided password unless it is `null`,
	 * which will leave it as `null`
	 */
	#[BlockCollectionAccess]
	public static function hashPassword(
		#[SensitiveParameter]
		string|null $password = null
	): string|null {
		if ($password !== null && $password !== '') {
			$password = password_hash($password, PASSWORD_DEFAULT);
		}

		return $password;
	}

	/**
	 * Checks if the user has a stored password
	 * @since 5.3.0
	 */
	public function hasPassword(): bool
	{
		$password = $this->password();
		return $password !== '' && $password !== null;
	}

	/**
	 * Returns the user id
	 */
	public function id(): string
	{
		return $this->id;
	}

	/**
	 * Returns the inventory of files
	 * children and content files
	 */
	#[BlockCollectionAccess]
	public function inventory(): Inventory
	{
		$kirby = $this->kirby();

		return $this->inventory ??= new Inventory(
			$this->root(),
			$kirby->contentExtension(),
			$kirby->contentIgnore(),
			$kirby->multilang()
		);
	}

	/**
	 * Compares the current object with the given user object
	 */
	public function is(User|null $user = null): bool
	{
		if ($user === null) {
			return false;
		}

		return $this->id() === $user->id();
	}

	/**
	 * Checks if the user is accessible to the current user
	 * @since 5.4.0
	 */
	public function isAccessible(): bool
	{
		return $this->guards()->isAvailable('access');
	}

	/**
	 * Checks if this user has the admin role
	 */
	public function isAdmin(): bool
	{
		return $this->role()->isAdmin() === true;
	}

	/**
	 * Checks if the current user is the virtual
	 * Kirby user
	 */
	public function isKirby(): bool
	{
		return
			$this->isAdmin() === true &&
			$this->id() === 'kirby';
	}

	/**
	 * Checks if the user is the last one
	 * with the admin role
	 */
	public function isLastAdmin(): bool
	{
		return
			$this->role()->isAdmin() === true &&
			$this->kirby()->users()->filter('role', 'admin')->count() <= 1;
	}

	/**
	 * Checks if the user is the last user
	 */
	public function isLastUser(): bool
	{
		return $this->kirby()->users()->count() === 1;
	}

	/**
	 * Checks if the user is listable by the current user
	 * @since 5.4.0
	 */
	public function isListable(): bool
	{
		// not accessible also means not listable
		if ($this->isAccessible() === false) {
			return false;
		}

		return $this->guards()->isAvailable('list');
	}

	/**
	 * Checks if the current user is this user
	 */
	public function isLoggedIn(): bool
	{
		return $this->is($this->kirby()->user());
	}

	/**
	 * Checks if the current user is the virtual
	 * Nobody user
	 */
	public function isNobody(): bool
	{
		return
			$this->role()->isNobody() === true &&
			$this->id() === 'nobody';
	}

	/**
	 * Returns the user language
	 */
	public function language(): string
	{
		return $this->language ??=
			$this->credentials()['language'] ??
			$this->kirby()->panelLanguage();
	}

	/**
	 * Logs the user in
	 *
	 * @param Session|array|null $session Session options or session object to set the user in
	 */
	#[BlockCollectionAccess]
	public function login(
		#[SensitiveParameter]
		string $password,
		$session = null
	): bool {
		$this->validatePassword($password);
		$this->loginPasswordless($session);

		return true;
	}

	/**
	 * Logs the user in without checking the password
	 *
	 * @param $session Session options or session object to set the user in
	 */
	#[BlockCollectionAccess]
	public function loginPasswordless(
		Session|array|null $session = null
	): void {
		if ($this->id() === 'kirby') {
			throw new PermissionException(
				message: 'The almighty user "kirby" cannot be used for login, only for raising permissions in code via `$kirby->impersonate()`'
			);
		}

		$kirby   = $this->kirby();
		$session = $this->sessionFromOptions($session);

		$kirby->trigger(
			'user.login:before',
			['user' => $this, 'session' => $session]
		);

		$session->regenerateToken(); // privilege change
		$session->data()->set('kirby.userId', $this->id());

		if ($this->passwordTimestamp() !== null) {
			$session->data()->set('kirby.loginTimestamp', time());
		}

		$kirby->auth()->setUser($this);

		$kirby->trigger(
			'user.login:after',
			['user' => $this, 'session' => $session]
		);
	}

	/**
	 * Logs the user out
	 *
	 * @param $session Session options or session object to unset the user in
	 */
	#[BlockCollectionAccess]
	public function logout(Session|array|null $session = null): void
	{
		$kirby   = $this->kirby();
		$session = $this->sessionFromOptions($session);

		$kirby->trigger('user.logout:before', ['user' => $this, 'session' => $session]);

		// remove the user from the session for future requests
		$session->data()->remove('kirby.userId');
		$session->data()->remove('kirby.loginTimestamp');

		// clear the cached user object from the app state of the current request
		$this->kirby()->auth()->flush();

		if ($session->data()->get() === []) {
			// session is now empty, we might as well destroy it
			$session->destroy();

			$kirby->trigger('user.logout:after', ['user' => $this, 'session' => null]);
		} else {
			// privilege change
			$session->regenerateToken();

			$kirby->trigger('user.logout:after', ['user' => $this, 'session' => $session]);
		}
	}

	/**
	 * Returns the absolute path to the media folder for the user
	 */
	#[BlockCollectionAccess]
	public function mediaDir(): string
	{
		return $this->kirby()->root('media') . '/users/' . $this->id();
	}

	/**
	 * @see `::mediaDir`
	 */
	#[BlockCollectionAccess]
	public function mediaRoot(): string
	{
		return $this->mediaDir();
	}

	/**
	 * Returns the media url for the user object
	 */
	public function mediaUrl(): string
	{
		return $this->kirby()->url('media') . '/users/' . $this->id();
	}

	/**
	 * Returns the last modification date of the user
	 */
	public function modified(
		string $format = 'U',
		string|null $handler = null,
		string|null $languageCode = null
	): int|string|false {
		$modifiedContent = $this->version('latest')->modified($languageCode ?? 'current');
		$modifiedIndex   = F::modified($this->root() . '/index.php');
		$modifiedTotal   = max([$modifiedContent, $modifiedIndex]);

		return Str::date($modifiedTotal, $format, $handler);
	}

	/**
	 * Returns the user's name
	 */
	public function name(): Field
	{
		if (is_string($this->name) === true) {
			return new Field($this, 'name', $this->name);
		}

		return $this->name ??= new Field($this, 'name', $this->credentials()['name'] ?? null);
	}

	/**
	 * Returns the user's name or,
	 * if empty, the email address
	 */
	public function nameOrEmail(): Field
	{
		return $this->name()->or(new Field($this, 'email', $this->email()));
	}

	/**
	 * Create a dummy nobody
	 */
	public static function nobody(): static
	{
		return new static([
			'email' => 'nobody@getkirby.com',
			'id'    => 'nobody',
			'role'  => 'nobody'
		]);
	}

	/**
	 * Returns the panel info object
	 */
	public function panel(): Panel
	{
		return new Panel($this);
	}

	/**
	 * Returns the encrypted user password
	 */
	#[BlockCollectionAccess]
	public function password(): string|null
	{
		if ($this->password !== null) {
			return $this->password;
		}

		$password = $this->readPassword();

		if ($password === false) {
			return $this->password = '';
		}

		return $this->password = $password;
	}

	/**
	 * Returns the timestamp when the password
	 * was last changed
	 */
	#[BlockCollectionAccess]
	public function passwordTimestamp(): int|null
	{
		$file = $this->secretsFile();

		// ensure we have the latest information
		// to prevent cache attacks
		clearstatcache();

		// user does not have a password
		if (is_file($file) === false) {
			return null;
		}

		$time = filemtime($file);

		if ($time === false) {
			return null;
		}

		return $time;
	}

	public function permissions(): UserPermissions
	{
		return new UserPermissions($this);
	}

	/**
	 * Creates a virtual user with the given role, which is
	 * not stored anywhere. It stands in for all users with
	 * that role, e.g. to check if an action is available
	 * for users with this role.
	 * @since 6.1.0
	 * @internal
	 */
	public static function placeholder(Role|string $role): static
	{
		return new static([
			'email' => 'test@getkirby.com',
			'role'  => (string)$role
		]);
	}

	/**
	 * Returns the user role
	 */
	public function role(): Role
	{
		if ($this->role instanceof Role) {
			return $this->role;
		}

		$name = $this->role ?? $this->credentials()['role'] ?? 'default';

		return $this->role =
			$this->kirby()->roles()->findByKey($name) ??
			Role::defaultNobody();
	}

	/**
	 * Returns the roles that the authenticated user
	 * may assign to this user via a role change
	 *
	 * @deprecated 6.1.0 Use `$user->assignableRoles()` instead
	 */
	public function roles(): Roles
	{
		return $this->assignableRoles();
	}

	/**
	 * The absolute path to the user directory
	 */
	#[BlockCollectionAccess]
	public function root(): string
	{
		return $this->kirby()->root('accounts') . '/' . $this->id();
	}

	/**
	 * Returns the UserRules class to
	 * validate any important action.
	 *
	 * @deprecated 6.0.0 Use `$user->guards()` instead
	 */
	protected function rules(): UserRules
	{
		return new UserRules();
	}

	/**
	 * Reads a specific secret from the user secrets file on disk
	 * @since 4.0.0
	 */
	#[BlockCollectionAccess]
	public function secret(string $key): mixed
	{
		return $this->readSecrets()[$key] ?? null;
	}

	/**
	 * Returns the path to the file containing
	 * all user secrets, including the password
	 * @since 4.0.0
	 */
	protected function secretsFile(): string
	{
		return $this->root() . '/.htpasswd';
	}

	/**
	 * Converts session options into a session object
	 *
	 * @param $session Session options or session object to unset the user in
	 */
	protected function sessionFromOptions(Session|array|null $session): Session
	{
		// use passed session options or session object if set
		$session ??= ['detect' => true];

		if ($session instanceof Session === false) {
			$session = $this->kirby()->session($session);
		}

		return $session;
	}

	/**
	 * Sets the Blueprint object
	 *
	 * @return $this
	 */
	protected function setBlueprint(array|null $blueprint = null): static
	{
		if ($blueprint !== null) {
			$this->blueprint = new UserBlueprint([
				...$blueprint,
				'model' => $this
			]);
		}

		return $this;
	}

	/**
	 * Returns the parent Users collection
	 */
	protected function siblingsCollection(): Users
	{
		return $this->kirby()->users()->sortBy('username', 'asc');
	}

	/**
	 * Converts the most important user properties
	 * to an array
	 */
	#[BlockCollectionAccess]
	public function toArray(): array
	{
		return [
			...parent::toArray(),
			'avatar'   => $this->avatar()?->toArray(),
			'email'    => $this->email(),
			'id'       => $this->id(),
			'language' => $this->language(),
			'role'     => $this->role()->name(),
			'username' => $this->username()
		];
	}

	/**
	 * String template builder
	 *
	 * @param $fallback Fallback for tokens in the template that cannot be replaced
	 *                 (`null` to keep the original token)
	 */
	public function toString(
		string|null $template = null,
		array $data = [],
		string|null $fallback = '',
		string $handler = 'template'
	): string {
		return parent::toString(
			$template ?? $this->email(),
			$data,
			$fallback,
			$handler
		);
	}

	/**
	 * Returns the username
	 * which is the given name or the email
	 * as a fallback
	 */
	public function username(): string|null
	{
		return $this->nameOrEmail()->value();
	}

	/**
	 * Compares the given password with the stored one
	 *
	 * @throws NotFoundException If the user has no password
	 * @throws InvalidArgumentException If the entered password is not valid
	 *                                  or does not match the user password
	 */
	#[BlockCollectionAccess]
	public function validatePassword(
		#[SensitiveParameter]
		string|null $password = null
	): bool {
		// not checked through the guards: they need the current
		// user, which this check may be about to establish
		if ($this->hasPassword() === false) {
			throw new NotFoundException(
				key: 'user.password.undefined'
			);
		}

		// the password policy enforces the same minimum length,
		// so everything below that is a typo
		if (Str::length($password) < Passwords::MINLENGTH) {
			throw new InvalidArgumentException(
				key: 'user.password.invalid'
			);
		}

		// too long passwords can cause DoS attacks
		if (Str::length($password) > Passwords::MAXLENGTH) {
			throw new InvalidArgumentException(
				key: 'user.password.excessive'
			);
		}

		if (password_verify($password, $this->password()) !== true) {
			throw new InvalidArgumentException(
				key: 'user.password.wrong',
				httpCode: 401
			);
		}

		return true;
	}
}
