<?php

namespace Kirby\Form\Field;

use Kirby\Data\Data;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Form\Form;
use Kirby\Form\Interface\ProvidesNestedForm;
use Kirby\Form\Mixin\EmptyState;
use Kirby\Form\Mixin\Max;
use Kirby\Form\Mixin\Min;
use Kirby\Form\Mixin\Sortable;
use Kirby\Reflection\Attributes\Prop;
use Kirby\Toolkit\A;
use Kirby\Toolkit\BlockCollectionAccess;

/**
 * Allows editors to add a list of entries,
 * which all use the same type of field
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     5.0.0
 */
class EntriesField extends InputField implements ProvidesNestedForm
{
	use EmptyState;
	use Max;
	use Min;
	use Sortable;

	/**
	 * Field options for the field to be used and repeated.
	 * Supported field types are `color`, `date`, `email`, `number`, `select`,
	 * `slug`, `tel`, `text`, `time`, `url`.
	 */
	#[Prop(getter: 'fieldProps')]
	protected array|string $field = ['type' => 'text'];
	protected Form|null $form = null;
	protected array $value = [];

	public function canStore(mixed $value): bool
	{
		// plain text would be decoded as a single entry
		if (is_string($value) === true && str_starts_with($value, '- ') === false) {
			return false;
		}

		return parent::canStore($value);
	}

	/**
	 * Returns the props of the field that is
	 * used and repeated for each entry
	 *
	 * @return array<string, mixed>
	 * @throws InvalidArgumentException If the field type is not supported
	 */
	public function field(): array
	{
		$props = $this->field;

		if (is_string($props) === true) {
			$props = ['type' => $props];
		}

		if (in_array($props['type'], $this->supports(), true) === false) {
			throw new InvalidArgumentException(
				key: 'entries.supports',
				data: ['type' => $props['type']]
			);
		}

		// remove the unsupported props from the entry field
		unset($props['counter'], $props['label']);

		return $props;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function fieldProps(): array
	{
		$form = $this->form()->reset()->fill(defaults: true);

		return [
			...$form->fields()->first()->toArray(),
			'default' => A::first($form->toFormValues())
		];
	}

	#[BlockCollectionAccess]
	public function fill(mixed $value): static
	{
		return parent::fill(
			value: Data::decode($value ?? '', 'yaml')
		);
	}

	public function form(): Form
	{
		return $this->form ??= new Form(
			fields: [$this->field()],
			model:  $this->model()
		);
	}

	/**
	 * Returns the field types that can be used for the entries
	 *
	 * @return list<string>
	 */
	public function supports(): array
	{
		return [
			'color',
			'date',
			'email',
			'number',
			'select',
			'slug',
			'tel',
			'text',
			'time',
			'url'
		];
	}

	/**
	 * @return array
	 */
	public function toFormValue(): mixed
	{
		$form  = $this->form();
		$value = parent::toFormValue();

		return A::map(
			$value,
			fn ($value) => A::first(
				$form->reset()->fill(input: [$value])->toFormValues()
			)
		);
	}

	/**
	 * @return array
	 */
	public function toStoredValue(): mixed
	{
		$form  = $this->form();
		$value = parent::toStoredValue();

		return A::map(
			$value,
			fn ($value) => A::first(
				$form->reset()->submit(input: [$value])->toStoredValues()
			)
		);
	}

	public function validations(): array
	{
		return [
			'entries' => function ($value): void {
				if ($this->min && count($value) < $this->min) {
					throw new InvalidArgumentException(
						key: match ($this->min) {
							1       => 'entries.min.singular',
							default => 'entries.min.plural'
						},
						data: ['min' => $this->min]
					);
				}

				if ($this->max && count($value) > $this->max) {
					throw new InvalidArgumentException(
						key: match ($this->max) {
							1       => 'entries.max.singular',
							default => 'entries.max.plural'
						},
						data: ['max' => $this->max]
					);
				}

				$form = $this->form();

				foreach ($value as $index => $val) {
					$form->reset()->submit(input: [$val]);

					foreach ($form->fields() as $field) {
						$errors = $field->errors();

						if ($errors !== []) {
							throw new InvalidArgumentException(
								key: 'entries.validation',
								data: [
									'field' => $this->label(),
									'index' => $index + 1
								]
							);
						}
					}
				}
			}
		];
	}
}
