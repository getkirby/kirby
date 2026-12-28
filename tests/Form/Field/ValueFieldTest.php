<?php

namespace Kirby\Form\Field;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(ValueField::class)]
class ValueFieldTest extends TestCase
{
	public static function canStoreProvider(): array
	{
		$fields = ['fields' => ['title' => ['type' => 'text']]];
		$blocks = '[{"content":{"text":"<p>Hi</p>"},"id":"b1","isHidden":false,"type":"text"}]';

		return [
			// own values
			['blocks', [], $blocks, true],
			['date', [], '2026-01-02', true],
			['number', [], '1.5', true],
			['number', [], '0', true],
			['object', $fields, 'title: One', true],
			['select', ['options' => ['a', 'b']], 'a', true],
			['structure', $fields, "- \n  title: One", true],
			['text', [], 'Some text', true],
			['toggle', [], 'false', true],

			// empty values
			['text', [], null, false],
			['text', [], '', false],

			// values of other field types
			['blocks', [], 'Some text', false],
			['date', [], 'Some text', false],
			['number', [], 'Some text', false],
			['object', $fields, 'Some text', false],
			['structure', $fields, 'Some text', false],
			['structure', $fields, '#ff0000', false],
			['toggle', [], 'Some text', false],

			// invalid values
			['email', [], 'Some text', false],
			['select', ['options' => ['a', 'b']], 'c', false]
		];
	}

	#[DataProvider('canStoreProvider')]
	public function testCanStore(
		string $type,
		array $props,
		mixed $value,
		bool $expected
	): void {
		$field = $this->field($type, $props);
		$this->assertSame($expected, $field->canStore($value));
	}

	public function testCanStoreKeepsValue(): void
	{
		$field = $this->field('text', ['value' => 'Before']);
		$field->canStore('After');

		$this->assertSame('Before', $field->toFormValue());
	}
}
