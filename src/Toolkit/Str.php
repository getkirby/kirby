<?php

namespace Kirby\Toolkit;

use Closure;
use DateTime;
use Exception;
use IntlDateFormatter;
use Kirby\Cms\App;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Query\Query;
use Throwable;

/**
 * The String class provides a set
 * of handy methods for string
 * handling and manipulation.
 *
 * @copyright Bastian Allgeier
 * @license   https://opensource.org/licenses/MIT
 */
class Str
{
	/**
	 * Ascii translation table
	 */
	public static array $ascii = [
		'°|₀' => '0',
		'¹|₁' => '1',
		'²|₂' => '2',
		'³|₃' => '3',
		'⁴|₄' => '4',
		'⁵|₅' => '5',
		'⁶|₆' => '6',
		'⁷|₇' => '7',
		'⁸|₈' => '8',
		'⁹|₉' => '9',
		'À|Á|Â|Ã|Å|Ǻ|Ā|Ă|Ą|Ǎ|Ä|A' => 'A',
		'à|á|â|ã|å|ǻ|ā|ă|ą|ǎ|ª|æ|ǽ|ä|a|а' => 'a',
		'Б' => 'B',
		'б' => 'b',
		'Ç|Ć|Ĉ|Ċ|Č|Ц' => 'C',
		'ç|ć|ĉ|ċ|č|ц' => 'c',
		'Ð|Ď|Đ' => 'Dj',
		'ð|ď|đ' => 'dj',
		'Д' => 'D',
		'д' => 'd',
		'È|É|Ê|Ë|Ē|Ĕ|Ė|Ę|Ě|Е|Ё|Э' => 'E',
		'è|é|ê|ë|ē|ĕ|ė|ę|ě|е|ё|э' => 'e',
		'Ф' => 'F',
		'ƒ|ф' => 'f',
		'Ĝ|Ğ|Ġ|Ģ|Г' => 'G',
		'ĝ|ğ|ġ|ģ|г' => 'g',
		'Ĥ|Ħ|Х' => 'H',
		'ĥ|ħ|х' => 'h',
		'Ì|Í|Î|Ï|Ĩ|Ī|Ĭ|Ǐ|Į|İ|И' => 'I',
		'ì|í|î|ï|ĩ|ī|ĭ|ǐ|į|ı|и|i̇' => 'i',
		'Ĵ|Й' => 'J',
		'ĵ|й' => 'j',
		'Ķ|К' => 'K',
		'ķ|к' => 'k',
		'Ĺ|Ļ|Ľ|Ŀ|Ł|Л' => 'L',
		'ĺ|ļ|ľ|ŀ|ł|л' => 'l',
		'М' => 'M',
		'м' => 'm',
		'Ñ|Ń|Ņ|Ň|Н' => 'N',
		'ñ|ń|ņ|ň|ŉ|н' => 'n',
		'Ò|Ó|Ô|Õ|Ō|Ŏ|Ǒ|Ő|Ơ|Ø|Ǿ|Ö|O' => 'O',
		'ò|ó|ô|õ|ō|ŏ|ǒ|ő|ơ|ø|ǿ|º|ö|o|о' => 'o',
		'П' => 'P',
		'п' => 'p',
		'Ŕ|Ŗ|Ř|Р' => 'R',
		'ŕ|ŗ|ř|р' => 'r',
		'Ś|Ŝ|Ş|Ș|Š|С' => 'S',
		'ś|ŝ|ş|ș|š|ſ|с' => 's',
		'Ţ|Ț|Ť|Ŧ|Т' => 'T',
		'ţ|ț|ť|ŧ|т' => 't',
		'Ù|Ú|Û|Ũ|Ū|Ŭ|Ů|Ű|Ų|Ư|Ǔ|Ǖ|Ǘ|Ǚ|Ǜ|У|Ü|U' => 'U',
		'ù|ú|û|ũ|ū|ŭ|ů|ű|ų|ư|ǔ|ǖ|ǘ|ǚ|ǜ|у|ü|u' => 'u',
		'В' => 'V',
		'в' => 'v',
		'Ý|Ÿ|Ŷ|Ы' => 'Y',
		'ý|ÿ|ŷ|ы' => 'y',
		'Ŵ' => 'W',
		'ŵ' => 'w',
		'Ź|Ż|Ž|З' => 'Z',
		'ź|ż|ž|з' => 'z',
		'Æ|Ǽ' => 'AE',
		'ß' => 'ss',
		'Ĳ' => 'IJ',
		'ĳ' => 'ij',
		'Œ' => 'OE',
		'Ч' => 'Ch',
		'ч' => 'ch',
		'Ю' => 'Ju',
		'ю' => 'ju',
		'Я' => 'Ja',
		'я' => 'ja',
		'Ш' => 'Sh',
		'ш' => 'sh',
		'Щ' => 'Shch',
		'щ' => 'shch',
		'Ж' => 'Zh',
		'ж' => 'zh',
	];

	/**
	 * Default settings for class methods
	 */
	public static array $defaults = [
		'slug' => [
			'separator' => '-',
			'allowed'   => 'a-z0-9'
		]
	];

	/**
	 * Language translation table
	 */
	public static array $language = [];

	/**
	 * Parse accepted values and their quality from an
	 * accept string like an Accept or Accept-Language header
	 */
	public static function accepted(string $input): array
	{
		$items = [];

		// check each type in the Accept header
		foreach (static::split($input, ',') as $item) {
			$parts   = static::split($item, ';');
			$value   = A::first($parts); // $parts now only contains params
			$quality = 1;

			// skip items without a value, e.g. a lone `;`
			if ($value === null) {
				continue;
			}

			// check for the q param ("quality" of the type)
			foreach ($parts as $param) {
				$param = static::split($param, '=');

				if (A::get($param, 0) === 'q' && isset($param[1]) === true) {
					$quality = $param[1];
				}
			}

			$items[$quality][] = $value;
		}

		krsort($items);

		$result = [];

		foreach ($items as $quality => $values) {
			foreach ($values as $value) {
				$result[] = [
					'quality' => (float)$quality,
					'value'   => $value
				];
			}
		}

		return $result;
	}

