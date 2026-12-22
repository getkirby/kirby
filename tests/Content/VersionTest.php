<?php

namespace Kirby\Content;

use Kirby\Cms\App;
use Kirby\Cms\File;
use Kirby\Cms\Page;
use Kirby\Data\Data;
use Kirby\Exception\LogicException;
use Kirby\Exception\NotFoundException;
use Kirby\Filesystem\F;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(Version::class)]
class VersionTest extends TestCase
{
	protected function setArticleBlueprint(): void
	{
		$this->app = $this->app->clone([
			'blueprints' => [
				'pages/article' => [
					'fields' => [
						'text' => [
							'type' => 'textarea'
						],
						'category' => [
							'type'      => 'text',
							'translate' => false
						]
					]
				]
			]
		]);
	}

	public function testContentChangesSecondaryLanguageMissing(): void
	{
		$this->setUpMultiLanguage();

		$latest = new Version(
			model: $this->model,
			id: VersionId::latest()
		);
		$changes = new Version(
			model: $this->model,
			id: VersionId::changes()
		);

		$latest->save([
			'title' => 'Home',
			'text'  => 'Hello'
		], 'en');
		$latest->save([
			'title' => 'Startseite',
			'text'  => 'Servus'
		], 'de');

		// no changes at all, just like the default language
		$this->assertSame([], $changes->content('en')->toArray());
		$this->assertSame([], $changes->content('de')->toArray());

		// changes only in the default language
		$changes->save([
			'title' => 'Home',
			'text'  => 'Hi'
		], 'en');

		$this->assertSame('Hi', $changes->content('en')->get('text')->value());
		$this->assertSame([], $changes->content('de')->toArray());
	}

	public function testContentChangesSecondaryLanguagePrefersDefaultChanges(): void
	{
		$this->setUpMultiLanguage();
		$this->setArticleBlueprint();

		$latest = new Version(
			model: $this->model,
			id: VersionId::latest()
		);
		$changes = new Version(
			model: $this->model,
			id: VersionId::changes()
		);

		$latest->save([
			'title'    => 'Home',
			'uuid'     => 'nmr3oz1rok707lxb',
			'text'     => 'Hello',
			'category' => 'News'
		], 'en');

		// unpublished default-language content wins over the published one
		$changes->save([
			'title'    => 'Home',
			'uuid'     => 'nmr3oz1rok707lxb',
			'text'     => 'Hello',
			'category' => 'Sports'
		], 'en');
		$changes->save([
			'title' => 'Home',
			'text'  => 'Hallo'
		], 'de');

		$content = $changes->content('de')->toArray();
		$this->assertSame('Hallo', $content['text']);
		$this->assertSame('Sports', $content['category']);
		$this->assertSame('nmr3oz1rok707lxb', $content['uuid']);
	}

	public function testContentChangesSecondaryLanguageWithoutTranslation(): void
	{
		$this->setUpMultiLanguage();
		$this->setArticleBlueprint();

		$latest = new Version(
			model: $this->model,
			id: VersionId::latest()
		);
		$changes = new Version(
			model: $this->model,
			id: VersionId::changes()
		);

		$latest->save([
			'title'    => 'Home',
			'uuid'     => 'nmr3oz1rok707lxb',
			'text'     => 'Hello',
			'category' => 'News'
		], 'en');

		// no German content file yet; saving strips
		// uuid and untranslatable fields on write
		$changes->save([
			'title'    => 'Home',
			'uuid'     => 'nmr3oz1rok707lxb',
			'text'     => 'Hallo',
			'category' => 'News'
		], 'de');

		$stored = $changes->read('de');
		$this->assertArrayNotHasKey('uuid', $stored);
		$this->assertArrayNotHasKey('category', $stored);
		$this->assertSame('Hallo', $stored['text']);
		$this->assertNull($changes->read('en'));

		$content = $changes->content('de')->toArray();
		$this->assertSame('Home', $content['title']);
		$this->assertSame('Hallo', $content['text']);
		$this->assertSame('News', $content['category']);
		$this->assertSame('nmr3oz1rok707lxb', $content['uuid']);
		$this->assertArrayNotHasKey('lock', $content);
	}

	public function testContentChangesSecondaryLanguageWithTranslation(): void
	{
		$this->setUpMultiLanguage();
		$this->setArticleBlueprint();

		$latest = new Version(
			model: $this->model,
			id: VersionId::latest()
		);
		$changes = new Version(
			model: $this->model,
			id: VersionId::changes()
		);

		$latest->save([
			'title'    => 'Home',
			'uuid'     => 'nmr3oz1rok707lxb',
			'text'     => 'Hello',
			'category' => 'News'
		], 'en');
		$latest->save([
			'title' => 'Startseite',
			'text'  => 'Servus'
		], 'de');

		$changes->save([
			'title' => 'Startseite',
			'text'  => 'Hallo'
		], 'de');

		$content = $changes->content('de')->toArray();
		$this->assertSame('Startseite', $content['title']);
		$this->assertSame('Hallo', $content['text']);
		$this->assertSame('News', $content['category']);
		$this->assertSame('nmr3oz1rok707lxb', $content['uuid']);
	}

	public function testContentFileInvalidStorage(): void
	{
		$this->setUpSingleLanguage();

		$this->model->changeStorage(MemoryStorage::class);

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$this->expectException(LogicException::class);
		$this->expectExceptionMessage('Version::contentFile() is only available for plain text storage');

		$version->contentFile();
	}

	public function testContentFileMultiLanguage(): void
	{
		$this->setUpMultiLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$this->assertSame($this->contentFile('en'), $version->contentFile());
		$this->assertSame($this->contentFile('en'), $version->contentFile('en'));
		$this->assertSame($this->contentFile('en'), $version->contentFile($this->app->language('en')));
		$this->assertSame($this->contentFile('de'), $version->contentFile('de'));
		$this->assertSame($this->contentFile('de'), $version->contentFile($this->app->language('de')));
	}

	public function testContentFileSingleLanguage(): void
	{
		$this->setUpSingleLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$this->assertSame($this->contentFile(), $version->contentFile());
	}

