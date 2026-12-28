<?php

namespace Kirby\Toolkit;

use Kirby\Cms\App;
use Kirby\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(I18n::class)]
class I18nTest extends TestCase
{
	protected function setUp(): void
	{
		// `Str::template()` boots an app if there is none,
		// which would reset `I18n::$translations` mid-test
		new App();

		I18n::$locale       = 'en';
		I18n::$load         = null;
		I18n::$fallback     = 'en';
		I18n::$translations = [];
	}

	public function testFallbacks(): void
	{
		I18n::$fallback = 'de';
		$this->assertSame(['de'], I18n::fallbacks());

		I18n::$fallback = ['de'];
		$this->assertSame(['de'], I18n::fallbacks());

		I18n::$fallback = ['en-us', 'en'];
		$this->assertSame(['en-us', 'en'], I18n::fallbacks());

		I18n::$fallback = null;
		$this->assertSame(['en'], I18n::fallbacks());

		I18n::$fallback = fn () => 'de';
		$this->assertSame(['de'], I18n::fallbacks());

		I18n::$fallback = fn () => ['de'];
		$this->assertSame(['de'], I18n::fallbacks());

		I18n::$fallback = fn () => ['de', 'en'];
		$this->assertSame(['de', 'en'], I18n::fallbacks());
	}

	public function testForm(): void
	{
		$this->assertSame('singular', I18n::form(1));
		$this->assertSame('plural', I18n::form(2));

		// simplified zero handling
		$this->assertSame('plural', I18n::form(0));

		// correct zero handling
		$this->assertSame('none', I18n::form(0, true));
	}

	public function testFormatNumber(): void
	{
		$this->assertSame('2', I18n::formatNumber(2));
		$this->assertSame('2', I18n::formatNumber(2, 'en'));
		$this->assertSame('2', I18n::formatNumber(2, 'de'));

		$this->assertSame('1,234,567', I18n::formatNumber(1234567));
		$this->assertSame('1,234,567', I18n::formatNumber(1234567, 'en'));
		$this->assertSame('1.234.567', I18n::formatNumber(1234567, 'de'));

		$this->assertSame('1,234,567.89', I18n::formatNumber(1234567.89));
		$this->assertSame('1,234,567.89', I18n::formatNumber(1234567.89, 'en'));
		$this->assertSame('1.234.567,89', I18n::formatNumber(1234567.89, 'de'));
	}

	public function testLocale(): void
	{
		I18n::$locale = 'de';
		$this->assertSame('de', I18n::locale());

		I18n::$locale = fn () => 'de';
		$this->assertSame('de', I18n::locale());

		I18n::$locale = null;
		$this->assertSame('en', I18n::locale());
	}

	public function testTemplate(): void
	{
		I18n::$translations = [
			'en' => [
				'template' => 'This is a {test}'
			]
		];
		$this->assertSame(
			'This is a test template',
			I18n::template('template', ['test' => 'test template'])
		);

		// with fallback
		I18n::$translations = [
			'en' => [
				'template' => 'This is a {test}'
			]
		];
		$this->assertSame(
			'This is a fallback',
			I18n::template('does-not-exist', 'This is a fallback', ['test' => 'test template'])
		);
		$this->assertSame(
			'This is a test fallback',
			I18n::template('does-not-exist', 'This is a {test}', ['test' => 'test fallback'])
		);

		// with locale
		I18n::$translations = [
			'en' => [
				'template' => 'This is a {test}'
			],
			'de' => [
				'template' => 'Das ist ein {test}'
			]
		];

		$this->assertSame(
			'Das ist ein test template',
			I18n::template('template', null, ['test' => 'test template'], 'de')
		);

		$this->assertSame(
			'Das ist ein test template',
			I18n::template('template', ['test' => 'test template'], null, 'de')
		);

		// without replace argument (no TypeError)
		I18n::$translations = [
			'en' => [
				'simple' => 'No placeholders here'
			]
		];
		$this->assertSame('No placeholders here', I18n::template('simple'));
	}

	public function testTranslateArray(): void
	{
		$this->assertSame('Save', I18n::translate(['en' => 'Save']));
	}

