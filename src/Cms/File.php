<?php

namespace Kirby\Cms;

use Exception;
use IntlDateFormatter;
use Kirby\Blueprint\FileBlueprint;
use Kirby\Exception\BadMethodCallException;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Filesystem\F;
use Kirby\Filesystem\File as FilesystemFile;
use Kirby\Guards\FileGuards;
use Kirby\Http\Response;
use Kirby\Image\Dimensions;
use Kirby\Image\Exif;
use Kirby\Panel\File as Panel;
use Kirby\Toolkit\BlockCollectionAccess;
use Kirby\Toolkit\Str;
use Kirby\Uuid\FileUuid;

/**
 * The `$file` object provides a set
 * of methods that can be used when
 * dealing with a single image or
 * other media file, like getting the
 * URL or resizing an image. It also
 * handles file meta data.
 *
 * The file on disk is represented by a
 * `Kirby\Filesystem\File` object, which can be
 * accessed via `::asset()`. In addition the
 * File class handles meta data via `Kirby\Content\Content`.
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 *
 * @use HasSiblings<Files>
 * @method FileUuid|null uuid()
 */
class File extends ModelWithContent
{
	use FileActions;
	use FileModifications;
	use HasMethods;
	use HasSiblings;

	public const string CLASS_ALIAS = 'file';

	/**
	 * The file on disk
	 */
	protected FilesystemFile|null $asset = null;

	/**
	 * Cache for the initialized blueprint object
	 */
	protected FileBlueprint|null $blueprint = null;
	protected string $filename;
	protected string|null $id = null;

	/**
	 * Cache for the media token
	 */
	protected string|null $mediaToken = null;

	/**
	 * The parent object
	 */
	protected Page|Site|User|null $parent = null;

	/**
	 * The absolute path to the file
	 */
	protected string|null $root;
	protected string|null $template;

	/**
	 * The public file Url
	 */
	protected string|null $url;

	/**
	 * Creates a new File object
	 *
	 * @param array<string, mixed> $props
	 */
	public function __construct(array $props)
	{
		if (isset($props['filename'], $props['parent']) === false) {
			throw new InvalidArgumentException(
				message: 'The filename and parent are required'
			);
		}

		$this->filename = $props['filename'];
		$this->parent   = $props['parent'];
		$this->template = $props['template'] ?? null;
		// Always set the root to null, to invoke
		// auto root detection
		$this->root     = null;
		$this->url      = $props['url'] ?? null;

		// Set blueprint before setting content
		// or translations in the parent constructor.
		// Otherwise, the blueprint definition cannot be
		// used when creating the right field values
		// for the content.
		$this->setBlueprint($props['blueprint'] ?? null);

		parent::__construct($props);
	}

	/**
	 * Magic caller for file methods
	 * and content fields. (in this order)
	 *
	 * @throws BadMethodCallException For methods of the file on disk
	 */
	public function __call(string $method, array $arguments = []): mixed
	{
		// public property access
		if (isset($this->$method) === true) {
			return $this->$method;
		}

		// file methods
		if ($this->hasMethod($method)) {
			return $this->callMethod($method, $arguments);
		}

		// low-level methods of the file on disk must be called
		// explicitly, e.g. to not bypass the file actions
		if (method_exists($this->asset(), $method) === true) {
			throw new BadMethodCallException(
				message: 'The method "' . $method . '" is only available via `$file->asset()->' . $method . '()`'
			);
		}

		// content fields
		return $this->content()->get($method);
	}

	/**
	 * Improved `var_dump` output
	 */
	public function __debugInfo(): array
	{
		return [
			...$this->toArray(),
			'content'  => $this->content(),
			'siblings' => $this->siblings(),
		];
	}

	/**
	 * Returns the `<img>` tag for images,
	 * otherwise the URL of the file
	 */
	public function __toString(): string
	{
		if ($this->type() === 'image') {
			return $this->html();
		}

		return $this->url();
	}

	/**
	 * Returns the url to api endpoint
	 * @internal
	 */
	#[BlockCollectionAccess]
	public function apiUrl(bool $relative = false): string
	{
		return $this->parent()->apiUrl($relative) . '/files/' . $this->filename();
	}

