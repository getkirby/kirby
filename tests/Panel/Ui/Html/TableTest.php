<?php

namespace Kirby\Panel\Ui\Html;

use Kirby\Panel\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Table::class)]
#[CoversClass(TextPreview::class)]
#[CoversClass(UrlPreview::class)]
class TableTest extends TestCase
{
	public function testRender(): void
	{
		$table = new Table(
			columns: [
				'name'    => ['label' => 'Name', 'mobile' => true],
				'version' => ['label' => 'Version', 'width' => '1/3']
			],
			rows: [
				['name' => new TextPreview(value: 'Plugin'), 'version' => '1.0.0']
			]
		);

		$render = $table->render();

		$this->assertSame([
			'aria-disabled'   => false,
			'class'           => 'k-table',
			'data-responsive' => true
		], $render['attrs']);

		[$thead, $tbody] = $render['children'][0]['children'];

		$this->assertSame([
			'tag'   => 'th',
			'attrs' => [
				'data-column-id'  => 'version',
				'data-has-button' => false,
				'style'           => 'width: 33.33%',
				'class'           => 'k-table-column'
			],
			'children' => ['Version']
		], $thead['children'][0]['children'][1]);

		$this->assertTrue($thead['children'][0]['children'][0]['attrs']['data-mobile']);

		$row = $tbody['children'][0];
		$this->assertSame(['data-selecting' => false, 'data-selectable' => false, 'data-sortable' => false], $row['attrs']);
		$this->assertSame([
			'tag'   => 'td',
			'attrs' => [
				'class'          => 'k-table-cell k-table-column',
				'data-column-id' => 'name',
				'data-mobile'    => true,
				'style'          => 'width: auto'
			],
			'children' => [
				['tag' => 'p', 'attrs' => ['class' => 'k-text-field-preview'], 'children' => ['Plugin']]
			]
		], $row['children'][0]);
		$this->assertSame(['1.0.0'], $row['children'][1]['children']);
	}

	public function testRenderEmpty(): void
	{
		$table = new Table(columns: ['a' => [], 'b' => []], rows: [], empty: 'No rows');
		$tbody = $table->render()['children'][0]['children'][1];

		$this->assertSame([
			'tag'   => 'td',
			'attrs' => ['colspan' => 2, 'class' => 'k-table-empty'],
			'children' => ['No rows']
		], $tbody['children'][0]['children'][0]);
	}

	public function testRenderUrlPreview(): void
	{
		$render = new UrlPreview(value: ['href' => 'https://getkirby.com', 'text' => 'Kirby'])->render();

		$this->assertSame(['class' => 'k-url-field-preview', 'data-link' => true], $render['attrs']);
		$this->assertSame('https://getkirby.com', $render['children'][0]['attrs']['href']);
		$this->assertSame([['tag' => 'span', 'children' => ['Kirby']]], $render['children'][0]['children']);

		$render = new UrlPreview(value: null)->render();
		$this->assertFalse($render['attrs']['data-link']);
		$this->assertSame('span', $render['children'][0]['tag']);
	}
}
