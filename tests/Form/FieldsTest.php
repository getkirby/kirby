<?php

namespace Kirby\Form;

use Kirby\Cms\App;
use Kirby\Cms\File;
use Kirby\Cms\Language;
use Kirby\Cms\Page;
use Kirby\Cms\Site;
use Kirby\Cms\TestCase;
use Kirby\Cms\User;
use Kirby\Exception\FormValidationException;
use Kirby\Exception\NotFoundException;
use Kirby\Form\Field\InfoField;
use Kirby\Form\Field\InputField;
use Kirby\Form\Field\ObjectField;
use Kirby\Form\Interface\ProvidesAcceptedFileBlueprints;
use Kirby\Form\Interface\ProvidesNestedForm;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Fields::class)]
class FieldsTest extends TestCase
{
	protected App $app;
	protected Page $model;

	protected function setUp(): void
	{
		$this->model = new Page(['slug' => 'test']);
	}

	public static function modelProvider(): array
	{
		return [
			[new Page(['slug' => 'test']), true],
			[new Site(), true],
			[new User(['email' => 'test@getkirby.com']), false],
			[new File(['filename' => 'test.jpg', 'parent' => new Site()]), false],
		];
	}

	/**
	 * Fields with a different level of protection for the `editor` role
	 */
	protected function protectedFields(string $user = 'editor'): Fields
	{
		$this->app = $this->app->clone([
			'roles' => [
				['name' => 'admin'],
				['name' => 'editor']
			],
			'users' => [
				['id' => 'admin', 'email' => 'admin@getkirby.com', 'role' => 'admin'],
				['id' => 'editor', 'email' => 'editor@getkirby.com', 'role' => 'editor']
			],
		]);

		$this->app->impersonate($user === 'kirby' ? 'kirby' : $user . '@getkirby.com');

		return new Fields(
			fields: [
				'open'     => ['type' => 'text'],
				'readonly' => [
					'type'        => 'text',
					'permissions' => ['editor' => ['update' => false]]
				],
				'secret'   => [
					'type'        => 'text',
					'permissions' => ['editor' => false]
				],
				'object'   => [
					'type'        => 'object',
					'fields'      => ['child' => ['type' => 'text']],
					'permissions' => ['editor' => false]
				],
				'broken'   => [
					'type'        => 'does-not-exist',
					'permissions' => ['editor' => false]
				],
				'invalid'  => [
					'type'        => 'text',
					'permissions' => ['update' => false]
				]
			],
			model: $this->model
		);
	}

	public function test__call(): void
	{
		$fields = new Fields([
			'title' => [
				'type' => 'text',
			],
		], $this->model);

		// `$fields->fieldName()` resolves to the field stored under that key
		$this->assertSame('title', $fields->title()->name());

		// unknown field falls through to null
		$this->assertNull($fields->unknown());
	}

	public function testAcceptedFileBlueprints(): void
	{
		$fields = new Fields([
			'text' => [
				'type' => 'text',
			],
			'textarea' => [
				'type'    => 'textarea',
				'uploads' => 'a'
			],
			'files' => [
				'type'      => 'filelist',
				'blueprint' => 'b'
			],
		], $this->model);

		$this->assertSame(['a', 'b'], $fields->acceptedFileBlueprints());
	}

	public function testAcceptedFileBlueprintsInNestedForms(): void
	{
		$fields = new Fields([
			'structure' => [
				'type'   => 'structure',
				'fields' => [
					'image' => [
						'type'    => 'filepicker',
						'uploads' => 'a'
					],
					'object' => [
						'type'   => 'object',
						'fields' => [
							'text' => [
								'type'    => 'textarea',
								'uploads' => 'b'
							]
						]
					]
				]
			],
			'entries' => [
				'type' => 'entries'
			],
		], $this->model);

		$this->assertSame(['a', 'b'], $fields->acceptedFileBlueprints());
	}

	public function testAcceptedFileBlueprintsInNestedFormWithOwnTemplates(): void
	{
		$field = new class (
			model: $this->model,
			name: 'object',
			fields: [
				'text' => [
					'type'    => 'textarea',
					'uploads' => 'a'
				]
			]
		) extends ObjectField implements ProvidesAcceptedFileBlueprints {
			public function acceptedFileBlueprints(): array
			{
				return ['b'];
			}
		};

		$fields = new Fields(['object' => $field], $this->model);

		$this->assertSame(['b', 'a'], $fields->acceptedFileBlueprints());
	}

	public function testAcceptedFileBlueprintsWithoutFields(): void
	{
		$fields = new Fields([], $this->model);
		$this->assertSame([], $fields->acceptedFileBlueprints());
	}

	public function testAcceptedPageBlueprints(): void
	{
		$fields = new Fields([
			'text' => [
				'type' => 'text',
			],
			'albums' => [
				'type'       => 'pagelist',
				'blueprints' => 'album'
			],
			'object' => [
				'type'   => 'object',
				'fields' => [
					'events' => [
						'type'       => 'pagelist',
						'blueprints' => 'event'
					]
				]
			],
		], $this->model);

		$this->assertSame(['album', 'event'], $fields->acceptedPageBlueprints());
	}

