<?php

namespace Kirby\Content;

use Kirby\Cms\Language;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(TranslationStatus::class)]
class TranslationStatusTest extends TestCase
{
	protected function setBlueprint(array $fields): void
	{
		$this->app = $this->app->clone([
			'blueprints' => [
				'pages/article' => [
					'fields' => $fields
				]
			]
		]);

		$this->model = $this->app->page('a-page');
	}

	protected function setUpTextFields(int $count = 2): void
	{
		$this->setUpMultiLanguage();

		$fields = [];

		for ($i = 1; $i <= $count; $i++) {
			$fields['field' . $i] = ['type' => 'text'];
		}

		$this->setBlueprint($fields);
	}

	public function testDefaultLanguage(): void
	{
		$this->setUpTextFields();

		$this->model->version()->save([
			'field1' => 'One',
			'field2' => 'Two'
		], 'en');

		$status = $this->translationStatus('en');

		$this->assertTrue($status->isComplete());
		$this->assertSame(100.0, $status->progress());
		$this->assertSame(['field1' => 'One', 'field2' => 'Two'], $status->translated());
		$this->assertSame([], $status->untranslated());
	}

	public function testFullyTranslated(): void
	{
		$this->setUpTextFields();

		$this->model->version()->save([
			'field1' => 'One',
			'field2' => 'Two'
		], 'en');

		$this->model->version()->save([
			'field1' => 'Eins',
			'field2' => 'Zwei'
		], 'de');

		$status = $this->translationStatus('de');

		$this->assertTrue($status->isComplete());
		$this->assertSame(100.0, $status->progress());
		$this->assertSame(['field1' => 'Eins', 'field2' => 'Zwei'], $status->translated());
		$this->assertSame([], $status->untranslated());
	}

	public function testFullyTranslatedWithUnevenFieldCount(): void
	{
		// 100 / 11 * 11 is not exactly 100.0 as a float
		$this->setUpTextFields(11);

		$en = [];
		$de = [];

		for ($i = 1; $i <= 11; $i++) {
			$en['field' . $i] = 'English ' . $i;
			$de['field' . $i] = 'Deutsch ' . $i;
		}

		$this->model->version()->save($en, 'en');
		$this->model->version()->save($de, 'de');

		$status = $this->translationStatus('de');

		$this->assertTrue($status->isComplete());
		$this->assertEqualsWithDelta(100.0, $status->progress(), 0.0001);
	}

	public function testIgnoresContentWithoutField(): void
	{
		$this->setUpTextFields();
		$this->setBlueprint([
			'field1' => ['type' => 'text'],
			'field2' => ['type' => 'text'],
			'info'   => [
				'type' => 'info',
				'text' => 'Not a value field'
			]
		]);

		$this->model->version()->save([
			'field1'  => 'One',
			'field2'  => 'Two',
			'info'    => 'Info',
			'unknown' => 'Unknown',
			'uuid'    => 'my-uuid'
		], 'en');

		$this->model->version()->save([
			'field1'  => 'Eins',
			'field2'  => 'Zwei',
			'info'    => 'Info',
			'slug'    => 'eine-seite',
			'unknown' => 'Unknown'
		], 'de');

		$status = $this->translationStatus('de');

		$this->assertTrue($status->isComplete());
		$this->assertSame(100.0, $status->progress());
		$this->assertSame(['field1' => 'Eins', 'field2' => 'Zwei'], $status->translated());
		$this->assertSame([], $status->untranslated());
	}

