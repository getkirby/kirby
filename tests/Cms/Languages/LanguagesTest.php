<?php

namespace Kirby\Cms;

use Kirby\Data\Data;
use Kirby\Exception\DuplicateException;
use Kirby\Filesystem\Dir;
use Kirby\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class LanguagesTest extends TestCase
{
	protected Languages $languages;

	protected function setUp(): void
	{
		$this->app = new App([
			'languages' => [
				[
					'code'    => 'en',
					'name'    => 'English',
					'default' => true,
					'locale'  => 'en_US',
					'url'     => '/',
				],
				[
					'code'    => 'de',
					'name'    => 'Deutsch',
					'locale'  => 'de_DE',
					'url'     => '/de',
				],
			]
		]);

		$this->languages = $this->app->languages();
	}

	public function testCodes(): void
	{
		$app = new App([
			'languages' => [
				[
					'code'    => 'en',
					'name'    => 'English',
					'default' => true,
					'locale'  => 'en_US',
					'url'     => '/',
				],
				[
					'code'    => 'de',
					'name'    => 'Deutsch',
					'locale'  => 'de_DE',
					'url'     => '/de',
				],
			]
		]);

		$this->assertSame(['en', 'de'], $app->languages()->codes());

		$app = new App();

		$this->assertSame(['default'], $app->languages()->codes());
	}

	public function testCreate(): void
	{
		$this->app->impersonate('kirby');

		$language = $this->app->languages()->create([
			'code' => 'tr'
		]);

		$this->assertSame('tr', $language->code());
		$this->assertFalse($language->isDefault());
		$this->assertSame('ltr', $language->direction());
		$this->assertSame('tr', $language->name());
		$this->assertSame('/tr', $language->url());
	}

	public function testDefault(): void
	{
		$this->assertSame('en', $this->languages->default()->code());
	}

	public function testEnsureInMultiLanguageMode(): void
	{
		$languages = Languages::ensure();

		$this->assertCount(2, $languages);
		$this->assertSame('en', $languages->first()->code());
		$this->assertSame('de', $languages->last()->code());
	}

	public function testEnsureInSingleLanguageMode(): void
	{
		new App();

		$languages = Languages::ensure();

		$this->assertCount(1, $languages);
		$this->assertSame('en', $languages->first()->code());
	}

	public static function localeProvider(): array
	{
		return [
			'exact code'         => ['fr', 'fr'],
			'exact before first' => ['pt-br', 'pt-br'],
			'other notation'     => ['pt_BR', 'pt-br'],
			'with region'        => ['sv_SE', 'sv'],
			'without region'     => ['pt', 'pt-pt'],
			'unknown'            => ['de', null],
		];
	}

	#[DataProvider('localeProvider')]
	public function testFindByLocale(string $locale, string|null $expected): void
	{
		$languages = new Languages(array_map(
			fn (string $code) => new Language(['code' => $code]),
			['en', 'fr', 'sv', 'pt-pt', 'pt-br']
		));

		$this->assertSame($expected, $languages->findByLocale($locale)?->code());
	}

	public function testFindByPath(): void
	{
		$this->assertSame('de', $this->languages->findByPath('de')->code());
		$this->assertSame('de', $this->languages->findByPath('de/foo')->code());
		$this->assertNull($this->languages->findByPath('deutsch'));
		$this->assertNull($this->languages->findByPath('foo'));
		$this->assertNull($this->languages->findByPath(null));
	}

	public function testLoad(): void
	{
		$this->assertCount(2, $this->languages);
		$this->assertSame(['en', 'de'], $this->languages->codes());
		$this->assertSame('en', $this->languages->default()->code());
	}

	public function testLoadFromFiles(): void
	{
		$this->app->clone([
			'roots' => [
				'languages' => static::tmp()
			]
		]);

		Data::write(static::tmp() . '/en.php', [
			'code' => 'en',
			'default' => true
		]);

		Data::write(static::tmp() . '/de.php', [
			'code' => 'de'
		]);

		$languages = Languages::load();

		$this->assertCount(2, $languages);
		$this->assertSame(['de', 'en'], $languages->codes());
		$this->assertSame('en', $languages->default()->code());

		Dir::remove(static::tmp());
	}

	public function testMultipleDefault(): void
	{
		$this->expectException(DuplicateException::class);

		new App([
			'languages' => [
				[
					'code'    => 'en',
					'name'    => 'English',
					'default' => true,
					'locale'  => 'en_US',
					'url'     => '/',
				],
				[
					'code'    => 'de',
					'name'    => 'Deutsch',
					'default' => true,
					'locale'  => 'de_DE',
					'url'     => '/de',
				],
			]
		]);
	}
}