	public function testAcceptedPageBlueprintsWithoutFields(): void
	{
		$fields = new Fields([], $this->model);
		$this->assertSame([], $fields->acceptedPageBlueprints());
	}

	public function testConstruct(): void
	{
		$fields = new Fields(
			fields: [
				'a' => [
					'type'  => 'text',
				],
				'b' => [
					'type'  => 'text',
				],
			],
			model: $this->model
		);

		$this->assertSame('a', $fields->first()->name());
		$this->assertSame($this->model, $fields->first()->model());
		$this->assertSame('b', $fields->last()->name());
		$this->assertSame($this->model, $fields->last()->model());
	}

	public function testConstructWithBrokenField(): void
	{
		// a field that cannot be created is replaced by
		// an info field that shows the error message
		$fields = new Fields(
			fields: [
				'a' => [
					'type' => 'does-not-exist',
				],
				'b' => [
					'type' => 'text',
				],
			],
			model: $this->model
		);

		$field = $fields->get('a');

		$this->assertInstanceOf(InfoField::class, $field);
		$this->assertSame('a', $field->name());
		$this->assertSame($this->model, $field->model());
		$this->assertSame($fields, $field->siblings());
		$this->assertSame(
			'<p>Field "a": The field type "does-not-exist" does not exist</p>',
			(string)$field->text()
		);

		// the other fields are not affected
		$this->assertSame('text', $fields->get('b')->type());
	}

	public function testConstructWithBrokenFieldProps(): void
	{
		// a valid type with invalid props is caught as well
		$fields = new Fields(
			fields: [
				'a' => [
					'type'      => 'text',
					'maxlength' => 'nope',
				],
			],
			model: $this->model
		);

		$this->assertInstanceOf(InfoField::class, $fields->get('a'));
	}

	public function testConstructWithoutModel(): void
	{
		$fields = new Fields(
			fields: [
				'a' => [
					'type'  => 'text',
				],
				'b' => [
					'type'  => 'text',
				],
			]
		);

		$this->assertSame($this->app->site(), $fields->first()->model());
		$this->assertSame($this->app->site(), $fields->last()->model());
	}

	public function testConstructWithRegisteredType(): void
	{
		// a field keeps the type it was registered with
		Field::$types['my-info'] = InfoField::class;

		$fields = new Fields(
			fields: [
				'a' => [
					'type' => 'my-info',
				],
			],
			model: $this->model
		);

		$this->assertInstanceOf(InfoField::class, $fields->get('a'));
		$this->assertSame('my-info', $fields->get('a')->type());
		$this->assertSame('my-info', $fields->get('a')->toArray()['type']);
	}

	public function testDefaults(): void
	{
		$fields = new Fields([
			'a' => [
				'default' => 'a',
				'type'    => 'text'
			],
			'b' => [
				'default' => 'b',
				'type'    => 'text'
			],
		], $this->model);

		$this->assertSame(['a' => 'a', 'b' => 'b'], $fields->defaults());
	}

	public function testDefaultsWithNonValueField(): void
	{
		$fields = new Fields([
			'a' => [
				'default' => 'a',
				'type'    => 'text'
			],
			'b' => [
				'type' => 'info'
			],
		], $this->model);

		$this->assertSame(['a' => 'a'], $fields->defaults());
	}

	public function testErrors(): void
	{
		$fields = new Fields([
			'a' => [
				'label'    => 'A',
				'type'     => 'text',
				'required' => true
			],
			'b' => [
				'label'    => 'B',
				'type'      => 'text',
				'maxlength' => 3,
				'value'     => 'Too long'
			],
		], $this->model);

		$this->assertSame([
			'a' => [
				'label'   => 'A',
				'message' => [
					'required' => 'Please enter something'
				]
			],
			'b' => [
				'label'   => 'B',
				'message' => [
					'maxlength' => 'Please enter a shorter value. (max. 3 characters)'
				]
			]
		], $fields->errors());

		$fields->fill([
			'a' => 'A',
		]);

		$this->assertSame([
			'b' => [
				'label'   => 'B',
				'message' => [
					'maxlength' => 'Please enter a shorter value. (max. 3 characters)'
				]
			]
		], $fields->errors());
	}

	public function testErrorsWithFieldsWithoutValue(): void
	{
		$fields = new Fields([
			'a' => [
				'type'     => 'text',
				'required' => true
			],
			'b' => [
				'type' => 'info',
				'text' => 'Some info'
			],
			'c' => [
				'type' => 'line'
			],
		], $this->model);

		// fields without a value are skipped
		$this->assertSame([
			'a' => [
				'label'   => 'A',
				'message' => [
					'required' => 'Please enter something'
				]
			]
		], $fields->errors());
	}

