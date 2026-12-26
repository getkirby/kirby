<?php

namespace Kirby\Form\Field;

use Kirby\Exception\InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(EntriesField::class)]
class EntriesFieldTest extends TestCase
{
	public function testCanStore(): void
	{
		$field = $this->field('entries');

		$this->assertTrue($field->canStore("- One\n- Two"));
		$this->assertTrue($field->canStore(['One', 'Two']));
		$this->assertFalse($field->canStore('Some text'));
		$this->assertFalse($field->canStore("- \n  title: One"));
	}

	public function testDefault(): void
	{
		$field = $this->field('entries', [
			'default' => $defaults = [
				'Some text 1',
				'Some text 2',
				'Some text 3',
			]
		]);

		$this->assertSame($defaults, $field->default());
	}

	public function testEmpty(): void
	{
		$field = $this->field('entries', [
			'empty' => $value = 'Custom empty text'
		]);

		$this->assertSame($value, $field->empty());
	}

	public function testField(): void
	{
		$field = $this->field('entries');
		$this->assertSame(['type' => 'text'], $field->field());
	}

	public function testFieldArrayOne(): void
	{
		$field = $this->field('entries', [
			'field' => $props = [
				'type'   => 'color',
				'format' => 'hsl'
			]
		]);

		$this->assertSame($props, $field->field());
	}

	public function testFieldArrayTwo(): void
	{
		$field = $this->field('entries', [
			'field' => $props = [
				'type'      => 'text',
				'minlength' => '100',
				'maxlength' => '1000'
			]
		]);

		$this->assertSame($props, $field->field());
	}

	public function testFieldCounter(): void
	{
		$field = $this->field('entries', [
			'field' => [
				'type'    => 'text',
				'counter' => true
			]
		]);

		$this->assertArrayNotHasKey('counter', $field->field());
	}

	public function testFieldLabel(): void
	{
		$field = $this->field('entries', [
			'field' => [
				'type'  => 'text',
				'label' => 'Test'
			]
		]);

		$this->assertArrayNotHasKey('label', $field->field());
	}

	public function testFieldPropsDefault(): void
	{
		$field = $this->field('entries', [
			'field' => [
				'type'    => 'text',
				'default' => 'Some default text'
			]
		]);

		$this->assertSame('Some default text', $field->fieldProps()['default']);
		$this->assertSame('Some default text', $field->props()['field']['default']);
	}

	public function testFieldPropsWithoutDefault(): void
	{
		$field = $this->field('entries', [
			'field' => 'text'
		]);

		$this->assertSame('', $field->fieldProps()['default']);
	}

	public function testFieldString(): void
	{
		$field = $this->field('entries', [
			'field' => 'url'
		]);

		$this->assertSame(['type' => 'url'], $field->field());
	}

	public static function supportsProvider(): array
	{
		return [
			['color', true],
			['date', true],
			['email', true],
			['number', true],
			['select', true],
			['slug', true],
			['tel', true],
			['text', true],
			['time', true],
			['url', true],
			['blocks', false],
			['layout', false],
			['writer', false],
			['structure', false],
			['checkboxes', false],
			['files', false],
			['gap', false],
			['headline', false],
			['hidden', false],
			['info', false],
			['line', false],
			['link', false],
			['list', false],
			['multiselect', false],
			['object', false],
			['pages', false],
			['radio', false],
			['range', false],
			['tags', false],
			['textarea', false],
			['toggle', false],
			['toggles', false],
			['users', false],
		];
	}

	#[DataProvider('supportsProvider')]
	public function testFieldSupportedFields($type, $expected): void
	{
		$field = $this->field('entries', [
			'field' => $type,
		]);

		if ($expected === true) {
			$this->assertSame($type, $field->field()['type']);
			$this->assertTrue($field->isValid());
		} else {
			$this->expectException(InvalidArgumentException::class);
			$this->expectExceptionMessage('"' . $type . '" field type is not supported for the entries field');
			$field->field();
		}
	}

	public static function validationsProvider(): array
	{
		return [
			['color', '#000000', true],
			['color', 'invalid', false],

			['date', '2025-02-01', true],

			['email', 'support@getkirby.com', true],
			['email', 'invalid@host', false],

			['number', 1, true],

			['select', 'web', false],

			[
				[
					'type'    => 'select',
					'options' => ['web', 'print'],
				],
				'web',
				true
			],

			['slug', 'page-slug', true],

			['tel', '+49123456789', true],

			['text', 'some text', true],

			['time', '20:00', true],

			['url', 'https://getkirby.com', true],
			['url', 'invalid.host', false],
		];
	}

	#[DataProvider('validationsProvider')]
	public function testIsValid($type, $value, $expected): void
	{
		$field = $this->field('entries', [
			'value'    => [$value],
			'field'    => $type,
			'required' => true
		]);

		$this->assertSame($expected, $field->isValid());

		if ($expected === false) {
			$this->assertSame([
				'entries' => 'There\'s an error on the "Entries" field in row 1'
			], $field->errors());
		}
	}

