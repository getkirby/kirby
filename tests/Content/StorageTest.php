<?php

namespace Kirby\Content;

use Kirby\Cms\File;
use Kirby\Cms\Language;
use Kirby\Cms\Page;
use Kirby\Data\Data;
use Kirby\Filesystem\Dir;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Storage::class)]
class StorageTest extends TestCase
{
	public function testAllMultiLanguageForFile(): void
	{
		$this->setUpMultiLanguage();

		$handler = new TestStorage(
			new File([
				'filename' => 'test.jpg',
				'parent'   => new Page(['slug' => 'test'])
			])
		);

		$versions = iterator_to_array($handler->all(), false);

		$this->assertCount(0, $versions);

		// create all possible versions
		$handler->create(VersionId::latest(), $this->app->language('en'), []);
		$handler->create(VersionId::latest(), $this->app->language('de'), []);

		$handler->create(VersionId::changes(), $this->app->language('en'), []);
		$handler->create(VersionId::changes(), $this->app->language('de'), []);

		// count again
		$versions = iterator_to_array($handler->all(), false);

		// article.en.txt
		// article.de.txt
		// _changes/article.en.txt
		// _changes/article.de.txt
		$this->assertCount(4, $versions);
	}

	public function testAllMultiLanguageForPage(): void
	{
		$this->setUpMultiLanguage();

		$handler = new TestStorage(
			new Page(['slug' => 'test', 'isDraft' => false])
		);

		$versions = iterator_to_array($handler->all(), false);

		$this->assertCount(0, $versions);

		// create all possible versions
		$handler->create(VersionId::latest(), $this->app->language('en'), []);
		$handler->create(VersionId::latest(), $this->app->language('de'), []);

		$handler->create(VersionId::changes(), $this->app->language('en'), []);
		$handler->create(VersionId::changes(), $this->app->language('de'), []);

		// count again
		$versions = iterator_to_array($handler->all(), false);

		// A page that's not in draft mode can have Latest and changes versions
		// and thus should have changes and Latest for every language
		$this->assertCount(4, $versions);
	}

	public function testAllSingleLanguageForFile(): void
	{
		$this->setUpSingleLanguage();

		$handler = new TestStorage(
			new File([
				'filename' => 'test.jpg',
				'parent'   => new Page(['slug' => 'test'])
			])
		);

		$versions = iterator_to_array($handler->all(), false);

		$this->assertCount(0, $versions);

		// create all possible versions
		$handler->create(VersionId::latest(), Language::placeholder(), []);
		$handler->create(VersionId::changes(), Language::placeholder(), []);

		// count again
		$versions = iterator_to_array($handler->all(), false);

		// article.txt
		// _changes/article.txt
		$this->assertCount(2, $versions);
	}

	public function testAllSingleLanguageForPage(): void
	{
		$this->setUpSingleLanguage();

		$handler = new TestStorage(
			new Page(['slug' => 'test', 'isDraft' => false])
		);

		$versions = iterator_to_array($handler->all(), false);

		$this->assertCount(0, $versions);

		// create all possible versions
		$handler->create(VersionId::latest(), Language::placeholder(), []);
		$handler->create(VersionId::changes(), Language::placeholder(), []);

		// count again
		$versions = iterator_to_array($handler->all(), false);

		// A page that's not in draft mode can have Latest and changes versions
		$this->assertCount(2, $versions);
	}