	public function testErrorsWithoutErrors(): void
	{
		$fields = new Fields([
			'a' => [
				'type'  => 'text',
			],
			'b' => [
				'type'  => 'text',
			],
			// fields without validation logic
			'buttons'  => ['type' => 'buttons'],
			'gap'      => ['type' => 'gap'],
			'headline' => ['type' => 'headline'],
			'hidden'   => ['type' => 'hidden'],
			'info'     => ['type' => 'info'],
			'line'     => ['type' => 'line'],
			'stats'    => ['type' => 'stats'],
		], $this->model);

		$this->assertSame([], $fields->errors());
	}

	public function testField(): void
	{
		$fields = new Fields([
			'test' => [
				'type'  => 'text',
			],
		], $this->model);

		$this->assertSame('test', $fields->field('test')->name());
	}

	public function testFieldWithMissingField(): void
	{
		$fields = new Fields([
			'test' => [
				'type'  => 'text',
			],
		], $this->model);

		$this->expectException(NotFoundException::class);
		$this->expectExceptionMessage('The field could not be found');

		$fields->field('missing');
	}

	public function testFill(): void
	{
		$fields = new Fields([
			'a' => [
				'type'  => 'text',
				'value' => 'A'
			],
			'b' => [
				'type'  => 'text',
				'value' => 'B'
			],
		], $this->model);

		$this->assertSame([
			'a' => 'A',
			'b' => 'B'
		], $fields->toArray(fn ($field) => $field->value()));

		$fields->fill($input = [
			'a' => 'A updated',
			'b' => 'B updated'
		]);

		$this->assertSame($input, $fields->toArray(fn ($field) => $field->value()));
	}

	public function testFillWithClosureValues(): void
	{
		$fields = new Fields(
			fields: [
				'a' => [
					'type'  => 'text',
					'value' => 'A'
				],
			],
			model: $this->model
		);

		$fields->fill([
			'a' => fn ($value) => $value . ' updated'
		]);

		$this->assertSame([
			'a' => 'A updated'
		], $fields->toFormValues());
	}

	public function testFillWithContentField(): void
	{
		$fields = new Fields(
			fields: [
				'a' => [
					'type' => 'text'
				],
			],
			model: $this->model
		);

		$page = new Page([
			'slug'    => 'source',
			'content' => ['a' => 'From source']
		]);

		$fields->fill([
			'a' => $page->a()
		]);

		$this->assertSame([
			'a' => 'From source'
		], $fields->toFormValues());
	}

	public function testFillWithDefaults(): void
	{
		$fields = new Fields(
			fields: [
				'a' => [
					'type'    => 'text',
					'default' => 'A'
				],
				'b' => [
					'type'    => 'text',
					'default' => 'B'
				],
				'c' => [
					'type'    => 'text',
					'default' => 'C'
				],
			],
			model: $this->model
		);

		$response = $fields->fill(
			input: [
				'a' => 'Custom A',
				'b' => ''
			],
			defaults: true
		);

		$this->assertSame($fields, $response);
		$this->assertSame([
			// the submitted value is kept
			'a' => 'Custom A',
			// an empty value falls back to the default
			'b' => 'B',
			// a missing value falls back to the default
			'c' => 'C'
		], $fields->toFormValues());
	}

	public function testFillWithNoValueField(): void
	{
		$fields = new Fields(
			fields: [
				'a' => [
					'type' => 'info',
				],
				'b' => [
					'type' => 'text',
				]
			],
			model: $this->model
		);

		$fields->fill([
			'a' => 'A',
			'b' => 'B'
		]);

		// the value for the field without a value is kept as passthrough
		$this->assertSame([
			'b' => 'B',
			'a' => 'A',
		], $fields->toFormValues());
	}

	public function testFillWithPassthrough(): void
	{
		$fields = new Fields(
			fields: [
				'a' => [
					'type' => 'text',
				],
			],
			model: $this->model
		);

		$input = [
			'a' => 'A',
			'b' => 'B',
		];

		$fields->fill($input, passthrough: false);

		$this->assertSame([
			'a' => 'A',
		], $fields->toFormValues(), 'Unknown fields are not included');

		$fields->fill($input, passthrough: true);

		$this->assertSame([
			'a' => 'A',
			'b' => 'B'
		], $fields->toFormValues(), 'Unknown fields are included');
	}

	public function testFind(): void
	{
		$motherClass = new class () extends Field implements ProvidesNestedForm {
			public function form(): Form
			{
				return new Form(
					fields: [
						'child' => [
							'type' => 'text',
						],
					],
					model: $this->model
				);
			}
		};

		$mother = new $motherClass(
			model: $this->model,
			name: 'mother'
		);

		$fields = new Fields([
			$mother
		]);

		$this->assertSame('mother', $fields->find('mother')->name());
		$this->assertSame('child', $fields->find('mother+child')->name());
		$this->assertNull($fields->find('mother+missing-child'));
	}

