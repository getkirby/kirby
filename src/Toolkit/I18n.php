<?php

namespace Kirby\Toolkit;

use Closure;
use NumberFormatter;

/**
 * Localization class, roughly inspired by VueI18n
 *
 * @copyright Bastian Allgeier
 * @license   https://opensource.org/licenses/MIT
 */
class I18n
{
	/**
	 * The fallback locale or a list of fallback locales
	 *
	 * @var string|array<string>|Closure|null
	 */
	public static string|array|Closure|null $fallback = ['en'];

	/**
	 * Custom loader function
	 */
	public static Closure|null $load = null;

	/**
	 * Current locale
	 */
	public static string|Closure|null $locale = 'en';

	/**
	 * All registered translations
	 *
	 * @var array<string, array<string, mixed>>
	 */
	public static array $translations = [];

	/**
	 * Cache of `NumberFormatter` objects by locale
	 *
	 * @var array<string, NumberFormatter>
	 */
	protected static array $decimalsFormatters = [];

	/**
	 * Returns (and creates) a decimal number formatter for a given locale
	 */
	protected static function decimalNumberFormatter(
		string $locale
	): NumberFormatter|null {
		if ($formatter = static::$decimalsFormatters[$locale] ?? null) {
			return $formatter;
		}

		if (
			extension_loaded('intl') !== true ||
			class_exists('NumberFormatter') !== true
		) {
			return null; // @codeCoverageIgnore
		}

		return static::$decimalsFormatters[$locale] = new NumberFormatter($locale, NumberFormatter::DECIMAL);
	}

	/**
	 * Returns the entry for the key or `null`
	 * if it is missing or an empty string
	 *
	 * @since 5.6.1
	 */
	protected static function entry(
		array|string|null $values,
		string $key
	): mixed {
		if (is_array($values) === false) {
			return null;
		}

		$value = $values[$key] ?? null;

		if ($value === '') {
			return null;
		}

		return $value;
	}

	/**
	 * Returns the list of fallback locales
	 *
	 * @return array<string>
	 */
	public static function fallbacks(): array
	{
		if (static::$fallback instanceof Closure) {
			static::$fallback = (static::$fallback)();
		}

		if (is_array(static::$fallback) === true) {
			return static::$fallback;
		}

		if (is_string(static::$fallback) === true) {
			return [static::$fallback];
		}

		return static::$fallback = ['en'];
	}

	/**
	 * Returns singular or plural depending on the given number
	 *
	 * @param $none If true, 'none' will be returned if the count is 0
	 * @return 'none'|'singular'|'plural'
	 */
	public static function form(int $count, bool $none = false): string
	{
		if ($none === true && $count === 0) {
			return 'none';
		}

		return match ($count) {
			1       => 'singular',
			default => 'plural'
		};
	}

	/**
	 * Formats a number
	 */
	public static function formatNumber(
		int|float $number,
		string|null $locale = null
	): string {
		$locale  ??= static::locale();
		$formatter = static::decimalNumberFormatter($locale);
		$number    = $formatter?->format($number) ?? $number;
		return (string)$number;
	}

	/**
	 * Returns the current locale code
	 */
	public static function locale(): string
	{
		if (static::$locale instanceof Closure) {
			static::$locale = (static::$locale)();
		}

		if (is_string(static::$locale) === true) {
			return static::$locale;
		}

		return static::$locale = 'en';
	}

	/**
	 * Translate by key and then replace
	 * placeholders in the text
	 *
	 * @param $fallback Fallback text or, if it is an array, the replacements
	 */
	public static function template(
		string $key,
		string|array|null $fallback = null,
		array|null $replace = null,
		string|null $locale = null
	): string {
		if (is_array($fallback) === true) {
			$replace  = $fallback;
			$fallback = null;
		}

		$template = static::translate($key, $fallback, $locale);

		return Str::template($template, $replace ?? [], ['fallback' => '-']);
	}

