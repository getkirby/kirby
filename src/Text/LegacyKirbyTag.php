<?php

namespace Kirby\Text;

use Closure;
use Kirby\Exception\BadMethodCallException;

/**
 * Wraps a KirbyTag that is registered in the legacy array form,
 * e.g. tags defined by plugins.
 *
 * @copyright Bastian Allgeier
 * @license   https://opensource.org/licenses/MIT
 * @since     7.0.0
 */
final class LegacyKirbyTag extends KirbyTag
{
	protected array $values = [];

	/**
	 * @param array<string, mixed> $definition The `attr` list and `html` callback
	 */
	public function __construct(
		protected array $definition,
		string $type,
		string|null $value = null,
		array $attrs = [],
		array $data = []
	) {
		parent::__construct($type, $value, $attrs, $data);
	}

	public function __get(string $name): mixed
	{
		return $this->values[strtolower($name)] ?? null;
	}

	public function __isset(string $name): bool
	{
		return isset($this->values[strtolower($name)]);
	}

	public function __set(string $name, mixed $value): void
	{
		$this->values[strtolower($name)] = $value;
	}

	public function __unset(string $name): void
	{
		unset($this->values[strtolower($name)]);
	}

	protected function declaredAttrs(): array
	{
		return $this->definition['attr'] ?? [];
	}

	/**
	 * Stores the attributes the array definition declares,
	 * apart from the class's own properties like `$definition`
	 */
	protected function register(array $attrs): void
	{
		$defined = $this->declaredAttrs();

		foreach ($attrs as $name => $value) {
			if (in_array($name, $defined, true) === true) {
				$this->values[strtolower($name)] = $value;
			}
		}

		// make the tag value available under its type name (e.g. $tag->test)
		$this->values[strtolower($this->type)] = $this->value;
	}

	public function render(): string
	{
		$html = $this->definition['html'] ?? null;

		if ($html instanceof Closure) {
			return (string)$html($this);
		}

		throw new BadMethodCallException(
			message: 'Invalid tag render function in tag: ' . $this->type
		);
	}
}