	public function testFindWhenFieldHasFieldsetForms(): void
	{
		// blocks have one form per fieldset, not a single nested
		// form, so the search must not descend into them
		$fields = new Fields([
			'mother' => [
				'type' => 'blocks',
			],
		], $this->model);

		$this->assertNull($fields->find('mother+child'));
	}

	public function testFindWhenFieldHasNoForm(): void
	{
		$fields = new Fields([
			'mother' => [
				'type'  => 'text',
			],
		], $this->model);

		$this->assertNull($fields->find('mother+child'));
	}

	public function testFor(): void
	{
		$this->model = new Page([
			'slug' => 'test',
			'blueprint' => [
				'fields' => [
					'a' => [
						'type' => 'text',
					],
					'b' => [
						'type' => 'text',
					]
				]
			]
		]);

		$fields = Fields::for($this->model);

		$this->assertTrue($fields->language()->isDefault());
		$this->assertCount(2, $fields);

		$this->assertSame('a', $fields->first()->name());
		$this->assertSame('b', $fields->last()->name());

		$this->assertSame($this->model, $fields->first()->model());
		$this->assertSame($this->model, $fields->last()->model());
	}

	public function testForWithLanguage(): void
	{
		$this->setUpMultiLanguage();

		$fields = Fields::for($this->model, 'de');

		$this->assertSame('de', $fields->language()->code());
	}

	public function testHasPageBlueprint(): void
	{
		$fields = new Fields([
			'text' => [
				'type' => 'text',
			],
			'albums' => [
				'type'       => 'pagelist',
				'blueprints' => 'album'
			],
		], $this->model);

		$this->assertTrue($fields->hasPageBlueprint());
		$this->assertTrue($fields->hasPageBlueprint('album'));
		$this->assertFalse($fields->hasPageBlueprint('note'));
	}

	public function testHasPageBlueprintInNestedForms(): void
	{
		$fields = new Fields([
			'object' => [
				'type'   => 'object',
				'fields' => [
					'events' => [
						'type'       => 'pagelist',
						'blueprints' => 'event'
					]
				]
			],
		], $this->model);

		$this->assertTrue($fields->hasPageBlueprint());
		$this->assertTrue($fields->hasPageBlueprint('event'));
		$this->assertFalse($fields->hasPageBlueprint('note'));
	}

	public function testHasPageBlueprintWithoutFields(): void
	{
		$fields = new Fields([], $this->model);

		$this->assertFalse($fields->hasPageBlueprint());
		$this->assertFalse($fields->hasPageBlueprint('album'));
	}

	public function testLanguage(): void
	{
		// no language passed = current language
		$fields = new Fields();
		$this->assertSame('en', $fields->language()->code());
		$this->assertTrue($fields->language()->isDefault());

		// language passed
		$language = new Language(['code' => 'de']);
		$fields = new Fields(fields: [], language: $language);
		$this->assertSame('de', $fields->language()->code());
		$this->assertFalse($fields->language()->isDefault());

		// language code passed
		$fields = new Fields(fields: [], language: 'en');
		$this->assertSame('en', $fields->language()->code());
	}

	public function testPassthrough(): void
	{
		$fields = new Fields([
			'a' => [
				'type'  => 'text',
				'value' => 'a'
			],
		], $this->model);

		$fields->passthrough([
			'b' => 'B',
		]);

		$this->assertSame([
			'a' => 'a',
			'b' => 'B'
		], $fields->toFormValues());
	}

	public function testPassthroughAsGetter(): void
	{
		$fields = new Fields([
			'a' => [
				'type'  => 'text',
				'value' => 'A'
			],
		], $this->model);

		$this->assertSame([], $fields->passthrough());

		$fields->passthrough([
			'a' => 'A', // should be ignored
			'b' => 'B',
		]);

		$this->assertSame([
			'b' => 'B'
		], $fields->passthrough());
	}

	public function testPassthroughWithClosureValues(): void
	{
		$fields = new Fields([], $this->model);

		$fields->passthrough([
			'test' => 'Test', // should be ignored
		]);

		$this->assertSame([
			'test' => 'Test',
		], $fields->toFormValues());

		$fields->passthrough([
			'test' => fn ($value) => $value . ' updated'
		]);

		$this->assertSame([
			'test' => 'Test updated'
		], $fields->toFormValues());
	}

	public function testPassthroughWithExistingField(): void
	{
		$fields = new Fields([
			'a' => [
				'type'  => 'text',
				'value' => 'a'
			],
		], $this->model);

		$fields->passthrough([
			'a' => 'A', // should be ignored
			'b' => 'B',
		]);

		$this->assertSame([
			'a' => 'a',
			'b' => 'B'
		], $fields->toFormValues());
	}

	public function testPassthroughWithExistingPassthroughValues(): void
	{
		$fields = new Fields([
			'a' => [
				'type'  => 'text',
				'value' => 'A'
			],
		], $this->model);

		// add passthrough values
		$fields->passthrough([
			'b' => 'B',
		]);

		// replace passthrough values
		$fields->passthrough([
			'c' => 'C'
		]);

		$this->assertSame([
			'a' => 'A',
			'b' => 'B',
			'c' => 'C'
		], $fields->toFormValues());
	}