	public function testContentMultiLanguage(): void
	{
		$this->setUpMultiLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$expected = $this->createContentMultiLanguage();

		$this->assertSame($expected['en']['content']['title'], $version->content('en')->get('title')->value());
		$this->assertSame($expected['en']['content']['title'], $version->content($this->app->language('en'))->get('title')->value());
		$this->assertSame($expected['en']['content']['title'], $version->content()->get('title')->value());
		$this->assertSame($expected['de']['content']['title'], $version->content('de')->get('title')->value());
		$this->assertSame($expected['de']['content']['title'], $version->content($this->app->language('de'))->get('title')->value());
	}

	public function testContentPrepareFields(): void
	{
		$this->setUpSingleLanguage();

		// for pages
		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$version->update([
			'lock' => 'test',
			'slug' => 'foo',
			'text' => 'Lorem ipsum'
		]);

		$this->assertSame([
			'slug' => 'foo',
			'text' => 'Lorem ipsum'
		], $version->content()->toArray());

		// for files
		$model = new File([
			'filename' => 'test.jpg',
			'parent'   => $this->model
		]);

		$version = new Version(
			model: $model,
			id: VersionId::latest()
		);

		$version->create([
			'lock'     => 'test',
			'template' => 'foo',
			'text'     => 'Lorem ipsum'
		]);

		$this->assertSame([
			'template' => 'foo',
			'text'     => 'Lorem ipsum',
		], $version->content()->toArray());
	}

	public function testContentSingleLanguage(): void
	{
		$this->setUpSingleLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$expected = $this->createContentSingleLanguage();

		$this->assertSame($expected['content']['title'], $version->content()->get('title')->value());
	}

	public function testContentWithFallback(): void
	{
		$this->setUpMultiLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		// write something to the content file to make sure it
		// can be read from disk for the test.
		Data::write($this->model->root() . '/article.en.txt', $content = [
			'title' => 'Test'
		]);

		$this->assertSame($content, $version->content()->toArray());
		$this->assertSame($content, $version->content('en')->toArray());

		// make sure that the content fallback works
		$this->assertSame($version->content('en')->toArray(), $version->content('de')->toArray());
	}

	public function testContentWithNullValues(): void
	{
		$this->setUpMultiLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$version->save($contentEN = [
			'title'    => 'Title EN',
			'subtitle' => 'Subtitle EN'
		], 'en');

		$version->save($contentDE = [
			'title'    => null,
			'subtitle' => 'Subtitle DE'
		], 'de');

		$expectedContentEN = $contentEN;
		$expectedContentDE = [
			'title'    => $contentEN['title'],
			'subtitle' => $contentDE['subtitle']
		];

		$this->assertSame($expectedContentEN, $version->content('en')->toArray());
		$this->assertSame($expectedContentDE, $version->content('de')->toArray());
	}

	public function testCreateMultiLanguage(): void
	{
		$this->setUpMultiLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$this->assertContentFileDoesNotExist('en');
		$this->assertContentFileDoesNotExist('de');

		// with Language argument
		$version->save([
			'title' => 'Test'
		], $this->app->language('en'));

		// with string argument
		$version->save([
			'title' => 'Test'
		], 'de');

		$this->assertContentFileExists('en');
		$this->assertContentFileExists('de');
	}

	public function testCreateSingleLanguage(): void
	{
		$this->setUpSingleLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$this->assertContentFileDoesNotExist();

		$version->save([
			'title' => 'Test'
		]);

		$this->assertContentFileExists();
	}

	public function testCreateWithDirtyFields(): void
	{
		$this->setUpMultiLanguage();

		// add a blueprint with an untranslatable field
		$this->app = $this->app->clone([
			'blueprints' => [
				'pages/article' => [
					'fields' => [
						'date' => [
							'type'      => 'date',
							'translate' => false
						]
					]
				]
			]
		]);

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		// primary language
		$version->save([
			'title'    => 'Test',
			'uuid'     => '12345',
			'Subtitle' => 'Subtitle',
			'date'     => '2012-12-12'
		], 'en');

		// secondary language
		$version->create([
			'title'    => 'Test',
			'uuid'     => '12345',
			'Subtitle' => 'Subtitle',
			'date'     => '2012-12-12'
		], 'de');

		// check for lower case field names
		$this->assertArrayHasKey('subtitle', $version->read('en'));
		$this->assertArrayHasKey('subtitle', $version->read('de'));

		// check for removed uuid field in secondary language
		$this->assertArrayHasKey('uuid', $version->read('en'));
		$this->assertArrayNotHasKey('uuid', $version->read('de'));

		// check for untranslatable fields
		$this->assertArrayHasKey('date', $version->read('en'));
		$this->assertArrayNotHasKey('date', $version->read('de'));
	}

	public function testDeleteMultiLanguage(): void
	{
		$this->setUpMultiLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$this->assertContentFileDoesNotExist('de');
		$this->assertContentFileDoesNotExist('en');

		$this->createContentMultiLanguage();

		$this->assertContentFileExists('en');
		$this->assertContentFileExists('de');

		$version->delete('en');

		$this->assertContentFileDoesNotExist('en');
		$this->assertContentFileExists('de');

		$version->delete('de');

		$this->assertContentFileDoesNotExist('en');
		$this->assertContentFileDoesNotExist('de');
	}

	public function testDeleteMultiLanguageWithWildcard(): void
	{
		$this->setUpMultiLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$this->createContentMultiLanguage();

		$this->assertContentFileExists('en');
		$this->assertContentFileExists('de');

		$version->delete('*');

		$this->assertContentFileDoesNotExist('en');
		$this->assertContentFileDoesNotExist('de');
	}

	public function testDeleteSingleLanguage(): void
	{
		$this->setUpSingleLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$this->assertContentFileDoesNotExist();

		$this->createContentSingleLanguage();

		$this->assertContentFileExists();

		$version->delete();

		$this->assertContentFileDoesNotExist();
	}

	public function testDeleteSingleLanguageWithWildcard(): void
	{
		$this->setUpSingleLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$this->createContentSingleLanguage();

		$this->assertContentFileExists();

		$version->delete('*');

		$this->assertContentFileDoesNotExist();
	}

	public function testErrorsWithoutErrors(): void
	{
		$this->setUpSingleLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$this->assertTrue($version->isValid());
		$this->assertTrue($version->errors() === []);
	}

