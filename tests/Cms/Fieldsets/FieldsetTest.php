<?php

namespace Kirby\Cms;

use Kirby\Exception\InvalidArgumentException;
use Kirby\Form\Form;
use Kirby\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Fieldset::class)]
class FieldsetTest extends TestCase
{
	public function testConstruct(): void
	{
		$fieldset = new Fieldset([
			'type' => 'test'
		]);

		$this->assertSame('test', $fieldset->type());
		$this->assertSame('Test', $fieldset->name());
		$this->assertFalse($fieldset->disabled());
		$this->assertFalse($fieldset->editable());
		$this->assertNull($fieldset->icon());
		$this->assertTrue($fieldset->translate());
	}

	public function testConstructWithMissingType(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The fieldset type is missing');
		$fieldset = new Fieldset();
	}

	public function testDisabled(): void
	{
		$fieldset = new Fieldset([
			'type'     => 'test',
			'disabled' => true
		]);

		$this->assertTrue($fieldset->disabled());
	}

	public function testEditable(): void
	{
		$fieldset = new Fieldset([
			'type'   => 'test',
			'fields' => [
				'text' => [
					'type' => 'text'
				]
			]
		]);

		$this->assertTrue($fieldset->editable());
	}

	public function testEditableWhenDisabled(): void
	{
		$fieldset = new Fieldset([
			'type'     => 'test',
			'editable' => false,
			'fields'   => [
				'text' => [
					'type' => 'text'
				]
			]
		]);

		$this->assertFalse($fieldset->editable());
	}

	public function testFields(): void
	{
		$fieldset = new Fieldset([
			'type'   => 'test',
			'fields' => [
				'text' => [
					'type' => 'text'
				]
			]
		]);

		$this->assertSame('text', $fieldset->fields()['text']['type']);
	}

	public function testFieldsInTabs(): void
	{
		$fieldset = new Fieldset([
			'type'   => 'test',
			'tabs' => [
				'content' => [
					'fields' => [
						'text' => [
							'type' => 'text'
						]
					]
				]
			]
		]);

		$this->assertSame('text', $fieldset->fields()['text']['type']);
	}

	public function testFieldsInTabsWithDuplicateName(): void
	{
		$fieldset = new Fieldset([
			'type' => 'test',
			'tabs' => [
				'one' => [
					'fields' => [
						'shared' => ['type' => 'text']
					]
				],
				'two' => [
					'fields' => [
						'shared' => ['type' => 'number']
					]
				]
			]
		]);

		// the fields of all tabs end up in a single flat map, so the
		// second tab must not overwrite the field of the first one
		$fields = $fieldset->fields();

		$this->assertSame('text', $fields['shared']['type']);
		$this->assertSame('info', $fields['shared-duplicate-1']['type']);

		$tabs = $fieldset->tabs();

		$this->assertSame(['shared'], array_keys($tabs['one']['fields']));
		$this->assertSame(['shared-duplicate-1'], array_keys($tabs['two']['fields']));
	}

	public function testFieldsWithDisabledTabs(): void
	{
		$fieldset = new Fieldset([
			'type' => 'test',
			'tabs' => [
				'content' => false
			]
		]);

		$this->assertSame([], $fieldset->tabs());
		$this->assertSame([], $fieldset->fields());
		$this->assertFalse($fieldset->editable());
	}

	public function testFieldsWithPermissions(): void
	{
		$fieldset = new Fieldset([
			'type'   => 'test',
			'fields' => [
				'text' => ['type' => 'text', 'permissions' => false]
			]
		]);

		$this->assertSame('info', $fieldset->fields()['text']['type']);
	}

	public function testFieldsWithQueryOptions(): void
	{
		$app = new App([
			'site'  => ['children' => [['slug' => 'a']]]
		]);

		$app->impersonate('kirby');

		$fieldset = new Fieldset([
			'type'   => 'test',
			'fields' => [
				'page' => [
					'type'    => 'select',
					'options' => 'site.children'
				]
			]
		]);

		// forms resolve the options for their own values,
		// only the Panel gets them rendered
		$this->assertSame('site.children', $fieldset->fields()['page']['options']);
		$this->assertSame('site.children', $fieldset->tabs()['content']['fields']['page']['options']);
		$this->assertSame(['a'], array_column($fieldset->toArray()['tabs']['content']['fields']['page']['options'], 'value'));
	}

	public function testForm(): void
	{
		$fieldset = new Fieldset([
			'type' => 'test',
		]);

		$form = $fieldset->form([
			'text' => [
				'type' => 'text'
			]
		]);

		$this->assertInstanceOf(Form::class, $form);
	}

	public function testIcon(): void
	{
		$fieldset = new Fieldset([
			'type' => 'test',
			'icon' => 'test'
		]);

		$this->assertSame('test', $fieldset->icon());
	}

	public function testLabel(): void
	{
		$fieldset = new Fieldset([
			'type'  => 'test',
			'label' => 'Test'
		]);

		$this->assertSame('Test', $fieldset->label());
	}

	public function testLabelWithTranslation(): void
	{
		$fieldset = new Fieldset([
			'type'  => 'test',
			'label' => [
				'en' => 'English',
				'de' => 'Deutsch'
			]
		]);

		$this->assertSame('English', $fieldset->label());
	}