	public function testCopyAll(): void
	{
		$this->setUpSingleLanguage();

		$handler1 = new TestStorage(model: $this->model);
		$handler2 = new TestStorage(model: $this->model);

		$handler1->create(VersionId::latest(), Language::placeholder(), []);
		$handler1->create(VersionId::changes(), Language::placeholder(), []);

		$this->assertTrue($handler1->exists(VersionId::latest(), Language::placeholder()));
		$this->assertTrue($handler1->exists(VersionId::changes(), Language::placeholder()));
		$this->assertFalse($handler2->exists(VersionId::latest(), Language::placeholder()));
		$this->assertFalse($handler2->exists(VersionId::changes(), Language::placeholder()));

		$handler1->copyAll(to: $handler2);

		$this->assertTrue($handler1->exists(VersionId::latest(), Language::placeholder()));
		$this->assertTrue($handler1->exists(VersionId::changes(), Language::placeholder()));
		$this->assertTrue($handler2->exists(VersionId::latest(), Language::placeholder()));
		$this->assertTrue($handler2->exists(VersionId::changes(), Language::placeholder()));
	}

	public function testCopyMultiLanguage(): void
	{
		$this->setUpMultiLanguage();

		$handler = new TestStorage(model: $this->model);

		$en = $this->app->language('en');
		$de = $this->app->language('de');

		$handler->create(VersionId::latest(), $en, []);

		$this->assertTrue($handler->exists(VersionId::latest(), $en));
		$this->assertFalse($handler->exists(VersionId::latest(), $de));

		$handler->copy(
			VersionId::latest(),
			$en,
			toLanguage: $de
		);

		$this->assertTrue($handler->exists(VersionId::latest(), $en));
		$this->assertTrue($handler->exists(VersionId::latest(), $de));
	}

	public function testCopySingleLanguage(): void
	{
		$this->setUpSingleLanguage();

		$handler = new TestStorage(model: $this->model);

		$handler->create(VersionId::latest(), Language::placeholder(), []);

		$this->assertTrue($handler->exists(VersionId::latest(), Language::placeholder()));
		$this->assertFalse($handler->exists(VersionId::changes(), Language::placeholder()));

		$handler->copy(
			VersionId::latest(),
			Language::placeholder(),
			VersionId::changes()
		);

		$this->assertTrue($handler->exists(VersionId::latest(), Language::placeholder()));
		$this->assertTrue($handler->exists(VersionId::changes(), Language::placeholder()));
	}

	public function testCopyToAnotherStorage(): void
	{
		$this->setUpSingleLanguage();

		$handler1 = new TestStorage(model: $this->model);
		$handler2 = new TestStorage(model: $this->model);

		$handler1->create(VersionId::latest(), Language::placeholder(), []);

		$this->assertTrue($handler1->exists(VersionId::latest(), Language::placeholder()));
		$this->assertFalse($handler2->exists(VersionId::latest(), Language::placeholder()));

		$handler1->copy(
			VersionId::latest(),
			Language::placeholder(),
			toStorage: $handler2
		);

		$this->assertTrue($handler1->exists(VersionId::latest(), Language::placeholder()));
		$this->assertTrue($handler2->exists(VersionId::latest(), Language::placeholder()));
	}

	public function testCopyToTheSameStorageLocation(): void
	{
		$this->setUpSingleLanguage();

		$handler = new TestStorage(model: $this->model);

		$content   = ['title' => 'Test'];
		$versionId = VersionId::latest();
		$language  = Language::placeholder();

		// create some content to copy
		$handler->create($versionId, $language, $content);

		$this->assertTrue($handler->exists($versionId, $language));
		$this->assertSame($content, $handler->read($versionId, $language));

		$handler->copy(
			$versionId,
			$language,
			$versionId,
			$language,
			$handler
		);

		$this->assertTrue($handler->exists($versionId, $language));
		$this->assertSame($content, $handler->read($versionId, $language), 'The content should still be the same');
	}

	public function testDeleteLanguageMultiLanguage(): void
	{
		$this->setUpMultiLanguage();

		$handler = new TestStorage(model: $this->model);

		// create two versions for the German language
		$handler->create(VersionId::latest(), $this->app->language('de'), []);
		$handler->create(VersionId::changes(), $this->app->language('de'), []);

		$this->assertTrue($handler->exists(VersionId::latest(), $this->app->language('de')));
		$this->assertTrue($handler->exists(VersionId::changes(), $this->app->language('de')));

		$handler->deleteLanguage($this->app->language('de'));

		$this->assertFalse($handler->exists(VersionId::latest(), $this->app->language('de')));
		$this->assertFalse($handler->exists(VersionId::changes(), $this->app->language('de')));
	}

