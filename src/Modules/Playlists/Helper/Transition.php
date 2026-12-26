<?php
/*
 garlic-hub: Digital Signage Management Platform

 Copyright (C) 2025 Nikolaos Sagiadinos <garlic@saghiadinos.de>
 This file is part of the garlic-hub source code

 This program is free software: you can redistribute it and/or modify
 it under the terms of the GNU Affero General Public License, version 3,
 as published by the Free Software Foundation.

 This program is distributed in the hope that it will be useful,
 but WITHOUT ANY WARRANTY; without even the implied warranty of
 MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 GNU Affero General Public License for more details.

 You should have received a copy of the GNU Affero General Public License
 along with this program.  If not, see <http://www.gnu.org/licenses/>.
*/
declare(strict_types=1);

namespace App\Modules\Playlists\Helper;

/**
 * The transition to a medium, set in the settings for all, for a playlist and for a medium: the innermost counts.
 * The media only name it (transIn), the index has the definitions. A medium without an own one, also of its playlist,
 * names the default: so a change in the settings needs no export of the playlists.
 */
final readonly class Transition
{
	public const string DEFAULT_ID  = 'default';
	public const float MIN_DURATION = 0.1;
	public const float MAX_DURATION = 10.0;
	private const float DURATION    = 1.0;

	/**
	 * @param float $duration in seconds
	 */
	private function __construct(public TransitionType $type, public float $duration = self::DURATION) {}

	/**
	 * @return self|null null when a value is invalid; without an effect the duration does not matter
	 */
	public static function create(mixed $type, mixed $duration): ?self
	{
		$transitionType = is_string($type) ? TransitionType::tryFrom($type) : null;
		if ($transitionType === null)
			return null;

		if (!self::isEffect($transitionType))
			return new self($transitionType);

		if (!is_numeric($duration) || $duration < self::MIN_DURATION || $duration > self::MAX_DURATION)
			return null;

		return new self($transitionType, (float) $duration);
	}

	/**
	 * @param array<mixed> $properties of a playlist or an item
	 */
	public static function fromProperties(array $properties): self
	{
		return self::create($properties['transition'] ?? '', $properties['transition_duration'] ?? null) ?? new self(TransitionType::INHERIT);
	}

	/**
	 * @return array<string, self> the transitions which the media name with their own values, by id
	 */
	public static function findAll(string $smil): array
	{
		preg_match_all('/ transIn="(([a-zA-Z]+)-(\d+))"/', $smil, $matches, PREG_SET_ORDER);
		$transitions = [];
		foreach ($matches as [, $id, $type, $milliseconds])
		{
			$transition = self::create($type, (int) $milliseconds / 1000);
			if ($transition !== null && $transition->isPlayed())
				$transitions[$id] = $transition;
		}

		return $transitions;
	}

	public function isPlayed(): bool
	{
		return self::isEffect($this->type);
	}

	/**
	 * @return array{transition?: string, transition_duration?: float} only what is set
	 */
	public function toProperties(): array
	{
		if ($this->type === TransitionType::INHERIT)
			return [];

		return ['transition' => $this->type->value] + ($this->isPlayed() ? ['transition_duration' => $this->duration] : []);
	}

	/**
	 * @return string with a space at the end, empty for a cut
	 */
	public function toAttribute(): string
	{
		return match ($this->type)
		{
			TransitionType::INHERIT => 'transIn="' . self::DEFAULT_ID . '" ',
			TransitionType::NONE    => '',
			default                 => 'transIn="' . $this->type->value . '-' . (int) round($this->duration * 1000) . '" '
		};
	}

	private static function isEffect(TransitionType $type): bool
	{
		return $type === TransitionType::FADE || $type === TransitionType::BAR_WIPE;
	}
}
