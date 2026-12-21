<?php

namespace Kirby\Form\Field;

use Kirby\Api\Api;
use Kirby\Cms\App;
use Kirby\Exception\Exception;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Exception\PermissionException;
use Kirby\Toolkit\HtmlString;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(FileListField::class)]
#[CoversClass(ModelListField::class)]
class FileListFieldTest extends TestCase
{
	protected function setUp(): void
	{
		parent::setUp();

		$this->app = new App([
			'blueprints' => [
				'files/image' => [
					'fields' => [
						'alt'     => ['type' => 'text'],
						'altTags' => ['type' => 'tags'],
						'tags'    => ['type' => 'tags']
					]
				]
			],
			'site' => [
				'children' => [
					[
						'slug'  => 'photography',
						'files' => [
							[
								'filename' => 'a.jpg',
								'content'  => ['alt' => 'Alt A', 'alttags' => 'c, d', 'tags' => 'a, b', 'caption' => 'Caption A'],
								'template' => 'image'
							],
							[
								'filename' => 'b.jpg',
								'content'  => ['alt' => 'Alt B', 'tags' => 'a, b', 'caption' => 'Caption B'],
								'template' => 'image'
							],
							[
								'filename' => 'c.jpg',
								'content'  => ['alt' => 'Alt C', 'tags' => 'a, b', 'caption' => 'Caption C'],
								'template' => 'image'
							]
						],
						'children' => [
							['slug' => 'trees']
						]
					]
				]
			]
		]);

		$this->app->impersonate('kirby');
	}

	protected function filelist(array $attr = []): FileListField
	{
		return new FileListField(...[
			'model' => $this->app->page('photography'),
			'name'  => 'gallery',
			...$attr
		]);
	}

	public function testAccept(): void
	{
		// without a blueprint, the upload dialog accepts anything
		$this->assertNull($this->filelist()->accept());

		$field = $this->filelist(['blueprint' => 'image']);
		$this->assertSame('*', $field->accept());
	}

	public function testAcceptedFileBlueprints(): void
	{
		$field = $this->filelist(['blueprint' => 'image']);
		$this->assertSame(['image'], $field->acceptedFileBlueprints());
	}

	public function testAcceptedFileBlueprintsWithoutBlueprint(): void
	{
		$field = $this->filelist();
		$this->assertSame(['default', 'image'], $field->acceptedFileBlueprints());
	}

	public function testApi(): void
	{
		$patterns = array_column($this->filelist()->api(), 'pattern');
		$this->assertSame(['', 'delete', 'sort'], $patterns);
	}

	public function testApiDelete(): void
	{
		$field  = $this->filelist(['batch' => true]);
		$routes = array_column($field->api(), null, 'pattern');
		$api    = new Api([
			'requestData' => [
				'body' => ['ids' => ['photography/a.jpg']]
			]
		]);

		$this->assertTrue($routes['delete']['action']->call($api));
		$this->assertCount(2, $this->app->page('photography')->files());
	}

	public function testApiState(): void
	{
		$_GET['page'] = '2';

		$field  = $this->filelist(['limit' => 2]);
		$routes = array_column($field->api(), null, 'pattern');
		$state  = $routes['']['action']();

		$this->assertSame(2, $state['pagination']['page']);
		$this->assertSame(3, $state['pagination']['total']);
		$this->assertCount(1, $state['models']);
		$this->assertArrayHasKey('upload', $state);
	}

	public function testBlueprint(): void
	{
		$this->assertNull($this->filelist()->blueprint());

		$field = $this->filelist(['blueprint' => 'cover']);
		$this->assertSame('cover', $field->blueprint());
	}

	public function testBlueprintWithAlias(): void
	{
		$field = $this->filelist(['template' => 'cover']);
		$this->assertSame('cover', $field->blueprint());

		// the option's own name wins
		$field = $this->filelist(['blueprint' => 'image', 'template' => 'cover']);
		$this->assertSame('image', $field->blueprint());
	}