	/**
	 * Returns the rest of the string after the given substring or character
	 *
	 * @param non-empty-string $needle
	 */
	public static function after(
		string $string,
		string $needle,
		bool $caseInsensitive = false
	): string {
		$position = static::position($string, $needle, $caseInsensitive);

		if ($position === false) {
			return '';
		}

		return static::substr($string, $position + static::length($needle));
	}

	/**
	 * Removes the given substring or character
	 * only from the start of the string
	 * @since 3.7.0
	 */
	public static function afterStart(
		string $string,
		string $needle,
		bool $caseInsensitive = false
	): string {
		if ($needle === '') {
			return $string;
		}

		if (static::startsWith($string, $needle, $caseInsensitive) === true) {
			return static::substr($string, static::length($needle));
		}

		return $string;
	}

	/**
	 * Convert a string to 7-bit ASCII.
	 */
	public static function ascii(string $string, bool $language = true): string
	{
		static $ascii = null;
		static $strtr = [];

		if ($language === true) {
			$string = str_replace(
				array_keys(static::$language),
				array_values(static::$language),
				$string
			);
		}

		// fast-path: nothing to change if string is already 7-bit ASCII
		if (preg_match('/[^\x09\x0A\x0D\x20-\x7E]/', $string) === 0) {
			return $string;
		}

		// (re)build the flat strtr lookup map when static::$ascii changed
		if ($ascii !== static::$ascii) {
			$ascii = static::$ascii;
			$strtr = [];

			foreach ($ascii as $group => $replacement) {
				// remove legacy '/.../' delimiters
				$group = trim($group, '/');

				foreach (explode('|', $group) as $char) {
					if ($char !== '') {
						$strtr[$char] = $replacement;
					}
				}
			}
		}

		$string = strtr($string, $strtr);

		return preg_replace('/[^\x09\x0A\x0D\x20-\x7E]/', '', $string) ?? $string;
	}

	/**
	 * Returns the beginning of a string before the given substring or character
	 *
	 * @param non-empty-string $needle
	 */
	public static function before(
		string $string,
		string $needle,
		bool $caseInsensitive = false
	): string {
		$position = static::position($string, $needle, $caseInsensitive);

		if ($position === false) {
			return '';
		}

		return static::substr($string, 0, $position);
	}

	/**
	 * Removes the given substring or character only from the end of the string
	 * @since 3.7.0
	 */
	public static function beforeEnd(
		string $string,
		string $needle,
		bool $caseInsensitive = false
	): string {
		if ($needle === '') {
			return $string;
		}

		if (static::endsWith($string, $needle, $caseInsensitive) === true) {
			return static::substr($string, 0, -static::length($needle));
		}

		return $string;
	}

	/**
	 * Returns everything between two strings from the first occurrence of a given string
	 *
	 * @param non-empty-string $start
	 * @param non-empty-string $end
	 */
	public static function between(
		string $string,
		string $start,
		string $end
	): string {
		return static::before(static::after($string, $start), $end);
	}

	/**
	 * Converts a string to camel case
	 *
	 * @param $value The string to convert
	 */
	public static function camel(string|null $value): string
	{
		return mb_lcfirst(static::studly($value));
	}

	/**
	 * Converts a camel-case string to kebab-case
	 * @since 4.0.0
	 *
	 * @param $value The string to convert
	 */
	public static function camelToKebab(string|null $value): string
	{
		$value = preg_replace('!([a-z0-9])([A-Z])!', '$1-$2', $value ?? '');
		return static::lower($value);
	}

	/**
	 * Checks if a str contains another string
	 */
	public static function contains(
		string|null $string,
		string $needle,
		bool $caseInsensitive = false
	): bool {
		if ($needle === '') {
			return true;
		}

		$string ??= '';

		return $caseInsensitive === true
			? stripos($string, $needle) !== false
			: strpos($string, $needle) !== false;
	}

	/**
	 * Converts a string to a different encoding
	 *
	 * @throws InvalidArgumentException when conversion failed
	 */
	public static function convert(
		string $string,
		string $targetEncoding,
		string|null $sourceEncoding = null
	): string {
		$sourceEncoding ??= static::encoding($string);

		if (strtolower($sourceEncoding) === strtolower($targetEncoding)) {
			return $string;
		}

		$result = @iconv($sourceEncoding, $targetEncoding, $string);

		if ($result === false) {
			throw new InvalidArgumentException(
				message: 'Could not convert string "' . $string . '" from "' . $sourceEncoding . '" to "' . $targetEncoding . '"'
			);
		}

		return $result;
	}

	/**
	 * Convert timestamp to date string
	 * according to locale settings
	 *
	 * @param 'date'|'intl'|'strftime'|null $handler Date handler, `null` for the configured one
	 * @return ($format is null ? int : string|false)
	 */
	public static function date(
		int|null $time,
		string|IntlDateFormatter|null $format = null,
		string|null $handler = null
	): string|int|false {
		$time ??= time();

		if (is_null($format) === true) {
			return $time;
		}

		if ($format instanceof IntlDateFormatter) {
			return $format->format($time);
		}

		// automatically determine the handler from global configuration
		// if an app instance is already running; otherwise fall back to
		// `date` for backwards-compatibility
		if ($handler === null) {
			$handler = App::instance(lazy: true)?->option('date.handler') ?? 'date';
		}

		if ($handler === 'intl') {
			$datetime = new DateTime();
			$datetime->setTimestamp($time);
			return IntlDateFormatter::formatObject($datetime, $format);
		}

		// handle `strftime` to be able
		// to suppress deprecation warning
		// TODO: remove strftime support for PHP 9.0
		if ($handler === 'strftime') {
			// make sure timezone is set correctly
			date_default_timezone_get();

			return @strftime($format, $time);
		}

		return $handler($format, $time);
	}