	/**
	 * Returns the object for the file on disk
	 */
	public function asset(): FilesystemFile
	{
		// the URL is resolved lazily, as custom `file::url`
		// components might rely on `$file->asset()` themselves
		return $this->asset ??= new FilesystemFile(
			root: $this->root(),
			url:  fn () => $this->url()
		);
	}

	/**
	 * Returns the file content as base64 encoded string
	 */
	public function base64(): string
	{
		return $this->asset()->base64();
	}

	/**
	 * Returns the FileBlueprint object for the file
	 */
	public function blueprint(): FileBlueprint
	{
		/** @var FileBlueprint */
		return $this->blueprint ??= FileBlueprint::factory(
			$this,
			'files/' . $this->template(),
			'files/default'
		);
	}

	/**
	 * Returns an array with all blueprints that are available for the file
	 * by comparing the file list fields of the parent model
	 *
	 * @return list<array{name: string, title: string}>
	 */
	public function blueprints(string|null $inField = null): array
	{
		// get cached results for the current file model
		// (except when collecting for a specific field)
		if ($inField === null && $this->blueprints !== null) {
			return $this->blueprints; // @codeCoverageIgnore
		}

		// always include the current template as option
		$templates = [
			$this->template() ?? 'default',
			...$this->parent()->blueprint()->acceptRules()->fileBlueprints($inField)
		];

		// make sure every template is only included once
		$templates = array_unique(array_filter($templates));

		// load the blueprint details for each collected template name
		$blueprints = [];

		foreach ($templates as $template) {
			// default template doesn't need to exist as file
			// to be included in the list
			if ($template === 'default') {
				$blueprints[$template] = [
					'name'  => 'default',
					'title' => '– (default)',
				];
				continue;
			}

			if ($blueprint = FileBlueprint::factory($this, 'files/' . $template)) {
				try {
					// ensure that file matches `accept` option,
					// if not remove template from available list
					$this->match($blueprint->accept());

					$blueprints[$template] = [
						'name'  => $name = Str::after($blueprint->name(), '/'),
						'title' => $blueprint->title() . ' (' . $name . ')',
					];
				} catch (Exception) {
					// skip when `accept` doesn't match
				}
			}
		}

		$blueprints = array_values($blueprints);

		// sort blueprints alphabetically while
		// making sure the default blueprint is on top of list
		usort($blueprints, fn ($a, $b) => match (true) {
			$a['name'] === 'default' => -1,
			$b['name'] === 'default' => 1,
			default => strnatcmp($a['title'], $b['title'])
		});

		// no caching for when collecting for a specific field
		if ($inField !== null) {
			return $blueprints; // @codeCoverageIgnore
		}

		return $this->blueprints = $blueprints;
	}

	/**
	 * Store the template in addition to the
	 * other content.
	 * @unstable
	 */
	public function contentFileData(
		array $data,
		string|null $languageCode = null
	): array {
		$language = Language::ensure($languageCode);

		// only add the template in, if the $data array
		// doesn't explicitly unset it and it was already
		// set in the content before
		if (array_key_exists('template', $data) === false && $template = $this->template()) {
			$data['template'] = $template;
		}

		// don't store the template field for the default template
		if (($data['template'] ?? null) === 'default') {
			unset($data['template']);
		}

		// only keep the template and sort fields in the
		// default language
		if ($language->isDefault() === false) {
			unset($data['template'], $data['sort']);
		}

		return $data;
	}

	/**
	 * Returns the file as data uri
	 */
	public function dataUri(bool $base64 = true): string
	{
		return $this->asset()->dataUri($base64);
	}

	/**
	 * Returns the dimensions of the file or
	 * `null` if the file has no visual dimensions
	 */
	public function dimensions(): Dimensions|null
	{
		return $this->asset()->dimensions();
	}

	/**
	 * Sends all needed headers for the file
	 * to be downloaded and returns its content
	 */
	#[BlockCollectionAccess]
	public function download(string|null $filename = null): string
	{
		return $this->asset()->download($filename);
	}

	/**
	 * Returns the exif object for image files
	 */
	public function exif(): Exif|null
	{
		return $this->asset()->exif();
	}

	/**
	 * Checks if the file exists on disk
	 */
	public function exists(): bool
	{
		return $this->asset()->exists();
	}