	public function testErrorsWithRequiredField(): void
	{
		$this->setUpSingleLanguage([
			'children' => [
				[
					'slug'     => 'a-page',
					'template' => 'article',
					'blueprint' => [
						'fields' => [
							'text' => [
								'type'     => 'text',
								'required' => true
							]
						]
					]
				]
			]
		]);

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$this->assertFalse($version->isValid());

		$this->assertSame([
			'text' => [
				'label'   => 'Text',
				'message' => [
					'required' => 'Please enter something'
				]
			]
		], $version->errors());
	}

	public function testExistsLatestMultiLanguage(): void
	{
		$this->setUpMultiLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$this->assertDirectoryExists($this->model->root());

		// the default version + default language exists without
		// content file as long as the page directory exists
		$this->assertTrue($version->exists('en'));
		$this->assertTrue($version->exists($this->app->language('en')));

		// the secondary language only exists as soon as the content
		// file also exists
		$this->assertFalse($version->exists('de'));
		$this->assertFalse($version->exists($this->app->language('de')));

		$this->createContentMultiLanguage();

		$this->assertTrue($version->exists('de'));
		$this->assertTrue($version->exists($this->app->language('de')));
	}

	public function testExistsLatestSingleLanguage(): void
	{
		$this->setUpSingleLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$this->assertDirectoryExists($this->model->root());

		// the default version exists without content file as long as
		// the page directory exists
		$this->assertTrue($version->exists());
	}

	public function testExistsWithLanguageWildcard(): void
	{
		$this->setUpMultiLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$this->createContentMultiLanguage();

		$this->assertTrue($version->exists('en'));
		$this->assertTrue($version->exists('de'));
		$this->assertTrue($version->exists('*'));

		// delete the German translation
		$version->delete('de');

		$this->assertTrue($version->exists('en'));
		$this->assertFalse($version->exists('de'));

		// The wildcard should now still return true
		// because the English translation still exists
		$this->assertTrue($version->exists('*'));
	}

	public function testId(): void
	{
		$this->setUpSingleLanguage();

		$version = new Version(
			model: $this->model,
			id: $id = VersionId::latest()
		);

		$this->assertSame($id, $version->id());
	}

	public function testIsIdenticalMultiLanguage(): void
	{
		$this->setUpMultiLanguage();

		$a = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$b = new Version(
			model: $this->model,
			id: VersionId::changes()
		);

		$a->save($content = [
			'title'    => 'Title',
			'subtitle' => 'Subtitle',
		], 'en');

		$a->save($content, 'de');

		$b->save($content, 'en');

		$b->save([
			'title'    => 'Title',
			'subtitle' => 'Subtitle (changed)',
		], 'de');

		// no changes in English
		$this->assertTrue($a->isIdentical(VersionId::changes(), 'en'));

		// changed subtitle in German
		$this->assertFalse($a->isIdentical(VersionId::changes(), 'de'));
	}

	public function testIsIdenticalMultiLanguageWithFallback(): void
	{
		$this->setUpMultiLanguage();
		$this->setArticleBlueprint();

		$latest = new Version(
			model: $this->model,
			id: VersionId::latest()
		);
		$changes = new Version(
			model: $this->model,
			id: VersionId::changes()
		);

		$latest->save([
			'title'    => 'Home',
			'text'     => 'Hello',
			'category' => 'News'
		], 'en');

		// no German content file: default-language values are no change
		$changes->save(['title' => 'Home', 'text' => 'Hello'], 'de');
		$this->assertTrue($changes->isIdentical('latest', 'de'));

		// clearing a field is a change
		$changes->save(['title' => 'Home', 'text' => ''], 'de');
		$this->assertFalse($changes->isIdentical('latest', 'de'));

		// unpublished default-language changes are no change of the translation
		$changes->save([
			'title'    => 'Home',
			'text'     => 'Hi',
			'category' => 'Sports'
		], 'en');
		$changes->save(['title' => 'Home', 'text' => 'Hello'], 'de');
		$this->assertTrue($changes->isIdentical('latest', 'de'));

		// partial German content file
		$latest->save(['title' => 'Startseite'], 'de');
		$changes->save(['title' => 'Startseite', 'text' => 'Hello'], 'de');
		$this->assertTrue($changes->isIdentical('latest', 'de'));

		$changes->save(['title' => 'Startseite', 'text' => 'Hallo'], 'de');
		$this->assertFalse($changes->isIdentical('latest', 'de'));
	}

	public function testIsIdenticalSingleLanguage(): void
	{
		$this->setUpSingleLanguage();

		$a = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$b = new Version(
			model: $this->model,
			id: VersionId::changes()
		);

		$a->save($content = [
			'title'    => 'Title',
			'subtitle' => 'Subtitle',
		]);

		$b->save([
			'title'    => 'Title',
			'subtitle' => 'Subtitle (changed)',
		]);

		$this->assertFalse($a->isIdentical('changes'));
	}

	public function testIsIdenticalWithoutChanges(): void
	{
		$this->setUpSingleLanguage();

		$a = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$b = new Version(
			model: $this->model,
			id: VersionId::changes()
		);

		$a->save([
			'title'    => 'Title',
			'subtitle' => 'Subtitle',
		]);

		$b->save([
			'title'    => 'Title',
			'subtitle' => 'Subtitle',
		]);

		$this->assertTrue($a->isIdentical('changes'));
	}

	public function testIsIdenticalWithSameVersion(): void
	{
		$this->setUpSingleLanguage();

		$a = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$a->save([
			'title'    => 'Title',
			'subtitle' => 'Subtitle',
		]);

		$this->assertTrue($a->isIdentical('latest'));
	}

	public function testIsLocked(): void
	{
		$this->setUpSingleLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$this->assertFalse($version->isLocked());
	}

	public function testLock(): void
	{
		$this->setUpSingleLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$this->assertInstanceOf(Lock::class, $version->lock());
	}

	public function testModel(): void
	{
		$this->setUpSingleLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$this->assertSame($this->model, $version->model());
	}

	public function testModifiedMultiLanguage(): void
	{
		$this->setUpMultiLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		touch($this->contentFile('de'), $modified = 123456);

		$this->assertSame($modified, $version->modified('de'));
		$this->assertSame($modified, $version->modified($this->app->language('de')));
	}

	public function testModifiedMultiLanguageIfNotExists(): void
	{
		$this->setUpMultiLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$this->assertNull($version->modified('en'));
		$this->assertNull($version->modified($this->app->language('en')));
		$this->assertNull($version->modified('de'));
		$this->assertNull($version->modified($this->app->language('de')));
	}