	public function testTranslateArrayFallbackLocales(): void
	{
		I18n::$locale = 'fr';
		I18n::$fallback = 'de';
		$this->assertSame(
			'Speichern',
			I18n::translate(
				['es' => 'Vamos', 'de' => 'Speichern'],
				['en' => 'Save']
			)
		);

		I18n::$fallback = ['es', 'de'];
		$this->assertSame(
			'Vamos',
			I18n::translate(
				['es' => 'Vamos', 'de' => 'Speichern'],
				['en' => 'Save']
			)
		);
	}

	public function testTranslateArrayFallbackLocalesFromFallbackArray(): void
	{
		I18n::$locale = 'fr';
		I18n::$fallback = 'en';
		$this->assertSame(
			'Save',
			I18n::translate(
				['es' => 'Vamos', 'de' => 'Speichern'],
				['en' => 'Save']
			)
		);

		I18n::$fallback = ['de', 'en'];
		$this->assertSame(
			'Speichern',
			I18n::translate(
				['es' => 'Vamos'],
				['en' => 'Save', 'de' => 'Speichern']
			)
		);
	}

	public function testTranslateArrayLanguageCode(): void
	{
		I18n::$locale = 'pt_BR';

		$translations = [
			'en'    => 'Hello',
			'pt'    => 'Olá',
			'pt-br' => 'Oi'
		];

		$this->assertSame('Oi', I18n::translate($translations));
		$this->assertSame('Oi', I18n::translate(null, $translations));

		// exact locale wins
		$translations['pt_BR'] = 'E aí';
		$this->assertSame('E aí', I18n::translate($translations));
	}

	public function testTranslateArrayShortLocale(): void
	{
		I18n::$locale = 'es_ES';
		$this->assertSame('Vamos', I18n::translate(['es' => 'Vamos']));

		I18n::$locale = 'es-mx';
		$this->assertSame('Vamos', I18n::translate(['en' => 'Let\'s go', 'es' => 'Vamos']));
	}

	public function testTranslateArrayWildcard(): void
	{
		I18n::$locale = 'de';

		I18n::$translations = [
			'de' => ['save' => 'Speichern']
		];

		$this->assertSame('Speichern', I18n::translate(['*' => 'save']));
	}

	public function testTranslateArrayWildcardWithZero(): void
	{
		I18n::$translations = [
			'en' => ['count' => '0']
		];

		$this->assertSame('0', I18n::translate(['de' => 'Keine', '*' => 'count']));
	}

	public function testTranslateArrayWithEmptyString(): void
	{
		$this->assertSame(
			'Keine',
			I18n::translate(['de' => 'Keine', 'en' => ''])
		);
	}

	public function testTranslateArrayWithFallbackArray(): void
	{
		// English is current locale, not in first array,
		// but in fallback array
		$this->assertSame(
			'Save',
			I18n::translate(['de' => 'Speichern'], ['en' => 'Save'])
		);
	}

	public function testTranslateArrayWithFallbackArrayShortLocale(): void
	{
		I18n::$locale = 'es_ES';
		$this->assertSame(
			'Vamos',
			I18n::translate(['de' => 'Speichern'], ['es' => 'Vamos'])
		);
	}

	public function testTranslateArrayWithFallbackFirstKey(): void
	{
		$this->assertSame(
			'Algunos',
			I18n::translate(
				['es' => 'Algunos', 'de' => 'Einige'],
				['es' => 'Alguna', 'de' => 'Einzige']
			)
		);

		$this->assertSame(
			'Alguna',
			I18n::translate(
				null,
				['es' => 'Alguna', 'de' => 'Einzige']
			)
		);
	}

	public function testTranslateArrayWithFallbackString(): void
	{
		$this->assertSame(
			'fallback',
			I18n::translate(['de' => 'Save'], 'fallback')
		);
	}

