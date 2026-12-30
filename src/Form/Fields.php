<?php

namespace Kirby\Form;

use Closure;
use Kirby\Cms\App;
use Kirby\Cms\Collection;
use Kirby\Cms\Language;
use Kirby\Cms\ModelWithContent;
use Kirby\Content\Field as ContentField;
use Kirby\Exception\FormValidationException;
use Kirby\Exception\NotFoundException;
use Kirby\Form\Interface\ProvidesAcceptedFileBlueprints;
use Kirby\Form\Interface\ProvidesAcceptedPageBlueprints;
use Kirby\Form\Interface\ProvidesNestedForm;
use Kirby\Toolkit\A;
use Kirby\Toolkit\Str;
use Throwable;

/**
 * A collection of Field objects
 *
 * @copyright Bastian Allgeier
 * @license   https://opensource.org/licenses/MIT
 *
 * @extends Collection<Field>
 */
class Fields extends Collection
{
	protected Language $language;
	protected ModelWithContent $model;

	/**
	 * Values for fields that don't exist in the form
	 *
	 * @var array<string, mixed>
	 */
	protected array $passthrough = [];

	public function __construct(
		array $fields = [],
		ModelWithContent|null $model = null,
		Language|string|null $language = null
	) {
		$this->model    = $model ?? App::instance()->site();
		$this->language = Language::ensure($language ?? 'current');

		foreach ($fields as $name => $field) {
			$this->__set($name, $field);
		}
	}

	public function __call(string $key, array $arguments)
	{
		if ($method = parent::__call($key, $arguments)) {
			return $method;
		}

		return $this->__get($key);
	}

	/**
	 * Internal setter for each object in the Collection.
	 * This takes care of validation and of setting
	 * the collection prop on each object correctly.
	 *
	 * @param Field|array<string, mixed> $field
	 */
	public function __set(string $name, $field): void
	{
		if (is_array($field) === true) {
			// use the array key as name if the name is not set
			$field['model'] ??= $this->model;
			$field['name']  ??= $name;

			// a field that fails to be created must not take down
			// the entire view. It is replaced by an error field.
			try {
				$class = Field::resolve($field['type'], $field['name']);
				$field = new $class(...[...$field, 'siblings' => $this]);
			} catch (Throwable $e) {
				$field = Field::error(
					name:     $field['name'],
					message:  $e->getMessage(),
					model:    $field['model'],
					siblings: $this
				);
			}
		}

		parent::__set($field->name(), $field);
	}

	/**
	 * Collects the accepted file blueprints of all fields
	 *
	 * @return list<string>
	 * @since 6.0.0
	 */
	public function acceptedFileBlueprints(): array
	{
		$blueprints = [];

		foreach ($this->data as $field) {
			if ($field instanceof ProvidesAcceptedFileBlueprints) {
				$blueprints = [...$blueprints, ...$field->acceptedFileBlueprints()];
			}

			// nested forms also accept what their fields accept
			if ($field instanceof ProvidesNestedForm) {
				$blueprints = [...$blueprints, ...$field->form()->fields()->acceptedFileBlueprints()];
			}
		}

		return $blueprints;
	}

	/**
	 * Collects the accepted page blueprints of all fields
	 *
	 * @return list<string>
	 * @since 6.0.0
	 */
	public function acceptedPageBlueprints(): array
	{
		$blueprints = [];

		foreach ($this->data as $field) {
			if ($field instanceof ProvidesAcceptedPageBlueprints) {
				$blueprints = [...$blueprints, ...$field->acceptedPageBlueprints()];
			}

			// nested forms also accept what their fields accept
			if ($field instanceof ProvidesNestedForm) {
				$blueprints = [...$blueprints, ...$field->form()->fields()->acceptedPageBlueprints()];
			}
		}

		return $blueprints;
	}

	/**
	 * Returns an array with the default value of each field
	 * that stores a value
	 *
	 * @since 5.0.0
	 *
	 * @return array<string, mixed>
	 */
	public function defaults(): array
	{
		return $this
			->filter('hasValue', true)
			->toArray(fn ($field) => $field->default());
	}

	/**
	 * An array of all found in all fields errors
	 *
	 * @return array<string, array{label: string, message: array<string, mixed>}>
	 */
	public function errors(): array
	{
		$errors = [];

		foreach ($this->data as $name => $field) {
			$fieldErrors = $field->errors();

			if ($fieldErrors !== []) {
				$errors[$name] = [
					'label'   => $field->label() ?? Str::label($field->name()),
					'message' => $fieldErrors
				];
			}
		}

		return $errors;
	}