	public function testDeleteLanguageSingleLanguage(): void
	{
		$this->setUpSingleLanguage();

		// Use the plain text handler, as the abstract class and the test handler do not
		// implement the necessary methods to test this.
		$handler = new TestStorage(model: $this->model);

		$language = Language::placeholder();

		// create two versions
		$handler->create(VersionId::latest(), $language, []);
		$handler->create(VersionId::changes(), $language, []);

		$this->assertTrue($handler->exists(VersionId::latest(), $language));
		$this->assertTrue($handler->exists(VersionId::changes(), $language));

		$handler->deleteLanguage($language);

		$this->assertFalse($handler->exists(VersionId::latest(), $language));
		$this->assertFalse($handler->exists(VersionId::changes(), $language));
	}

	public function testFrom(): void
	{
		$this->setUpMultiLanguage();

		$handlerA = new PlainTextStorage(model: $this->model);

		$versionLatest  = VersionId::latest();
		$versionChanges = VersionId::changes();

		$en = $this->app->language('en');
		$de = $this->app->language('de');

		// create all possible versions
		$handlerA->create($versionLatest, $en, $LatestEN = [
			'title' => 'Latest EN'
		]);

		$handlerA->create($versionLatest, $de, $LatestDE = [
			'title' => 'Latest DE'
		]);

		$handlerA->create($versionChanges, $en, $changesEN = [
			'title' => 'Changes EN'
		]);

		$handlerA->create($versionChanges, $de, $changesDE = [
			'title' => 'Changes DE'
		]);

		// create a new handler with all the versions from the first one
		$handlerB = TestStorage::from($handlerA);

		$this->assertNotSame($handlerA, $handlerB);

		$this->assertSame($LatestEN, $handlerB->read($versionLatest, $en));
		$this->assertSame($LatestDE, $handlerB->read($versionLatest, $de));

		$this->assertSame($changesEN, $handlerB->read($versionChanges, $en));
		$this->assertSame($changesDE, $handlerB->read($versionChanges, $de));
	}

	public function testIsSameStorageLocation(): void
	{
		$this->setUpSingleLanguage();

		$handler = new TestStorage(model: $this->model);

		$this->assertTrue($handler->isSameStorageLocation(
			VersionId::latest(),
			Language::placeholder(),
			VersionId::latest(),
			Language::placeholder()
		));
	}

	public function testIsSameStorageLocationWithDifferentLanguages(): void
	{
		$this->setUpMultiLanguage();

		$handler = new TestStorage(model: $this->model);

		$this->assertFalse($handler->isSameStorageLocation(
			VersionId::latest(),
			Language::ensure('en'),
			VersionId::latest(),
			Language::ensure('de')
		));
	}

	public function testIsSameStorageLocationWithDifferentStorageInstances(): void
	{
		$this->setUpSingleLanguage();

		$handler1 = new TestStorage(model: $this->model);
		$handler2 = new TestStorage(model: $this->model);

		$this->assertFalse($handler1->isSameStorageLocation(
			VersionId::latest(),
			Language::placeholder(),
			VersionId::latest(),
			Language::placeholder(),
			$handler2
		));
	}

	public function testIsSameStorageLocationWithDifferentVersionIds(): void
	{
		$this->setUpSingleLanguage();

		$handler = new TestStorage(model: $this->model);

		$this->assertFalse($handler->isSameStorageLocation(
			VersionId::latest(),
			Language::placeholder(),
			VersionId::changes(),
			Language::placeholder()
		));
	}

	public function testModel(): void
	{
		$this->setUpSingleLanguage();

		$handler = new TestStorage(model: $this->model);

		$this->assertSame($this->model, $handler->model());
	}

