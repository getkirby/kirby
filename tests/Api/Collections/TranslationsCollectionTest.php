<?php

namespace Kirby\Api;

use PHPUnit\Framework\Attributes\CoversFile;

#[CoversFile(KIRBY_DIR . '/config/api/collections.php')]
class TranslationsCollectionTest extends TestCase
{
	public function testCollection(): void
	{
		$collection = $this->api->collection('translations', $this->app->translations()->filter('id', 'en'));
		$result     = $collection->toArray();

		$this->assertCount(1, $result);
		$this->assertSame('en', $result[0]['id']);
	}
}
