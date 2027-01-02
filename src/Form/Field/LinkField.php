<?php

namespace Kirby\Form\Field;

use Closure;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Reflection\Attributes\Prop;
use Kirby\Toolkit\Str;
use Kirby\Toolkit\V;

/**
 * Link field
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     6.0.0
 */
class LinkField extends InputField
{
	/**
	 * Link types that can be selected. Available types: `anchor`, `custom`, `email`, `file`, `page`, `tel`, `url`
	 */
	#[Prop]
	protected array $options = ['url', 'page', 'file', 'email', 'tel', 'anchor'];
	protected string $value = '';

	/**
	 * Returns the setup of all link types that can be selected
	 *
	 * @return array<string, array{detect: Closure, link: Closure, validate: Closure}>
	 */
	public function activeTypes(): array
	{
		return array_filter(
			$this->availableTypes(),
			fn (string $type) => in_array($type, $this->options(), true),
			ARRAY_FILTER_USE_KEY
		);
	}

	/**
	 * Returns the setup of all supported link types, each with
	 * a callback to detect, create and validate the link
	 *
	 * @return array<string, array{detect: Closure, link: Closure, validate: Closure}>
	 */
	public function availableTypes(): array
	{
		return [
			'anchor' => [
				'detect' => function (string $value): bool {
					return Str::startsWith($value, '#') === true;
				},
				'link' => function (string $value): string {
					return $value;
				},
				'validate' => function (string $value): bool {
					return Str::startsWith($value, '#') === true;
				},
			],
			'email' => [
				'detect' => function (string $value): bool {
					return Str::startsWith($value, 'mailto:') === true;
				},
				'link' => function (string $value): string {
					return str_replace('mailto:', '', $value);
				},
				'validate' => function (string $value): bool {
					return V::mailto('mailto:' . $value);
				},
			],
			'file' => [
				'detect' => function (string $value): bool {
					return Str::startsWith($value, 'file://') === true;
				},
				'link' => function (string $value): string {
					return $value;
				},
				'validate' => function (string $value): bool {
					return V::uuid($value, 'file');
				},
			],
			'page' => [
				'detect' => function (string $value): bool {
					return Str::startsWith($value, 'page://') === true;
				},
				'link' => function (string $value): string {
					return $value;
				},
				'validate' => function (string $value): bool {
					return V::uuid($value, 'page');
				},
			],
			'tel' => [
				'detect' => function (string $value): bool {
					return Str::startsWith($value, 'tel:') === true;
				},
				'link' => function (string $value): string {
					return str_replace('tel:', '', $value);
				},
				'validate' => function (string $value): bool {
					return V::tel($value);
				},
			],
			'url' => [
				'detect' => function (string $value): bool {
					return Str::startsWith($value, 'http://') === true || Str::startsWith($value, 'https://') === true;
				},
				'link' => function (string $value): string {
					return $value;
				},
				'validate' => function (string $value): bool {
					return V::url($value);
				},
			],

			// needs to come last
			'custom' => [
				'detect' => function (string $value): bool {
					return true;
				},
				'link' => function (string $value): string {
					return $value;
				},
				'validate' => function (): bool {
					return true;
				},
			]
		];
	}

	/**
	 * @return array<string>
	 * @throws InvalidArgumentException If a link type is not supported
	 */
	public function options(): array
	{
		$available   = array_keys($this->availableTypes());
		$unavailable = array_diff($this->options, $available);

		if ($unavailable !== []) {
			throw new InvalidArgumentException(
				key: 'field.link.options',
				data: ['options' => implode(', ', $unavailable)]
			);
		}

		return $this->options;
	}

	protected function validateOption(string|null $value): void
	{
		if (empty($value) === true) {
			return;
		}

		$detected = false;

		foreach ($this->activeTypes() as $type => $options) {
			if ($options['detect']($value) !== true) {
				continue;
			}

			$link     = $options['link']($value);
			$detected = true;

			if ($options['validate']($link) === false) {
				throw new InvalidArgumentException(
					key: match ($type) {
						'file', 'page' => 'validation.uuid',
						default        => 'validation.' . $type
					}
				);
			}
		}

		// none of the configured types has been detected
		if ($detected === false) {
			throw new InvalidArgumentException(
				key: 'validation.linkType'
			);
		}
	}

	public function validations(): array
	{
		return [
			'option' => fn ($value) => $this->validateOption($value)
		];
	}
}
