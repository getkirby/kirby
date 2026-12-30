<?php

namespace Kirby\Form\Field;

use Kirby\Api\Api;
use Kirby\Cms\Block;
use Kirby\Cms\Blocks as BlocksCollection;
use Kirby\Cms\Fieldset;
use Kirby\Cms\Fieldsets;
use Kirby\Data\Json;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Exception\NotFoundException;
use Kirby\Form\Form;
use Kirby\Form\Interface\ProvidesAcceptedFileBlueprints;
use Kirby\Form\Mixin\EmptyState;
use Kirby\Form\Mixin\Max;
use Kirby\Form\Mixin\Min;
use Kirby\Form\Mixin\Pretty;
use Kirby\Panel\Controller\Dialog\FieldDialogController;
use Kirby\Panel\Controller\Drawer\FieldDrawerController;
use Kirby\Reflection\Attributes\Prop;
use Kirby\Toolkit\BlockCollectionAccess;
use Kirby\Toolkit\Str;
use Throwable;

/**
 * Allows editors to add, arrange, and configure multiple block types in a single field
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */
class BlocksField extends InputField implements ProvidesAcceptedFileBlueprints
{
	use EmptyState;
	use Max;
	use Min;
	use Pretty;

	/**
	 * Defines the allowed block types in the blocks field. See below.
	 */
	#[Prop(computed: true, default: Fieldsets::DEFAULT)]
	protected array|null $fieldsets = null;

	/**
	 * Cache for the Fieldsets collection
	 */
	protected Fieldsets|null $fieldsetsCollection = null;

	/**
	 * Cache for all Form instances for each fieldset
	 *
	 * @var array<string, Form>
	 */
	protected array $forms;

	/**
	 * Group name to identify all block fields that can share blocks via drag & drop
	 */
	#[Prop]
	protected string $group = 'blocks';
	protected array $value = [];

	/**
	 * Collects the accepted file blueprints of all fieldsets
	 *
	 * @return list<string>
	 * @since 6.0.0
	 */
	public function acceptedFileBlueprints(): array
	{
		$blueprints = [];

		foreach ($this->fieldsets() as $fieldset) {
			$form       = $this->form($fieldset->fields());
			$blueprints = [...$blueprints, ...$form->fields()->acceptedFileBlueprints()];
		}

		return $blueprints;
	}

	public function api(): array
	{
		$field = $this;

		return [
			[
				'pattern' => 'uuid',
				'action'  => fn (): array => ['uuid' => Str::uuid()]
			],
			[
				'pattern' => 'paste',
				'method'  => 'POST',
				'action'  => function () use ($field): array {
					/** @var Api $api */
					$api    = $this;
					$value  = BlocksCollection::parse($api->request()->body()->string('html'));
					$blocks = BlocksCollection::factory($value);

					return $field->pasteBlocks($blocks->toArray());
				}
			],
			[
				'pattern' => 'fieldsets/(:any)',
				'method'  => 'GET',
				'action'  => function (
					string $fieldsetType
				) use ($field): array {
					$fields = $field->fields($fieldsetType);
					$form   = $field->form($fields);

					$form->fill(defaults: true);

					return Block::factory([
						'content' => $form->toFormValues(),
						'type'    => $fieldsetType
					])->toArray();
				}
			],
			[
				'pattern' => 'fieldsets/(:any)/fields/(:any)/(:all?)',
				'method'  => 'ALL',
				'action'  => function (
					string $fieldsetType,
					string $fieldName,
					string|null $path = null
				) use ($field) {
					/** @var Api $api */
					$api    = $this;
					$fields = $field->fields($fieldsetType);
					$field  = $field->form($fields)->field($fieldName);

					$fieldApi = $api->clone([
						'routes' => $field->api(),
						'data'   => [...$api->data(), 'field' => $field]
					]);

					return $fieldApi->call(
						$path,
						$api->request()->method(),
						$api->requestData()
					);
				}
			],
		];
	}

	/**
	 * @param 'toFormValues'|'toStoredValues' $to
	 * @return list<array>
	 */
	public function blocksToValues(
		array $blocks,
		string $to = 'toFormValues'
	): array {
		$result = [];

		foreach ($blocks as $block) {
			try {
				$form = $this->fieldsetForm($block['type']);
				$block['content'] = $form->reset()->fill(input: $block['content'])->$to();
				$block['id'] ??= Str::uuid();
			} catch (Throwable) {
				// skip invalid blocks
			} finally {
				$result[] = $block;
			}
		}

		return $result;
	}

	/**
	 * @return array|null
	 */
	public function default(): mixed
	{
		$default = $this->default;

		if (is_array($default) === false) {
			return null;
		}

		array_walk($default, function (&$block): void {
			$block['id'] ??= Str::uuid();
		});

		return $default;
	}

