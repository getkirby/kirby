<?php

declare(strict_types = 1);

namespace Darkroom;

use Closure;

/**
 * @psalm-consistent-constructor
 */
abstract class Driver
{
	/**
	 * Rec. 601 luma weights, which GD's grayscale filter uses
	 */
	protected const array LUMA = [0.299, 0.587, 0.114];

	/**
	 * White images to probe the formats whose decoders libheif loads as plugins
	 */
	protected const array SAMPLES = [
		'Avif' => <<<'BASE64'
			AAAAHGZ0eXBhdmlmAAAAAG1pZjFhdmlmbWlhZgAAANZtZXRhAAAAAAAAACFoZGxyAAAAAAAAAABw
			aWN0AAAAAAAAAAAAAAAAAAAAACJpbG9jAAAAAERAAAEAAQAAAAAA+gABAAAAAAAAAB8AAAAjaWlu
			ZgAAAAAAAQAAABVpbmZlAgAAAAABAABhdjAxAAAAAA5waXRtAAAAAAABAAAAVmlwcnAAAAA4aXBj
			bwAAAAxhdjFDgQAMAAAAABRpc3BlAAAAAAAAAAEAAAABAAAAEHBpeGkAAAAAAwgICAAAABZpcG1h
			AAAAAAAAAAEAAQOBAgMAAAAnbWRhdBIACggYAAaICGg0IDIRGUeHhiGAAGgAAJBAyRxgimo=
			BASE64,
		'Heic' => <<<'BASE64'
			AAAAHGZ0eXBoZWljAAAAAG1pZjFoZWljbWlhZgAAAUJtZXRhAAAAAAAAACFoZGxyAAAAAAAAAABw
			aWN0AAAAAAAAAAAAAAAAAAAAACJpbG9jAAAAAERAAAEAAQAAAAABZgABAAAAAAAAABYAAAAjaWlu
			ZgAAAAAAAQAAABVpbmZlAgAAAAABAABodmMxAAAAAA5waXRtAAAAAAABAAAAwmlwcnAAAACkaXBj
			bwAAAHhodmNDAQNwAAAAkAAAAAAAHvAA/P34+AAADwNgAAEAGEABDAH//wNwAAADAJAAAAMAAAMA
			HroCQGEAAQArQgEBA3AAAAMAkAAAAwAAAwAeoCCBBZbqSSmubgIaDAgAAAMAyAAAAwAIQGIAAQAH
			RAHBcrAiQAAAABRpc3BlAAAAAAAAAEAAAABAAAAAEHBpeGkAAAAAAwgICAAAABZpcG1hAAAAAAAA
			AAEAAQOBAgMAAAAebWRhdAAAABIoAa8TgObIaFPqH7pl35Rho5g=
			BASE64,
	];

	protected array $cache = [];
	protected readonly array $settings;

	public function __construct(array $settings = [])
	{
		$defaults       = $this->defaults();
		$this->settings = [
			...$defaults,
			...array_intersect_key($settings, $defaults)
		];
	}

	/**
	 * Whether the thumb keeps the source's frames
	 */
	protected function animated(Plan $plan): bool
	{
		// checks the source first, as probing the library costs more
		return
			$plan->source->isAnimated() === true &&
			$this->canAnimate($plan->format) === true;
	}

	/**
	 * Whether the library writes frames of the format and reads them back with their delays
	 */
	protected function animates(Format $format): bool
	{
		return false;
	}

	/**
	 * @template T
	 * @param Closure(): T $compute
	 * @return T
	 */
	protected function cache(string $key, Closure $compute): mixed
	{
		if (array_key_exists($key, $this->cache) === false) {
			$this->cache[$key] = $compute();
		}

		/** @var T */
		return $this->cache[$key];
	}

	final public function canAnimate(Format $format): bool
	{
		return $this->cache(
			'animate ' . $format->name,
			fn (): bool => $this->animates($format)
		);
	}

	final public function canRead(Format|Source $input): bool
	{
		$format  = $input instanceof Source ? $input->format() : $input;
		$decodes = $this->cache(
			'read ' . $format->name,
			fn (): bool => $this->decodes($format)
		);

		if ($decodes === false || $input instanceof Format) {
			return $decodes;
		}

		if (
			$input->isHdr() === true &&
			$this->cache('tone', $this->tones(...)) === false
		) {
			return false;
		}

		return $this->reads($input);
	}

	final public function canWrite(Format $format): bool
	{
		return $this->cache(
			'write ' . $format->name,
			fn (): bool => $this->encodes($format)
		);
	}

	abstract protected function decodes(Format $format): bool;

	protected function defaults(): array
	{
		return [];
	}

	abstract protected function encodes(Format $format): bool;

	/**
	 * A color profile to embed where the library
	 * wrote none; `null` leaves the thumb as it is
	 */
	public function icc(Plan $plan): string|null
	{
		return null;
	}

	/**
	 * @return array{library: string|null, version: string|null}
	 */
	public function info(): array
	{
		return [
			'library' => null,
			'version' => null,
		];
	}

	abstract public function isAvailable(): bool;

	/**
	 * The orientation still to apply after decoding
	 */
	protected function orientation(Plan $plan): Orientation
	{
		if ($this->orients($plan->source) === true) {
			return Orientation::None;
		}

		return $plan->source->orientation();
	}

	/**
	 * Whether the library applies the source's orientation while loading
	 */
	public function orients(Source $source): bool
	{
		return false;
	}

	abstract public function process(Plan $plan, string $file): void;

	/**
	 * Whether the driver reads this source of a format it decodes
	 */
	protected function reads(Source $source): bool
	{
		return true;
	}

	/**
	 * sRGB-v2-micro of the Compact ICC Profiles (CC0)
	 */
	protected static function srgb(): string
	{
		return (string)file_get_contents(dirname(__DIR__) . '/assets/srgb.icc');
	}

	/**
	 * Whether the driver tone-maps HDR (PQ or HLG) to sRGB
	 */
	protected function tones(): bool
	{
		return false;
	}
}