	public function testPassthroughWithFillAndSubmit(): void
	{
		$fields = new Fields([
			'a' => [
				'type'  => 'text',
			],
		], $this->model);

		$fields->fill(
			input: [
				'a' => 'A',
				'b' => 'B'
			]
		);

		$fields->submit(
			input: [
				'c' => 'C',
			]
		);

		$this->assertSame([
			'a' => 'A',
			'b' => 'B',
			'c' => 'C',
		], $fields->toFormValues());
	}

	public function testPassthroughWithUpperAndLowerCases(): void
	{
		$fields = new Fields([
			'a' => [
				'type'  => 'text',
				'value' => 'a'
			],
		], $this->model);

		$fields->passthrough([
			'A' => 'A', // should be ignored even with the wrong case
			'b' => 'B',
		]);

		$fields->passthrough([
			'B' => 'B changed' // should be stored with the lower case 'b' key
		]);

		$this->assertSame([
			'a' => 'a',
			'b' => 'B changed'
		], $fields->toFormValues());
	}

	public function testPermissionsAccessibleField(): void
	{
		$fields = $this->protectedFields('admin');

		$this->assertSame('secret', $fields->accessibleField('secret')->name());
		$this->assertSame('child', $fields->accessibleField('object+child')->name());

		$fields = $this->protectedFields();

		$this->assertSame('readonly', $fields->accessibleField('readonly')->name());

		foreach (['secret', 'SECRET', 'object', 'object+child', '+object+child', 'missing'] as $name) {
			try {
				$fields->accessibleField($name);
				$this->fail('The field "' . $name . '" should not be accessible');
			} catch (NotFoundException $e) {
				$this->assertSame('The field could not be found', $e->getMessage());
			}
		}
	}

	public function testPermissionsProps(): void
	{
		$props = $this->protectedFields('admin')->toProps();

		$this->assertSame(
			['open', 'readonly', 'secret', 'object', 'broken', 'invalid'],
			array_keys($props)
		);
		$this->assertFalse($props['readonly']['disabled']);
		$this->assertArrayNotHasKey('permissions', $props['readonly']);

		$props = $this->protectedFields()->toProps();

		// the error for invalid rules is visible for everyone
		$this->assertSame(['open', 'readonly', 'invalid'], array_keys($props));
		$this->assertFalse($props['open']['disabled']);
		$this->assertTrue($props['readonly']['disabled']);
		$this->assertSame('info', $props['invalid']['type']);
		$this->assertStringContainsString('"update" is not a valid role', $props['invalid']['text']);
	}

	public function testPermissionsValues(): void
	{
		$values = [
			'title'    => 'Title',
			'open'     => 'a',
			'ReadOnly' => 'b',
			'Secret'   => 'c',
			'broken'   => 'd',
			'invalid'  => 'e',
		];

		$fields = $this->protectedFields('admin');

		// content of error fields with rules is always protected
		$expected = ['title' => 'Title', 'open' => 'a', 'ReadOnly' => 'b', 'Secret' => 'c'];
		$this->assertSame($expected, $fields->accessibleValues($values));
		$this->assertSame($expected, $fields->updatableValues($values));

		$fields = $this->protectedFields();

		$this->assertSame(
			['title' => 'Title', 'open' => 'a', 'ReadOnly' => 'b'],
			$fields->accessibleValues($values)
		);
		$this->assertSame(
			['title' => 'Title', 'open' => 'a'],
			$fields->updatableValues($values)
		);

		// the values for storage and comparison stay complete
		$fields->fill($values);
		$this->assertSame('c', $fields->toFormValues()['secret']);
		$this->assertSame('c', $fields->toStoredValues()['secret']);
		$this->assertSame('d', $fields->toStoredValues()['broken']);
		$this->assertSame('e', $fields->toStoredValues()['invalid']);
	}

	public function testPermissionsWhen(): void
	{
		$this->app = $this->app->clone([
			'roles' => [
				['name' => 'admin'],
				['name' => 'editor']
			],
			'users' => [
				['id' => 'admin', 'email' => 'admin@getkirby.com', 'role' => 'admin'],
				['id' => 'editor', 'email' => 'editor@getkirby.com', 'role' => 'editor']
			],
		]);

		$fields = new Fields(
			fields: [
				'secret' => [
					'type'        => 'text',
					'permissions' => ['editor' => false]
				],
				'match' => [
					'type' => 'text',
					'when' => ['secret' => 'a']
				],
				'mismatch' => [
					'type' => 'text',
					'when' => ['secret' => 'b']
				]
			],
			model: $this->model
		);

		$fields->fill(['secret' => 'a']);

		$this->app->impersonate('editor@getkirby.com');
		$props = $fields->toProps();

		$this->assertFalse($props['match']['hidden']);
		$this->assertArrayNotHasKey('when', $props['match']);
		$this->assertTrue($props['mismatch']['hidden']);
		$this->assertArrayNotHasKey('when', $props['mismatch']);

		// the Panel can check the condition if the value is accessible
		$this->app->impersonate('admin@getkirby.com');
		$props = $fields->toProps();

		$this->assertFalse($props['mismatch']['hidden']);
		$this->assertSame(['secret' => 'b'], $props['mismatch']['when']);
	}