	public function testIgnoresFieldsEmptyInDefaultLanguage(): void
	{
		$this->setUpTextFields(3);

		$this->model->version()->save([
			'field1' => 'One',
			'field2' => '',
			'field3' => ''
		], 'en');

		$this->model->version()->save([
			'field1' => 'Eins',
			'field2' => '',
			'field3' => 'Drei'
		], 'de');

		$status = $this->translationStatus('de');

		$this->assertTrue($status->isComplete());
		$this->assertSame(100.0, $status->progress());
		$this->assertSame(['field1' => 'Eins'], $status->translated());
		$this->assertSame([], $status->untranslated());
		$this->assertFalse($status->isTranslated('field2'));
		$this->assertFalse($status->isTranslated('field3'));

		$status = $this->translationStatus('en');

		$this->assertTrue($status->isComplete());
		$this->assertSame(['field1' => 'One'], $status->translated());
	}

	public function testIgnoresUntranslatableFields(): void
	{
		$this->setUpTextFields();
		$this->setBlueprint([
			'field1'   => ['type' => 'text'],
			'field2'   => ['type' => 'text'],
			'category' => [
				'type'      => 'text',
				'translate' => false
			]
		]);

		$this->model->version()->save([
			'field1'   => 'One',
			'field2'   => 'Two',
			'category' => 'News'
		], 'en');

		$this->model->version()->save([
			'field1' => 'Eins',
			'field2' => 'Zwei'
		], 'de');

		$status = $this->translationStatus('de');

		$this->assertTrue($status->isComplete());
		$this->assertSame(100.0, $status->progress());
		$this->assertSame(['field1' => 'Eins', 'field2' => 'Zwei'], $status->translated());
		$this->assertSame([], $status->untranslated());
		$this->assertFalse($status->isTranslated('category'));

		$status = $this->translationStatus('en');

		$this->assertTrue($status->isComplete());
		$this->assertSame(['field1' => 'One', 'field2' => 'Two'], $status->translated());
	}

	public function testIsTranslated(): void
	{
		$this->setUpTextFields();

		$this->model->version()->save([
			'field1' => 'One',
			'field2' => 'Two'
		], 'en');

		$this->model->version()->save([
			'field1' => 'Eins',
			'field2' => 'Two'
		], 'de');

		$status = $this->translationStatus('de');

		$this->assertTrue($status->isTranslated('field1'));
		$this->assertFalse($status->isTranslated('field2'));
		$this->assertFalse($status->isTranslated('does-not-exist'));
	}

	public function testNotTranslated(): void
	{
		$this->setUpTextFields();

		$this->model->version()->save([
			'field1' => 'One',
			'field2' => 'Two'
		], 'en');

		$this->model->version()->save([
			'field1' => 'One',
			'field2' => 'Two'
		], 'de');

		$status = $this->translationStatus('de');

		$this->assertFalse($status->isComplete());
		$this->assertSame(0.0, $status->progress());
		$this->assertSame([], $status->translated());
		$this->assertSame(['field1' => 'One', 'field2' => 'Two'], $status->untranslated());
	}

	public function testPartiallyTranslated(): void
	{
		$this->setUpTextFields();

		$this->model->version()->save([
			'field1' => 'One',
			'field2' => 'Two'
		], 'en');

		$this->model->version()->save([
			'field1' => 'Eins',
			'field2' => 'Two'
		], 'de');

		$status = $this->translationStatus('de');

		$this->assertFalse($status->isComplete());
		$this->assertSame(50.0, $status->progress());
		$this->assertSame(['field1' => 'Eins'], $status->translated());
		$this->assertSame(['field2' => 'Two'], $status->untranslated());
	}

	public function testWithoutFields(): void
	{
		$this->setUpMultiLanguage();
		$this->setBlueprint([
			'info' => [
				'type' => 'info',
				'text' => 'Nothing to translate'
			]
		]);

		$status = $this->translationStatus('de');

		$this->assertTrue($status->isComplete());
		$this->assertSame(100.0, $status->progress());
		$this->assertSame([], $status->translated());
		$this->assertSame([], $status->untranslated());
	}

	protected function translationStatus(string $language): TranslationStatus
	{
		return new TranslationStatus(
			model: $this->model,
			version: $this->model->version(),
			language: Language::ensure($language)
		);
	}
}