	public function testMoveAll(): void
	{
		$this->setUpSingleLanguage();

		$handler1 = new TestStorage(model: $this->model);
		$handler2 = new TestStorage(model: $this->model);

		$handler1->create(VersionId::latest(), Language::placeholder(), []);
		$handler1->create(VersionId::changes(), Language::placeholder(), []);

		$this->assertTrue($handler1->exists(VersionId::latest(), Language::placeholder()));
		$this->assertTrue($handler1->exists(VersionId::changes(), Language::placeholder()));
		$this->assertFalse($handler2->exists(VersionId::latest(), Language::placeholder()));
		$this->assertFalse($handler2->exists(VersionId::changes(), Language::placeholder()));

		$handler1->moveAll(to: $handler2);

		$this->assertFalse($handler1->exists(VersionId::latest(), Language::placeholder()));
		$this->assertFalse($handler1->exists(VersionId::changes(), Language::placeholder()));
		$this->assertTrue($handler2->exists(VersionId::latest(), Language::placeholder()));
		$this->assertTrue($handler2->exists(VersionId::changes(), Language::placeholder()));
	}

	public function testMoveMultiLanguage(): void
	{
		$this->setUpMultiLanguage();

		$handler = new TestStorage(model: $this->model);

		$en = $this->app->language('en');
		$de = $this->app->language('de');

		$handler->create(VersionId::latest(), $en, []);

		$this->assertTrue($handler->exists(VersionId::latest(), $en));
		$this->assertFalse($handler->exists(VersionId::latest(), $de));

		$handler->move(
			VersionId::latest(),
			$en,
			toLanguage: $de
		);

		$this->assertFalse($handler->exists(VersionId::latest(), $en));
		$this->assertTrue($handler->exists(VersionId::latest(), $de));
	}

	public function testMoveMultiLanguageToSingleLanguage(): void
	{
		$this->setUpMultiLanguage();

		// Use the plain text handler, as it offers the most
		// realistic, testable results for this test
		$handler = new PlainTextStorage(model: $this->model);

		Data::write($fileLatest = $this->model->root() . '/article.en.txt', []);
		Data::write($fileChanges   = $this->model->root() . '/_changes/article.en.txt', []);

		$this->assertFileExists($fileLatest);
		$this->assertFileExists($fileChanges);

		$handler->moveLanguage(
			$this->app->language('en'),
			Language::placeholder(),
		);

		$this->assertFileDoesNotExist($fileLatest);
		$this->assertFileDoesNotExist($fileChanges);

		$this->assertFileExists($this->model->root() . '/article.txt');
		$this->assertFileExists($this->model->root() . '/_changes/article.txt');
	}

	public function testMoveSingleLanguage(): void
	{
		$this->setUpSingleLanguage();

		$handler = new TestStorage(model: $this->model);

		$handler->create(VersionId::latest(), Language::placeholder(), []);

		$this->assertTrue($handler->exists(VersionId::latest(), Language::placeholder()));
		$this->assertFalse($handler->exists(VersionId::changes(), Language::placeholder()));

		$handler->move(
			VersionId::latest(),
			Language::placeholder(),
			VersionId::changes()
		);

		$this->assertFalse($handler->exists(VersionId::latest(), Language::placeholder()));
		$this->assertTrue($handler->exists(VersionId::changes(), Language::placeholder()));
	}

	public function testMoveSingleLanguageToMultiLanguage(): void
	{
		$this->setUpMultiLanguage();

		// Use the plain text handler, as it offers the most
		// realistic, testable results for this test
		$handler = new PlainTextStorage(model: $this->model);

		Data::write($fileLatest = $this->model->root() . '/article.txt', []);
		Data::write($fileChanges   = $this->model->root() . '/_changes/article.txt', []);

		$this->assertFileExists($fileLatest);
		$this->assertFileExists($fileChanges);

		$handler->moveLanguage(
			Language::placeholder(),
			$this->app->language('en')
		);

		$this->assertFileDoesNotExist($fileLatest);
		$this->assertFileDoesNotExist($fileChanges);

		$this->assertFileExists($this->model->root() . '/article.en.txt');
		$this->assertFileExists($this->model->root() . '/_changes/article.en.txt');
	}