	public function testTranslateArrayWithZero(): void
	{
		$this->assertSame('0', I18n::translate(['de' => 'Keine', 'en' => '0']));
		$this->assertSame('0', I18n::translate(['de' => 'Keine', 'en' => 0]));

		// short locale
		I18n::$locale = 'es_ES';
		$this->assertSame('0', I18n::translate(['de' => 'Keine', 'es' => '0']));

		// from fallback array
		$this->assertSame(
			'0',
			I18n::translate(['de' => 'Keine'], ['de' => 'Keine', 'es' => '0'])
		);

		// from fallback locale
		I18n::$locale = 'fr';
		I18n::$fallback = ['es', 'en'];
		$this->assertSame(
			'0',
			I18n::translate(['de' => 'Keine', 'es' => '0', 'en' => 'None'])
		);
	}

	public function testTranslateCount(): void
	{
		I18n::$translations = [
			'en' => [
				'car' => ['No cars', 'One car', 'Two cars', 'Many cars']
			]
		];

		$this->assertSame('No cars', I18n::translateCount('car', 0));
		$this->assertSame('One car', I18n::translateCount('car', 1));
		$this->assertSame('Two cars', I18n::translateCount('car', 2));
		$this->assertSame('Many cars', I18n::translateCount('car', 3));
		$this->assertSame('Many cars', I18n::translateCount('car', 4));
	}

	public function testTranslateCountWithCallback(): void
	{
		I18n::$translations = [
			'en' => [
				'car' => fn ($count) => match ($count) {
					0       => 'No car',
					1       => 'One car',
					2, 3, 4 => 'Few cars',
					default => 'Many cars'
				}
			]
		];

		$this->assertSame('No car', I18n::translateCount('car', 0));
		$this->assertSame('One car', I18n::translateCount('car', 1));
		$this->assertSame('Few cars', I18n::translateCount('car', 2));
		$this->assertSame('Many cars', I18n::translateCount('car', 5));
	}

	public function testTranslateCountWithMissingTranslation(): void
	{
		I18n::$translations = [
			'en' => []
		];

		$this->assertNull(I18n::translateCount('car', 1));
	}

	public function testTranslateCountWithPlaceholders(): void
	{
		I18n::$translations = [
			'en' => [
				'car' => ['No cars', 'One car', '{{ count }} cars']
			],
			'de' => [
				'car' => ['Keine Autos', 'Ein Auto', '{{ count }} Autos']
			]
		];

		$this->assertSame('2 cars', I18n::translateCount('car', 2));
		$this->assertSame('3 cars', I18n::translateCount('car', 3));
		$this->assertSame('1,234,567 cars', I18n::translateCount('car', 1234567));
		$this->assertSame('1,234,567 cars', I18n::translateCount('car', 1234567, null));
		$this->assertSame('1,234,567 cars', I18n::translateCount('car', 1234567, null, true));
		$this->assertSame('1234567 cars', I18n::translateCount('car', 1234567, null, false));
		$this->assertSame('1.234.567 Autos', I18n::translateCount('car', 1234567, 'de'));
		$this->assertSame('1.234.567 Autos', I18n::translateCount('car', 1234567, 'de', true));
		$this->assertSame('1234567 Autos', I18n::translateCount('car', 1234567, 'de', false));
	}

	public function testTranslateCountWithStringTranslation(): void
	{
		I18n::$translations = [
			'en' => [
				'car'  => '{{ count }} car(s)',
				'bike' => '{ count } bike(s)'
			]
		];

		$this->assertSame('1 car(s)', I18n::translateCount('car', 1));
		$this->assertSame('2 car(s)', I18n::translateCount('car', 2));
		$this->assertSame('1 bike(s)', I18n::translateCount('bike', 1));
		$this->assertSame('2 bike(s)', I18n::translateCount('bike', 2));
	}

	public function testTranslateI18nKey(): void
	{
		I18n::$translations = [
			'en' => ['save' => 'Speichern']
		];

		$this->assertSame('Speichern', I18n::translate('save'));
		$this->assertNull(I18n::translate('invalid'));
	}

	public function testTranslateI18nKeyShortLocale(): void
	{
		I18n::$translations = [
			'en' => ['go' => 'Let\'s go'],
			'es' => ['go' => 'Vamos']
		];

		I18n::$locale = 'es_ES';
		$this->assertSame('Vamos', I18n::translate('go'));
	}

