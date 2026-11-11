<?php

namespace Kirby\Api;

use Closure;
use Exception;
use Kirby\Cms\App;
use Kirby\Cms\File;
use Kirby\Cms\Page;
use Kirby\Data\Json;
use Kirby\Exception\DuplicateException;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Exception\NotFoundException;
use Kirby\Filesystem\Dir;
use Kirby\Filesystem\F;
use Kirby\Toolkit\I18n;
use Kirby\Toolkit\Str;

/**
 * The Upload class handles file uploads in the
 * context of the API. It adds support for chunked
 * uploads.
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     5.0.0
 *
 * @unstable
 */
readonly class Upload
{
	public function __construct(
		protected Api $api,
		protected bool $single = true,
		protected bool $debug = false,
		protected string|null $template = null,
		protected Closure|null $preflight = null
	) {
	}

	/**
	 * Ensures a clean chunk ID by stripping forbidden characters
	 *
	 * @throws InvalidArgumentException Too short ID string
	 */
	public static function chunkId(string $id): string
	{
		$id = Str::slug($id, '', 'a-z0-9');

		if (strlen($id) < 3) {
			throw new InvalidArgumentException(
				message: 'Chunk ID must at least be 3 characters long'
			);
		}

		return $id;
	}

	/**
	 * Returns the ideal size for a file chunk
	 */
	public static function chunkSize(): int
	{
		$max = [
			Str::toBytes(ini_get('upload_max_filesize'))
		];

		$post = Str::toBytes(ini_get('post_max_size'));

		// in PHP, post_max_size=0 means "no limit", so it must not be treated
		if ($post > 0) {
			$max[] = $post;
		}

		// consider cloudflare proxy limit, if detected
		if (isset($_SERVER['HTTP_CF_CONNECTING_IP']) === true) {
			$max[] = Str::toBytes('100M');
		}

		// to be sure, only use 95% of the max possible upload size
		return (int)floor(min($max) * 0.95);
	}

	/**
	 * Clean up tmp directory of stale files
	 */
	public static function cleanTmpDir(): void
	{
		$dir = static::tmpDir();

		foreach (Dir::files($dir, [], true) as $file) {
			// remove any file that hasn't been altered
			// in the last 24 hours
			if (F::modified($file) < time() - 86400) {
				F::unlink($file);
			}
		}

		// remove tmp directory if completely empty
		if (Dir::isEmpty($dir) === true) {
			Dir::remove($dir);
		}
	}

	/**
	 * Throws an exception with the appropriate translated error message
	 *
	 * @param $error One of the `UPLOAD_ERR_*` constants
	 * @throws Exception Any upload error
	 */
	public static function error(int $error): never
	{
		$message = match ($error) {
			UPLOAD_ERR_INI_SIZE   => I18n::translate('upload.error.iniSize'),
			UPLOAD_ERR_FORM_SIZE  => I18n::translate('upload.error.formSize'),
			UPLOAD_ERR_PARTIAL    => I18n::translate('upload.error.partial'),
			UPLOAD_ERR_NO_FILE    => I18n::translate('upload.error.noFile'),
			UPLOAD_ERR_NO_TMP_DIR => I18n::translate('upload.error.tmpDir'),
			UPLOAD_ERR_CANT_WRITE => I18n::translate('upload.error.cantWrite'),
			UPLOAD_ERR_EXTENSION  => I18n::translate('upload.error.extension'),
			default               => null
		};

		throw new Exception(
			message: $message ?? I18n::translate('upload.error.default', 'The file could not be uploaded')
		);
	}

	/**
	 * Sanitize the filename and extension
	 * based on the detected mime type
	 *
	 * @param array{name: string, tmp_name: string} $upload Entry of the `$_FILES` array
	 */
	public static function filename(array $upload): string
	{
		$extension = F::extension($upload['name']);

		// try to detect the correct mime and add the extension
		// accordingly. This will avoid .tmp filenames
		if (
			$extension === '' ||
			in_array($extension, ['tmp', 'temp'], true) === true
		) {
			$mime      = F::mime($upload['tmp_name']);
			$extension = F::mimeToExtension($mime);
			return F::name($upload['name']) . '.' . $extension;
		}

		return basename($upload['name']);
	}

	/**
	 * Upload the files and call closure for each file;
	 * errors of the individual files are part of the response
	 *
	 * @throws Exception If the request has no files
	 */
	public function process(Closure $callback): array
	{
		$files   = $this->api->request()->files()->toArray();
		$uploads = [];
		$errors  = [];

		static::validateFiles($files);

		foreach ($files as $upload) {
			if (
				isset($upload['tmp_name']) === false &&
				is_array($upload) === true
			) {
				continue;
			}

			$source = null;

			try {
				if ($upload['error'] !== 0) {
					static::error($upload['error']);
				}

				$filename = static::filename($upload);

				// authorize the upload before any (chunk) data is
				// persisted to the cache dir; for chunked uploads this
				// runs on every request (not just the first chunk), so
				// the request that ultimately completes the file is
				// always authorized for its own declared template
				if ($this->preflight !== null) {
					($this->preflight)(
						$filename,
						$this->template ?? $this->api->request()->body()->string('template')
					);
				}

				$source = $this->source($upload['tmp_name'], $filename);

				// if the file is uploaded in chunks…
				if ((int)$this->api->request()->header('Upload-Length') > 0) {
					$source = $this->processChunk($source, $filename);
				}

				// apply callback only to complete uploads
				// (incomplete chunk request will return empty $source)
				$data = match ($source) {
					null    => null,
					default => $callback($source, $filename, $this->template)
				};

				$uploads[$upload['name']] = match (true) {
					is_object($data) => $this->api->resolve($data)->toArray(),
					default          => $data
				};
			} catch (Exception $e) {
				$errors[$upload['name']] = $e->getMessage();
			} finally {
				// PHP doesn't clean up moved uploads: remove
				// the file unless the callback moved it away
				F::unlink($source ?? $upload['tmp_name']);
			}

			if ($this->single === true) {
				break;
			}
		}

		return static::response($uploads, $errors);
	}

	/**
	 * Handle chunked uploads by merging all chunks
	 * in the tmp directory and only returning the new
	 * $source path to the tmp file once complete
	 *
	 * @throws DuplicateException Duplicate first chunk (same filename and id)
	 * @throws InvalidArgumentException Too short ID string
	 * @throws InvalidArgumentException Chunk offset does not match existing tmp file
	 * @throws InvalidArgumentException The maximum file size for this blueprint was exceeded
	 * @throws InvalidArgumentException Template or total length changed between chunks
	 * @throws NotFoundException Subsequent chunk has no existing tmp file
	 */
	public function processChunk(
		string $source,
		string $filename
	): string|null {
		// ensure the tmp upload directory exists
		$dir = static::tmpDir();
		Dir::make($dir);

		// create path for file in tmp upload directory;
		// prefix with id while file isn't completely uploaded yet
		$id       = $this->api->request()->header('Upload-Id', '');
		$id       = static::chunkId($id);
		$total    = (int)$this->api->request()->header('Upload-Length');
		$offset   = (int)$this->api->request()->header('Upload-Offset');
		$filename = basename($filename);
		$template = $this->template ?? $this->api->request()->body()->string('template');
		$tmpRoot  = $dir . '/' . $id . '-' . $filename;

		// meta sidecar file storing the template and total length
		// for the first chunk, so that all following chunks
		// can be validated against it
		$metaRoot = $tmpRoot . '.json';

		// validate various aspects of the request
		// to ensure the chunk isn't trying to do malicious actions
		static::validateChunk(
			source:   $source,
			tmp:      $tmpRoot,
			meta:     $metaRoot,
			total:    $total,
			offset:   $offset,
			template: $template,
		);

		if ($offset === 0) {
			// If the very first chunk already contains the whole file,
			// there is no need to buffer it in the tmp upload directory.
			// It can be used directly like a regular, non-chunked upload.
			if (F::size($source) >= $total) {
				return $source;
			}

			// Write the meta file for the first chunk;
			// the template and total length must not change for any of
			// the following chunks (enforced by `::validateChunk()`)
			Json::write($metaRoot, [
				'template' => $template,
				'total'    => $total
			]);
		}

		// stream chunk content and append it to partial file
		stream_copy_to_stream(
			fopen($source, 'r'),
			fopen($tmpRoot, 'a')
		);

		// PHP doesn't clean up moved uploads
		F::unlink($source);

		// clear file stat cache so the following call to `F::size`
		// really returns the updated file size
		clearstatcache();

		// if file isn't complete yet, return early
		if (F::size($tmpRoot) < $total) {
			return null;
		}

		// the upload is complete: the meta sidecar is no longer needed;
		// we can pass the path from the tmp upload directory as new
		// source path for the file back to the API upload method;
		// a unique component keeps two uploads that share a filename
		// under different ids from converging on one path
		F::unlink($metaRoot);

		$source = $dir . '/' . uniqid('', true) . '-' . $filename;
		rename($tmpRoot, $source);

		return $source;
	}

	/**
	 * Convert uploads and errors in response array for API response
	 *
	 * @param array<array-key, mixed> $uploads Callback results by filename
	 * @param array<array-key, string> $errors Error messages by filename
	 * @return array<string, mixed>
	 */
	public static function response(
		array $uploads,
		array $errors
	): array {
		if (count($uploads) + count($errors) <= 1) {
			if (count($errors) > 0) {
				return [
					'status'  => 'error',
					'message' => current($errors)
				];
			}

			return [
				'status' => 'ok',
				'data'   => $uploads !== [] ? current($uploads) : null
			];
		}

		if (count($errors) > 0) {
			return [
				'status' => 'error',
				'errors' => $errors
			];
		}

		return [
			'status' => 'ok',
			'data'   => $uploads
		];
	}

	/**
	 * Move the tmp file to a location including the extension,
	 * for better mime detection and return updated source path
	 *
	 * @codeCoverageIgnore
	 */
	public function source(string $source, string $filename): string
	{
		if ($this->debug === true) {
			return $source;
		}

		$target = dirname($source) . '/' . uniqid() . '.' . $filename;

		if (move_uploaded_file($source, $target) === true) {
			return $target;
		}

		throw new Exception(
			message: I18n::translate('upload.error.cantMove')
		);
	}

	/**
	 * Returns root of directory used for
	 * temporarily storing (incomplete) uploads
	 * @codeCoverageIgnore
	 */
	protected static function tmpDir(): string
	{
		return App::instance()->root('cache') . '/.uploads';
	}

	/**
	 * Ensures the sent chunk is valid
	 *
	 * @throws DuplicateException Duplicate first chunk (same filename and id)
	 * @throws InvalidArgumentException Chunk offset does not match existing tmp file
	 * @throws InvalidArgumentException The maximum file size for this blueprint was exceeded
	 * @throws InvalidArgumentException Template or total length changed between chunks
	 * @throws NotFoundException Subsequent chunk has no existing tmp file
	 */
	protected static function validateChunk(
		string $source,
		string $tmp,
		string $meta,
		int $total,
		int $offset,
		string|null $template = null
	): void {
		$filename = basename($tmp);
		$file     = new File([
			'parent'   => new Page(['slug' => 'tmp']),
			'filename' => $filename,
			'template' => $template
		]);

		// if the blueprint `maxsize` option is set,
		// ensure that the total size communicated in the header
		// as well as the current tmp size after adding this chunk
		// do not exceed the max limit
		$max = $file->blueprint()->accept()['maxsize'] ?? null;

		if (
			$max &&
			(
				$total > $max ||
				(F::size($source) + F::size($tmp)) > $max
			)
		) {
			throw new InvalidArgumentException(
				key: 'file.maxsize'
			);
		}

		// validate the first chunk
		if ($offset === 0) {
			// sent chunk is expected to be the first part,
			// but tmp file already exists
			if (F::exists($tmp) === true) {
				throw new DuplicateException(
					message: 'A tmp file upload with the same filename and upload id already exists: ' . $filename
				);
			}

			// validate file (extension, name) for first chunk;
			// will also be validated again by `$model->createFile()`
			// when completely uploaded
			$file->guards()->validators()->validateFile(false);

			// first chunk is valid
			return;
		}

		// validate subsequent chunks:
		// no tmp in place
		if (F::exists($tmp) === false) {
			throw new NotFoundException(
				message: 'Chunk offset ' . $offset . ' for non-existing tmp file: ' . $filename
			);
		}

		// the upload meta (file template and total length) must
		// be identical to the one stored for the first chunk; this
		// prevents a later chunk from smuggling in a different template
		// than the initial one
		$descriptor = F::exists($meta) === true
			? json_decode(F::read($meta), true)
			: null;

		if (
			is_array($descriptor) === false ||
			($descriptor['template'] ?? null) !== $template ||
			($descriptor['total'] ?? null) !== $total
		) {
			throw new InvalidArgumentException(
				message: 'The file template and upload length must not change between chunks'
			);
		}

		// sent chunk's offset is not the continuation of the tmp file
		if ($offset !== F::size($tmp)) {
			throw new InvalidArgumentException(
				message: 'Chunk offset ' . $offset . ' does not match the existing tmp upload file size of ' . F::size($tmp)
			);
		}
	}

	/**
	 * Validate the files array for upload
	 *
	 * @throws Exception No files were uploaded
	 */
	protected static function validateFiles(array $files): void
	{
		if ($files === []) {
			$post   = Str::toBytes(ini_get('post_max_size'));
			$upload = Str::toBytes(ini_get('upload_max_filesize'));

			// in PHP, post_max_size=0 means "no limit", so it must not be treated
			// as smaller than upload_max_filesize.
			// @codeCoverageIgnoreStart
			if ($post > 0 && $post < $upload) {
				throw new Exception(
					message: I18n::translate(
						'upload.error.iniPostSize',
						'The uploaded file exceeds the post_max_size directive in php.ini'
					)
				);
			}
			// @codeCoverageIgnoreEnd

			throw new Exception(
				message: I18n::translate(
					'upload.error.noFiles',
					'No files were uploaded'
				)
			);
		}
	}
}