	/**
	 * Translates either a given i18n key from global translations
	 * or chooses correct entry from array of translations
	 * according to the currently set locale
	 */
	public static function translate(
		string|array|null $key,
		string|array|null $fallback = null,
		string|null $locale = null
	): string|array|Closure|null {
		$locale ??= static::locale();

		// There are two main use cases that we will treat separately:
		// (1) with a string representing an i18n key to be looked up
		// (2) an array with entries per locale
		//
		// Both with various ways of handling fallbacks, provided
		// explicitly via the parameter and/or from global defaults.

		// (1) string $key: look up i18n string from global translations
		if (is_string($key) === true) {
			$result = static::entry(static::translation($locale), $key);

			if ($result !== null) {
				return $result;
			}

			// prefer any direct provided $fallback
			// over further fallback alternatives
			if ($fallback !== null) {
				if (is_array($fallback) === true) {
					return static::translate($fallback, null, $locale);
				}

				return $fallback;
			}

			// last resort: try using the fallback locales
			foreach (static::fallbacks() as $code) {
				// skip locale if we have already tried to save performance
				if ($code === $locale) {
					continue;
				}

				$result = static::entry(static::translation($code), $key);

				if ($result !== null) {
					return $result;
				}
			}

			return null;
		}

		// --------
		// (2) array|null $key with entries per locale

		// language code, e.g. `es` for `es_ES` locale
		$language = Locale::language($locale) ?? $locale;

		// site language notation, e.g. `pt-br` for `pt_BR` locale
		$code = strtolower(str_replace('_', '-', $locale));

		// try entry for long and short locale
		$result =
			static::entry($key, $locale) ??
			static::entry($key, $code) ??
			static::entry($key, $language);

		if ($result !== null) {
			return $result;
		}

		// if the array as a global wildcard entry,
		// use this one as i18n key and try to resolve
		// this via part (1) of this method
		$wildcard = static::entry($key, '*');

		if ($wildcard !== null) {
			$result = static::translate($wildcard, $wildcard, $locale);

			if ($result !== null) {
				return $result;
			}
		}

		// if the $fallback parameter is an array, we can assume
		// that it's also an array with entries per locale:
		// check with long and short locale if we find a matching entry
		$result =
			static::entry($fallback, $locale) ??
			static::entry($fallback, $code) ??
			static::entry($fallback, $language);

		if ($result !== null) {
			return $result;
		}

		// all options for long/short actual locale have been exhausted,
		// revert to the list of fallback locales and try with each of them
		foreach (static::fallbacks() as $code) {
			// first on the original input, then on the fallback
			$result =
				static::entry($key, $code) ??
				static::entry($fallback, $code);

			if ($result !== null) {
				return $result;
			}
		}

		// if a string was provided as fallback, use that one
		if (is_string($fallback) === true) {
			return $fallback;
		}

		// otherwise the first array element of the input
		// or the first array element of the fallback
		if (is_array($key) === true && $key !== []) {
			return reset($key);
		}

		if (is_array($fallback) === true && $fallback !== []) {
			return reset($fallback);
		}

		return null;
	}

	/**
	 * Translates amounts
	 *
	 * Translation definition options:
	 * - Translation is a simple string: `{{ count }}` gets replaced in the template
	 * - Translation is an array with a value for each count: Chooses the correct template and
	 *   replaces `{{ count }}` in the template; if no specific template for the input count is
	 *   defined, the template that is defined last in the translation array is used
	 * - Translation is a callback with a `$count` argument: Returns the callback return value
	 *
	 * @param $formatNumber If set to `false`, the count is not formatted
	 */
	public static function translateCount(
		string $key,
		int $count,
		string|null $locale = null,
		bool $formatNumber = true
	) {
		$locale    ??= static::locale();
		$translation = static::translate($key, null, $locale);

		if ($translation === null) {
			return null;
		}

		if ($translation instanceof Closure) {
			return $translation($count);
		}

		$message = match (true) {
			is_string($translation) === true     => $translation,
			isset($translation[$count]) === true => $translation[$count],
			default                              => end($translation)
		};

		return Str::template($message, [
			'count' => match ($formatNumber) {
				true  => static::formatNumber($count, $locale),
				false => $count
			}
		]);
	}

	/**
	 * Returns the current or any other translation
	 * by locale. If the translation does not exist
	 * yet, the loader will try to load it, if defined.
	 *
	 * @return array<string, mixed>
	 */
	public static function translation(string|null $locale = null): array
	{
		$locale ??= static::locale();

		if (isset(static::$translations[$locale]) === true) {
			return static::$translations[$locale];
		}

		if (static::$load instanceof Closure) {
			return static::$translations[$locale] = (static::$load)($locale);
		}

		// try to use language code, e.g. `es` when locale is `es_ES`
		return static::$translations[Locale::language($locale) ?? $locale] ?? [];
	}

	/**
	 * Returns all loaded or defined translations
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function translations(): array
	{
		return static::$translations;
	}
}
