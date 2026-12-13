<?php

namespace Kirby\Guards;

use Kirby\Cms\File;
use Kirby\Cms\Page;
use Kirby\Exception\AbilityException;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionMethod;

#[CoversClass(FileAbilities::class)]
class FileAbilitiesTest extends TestCase
{
	protected function abilities(): FileAbilities
	{
		$file = new File([
			'filename' => 'test.jpg',
			'parent'   => new Page(['slug' => 'test'])
		]);

		return new FileAbilities(
			model: $file,
			user: $this->createUser()
		);
	}

	public function testChangeTemplateWithMultipleBlueprints(): void
	{
		$this->app = $this->app->clone([
			'blueprints' => [
				'pages/test' => [
					'fields' => [
						'list-a' => [
							'type'      => 'filelist',
							'blueprint' => 'for-list/a'
						],
						'list-b' => [
							'type'      => 'filelist',
							'blueprint' => 'for-list/b'
						]
					]
				],
				'files/for-list/a' => [
					'title' => 'Type A'
				],
				'files/for-list/b' => [
					'title' => 'Type B'
				]
			]
		]);

		$page = new Page([
			'slug'     => 'test',
			'template' => 'test'
		]);

		$file = new File([
			'filename' => 'test.jpg',
			'parent'   => $page
		]);

		$abilities = new FileAbilities(
			model: $file,
			user: $this->createUser()
		);

		$this->assertGreaterThan(1, count($file->blueprints()));
		$this->assertNull($abilities->ensure('changeTemplate'));
	}

	public function testChangeTemplateWithSingleBlueprint(): void
	{
		$page = new Page(['slug' => 'test']);

		$file = new File([
			'filename' => 'test.jpg',
			'parent'   => $page
		]);

		$abilities = new FileAbilities(
			model: $file,
			user: $this->createUser()
		);

		$this->assertCount(1, $file->blueprints());

		$this->expectException(AbilityException::class);
		$this->expectExceptionCode('error.file.changeTemplate');

		$abilities->ensure('changeTemplate');
	}

	public function testError(): void
	{
		$abilities = $this->abilities();

		$this->expectException(AbilityException::class);
		$this->expectExceptionCode('error.file.test');

		$method = new ReflectionMethod($abilities, 'error');
		$method->invoke($abilities, 'test');
	}
}