	public function testReset(): void
	{
		$fields = new Fields([
			'a' => [
				'type'  => 'text',
			],
			'b' => [
				'type'  => 'text',
			],
			'c' => [
				'type' => 'entries'
			]
		], $this->model);

		$fields->fill([
			'a' => 'A',
			'b' => 'B',
			'c' => ['a', 'b', 'c']
		]);

		$this->assertSame([
			'a' => 'A',
			'b' => 'B',
			'c' => ['a', 'b', 'c']
		], $fields->toFormValues());

		$fields->reset();

		$this->assertSame([
			'a' => '',
			'b' => '',
			'c' => []
		], $fields->toFormValues());
	}

	public function testResetStructureFields(): void
	{
		$fields = new Fields([
			'a' => [
				'type' => 'structure',
				'fields' => [
					'text' => [
						'type'  => 'text',
					],
				],
			],
		], $this->model);

		$fields->fill([
			'a' => $input = [
				[
					'text' => 'A',
				],
				[
					'text' => 'B',
				]
			],
		]);

		$this->assertSame([
			'a' => $input
		], $fields->toFormValues());

		$fields->reset();

		$this->assertSame([
			'a' => []
		], $fields->toFormValues());
	}

	public function testResetWithPassthroughValues(): void
	{
		$fields = new Fields([
			'a' => [
				'type' => 'text',
			],
		], $this->model);

		$fields->passthrough(['b' => 'B'])->fill(['a' => 'A']);

		$this->assertSame([
			'a' => 'A',
			'b' => 'B'
		], $fields->toFormValues());

		$fields->reset();

		$this->assertSame([
			'a' => ''
		], $fields->toFormValues());
	}

	public function testSubmit(): void
	{
		$fields = new Fields(
			fields: [
				'a' => [
					'type'  => 'text',
					'value' => 'A',
				],
				'b' => [
					'type'  => 'text',
					'value' => 'B',
				],
			],
			model: $this->model
		);

		$fields->submit([
			'a' => 'A updated',
		]);

		$this->assertSame([
			'a' => 'A updated',
			'b' => 'B',
		], $fields->toStoredValues());
	}

	public function testSubmitWithANoValueField(): void
	{
		$fields = new Fields(
			fields: [
				'a' => [
					'type'  => 'text',
					'value' => 'A',
				],
				'b' => [
					'type'  => 'info',
					'value' => 'B',
				],
			],
			model: $this->model
		);

		$fields->submit(input: [
			'a' => 'A updated',
			'b' => 'B updated',
		]);

		// the value for the field without a value is kept as passthrough
		$this->assertSame([
			'a' => 'A updated',
			'b' => 'B updated',
		], $fields->toFormValues());
	}

	public function testSubmitWithClosureValues(): void
	{
		$fields = new Fields(
			fields: [
				'a' => [
					'type'  => 'text',
					'value' => 'A',
				],
			],
			model: $this->model
		);

		$fields->submit([
			'a' => fn ($value) => $value . ' updated'
		]);

		$this->assertSame([
			'a' => 'A updated'
		], $fields->toStoredValues());
	}

	public function testSubmitWithContentField(): void
	{
		$fields = new Fields(
			fields: [
				'a' => [
					'type' => 'structure',
					'fields' => [
						'text' => ['type' => 'text']
					]
				],
			],
			model: $this->model
		);

		$page = new Page([
			'slug'    => 'source',
			'content' => ['a' => "-\n  text: From source\n"]
		]);

		$fields->submit([
			'a' => $page->a()
		]);

		$this->assertSame([
			'a' => [['text' => 'From source']]
		], $fields->toStoredValues());
	}

	public function testSubmitWithDisabledField(): void
	{
		$fields = new Fields(
			fields: [
				'a' => [
					'type'  => 'text',
					'value' => 'A',
				],
				'b' => [
					'type'     => 'text',
					'disabled' => true,
					'value'    => 'B',
				],
			],
			model: $this->model
		);

		$fields->submit([
			'a' => 'A updated',
			'b' => 'B updated',
		]);

		$this->assertSame([
			'a' => 'A updated',
			'b' => 'B updated'
		], $fields->toStoredValues());
	}