	/**
	 * Returns the lowercase extension (without .)
	 */
	public function extension(): string
	{
		return $this->asset()->extension();
	}

	/**
	 * Constructs a File object
	 *
	 * @param array<string, mixed> $props
	 */
	public static function factory(array $props): static
	{
		return new static($props);
	}

	/**
	 * Returns the filename with extension
	 */
	public function filename(): string
	{
		return $this->filename;
	}

	/**
	 * Returns the parent Files collection
	 */
	public function files(): Files
	{
		return $this->siblingsCollection();
	}

	/**
	 * Returns the guards object for this file
	 */
	public function guards(): FileGuards
	{
		return FileGuards::for($this);
	}

	/**
	 * Returns a md5 hash of the root
	 */
	public function hash(): string
	{
		return $this->asset()->hash();
	}

	/**
	 * Sends an appropriate header for the file
	 */
	#[BlockCollectionAccess]
	public function header(bool $send = true): Response|null
	{
		return $this->asset()->header($send);
	}

	/**
	 * Returns the height of the file or `null`
	 * if the file has no visual dimensions
	 */
	public function height(): int|null
	{
		return $this->asset()->height();
	}

	/**
	 * Converts the file to html
	 *
	 * @param array<string, mixed> $attr
	 */
	public function html(array $attr = []): string
	{
		return $this->asset()->html([
			'alt' => $this->alt(),
			...$attr
		]);
	}

	/**
	 * Returns the id
	 */
	public function id(): string
	{
		if (
			$this->parent() instanceof Page ||
			$this->parent() instanceof User
		) {
			return $this->id ??= $this->parent()->id() . '/' . $this->filename();
		}

		return $this->id ??= $this->filename();
	}

	/**
	 * Returns the PHP imagesize array
	 */
	public function imagesize(): array|false
	{
		return $this->asset()->imagesize();
	}

	/**
	 * Compares the current object with the given file object
	 */
	public function is(File $file): bool
	{
		return $this->id() === $file->id();
	}

	/**
	 * Checks if the file is accessible to the current user
	 * This permission depends on the `read` option until v7
	 */
	public function isAccessible(): bool
	{
		// TODO: remove this check when `read` option deprecated in v7
		if ($this->isReadable() === false) {
			return false;
		}

		return $this->guards()->isAvailable('access');
	}

	/**
	 * Checks if the given file is the exact same file as the
	 * one that already exists under the same name, template
	 * included
	 */
	public function isIdentical(FilesystemFile $file): bool
	{
		if ($this->exists() === false) {
			return false;
		}

		// the model is based on the props of the new file,
		// to compare templates, we need to get the props of
		// the already existing file from meta content file
		$existing = $this->parent()->file($this->filename());

		return
			$existing !== null &&
			$this->sha1() === $file->sha1() &&
			$this->template() === $existing->template();
	}

	/**
	 * Checks if the dimensions of the file are landscape
	 */
	public function isLandscape(): bool
	{
		return $this->asset()->isLandscape();
	}

	/**
	 * Check if the file can be listable by the current user
	 * This permission depends on the `read` option until v7
	 */
	public function isListable(): bool
	{
		// not accessible also means not listable
		// (which covers the `read` check as well)
		if ($this->isAccessible() === false) {
			return false;
		}

		return $this->guards()->isAvailable('list');
	}

	/**
	 * Checks if the dimensions of the file are portrait
	 */
	public function isPortrait(): bool
	{
		return $this->asset()->isPortrait();
	}

	/**
	 * Check if the file can be read by the current user
	 *
	 * @todo Deprecate `read` option in v7 and make the necessary changes for `access` and `list` options.
	 */
	public function isReadable(): bool
	{
		return $this->guards()->isAvailable('read');
	}

	/**
	 * Checks if the file is a resizable image
	 */
	public function isResizable(): bool
	{
		return $this->asset()->isResizable();
	}

	/**
	 * Checks if the dimensions of the file are square
	 */
	public function isSquare(): bool
	{
		return $this->asset()->isSquare();
	}

	/**
	 * Checks if a preview can be displayed for the file
	 * in the Panel or in the frontend
	 */
	public function isViewable(): bool
	{
		return $this->asset()->isViewable();
	}

	/**
	 * Checks if the file is writable
	 */
	public function isWritable(): bool
	{
		return $this->asset()->isWritable();
	}

