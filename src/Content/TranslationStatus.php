<?php

namespace Kirby\Content;

use Kirby\Cms\Language;
use Kirby\Cms\ModelWithContent;

/**
 * Compares a translation with the default language
 * to find out which fields have been translated
 * and how far the translation has progressed
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     6.1.0
 */
class TranslationStatus
{
	protected array|null $status = null;

	public function __construct(
		protected ModelWithContent $model,
		protected Version $version,
		protected Language $language
	) {
	}

	protected function compare(): array
	{
		if ($this->status !== null) {
			return $this->status;
		}

		$defaultValues = $this->values(
			language: 'default',
			empty: false
		);

		$status = [
			'default'      => $defaultValues,
			'translated'   => [],
			'untranslated' => []
		];

		if ($this->language->isDefault() === true) {
			$status['translated'] = $defaultValues;
			return $this->status = $status;
		}

		$currentValues = $this->values($this->language);

		foreach ($defaultValues as $key => $defaultValue) {
			$currentValue = $currentValues[$key] ?? null;

			if ($defaultValue !== $currentValue) {
				$status['translated'][$key] = $currentValue;
			} else {
				$status['untranslated'][$key] = $currentValue;
			}
		}

		return $this->status = $status;
	}

	public function isComplete(): bool
	{
		$status = $this->compare();
		return count($status['translated']) === count($status['default']);
	}

	public function isTranslated(string $field): bool
	{
		return array_key_exists($field, $this->translated()) === true;
	}

	public function progress(): float
	{
		$status     = $this->compare();
		$total      = count($status['default']);
		$translated = count($status['translated']);

		if ($total === 0) {
			return 100.0;
		}

		return 100 / $total * $translated;
	}

	public function translated(): array
	{
		return $this->compare()['translated'];
	}

	public function untranslated(): array
	{
		return $this->compare()['untranslated'];
	}

	/**
	 * Returns the form values of all translatable
	 * blueprint fields that store a value. Content keys
	 * without a matching field (e.g. `uuid` or `slug`)
	 * and fields with `translate: false` are ignored.
	 * With `$empty = false`, empty fields are ignored as well.
	 */
	protected function values(
		Language|string $language,
		bool $empty = true
	): array {
		return $this->version
			->translation($language)
			->fields()
			->filter(
				fn ($field) =>
					$field->hasValue() === true &&
					$field->translate() === true &&
					($empty === true || $field->isEmpty() === false)
			)
			->toArray(fn ($field) => $field->toFormValue());
	}
}