	public function testMoveToAnotherStorage(): void
	{
		$this->setUpSingleLanguage();

		$handler1 = new TestStorage(model: $this->model);
		$handler2 = new TestStorage(model: $this->model);

		$handler1->create(VersionId::latest(), Language::placeholder(), []);

		$this->assertTrue($handler1->exists(VersionId::latest(), Language::placeholder()));
		$this->assertFalse($handler2->exists(VersionId::latest(), Language::placeholder()));

		$handler1->move(
			VersionId::latest(),
			Language::placeholder(),
			toStorage: $handler2
		);

		$this->assertFalse($handler1->exists(VersionId::latest(), Language::placeholder()));
		$this->assertTrue($handler2->exists(VersionId::latest(), Language::placeholder()));
	}

	public function testMoveToTheSameStorageLocation(): void
	{
		$this->setUpSingleLanguage();

		$handler = new TestStorage(model: $this->model);

		$content   = ['title' => 'Test'];
		$versionId = VersionId::latest();
		$language  = Language::placeholder();

		// create some content to move
		$handler->create($versionId, $language, $content);

		$this->assertTrue($handler->exists($versionId, $language));
		$this->assertSame($content, $handler->read($versionId, $language));

		$handler->move(
			$versionId,
			$language,
			$versionId,
			$language,
			$handler
		);

		$this->assertTrue($handler->exists($versionId, $language));
		$this->assertSame($content, $handler->read($versionId, $language), 'The content should still be the same');
	}

	public function testReplaceStrings(): void
	{
		$this->setUpMultiLanguage();

		$versionId = VersionId::changes();
		$language  = $this->app->language('en');

		$handler = new TestStorage(model: $this->model);

		$fields = [
			'foo' => 'one step',
			'bar' => 'two steps'
		];

		$handler->create($versionId, $language, $fields);
		$this->assertSame($fields, $handler->read($versionId, $language));

		$handler->replaceStrings($versionId, $language, ['step' => 'jump']);

		$expected = [
			'foo' => 'one jump',
			'bar' => 'two jumps'
		];

		$this->assertSame($expected, $handler->read($versionId, $language));
	}

	public function testReplaceStringsWithNullValues(): void
	{
		$this->setUpSingleLanguage();

		$handler = new TestStorage(model: $this->model);

		$handler->create(VersionId::latest(), Language::placeholder(), [
			'foo' => null,
			'bar' => 'two steps'
		]);

		$handler->replaceStrings(VersionId::latest(), Language::placeholder(), [
			'step' => 'jump'
		]);

		$this->assertSame([
			'foo' => null,
			'bar' => 'two jumps'
		], $handler->read(VersionId::latest(), Language::placeholder()));
	}

	public function testTouchLanguageMultiLanguage(): void
	{
		$this->setUpMultiLanguage();

		// Use the plain text handler, as the abstract class and the test handler do not
		// implement the necessary methods to test this.
		$handler = new PlainTextStorage(model: $this->model);

		Dir::make($this->model->root());
		Dir::make($this->model->root() . '/_changes');

		touch($fileLatest = $this->model->root() . '/article.de.txt', 123456);
		touch($fileChanges   = $this->model->root() . '/_changes/article.de.txt', 123456);

		$this->assertSame(123456, filemtime($fileLatest));
		$this->assertSame(123456, filemtime($fileChanges));

		$minTime = time();

		$handler->touchLanguage($this->app->language('de'));

		clearstatcache();

		$this->assertGreaterThanOrEqual($minTime, filemtime($fileChanges));
		$this->assertGreaterThanOrEqual($minTime, filemtime($fileLatest));
	}
}