	public function testMax(): void
	{
		$field = $this->field('entries', [
			'max'   => 3,
			'value' => [],
		]);

		$this->assertSame(3, $field->max());
		$this->assertTrue($field->isValid());
	}

	public function testMaxInvalid(): void
	{
		$field = $this->field('entries', [
			'max'   => 1,
			'value' => [
				'https://getkirby.com',
				'https://forum.getkirby.com',
				'https://plugins.getkirby.com',
			],
		]);

		$this->assertSame(1, $field->max());
		$this->assertFalse($field->isValid());
		$this->assertSame($field->errors()['entries'], 'You must not add more than one entry');
	}

	public function testMaxValid(): void
	{
		$field = $this->field('entries', [
			'max'   => 3,
			'value' => [
				'https://getkirby.com',
				'https://forum.getkirby.com',
				'https://plugins.getkirby.com',
			],
		]);

		$this->assertSame(3, $field->max());
		$this->assertTrue($field->isValid());
	}

	public function testMin(): void
	{
		$field = $this->field('entries', [
			'min'   => 3,
			'value' => '[]'
		]);

		$this->assertSame(3, $field->min());
		$this->assertTrue($field->isRequired());
		$this->assertFalse($field->isValid());
		$this->assertSame($field->errors()['entries'], 'You must add at least 3 entries');
	}

	public function testMinInvalid(): void
	{
		$field = $this->field('entries', [
			'min'   => 3,
			'value' => [
				'https://getkirby.com'
			]
		]);

		$this->assertSame(3, $field->min());
		$this->assertTrue($field->isRequired());
		$this->assertFalse($field->isValid());
		$this->assertSame($field->errors()['entries'], 'You must add at least 3 entries');
	}

	public function testMinValid(): void
	{
		$field = $this->field('entries', [
			'min'   => 2,
			'value' => [
				'https://getkirby.com',
				'https://forum.getkirby.com'
			]
		]);

		$this->assertSame(2, $field->min());
		$this->assertTrue($field->isRequired());
		$this->assertTrue($field->isValid());
	}

	public function testProps(): void
	{
		$field = $this->field('entries');
		$props = $field->props();

		$this->assertIsArray($props);
		$this->assertNull($props['empty']);
		$this->assertNull($props['max']);
		$this->assertNull($props['min']);
		$this->assertFalse($props['autofocus']);
		$this->assertFalse($props['disabled']);
		$this->assertNull($props['help']);
		$this->assertSame('Entries', $props['label']);
		$this->assertSame('entries', $props['name']);
		$this->assertFalse($props['required']);
		$this->assertTrue($props['saveable']);
		$this->assertTrue($props['sortable']);
		$this->assertTrue($props['translate']);
		$this->assertSame('entries', $props['type']);
		$this->assertSame('1/1', $props['width']);

		$fieldProps = $props['field'];
		$this->assertIsArray($fieldProps);
		$this->assertFalse($fieldProps['autofocus']);
		$this->assertTrue($fieldProps['counter']);
		$this->assertFalse($fieldProps['disabled']);
		$this->assertSame('sans-serif', $fieldProps['font']);
		$this->assertFalse($fieldProps['hidden']);
		$this->assertSame('0', $fieldProps['name']);
		$this->assertFalse($fieldProps['required']);
		$this->assertTrue($fieldProps['saveable']);
		$this->assertTrue($fieldProps['translate']);
		$this->assertSame('text', $fieldProps['type']);
		$this->assertSame('1/1', $fieldProps['width']);
	}

	public function testRequiredInvalid(): void
	{
		$field = $this->field('entries', [
			'required' => true
		]);

		$this->assertFalse($field->isValid());
		$this->assertSame(1, $field->min());
	}

	public function testRequiredValid(): void
	{
		$field = $this->field('entries', [
			'value'    => [
				'https://getkirby.com'
			],
			'required' => true
		]);

		$this->assertTrue($field->isValid());
		$this->assertSame(1, $field->min());
	}

	public function testReset(): void
	{
		$value = [
			'https://getkirby.com',
			'https://forum.getkirby.com',
			'https://plugins.getkirby.com',
		];

		$field = $this->field('entries');

		$field->fill($value);

		$this->assertSame($value, $field->toFormValue());

		$field->reset();

		$this->assertSame([], $field->toFormValue());
	}

	public function testSortable(): void
	{
		$field = $this->field('entries', [
			'sortable' => false
		]);

		$this->assertFalse($field->sortable());
	}

	public function testToStoredValue(): void
	{
		$value = [
			'Text',
			'Some text',
			'Another text',
		];

		$field = $this->field('entries', [
			'value' => $value
		]);

		$this->assertSame(
			$value,
			$field->toStoredValue()
		);

		// empty tests
		$field->fill(null);
		$this->assertSame([], $field->toStoredValue());

		$field->fill('');
		$this->assertSame([], $field->toStoredValue());

		$field->fill([]);
		$this->assertSame([], $field->toStoredValue());
	}
}
