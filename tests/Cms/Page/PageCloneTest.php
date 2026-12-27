<?php

namespace Kirby\Cms;

use Kirby\Content\ImmutableMemoryStorage;
use Kirby\Content\MemoryStorage;
use Kirby\Content\PlainTextStorage;
use Kirby\Content\VersionId;
use Kirby\Data\Data;
use PHPUnit\Framework\Attributes\CoversClass;

class PageCloneTestStorage extends PlainTextStorage
{
	public function contentFile(VersionId $versionId, Language $language): string
	{
		return str_replace('.txt', '.custom.txt', parent::contentFile($versionId, $language));
	}
}

#[CoversClass(Page::class)]
class PageCloneTest extends ModelTestCase
{
	public const string TMP = KIRBY_TMP_DIR . '/Cms.PageClone';

	public function testClone(): void
	{
		$original = new Page([
			'slug' => 'test'
		]);

		$clone = $original->clone();

		$this->assertNotSame($original, $clone);
		$this->assertSame($original->slug(), $clone->slug());
		$this->assertSame($original->content()->toArray(), $clone->content()->toArray());
		$this->assertNotSame($original->storage(), $clone->storage());
		$this->assertInstanceOf($original->storage()::class, $clone->storage());
	}

	public function testCloneWithContentInMemory(): void
	{
		$original = new Page([
			'slug' => 'test'
		]);

		$original->changeStorage(MemoryStorage::class);
		$original->version()->save($content = ['title' => 'Title', 'uuid' => 'test-uuid']);
		$original->version('changes')->save(['title' => 'Changed Title']);

		$clone = $original->clone(['slug' => 'clone']);

		$this->assertSame('clone', $clone->slug());
		$this->assertInstanceOf(MemoryStorage::class, $clone->storage());
		$this->assertNotSame($original->storage(), $clone->storage());
		$this->assertSame($content, $clone->content()->toArray());
		$this->assertSame('Changed Title', $clone->version('changes')->content()->title()->value());

		$clone->version()->save(['title' => 'New Title']);

		$this->assertSame($content, $original->content()->toArray());
	}

	public function testCloneWithContentOnDisk(): void
	{
		$original = new Page([
			'slug' => 'test'
		]);

		Data::write(static::TMP . '/content/test/default.txt', $content = [
			'title'    => 'Title',
			'subtitle' => 'Subtitle'
		]);

		$clone = $original->clone();

		$this->assertSame($content, $clone->content()->toArray());
		$this->assertSame($original->content()->toArray(), $clone->content()->toArray());
	}

	public function testCloneWithCustomStorage(): void
	{
		Data::write($file = static::TMP . '/content/test/default.txt', $content = [
			'title' => 'Title'
		]);

		$original = new Page([
			'slug' => 'test'
		]);

		$original->changeStorage(PageCloneTestStorage::class, copy: true);
		$original->version()->update(['title' => 'Custom Title']);

		$clone = $original->clone();

		$this->assertInstanceOf(PageCloneTestStorage::class, $clone->storage());
		$this->assertSame('Custom Title', $clone->title()->value());
		$this->assertSame($content, Data::read($file));
	}

	public function testCloneWithOutdatedContent(): void
	{
		$original = Page::create([
			'slug'    => 'test',
			'content' => ['title' => 'Title', 'uuid' => 'test-uuid']
		]);

		$updated = $original->update(['title' => 'New Title']);
		$file    = $updated->version()->contentFile();
		$clone   = $original->clone();

		$this->assertInstanceOf(ImmutableMemoryStorage::class, $clone->storage());
		$this->assertSame('Title', $clone->title()->value());
		$this->assertSame('test-uuid', $clone->content()->get('uuid')->value());
		$this->assertSame('New Title', Data::read($file)['title']);
	}

	public function testCloneWithTranslationsInMemory(): void
	{
		$this->setUpMultiLanguage();

		$original = new Page([
			'slug' => 'test'
		]);

		$original->changeStorage(MemoryStorage::class);
		$original->version()->save($contentEN = ['title' => 'Title EN'], 'en');
		$original->version()->save($contentDE = ['title' => 'Title DE'], 'de');

		$clone = $original->clone();

		$this->assertSame($contentEN, $clone->content('en')->toArray());
		$this->assertSame($contentDE, $clone->content('de')->toArray());
	}

	public function testCloneWithTranslationsOnDisk(): void
	{
		$this->setUpMultiLanguage();

		$original = new Page([
			'slug' => 'test',
		]);

		Data::write(static::TMP . '/content/test/default.en.txt', $contentEN = [
			'title'    => 'Title EN',
			'subtitle' => 'Subtitle EN'
		]);

		Data::write(static::TMP . '/content/test/default.de.txt', $contentDE = [
			'title'    => 'Title DE',
			'subtitle' => 'Subtitle DE'
		]);

		$clone = $original->clone();

		$this->assertSame($contentEN, $clone->content('en')->toArray());
		$this->assertSame($contentDE, $clone->content('de')->toArray());
		$this->assertSame($original->content('en')->toArray(), $clone->content('en')->toArray());
		$this->assertSame($original->content('de')->toArray(), $clone->content('de')->toArray());
	}

	public function testCloneWithVirtualContent(): void
	{
		$original = new Page([
			'slug' => 'test',
			'content' => [
				'title' => 'Test Title',
				'subtitle' => 'Test Subtitle'
			]
		]);

		$clone = $original->clone();

		$this->assertSame($original->content()->toArray(), $clone->content()->toArray());
	}

	public function testCloneWithVirtualTranslations(): void
	{
		$this->setUpMultiLanguage();

		$original = new Page([
			'slug' => 'test',
			'translations' => [
				[
					'code' => 'en',
					'content' => $contentEN = [
						'title' => 'Test Title',
					]
				],
				[
					'code' => 'de',
					'content' => $contentDE = [
						'title' => 'Test Title DE',
					]
				]
			]
		]);

		$clone = $original->clone();

		$this->assertSame($original->content('en')->toArray(), $clone->content('en')->toArray());
		$this->assertSame($original->content('de')->toArray(), $clone->content('de')->toArray());
	}
}
