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

use App\Framework\Helper\Serialization;

/**
 * The column properties of a playlist: only what is set is stored.
 */
final readonly class PlaylistProperties
{
	public function __construct(public FillDefault $fillDefault, public Transition $transition) {}

	public static function fromStored(?string $stored): self
	{
		$properties  = Serialization::unserializeSecure($stored);
		$fillDefault = $properties['fill_default'] ?? '';

		return new self(
			(is_string($fillDefault) ? FillDefault::tryFrom($fillDefault) : null) ?? FillDefault::INHERIT,
			Transition::fromProperties($properties)
		);
	}

	public function toStored(): string
	{
		$properties = $this->fillDefault === FillDefault::INHERIT ? [] : ['fill_default' => $this->fillDefault->value];
		$properties += $this->transition->toProperties();

		return $properties === [] ? '' : serialize($properties);
	}

	/**
	 * @return array{fill_default: string, transition: string, transition_duration: float} for the dialog of the composer
	 */
	public function toValues(): array
	{
		return [
			'fill_default'        => $this->fillDefault->value,
			'transition'          => $this->transition->type->value,
			'transition_duration' => $this->transition->duration
		];
	}
}