	/**
	 * Runs a set of validations on the file
	 */
	public function match(array $rules): bool
	{
		return $this->asset()->match($rules);
	}

	/**
	 * Returns the absolute path to the media folder
	 * for the file and its versions
	 * @since 5.0.0
	 */
	#[BlockCollectionAccess]
	public function mediaDir(): string
	{
		return $this->parent()->mediaDir() . '/' . $this->mediaHash();
	}

	/**
	 * Creates a unique media hash
	 */
	#[BlockCollectionAccess]
	public function mediaHash(): string
	{
		return $this->mediaToken() . '-' . $this->modifiedFile();
	}

	/**
	 * Returns the absolute path to the file in the public media folder
	 *
	 * @param $filename Optional override for the filename
	 */
	#[BlockCollectionAccess]
	public function mediaRoot(string|null $filename = null): string
	{
		$filename ??= $this->filename();

		return $this->mediaDir() . '/' . $filename;
	}

	/**
	 * Creates a non-guessable token string for this file
	 */
	#[BlockCollectionAccess]
	public function mediaToken(): string
	{
		return $this->mediaToken ??= substr($this->kirby()->contentToken($this, $this->id()), 0, 10);
	}

	/**
	 * Returns the absolute Url to the file in the public media folder
	 *
	 * @param $filename Optional override for the filename
	 */
	public function mediaUrl(string|null $filename = null): string
	{
		$filename ??= $this->filename();

		return $this->parent()->mediaUrl() . '/' . $this->mediaHash() . '/' . $filename;
	}

	/**
	 * Detects the mime type of the file
	 */
	public function mime(): string|null
	{
		return $this->asset()->mime();
	}

	/**
	 * Get the file's last modification time.
	 *
	 * @param 'date'|'intl'|'strftime'|null $handler Date handler, `null` for the configured one
	 * @return ($format is null ? int : string|false)
	 */
	public function modified(
		string|IntlDateFormatter|null $format = null,
		string|null $handler = null,
		string|null $languageCode = null
	): string|int|false {
		$file     = $this->modifiedFile();
		$content  = $this->modifiedContent($languageCode);
		$modified = max($file, $content);

		return Str::date($modified, $format, $handler);
	}

	/**
	 * Timestamp of the last modification
	 * of the content file
	 */
	protected function modifiedContent(string|null $languageCode = null): int
	{
		return $this->version('latest')->modified($languageCode ?? 'current') ?? 0;
	}

	/**
	 * Timestamp of the last modification
	 * of the source file
	 */
	protected function modifiedFile(): int
	{
		return F::modified($this->root()) ?: 0;
	}

	/**
	 * Returns the filename without extension
	 */
	public function name(): string
	{
		return $this->asset()->name();
	}

	/**
	 * Returns the file size in a human-readable format
	 */
	public function niceSize(string|false|null $locale = null): string
	{
		return $this->asset()->niceSize($locale);
	}

	/**
	 * Returns the orientation as string
	 * `landscape` | `portrait` | `square`
	 */
	public function orientation(): string|false
	{
		return $this->asset()->orientation();
	}

	/**
	 * Returns the parent Page object
	 */
	public function page(): Page|null
	{
		$parent = $this->parent();

		if ($parent instanceof Page) {
			return $parent;
		}

		return null;
	}

	/**
	 * Returns the panel info object
	 */
	public function panel(): Panel
	{
		return new Panel($this);
	}

	/**
	 * Returns the parent object
	 */
	public function parent(): Page|Site|User
	{
		return $this->parent ??= $this->kirby()->site();
	}

	/**
	 * Returns the parent id if a parent exists
	 */
	public function parentId(): string|null
	{
		return $this->parent()->id();
	}

	/**
	 * Returns a collection of all parent pages
	 */
	public function parents(): Pages
	{
		if ($this->parent() instanceof Page) {
			return $this->parent()->parents()->prepend(
				$this->parent()->id(),
				$this->parent()
			);
		}

		return new Pages();
	}

	/**
	 * Return the permanent URL to the file using its UUID
	 * @since 3.8.0
	 */
	public function permalink(): string|null
	{
		return $this->uuid()?->toPermalink();
	}