	/**
	 * Encode a string (used for email addresses)
	 */
	public static function encode(string $string): string
	{
		$encoded = '';

		// pre-split into characters once
		foreach (mb_str_split($string, 1, 'UTF-8') as $char) {
			$char     = mb_convert_encoding($char, 'UCS-4BE', 'UTF-8');
			[, $code] = unpack('N', $char);
			$encoded .= match (random_int(1, 2)) {
				1 => '&#' . $code . ';',
				2 => '&#x' . dechex($code) . ';'
			};
		}

		return $encoded;
	}

	/**
	 * Tries to detect the string encoding
	 *
	 * @return non-empty-string
	 */
	public static function encoding(string $string): string
	{
		return mb_detect_encoding(
			$string,
			'UTF-8, ISO-8859-1, windows-1251',
			true
		) ?: 'UTF-8';
	}

	/**
	 * Checks if a string ends with the passed needle
	 */
	public static function endsWith(
		string|null $string,
		string $needle,
		bool $caseInsensitive = false
	): bool {
		if ($needle === '') {
			return true;
		}

		if ($caseInsensitive === false) {
			return str_ends_with($string ?? '', $needle);
		}

		$probe  = static::substr($string, -static::length($needle));
		$probe  = static::lower($probe);
		$needle = static::lower($needle);

		return $needle === $probe;
	}

	/**
	 * Escape string for context specific output
	 * @since 3.7.0
	 *
	 * @param $string Untrusted data
	 * @param 'html'|'attr'|'js'|'css'|'url'|'xml' $context Location of output
	 */
	public static function esc(
		string $string,
		string $context = 'html'
	): string {
		if (method_exists(Escape::class, $context) === true) {
			return Escape::$context($string);
		}

		return $string;
	}

	/**
	 * Creates an excerpt of a string
	 * It removes all html tags first and then cuts the string
	 * according to the specified number of chars.
	 *
	 * @param $chars The final number of characters the string should have
	 * @param $strip True: remove the HTML tags from the string first
	 * @param $rep The element, which should be added if the string is too long
	 */
	public static function excerpt(
		string $string,
		int $chars = 140,
		bool $strip = true,
		string $rep = ' …'
	): string {
		if ($strip === true) {
			// ensure that opening tags are preceded by a space, so that
			// when tags are skipped we can be sure that words stay separate
			// but only if there's a word character directly before it
			$string = preg_replace('#(\w)<([^/][^>]*)>#', '${1} <${2}>', $string);

			// add space after closing tag if there's a word character directly after it
			$string = preg_replace('#</([^>]+)>(\w)#', '</${1}> ${2}', $string);

			$string = strip_tags($string);
		}

		$string = str_replace(PHP_EOL, ' ', trim($string));
		$string = preg_replace('![ ]{2,}!', ' ', $string) ?? $string;

		if ($chars === 0) {
			return $string;
		}

		if (static::length($string) <= $chars) {
			return $string;
		}

		// shorten the string to the specified number of characters,
		// but make sure to not cut off in the middle of a word
		$excerpt = static::substr($string, 0, $chars);
		$cutoff  = mb_strrpos($excerpt, ' ');

		if ($cutoff !== false) {
			$excerpt = static::substr($string, 0, $cutoff);
		}

		return $excerpt . $rep;
	}

	/**
	 * Convert the value to a float with a decimal
	 * point, no matter what the locale setting is
	 *
	 * @return numeric-string|null
	 */
	public static function float(string|int|float|null $value): string|null
	{
		$value ??= '';
		$value   = str_replace(',', '.', (string)$value);

		if (is_numeric($value) === false) {
			return null;
		}

		// Convert exponential to decimal, 1e-8 as 0.00000001
		if (str_contains(strtolower($value), 'e') === true) {
			$value = rtrim(sprintf('%.16f', (float)$value), '0');
		}

		$decimal = strrchr($value, '.');
		$decimal = match ($decimal) {
			false   => 0,
			default => strlen($decimal) - 1
		};

		return number_format((float)$value, $decimal, '.', '');
	}

	/**
	 * Returns the rest of the string starting from the given character
	 *
	 * @param non-empty-string $needle
	 */
	public static function from(
		string $string,
		string $needle,
		bool $caseInsensitive = false
	): string {
		$position = static::position($string, $needle, $caseInsensitive);

		if ($position === false) {
			return '';
		}

		return static::substr($string, $position);
	}

	/**
	 * Adds `-1` to a string or increments the ending number
	 * to allow `-2`, `-3`, etc.
	 * @since 3.7.0
	 *
	 * @param $first Starting number
	 * @return non-empty-string
	 */
	public static function increment(
		string $string,
		string $separator = '-',
		int $first = 1
	): string {
		preg_match('/(.+)' . preg_quote($separator, '/') . '([0-9]+)$/', $string, $matches);

		if (isset($matches[2]) === true) {
			return $matches[1] . $separator . ((int)$matches[2] + 1);
		}

		return $string . $separator . $first;
	}

	/**
	 * Convert a string to kebab case.
	 */
	public static function kebab(string|null $value): string
	{
		return static::snake($value, '-');
	}

