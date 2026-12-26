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

namespace App\Shared\Transitions;

/**
 * All transitions which can be chosen, and the one for the media without a choice.
 */
final readonly class TransitionList
{
	/**
	 * @param list<Transition> $transitions
	 * @param int $defaultId 0 for none
	 * @param int $nextId an id is never used again: a playlist may still name a deleted transition
	 */
	public function __construct(public array $transitions = [], public int $defaultId = 0, public int $nextId = 1) {}

	public function find(int $id): ?Transition
	{
		return array_find($this->transitions, static fn(Transition $transition): bool => $transition->id === $id);
	}

	public function findDefault(): ?Transition
	{
		return $this->find($this->defaultId);
	}
}