	/**
	 * Get the field object by name
	 * and handle nested fields correctly
	 *
	 * @since 5.0.0
	 * @throws NotFoundException
	 */
	public function field(string $name): Field
	{
		if ($field = $this->findByKey($name)) {
			return $field;
		}

		throw new NotFoundException(
			message: 'The field could not be found'
		);
	}

	/**
	 * Sets the value for each field with a matching key in the input array
	 *
	 * @since 5.0.0
	 *
	 * @return $this
	 */
	public function fill(
		array $input = [],
		bool $passthrough = true,
		bool $defaults = false
	): static {
		if ($passthrough === true) {
			$this->passthrough($input);
		}

		foreach ($input as $name => $value) {
			if (!$field = $this->get($name)) {
				continue;
			}

			if ($field->hasValue() === false) {
				continue;
			}

			if ($value instanceof Closure) {
				$value = $value($field->toFormValue());
			}

			// unwrap content fields, e.g. from another model
			if ($value instanceof ContentField) {
				$value = $value->value();
			}

			$field->fill($value);
		}

		// fall back to the default value for each field
		// that is still empty after the input has been filled
		if ($defaults === true) {
			$this->fill(
				input: $this
					->filter(fn ($field) => $field->hasValue() === true && $field->isEmpty() === true)
					->toArray(fn ($field) => $field->default()),
				passthrough: false
			);
		}

		return $this;
	}

	/**
	 * Find a field by key/name
	 */
	public function findByKey(string $key): Field|null
	{
		if (str_contains($key, '+') === true) {
			return $this->findByKeyRecursive($key);
		}

		return parent::findByKey($key);
	}

	/**
	 * Find fields in nested forms recursively
	 */
	public function findByKeyRecursive(string $key): Field|null
	{
		$fields = $this;
		$names  = Str::split($key, '+');
		$index  = 0;
		$count  = count($names);
		$field  = null;

		foreach ($names as $name) {
			$index++;

			$field = $fields->get($name);

			// if the field cannot be found,
			// there's no point in going further
			if ($field === null) {
				return null;
			}

			// there are more parts in the key, but the search
			// can only continue for fields with a nested form
			if ($index < $count) {
				if ($field instanceof ProvidesNestedForm === false) {
					return null;
				}

				$fields = $field->form()->fields();
			}
		}

		return $field;
	}

	/**
	 * Creates a new Fields instance for the given model and language
	 *
	 * @since 5.0.0
	 */
	public static function for(
		ModelWithContent $model,
		Language|string|null $language = null
	): static {
		return new static(
			fields: $model->blueprint()->fields(),
			model: $model,
			language: $language,
		);
	}