	public function testSubmitWithForceAndAComplexDisabledField(): void
	{
		$fields = new Fields(
			fields: [
				'a' => [
					'type'  => 'text',
					'value' => 'A',
				],
				'b' => [
					'type'     => 'date',
					'disabled' => true,
					'value'    => '2025-01-01',
				],
			],
			model: $this->model
		);

		$fields->submit(
			input: [
				'a' => 'A updated',
				'b' => '03.04.2025',
			],
			force: true
		);

		$this->assertSame([
			'a' => 'A updated',
			'b' => '2025-04-03',
		], $fields->toStoredValues(), 'The date field should still be able to format the value correctly even if it was disabled.');
	}

	public function testSubmitWithForceAndANoValueField(): void
	{
		$fields = new Fields(
			fields: [
				'a' => [
					'type'  => 'text',
					'value' => 'A',
				],
				'b' => [
					'type'  => 'info',
					'value' => 'B',
				],
			],
			model: $this->model
		);

		$fields->submit(
			input: [
				'a' => 'A updated',
				'b' => 'B updated',
			],
			force: true
		);

		$this->assertSame([
			'a' => 'A updated',
			'b' => 'B updated',
		], $fields->toStoredValues(), 'The info field has no value. Content with the same name is kept as passthrough.');
	}

	public function testSubmitWithPassthrough(): void
	{
		$fields = new Fields(
			fields: [
				'a' => [
					'type' => 'text',
				],
			],
			model: $this->model
		);

		$input = [
			'a' => 'A',
			'b' => 'B',
		];

		$fields->submit($input, passthrough: false);

		$this->assertSame([
			'a' => 'A',
		], $fields->toStoredValues(), 'Unknown fields are not included');

		$fields->submit($input, passthrough: true);

		$this->assertSame([
			'a' => 'A',
			'b' => 'B'
		], $fields->toStoredValues(), 'Unknown fields are included');
	}

	public function testToArray(): void
	{
		$fields = new Fields([
			'a' => [
				'type'  => 'text',
			],
			'b' => [
				'type'  => 'text',
			],
		], $this->model);

		$this->assertSame(['a' => 'a', 'b' => 'b'], $fields->toArray(fn ($field) => $field->name()));
	}

	public function testToFormValues(): void
	{
		$fields = new Fields([
			'a' => [
				'type'  => 'text',
				'value' => 'Value a'
			],
			'b' => [
				'type'  => 'text',
				'value' => 'Value b'
			],
		], $this->model);

		$this->assertSame(['a' => 'Value a', 'b' => 'Value b'], $fields->toFormValues());
	}

	public function testToFormValuesWithNonValueField(): void
	{
		$fields = new Fields([
			'a' => [
				'type' => 'info',
			],
			'b' => [
				'type' => 'text',
			],
		], $this->model);

		$fields->fill([
			'a' => 'Value a',
			'b' => 'Value b',
		]);

		// the value for the field without a value is kept as passthrough
		$this->assertSame([
			'b' => 'Value b',
			'a' => 'Value a',
		], $fields->toFormValues());
	}

	public function testToProps(): void
	{
		$this->setUpSingleLanguage();
		$this->app->impersonate('kirby');

		$fields = new Fields(
			fields: [
				'a' => [
					'type'    => 'text',
					'value'   => 'A',
					'default' => 'Default A',
				]
			],
			model: $this->model
		);

		$this->assertSame([
			'a' => [
				'autofocus'  => false,
				'counter'    => true,
				'disabled'   => false,
				'font'       => 'sans-serif',
				'hidden'     => false,
				'label'      => 'A',
				'name'       => 'a',
				'preselect'  => false,
				'required'   => false,
				'saveable'   => true,
				'translate'  => true,
				'type'       => 'text',
				'width'      => '1/1',
			],
		], $fields->toProps());
	}

	public function testToPropsForNonTranslatableField(): void
	{
		$this->setUpMultiLanguage();
		$this->app->impersonate('kirby');

		$fields = new Fields(
			fields: [
				'a' => [
					'translate' => false,
					'type'      => 'text',
					'value'     => 'A',
				],
				'b' => [
					'type'      => 'text',
					'value'     => 'B',
				]
			],
			model: $this->model,
			language: $this->app->language('de')
		);

		$props = $fields->toProps();

		$this->assertTrue($props['a']['disabled']);
		$this->assertFalse($props['a']['translate']);

		$this->assertFalse($props['b']['disabled']);
		$this->assertTrue($props['b']['translate']);
	}

	public function testToPropsWithDefaults(): void
	{
		$this->setUpSingleLanguage();
		$this->app->impersonate('kirby');

		$fields = new Fields(
			fields: [
				'a' => [
					'type'    => 'text',
					'value'   => 'A',
					'default' => 'Default A',
				]
			],
			model: $this->model
		);

		$this->assertSame([
			'a' => [
				'autofocus'  => false,
				'counter'    => true,
				'disabled'   => false,
				'font'       => 'sans-serif',
				'hidden'     => false,
				'label'      => 'A',
				'name'       => 'a',
				'preselect'  => false,
				'required'   => false,
				'saveable'   => true,
				'translate'  => true,
				'type'       => 'text',
				'width'      => '1/1',
				'default'    => 'Default A',
			],
		], $fields->toProps(defaults: true));
	}

