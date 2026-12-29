<?php

namespace Kirby\Guards;

use Kirby\Cms\Language;
use Kirby\Exception\AbilityException;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(LanguageAbilities::class)]
class LanguageAbilitiesTest extends TestCase
{
	public function testDeleteWithDefaultLanguage(): void
	{
		$this->setUpMultiLanguage();

		$abilities = new LanguageAbilities(
			model: $this->app->language('en'),
			user: $this->createUser()
		);

		$this->expectException(AbilityException::class);
		$this->expectExceptionCode('error.language.delete.default');

		$abilities->ensure('delete');
	}

	public function testDeleteWithDefaultLanguageInLastPosition(): void
	{
		$this->app = $this->app->clone([
			'languages' => [
				[
					'code' => 'de'
				],
				[
					'code'    => 'en',
					'default' => true
				]
			]
		]);

		$abilities = new LanguageAbilities(
			model: $this->app->language('en'),
			user: $this->createUser()
		);

		$this->expectException(AbilityException::class);
		$this->expectExceptionCode('error.language.delete.default');

		$abilities->ensure('delete');
	}

	public function testDeleteWithLastDefaultLanguage(): void
	{
		$this->app = $this->app->clone([
			'languages' => [
				[
					'code'    => 'en',
					'default' => true
				]
			]
		]);

		$abilities = new LanguageAbilities(
			model: $this->app->language('en'),
			user: $this->createUser()
		);

		$this->assertNull($abilities->ensure('delete'));
	}

	public function testDeleteWithPlaceholderLanguage(): void
	{
		$abilities = new LanguageAbilities(
			model: Language::placeholder(),
			user: $this->createUser()
		);

		$this->expectException(AbilityException::class);
		$this->expectExceptionCode('error.language.delete.placeholder');

		$abilities->ensure('delete');
	}

	public function testDeleteWithTranslation(): void
	{
		$this->setUpMultiLanguage();

		$abilities = new LanguageAbilities(
			model: $this->app->language('de'),
			user: $this->createUser()
		);

		$this->assertNull($abilities->ensure('delete'));
	}

	public function testUpdateWithPlaceholderLanguage(): void
	{
		$abilities = new LanguageAbilities(
			model: Language::placeholder(),
			user: $this->createUser()
		);

		$this->expectException(AbilityException::class);
		$this->expectExceptionCode('error.language.update.placeholder');

		$abilities->ensure('update');
	}
}
