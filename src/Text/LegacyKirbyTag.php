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

		// keep the declared attributes apart from the
		// class's own properties like `$definition`
		$declared = $this->declaredAttrs();

		foreach ($this->attrs as $name => $attr) {
			if (in_array($name, $declared, true) === true) {
				$this->values[strtolower($name)] = $attr;
			}
		}

		// make the tag value available under its type name (e.g. $tag->test)
		$this->values[strtolower($type)] = $value;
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