	/**
	 * Convert a kebab case string to camel case.
	 */
	public static function kebabToCamel(string|null $value): string
	{
		$value = mb_scrub($value ?? '');
		$value = preg_replace_callback(
			'/-(.)/u',
			fn ($matches) => mb_strtoupper($matches[1]),
			$value
		) ?? $value;

		return mb_ucfirst($value);
	}

	/**
	 * Converts keys or ids into human-readable labels by
	 * normalizing punctuation, splitting camel- or kebab-case,
	 * and title-casing the result.
	 *
	 * Example: `workEmailAddress` will turn into `Work email address`
	 *
	 * @since 5.2.0
	 */
	public static function label(string $value): string
	{
		$value = str_replace(['_', '-', '.'], ' ', $value);

		// add a space before every uppercase character by matching
		// all characters that are not Unicode lowercase or numbers
		$value = preg_replace_callback('/[^\p{Ll}\p{Nd}]/u', fn ($match) => ' ' . $match[0], $value) ?? $value;

		// add a space before every first number
		$value = preg_replace('/([^\d])(\d)/', '$1 $2', $value);

		$value = preg_replace('/[\s]{2,}+/', ' ', $value);
		$value = trim($value);
		$value = static::lower($value);

		return mb_ucfirst($value);
	}

	/**
	 * A UTF-8 safe version of strlen()
	 *
	 * @return non-negative-int
	 */
	public static function length(string|null $string): int
	{
		return mb_strlen($string ?? '', 'UTF-8');
	}

	/**
	 * A UTF-8 safe version of strtolower()
	 */
	public static function lower(string|null $string): string
	{
		return mb_strtolower($string ?? '', 'UTF-8');
	}

	/**
	 * Trims away a fixed sequence at the beginning of the string.
	 * For character list trimming, use PHP's native `ltrim()` function.
	 *
	 * ```php
	 * Str::ltrim('abababaC', 'ab'); // 'aC'
	 * ```
	 */
	public static function ltrim(
		string $string,
		string $trim = ' '
	): string {
		if ($trim === '') {
			return $string;
		}

		$length = strlen($trim);
		$offset = 0;

		// no regex, as long runs of the trim string
		// would exceed the PCRE backtrack limit
		while (substr($string, $offset, $length) === $trim) {
			$offset += $length;
		}

		return substr($string, $offset);
	}

	/**
	 * Match string against a regular expression and return matches
	 *
	 * @param $flags Optional flags for PHP `preg_match()`
	 * @return ($flags is 0 ? non-empty-array<string|int, string> : non-empty-array<string|int, mixed>)|null
	 */
	public static function match(
		string $string,
		string $pattern,
		int $flags = 0,
		int $offset = 0
	): array|null {
		$result = preg_match($pattern, $string, $matches, $flags, $offset);
		return match ($result) {
			1       => $matches,
			default => null
		};
	}

	/**
	 * Match string against a regular expression and return all matches
	 *
	 * @param $flags Optional flags for PHP `preg_match_all()`
	 * @return ($flags is 0 ? non-empty-array<string|int, non-empty-list<string>> : non-empty-array<string|int, mixed>)|null
	 */
	public static function matchAll(
		string $string,
		string $pattern,
		int $flags = 0,
		int $offset = 0
	): array|null {
		$result = preg_match_all($pattern, $string, $matches, $flags, $offset);
		return match ($result > 0) {
			true  => $matches,
			false => null
		};
	}

	/**
	 * Check whether a string matches a regular expression
	 *
	 * @param $flags Optional flags for PHP `preg_match()`
	 */
	public static function matches(
		string $string,
		string $pattern,
		int $flags = 0,
		int $offset = 0
	): bool {
		return static::match($string, $pattern, $flags, $offset) !== null;
	}

	/**
	 * Get a character pool with various possible combinations
	 *
	 * @param string|array<string> $type
	 * @return ($array is true ? list<string> : string)
	 */
	public static function pool(
		string|array $type,
		bool $array = true
	): string|array {
		if (is_array($type) === true) {
			$pool = [];

			foreach ($type as $t) {
				$pool = [...$pool, ...static::pool($t)];
			}
		} else {
			$pool = match (strtolower($type)) {
				'alphalower' => range('a', 'z'),
				'alphaupper' => range('A', 'Z'),
				'alpha'      => static::pool(['alphaLower', 'alphaUpper']),
				'num'        => str_split('0123456789'),
				'alphanum'   => static::pool(['alpha', 'num']),
				'base32'     => [...static::pool('alphaUpper'), ...str_split('234567')],
				'base32hex'  => [...static::pool('num'), ...range('A', 'V')],
				default      => []
			};
		}

		return $array ? $pool : implode('', $pool);
	}

	/**
	 * Returns the position of a needle in a string
	 * if it can be found
	 *
	 * @return non-negative-int|false
	 * @throws InvalidArgumentException for empty $needle
	 */
	public static function position(
		string|null $string,
		string $needle,
		bool $caseInsensitive = false
	): int|false {
		if ($needle === '') {
			throw new InvalidArgumentException(
				message: 'The needle must not be empty'
			);
		}

		if ($caseInsensitive === true) {
			$string = static::lower($string);
			$needle = static::lower($needle);
		}

		return mb_strpos($string ?? '', $needle, 0, 'UTF-8');
	}

	/**
	 * Runs a string query.
	 * Check out the Query class for more information.
	 *
	 * @param array<string, mixed> $data
	 */
	public static function query(string $query, array $data = [])
	{
		return Query::factory($query)->resolve($data);
	}

