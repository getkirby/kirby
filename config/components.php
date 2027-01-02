<?php

use Kirby\Cms\App;
use Kirby\Cms\Collection;
use Kirby\Cms\File;
use Kirby\Cms\FileVersion;
use Kirby\Cms\ModelWithContent;
use Kirby\Cms\Page;
use Kirby\Cms\User;
use Kirby\Content\PlainTextStorage;
use Kirby\Content\Storage;
use Kirby\Data\Data;
use Kirby\Email\Email;
use Kirby\Email\PHPMailer;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Exception\NotFoundException;
use Kirby\Filesystem\Asset;
use Kirby\Filesystem\F;
use Kirby\Filesystem\Filename;
use Kirby\Http\Uri;
use Kirby\Http\Url;
use Kirby\Image\Darkroom;
use Kirby\Session\Store;
use Kirby\Template\Snippet;
use Kirby\Template\Template;
use Kirby\Text\Markdown;
use Kirby\Text\SmartyPants;
use Kirby\Toolkit\A;
use Kirby\Toolkit\Str;
use Kirby\Uuid\Uuid;

return [

	/**
	 * Used by the `css()` helper
	 *
	 * @param string $url Relative or absolute URL
	 * @param string|array $options An array of attributes for the link tag or a media attribute string
	 */
	'css' => fn (App $kirby, string $url, $options = null): string => $url,

	/**
	 * Sends emails; replace it to use your own email provider
	 *
	 * @param \Kirby\Email\Email $email The email to send
	 * @return bool Whether the email has been sent
	 */
	'email' => function (App $kirby, Email $email): bool {
		return new PHPMailer(...$kirby->option('email.transport', []))->send($email);
	},

	/**
	 * Modify URLs for file objects
	 *
	 * @param \Kirby\Cms\File $file The original file object
	 */
	'file::url' => function (
		App $kirby,
		File $file
	): string {
		return $file->mediaUrl();
	},

	/**
	 * Adapt file characteristics
	 *
	 * @param array $options All thumb options (width, height, crop, blur, grayscale)
	 */
	'file::version' => function (
		App $kirby,
		File|Asset $file,
		array $options = []
	): File|Asset|FileVersion {
		// if file is not resizable, return
		if ($file->isResizable() === false) {
			return $file;
		}

		// create url and root
		$mediaRoot = $file->mediaDir();
		$template  = $mediaRoot . '/{{ name }}{{ attributes }}.{{ extension }}';
		$thumbRoot = new Filename($file->root(), $template, $options)->toString();
		$thumbName = basename($thumbRoot);
		$job       = $mediaRoot . '/.jobs/' . $thumbName . '.json';

		// additional protection against path traversal
		// e.g. from dynamic user-controlled file or asset objects
		// or malicious data in the `$options`; we check both for `../` and `..\` (Windows)
		if (Str::contains(Str::replace($thumbRoot, '\\', '/'), '../') === true) {
			throw new InvalidArgumentException('Received unexpected generated thumb root');
		}

		// check if the thumb or job file already exists
		if (
			file_exists($thumbRoot) === false &&
			file_exists($job) === false
		) {
			// if not, create job file
			try {
				Data::write(
					$job,
					[...$options, 'filename' => $file->filename()]
				);
			} catch (Throwable) {
				// if thumb doesn't exist yet and job file cannot
				// be created, return
				return $file;
			}
		}

		return new FileVersion(
			original:      $file,
			root:          $thumbRoot,
			url:           $file->mediaUrl($thumbName),
			modifications: $options
		);
	},

	/**
	 * Used by the `js()` helper
	 *
	 * @param string $url Relative or absolute URL
	 * @param string|array $options An array of attributes for the link tag or a media attribute string
	 */
	'js' => fn (App $kirby, string $url, $options = null): string => $url,

	/**
	 * Add your own Markdown parser
	 *
	 * @param string $text Text to parse
	 * @param array $options Markdown options
	 */
	'markdown' => function (
		App $kirby,
		string|null $text = null,
		array $options = []
	): string {
		static $markdown;
		static $config;

		// if the config options have changed or the component is called for the first time,
		// (re-)initialize the parser object
		if ($config !== $options) {
			$markdown = new Markdown($options);
			$config   = $options;
		}

		return $markdown->parse($text, $options['inline'] ?? false);
	},

	/**
	 * Add your own search engine
	 *
	 * @param \Kirby\Cms\Collection $collection Collection of searchable models
	 */
	'search' => function (
		App $kirby,
		Collection $collection,
		string|null $query = null,
		string|array $params = []
	): Collection {
		if (is_string($params) === true) {
			$params = ['fields' => Str::split($params, '|')];
		}

		$collection = clone $collection;
		$query      = trim($query ?? '');
		$options    = [
			'fields'    => [],
			'minlength' => 2,
			'score'     => [],
			'stopwords' => [],
			'words'     => false,
			...$params
		];

		if (is_int($options['minlength']) === false) {
			throw new InvalidArgumentException(
				message: 'The "minlength" search option must be an integer'
			);
		}

		// empty or too short search query
		if (Str::length($query) < $options['minlength']) {
			return $collection->limit(0);
		}

		$words = preg_replace('/(\s)/u', ',', $query);
		$words = Str::split($words, ',', $options['minlength']);

		if (is_array($options['stopwords']) === false) {
			throw new InvalidArgumentException(
				message: 'The "stopwords" search option must be an array'
			);
		}

		if ($options['stopwords'] !== []) {
			$words = array_diff($words, $options['stopwords']);
		}

		// returns an empty collection if there is no search word
		if ($words === []) {
			return $collection->limit(0);
		}

		$words = A::map(
			$words,
			fn ($value) => Str::wrap(preg_quote($value), $options['words'] ? '\b' : '')
		);

		$exact = preg_quote($query);

		if (is_bool($options['words']) === false) {
			throw new InvalidArgumentException(
				message: 'The "words" search option must be a boolean'
			);
		}

		if ($options['words']) {
			$exact = '(\b' . $exact . '\b)';
		}

		$query   = Str::lower($query);
		$preg    = '!(' . implode('|', $words) . ')!iu';
		$scores  = [];

		if (is_array($options['score']) === false) {
			throw new InvalidArgumentException(
				message: 'The "score" search option must be an array'
			);
		}

		if (is_array($options['fields']) === false) {
			throw new InvalidArgumentException(
				message: 'The "fields" search option must be an array'
			);
		}

		$results = $collection->filter(function ($item) use ($query, $exact, $preg, $options, &$scores) {
			$data   = $item->content()->toArray();
			$keys   = array_keys($data);
			$keys[] = 'id';

			if ($item instanceof User) {
				$keys[] = 'name';
				$keys[] = 'email';
				$keys[] = 'role';
			} elseif ($item instanceof Page) {
				// apply the default score for pages
				$options['score'] = [
					'id'    => 64,
					'title' => 64,
					...$options['score']
				];
			}

			if ($options['fields'] !== []) {
				$fields = array_map(strtolower(...), $options['fields']);
				$keys   = array_intersect($keys, $fields);
			}

			$scoring = [
				'hits'  => 0,
				'score' => 0
			];

			foreach ($keys as $key) {
				$score = $options['score'][$key] ?? 1;
				$value = $data[$key] ?? (string)$item->$key();

				$lowerValue = Str::lower($value);

				// check for exact matches
				if ($query == $lowerValue) {
					$scoring['score'] += 16 * $score;
					$scoring['hits']  += 1;

				// check for exact beginning matches
				} elseif (
					$options['words'] === false &&
					Str::startsWith($lowerValue, $query) === true
				) {
					$scoring['score'] += 8 * $score;
					$scoring['hits']  += 1;

				// check for exact query matches
				} elseif ($matches = preg_match_all('!' . $exact . '!ui', $value, $r)) {
					$scoring['score'] += 2 * $score;
					$scoring['hits']  += $matches;
				}

				// check for any match
				if ($matches = preg_match_all($preg, $value, $r)) {
					$scoring['score'] += $matches * $score;
					$scoring['hits']  += $matches;
				}
			}

			$scores[$item->id()] = $scoring;

			return $scoring['hits'] > 0;
		});

		return $results->sort(
			fn ($item) => $scores[$item->id()]['score'],
			'desc'
		);
	},

	/**
	 * Add your own session store
	 */
	'session::store' => function (App $kirby): string|Store {
		/** @var string $root */
		$root = $kirby->root('sessions');
		return $root;
	},

	/**
	 * Add your own SmartyPants parser
	 *
	 * @param string $text Text to parse
	 * @param array $options SmartyPants options
	 */
	'smartypants' => function (
		App $kirby,
		string|null $text = null,
		array $options = []
	): string {
		static $smartypants;
		static $config;

		// if the config options have changed or the component is called for the first time,
		// (re-)initialize the parser object
		if ($config !== $options) {
			$smartypants = new Smartypants($options);
			$config      = $options;
		}

		return $smartypants->parse($text);
	},

	/**
	 * Add your own snippet loader
	 *
	 * @param string|array $name Snippet name
	 * @param array $data Data array for the snippet
	 */
	'snippet' => function (
		App $kirby,
		string|array|null $name,
		array $data = [],
		bool $slots = false
	): Snippet|string {
		return Snippet::factory($name, $data, $slots);
	},

	/**
	 * Create a new storage object for the given model
	 */
	'storage' => function (
		App $kirby,
		ModelWithContent $model
	): Storage {
		return new PlainTextStorage(model: $model);
	},

	/**
	 * Add your own template engine
	 *
	 * @param string $name Template name
	 * @param string $type Extension type
	 * @param string $defaultType Default extension type
	 * @return \Kirby\Template\Template
	 */
	'template' => function (
		App $kirby,
		string $name,
		string $type = 'html',
		string $defaultType = 'html'
	) {
		return new Template($name, $type, $defaultType);
	},

	/**
	 * Add your own thumb generator
	 *
	 * @param string $src Root of the original file
	 * @param string $dst Template string for the root to the desired destination
	 * @param array $options All thumb options that should be applied: `width`, `height`, `crop`, `blur`, `grayscale`
	 */
	'thumb' => function (
		App $kirby,
		string $src,
		string $dst,
		array $options
	): string {
		$darkroom = Darkroom::factory(
			$kirby->option('thumbs.driver', 'gd'),
			$kirby->option('thumbs', [])
		);
		$options   = $darkroom->preprocess($src, $options);
		$root      = new Filename($src, $dst, $options)->toString();
		$extension = F::extension($root);

		// generate the thumb in a hidden temp file so broken output never appears
		// at the final path and the temp file is not picked up as model file
		$tempRoot  = F::dirname($root) . '/.' . F::name($root) . '.tmp-' . uniqid();

		// keep the original extension so the darkroom can infer the output format.
		if ($extension !== '') {
			$tempRoot .= '.' . $extension;
		}

		F::copy($src, $tempRoot, true);

		try {
			$darkroom->process($tempRoot, $options);

			// move the finished file into place so the final path
			// only appears once generation succeeded
			F::move($tempRoot, $root, true);
		} catch (Throwable $e) {
			// clean up the temp file so failed jobs don't leave broken output behind
			F::remove($tempRoot);
			throw $e;
		}

		return $root;
	},

	/**
	 * Modify all URLs
	 *
	 * @param string|null $path URL path
	 * @param array|string|null $options Array of options for the Uri class
	 * @throws \Kirby\Exception\NotFoundException If an invalid UUID was passed
	 */
	'url' => function (
		App $kirby,
		string|null $path = null,
		$options = null
	): string {
		$language = null;

		// get language from simple string option
		if (is_string($options) === true) {
			$language = $options;
			$options  = null;
		}

		// get language from array
		if (is_array($options) === true && isset($options['language']) === true) {
			$language = $options['language'];
			unset($options['language']);
		}

		// a relative base URL (e.g. `/subfolder`) is already
		// part of model URLs and must not be added twice
		$base    = $kirby->url();
		$prefix  = rtrim($base, '/');
		$hasBase = fn (string|null $path): bool =>
			$path !== null &&
			$prefix !== '' &&
			preg_match('!^' . preg_quote($prefix, '!') . '([/?#]|$)!', $path) === 1;

		// get a language url for the linked page, if the page can be found;
		// absolute urls never point to a page, unlike UUIDs and `//path`
		if (
			$kirby->multilang() === true &&
			$hasBase($path) === false &&
			(
				Url::isAbsolute($path) === false ||
				str_starts_with($path, '//') === true ||
				Uuid::is($path) === true
			)
		) {
			$parts = Str::split($path, '#');

			if ($parts[0] ?? null) {
				$page = $kirby->site()->find($parts[0]);

				// get the extension of the url, if there is one, to add it back later
				$extension = F::extension($parts[0]);
			} else {
				$page = $kirby->site()->page();
			}

			if ($page) {
				$path = $page->url($language);

				// add the extension back to the url, if there was one
				if (isset($extension) === true && $extension !== '') {
					$path .= '.' . $extension;
				}

				if (isset($parts[1]) === true) {
					$path .= '#' . $parts[1];
				}
			}
		}

		// keep relative urls
		if (
			$path !== null &&
			(str_starts_with($path, './')  || str_starts_with($path, '../'))
		) {
			return $path;
		}

		// support UUIDs
		if (
			$path !== null &&
			Uuid::is($path, ['page', 'file']) === true
		) {
			/**
			 * @var \Kirby\Cms\Page|\Kirby\Cms\File|null $model
			 */
			$model = Uuid::from($path)?->model();

			if ($model === null) {
				throw new NotFoundException(
					message: 'The model could not be found for "' . $path . '" uuid'
				);
			}

			$path = $model->url();
		}

		$url = $path;

		if ($url === null || $hasBase($url) === false) {
			$url = Url::makeAbsolute($url, $base);
		}

		if ($options === null) {
			return $url;
		}

		return new Uri($url, $options)->toString();
	},

];