	public function testToPropsWithDefaultsAndNonValueField(): void
	{
		$this->setUpSingleLanguage();
		$this->app->impersonate('kirby');

		$fields = new Fields(
			fields: [
				'a' => [
					'type' => 'info'
				]
			],
			model: $this->model
		);

		$this->assertArrayNotHasKey('default', $fields->toProps(defaults: true)['a']);
	}

	public function testToPropsWithoutUpdatePermission(): void
	{
		$this->setUpSingleLanguage();

		$fields = new Fields(
			fields: [
				'a' => [
					'type'  => 'text',
					'value' => 'A'
				]
			],
			model: $this->model
		);

		$this->assertTrue($fields->toProps()['a']['disabled']);
	}

	public function testToPropsWithWhen(): void
	{
		$this->setUpSingleLanguage();
		$this->app->impersonate('kirby');

		$fields = new Fields(
			fields: [
				'text' => ['type' => 'text'],
				'info' => ['type' => 'info'],
				'a'    => ['type' => 'text', 'when' => ['Text' => 'A']],
				'b'    => ['type' => 'text', 'when' => ['text' => 'A', 'info' => '']],
				'c'    => ['type' => 'text', 'when' => ['text' => 'A', 'info' => 'A']],
				'd'    => ['type' => 'text', 'when' => ['missing' => '']],
				'e'    => ['type' => 'text', 'when' => ['missing' => 'A']],
				'f'    => ['type' => 'info', 'when' => ['info' => 'A']],
				'g'    => ['type' => 'text', 'when' => ['missing' => []]]
			],
			model: $this->model
		);

		$props = $fields->toProps();

		$this->assertSame(['Text' => 'A'], $props['a']['when']);
		$this->assertFalse($props['a']['hidden']);

		$this->assertSame(['text' => 'A'], $props['b']['when']);
		$this->assertFalse($props['b']['hidden']);

		$this->assertTrue($props['c']['hidden']);

		$this->assertArrayNotHasKey('when', $props['d']);
		$this->assertFalse($props['d']['hidden']);

		$this->assertTrue($props['e']['hidden']);
		$this->assertTrue($props['f']['hidden']);
		$this->assertTrue($props['g']['hidden']);
	}

	public function testToPropsWithWhenInFilteredCollection(): void
	{
		$this->setUpSingleLanguage();
		$this->app->impersonate('kirby');

		$fields = new Fields(
			fields: [
				'a' => ['type' => 'text'],
				'b' => ['type' => 'text', 'when' => ['a' => 'A']]
			],
			model: $this->model
		);

		$props = $fields->filter(fn ($field) => $field->name() === 'b')->toProps();

		$this->assertSame(['a' => 'A'], $props['b']['when']);
		$this->assertFalse($props['b']['hidden']);
	}

	public function testToStoredValues(): void
	{
		$field = new class () extends InputField {
			protected mixed $value = null;

			public function toStoredValue(): mixed
			{
				return parent::toStoredValue() . ' stored';
			}
		};

		Field::$types['test'] = $field::class;

		$fields = new Fields([
			'a' => [
				'type'  => 'test',
				'value' => 'Value a'
			],
			'b' => [
				'type'  => 'test',
				'value' => 'Value b'
			],
		], $this->model);

		$this->assertSame(['a' => 'Value a', 'b' => 'Value b'], $fields->toFormValues());
		$this->assertSame(['a' => 'Value a stored', 'b' => 'Value b stored'], $fields->toStoredValues());
	}

	public function testToStoredValuesWithNonValueField(): void
	{
		$fields = new Fields([
			'a' => [
				'type' => 'info',
			],
			'b' => [
				'type' => 'text',
			],
		], $this->model);

		$fields->fill([
			'a' => 'Value a',
			'b' => 'Value b',
		]);

		// the value for the field without a value is kept as passthrough
		$this->assertSame([
			'b' => 'Value b',
			'a' => 'Value a',
		], $fields->toStoredValues());
	}

	public function testValidate(): void
	{
		$fields = new Fields(
			fields: [
				'a' => [
					'type'     => 'text',
					'required' => true,
				]
			],
			model: $this->model
		);

		$this->expectException(FormValidationException::class);
		$this->expectExceptionMessage('Please fix all form errors');

		$fields->validate();
	}

	public function testValidateWithListFieldErrors(): void
	{
		$fields = new Fields(
			fields: [
				'pages' => [
					'type' => 'pagelist',
					'min'  => 1
				]
			],
			model: $this->model
		);

		$this->assertArrayHasKey('pages', $fields->errors());
		$this->assertNull($fields->validate());
	}

	public function testValidateWithoutErrors(): void
	{
		$fields = new Fields(
			fields: [
				'a' => [
					'type' => 'text',
				]
			],
			model: $this->model
		);

		$this->assertNull($fields->validate());
	}
}