	/**
	 * Generates a random string that may be used for cryptographic purposes
	 *
	 * @param $type Pool type (type of allowed characters)
	 */
	public static function random(
		int|null $length = null,
		string $type = 'alphaNum'
	): string|false {
		$length ??= random_int(5, 10);
		$pool     = static::pool($type, false);

		// catch invalid pools
		if (!$pool) {
			// TODO: throw here to make problem and return type clearer
			return false;
		}

		// regex that matches all characters
		// *not* in the pool of allowed characters
		$regex = '/[^' . $pool . ']/';

		$result    = '';
		$remaining = $length;

		while ($remaining > 0) {
			$bytes      = random_bytes($remaining);
			$allowed    = preg_replace($regex, '', base64_encode($bytes));
			$chunk      = substr($allowed, 0, $remaining);
			$result    .= $chunk;
			$remaining -= strlen($chunk);
		}

		return $result;
	}

	/**
	 * Replaces all or some occurrences of the search string with the replacement string
	 * Extension of the str_replace() function in PHP with an additional $limit parameter
	 *
	 * @param $string String being replaced on (haystack); can be an array of multiple subject strings
	 * @param string|array<string>|Collection $search
	 * @param string|array<string>|Collection $replace
	 * @param int|array<int> $limit Maximum replacements for each search value, `-1` for no limit
	 * @return ($string is array ? array : string)
	 */
	public static function replace(
		string|array|Collection $string,
		string|array|Collection $search,
		string|array|Collection $replace,
		int|array $limit = -1
	): string|array {
		if ($string instanceof Collection) {
			$string = $string->toArray();
		}

		if ($search instanceof Collection) {
			$search  = $search->toArray();
		}

		if ($replace instanceof Collection) {
			$replace = $replace->toArray();
		}

		// without a limit we might as well use the built-in function
		if ($limit === -1) {
			return str_replace($search, $replace, $string);
		}

		if ($limit === 0) {
			return $string;
		}

		if (is_array($string) === true) {
			$result = [];

			foreach ($string as $s) {
				$result[] = static::replace($s, $search, $replace, $limit);
			}

			return $result;
		}

		// we don't use an associative array because otherwise you couldn't
		// replace the same string with different replacements
		$replacements = static::replacements($search, $replace, $limit);

		return static::replaceReplacements($string, $replacements);
	}

	/**
	 * Generates a replacement array out of dynamic input data
	 * Used for Str::replace()
	 *
	 * @param string|array<string> $search
	 * @param string|array<string> $replace
	 * @param int|array<int> $limit Maximum replacements for each search value, `-1` for no limit
	 * @return list<array{search: string, replace: string, limit: int}>
	 */
	public static function replacements(
		string|array $search,
		string|array $replace,
		int|array $limit
	): array {
		if (is_array($search) === true) {
			$replacements = [];

			foreach ($search as $i => $s) {
				if (is_array($replace) === true) {
					// replace with an empty string if
					// no replacement string was defined for this index;
					// behavior is identical to official PHP str_replace()
					$r = $replace[$i] ?? '';
				}

				if (is_array($limit) === true) {
					// don't apply a limit if no limit
					// was defined for this index
					$l = $limit[$i] ?? -1;
				}

				$replacements[] = [
					'search'  => $s,
					'replace' => $r ?? $replace,
					'limit'   => $l ?? $limit
				];
			}

			return $replacements;
		}

		if (is_string($replace) === true && is_int($limit) === true) {
			return [compact('search', 'replace', 'limit')];
		}

		throw new InvalidArgumentException(
			message: 'Invalid combination of $search, $replace and $limit params.'
		);
	}

	/**
	 * Takes a replacement array and processes the replacements
	 * Used for Str::replace()
	 *
	 * @param list<array{search: string, replace: string, limit: int}> $replacements
	 */
	public static function replaceReplacements(
		string $string,
		array $replacements
	): string {
		// replace in the order of the replacements
		// behavior is identical to the official PHP str_replace()
		foreach ($replacements as $replacement) {
			if (is_int($replacement['limit']) === false) {
				throw new Exception(
					message: 'Invalid limit "' . $replacement['limit'] . '".'
				);
			}

			if ($replacement['limit'] === -1) {
				// no limit, we don't need our special replacement routine
				$string = str_replace(
					$replacement['search'],
					$replacement['replace'],
					$string
				);
				continue;
			}

			if ($replacement['limit'] > 0) {
				$position = -1;

				for ($i = 0; $i < $replacement['limit']; $i++) {
					$position = strpos(
						$string,
						$replacement['search'],
						$position + 1
					);

					if (is_int($position) === true) {
						$string = substr_replace(
							$string,
							$replacement['replace'],
							$position,
							strlen($replacement['search'])
						);
						// adapt $position to the now changed offset
						$position = $position + strlen($replacement['replace']) - strlen($replacement['search']);
					} else {
						break;
					}
				}
			}
		}

		return $string;
	}

	/**
	 * Trims away a fixed sequence at the end of the string.
	 * For character list trimming, use PHP's native `rtrim()` function.
	 *
	 * ```php
	 * Str::rtrim('Cabababa', 'ba'); // 'Ca'
	 * ```
	 */
	public static function rtrim(
		string $string,
		string $trim = ' '
	): string {
		if ($trim === '') {
			return $string;
		}

		$length = strlen($trim);
		$end    = strlen($string);

		// no regex, as long runs of the trim string
		// would exceed the PCRE backtrack limit
		while (
			$end >= $length &&
			substr($string, $end - $length, $length) === $trim
		) {
			$end -= $length;
		}

		return substr($string, 0, $end);
	}

