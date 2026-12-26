<?php
/*
 garlic-hub: Digital Signage Management Platform

 Copyright (C) 2026 Nikolaos Sagiadinos <garlic@saghiadinos.de>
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
 * Which transition of the settings a playlist or a medium has. The innermost choice counts: medium, playlist, settings.
 * SMIL knows transitions only for the media, and they only name it: so a change in the settings needs no export.
 */
final readonly class TransitionChoice
{
	/** a medium has the one of its playlist, a playlist the one of the settings */
	public const string INHERIT      = '';
	public const string NONE         = 'none';
	public const string DEFAULT_ID   = 'default';
	private const string ID_PREFIX   = 'transition-';

	private function __construct(public string $value) {}

	/**
	 * @return self|null null when it is neither INHERIT, NONE nor the id of a transition. The transition may be deleted
	 *         by now, the players cut then.
	 */
	public static function tryFrom(mixed $value): ?self
	{
		return is_string($value) && preg_match('/^(|none|[1-9]\d{0,8})$/D', $value) === 1 ? new self($value) : null;
	}

	/**
	 * @param array<mixed> $properties of a playlist or an item
	 */
	public static function fromProperties(array $properties): self
	{
		return self::tryFrom($properties['transition'] ?? '') ?? new self(self::INHERIT);
	}

	public static function xmlId(int $transitionId): string
	{
		return self::ID_PREFIX . $transitionId;
	}

	/**
	 * A medium has a transition which was chosen for it or for its playlist, not only the default.
	 */
	public static function isIn(string $smil): bool
	{
		return str_contains($smil, ' transIn="' . self::ID_PREFIX);
	}

	/**
	 * @return array{transition?: string}
	 */
	public function toProperties(): array
	{
		return $this->value === self::INHERIT ? [] : ['transition' => $this->value];
	}

	/**
	 * The definition for transOut exists only when the transition needs it, see Transition::toSmil. The players ignore
	 * the name of a transition without a definition.
	 *
	 * @return string with a space at the end, empty for a cut
	 */
	public function toAttributes(): string
	{
		if ($this->value === self::NONE)
			return '';

		$xmlId = $this->value === self::INHERIT ? self::DEFAULT_ID : self::xmlId((int) $this->value);

		return 'transIn="' . $xmlId . '" transOut="' . $xmlId . '-out" ';
	}
}
