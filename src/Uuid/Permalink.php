<?php

namespace Kirby\Uuid;

use Kirby\Cms\App;
use Kirby\Cms\File;
use Kirby\Cms\Page;
use Kirby\Toolkit\Str;

/**
 * Permalink for \Kirby\Cms\Page or \Kirby\Cms\File
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     6.0.0
 */
class Permalink
{
	public function __construct(
		public FileUuid|PageUuid $uuid
	) {
	}

	public function __toString(): string
	{
		return $this->url();
	}

	/**
	 * Creates a permalink for a page or file UUID string,
	 * e.g. `page://my-page-uuid`
	 */
	public static function for(string $uuid): static|null
	{
		if ($object = Uuid::from($uuid, ['page', 'file'])) {
			return new static($object);
		}

		return null;
	}

	/**
	 * Creates a permalink from its URL,
	 * e.g. `https://example.com/@/page/my-page-uuid`
	 */
	public static function from(string $url): static|null
	{
		if ($path = Str::after($url, '/@/')) {
			$path = explode('/', $path);

			return static::for($path[0] . '://' . ($path[1] ?? ''));
		}

		return null;
	}

	public function model(bool $lazy = false): Page|File|null
	{
		return $this->uuid->model($lazy);
	}

	/**
	 * Converts the permalink path of a page or file to its UUID string,
	 * e.g. `/@/file/my-file-uuid` to `file://my-file-uuid`;
	 * any other ID is returned unchanged
	 * @since 6.0.3
	 */
	public static function toUuid(string $id): string
	{
		return preg_replace('!^/@/(file|page)/!', '$1://', $id) ?? $id;
	}

	public function url(): string
	{
		// make sure UUID is cached because the permalink
		// route only looks up UUIDs from cache
		$this->uuid->populate();

		$kirby = App::instance();
		$url   = $kirby->url();

		if ($language = $kirby->language('current')) {
			$url = $language->url();
		}

		return $url . '/@/' . $this->uuid->type() . '/' . $this->uuid->id();
	}

	public function uuid(): FileUuid|PageUuid
	{
		return $this->uuid;
	}
}