	/**
	 * Replaces placeholders in string with values from the data array
	 * and escapes HTML in the results in `{{ }}` placeholders
	 * while leaving HTML special characters untouched in `{< >}` placeholders
	 *
	 * Options:
	 * - `fallback`: if a token does not have any matches
	 * - `callback`: to handle each matching result (escaping is applied
	 *   after the callback); receives the result as a string, the query,
	 *   the data and the raw result
	 *
	 * @since 3.6.0
	 *
	 * @param array<string, mixed> $data Placeholders as keys and replacements as values; supports query syntax
	 * @param array{fallback?: string|null, callback?: Closure|null} $options
	 * @return string The filled-in and partially escaped string
	 */
	public static function safeTemplate(
		string|null $string,
		array $data = [],
		array $options = []
	): string {
		$fallback = $options['fallback'] ?? null;
		$callback = $options['callback'] ?? null;

		if ($callback instanceof Closure === false) {
			$callback = null;
		}

		$hasUnescaped = str_contains($string ?? '', '{<');

		$string = static::template($string, $data, [
			'start'    => '{{',
			'end'      => '}}',
			'callback' => function ($result, $query, $data, $value) use ($callback) {
				if ($callback !== null) {
					$result = $callback($result, $query, $data, $value);
				}

				return Escape::html($result);
			},
			'fallback' => $fallback
		]);

		if ($hasUnescaped === true) {
			$string = static::template($string, $data, [
				'start'    => '{<',
				'end'      => '>}',
				'callback' => $callback,
				'fallback' => $fallback
			]);
		}

		return $string;
	}

	/**
	 * Shortens a string and adds an ellipsis if the string is too long
	 *
	 * ```php
	 * echo Str::short('This is a very, very, very long string', 10);
	 * // output: This is a…
	 *
	 * echo Str::short('This is a very, very, very long string', 10, '####');
	 * // output: This i####
	 * ```
	 *
	 * @param $length Final number of characters the string
	 *               (excl. appendix) should have
	 * @param $appendix The element, which should be added if the
	 *                 string is too long
	 */
	public static function short(
		string|null $string,
		int $length = 0,
		string $appendix = '…'
	): string {
		if ($string === null) {
			return '';
		}

		if ($length === 0) {
			return $string;
		}

		if (static::length($string) <= $length) {
			return $string;
		}

		return static::substr($string, 0, $length) . $appendix;
	}

	/**
	 * Calculates the similarity between two strings with multibyte support
	 * @since 3.5.2
	 *
	 * @author Based on the work of Antal Áron
	 * @copyright Original Copyright (c) 2017, Antal Áron
	 * @license https://github.com/antalaron/mb-similar-text/blob/master/LICENSE MIT License
	 *
	 * @return array{matches: non-negative-int, percent: float}
	 */
	public static function similarity(
		string $first,
		string $second,
		bool $caseInsensitive = false
	): array {
		if ($caseInsensitive === true) {
			$first  = static::lower($first);
			$second = static::lower($second);
		}

		if ($first === $second) {
			$length = static::length($first);

			return [
				'matches' => $length,
				'percent' => $length > 0 ? 100.0 : 0.0,
			];
		}

		// ASCII fast path: native similar_text() is bit-identical to the
		// recursive scan below for inputs without multibyte characters
		if (
			mb_check_encoding($first, 'ASCII') === true &&
			mb_check_encoding($second, 'ASCII') === true
		) {
			$matches = similar_text($first, $second, $percent);
			return compact('matches', 'percent');
		}

		// split once up front so we can recursively compare characters
		return static::similarityFromChars(
			first:  mb_str_split($first, 1, 'UTF-8'),
			second: mb_str_split($second, 1, 'UTF-8')
		);
	}

	/**
	 * Calculates the similarity between two character arrays
	 * @since 5.5.0
	 *
	 * @param list<string> $first
	 * @param list<string> $second
	 * @return array{matches: non-negative-int, percent: float}
	 */
	protected static function similarityFromChars(
		array $first,
		array $second
	): array {
		$matches = 0;
		$percent = 0.0;
		$len1 = count($first);
		$len2 = count($second);

		if ($len1 + $len2 > 0) {
			$pos1 = $pos2 = $max = 0;

			// find the longest common substring by checking every
			// (p, q) start pair and extending forward while chars match
			for ($p = 0; $p < $len1; ++$p) {
				for ($q = 0; $q < $len2; ++$q) {
					for (
						$l = 0;
						($p + $l < $len1) && ($q + $l < $len2) &&
						$first[$p + $l] === $second[$q + $l];
						++$l
					) {
						// nothing to do
					}

					if ($l > $max) {
						$max  = $l;
						$pos1 = $p;
						$pos2 = $q;
					}
				}
			}

			$matches = $max;

			if ($matches) {
				// recurse on the segments left of the longest match
				if ($pos1 && $pos2) {
					$similarity = static::similarityFromChars(
						first:  array_slice($first, 0, $pos1),
						second: array_slice($second, 0, $pos2)
					);

					$matches += $similarity['matches'];
				}

				// recurse on the segments right of the longest match
				if (($pos1 + $max < $len1) && ($pos2 + $max < $len2)) {
					$similarity = static::similarityFromChars(
						first:  array_slice($first, $pos1 + $max),
						second: array_slice($second, $pos2 + $max)
					);

					$matches += $similarity['matches'];
				}
			}

			$percent = ($matches * 200.0) / ($len1 + $len2);
		}

		return compact('matches', 'percent');
	}

