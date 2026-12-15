<?php

namespace Kirby\Panel\Areas;

use Kirby\Panel\Controller\View\SystemTreeViewController;
use Kirby\Panel\Controller\View\SystemViewController;
use Kirby\Panel\TestCase;

class SystemViewsTest extends TestCase
{
	public const string TMP = KIRBY_TMP_DIR . '/Panel.Areas.SystemViews';

	public function testAction(): void
	{
		$kirby = $this->app;
		$views = require KIRBY_DIR . '/config/areas/system/views.php';

		$this->assertSame(SystemViewController::class, $views['system']['action']);
	}

	public function testActionWithExperimentalOption(): void
	{
		$kirby = $this->app->clone([
			'options' => [
				'panel' => ['experimental' => ['ssrSystem' => true]]
			]
		]);

		$views = require KIRBY_DIR . '/config/areas/system/views.php';

		$this->assertSame(SystemTreeViewController::class, $views['system']['action']);
	}
}
