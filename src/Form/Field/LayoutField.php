<?php

namespace Kirby\Form\Field;

use Kirby\Api\Api;
use Kirby\Blueprint\Blueprint;
use Kirby\Cms\Fieldset;
use Kirby\Cms\Layout;
use Kirby\Cms\Layouts;
use Kirby\Data\Data;
use Kirby\Data\Json;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Form\Form;
use Kirby\Panel\Controller\Dialog\FieldDialogController;
use Kirby\Panel\Controller\Drawer\FieldDrawerController;
use Kirby\Reflection\Attributes\Prop;
use Kirby\Toolkit\BlockCollectionAccess;
use Kirby\Toolkit\Str;
use Throwable;

/**
 * Allows editors to arrange content blocks in configurable column layouts
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */
class LayoutField extends BlocksField
{
	/**
	 * Define available layouts. Each layout is a list of column widths. (e.g. 1/2, 1/2 or 1/4, 3/4)
	 */
	#[Prop(computed: true)]
	protected array|null $layouts = ['1/1'];

	/**
	 * Customize the `size` and `columns` in the layout selector to account for the number of different layouts you have defined via the layouts property. Available sizes: `small`, `medium` (default), `large`, `huge`. Default columns: `3`
	 */
	#[Prop]
	protected array|null $selector = null;

	/**
	 * Define tabs and fields for the layout settings. Layout settings are defined globally. Each layout will then get a "Settings" button in its dropdown and open a settings drawer with the configured fields.
	 */
	#[Prop]
	protected array|string|null $settings = null;

	/**
	 * Cache for the settings Fieldset instance
	 */
	protected Fieldset|null $settingsFieldset;

	/**
	 * Collects the accepted file blueprints of all
	 * fieldsets and of the layout settings
	 *
	 * @return list<string>
	 * @since 6.0.0
	 */
	public function acceptedFileBlueprints(): array
	{
		return [
			...parent::acceptedFileBlueprints(),
			...$this->attrsForm()->fields()->acceptedFileBlueprints()
		];
	}

