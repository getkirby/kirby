<?php

namespace Kirby\Form;

use Kirby\Exception\InvalidArgumentException;
use Kirby\Form\Field\ValueField;
use Kirby\Toolkit\V;

/**
 * Often used validation rules for fields
 *
 * @copyright Bastian Allgeier
 * @license   https://opensource.org/licenses/MIT
 */
class Validations
{
	/**
	 * Validates if the field value is boolean
	 *
	 * @throws InvalidArgumentException
	 */
	public static function boolean(ValueField $field, mixed $value): void
	{
		if (
			$field->isEmptyValue($value) === false &&
			is_bool($value) === false
		) {
			throw new InvalidArgumentException(
				key: 'validation.boolean'
			);
		}
	}

	/**
	 * Validates if the field value is valid date
	 *
	 * @throws InvalidArgumentException
	 */
	public static function date(ValueField $field, mixed $value): void
	{
		if (
			$field->isEmptyValue($value) === false &&
			V::date($value) !== true
		) {
			throw new InvalidArgumentException(
				message: V::message('date', $value)
			);
		}
	}

	/**
	 * Validates if the field value is valid email
	 *
	 * @throws InvalidArgumentException
	 */
	public static function email(ValueField $field, mixed $value): void
	{
		if (
			$field->isEmptyValue($value) === false &&
			V::email($value) === false
		) {
			throw new InvalidArgumentException(
				message: V::message('email', $value)
			);
		}
	}

	/**
	 * Validates if the field value is maximum
	 *
	 * @throws InvalidArgumentException
	 */
	public static function max(ValueField $field, mixed $value): void
	{
		if (
			$field->isEmptyValue($value) === false &&
			method_exists($field, 'max') === true &&
			$field->max() !== null &&
			V::max($value, $field->max()) === false
		) {
			throw new InvalidArgumentException(
				message: V::message('max', $value, $field->max())
			);
		}
	}

	/**
	 * Validates if the field value is max length
	 *
	 * @throws InvalidArgumentException
	 */
	public static function maxlength(ValueField $field, mixed $value): void
	{
		if (
			$field->isEmptyValue($value) === false &&
			method_exists($field, 'maxlength') === true &&
			$field->maxlength() !== null &&
			V::maxLength($value, $field->maxlength()) === false
		) {
			throw new InvalidArgumentException(
				message: V::message('maxlength', $value, $field->maxlength())
			);
		}
	}

	/**
	 * Validates if the field value is minimum
	 *
	 * @throws InvalidArgumentException
	 */
	public static function min(ValueField $field, mixed $value): void
	{
		if (
			$field->isEmptyValue($value) === false &&
			method_exists($field, 'min') === true &&
			$field->min() !== null &&
			V::min($value, $field->min()) === false
		) {
			throw new InvalidArgumentException(
				message: V::message('min', $value, $field->min())
			);
		}
	}

	/**
	 * Validates if the field value is min length
	 *
	 * @throws InvalidArgumentException
	 */
	public static function minlength(ValueField $field, mixed $value): void
	{
		if (
			$field->isEmptyValue($value) === false &&
			method_exists($field, 'minlength') === true &&
			$field->minlength() !== null &&
			V::minLength($value, $field->minlength()) === false
		) {
			throw new InvalidArgumentException(
				message: V::message('minlength', $value, $field->minlength())
			);
		}
	}

	/**
	 * Validates if the field value is in defined options
	 *
	 * @throws InvalidArgumentException
	 */
	public static function option(ValueField $field, mixed $value): void
	{
		if (
			$field->isEmptyValue($value) === false &&
			method_exists($field, 'options') === true &&
			method_exists($field, 'hasOptionValue') === true
		) {
			if ($field->hasOptionValue($value) !== true) {
				throw new InvalidArgumentException(
					key: 'validation.option'
				);
			}
		}
	}

	/**
	 * Validates if the field values is in defined options
	 *
	 * @throws InvalidArgumentException
	 */
	public static function options(ValueField $field, mixed $value): void
	{
		if (
			$field->isEmptyValue($value) === false &&
			method_exists($field, 'options') === true &&
			method_exists($field, 'hasOptionValue') === true
		) {
			foreach ($value as $val) {
				if ($field->hasOptionValue($val) === false) {
					throw new InvalidArgumentException(
						key: 'validation.option'
					);
				}
			}
		}
	}

	/**
	 * Validates if the field value matches defined pattern
	 *
	 * @throws InvalidArgumentException
	 */
	public static function pattern(ValueField $field, mixed $value): void
	{
		if (
			$field->isEmptyValue($value) === false &&
			method_exists($field, 'pattern') === true &&
			($pattern = $field->pattern())
		) {
			// ensure that that pattern needs to match the whole
			// input value from start to end, not just a partial match
			// https://developer.mozilla.org/en-US/docs/Web/HTML/Attributes/pattern#overview
			$pattern = '^(?:' . $pattern . ')$';

			// escape unescaped slashes (preceded by an even number
			// of backslashes), which would otherwise end the regex early
			$pattern = preg_replace('/(?<!\\\\)((?:\\\\\\\\)*)\//', '$1\/', $pattern);

			// unlike `\d`/`\w`, the browser's `\s` matches Unicode spaces,
			// which `(*UTF)` alone doesn't
			$pattern = preg_replace(
				['/(?<!\\\\)((?:\\\\\\\\)*)\\\\s/', '/(?<!\\\\)((?:\\\\\\\\)*)\\\\S/'],
				['$1\p{Xsp}', '$1\P{Xsp}'],
				$pattern
			);

			// match by characters, not bytes, like the browser does;
			// `(*UTF)` over `u` keeps `\d`/`\w` ASCII, but skips the UTF-8 check
			if (
				mb_check_encoding((string)$value, 'UTF-8') === false ||
				V::match($value, '/(*UTF)' . $pattern . '/i') === false
			) {
				throw new InvalidArgumentException(
					message: V::message('match')
				);
			}
		}
	}

	/**
	 * Validates if the field value is required
	 *
	 * @throws InvalidArgumentException
	 */
	public static function required(ValueField $field, mixed $value): void
	{
		if (
			method_exists($field, 'isRequired') === true &&
			$field->isRequired() === true &&
			$field->isEmptyValue($value) === true
		) {
			throw new InvalidArgumentException(
				key: 'validation.required'
			);
		}
	}

	/**
	 * Validates if the field value is valid time
	 *
	 * @throws InvalidArgumentException
	 */
	public static function time(ValueField $field, mixed $value): void
	{
		if (
			$field->isEmptyValue($value) === false &&
			V::time($value) !== true
		) {
			throw new InvalidArgumentException(
				message: V::message('time', $value)
			);
		}
	}

	/**
	 * Validates if the field value is valid url
	 *
	 * @throws InvalidArgumentException
	 */
	public static function url(ValueField $field, mixed $value): void
	{
		if (
			$field->isEmptyValue($value) === false &&
			V::url($value) === false
		) {
			throw new InvalidArgumentException(
				message: V::message('url', $value)
			);
		}
	}
}
