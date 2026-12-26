<?php

namespace Kirby\Cms;

use Closure;
use Kirby\Exception\DuplicateException;
use Kirby\Filesystem\F;
use Kirby\Toolkit\Locale;
use Kirby\Toolkit\Str;

/**
 * A collection of all defined site languages
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 *
 * @extends Collection<Language>
 */
class Languages extends Collection
{
	/**
	 * All registered languages methods
	 *
	 * @var array<string, Closure>
	 */
	public static array $methods = [];

	/**
	 * Creates a new collection with the given language objects
	 *
	 * @param array<Language> $objects
	 * @param null $parent
	 * @throws DuplicateException If more than one language is the default
	 */
	public function __construct(
		array $objects = [],
		$parent = null
	) {
		$defaults = array_filter(
			$objects,
			fn ($language) => $language->isDefault() === true
		);

		if (count($defaults) > 1) {
			throw new DuplicateException(
				message: 'You cannot have multiple default languages. Please check your language config files.'
			);
		}

		parent::__construct($objects, null);
	}

	/**
	 * Returns all language codes as array
	 *
	 * @return list<string>
	 */
	public function codes(): array
	{
		return App::instance()->multilang() === true ? $this->keys() : ['default'];
	}

	/**
	 * Creates a new language with the given props
	 *
	 * @param array<string, mixed> $props
	 */
	public function create(array $props): Language
	{
		return Language::create($props);
	}

	/**
	 * Returns the default language
	 */
	public function default(): Language|null
	{
		return $this->findBy('isDefault', true) ?? $this->first();
	}

	/**
	 * Provides a collection of installed languages, even
	 * if in single-language mode. In single-language mode
	 * `Language::single()` is used to create the default language
	 *
	 * @unstable
	 */
	public static function ensure(): static
	{
		$kirby = App::instance();

		if ($kirby->multilang() === true) {
			return $kirby->languages();
		}

		return new static([Language::single()]);
	}

	/**
	 * Returns the language with the locale as code or else
	 * the first related one (e.g. `sv` for `sv_SE`)
	 * @since 6.1.0
	 */
	public function findByLocale(string $locale): Language|null
	{
		$related = fn (Language $language) =>
			Locale::language($language->code()) === Locale::language($locale);

		return
			$this->findByKey($locale) ??
			$this->findByKey(str_replace('_', '-', $locale)) ??
			$this->filter($related)->first();
	}

	/**
	 * Returns the language whose URL path prefix
	 * matches the given path
	 */
	public function findByPath(string|null $path): Language|null
	{
		foreach ($this->data as $language) {
			$prefix = $language->path();

			if ($prefix === '') {
				continue;
			}

			if (
				$path === $prefix ||
				Str::startsWith($path ?? '', $prefix . '/') === true
			) {
				return $language;
			}
		}

		return null;
	}

	/**
	 * Load all languages from the languages directory
	 * and convert them to a collection
	 */
	public static function load(): static
	{
		$languages = [];
		$files     = glob(App::instance()->root('languages') . '/*.php');

		foreach ($files as $file) {
			$props = F::load($file, allowOutput: false);

			if (is_array($props) === true) {
				// inject the language code from the filename
				// if it does not exist
				$props['code'] ??= F::name($file);

				$languages[] = new Language($props);
			}
		}

		return new static($languages);
	}
}
