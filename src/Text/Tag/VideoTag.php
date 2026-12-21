<?php

namespace Kirby\Text\Tag;

use Kirby\Cms\Html;
use Kirby\Filesystem\Mime;
use Kirby\Reflection\Attributes\Prop;
use Kirby\Text\KirbyTag;
use Kirby\Toolkit\Str;

/**
 * Renders the `(video: …)` tag.
 *
 * @copyright Bastian Allgeier
 * @license   https://opensource.org/licenses/MIT
 * @since     7.0.0
 */
class VideoTag extends KirbyTag
{
	/**
	 * Starts the video automatically, muted and inline by default (not for YouTube and Vimeo)
	 */
	#[Prop]
	public string|bool|null $autoplay = null;

	/**
	 * Caption below the video
	 */
	#[Prop]
	public string|array|null $caption = null;

	/**
	 * Class name(s) for the `<figure>` element
	 */
	#[Prop]
	public string|array|null $class = 'video';

	/**
	 * Shows the playback controls, defaults to `true`
	 */
	#[Prop]
	public string|bool|null $controls = null;

	/**
	 * Prevents the picture-in-picture mode
	 */
	#[Prop]
	public string|bool|null $disablepictureinpicture = null;

	/**
	 * Height in pixels
	 */
	#[Prop]
	public string|int|null $height = null;

	/**
	 * Restarts the video when it ends
	 */
	#[Prop]
	public string|bool|null $loop = null;

	/**
	 * Mutes the video, defaults to the `autoplay` value
	 */
	#[Prop]
	public string|bool|null $muted = null;

	/**
	 * Plays the video inline on mobile, defaults to the `autoplay` value
	 */
	#[Prop]
	public string|bool|null $playsinline = null;

	/**
	 * URL or file of an image to show before the video plays
	 */
	#[Prop]
	public string|null $poster = null;

	/**
	 * How much to load in advance: `auto`, `metadata` or `none`
	 */
	#[Prop]
	public string|null $preload = null;

	/**
	 * Width in pixels
	 */
	#[Prop]
	public string|int|null $width = null;

	protected function attributes(): array
	{
		$attrs = [
			'height' => $this->height,
			'width'  => $this->width
		];

		// iframe (provider) videos only support these attributes
		if ($this->isProviderVideo() === true) {
			return $attrs;
		}

		// convert tag attributes to supported formats (bool, string)
		// to output correct html attributes
		//
		// for ex: `autoplay` will not work if `false` is a string
		// instead of a boolean
		return [
			...$attrs,
			'autoplay'                => $autoplay = Str::toType($this->autoplay, 'bool'),
			'controls'                => Str::toType($this->controls ?? true, 'bool'),
			'disablepictureinpicture' => Str::toType($this->disablepictureinpicture ?? false, 'bool'),
			'loop'                    => Str::toType($this->loop, 'bool'),
			'muted'                   => Str::toType($this->muted ?? $autoplay, 'bool'),
			'playsinline'             => Str::toType($this->playsinline ?? $autoplay, 'bool'),
			'poster'                  => $this->poster(),
			'preload'                 => $this->preload
		];
	}

	protected function isLocalVideo(): bool
	{
		return
			Str::startsWith($this->value, 'http://') !== true &&
			Str::startsWith($this->value, 'https://') !== true;
	}

	protected function isProviderVideo(): bool
	{
		return
			$this->isLocalVideo() === false &&
			(
				Str::contains($this->value, 'youtu', true) === true ||
				Str::contains($this->value, 'vimeo', true) === true
			);
	}

	protected function poster(): string|null
	{
		// resolve a local file poster to its URL
		if (
			$this->poster !== null &&
			$this->poster !== '' &&
			Str::startsWith($this->poster, 'http://') !== true &&
			Str::startsWith($this->poster, 'https://') !== true
		) {
			return $this->file($this->poster)?->url() ?? $this->poster;
		}

		return $this->poster;
	}

	public function render(): string
	{
		return Html::figure([$this->video() ?? ''], $this->caption, [
			'class' => $this->class
		]);
	}

	protected function video(): string|null
	{
		// remote / provider video (e.g. YouTube, Vimeo)
		if ($this->isLocalVideo() === false) {
			return Html::video(
				$this->value,
				$this->kirby()->option('kirbytext.video.options', []),
				$this->attributes()
			);
		}

		// local video file
		if ($file = $this->file($this->value)) {
			$source = Html::tag('source', '', [
				'src'  => $file->url(),
				'type' => Mime::fromExtension($file->extension())
			]);

			return Html::tag('video', [$source], $this->attributes());
		}

		return null;
	}
}