	public function api(): array
	{
		$field  = $this;
		$routes = parent::api();

		$routes[] = [
			'pattern' => 'layout',
			'method'  => 'POST',
			'action'  => function () use ($field): array {
				/** @var Api $api */
				$api  = $this;
				$body = $api->request()->body();

				$columns = $body->array('columns', ['1/1']);
				$form    = $field->attrsForm();

				$form->fill(defaults: true);
				$form->submit(input: $body->array('attrs', []));

				return Layout::factory([
					'attrs'   => $form->toFormValues(),
					'columns' => array_map(fn ($width) => [
						'blocks' => [],
						'id'     => Str::uuid(),
						'width'  => $width,
					], $columns)
				])->toArray();
			},
		];

		$routes[] = [
			'pattern' => 'layout/paste',
			'method'  => 'POST',
			'action'  => function () use ($field): array {
				/** @var Api $api */
				$api     = $this;
				$value   = Layouts::parse($api->request()->body()->string('json'));
				$layouts = Layouts::factory($value);

				return $field->pasteLayouts($layouts->toArray());
			}
		];

		$routes[] = [
			'pattern' => 'fields/(:any)/(:all?)',
			'method'  => 'ALL',
			'action'  => function (
				string $fieldName,
				string|null $path = null
			) use ($field) {
				/**
				 * @var Api $api
				 */
				$api   = $this;
				$form  = $field->attrsForm();
				$field = $form->field($fieldName);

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
		];

		return $routes;
	}

	public function attrsForm(): Form
	{
		return new Form(
			fields: $this->settings()?->fields() ?? [],
			model:  $this->model()
		);
	}

	/**
	 * @return array|null
	 */
	public function default(): mixed
	{
		$default = parent::default();

		// set id for layouts, columns and blocks within layout if not exists
		if (is_array($default) === true) {
			array_walk($default, function (&$layout): void {
				$layout['id'] ??= Str::uuid();

				if (isset($layout['columns']) === true) {
					array_walk($layout['columns'], function (&$column): void {
						$column['id'] ??= Str::uuid();

						if (isset($column['blocks']) === true) {
							array_walk($column['blocks'], function (&$block): void {
								$block['id'] ??= Str::uuid();
							});
						}
					});
				}
			});
		}

		return $default;
	}

	/**
	 * Adds the dialogs of the fields in the layout settings
	 */
	public function dialogs(): array
	{
		return [
			...parent::dialogs(),
			[
				'pattern' => 'fields/(:any)/(:all?)',
				'method'  => 'ALL',
				'action'  => fn (
					string $fieldName,
					string|null $path = null
				) => new FieldDialogController(
					$this->attrsForm()->field($fieldName),
					$path
				)
			]
		];
	}

	/**
	 * Adds the drawers of the fields in the layout settings
	 */
	public function drawers(): array
	{
		return [
			...parent::drawers(),
			[
				'pattern' => 'fields/(:any)/(:all?)',
				'method'  => 'ALL',
				'action'  => fn (
					string $fieldName,
					string|null $path = null
				) => new FieldDrawerController(
					$this->attrsForm()->field($fieldName),
					$path
				)
			]
		];
	}

	/**
	 * @return $this
	 */
	#[BlockCollectionAccess]
	public function fill(mixed $value): static
	{
		if ($value instanceof Layouts) {
			$value = $value->toArray();
		}

		$attrs    = $this->attrsForm();
		$settings = $this->settings();
		$value    = Data::decode($value, type: 'json', fail: false);
		$layouts  = Layouts::factory($value, ['parent' => $this->model()])->toArray();

		foreach ($layouts as $layoutIndex => $layout) {
			if ($settings !== null) {
				$layouts[$layoutIndex]['attrs'] = $attrs->reset()->fill($layout['attrs'])->toFormValues();
			}

			foreach ($layout['columns'] as $columnIndex => $column) {
				$layouts[$layoutIndex]['columns'][$columnIndex]['blocks'] = $this->blocksToValues($column['blocks']);
			}
		}

		$this->value = $layouts;

		return $this;
	}

	/**
	 * Returns the available layouts, each as a list of column widths
	 *
	 * @return array<list<string>>
	 */
	public function layouts(): array
	{
		return array_map(Str::split(...), $this->layouts);
	}

	/**
	 * Creates form values for each layout
	 */
	public function layoutsToValues(array $layouts): array
	{
		foreach ($layouts as &$layout) {
			$layout['id']      ??= Str::uuid();
			$layout['columns'] ??= [];

			array_walk($layout['columns'], function (&$column): void {
				$column['id']   ??= Str::uuid();
				$column['blocks'] = $this->blocksToValues($column['blocks'] ?? []);
			});
		}

		return $layouts;
	}

	/**
	 * Paste action for layouts:
	 *  - generates new uuids for layout, column and blocks
	 *  - filters only supported layouts
	 *  - filters only supported fieldsets
	 */
	public function pasteLayouts(array $layouts): array
	{
		$layouts = $this->layoutsToValues($layouts);

		foreach ($layouts as $layoutIndex => &$layout) {
			$layout['id'] = Str::uuid();

			// remove the row if layout not available for the pasted layout field
			$columns = array_column($layout['columns'], 'width');
			if (in_array($columns, $this->layouts(), true) === false) {
				unset($layouts[$layoutIndex]);
				continue;
			}

			array_walk($layout['columns'], function (&$column): void {
				$column['id'] = Str::uuid();

				array_walk($column['blocks'], function (&$block, $index) use ($column): void {
					$block['id'] = Str::uuid();

					// remove the block if it's not available
					try {
						$this->fieldset($block['type']);
					} catch (Throwable) {
						unset($column['blocks'][$index]);
					}
				});

				$column['blocks'] = array_values($column['blocks']);
			});
		}

		return array_values($layouts);
	}

	public function props(): array
	{
		return [
			...parent::props(),
			'settings' => $this->settings()?->toArray()
		];
	}

	public function selector(): array|null
	{
		return $this->selector;
	}

	public function settings(): Fieldset|null
	{
		if (isset($this->settingsFieldset) === true) {
			return $this->settingsFieldset;
		}

		if (
			$this->settings === null ||
			$this->settings === [] ||
			$this->settings === ''
		) {
			return $this->settingsFieldset = null;
		}

		$settings = Blueprint::extend($this->settings);

		$settings['icon']   = 'dashboard';
		$settings['type']   = 'layout';
		$settings['parent'] = $this->model();

		return $this->settingsFieldset = Fieldset::factory($settings);
	}

	/**
	 * @return string
	 */
	public function toStoredValue(): mixed
	{
		$value = $this->toFormValue();
		$attrs = $this->attrsForm();
		$value = Layouts::factory($value, ['parent' => $this->model()])->toArray();

		// returns empty string to avoid storing empty array as string `[]`
		// and to consistency work with `$field->isEmpty()`
		if ($value === []) {
			return '';
		}

		$settings = $this->settings();

		foreach ($value as $layoutIndex => $layout) {
			if ($settings !== null) {
				$value[$layoutIndex]['attrs'] = $attrs->reset()->fill($layout['attrs'])->toStoredValues();
			}

			foreach ($layout['columns'] as $columnIndex => $column) {
				$value[$layoutIndex]['columns'][$columnIndex]['blocks'] = $this->blocksToValues($column['blocks'] ?? [], 'toStoredValues');
			}
		}

		return Json::encode($value, pretty: $this->pretty());
	}

	public function validations(): array
	{
		return [
			'layout' => function ($value) {
				$attrsForm   = $this->attrsForm();
				$blockForms  = [];
				$layoutIndex = 0;

				foreach ($value as $layout) {
					$layoutIndex++;

					// validate settings form
					$form = $attrsForm->reset()->fill($layout['attrs'] ?? []);

					foreach ($form->fields() as $field) {
						$errors = $field->errors();

						if ($errors !== []) {
							throw new InvalidArgumentException(
								key: 'layout.validation.settings',
								data: ['index' => $layoutIndex]
							);
						}
					}

					// validate blocks in the layout
					$blockIndex = 0;

					foreach ($layout['columns'] ?? [] as $column) {
						foreach ($column['blocks'] ?? [] as $block) {
							$blockIndex++;
							$blockType = $block['type'];

							if (isset($blockForms[$blockType]) === false) {
								try {
									$fields = $this->fields($blockType);
									$blockForms[$blockType] = $this->form($fields);
								} catch (Throwable) {
									// skip invalid blocks
									continue;
								}
							}

							$form = $blockForms[$blockType]->reset()->fill($block['content']);

							foreach ($form->fields() as $field) {
								$errors = $field->errors();

								if ($errors !== []) {
									throw new InvalidArgumentException(
										key: 'layout.validation.block',
										data: [
											'blockIndex'  => $blockIndex,
											'field'       => $field->label(),
											'fieldset'    => $this->fieldset($blockType)->name(),
											'layoutIndex' => $layoutIndex
										]
									);
								}
							}
						}
					}
				}

				return true;
			}
		];
	}
}
