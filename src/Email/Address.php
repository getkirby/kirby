<?php

namespace Kirby\Email;

use Kirby\Cms\User;
use Kirby\Cms\Users;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Toolkit\V;

/**
 * Email address with an optional name
 *
 * @copyright Bastian Allgeier
 * @license   https://opensource.org/licenses/MIT
 * @since     7.0.0
 */
class Address
{
	/**
	 * @throws InvalidArgumentException If the address is not valid
	 */
	public function __construct(
		protected string $email,
		protected string|null $name = null
	) {
		if (V::email($email) === false) {
			throw new InvalidArgumentException(
				message: '"' . $email . '" is not a valid email address'
			);
		}
	}

	/**
	 * Returns the email address
	 */
	public function email(): string
	{
		return $this->email;
	}

	/**
	 * Creates an address from a string, an `email => name` array,
	 * a user or the first entry of a list; a passed name wins
	 *
	 * @throws InvalidArgumentException If no or an invalid address is passed
	 */
	public static function factory(
		Address|User|Users|array|string $address,
		string|null $name = null
	): static {
		$address = static::list($address)[0] ?? throw new InvalidArgumentException(
			message: 'Missing email address'
		);

		if ($name === null) {
			return $address;
		}

		return new static($address->email(), $name);
	}

	/**
	 * Creates addresses from a string, an array of
	 * strings and `email => name` pairs, users or addresses
	 *
	 * @return list<static>
	 * @throws InvalidArgumentException If an address is not valid
	 */
	public static function list(
		Address|User|Users|array|string|null $addresses
	): array {
		if (is_iterable($addresses) === false) {
			$addresses = $addresses === null ? [] : [$addresses];
		}

		$list = [];

		foreach ($addresses as $key => $value) {
			// `email => name` pairs
			if (
				is_string($key) === true &&
				(is_string($value) === true || $value === null)
			) {
				$list[] = new static($key, $value);
				continue;
			}

			$list[] = match (true) {
				$value instanceof Address => new static($value->email(), $value->name()),
				$value instanceof User    => new static($value->email() ?? '', $value->name()->or()->value()),
				is_string($value)         => new static($value),
				default                   => throw new InvalidArgumentException(
					message: 'Email addresses must be strings, users or addresses'
				)
			};
		}

		return $list;
	}

	/**
	 * Returns the name, if available
	 */
	public function name(): string|null
	{
		return $this->name;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function toArray(): array
	{
		return [
			'email' => $this->email,
			'name'  => $this->name
		];
	}
}