	public function testCollectorDefaultOrder(): void
	{
		$this->app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug'  => 'photography',
						'files' => [
							['filename' => 'a.jpg', 'content' => ['sort' => 3]],
							['filename' => 'b.jpg', 'content' => ['sort' => 1]],
							['filename' => 'c.jpg', 'content' => ['sort' => 2]]
						]
					]
				]
			]
		]);

		$this->app->impersonate('kirby');

		$this->assertSame(
			['photography/b.jpg', 'photography/c.jpg', 'photography/a.jpg'],
			array_column($this->filelist()->data(), 'id')
		);

		// a query keeps its own order
		$this->assertSame(
			['photography/c.jpg', 'photography/b.jpg', 'photography/a.jpg'],
			array_column($this->filelist(['query' => 'page.files.flip'])->data(), 'id')
		);
	}

	public function testCollectorWhileSearching(): void
	{
		$_GET['searchterm'] = 'tree';

		$this->app = $this->app->clone([
			'site' => [
				'children' => [
					[
						'slug'  => 'photography',
						'files' => [
							['filename' => 'a.jpg', 'content' => ['alt' => 'Old tree', 'sort' => 1]],
							['filename' => 'b.jpg', 'content' => ['alt' => 'Tree', 'sort' => 2]]
						]
					]
				]
			]
		]);

		$this->app->impersonate('kirby');

		// search results keep their ranking
		$this->assertSame(
			['photography/b.jpg', 'photography/a.jpg'],
			array_column($this->filelist(['search' => true])->data(), 'id')
		);
	}

	public function testColumns(): void
	{
		$field = $this->filelist(['layout' => 'table']);

		$this->assertSame(['image', 'title'], array_keys($field->columns()));
	}

	public function testColumnsCustom(): void
	{
		$field = $this->filelist([
			'columns' => [
				'alt'      => true,
				'caption'  => ['label' => 'Text'],
				'hidden'   => false,
				'title'    => ['label' => 'Filename']
			],
			'layout' => 'table'
		]);

		$columns = $field->columns();

		$this->assertSame(['image', 'title', 'alt', 'caption'], array_keys($columns));

		// a column without a label falls back to the column name
		$this->assertSame('Alt', $columns['alt']['label']);
		$this->assertSame('Text', $columns['caption']['label']);

		// the auto column can be extended
		$this->assertSame('Filename', $columns['title']['label']);
		$this->assertSame('url', $columns['title']['type']);
	}

	public function testColumnsCustomWithLabel(): void
	{
		$field = $this->filelist([
			'columns' => [
				'alt' => 'Alternative text'
			],
			'layout' => 'table'
		]);

		// a string is a shorthand for the label
		$this->assertSame('Alternative text', $field->columns()['alt']['label']);
	}

	public function testColumnsWithInfo(): void
	{
		$field = $this->filelist([
			'info'   => '{{ file.template }}',
			'layout' => 'table'
		]);

		$this->assertSame(['image', 'title', 'info'], array_keys($field->columns()));
	}

	public function testColumnsWithoutImage(): void
	{
		$field = $this->filelist([
			'image'  => false,
			'layout' => 'table'
		]);

		$this->assertSame(['title'], array_keys($field->columns()));
	}

	public function testColumnsWithoutTableLayout(): void
	{
		$this->assertSame([], $this->filelist()->columns());
	}

	public function testColumnsWithoutText(): void
	{
		$field = $this->filelist([
			'layout' => 'table',
			'text'   => ''
		]);

		$this->assertSame(['image'], array_keys($field->columns()));
	}

	public function testColumnsWithTypes(): void
	{
		$field = $this->filelist([
			'columns' => ['alt' => true],
			'layout'  => 'table'
		]);

		// the type is resolved from the blueprint of the entries
		$this->assertSame('text', $field->columns()['alt']['type']);
	}

	public function testColumnsWithTypesWithoutFiles(): void
	{
		$field = $this->filelist([
			'blueprint' => 'does-not-exist',
			'columns'   => ['alt' => true],
			'layout'    => 'table'
		]);

		// without entries there is no blueprint to resolve the type from
		$this->assertArrayNotHasKey('type', $field->columns()['alt']);
	}

	public function testColumnsWithZeroAsText(): void
	{
		$field = $this->filelist([
			'layout' => 'table',
			'text'   => '0'
		]);

		$this->assertSame(['image', 'title'], array_keys($field->columns()));
	}

	public function testData(): void
	{
		$data = $this->filelist()->data();

		$this->assertCount(3, $data);
		$this->assertSame('photography/a.jpg', $data[0]['id']);
		$this->assertInstanceOf(HtmlString::class, $data[0]['text']);
		$this->assertSame('a.jpg', (string)$data[0]['text']);
	}

	public function testDataWithTableLayout(): void
	{
		$field = $this->filelist([
			'columns' => [
				'alt'      => true,
				'filename' => ['value' => '{{ file.filename }}']
			],
			'layout' => 'table'
		]);

		$item = $field->data()[0];

		$this->assertSame([
			'text' => 'a.jpg',
			'href' => '/pages/photography/files/a.jpg'
		], $item['title']);

		// resolved from the content
		$this->assertSame('Alt A', $item['alt']);

		// resolved from the column query
		$this->assertSame('a.jpg', $item['filename']);
	}

	public function testDataWithTableLayoutAndFormValues(): void
	{
		// only the fields behind the columns are instantiated, but their
		// values still have to match what the full form would return
		$field = $this->filelist([
			'columns' => ['tags' => true],
			'layout'  => 'table'
		]);

		$this->assertSame(['a', 'b'], $field->data()[0]['tags']);
	}

	public function testDataWithTableLayoutAndFormValuesWithMixedCase(): void
	{
		// column ids and field names are matched case-insensitively
		$field = $this->filelist([
			'columns' => [
				'alttags' => true,
				'TAGS'    => true
			],
			'layout' => 'table'
		]);

		$item = $field->data()[0];

		$this->assertSame(['c', 'd'], $item['alttags']);
		$this->assertSame(['a', 'b'], $item['TAGS']);

		$field = $this->filelist([
			'columns' => ['altTags' => true],
			'layout'  => 'table'
		]);

		$this->assertSame(['c', 'd'], $field->data()[0]['altTags']);
	}

	public function testDataWithTableLayoutAndHtmlColumns(): void
	{
		$this->app->file('photography/a.jpg')->update([
			'alt' => '<img src=x onerror=alert(1)>'
		]);

		$field = $this->filelist([
			'columns' => [
				'alt'      => ['type' => 'html'],
				'caption'  => ['value' => '<b>{{ file.alt }}</b>'],
				'filename' => ['type' => 'html', 'value' => '<b>{{ file.alt }}</b>']
			],
			'layout' => 'table'
		]);

		$item = $field->data()[0];

		// `type: html` keeps the markup of the query
		// but escapes the values it inserts
		$this->assertInstanceOf(HtmlString::class, $item['filename']);
		$this->assertSame('<b>&lt;img src=x onerror=alert(1)&gt;</b>', $item['filename']->value());

		// content values stay plain strings,
		// which the html preview escapes
		$this->assertSame('<img src=x onerror=alert(1)>', $item['alt']);

		// other columns render as text in the Panel,
		// so escaping here would show up as entities
		$this->assertSame('<b><img src=x onerror=alert(1)></b>', $item['caption']);
	}

	public function testDataWithTableLayoutAndPassthroughValues(): void
	{
		// a column without a matching blueprint field
		// falls back to the raw content value
		$field = $this->filelist([
			'columns' => ['caption' => true],
			'layout'  => 'table'
		]);

		$this->assertSame('Caption A', $field->data()[0]['caption']);
	}

	public function testDataWithTableLayoutAndZeroQuery(): void
	{
		// "0" is a valid column query and must not fall back to the field
		$field = $this->filelist([
			'columns' => ['alt' => ['value' => '0']],
			'layout'  => 'table'
		]);

		$this->assertSame('0', $field->data()[0]['alt']);
	}

	public function testDeleteSelected(): void
	{
		$field = $this->filelist(['batch' => true]);

		$this->assertTrue($field->deleteSelected(['photography/a.jpg']));
		$this->assertCount(2, $this->app->page('photography')->files());
	}

	public function testDeleteSelectedBelowMin(): void
	{
		$field = $this->filelist([
			'batch' => true,
			'min'   => 3
		]);

		$this->expectException(Exception::class);
		$this->expectExceptionMessageIs('The "Gallery" field requires at least 3 files');

		$field->deleteSelected(['photography/a.jpg']);
	}

	public function testDeleteSelectedWithoutBatch(): void
	{
		$field = $this->filelist();

		$this->expectException(PermissionException::class);
		$this->expectExceptionMessageIs('The field does not support batch actions');

		$field->deleteSelected(['photography/a.jpg']);
	}

	public function testDeleteSelectedWithoutIds(): void
	{
		$field = $this->filelist();
		$this->assertTrue($field->deleteSelected([]));
	}

	public function testErrorsMax(): void
	{
		$field = $this->filelist(['max' => 2]);

		$this->assertFalse($field->validateMax());
		$this->assertSame(
			'You must not add more than 2 files to the "Gallery" field',
			$field->errors()['max']
		);
	}

	public function testErrorsMin(): void
	{
		$field = $this->filelist(['min' => 5]);

		$this->assertFalse($field->validateMin());
		$this->assertSame(
			'The "Gallery" field requires at least 5 files',
			$field->errors()['min']
		);
	}

	public function testErrorsWhenInactive(): void
	{
		$field = $this->filelist([
			'min'  => 5,
			'when' => ['other' => 'value']
		]);

		$this->assertSame([], $field->errors());
	}

	public function testErrorsWithoutLimits(): void
	{
		$this->assertSame([], $this->filelist()->errors());
	}

	public function testHasNoValue(): void
	{
		$field = $this->filelist();

		$this->assertFalse($field->hasValue());
		$this->assertFalse($field->props()['saveable']);
	}

	public function testImage(): void
	{
		$field = $this->filelist(['image' => ['back' => 'black']]);

		$this->assertSame(['back' => 'black'], $field->image());
		$this->assertSame('black', $field->data()[0]['image']['back']);
	}

	public function testImageDisabled(): void
	{
		$this->assertFalse($this->filelist(['image' => false])->image());
	}

	public function testImageQuery(): void
	{
		// a query string is a shortcut for the image source
		$field = $this->filelist(['image' => 'file.parent.image("b.jpg")']);

		$this->assertSame(['query' => 'file.parent.image("b.jpg")'], $field->image());

		// the query is resolved per entry
		$this->assertStringContainsString(
			'b.jpg',
			$field->data()[0]['image']['url']
		);
	}

	public function testIsFull(): void
	{
		$this->assertFalse($this->filelist()->isFull());
		$this->assertTrue($this->filelist(['max' => 3])->isFull());
	}

	public static function layoutProvider(): array
	{
		return [
			[null, 'list'],
			['list', 'list'],
			['cards', 'cards'],
			['cardlets', 'cardlets'],
			['table', 'table'],
			['does-not-exist', 'list']
		];
	}

	#[DataProvider('layoutProvider')]
	public function testLayout(string|null $layout, string $expected): void
	{
		$field = $this->filelist(['layout' => $layout]);
		$this->assertSame($expected, $field->layout());
	}

	public function testLimitDefault(): void
	{
		$this->assertSame(20, $this->filelist()->limit());
	}

	public function testLink(): void
	{
		$this->assertNull($this->filelist()->link());

		$field = $this->filelist(['parent' => 'page.children.first']);
		$this->assertSame('/pages/photography+trees', $field->link());
	}

	public function testLinkProp(): void
	{
		// the label only links to a parent that is not the model itself
		$this->assertNull($this->filelist()->props()['link']);

		$field = $this->filelist(['parent' => 'page.children.first']);
		$this->assertSame('/pages/photography+trees', $field->props()['link']);
	}

	public function testPagination(): void
	{
		$field = $this->filelist(['limit' => 2]);

		$this->assertSame([
			'limit'  => 2,
			'offset' => 0,
			'page'   => 1,
			'total'  => 3
		], $field->pagination());

		$this->assertCount(2, $field->data());
	}

	public function testPaginationFromRequest(): void
	{
		$_GET['page'] = '2';

		$field = $this->filelist(['limit' => 2]);

		$this->assertSame(2, $field->pagination()['page']);
		$this->assertCount(1, $field->data());
	}

	public function testPaginationFromRequestBelowOne(): void
	{
		$_GET['page'] = '-1';

		$field = $this->filelist(['limit' => 2]);

		$this->assertSame(1, $field->pagination()['page']);
		$this->assertCount(2, $field->data());
	}

	public function testParentModelDefault(): void
	{
		$this->assertSame('photography', $this->filelist()->parentModel()->id());
	}

	public function testParentModelFromQuery(): void
	{
		$field = $this->filelist(['parent' => 'page.children.first']);
		$this->assertSame('photography/trees', $field->parentModel()->id());
	}

	public function testParentModelInvalidType(): void
	{
		$field = $this->filelist(['parent' => 'site.index']);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('The parent for the field "gallery" has to be a page, site, file or user object');

		$field->parentModel();
	}

	public function testParentModelNotFound(): void
	{
		$field = $this->filelist(['parent' => 'site.find("does-not-exist")']);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageIs('The parent for the query "site.find("does-not-exist")" cannot be found in the field "gallery"');

		$field->parentModel();
	}

	public function testPropsWithoutBackendOptions(): void
	{
		$field = $this->filelist([
			'limit'    => 5,
			'sortable' => false,
			'sortBy'   => 'title desc'
		]);

		// limit and sorting are applied by the backend
		$props = $field->props();
		$this->assertArrayNotHasKey('limit', $props);
		$this->assertArrayNotHasKey('sortable', $props);
		$this->assertArrayNotHasKey('sortBy', $props);

		// but the options are still set
		$this->assertSame(5, $field->limit());
		$this->assertFalse($field->sortable());
		$this->assertSame('title desc', $field->sortBy());
	}

	public function testSearchDisabled(): void
	{
		$_GET['searchterm'] = 'a';

		$field = $this->filelist();

		$this->assertNull($field->searchterm());
		$this->assertCount(3, $field->data());
	}

	public function testSearchEnabled(): void
	{
		$_GET['searchterm'] = 'a.jpg';

		$field = $this->filelist(['search' => true]);

		$this->assertSame('a.jpg', $field->searchterm());
		$this->assertCount(1, $field->data());
	}

	public function testSortableDefault(): void
	{
		$this->assertTrue($this->filelist()->sortable());
	}

	public function testSortableDisabled(): void
	{
		$field = $this->filelist(['sortable' => false]);
		$this->assertFalse($field->sortable());
	}

	public function testSortableWhileSearching(): void
	{
		$_GET['searchterm'] = 'a';

		$field = $this->filelist(['search' => true]);
		$this->assertFalse($field->sortable());
	}

	public function testSortableWhileSearchingForZero(): void
	{
		$_GET['searchterm'] = '0';

		$field = $this->filelist(['search' => true]);
		$this->assertFalse($field->sortable());
	}

	public function testSortableWithFlip(): void
	{
		$field = $this->filelist(['flip' => true]);
		$this->assertFalse($field->sortable());
	}

	public function testSortableWithQuery(): void
	{
		$field = $this->filelist(['query' => 'page.images']);
		$this->assertFalse($field->sortable());
	}

	public function testSortableWithSortBy(): void
	{
		$field = $this->filelist(['sortBy' => 'filename desc']);
		$this->assertFalse($field->sortable());
	}

	public function testTextCustom(): void
	{
		$field = $this->filelist(['text' => '{{ file.id }}']);
		$this->assertSame('{{ file.id }}', $field->text());
	}

	public function testTextDefault(): void
	{
		$this->assertSame('{{ file.filename }}', $this->filelist()->text());
	}

	public function testTotal(): void
	{
		$this->assertSame(3, $this->filelist()->total());
	}

	public function testType(): void
	{
		$this->assertSame('filelist', $this->filelist()->type());
	}

	public function testUpload(): void
	{
		$this->assertSame([
			'accept'     => null,
			'api'        => 'pages/photography/files',
			'attributes' => [
				'sort'     => 4,
				'template' => null
			],
			'max'        => null,
			'multiple'   => true,
			'preview'    => []
		], $this->filelist()->upload());
	}

	public function testUploadDisabled(): void
	{
		$this->assertFalse($this->filelist(['create' => false])->upload());
	}

	public function testUploadWhenFull(): void
	{
		$this->assertFalse($this->filelist(['max' => 3])->upload());
	}

	public function testUploadWhenNotSortable(): void
	{
		$upload = $this->filelist(['sortable' => false])->upload();

		$this->assertArrayNotHasKey('sort', array_filter($upload['attributes']));
	}

	public function testUploadWithBlueprint(): void
	{
		$upload = $this->filelist(['blueprint' => 'image'])->upload();

		$this->assertSame('image', $upload['attributes']['template']);
	}

	public function testUploadWithImageQuery(): void
	{
		$upload = $this->filelist(['image' => 'file.parent.image("b.jpg")'])->upload();

		$this->assertSame(['query' => 'file.parent.image("b.jpg")'], $upload['preview']);
	}

	public function testUploadWithMax(): void
	{
		$upload = $this->filelist(['max' => 5])->upload();

		// only the remaining files can be uploaded
		$this->assertSame(2, $upload['max']);
	}
}
