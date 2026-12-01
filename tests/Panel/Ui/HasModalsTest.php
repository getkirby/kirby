<?php

namespace Kirby\Panel\Ui;

use Kirby\Cms\HasStringTemplate;
use Kirby\Cms\ModelWithContent;
use Kirby\Cms\Page;
use Kirby\TestCase;
use PHPUnit\Framework\Attributes\CoversTrait;

class HasModalsComponent
{
	use HasModals;
	use HasStringTemplate;

	public function __construct(
		public ModelWithContent|null $model = null
	) {
	}

	public function model(): ModelWithContent|null
	{
		return $this->model;
	}

	public function resolve(
		array|string|null $modal,
		bool $safe = true
	): array|string|null {
		return $this->modal($modal, $safe);
	}
}

#[CoversTrait(HasModals::class)]
class HasModalsTest extends TestCase
{
	protected function component(): HasModalsComponent
	{
		return new HasModalsComponent(new Page([
			'slug'    => 'test',
			'content' => ['title' => 'A & B']
		]));
	}

	public function testModalWithArray(): void
	{
		$this->assertSame(
			['url' => 'test/dialog', 'query' => ['select' => 'title']],
			$this->component()->resolve([
				'url'   => '{{ page.slug }}/dialog',
				'query' => ['select' => 'title']
			])
		);
	}

	public function testModalWithArrayWithoutUrl(): void
	{
		$modal = [
			'component' => 'k-text-dialog',
			'props'     => ['text' => '{{ page.slug }}']
		];

		$this->assertSame($modal, $this->component()->resolve($modal));
	}

	public function testModalWithNull(): void
	{
		$this->assertNull($this->component()->resolve(null));
	}

	public function testModalWithSafe(): void
	{
		$component = $this->component();

		$this->assertSame('A &amp; B', $component->resolve('{{ page.title }}'));
		$this->assertSame('A & B', $component->resolve('{{ page.title }}', safe: false));
		$this->assertSame(
			['url' => 'A & B'],
			$component->resolve(['url' => '{{ page.title }}'], safe: false)
		);
	}

	public function testModalWithString(): void
	{
		$this->assertSame(
			'test/dialog',
			$this->component()->resolve('{{ page.slug }}/dialog')
		);
	}
}
