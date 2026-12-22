<?php

declare(strict_types = 1);

namespace Darkroom\Formats\Heif;

use Darkroom\Containers\FullBox;

/**
 * The property indexes of each item in an `ipma` box
 *
 * @internal
 */
final readonly class Ipma
{
	/**
	 * @param array<int, list<int>> $items Indexes by item ID, each with its essential bit
	 */
	public function __construct(
		public int $version,
		public int $flags,
		public array $items
	) {
	}

	/**
	 * The box with its header
	 */
	public function box(): string
	{
		$id    = $this->version === 0 ? 'n' : 'N';
		$index = $this->wide() === true ? 'n*' : 'C*';
		$data  = pack('NN', $this->version << 24 | $this->flags, count($this->items));

		foreach ($this->items as $item => $indexes) {
			$data .= pack($id, $item) . chr(count($indexes)) . pack($index, ...$indexes);
		}

		return pack('N', strlen($data) + 8) . 'ipma' . $data;
	}

	/**
	 * From the box's data, `null` if it is cut off
	 */
	public static function from(string $data): self|null
	{
		// the version, flags and the number of items
		if (strlen($data) < 8) {
			return null;
		}

		$box   = new FullBox($data);
		$count = $box->int(4);
		$size  = ($box->flags() & 1) === 1 ? 2 : 1;
		$items = [];

		for ($step = 0; $step < $count; $step++) {
			if ($box->left() < $box->width() + 1) {
				return null;
			}

			$item    = $box->id();
			$length  = ord($box->bytes(1));
			$indexes = $box->bytes($length * $size);

			if (strlen($indexes) < $length * $size) {
				return null;
			}

			/** @var array<int, int> $values */
			$values       = unpack($size === 2 ? 'n*' : 'C*', $indexes);
			$items[$item] = array_values($values);
		}

		return new self($box->version, $box->flags(), $items);
	}

	/**
	 * The item's indexes without their essential bit
	 *
	 * @return list<int>
	 */
	public function indexes(int $item): array
	{
		$mask = $this->most();

		return array_map(
			fn (int $index): int => $index & $mask,
			$this->items[$item] ?? []
		);
	}

	/**
	 * The highest index that fits
	 */
	public function most(): int
	{
		return $this->wide() === true ? 0x7FFF : 0x7F;
	}

	/**
	 * Whether the indexes take 16 bits, else 8
	 */
	public function wide(): bool
	{
		return ($this->flags & 1) === 1;
	}

	/**
	 * With the index added to the item's, as not essential,
	 * at `$position` in its list or else at the end
	 */
	public function with(
		int $item,
		int $index,
		int|null $position = null
	): self {
		$items = $this->items;
		$list  = $items[$item] ?? [];

		array_splice($list, $position ?? count($list), 0, [$index]);

		$items[$item] = $list;

		return new self($this->version, $this->flags, $items);
	}
}