	/**
	 * Convert a string to a safe version to be used in a URL
	 *
	 * @param $separator To be used instead of space and
	 *                  other non-word characters.
	 * @param $allowed List of all allowed characters (regex)
	 * @param non-negative-int|false $maxlength
	 * @param $language Whether to apply the language-specific rules
	 */
	public static function slug(
		string|null $string,
		string|null $separator = null,
		string|null $allowed = null,
		int|false $maxlength = 128,
		bool $language = true
	): string {
		$separator ??= static::$defaults['slug']['separator'];
		$allowed   ??= static::$defaults['slug']['allowed'];

		$string = trim($string ?? '');
		$string = static::lower($string);
		$string = static::ascii(
			string: $string,
			language: $language
		);

		$string = preg_replace(
			'![^' . $allowed . ']!i',
			$separator,
			$string
		);

		if (strlen($separator) > 0) {
			$string = preg_replace(
				'![' . preg_quote($separator) . ']{2,}!',
				$separator,
				$string
			);
		}

		// replace slashes with dashes
		$string = str_replace('/', $separator, $string);

		// trim leading non-word-chars
		$string = preg_replace('!^[^a-z0-9]+!', '', $string) ?? $string;

		// cut the string after the given maxlength
		if ($maxlength !== false) {
			$string = static::short($string, $maxlength, '');
		}

		// after the cut, so that it can't leave a trailing separator
		$string = preg_replace('![^a-z0-9]+$!', '', $string) ?? $string;

		return $string;
	}

	/**
	 * Convert a string to snake case.
	 */
	public static function snake(
		string|null $value,
		string $delimiter = '_'
	): string {
		$value ??= '';

		if (ctype_lower($value) === false) {
			$value = ucwords($value);
			$value = preg_replace('/\s+/u', '', $value) ?? $value;
			$value = preg_replace('/(.)(?=[A-Z])/u', '$1' . $delimiter, $value) ?? $value;
			$value = static::lower($value);
		}
		return $value;
	}

	/**
	 * Better alternative for explode()
	 * It takes care of removing empty values
	 * and it has a built-in way to skip values
	 * which are too short.
	 *
	 * @param non-empty-string $separator
	 * @param $length The min length of values.
	 * @return ($string is array ? array : list<non-empty-string>)
	 */
	public static function split(
		string|array|null $string,
		string $separator = ',',
		int $length = 1
	): array {
		if (is_array($string) === true) {
			return $string;
		}

		$parts = explode($separator, (string)$string);
		$out   = [];

		foreach ($parts as $p) {
			$p   = trim($p);
			$len = static::length($p);

			if ($len > 0 && $len >= $length) {
				$out[] = $p;
			}
		}

		return $out;
	}

	/**
	 * Checks if a string starts with the passed needle
	 */
	public static function startsWith(
		string|null $string,
		string $needle,
		bool $caseInsensitive = false
	): bool {
		if ($needle === '') {
			return true;
		}

		if ($caseInsensitive === false) {
			return str_starts_with($string ?? '', $needle);
		}

		$probe  = static::substr($string, 0, static::length($needle));
		$probe  = static::lower($probe);
		$needle = static::lower($needle);

		return $needle === $probe;
	}

	/**
	 * Converts a string to studly caps case
	 * @since 3.7.0
	 *
	 * @param $value The string to convert
	 */
	public static function studly(string|null $value): string
	{
		$value = str_replace(['-', '_'], ' ', $value ?? '');
		$words = array_map(mb_ucfirst(...), explode(' ', $value));
		return implode('', $words);
	}

	/**
	 * A UTF-8 safe version of substr()
	 */
	public static function substr(
		string|null $string,
		int $start = 0,
		int|null $length = null
	): string {
		return mb_substr($string ?? '', $start, $length, 'UTF-8');
	}

	/**
	 * Replaces placeholders in string with values from the data array
	 *
	 * Options:
	 * - `fallback`: if a token does not have any matches
	 * - `callback`: to handle each matching result; receives the result
	 *   as a string, the query, the data and the raw result
	 * - `start`: start placeholder
	 * - `end`: end placeholder
	 *
	 * ```php
	 * echo Str::template('From {{ b }} to {{ a }}', ['a' => 'there', 'b' => 'here']);
	 * // output: From here to there
	 * ```
	 *
	 * @param array<string, mixed> $data Placeholders as keys and replacements as values; supports query syntax
	 * @param array{fallback?: string|null, callback?: Closure|null, start?: string, end?: string} $options
	 */
	public static function template(
		string|null $string,
		array $data = [],
		array $options = []
	): string {
		$start    = $options['start'] ?? '(?:{{|{<|{)';
		$end      = $options['end'] ?? '(?:}}|>}|})';
		$fallback = $options['fallback'] ?? null;
		$callback = $options['callback'] ?? null;

		if ($callback instanceof Closure === false) {
			$callback = null;
		}

		$string ??= '';

		// the string stays unchanged if a long line after an
		// opening brace exceeds the PCRE backtrack limit
		return preg_replace_callback(
			'!' . $start . '(.*?)' . $end . '!',
			function (array $match) use ($data, $fallback, $callback) {
				$query = trim($match[1]);

				// empty placeholders like `{}` are no queries
				if ($query === '') {
					return $match[0];
				}

				try {
					$result = Query::factory($query)->resolve($data);
				} catch (Throwable) {
					$result = null;
				}

				$result ??= $fallback;

				// callback on result if given, with the raw result
				// on top, so that values that look the same once
				// cast to a string can still be told apart
				if ($callback !== null) {
					$callback = $callback((string)$result, $query, $data, $result);

					if ($result !== null || $callback !== '') {
						// the empty string came just from string casting,
						// keep the null value and ignore the callback result
						$result = $callback;
					}
				}

				// without a result, keep the original placeholder
				return $result ?? $match[0];
			},
			$string
		) ?? $string;
	}

	/**
	 * Converts a filesize string with shortcuts
	 * like M, G or K to an integer value.
	 * Fractional sizes are supported (e.g. `1.5G` returns 1.5 GiB).
	 */
	public static function toBytes(string $size): int
	{
		$size = trim($size);
		$last = strtolower($size[strlen($size) - 1] ?? '');
		$size = (float)$size;

		$size *= match ($last) {
			'g'     => 1024 * 1024 * 1024,
			'm'     => 1024 * 1024,
			'k'     => 1024,
			default => 1
		};

		return (int)$size;
	}