	public function testModel(): void
	{
		$fieldset = new Fieldset([
			'type'   => 'test',
			'parent' => $model = new Page(['slug' => 'test'])
		]);

		$this->assertSame($model, $fieldset->model());
	}

	public function testName(): void
	{
		$fieldset = new Fieldset([
			'type'  => 'test',
			'name'  => 'test'
		]);

		$this->assertSame('test', $fieldset->name());
	}

	public function testNameFallbackType(): void
	{
		$fieldset = new Fieldset([
			'type'  => 'my-type',
			'name'  => []
		]);

		$this->assertSame('My type', $fieldset->name());
	}

	public function testNameFromTitle(): void
	{
		$fieldset = new Fieldset([
			'type'  => 'test',
			'title' => 'Test Title'
		]);

		$this->assertSame('Test Title', $fieldset->name());
	}

	public function testNameFromTitleTranslated(): void
	{
		$fieldset = new Fieldset([
			'type'  => 'test',
			'title' => [
				'en' => 'English name',
				'de' => 'Deutscher Name',
			]
		]);

		$this->assertSame('English name', $fieldset->name());
	}

	public function testNameFromType(): void
	{
		$fieldset = new Fieldset([
			'type'  => 'testFieldset',
		]);

		$this->assertSame('Test fieldset', $fieldset->name());
	}

	public function testNameTranslated(): void
	{
		$fieldset = new Fieldset([
			'type'  => 'test',
			'name'  => [
				'en' => 'English name',
				'de' => 'Deutscher Name',
			]
		]);

		$this->assertSame('English name', $fieldset->name());
	}

	public function testPreview(): void
	{
		$fieldset = new Fieldset([
			'type'    => 'test',
			'preview' => 'test'
		]);

		$this->assertSame('test', $fieldset->preview());
	}

	public function testTabs(): void
	{
		$fieldset = new Fieldset([
			'type' => 'test',
			'fields' => [
				'foo' => ['type' => 'text'],
				'bar' => ['type' => 'text']
			]
		]);

		$this->assertIsArray($fieldset->tabs());
		$this->assertArrayHasKey('content', $fieldset->tabs());
		$this->assertArrayHasKey('fields', $fieldset->tabs()['content']);
		$this->assertIsArray($fieldset->tabs()['content']['fields']);
		$this->assertCount(2, $fieldset->tabs()['content']['fields']);
	}

	public function testTabsWithAutoLabels(): void
	{
		$fieldset = new Fieldset([
			'type' => 'test',
			'tabs' => [
				'contentTab' => [],
				'settingsTab' => []
			]
		]);

		$this->assertSame('Content tab', $fieldset->tabs()['contentTab']['label']);
		$this->assertSame('Settings tab', $fieldset->tabs()['settingsTab']['label']);
	}

	public function testTabsWithNull(): void
	{
		$fieldset = new Fieldset([
			'type' => 'test',
			'tabs' => [
				'content' => null
			]
		]);

		$this->assertSame('Content', $fieldset->tabs()['content']['label']);
		$this->assertSame([], $fieldset->tabs()['content']['fields']);
	}

	public function testToArray(): void
	{
		$fieldset = new Fieldset([
			'type' => 'test',
		]);

		$expected = [
			'disabled'  => false,
			'editable'  => false,
			'icon'      => null,
			'label'     => null,
			'name'      => 'Test',
			'preview'   => null,
			'tabs'      => [
				'content' => [
					'fields' => []
				]
			],
			'translate' => true,
			'type'      => 'test',
			'unset'     => false,
			'wysiwyg'   => false,
		];

		$this->assertSame($expected, $fieldset->toArray());
	}

	public function testToArrayWithWhenInOtherTab(): void
	{
		$fieldset = new Fieldset([
			'type' => 'test',
			'tabs' => [
				'content' => [
					'fields' => [
						'a' => ['type' => 'text', 'when' => ['Toggle' => 'yes']],
						'b' => ['type' => 'text', 'when' => ['info' => 'yes']]
					]
				],
				'settings' => [
					'fields' => [
						'Toggle' => ['type' => 'text'],
						'info'   => ['type' => 'info']
					]
				]
			]
		]);

		$tabs = $fieldset->toArray()['tabs'];

		$this->assertSame(['a', 'b'], array_keys($tabs['content']['fields']));
		$this->assertSame(['toggle', 'info'], array_keys($tabs['settings']['fields']));

		$this->assertSame(['Toggle' => 'yes'], $tabs['content']['fields']['a']['when']);
		$this->assertFalse($tabs['content']['fields']['a']['hidden']);
		$this->assertTrue($tabs['content']['fields']['b']['hidden']);
	}

	public function testTranslate(): void
	{
		$fieldset = new Fieldset([
			'type'      => 'test',
			'translate' => false
		]);

		$this->assertFalse($fieldset->translate());
	}

	public function testType(): void
	{
		$fieldset = new Fieldset([
			'type' => 'test',
		]);

		$this->assertSame('test', $fieldset->type());
	}

	public function testUnset(): void
	{
		$fieldset = new Fieldset([
			'type'  => 'test',
			'unset' => true
		]);

		$this->assertTrue($fieldset->unset());
	}

	public function testWysiwyg(): void
	{
		$fieldset = new Fieldset([
			'type'    => 'test',
			'wysiwyg' => true
		]);

		$this->assertTrue($fieldset->wysiwyg());
	}
}