	public function testTranslateI18nKeyWithEmptyString(): void
	{
		I18n::$translations = [
			'en' => ['save' => 'Save'],
			'fr' => ['save' => '']
		];

		I18n::$locale = 'fr';
		$this->assertSame('Save', I18n::translate('save'));
	}

	public function testTranslateI18nKeyWithFallbackArrayArgument(): void
	{
		$this->assertSame('My fallback in array', I18n::translate('not.exist', [
			'de' => 'Notfalllösung',
			'en' => 'My fallback in array'
		]));
	}

	public function testTranslateI18nKeyWithFallbackLocales(): void
	{
		I18n::$translations = [
			'en' => [
				'save1' => 'Save1',
				'save2' => 'Save2'
			],
			'de' => [
				'save1' => 'Speichern1'
			]
		];

		I18n::$locale = 'fr';

		I18n::$fallback = 'en';
		$this->assertSame('Save1', I18n::translate('save1'));
		$this->assertSame('Save2', I18n::translate('save2'));

		I18n::$fallback = ['de', 'en'];
		$this->assertSame('Speichern1', I18n::translate('save1'));
		$this->assertSame('Save2', I18n::translate('save2'));
	}

	public function testTranslateI18nKeyWithFallbackStringArgument(): void
	{
		$this->assertSame('My fallback', I18n::translate('not.exist', 'My fallback'));
	}

	public function testTranslateI18nKeyWithZero(): void
	{
		I18n::$translations = [
			'en' => ['count' => 'None'],
			'fr' => ['count' => '0']
		];

		I18n::$locale = 'fr';
		$this->assertSame('0', I18n::translate('count'));

		// from fallback locale
		I18n::$locale = 'es';
		I18n::$fallback = ['fr', 'en'];
		$this->assertSame('0', I18n::translate('count'));
	}

	public function testTranslation(): void
	{
		I18n::$translations = [
			'en' => ['test' => 'yay'],
			'de' => ['test' => 'juhu'],
			'es' => ['test' => 'vamos']
		];

		I18n::$locale = 'en';
		$this->assertSame('yay', I18n::translate('test'));

		I18n::$locale = 'de';
		$this->assertSame('juhu', I18n::translate('test'));

		I18n::$locale = 'es_ES';
		$this->assertSame('vamos', I18n::translate('test'));

		I18n::$locale = 'es-mx';
		$this->assertSame('vamos', I18n::translate('test'));

		I18n::$locale = 'fr';
		I18n::$fallback = 'fr';
		$this->assertNull(I18n::translate('test'));
	}

	public function testTranslationLoad(): void
	{
		$translations = [
			'en' => ['test' => 'yay'],
			'de' => ['test' => 'juhu']
		];

		I18n::$load = fn ($locale) => $translations[$locale] ?? [];

		I18n::$locale = 'en';
		$this->assertSame('yay', I18n::translate('test'));

		I18n::$locale = 'de';
		$this->assertSame('juhu', I18n::translate('test'));

		I18n::$locale = 'fr';
		I18n::$fallback = 'fr';
		$this->assertNull(I18n::translate('test'));
	}

	public function testTranslationLoadEmptyOnce(): void
	{
		$calls = 0;

		I18n::$load = function () use (&$calls) {
			$calls++;
			return [];
		};

		$this->assertSame([], I18n::translation('fr'));
		$this->assertSame([], I18n::translation('fr'));
		$this->assertSame(1, $calls);
	}

	public function testTranslationRegisteredLater(): void
	{
		$this->assertSame([], I18n::translation('es_ES'));

		I18n::$translations['es'] = ['go' => 'Vamos'];
		$this->assertSame(['go' => 'Vamos'], I18n::translation('es_ES'));
	}

	public function testTranslations(): void
	{
		$this->assertSame([], I18n::translations());

		I18n::$translations = $translations = [
			'en' => ['foo' => 'bar']
		];

		$this->assertSame($translations, I18n::translations());
	}
}
