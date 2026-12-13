<?php

declare(strict_types = 1);

namespace Darkroom;

use Darkroom\Exception\UnsupportedException;
use Darkroom\Formats\Header;
use Darkroom\Formats\Reader;
use Darkroom\Meta\Exif;

/**
 * An image's facts, read lazily from its header
 */
final class Source
{
	protected Rect|false|null $canvas = null;

	/**
	 * @var array{int, int, int, int}|null
	 */
	protected array|null $cicp = null;
	protected array|null $exif = null;
	protected Header|null $header = null;
	protected string|null $icc = null;
	protected bool|null $isAnimated = null;
	protected float|false|null $peak = null;
	protected Size|null $size = null;
	protected string|null $tiff = null;

	public function __construct(
		public readonly string $file
	) {
	}

	public function canvas(): Rect|null
	{
		$this->canvas ??= Reader::open($this->file)?->canvas() ?? false;

		return $this->canvas === false ? null : $this->canvas;
	}

	/**
	 * The CICP code points (H.273): primaries,
	 * transfer, matrix and full range flag
	 *
	 * @internal
	 * @return array{int, int, int, int}
	 */
	public function cicp(): array
	{
		$this->header();

		return $this->cicp ??= Reader::UNSPECIFIED;
	}

	/**
	 * The raw tags by section (`IFD0`, `EXIF`, `GPS`, …)
	 */
	public function exif(): array
	{
		if ($this->exif !== null) {
			return $this->exif;
		}

		$tiff = $this->tiff();

		return $this->exif = Exif::tags($tiff);
	}

	/**
	 * @throws UnsupportedException If the file is no image or can't be read
	 */
	public function format(): Format
	{
		return $this->tryFormat() ?? throw new UnsupportedException(
			message: 'Unsupported or unreadable image: ' . $this->file
		);
	}

	/**
	 * The gain map image of a JPEG file, which JPEG thumbs scale along
	 *
	 * @internal
	 */
	public function gainmap(): string
	{
		return Reader::open($this->file)?->gainmap() ?? '';
	}

	protected function header(): Header
	{
		if ($this->header !== null) {
			return $this->header;
		}

		$reader = Reader::open($this->file);

		if ($reader !== null) {
			$header = $reader->header();

			// read through the same open file, as every plan needs both
			$this->cicp ??= $reader->cicp();

			return $this->header = new Header(
				$header->size,
				$header->orientation,
				$reader->format
			);
		}

		// PHP reads the size of more formats, such as BMP or TIFF; a format
		// with a reader only gets here by failing the reader's stricter check
		$size = $this->file === '' ? false : @getimagesize($this->file);

		if (
			$size === false ||
			Format::tryFrom($size['mime']) !== null
		) {
			return $this->header = new Header();
		}

		return $this->header = new Header(
			size: new Size($size[0], $size[1])
		);
	}

	public function icc(): string
	{
		return $this->icc ??= Reader::open($this->file)?->icc() ?? '';
	}

	public function isAnimated(): bool
	{
		return $this->isAnimated ??= Reader::open($this->file)?->isAnimated() === true;
	}

	public function isHdr(): bool
	{
		$transfer = $this->cicp()[1];

		// the PQ or HLG transfer (H.273)
		return $transfer === 16 || $transfer === 18;
	}

	/**
	 * The EXIF data the categories keep,
	 * with the orientation unless `None`
	 *
	 * @internal
	 * @param list<Meta> $meta
	 */
	public function keep(
		array $meta,
		Orientation $orientation = Orientation::None
	): string {
		$tags = Meta::exif($meta);
		$tiff = $tags === [] ? '' : $this->tiff();

		return Exif::filter($tiff, $tags, $orientation);
	}

	public function orientation(): Orientation
	{
		return $this->header()->orientation;
	}

	/**
	 * The brightest light in cd/m²: the content's most,
	 * else the mastering display's; `null` without either
	 *
	 * @internal
	 */
	public function peak(): float|null
	{
		$this->peak ??= Reader::open($this->file)?->peak() ?? false;

		return $this->peak === false ? null : $this->peak;
	}

	public function size(): Size
	{
		if ($this->size !== null) {
			return $this->size;
		}

		$header = $this->header();

		if (
			$header->size->width === 0 ||
			$header->size->height === 0
		) {
			return $this->size = new Size(0, 0);
		}

		return $this->size = $header->orientation->apply($header->size);
	}

	/**
	 * The EXIF data as stored, in TIFF's layout
	 *
	 * @internal
	 */
	public function tiff(): string
	{
		return $this->tiff ??= Reader::open($this->file)?->exif() ?? '';
	}

	/**
	 * Like `::format()`, but `null` if the file is no image or can't be read
	 */
	public function tryFormat(): Format|null
	{
		return $this->header()->format;
	}
}
