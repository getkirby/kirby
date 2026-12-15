<?php

use Kirby\Panel\Controller\View\SystemTreeViewController;
use Kirby\Panel\Controller\View\SystemViewController;

return [
	'system' => [
		'pattern' => 'system',
		'action'  => $kirby->option('panel.experimental.ssrSystem') === true
			? SystemTreeViewController::class
			: SystemViewController::class
	],
];
