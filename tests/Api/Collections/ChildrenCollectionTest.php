<?php

namespace Kirby\Api;

use Kirby\Cms\Site;
use PHPUnit\Framework\Attributes\CoversFile;

#[CoversFile(KIRBY_DIR . '/config/api/collections.php')]
class ChildrenCollectionTest extends CollectionTestCase
{
	public const string TMP = KIRBY_TMP_DIR . '/Api.ChildrenCollection';

	public function testCollection(): void
	{
		$site = new Site([
			'children' => [
				['slug' => 'a'],
				['slug' => 'b'],
			]
		]);

		$collection = $this->api->collection('children', $site->children());
		$result     = $collection->toArray();

		$this->assertCount(2, $result);
		$this->assertSame('a', $result[0]['id']);
		$this->assertSame('b', $result[1]['id']);
	}
}
