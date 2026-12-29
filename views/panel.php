<?php

use Kirby\Toolkit\Html;

/**
 * @var \Kirby\Cms\App $kirby
 * @var array<string, mixed> $assets
 * @var array<string, mixed> $state
 * @var string $panelUrl
 * @var string $nonce
 */ ?>
<!DOCTYPE html>
<html>
<head>

	<meta charset="utf-8" />
	<meta name="viewport" content="width=device-width,initial-scale=1.0">
	<meta name="referrer" content="same-origin">
	<meta name="robots" content="noindex, nofollow">

	<title>Kirby Panel</title>

	<script type="importmap" nonce="<?= $nonce ?>">
	{
		"imports": <?= json_encode($assets['import-maps'] ?? [], JSON_HEX_TAG) ?>
	}
	</script>

	<script nonce="<?= $nonce ?>">
	// features that first shipped in the minimum
	// browser versions from panel/.browserslistrc
	if (
		window.HTMLDialogElement === undefined ||
		window.HTMLDialogElement.prototype.requestClose === undefined ||
		("direction" in window.Selection.prototype) === false
	) {
		window.location.replace("<?= $panelUrl ?>browser");
	}
	</script>

	<script nonce="<?= $nonce ?>">
	// set the theme before the first paint,
	// resolved like `current` in panel/src/panel/theme.ts
	{
		let theme = localStorage.getItem("kirby$theme") ?? <?= json_encode($state['config']['theme'] ?? 'system', JSON_HEX_TAG) ?>;

		if (theme === "system") {
			theme = window.matchMedia("(prefers-color-scheme: dark)").matches ? "dark" : "light";
		}

		document.documentElement.dataset.theme = theme;
	}
	</script>

	<style nonce="<?= $nonce ?>">
	/* lives here, not in the Panel styles, so that it applies
	   before they load (in dev mode, Vite injects them via JS) */
	:root {
		color-scheme: light only;
	}
	:root[data-theme="dark"] {
		color-scheme: dark only;
	}
	</style>

	<?php foreach ($assets['css'] as $css): ?>
	<link nonce="<?= $nonce ?>" rel="stylesheet" href="<?= $css ?>">
	<?php endforeach ?>

	<?php foreach ($assets['icons'] as $icon): ?>
	<?= Html::tag('link', null, $icon) ?>
	<?php endforeach ?>

	<?php foreach ($assets['import-maps'] as $url): ?>
	<link rel="modulepreload" href="<?= $url ?>">
	<?php endforeach ?>
	<?php foreach ($assets['js'] as $js): ?>
	<?php if (($js['type'] ?? null) === 'module' && ($js['defer'] ?? null) !== true): ?>
	<link rel="modulepreload" href="<?= $js['src'] ?>">
	<?php endif ?>
	<?php foreach ($js['plugins'] ?? [] as $plugin): ?>
	<link rel="modulepreload" href="<?= $plugin ?>">
	<?php endforeach ?>
	<?php endforeach ?>

	<link rel="prefetch" href="<?= $assets['sprite'] ?>">

	<base href="<?= $panelUrl ?>">
</head>
<body>
	<div id="app"></div>

	<noscript>
		Please enable JavaScript in your browser
	</noscript>

	<script nonce="<?= $nonce ?>">
	// Panel state setup
	window.panelState = <?= json_encode($state, JSON_HEX_TAG) ?>;
	</script>

	<?php foreach ($assets['js'] as $key => $js): ?>
		<?php if ($key === 'index'): ?>
			<script nonce="<?= $nonce ?>">
			// plugin scripts, loaded by the Panel
			window.panelPlugins = <?= json_encode($js['plugins']) ?>;
			</script>
			<script type="module" nonce="<?= $nonce ?>" src="<?= $js['src'] ?>"></script>
		<?php else: ?>
			<?= Html::tag('script', '', $js) . PHP_EOL ?>
		<?php endif ?>
	<?php endforeach ?>

</body>
</html>
