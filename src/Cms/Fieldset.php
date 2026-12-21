<?php

namespace Kirby\Cms;

use Kirby\Blueprint\Blueprint;
use Kirby\Blueprint\FieldsRegistry;
use Kirby\Blueprint\Normalizer;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Form\Form;
use Kirby\Toolkit\I18n;
use Kirby\Toolkit\Str;

/**
 * Represents a single Fieldset
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     3.5.0
 *
 * @extends Item<Fieldsets>
 */
class Fieldset extends Item
{
	public const string ITEMS_CLASS = Fieldsets::class;

	protected bool $disabled;
	protected bool $editable;
	protected string|null $icon;
	protected string|null $label;
	protected string $name;
	protected string|bool|null $preview;
	protected FieldsRegistry|null $registry = null;
	protected array|null $tabs = null;
	protected bool $translate;
	protected string $type;
	protected bool $unset;
	protected bool $wysiwyg;

	/**
	 * Creates a new Fieldset object
	 */
	public function __construct(array $params = [])
	{
		if (empty($params['type']) === true) {
			throw new InvalidArgumentException(
				message: 'The fieldset type is missing'
			);
		}

		$this->type = $params['id'] = $params['type'];

		parent::__construct($params);

		$this->disabled    = $params['disabled'] ?? false;
		$this->editable    = $params['editable'] ?? true;
		$this->icon        = $params['icon'] ?? null;
		$params['title'] ??= $params['name'] ?? Str::label($this->type);
		$this->name        = $this->createName($params['title']) ?? Str::label($this->type);
		$this->label       = $this->createLabel($params['label'] ?? null);
		$this->preview     = $params['preview'] ?? null;
		$this->translate   = $params['translate'] ?? true;
		$this->unset       = $params['unset'] ?? false;
		$this->wysiwyg     = $params['wysiwyg'] ?? false;

		if (
			$this->translate === false &&
			$this->kirby()->multilang() === true &&
			$this->kirby()->language()->isDefault() === false
		) {
			// disable and unset the fieldset if it's not translatable
			$this->unset    = true;
			$this->disabled = true;
		}
	}

	protected function createFields(array $fields = []): array
	{
		$this->registry ??= new FieldsRegistry();
		return $this->registry->add(
			Normalizer::rejectPermissions(Blueprint::fieldsProps($fields))
		);
	}

	protected function createLabel(array|string|null $label = null): string|null
	{
		$result = I18n::translate($label, $label);
		return is_string($result) ? $result : null;
	}

	protected function createName(array|string $name): string|null
	{
		$result = I18n::translate($name, $name);
		return is_string($result) ? $result : null;
	}

	protected function createTabs(array $params = []): array
	{
		$tabs = $params['tabs'] ?? [];

		// return a single tab if there are only fields
		if (empty($tabs) === true) {
			return [
				'content' => [
					'fields' => $this->createFields($params['fields'] ?? []),
				]
			];
		}

		// normalize tabs props
		foreach ($tabs as $name => $tab) {
			// unset/remove tab if its property is false
			if ($tab === false) {
				unset($tabs[$name]);
				continue;
			}

			$tab = Blueprint::extend($tab ?? []);

			$tab['fields']  = $this->createFields($tab['fields'] ?? []);
			$tab['label'] ??= Str::label($name);
			$tab['label']   = $this->createLabel($tab['label']);
			$tab['name']    = $name;

			$tabs[$name] = $tab;
		}

		return $tabs;
	}

	public function disabled(): bool
	{
		return $this->disabled;
	}

	public function editable(): bool
	{
		if ($this->editable === false) {
			return false;
		}

		if ($this->fields() === []) {
			return false;
		}

		return true;
	}

	/**
	 * Returns the props of all fields as defined in the blueprint,
	 * so that forms resolve options for their own values
	 *
	 * @return array<string|int, array>
	 */
	public function fields(): array
	{
		// the fields of all tabs are registered
		// while creating the tabs, so ensure they are
		$this->tabs();

		return $this->registry?->toArray() ?? [];
	}

	/**
	 * Creates a form for the given fields
	 */
	public function form(array $fields, array $input = []): Form
	{
		$form = new Form(
			fields: $fields,
			model: $this->parent,
		);

		$form->fill(
			input: $input,
			passthrough: false
		);

		return $form;
	}

	public function icon(): string|null
	{
		return $this->icon;
	}

	public function label(): string|null
	{
		return $this->label;
	}

	public function model(): ModelWithContent
	{
		return $this->parent;
	}

	public function name(): string
	{
		return $this->name;
	}

	public function preview(): string|bool|null
	{
		return $this->preview;
	}

	public function tabs(): array
	{
		return $this->tabs ??= $this->createTabs($this->params);
	}

	public function toArray(): array
	{
		$fields = $this->form($this->fields())->fields();

		// render the fields of each tab for the Panel
		$tabs = array_map(
			function (array $tab) use ($fields): array {
				$names = array_map('strtolower', array_keys($tab['fields']));

				return [
					...$tab,
					'fields' => $fields
						->filter(fn ($field) => in_array($field->name(), $names, true))
						->toProps(defaults: true)
				];
			},
			$this->tabs()
		);

		return [
			'disabled'  => $this->disabled(),
			'editable'  => $this->editable(),
			'icon'      => $this->icon(),
			'label'     => $this->label(),
			'name'      => $this->name(),
			'preview'   => $this->preview(),
			'tabs'      => $tabs,
			'translate' => $this->translate(),
			'type'      => $this->type(),
			'unset'     => $this->unset(),
			'wysiwyg'   => $this->wysiwyg(),
		];
	}

	public function translate(): bool
	{
		return $this->translate;
	}

	public function type(): string
	{
		return $this->type;
	}

	public function unset(): bool
	{
		return $this->unset;
	}

	public function wysiwyg(): bool
	{
		return $this->wysiwyg;
	}
}