	/**
	 * Convert the string to the given type
	 *
	 * @param $type Type name or a value of the target type
	 */
	public static function toType($string, $type)
	{
		if (is_string($type) === false) {
			$type = gettype($type);
		}

		return match ($type) {
			'array'           => (array)$string,
			'bool', 'boolean' => filter_var($string, FILTER_VALIDATE_BOOLEAN),
			'double', 'float' => (float)$string,
			'int', 'integer'  => (int)$string,
			default           => (string)$string
		};
	}

	/**
	 * Trims away a fixed sequence at the beginning and end of the string.
	 * For character list trimming, use PHP's native `trim()` function.
	 *
	 * ```php
	 * Str::trim('ababaCbabab', 'ab'); // 'aCb'
	 * ```
	 */
	public static function trim(
		string $string,
		string $trim = ' '
	): string {
		$string = static::ltrim($string, $trim);
		$string = static::rtrim($string, $trim);
		return $string;
	}

	/**
	 * A UTF-8 safe version of ucfirst()
	 * @deprecated 6.1.0 Use `mb_ucfirst()` instead
	 */
	public static function ucfirst(string|null $string): string
	{
		$first = static::substr($string, 0, 1);
		$rest  = static::substr($string, 1);
		return static::upper($first) . $rest;
	}

	/**
	 * A UTF-8 safe version of ucwords()
	 */
	public static function ucwords(string|null $string): string
	{
		return mb_convert_case($string ?? '', MB_CASE_TITLE, 'UTF-8');
	}

	/**
	 * Removes all html tags and encoded chars from a string
	 *
	 * ```php
	 * echo Str::unhtml('some &uuml;ber <em>crazy</em> stuff');
	 * // output: some über crazy stuff
	 * ```
	 */
	public static function unhtml(string|null $string): string
	{
		return Html::decode($string);
	}

	/**
	 * Returns the beginning of a string until the given character
	 *
	 * @param non-empty-string $needle
	 */
	public static function until(
		string $string,
		string $needle,
		bool $caseInsensitive = false
	): string {
		$position = static::position($string, $needle, $caseInsensitive);

		if ($position === false) {
			return '';
		}

		return static::substr($string, 0, $position + static::length($needle));
	}

	/**
	 * A UTF-8 safe version of strtoupper()
	 */
	public static function upper(string|null $string): string
	{
		return mb_strtoupper($string ?? '', 'UTF-8');
	}

	/**
	 * Creates a compliant v4 UUID
	 * Taken from: https://github.com/symfony/polyfill
	 * @since 3.7.0
	 *
	 * @return non-empty-string
	 */
	public static function uuid(): string
	{
		$uuid = bin2hex(random_bytes(16));

		return sprintf(
			'%08s-%04s-4%03s-%04x-%012s',
			// 32 bits for "time_low"
			substr($uuid, 0, 8),
			// 16 bits for "time_mid"
			substr($uuid, 8, 4),
			// 16 bits for "time_hi_and_version",
			// four most significant bits holds version number 4
			substr($uuid, 13, 3),
			// 16 bits:
			// * 8 bits for "clk_seq_hi_res",
			// * 8 bits for "clk_seq_low",
			// two most significant bits holds zero and one for variant DCE1.1
			hexdec(substr($uuid, 16, 4)) & 0x3fff | 0x8000,
			// 48 bits for "node"
			substr($uuid, 20, 12)
		);
	}

	/**
	 * The widont function makes sure that there are no
	 * typographical widows at the end of a paragraph –
	 * that's a single word in the last line
	 *
	 * In HTML, tags stay untouched and every
	 * paragraph (block element) is handled
	 */
	public static function widont(string|null $string): string
	{
		$string ??= '';
		$tags     = [];

		// Mask tags (and raw placeholder characters): inline tags
		// become part of a word (\x01), all others end a paragraph (\x02)
		$masked = preg_replace_callback(
			'/<!--.*?-->|<\/?([a-z][a-z0-9-]*)[^"\'>]*(?:(?:"[^"]*"|\'[^\']*\')[^"\'>]*)*>|[\x01\x02]/is',
			function ($matches) use (&$tags) {
				$tags[] = $matches[0];
				$inline = in_array(strtolower($matches[1] ?? ''), Html::$inlineList, true);
				return $inline === true ? "\x01" : "\x02";
			},
			$string
		);

		if ($masked === null) {
			return $string; // @codeCoverageIgnore
		}

		// Replace space between last word and punctuation
		$masked = preg_replace_callback(
			'/([^\s\x02])\s(\x01*[^\s\x01\x02]\x01*)(?=\s*+(?:\x02|$))/u',
			fn ($matches) => $matches[1] . '&nbsp;' . $matches[2],
			$masked
		) ?? $masked;

		// Replace space between last two words
		$masked = preg_replace_callback('/(?<=[^\s\x02])(\s)([^\s\x02]++)(?=\s*+(?:\x02|$))/u', function ($matches) {
			if (static::contains($matches[2], '-') === true) {
				$matches[2] = str_replace('-', '&#8209;', $matches[2]);
			}
			return '&nbsp;' . $matches[2];
		}, $masked) ?? $masked;

		// Restore tags in their original order
		$index = 0;

		return preg_replace_callback(
			'/[\x01\x02]/',
			function () use ($tags, &$index) {
				return $tags[$index++];
			},
			$masked
		) ?? $string;
	}

	/**
	 * Wraps the string with the given string(s)
	 * @since 3.7.0
	 *
	 * @param $after String to append (if different from `$before`)
	 */
	public static function wrap(
		string $string,
		string $before,
		string|null $after = null
	): string {
		return $before . $string . ($after ?? $before);
	}
}
