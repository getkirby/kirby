<?php

namespace Kirby\Uuid;

use PHPUnit\Framework\Attributes\CoversFile;

#[CoversFile(KIRBY_DIR . '/config/routes.php')]
class PermalinksTest extends TestCase
{
	public function testRouting(): void
	{
		// not cached, should fail (redirect to error)
		$response = $this->app->call('/@/page/my-page');
		$this->assertFalse($response);

		// cached, should redirect to page A
		$this->app->page('page-a')->uuid()->populate();
		$response = $this->app->call('/@/page/my-page')->send();
		$this->assertSame(302, $response->code());
		$this->assertSame('https://getkirby.com/page-a', $response->header('Location'));

		// check if ->url() populates cache
		$uuid = $this->app->page('page-a')->uuid();
		$uuid->clear();
		$response = $this->app->call('/@/page/my-page');
		$this->assertFalse($response);

		$permalink = new Permalink($uuid);
		$permalink->url();
		$response = $this->app->call('/@/page/my-page')->send();
		$this->assertSame(302, $response->code());
		$this->assertSame('https://getkirby.com/page-a', $response->header('Location'));
	}

	public function testRoutingWithRelativeUrl(): void
	{
		$app = $this->app->clone([
			'urls' => ['index' => '/subfolder']
		]);

		$app->page('page-a')->uuid()->populate();
		$response = $app->call('/@/page/my-page')->send();
		$this->assertSame('/subfolder/page-a', $response->header('Location'));
	}
}
