<?php

namespace Kirby\Cms;

use Kirby\Content\Content;
use Kirby\Content\Field;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Toolkit\BlockCollectionAccess;
use Kirby\Toolkit\Str;
use Stringable;
use Throwable;

/**
 * Represents a single block
 * which can be inspected further or
 * converted to HTML
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     3.5.0
 *
 * @extends Item<Blocks>
 */
class Block extends Item implements Stringable
{
	use HasMethods;
	use HasModels;

	public const string ITEMS_CLASS = Blocks::class;

	protected Content $content;
	protected bool $isHidden;
	protected string $type;

	/**
	 * Creates a new block object
	 *
	 * @param array<string, mixed> $params
	 * @throws InvalidArgumentException If the block type is missing
	 */
	public function __construct(array $params)
	{
		parent::__construct($params);

		// @deprecated import old builder format
		// @todo block.converter remove eventually
		// @codeCoverageIgnoreStart
		$params = BlockConverter::builderBlock($params);
		$params = BlockConverter::editorBlock($params);
		// @codeCoverageIgnoreEnd

		if (isset($params['type']) === false) {
			throw new InvalidArgumentException(
				message: 'The block type is missing'
			);
		}

		// make sure the content is always defined as array to keep
		// at least a bit of backward compatibility with older fields
		if (is_array($params['content'] ?? null) === false) {
			$params['content'] = [];
		}

		$this->isHidden = $params['isHidden'] ?? false;
		$this->type     = $params['type'];

		// create the content object
		$this->content = new Content($params['content'], $this->parent);
	}

	/**
	 * Proxy for content fields
	 */
	public function __call(string $method, array $args = []): mixed
	{
		// block methods
		if ($this->hasMethod($method) === true) {
			return $this->callMethod($method, $args);
		}

		return $this->content()->get($method);
	}

	/**
	 * Converts the object to a string
	 */
	public function __toString(): string
	{
		return $this->toHtml();
	}

	/**
	 * Returns the content object
	 */
	public function content(): Content
	{
		return $this->content;
	}

	/**
	 * Controller for the block snippet
	 *
	 * @return array{block: static, content: Content, data: static, id: string, prev: Block|null, next: Block|null}
	 */
	#[BlockCollectionAccess]
	public function controller(): array
	{
		return [
			'block'   => $this,
			'content' => $this->content(),
			// deprecated block data
			'data'    => $this,
			'id'      => $this->id(),
			'prev'    => $this->prev(),
			'next'    => $this->next()
		];
	}

	/**
	 * Converts the block to HTML and then
	 * uses the Str::excerpt method to create
	 * a non-formatted, shortened excerpt from it
	 */
	public function excerpt(mixed ...$args): string
	{
		return Str::excerpt($this->toHtml(), ...$args);
	}

	/**
	 * Constructs a block object with registering blocks models
	 *
	 * @param array<string, mixed> $params
	 * @throws InvalidArgumentException If the block type is missing
	 */
	public static function factory(array $params): static
	{
		return static::model($params['type'] ?? 'default', $params);
	}

	/**
	 * Checks if the block is empty
	 */
	public function isEmpty(): bool
	{
		return $this->content()->toArray() === [];
	}

	/**
	 * Checks if the block is hidden
	 * from being rendered in the frontend
	 */
	public function isHidden(): bool
	{
		return $this->isHidden;
	}

	/**
	 * Checks if the block is not empty
	 */
	public function isNotEmpty(): bool
	{
		return $this->isEmpty() === false;
	}

	/**
	 * Returns the sibling collection filtered by block status
	 */
	protected function siblingsCollection(): Blocks
	{
		$isHidden = $this->isHidden();

		return $this->siblings->filter(
			fn ($block): bool => $block->isHidden() === $isHidden
		);
	}

	/**
	 * The result is being sent to the editor
	 * via the API in the panel
	 *
	 * @return array{content: array<string, mixed>, id: string, isHidden: bool, type: string}
	 */
	public function toArray(): array
	{
		return [
			'content'  => $this->content()->toArray(),
			'id'       => $this->id(),
			'isHidden' => $this->isHidden(),
			'type'     => $this->type(),
		];
	}

	/**
	 * Converts the block to html first
	 * and then places that inside a field
	 * object. This can be used further
	 * with all available field methods
	 */
	#[BlockCollectionAccess]
	public function toField(): Field
	{
		return new Field($this->parent(), $this->id(), $this->toHtml());
	}

	/**
	 * Converts the block to HTML
	 */
	#[BlockCollectionAccess]
	public function toHtml(): string
	{
		$kirby = $this->parent()->kirby();

		try {
			return (string)$kirby->snippet(
				'blocks/' . $this->type(),
				$this->controller(),
				true
			);
		} catch (Throwable $e) {
			if ($kirby->option('debug') === true) {
				throw $e;
			}

			error_log($e);

			return '';
		}
	}

	/**
	 * Returns the block type
	 */
	public function type(): string
	{
		return $this->type;
	}
}