	public function dialogs(): array
	{
		return [
			[
				'pattern' => 'fieldsets/(:any)/fields/(:any)/(:all?)',
				'method'  => 'ALL',
				'action'  => function (
					string $fieldsetType,
					string $fieldName,
					string|null $path = null
				) {
					$fields = $this->fields($fieldsetType);
					$field  = $this->form($fields)->field($fieldName);
					return new FieldDialogController($field, $path);
				}
			],
		];
	}

	public function drawers(): array
	{
		return [
			[
				'pattern' => 'fieldsets/(:any)/fields/(:any)/(:all?)',
				'method'  => 'ALL',
				'action'  => function (
					string $fieldsetType,
					string $fieldName,
					string|null $path = null
				) {
					$fields = $this->fields($fieldsetType);
					$field  = $this->form($fields)->field($fieldName);
					return new FieldDrawerController($field, $path);
				}
			],
		];
	}

	public function fields(string $type): array
	{
		return $this->fieldset($type)->fields();
	}

	public function fieldset(string $type): Fieldset
	{
		if ($fieldset = $this->fieldsets()->findByKey($type)) {
			return $fieldset;
		}

		throw new NotFoundException(
			'The fieldset ' . $type . ' could not be found'
		);
	}

	protected function fieldsetForm(string $type): Form
	{
		return $this->forms[$type] ??= $this->form($this->fields($type));
	}

	public function fieldsetGroups(): array|null
	{
		$groups = $this->fieldsets()->groups();
		return $groups === [] ? null : $groups;
	}

	public function fieldsets(): Fieldsets
	{
		return $this->fieldsetsCollection ??= Fieldsets::factory(
			$this->fieldsets,
			['parent' => $this->model()]
		);
	}

	/**
	 * @return $this
	 */
	#[BlockCollectionAccess]
	public function fill(mixed $value): static
	{
		if ($value instanceof BlocksCollection) {
			$value = $value->toArray();
		}

		$value  = BlocksCollection::parse($value);
		$blocks = BlocksCollection::factory($value)->toArray();
		return parent::fill(value: $this->blocksToValues($blocks));
	}

	public function form(array $fields): Form
	{
		return new Form(
			fields: $fields,
			model: $this->model,
			language: 'current'
		);
	}

	public function group(): string
	{
		return $this->group;
	}

	public function isEmpty(): bool
	{
		return count($this->value()) === 0;
	}

	/**
	 * Paste action for blocks:
	 *  - generates new uuids for the blocks
	 *  - filters only supported fieldsets
	 *
	 * @return list<array>
	 */
	public function pasteBlocks(array $blocks): array
	{
		$blocks = $this->blocksToValues($blocks);

		foreach ($blocks as $index => &$block) {
			$block['id'] = Str::uuid();

			// remove the block if it's not available
			try {
				$this->fieldset($block['type']);
			} catch (Throwable) {
				unset($blocks[$index]);
			}
		}

		return array_values($blocks);
	}

	public function props(): array
	{
		return [
			...parent::props(),
			'fieldsets'      => $this->fieldsets()->toArray(),
			'fieldsetGroups' => $this->fieldsetGroups(),
		];
	}

	/**
	 * @return string
	 */
	public function toStoredValue(): mixed
	{
		$value  = parent::toStoredValue();
		$blocks = $this->blocksToValues((array)$value, 'toStoredValues');

		// returns empty string to avoid storing empty array as string `[]`
		// and to consistency work with `$field->isEmpty()`
		if ($blocks === []) {
			return '';
		}

		return Json::encode($blocks, pretty: $this->pretty());
	}

	public function validations(): array
	{
		return [
			'blocks' => function ($value) {
				if ($this->min && count($value) < $this->min) {
					throw new InvalidArgumentException(
						key: 'blocks.min.' . ($this->min === 1 ? 'singular' : 'plural'),
						data: ['min' => $this->min]
					);
				}

				if ($this->max && count($value) > $this->max) {
					throw new InvalidArgumentException(
						key: 'blocks.max.' . ($this->max === 1 ? 'singular' : 'plural'),
						data: ['max' => $this->max]
					);
				}

				$forms = [];
				$index = 0;

				foreach ($value as $block) {
					$index++;
					$type = $block['type'];

					if (isset($forms[$type]) === false) {
						try {
							$fieldset     = $this->fieldset($type);
							$fields       = $fieldset->fields();
							$forms[$type] = $this->form($fields);
						} catch (Throwable) {
							// skip invalid blocks
							continue;
						}
					}

					$form = $forms[$type]->reset()->fill($block['content']);

					foreach ($form->fields() as $field) {
						$errors = $field->errors();

						if ($errors !== []) {
							throw new InvalidArgumentException(
								key: 'blocks.validation',
								data: [
									'field'    => $field->label(),
									'fieldset' => $this->fieldset($type)->name(),
									'index'    => $index
								]
							);
						}
					}
				}

				return true;
			}
		];
	}
}