	public function testModifiedSingleLanguage(): void
	{
		$this->setUpSingleLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		touch($this->contentFile(), $modified = 123456);

		$this->assertSame($modified, $version->modified());
	}

	public function testModifiedSingleLanguageIfNotExists(): void
	{
		$this->setUpSingleLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$this->assertNull($version->modified());
	}

	public function testMoveToLanguage(): void
	{
		$this->setUpMultiLanguage();

		$version = new Version(
			model: $this->model,
			id: $versionId = VersionId::latest()
		);

		$this->assertContentFileDoesNotExist('en');
		$this->assertContentFileDoesNotExist('de');

		$fileEN = $this->contentFile('en');
		$fileDE = $this->contentFile('de');

		Data::write($fileEN, $content = [
			'title' => 'Test'
		]);

		$this->assertContentFileExists('en');
		$this->assertContentFileDoesNotExist('de');

		// move with string arguments
		$version->move('en', toLanguage: 'de');

		$this->assertContentFileDoesNotExist('en');
		$this->assertContentFileExists('de');

		$this->assertSame($content, Data::read($fileDE));

		// move with Language arguments
		$version->move($this->app->language('de'), toLanguage: $this->app->language('en'));

		$this->assertContentFileExists('en');
		$this->assertContentFileDoesNotExist('de');

		$this->assertSame($content, Data::read($fileEN));
	}

	public function testMoveToVersion(): void
	{
		$this->setUpMultiLanguage();

		$versionLatest = new Version(
			model: $this->model,
			id: $versionIdLatest = VersionId::latest()
		);

		$versionChanges = new Version(
			model: $this->model,
			id: $versionIdChanges = VersionId::changes()
		);

		$this->assertContentFileDoesNotExist('en', $versionIdLatest);
		$this->assertContentFileDoesNotExist('en', $versionIdChanges);

		$fileENLatest = $this->contentFile('en', $versionIdLatest);
		$fileENChanges   = $this->contentFile('en', $versionIdChanges);

		Data::write($fileENLatest, $content = [
			'title' => 'Test'
		]);

		$this->assertContentFileExists('en', $versionIdLatest);
		$this->assertContentFileDoesNotExist('en', $versionIdChanges);

		// move with string arguments
		$versionLatest->move('en', $versionIdChanges);

		$this->assertContentFileDoesNotExist('en', $versionIdLatest);
		$this->assertContentFileExists('en', $versionIdChanges);

		$this->assertSame($content, Data::read($fileENChanges));

		// move the version back
		$versionChanges->move('en', $versionIdLatest);

		$this->assertContentFileDoesNotExist('en', $versionIdChanges);
		$this->assertContentFileExists('en', $versionIdLatest);

		$this->assertSame($content, Data::read($fileENLatest));
	}

	public static function previewTokenIndexUrlProvider()
	{
		return [
			['/'],
			['/subfolder'],
			['/subfolder/'],
			['https://example.com'],
			['https://example.com/'],
			['https://example.com/subfolder'],
			['https://example.com/subfolder/'],
		];
	}

