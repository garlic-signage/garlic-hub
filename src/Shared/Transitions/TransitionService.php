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

use App\Framework\Exceptions\AccessDeniedException;
use App\Framework\Exceptions\CoreException;
use App\Framework\Exceptions\TranslatableModuleException;
use App\Shared\Acl\AclHelper;
use App\Shared\Audit\AuditAction;
use App\Shared\Audit\AuditLog;
use Doctrine\DBAL\Exception;

/**
 * The transitions on the settings page. As all settings they belong to the module admin of system.
 */
readonly class TransitionService
{
	private const string MODULE_NAME = 'system';

	public function __construct(private TransitionStore $store, private AclHelper $aclHelper, private AuditLog $auditLog) {}

	public function load(): TransitionList
	{
		return $this->store->load();
	}

	/**
	 * The form sends all transitions, one which is missing is deleted. Nothing is stored when one is invalid.
	 *
	 * @param array<mixed> $rows the values of Transition by the key of the row, with the id of an existing transition
	 * @param string $defaultRow the key of the row, '' for none
	 * @throws AccessDeniedException
	 * @throws CoreException
	 * @throws Exception
	 * @throws TranslatableModuleException
	 */
	public function save(int $UID, array $rows, string $defaultRow): void
	{
		if (!$this->aclHelper->isModuleAdmin($UID, self::MODULE_NAME))
			throw new AccessDeniedException(self::MODULE_NAME, 'settings_not_changeable', ['module' => self::MODULE_NAME]);

		$old         = $this->store->load();
		$nextId      = $old->nextId;
		$defaultId   = 0;
		$transitions = [];
		foreach ($rows as $key => $row)
		{
			$row = is_array($row) ? $row : [];
			$id  = is_numeric($row['id'] ?? null) ? (int) $row['id'] : 0;
			if ($old->find($id) === null || isset($transitions[$id]))
				$id = $nextId++;

			$transitions[$id] = Transition::create($id, $row)
				?? throw new TranslatableModuleException(self::MODULE_NAME, 'transition_invalid', ['name' => is_string($row['name'] ?? null) ? $row['name'] : '']);
			if ((string) $key === $defaultRow)
				$defaultId = $id;
		}

		$new = new TransitionList(array_values($transitions), $defaultId, $nextId);
		$this->store->save($new);

		if ($new->defaultId !== $old->defaultId || $new->transitions != $old->transitions)
			$this->auditLog->record($UID, self::MODULE_NAME, AuditAction::SETTINGS_CHANGED, null, null, ['changed' => [
				'transitions'        => implode(', ', array_map(static fn(Transition $transition): string => $transition->name, $new->transitions)),
				'transition_default' => $new->findDefault()->name ?? ''
			]]);
	}
}