	/**
	 * Returns the permissions object for this file
	 */
	public function permissions(): FilePermissions
	{
		return new FilePermissions($this);
	}

	/**
	 * Clean file URL that uses the parent page URL
	 * and the filename as a more stable alternative
	 * for the media URLs if available. The `content.fileRedirects`
	 * option is used to disable this behavior or enable it
	 * on a per-file basis.
	 */
	#[BlockCollectionAccess]
	public function previewUrl(): string|null
	{
		// check if the clean file URL is accessible,
		// otherwise we need to fall back to the media URL
		if ($this->kirby()->resolveFile($this) === null) {
			return $this->url();
		}

		$parent = $this->parent();
		$url    = Url::to($this->id());

		switch ($parent::CLASS_ALIAS) {
			case 'page':
				$preview = $parent->blueprint()->preview();

				// the page has a custom preview setting,
				// thus the file is only accessible through
				// the direct media URL
				if ($preview !== true) {
					return $this->url();
				}

				// it's more stable to access files for drafts
				// through their direct URL to avoid conflicts
				// with draft token verification
				if ($parent->isDraft() === true) {
					return $this->url();
				}

				// checks `file::url` component is extended
				if ($this->kirby()->isNativeComponent('file::url') === false) {
					return $this->url();
				}

				return $url;
			case 'user':
				// there are no clean URL routes for user files
				return $this->url();
			default:
				return $url;
		}
	}

	/**
	 * Returns the ratio of the file or `null`
	 * if the file has no visual dimensions
	 */
	public function ratio(): float|null
	{
		return $this->asset()->ratio();
	}

	/**
	 * Reads the file content and returns it
	 */
	#[BlockCollectionAccess]
	public function read(): string|false
	{
		return $this->asset()->read();
	}

	/**
	 * Returns the absolute root to the file
	 */
	#[BlockCollectionAccess]
	public function root(): string|null
	{
		return $this->root ??= $this->parent()->root() . '/' . $this->filename();
	}

	/**
	 * Returns the FileRules class to
	 * validate any important action.
	 *
	 * @deprecated 6.0.0 Use `$file->guards()` instead
	 */
	protected function rules(): FileRules
	{
		return new FileRules();
	}

	/**
	 * Sets the Blueprint object
	 *
	 * @return $this
	 */
	protected function setBlueprint(array|null $blueprint = null): static
	{
		if ($blueprint !== null) {
			$blueprint['model'] = $this;
			$this->blueprint = new FileBlueprint($blueprint);
		}

		return $this;
	}

	/**
	 * Returns the sha1 hash of the file
	 */
	public function sha1(): string
	{
		return $this->asset()->sha1();
	}

	/**
	 * Returns the parent Files collection
	 */
	protected function siblingsCollection(): Files
	{
		return $this->parent()->files();
	}

	/**
	 * Returns the parent Site object
	 */
	public function site(): Site
	{
		$parent = $this->parent();

		if ($parent instanceof Site) {
			return $parent;
		}

		return $this->kirby()->site();
	}

	/**
	 * Returns the raw size of the file
	 */
	public function size(): int
	{
		return $this->asset()->size();
	}

	/**
	 * Returns the final template
	 */
	public function template(): string|null
	{
		return $this->template ??= $this->content('default')->get('template')->value();
	}

	/**
	 * Returns siblings with the same template
	 */
	public function templateSiblings(bool $self = true): Files
	{
		return $this->siblings($self)->filter('template', $this->template());
	}

	/**
	 * Extended info for the array export
	 * by injecting the information from
	 * the asset.
	 */
	#[BlockCollectionAccess]
	public function toArray(): array
	{
		return [
			...parent::toArray(),
			...$this->asset()->toArray(),
			'id'       => $this->id(),
			'template' => $this->template(),
		];
	}

	/**
	 * Returns the file type
	 */
	public function type(): string|null
	{
		return F::type($this->root() ?? $this->url());
	}

	/**
	 * Returns the Url
	 */
	public function url(): string
	{
		return $this->url ??= ($this->kirby()->component('file::url'))($this->kirby(), $this);
	}

	/**
	 * Returns the width of the file or `null`
	 * if the file has no visual dimensions
	 */
	public function width(): int|null
	{
		return $this->asset()->width();
	}
}