	/**
	 * Whether a field lists child pages of the model,
	 * optionally only with the given blueprint
	 * @since 6.0.0
	 */
	public function hasPageBlueprint(string|null $blueprint = null): bool
	{
		foreach ($this->data as $field) {
			if (
				$field instanceof ProvidesAcceptedPageBlueprints &&
				$field->hasPageBlueprint($blueprint) === true
			) {
				return true;
			}

			// nested forms also list what their fields list
			if (
				$field instanceof ProvidesNestedForm &&
				$field->form()->fields()->hasPageBlueprint($blueprint) === true
			) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Returns the language of the fields
	 *
	 * @since 5.0.0
	 */
	public function language(): Language
	{
		return $this->language;
	}

	/**
	 * Adds values to the passthrough array
	 * which will be added to the form data
	 * if the field does not exist
	 *
	 * @since 5.0.0
	 *
	 * @return ($values is null ? array<string, mixed> : $this)
	 */
	public function passthrough(array|null $values = null): static|array
	{
		if ($values === null) {
			return $this->passthrough;
		}

		foreach ($values as $key => $value) {
			$key = strtolower($key);

			// don't passthrough values for existing fields that
			// store a value. Fields without a value (e.g. info fields
			// or converted sections) must not swallow content
			// that is stored under the same name
			if ($this->get($key)?->hasValue() === true) {
				continue;
			}

			if ($value instanceof Closure) {
				$value = $value($this->passthrough[$key] ?? null);
			}

			$this->passthrough[$key] = $value;
		}

		return $this;
	}

	/**
	 * Resets the value of each field
	 *
	 * @since 5.0.0
	 *
	 * @return $this
	 */
	public function reset(): static
	{
		$this->passthrough = [];

		foreach ($this->data as $field) {
			if ($field->hasValue() === true) {
				$field->reset();
			}
		}

		return $this;
	}

	/**
	 * Resolves the `when` conditions that don't refer to a field
	 * with a value. They always compare against an empty value,
	 * so the Panel only needs to check the remaining ones.
	 *
	 * @since 6.1.0
	 *
	 * @param array<string, mixed> $props
	 * @return array<string, mixed>
	 */
	protected function resolveWhen(Field $field, array $props): array
	{
		$siblings = $field->siblings();

		foreach ($props['when'] ?? [] as $name => $value) {
			if ($siblings->get($name)?->hasValue() === true) {
				continue;
			}

			unset($props['when'][$name]);

			if ($value !== '') {
				$props['hidden'] = true;
			}
		}

		if (($props['when'] ?? null) === []) {
			unset($props['when']);
		}

		return $props;
	}

	/**
	 * Sets the value for each field with a matching key in the input array
	 * but only if the field can be submitted (e.g. is translatable)
	 *
	 * @since 5.0.0
	 * @param $passthrough If true, values for undefined fields will be submitted
	 * @param $force If true, values for fields that cannot be submitted (e.g. untranslatable fields) will be submitted
	 * @return $this
	 */
	public function submit(
		array $input,
		bool $passthrough = true,
		bool $force = false
	): static {
		$language = $this->language();

		if ($passthrough === true) {
			$this->passthrough($input);
		}

		foreach ($input as $name => $value) {
			if (!$field = $this->get($name)) {
				continue;
			}

			if ($field->hasValue() === false) {
				continue;
			}

			if ($force === false && $field->isSubmittable($language) === false) {
				continue;
			}

			if ($value instanceof Closure) {
				$value = $value($field->toFormValue());
			}

			// unwrap content fields, e.g. from another model
			if ($value instanceof ContentField) {
				$value = $value->value();
			}

			// the field class might override this method
			// to handle submitted values differently
			$field->submit($value);
		}

		return $this;
	}

	/**
	 * Converts the fields collection to an
	 * array and also does that for every
	 * included field.
	 *
	 * @return array<string, mixed>
	 */
	public function toArray(Closure|null $map = null): array
	{
		return A::map($this->data, $map ?? fn ($field) => $field->toArray());
	}

	/**
	 * Returns an array with the form value of each field
	 * (e.g. used as data for Panel Vue components)
	 *
	 * @since 5.0.0
	 *
	 * @return array<string, mixed>
	 */
	public function toFormValues(): array
	{
		return $this->toValues(
			fn ($field) => $field->toFormValue(),
			fn ($field) => $field->hasValue()
		);
	}

	/**
	 * Returns an array with the props of each field
	 * for the frontend
	 *
	 * @since 5.0.0
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function toProps(bool $defaults = false): array
	{
		$props       = [];
		$language    = $this->language();
		$permissions = $this->model->guards()->isAvailable('update');

		foreach ($this->data as $name => $field) {
			$props[$name] = $this->resolveWhen($field, $field->toArray());

			// the field should be disabled in the form if the user
			// has no update permissions for the model or if the field
			// is not translatable into the current language
			if (
				$permissions === false ||
				$field->isTranslatable($language) === false
			) {
				$props[$name]['disabled'] = true;
			}

			// the value should not be included in the props
			// we pass on the values to the frontend via the model
			// view props to make them globally available for the view.
			unset($props[$name]['value']);

			if ($defaults === true && $field->hasValue() === true) {
				$props[$name]['default'] = $field->default();
			}
		}

		return $props;
	}

	/**
	 * Returns an array with the stored value of each field
	 * (e.g. used for saving to content storage)
	 *
	 * @since 5.0.0
	 *
	 * @return array<string, mixed>
	 */
	public function toStoredValues(): array
	{
		return $this->toValues(
			fn ($field) => $field->toStoredValue(),
			fn ($field) => $field->hasValue() === true && $field->isStorable($this->language()) === true
		);
	}

	/**
	 * Returns an array with the values of each field
	 * and adds passthrough values if they don't exist
	 * @unstable
	 *
	 * @return array<string, mixed>
	 */
	protected function toValues(Closure $method, Closure $filter): array
	{
		$values = $this->filter($filter)->toArray($method);

		foreach ($this->passthrough as $key => $value) {
			if (isset($values[$key]) === false) {
				$values[$key] = $value;
			}
		}

		return $values;
	}

	/**
	 * Checks for errors in all fields that store a value
	 * and throws an exception if there are any. Fields without
	 * a value (e.g. page and file lists) only report their
	 * errors for the publish gate and don't block saving.
	 *
	 * @since 5.0.0
	 * @throws FormValidationException
	 */
	public function validate(): void
	{
		$errors = $this->filter('hasValue', true)->errors();

		if ($errors !== []) {
			throw new FormValidationException(
				details: $errors
			);
		}
	}
}