	#[DataProvider('previewTokenIndexUrlProvider')]
	public function testPreviewToken(string $indexUrl): void
	{
		$this->setUpSingleLanguage();

		$this->app = $this->app->clone([
			'urls' => [
				'index' => $indexUrl
			]
		]);

		$siteUrl = $this->app->url();
		$pageUrl = $this->app->page('a-page')->url();

		// site
		$version = new Version(
			model: $this->app->site(),
			id: VersionId::latest()
		);
		$expected = substr(hash_hmac('sha1', '{"url":"' . $siteUrl . '","versionId":"latest"}', static::tmp() . '/content'), 0, 10);
		$this->assertSame($expected, $version->previewToken());

		// homepage
		$version = new Version(
			model: $this->app->site()->page('home'),
			id: VersionId::latest()
		);
		$expected = substr(hash_hmac('sha1', '{"url":"' . $siteUrl . '","versionId":"latest"}', static::tmp() . '/content'), 0, 10);
		$this->assertSame($expected, $version->previewToken());

		// another page
		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);
		$expected = substr(hash_hmac('sha1', '{"url":"' . $pageUrl . '","versionId":"latest"}', static::tmp() . '/content'), 0, 10);
		$this->assertSame($expected, $version->previewToken());
	}

	public function testPreviewTokenCustomPreviewUrl(): void
	{
		$this->setUpSingleLanguage();

		$this->app = $this->app->clone([
			'options' => [
				'content' => [
					'salt' => 'testsalt'
				]
			]
		]);

		$page = new Page([
			'slug' => 'test',
			'blueprint' => [
				'name'    => 'test',
				'options' => [
					'preview' => '{{ page.url }}.json'
				]
			]
		]);

		$version = new Version(
			model: $page,
			id: VersionId::changes()
		);

		// the token must be bound to the custom preview URL, so it still
		// matches when the changed version is rendered
		$expected = substr(
			hash_hmac('sha1', '{"url":"' . $page->url() . '.json","versionId":"changes"}', 'testsalt'),
			0,
			10
		);

		$this->assertSame($expected, $version->previewToken());
	}

	public function testPreviewTokenCustomSalt(): void
	{
		$this->setUpSingleLanguage();

		$this->app->clone([
			'options' => [
				'content' => [
					'salt' => 'testsalt'
				]
			]
		]);

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$expected = substr(hash_hmac('sha1', '{"url":"/a-page","versionId":"latest"}', 'testsalt'), 0, 10);
		$this->assertSame($expected, $version->previewToken());
	}

	public function testPreviewTokenCustomSaltCallback(): void
	{
		$this->setUpSingleLanguage();

		$this->app = $this->app->clone([
			'options' => [
				'content' => [
					'salt' => function ($model) {
						$this->assertNull($model);

						return 'salt-lake-city';
					}
				]
			]
		]);

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$expected = substr(hash_hmac('sha1', '{"url":"/a-page","versionId":"latest"}', 'salt-lake-city'), 0, 10);
		$this->assertSame($expected, $version->previewToken());
	}

	public function testPreviewTokenInvalidModel(): void
	{
		$this->expectException(LogicException::class);
		$this->expectExceptionMessage('Invalid model type');

		$this->setUpSingleLanguage();

		$version = new Version(
			model: $this->model->file(),
			id: VersionId::latest()
		);

		$version->previewToken();
	}

	public function testPreviewTokenMissingHomePage(): void
	{
		$this->expectException(NotFoundException::class);
		$this->expectExceptionMessage('The home page does not exist');

		$app = new App();

		$version = new Version(
			model: $app->site(),
			id: VersionId::latest()
		);

		$version->previewToken();
	}

	public function testPublish(): void
	{
		$this->setUpSingleLanguage();
		$this->app->impersonate('kirby');

		$version = new Version(
			model: $this->model,
			id: VersionId::changes()
		);

		Data::write($fileLatest = $this->contentFile(null, VersionId::latest()), [
			'title' => 'Title Latest'
		]);

		Data::write($fileChanges = $this->contentFile(null, VersionId::changes()), [
			'title' => 'Title changes'
		]);

		$this->assertFileExists($fileLatest);
		$this->assertFileExists($fileChanges);

		$version->publish();

		$this->assertFileDoesNotExist($fileChanges);

		$this->assertSame('Title changes', Data::read($fileLatest)['title']);
	}

	public function testPublishAlreadyLatestVersion(): void
	{
		$this->setUpSingleLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$this->createContentSingleLanguage();

		$this->expectException(LogicException::class);
		$this->expectExceptionMessage('This version is already published');

		$version->publish();
	}

	public function testPublishEmptyChanges(): void
	{
		$this->setUpSingleLanguage();
		$this->app->impersonate('kirby');

		$version = new Version(
			model: $this->model,
			id: VersionId::changes()
		);

		Data::write($fileLatest = $this->contentFile(null, VersionId::latest()), [
			'title' => 'Title Latest'
		]);

		// a changes file that reads back empty, e.g. because
		// a parallel request is just creating it
		Data::write($fileChanges = $this->contentFile(null, VersionId::changes()), []);

		try {
			$version->publish();
			$this->fail('Expected exception was not thrown');
		} catch (NotFoundException $e) {
			$this->assertSame('The changes version has no content to publish', $e->getMessage());
		}

		// publishing nothing must not wipe the latest version
		$this->assertSame('Title Latest', Data::read($fileLatest)['title']);
		$this->assertFileExists($fileChanges);
	}

	public function testPublishNullValues(): void
	{
		$this->setUpSingleLanguage();

		$this->app->impersonate('kirby');

		$latest = $this->model->version('latest');

		$latest->save([
			'focus' => '50% 50%'
		]);

		// use the sibling method to get the changes version,
		// because this way, the model will have been updated
		// after the mutating save call above
		$changes = $latest->sibling('changes');

		// remove the focus point
		$changes->save([
			'focus' => null
		]);

		// publish the changes and overwrite the latest version
		$changes->publish();

		// get the latest version as array
		$latestContent = $changes->sibling('latest')->read();

		$this->assertArrayNotHasKey('focus', $latestContent, 'The focus point should have been removed');
	}

	public function testReadFromCacheAfterFileIsGone(): void
	{
		$this->setUpSingleLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::changes()
		);

		Data::write($file = $this->contentFile(null, VersionId::changes()), $content = [
			'title' => 'Test'
		]);

		$this->assertSame($content, $version->read());

		// a parallel request discards the version
		F::remove($file);

		$this->assertSame($content, $version->read());
		$this->assertSame($content, $version->content()->toArray());
	}

	public function testReadLatestWithoutContentFile(): void
	{
		$this->setUpSingleLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$this->assertFileDoesNotExist($this->contentFile());

		// the page has empty content if there's no default content file
		$this->assertSame([], $version->read());
	}

	public function testReadMultiLanguage(): void
	{
		$this->setUpMultiLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$expected = $this->createContentMultiLanguage();

		$this->assertSame($expected['en']['content'], $version->read('en'));
		$this->assertSame($expected['en']['content'], $version->read($this->app->language('en')));
		$this->assertSame($expected['de']['content'], $version->read('de'));
		$this->assertSame($expected['de']['content'], $version->read($this->app->language('de')));
	}

	public function testReadSingleLanguage(): void
	{
		$this->setUpSingleLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$expected = $this->createContentSingleLanguage();

		$this->assertSame($expected['content'], $version->read());
	}

	public function testReadWithDirtyFields(): void
	{
		$this->setUpSingleLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		Data::write($this->contentFile(), [
			'Title'    => 'Dirty title',
			'subTitle' => 'Dirty subtitle'
		]);

		// check for lower case field names
		$this->assertArrayHasKey('title', $version->read());
		$this->assertArrayHasKey('subtitle', $version->read());
	}

	public function testReadWithInvalidLanguage(): void
	{
		$this->setUpMultiLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$this->expectException(NotFoundException::class);
		$this->expectExceptionMessage('Invalid language: fr');

		$version->read('fr');
	}

	public function testReadWithNullValuesMultiLanguage(): void
	{
		$this->setUpMultiLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$version->save($contentEN = [
			'title'    => 'Title EN',
			'subtitle' => 'Subtitle EN'
		], 'en');

		$version->save([
			'title'    => null,
			'subtitle' => 'Subtitle DE'
		], 'de');

		$this->assertSame($contentEN, $version->read('en'));
		$this->assertSame(['subtitle' => 'Subtitle DE'], $version->read('de'));
	}

	public function testReadWithNullValuesSingleLanguage(): void
	{
		$this->setUpSingleLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$version->save([
			'title' => null,
			'subtitle' => 'Test'
		]);

		$expected = [
			'subtitle' => 'Test'
		];

		$this->assertSame($expected, $version->read());
	}

	public function testReplaceMultiLanguage(): void
	{
		$this->setUpMultiLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$expected = $this->createContentMultiLanguage();

		// with Language argument
		$version->replace([
			'title' => 'Updated Title English'
		], $this->app->language('en'));

		// with string argument
		$version->replace([
			'title' => 'Updated Title Deutsch',
		], 'de');

		$this->assertSame(['title' => 'Updated Title English'], Data::read($expected['en']['file']));
		$this->assertSame(['title' => 'Updated Title Deutsch'], Data::read($expected['de']['file']));
	}

	public function testReplaceSingleLanguage(): void
	{
		$this->setUpSingleLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$expected = $this->createContentSingleLanguage();

		$version->replace([
			'title' => 'Updated Title'
		]);

		$this->assertSame(['title' => 'Updated Title'], Data::read($expected['file']));
	}

	public function testReplaceWithDirtyFields(): void
	{
		$this->setUpMultiLanguage();

		// add a blueprint with an untranslatable field
		$this->app = $this->app->clone([
			'blueprints' => [
				'pages/article' => [
					'fields' => [
						'date' => [
							'type'      => 'date',
							'translate' => false
						]
					]
				]
			]
		]);

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$this->createContentMultiLanguage();

		// primary language
		$version->replace([
			'title'    => 'Test',
			'uuid'     => '12345',
			'Subtitle' => 'Subtitle',
			'date'     => '2012-12-12'
		], 'en');

		// secondary language
		$version->replace([
			'title'    => 'Test',
			'uuid'     => '12345',
			'Subtitle' => 'Subtitle',
			'date'     => '2012-12-12'
		], 'de');

		// check for lower case field names
		$this->assertArrayHasKey('subtitle', $version->read('en'));
		$this->assertArrayHasKey('subtitle', $version->read('de'));

		// check for removed uuid field in secondary language
		$this->assertArrayHasKey('uuid', $version->read('en'));
		$this->assertArrayNotHasKey('uuid', $version->read('de'));

		// check for untranslatable fields
		$this->assertArrayHasKey('date', $version->read('en'));
		$this->assertArrayNotHasKey('date', $version->read('de'));
	}

	public function testSaveExistingMultiLanguage(): void
	{
		$this->setUpMultiLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$expected = $this->createContentMultiLanguage();

		// with Language argument
		$version->save([
			'title' => 'Updated Title English'
		], $this->app->language('en'));

		// with string argument
		$version->save([
			'title' => 'Updated Title Deutsch',
		], 'de');

		$this->assertSame('Updated Title English', Data::read($expected['en']['file'])['title']);
		$this->assertSame('Subtitle English', Data::read($expected['en']['file'])['subtitle']);
		$this->assertSame('Updated Title Deutsch', Data::read($expected['de']['file'])['title']);
		$this->assertSame('Subtitle Deutsch', Data::read($expected['de']['file'])['subtitle']);
	}

	public function testSaveExistingSingleLanguage(): void
	{
		$this->setUpSingleLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$expected = $this->createContentSingleLanguage();

		$version->save([
			'title' => 'Updated Title'
		]);

		$this->assertSame('Updated Title', Data::read($expected['file'])['title']);
		$this->assertSame('Subtitle', Data::read($expected['file'])['subtitle']);
	}

	public function testSaveNonExistingMultiLanguage(): void
	{
		$this->setUpMultiLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$this->assertContentFileDoesNotExist('en');
		$this->assertContentFileDoesNotExist('de');

		// with Language argument
		$version->save([
			'title' => 'Test'
		], $this->app->language('en'));

		// with string argument
		$version->save([
			'title' => 'Test'
		], 'de');

		$this->assertContentFileExists('en');
		$this->assertContentFileExists('de');
	}

	public function testSaveNonExistingSingleLanguage(): void
	{
		$this->setUpSingleLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$this->assertContentFileDoesNotExist();

		$version->save([
			'title' => 'Test'
		]);

		$this->assertContentFileExists();
	}

	public function testSaveOverwriteMultiLanguage(): void
	{
		$this->setUpMultiLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$expected = $this->createContentMultiLanguage();

		// with Language argument
		$version->save([
			'title' => 'Updated Title English'
		], $this->app->language('en'), true);

		// with string argument
		$version->save([
			'title' => 'Updated Title Deutsch',
		], 'de', true);

		$this->assertSame(['title' => 'Updated Title English'], Data::read($expected['en']['file']));
		$this->assertSame(['title' => 'Updated Title Deutsch'], Data::read($expected['de']['file']));
	}

	public function testSaveOverwriteSingleLanguage(): void
	{
		$this->setUpSingleLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$expected = $this->createContentSingleLanguage();

		$version->save([
			'title' => 'Updated Title'
		], 'default', true);

		$this->assertSame(['title' => 'Updated Title'], Data::read($expected['file']));
	}

	public function testSibling(): void
	{
		$this->setUpSingleLanguage();

		// start from the latest version
		$latest  = $this->model->version('latest');
		// move to the changes version
		$changes = $latest->sibling('changes');

		$this->assertTrue($changes->id()->is('changes'));
		$this->assertSame($latest->model(), $changes->model());
	}

	public function testTouchMultiLanguage(): void
	{
		$this->setUpMultiLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		touch($rootEN = $this->contentFile('en'), 123456);
		touch($rootDE = $this->contentFile('de'), 123456);

		$this->assertSame(123456, filemtime($rootEN));
		$this->assertSame(123456, filemtime($rootDE));

		$minTime = time();

		// with Language argument
		$version->touch($this->app->language('en'));

		// with string argument
		$version->touch('de');

		clearstatcache();

		$this->assertGreaterThanOrEqual($minTime, filemtime($rootEN));
		$this->assertGreaterThanOrEqual($minTime, filemtime($rootDE));
	}

	public function testTouchSingleLanguage(): void
	{
		$this->setUpSingleLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		touch($root = $this->contentFile(), 123456);
		$this->assertSame(123456, filemtime($root));

		$minTime = time();

		$version->touch();

		clearstatcache();

		$this->assertGreaterThanOrEqual($minTime, filemtime($root));
	}

	public function testTranslation(): void
	{
		$this->setUpMultiLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::changes()
		);

		$translation = $version->translation();

		$this->assertInstanceOf(Translation::class, $translation);
		$this->assertSame('en', $translation->code());
		$this->assertSame($version, $translation->version());
		$this->assertSame($this->model, $translation->model());

		$translation = $version->translation('de');

		$this->assertSame('de', $translation->code());
		$this->assertSame($version, $translation->version());
	}

	public function testUnlockMultiLanguageWithWildcard(): void
	{
		$this->setUpMultiLanguage();

		$this->app->impersonate('kirby');

		$version = new Version(
			model: $this->model,
			id: VersionId::changes()
		);

		$fileEN = $this->contentFile('en', VersionId::changes());
		$fileDE = $this->contentFile('de', VersionId::changes());

		Data::write($fileEN, ['title' => 'Test', 'lock' => 'kirby']);
		Data::write($fileDE, ['title' => 'Test', 'lock' => 'kirby']);

		$version->unlock('*');

		$this->assertSame(['title' => 'Test'], Data::read($fileEN));
		$this->assertSame(['title' => 'Test'], Data::read($fileDE));
	}

	public function testUnlockSingleLanguage(): void
	{
		$this->setUpSingleLanguage();

		$this->app->impersonate('kirby');

		$version = new Version(
			model: $this->model,
			id: VersionId::changes()
		);

		$file = $this->contentFile(versionId: VersionId::changes());
		Data::write($file, [
			'title' => 'Test',
			'lock'  => 'kirby'
		]);

		$version->unlock();

		$this->assertSame(['title' => 'Test'], Data::read($file));
	}

	public function testUnlockWhenLockedByAnotherUser(): void
	{
		$this->setUpSingleLanguage();

		$this->app->impersonate('kirby');

		$version = new Version(
			model: $this->model,
			id: VersionId::changes()
		);

		$file = $this->contentFile(versionId: VersionId::changes());
		Data::write($file, [
			'title' => 'Test',
			'lock'  => 'another-user'
		]);

		$version->unlock();

		// lock must remain because the current user doesn't hold it
		$this->assertSame([
			'title' => 'Test',
			'lock'  => 'another-user'
		], Data::read($file));
	}

	public function testUnlockWhenLockedByAnotherUserWithForce(): void
	{
		$this->setUpSingleLanguage();

		$this->app->impersonate('kirby');

		$version = new Version(
			model: $this->model,
			id: VersionId::changes()
		);

		$file = $this->contentFile(versionId: VersionId::changes());
		Data::write($file, [
			'title' => 'Test',
			'lock'  => 'another-user'
		]);

		$version->unlock(force: true);

		$this->assertSame(['title' => 'Test'], Data::read($file));
	}

	public function testUnlockWhenNotExists(): void
	{
		$this->setUpSingleLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::changes()
		);

		// should not throw, just return early
		$version->unlock();

		$this->assertContentFileDoesNotExist(versionId: VersionId::changes());
	}

	public function testUpdateMultiLanguage(): void
	{
		$this->setUpMultiLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$expected = $this->createContentMultiLanguage();

		// with Language argument
		$version->update([
			'title' => 'Updated Title English'
		], $this->app->language('en'));

		// with string argument
		$version->update([
			'title' => 'Updated Title Deutsch',
		], 'de');

		$this->assertSame('Updated Title English', Data::read($expected['en']['file'])['title']);
		$this->assertSame('Subtitle English', Data::read($expected['en']['file'])['subtitle']);
		$this->assertSame('Updated Title Deutsch', Data::read($expected['de']['file'])['title']);
		$this->assertSame('Subtitle Deutsch', Data::read($expected['de']['file'])['subtitle']);
	}

	public function testUpdateSingleLanguage(): void
	{
		$this->setUpSingleLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$expected = $this->createContentSingleLanguage();

		$version->update([
			'title' => 'Updated Title'
		]);

		$this->assertSame('Updated Title', Data::read($expected['file'])['title']);
		$this->assertSame('Subtitle', Data::read($expected['file'])['subtitle']);
	}

	public function testUpdateVersionRemovedInParallel(): void
	{
		$this->setUpSingleLanguage();

		Data::write($this->contentFile(null, VersionId::changes()), [
			'title' => 'Title changes'
		]);

		$this->model->changeStorage(DiscardingStorage::class);
		DiscardingStorage::$discard = true;

		$this->expectException(NotFoundException::class);
		$this->expectExceptionMessage('The version has been removed by another request');

		$this->model->version('changes')->update(['text' => 'Text']);
	}

	public function testUpdateWithDirtyFields(): void
	{
		$this->setUpMultiLanguage();

		// add a blueprint with an untranslatable field
		$this->app = $this->app->clone([
			'blueprints' => [
				'pages/article' => [
					'fields' => [
						'date' => [
							'type'      => 'date',
							'translate' => false
						]
					]
				]
			]
		]);

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$this->createContentMultiLanguage();

		// primary language
		$version->update([
			'title'    => 'Test',
			'uuid'     => '12345',
			'Subtitle' => 'Subtitle',
			'date'     => '2012-12-12'
		], 'en');

		// secondary language
		$version->update([
			'title'    => 'Test',
			'uuid'     => '12345',
			'Subtitle' => 'Subtitle',
			'date'     => '2012-12-12'
		], 'de');

		// check for lower case field names
		$this->assertArrayHasKey('subtitle', $version->read('en'));
		$this->assertArrayHasKey('subtitle', $version->read('de'));

		// check for removed uuid field in secondary language
		$this->assertArrayHasKey('uuid', $version->read('en'));
		$this->assertArrayNotHasKey('uuid', $version->read('de'));

		// check for untranslatable fields
		$this->assertArrayHasKey('date', $version->read('en'));
		$this->assertArrayNotHasKey('date', $version->read('de'));
	}

	public function testUrlInvalidModel(): void
	{
		$this->expectException(LogicException::class);
		$this->expectExceptionMessage('Only pages and the site have a content preview URL');

		$this->setUpSingleLanguage();

		$version = new Version(
			model: $this->model->file(),
			id: VersionId::latest()
		);

		$version->url();
	}

	public function testUrlPage(): void
	{
		$this->setUpSingleLanguage();

		// authenticate
		$this->app->impersonate('kirby');

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$this->assertSame('/a-page', $version->url());
	}

	public static function pageUrlProvider(): array
	{
		return [
			// latest version
			[null, '/test', null, false, 'latest'],
			[null, '/test?{token}', '/test', true, 'latest'],
			[true, '/test', null, false, 'latest'],
			[true, '/test?{token}', '/test', true, 'latest'],
			['https://test.com', 'https://test.com', null, false, 'latest'],
			['https://test.com', 'https://test.com?{token}', 'https://test.com', true, 'latest'],
			['/something/different', '/something/different', '/something/different', false, 'latest'],
			['/something/different', '/something/different?{token}', '/something/different', true, 'latest'],
			['{{ site.url }}#{{ page.slug }}', '/#test', null, false, 'latest'],
			['{{ site.url }}#{{ page.slug }}', '/?{token}#test', '/', true, 'latest'],
			['{{ page.url }}?preview=true', '/test?preview=true', null, false, 'latest'],
			['{{ page.url }}?preview=true', '/test?preview=true&{token}', '/test', true, 'latest'],
			['{{ page.url }}/param:something', '/test/param:something', null, false, 'latest'],
			['{{ page.url }}/param:something', '/test/param:something?{token}', '/test', true, 'latest'],
			[false, null, null, false, 'latest'],
			[false, null, null, true, 'latest'],
			[null, null, null, false, 'latest', false],

			// changes version
			[null, '/test?{token}&_version=changes', '/test', false, 'changes'],
			[null, '/test?{token}&_version=changes', '/test', true, 'changes'],
			[true, '/test?{token}&_version=changes', '/test', false, 'changes'],
			[true, '/test?{token}&_version=changes', '/test', true, 'changes'],
			['https://test.com', 'https://test.com?{token}&_version=changes', 'https://test.com', false, 'changes'],
			['https://test.com', 'https://test.com?{token}&_version=changes', 'https://test.com', true, 'changes'],
			['/something/different', '/something/different?{token}&_version=changes', '/something/different', false, 'changes'],
			['/something/different', '/something/different?{token}&_version=changes', '/something/different', true, 'changes'],
			['{{ site.url }}#{{ page.slug }}', '/?{token}&_version=changes#test', '/', false, 'changes'],
			['{{ site.url }}#{{ page.slug }}', '/?{token}&_version=changes#test', '/', true, 'changes'],
			['{{ page.url }}?preview=true', '/test?preview=true&{token}&_version=changes', '/test', false, 'changes'],
			['{{ page.url }}?preview=true', '/test?preview=true&{token}&_version=changes', '/test', true, 'changes'],
			['{{ page.url }}/param:something', '/test/param:something?{token}&_version=changes', '/test', false, 'changes'],
			['{{ page.url }}/param:something', '/test/param:something?{token}&_version=changes', '/test', true, 'changes'],
			[false, null, null, false, 'changes'],
			[false, null, null, true, 'changes'],
			[null, null, null, false, 'changes', false],
		];
	}

	#[DataProvider('pageUrlProvider')]
	public function testUrlPageCustom(
		$input,
		$expected,
		$expectedUrl,
		bool $draft,
		string $versionId,
		bool $authenticated = true
	): void {
		$this->setUpSingleLanguage();

		$app = $this->app->clone([
			'users' => [
				[
					'id'    => 'test',
					'email' => 'test@getkirby.com',
					'role'  => 'editor'
				]
			],
			'roles' => [
				[
					'id'    => 'editor',
					'name'  => 'editor',
				]
			]
		]);

		// authenticate
		if ($authenticated === true) {
			$app->impersonate('test@getkirby.com');
		}

		$options = [];

		if ($input !== null) {
			$options = [
				'preview' => $input
			];
		}

		$page = new Page([
			'slug' => 'test',
			'isDraft' => $draft,
			'blueprint' => [
				'name'    => 'test',
				'options' => $options
			]
		]);

		if ($expected !== null) {
			$expectedToken = substr(
				hash_hmac(
					'sha1',
					'{"url":"' . $expectedUrl . '","versionId":"' . $versionId . '"}',
					$page->kirby()->root('content')
				),
				0,
				10
			);
			$expected = str_replace(
				'{token}',
				'_token=' . $expectedToken,
				$expected
			);
		}

		$version = new Version(
			model: $page,
			id: VersionId::from($versionId)
		);

		$this->assertSame($expected, $version->url());
	}

	public function testUrlPageUnauthenticated(): void
	{
		$this->setUpSingleLanguage();

		$version = new Version(
			model: $this->model,
			id: VersionId::latest()
		);

		$this->assertNull($version->url());
	}

	public function testUrlSite(): void
	{
		$this->setUpSingleLanguage();

		// authenticate
		$this->app->impersonate('kirby');

		$version = new Version(
			model: $this->app->site(),
			id: VersionId::latest()
		);

		$this->assertSame('/', $version->url());
	}

	public static function siteUrlProvider(): array
	{
		return [
			// latest version
			[null, '/', '/', 'latest'],
			['https://test.com', 'https://test.com', 'https://test.com', 'latest'],
			['{{ site.url }}#test', '/#test', '/', 'latest'],
			[false, null, null, 'latest'],
			[null, null, null, 'latest', false],

			// changes version
			[null, '/?{token}&_version=changes', '/', 'changes'],
			['https://test.com', 'https://test.com?{token}&_version=changes', 'https://test.com', 'changes'],
			['{{ site.url }}#test', '/?{token}&_version=changes#test', '/', 'changes'],
			[false, null, null, 'changes'],
			[null, null, null, 'changes', false],
		];
	}

	#[DataProvider('siteUrlProvider')]
	public function testUrlSiteCustom(
		$input,
		$expected,
		$expectedUrl,
		string $versionId,
		bool $authenticated = true
	): void {
		$this->setUpSingleLanguage();

		$options = [];

		if ($input !== null) {
			$options = [
				'preview' => $input
			];
		}

		$app = $this->app->clone([
			'users' => [
				[
					'id'    => 'test',
					'email' => 'test@getkirby.com',
					'role'  => 'editor'
				]
			],
			'roles' => [
				[
					'id'    => 'editor',
					'name'  => 'editor',
				]
			],
			'site' => [
				'blueprint' => [
					'name'    => 'site',
					'options' => $options
				]
			]
		]);

		// authenticate
		if ($authenticated === true) {
			$app->impersonate('test@getkirby.com');
		}

		$site = $app->site();

		if ($expected !== null) {
			$expectedToken = substr(
				hash_hmac(
					'sha1',
					'{"url":"' . $expectedUrl . '","versionId":"' . $versionId . '"}',
					$site->kirby()->root('content')
				),
				0,
				10
			);
			$expected = str_replace(
				'{token}',
				'_token=' . $expectedToken,
				$expected
			);
		}

		$version = new Version(
			model: $site,
			id: VersionId::from($versionId)
		);

		$this->assertSame($expected, $version->url());
	}

	public function testUrlSiteUnauthenticated(): void
	{
		$this->setUpSingleLanguage();

		$version = new Version(
			model: $this->app->site(),
			id: VersionId::latest()
		);

		$this->assertNull($version->url());
	}
}
