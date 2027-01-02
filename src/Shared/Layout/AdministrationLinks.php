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

namespace App\Shared\Layout;

use App\Framework\Exceptions\CoreException;
use App\Framework\Exceptions\FrameworkException;
use App\Framework\Localization\Translate\Translator;
use App\Framework\System\SelfUpdate;
use App\Shared\Acl\AclHelper;
use Doctrine\DBAL\Exception;

/**
 * The areas of the administration, a tab for each: only those whose rights the user has. Without one the user menu
 * has no administration. New areas come here, not into the user menu.
 */
readonly class AdministrationLinks
{
	public function __construct(private AclHelper $aclHelper, private Translator $translator, private SelfUpdate $selfUpdate)
	{}

	/**
	 * @return list<array{LINK:string, LANG_AREA:string}>
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 */
	public function build(int $UID): array
	{
		$links = [];
		if ($this->isAdminOf($UID, 'users'))
			$links[] = $this->link('/users', 'users');

		// the providers and the LLM belong to the company, a sub admin may not change them
		if ($this->aclHelper->isModuleAdmin($UID, 'users'))
		{
			$links[] = $this->link('/users/sso', 'sso');
			$links[] = $this->link('/users/llm', 'llm');
		}

		if ($this->isAdminOf($UID, 'templates'))
			$links[] = $this->link('/templates', 'templates');

		if ($this->aclHelper->isModuleAdmin($UID, 'system'))
		{
			$links[] = $this->link('/system/design', 'design');
			$links[] = $this->link('/system/audit', 'audit');
			$links[] = $this->link('/system/logs', 'logs');
			// only where garlic-hub-update is installed (Raspberry Pi image)
			if ($this->selfUpdate->isAvailable())
				$links[] = $this->link('/system/update', 'update');
		}

		return $links;
	}

	/**
	 * The same rights which open the list of the module.
	 *
	 * @throws CoreException
	 * @throws Exception
	 */
	private function isAdminOf(int $UID, string $module): bool
	{
		return $this->aclHelper->isModuleAdmin($UID, $module) || $this->aclHelper->isSubAdmin($UID, $module);
	}

	/**
	 * @return array{LINK:string, LANG_AREA:string}
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	private function link(string $link, string $area): array
	{
		return ['LINK' => $link, 'LANG_AREA' => $this->translator->translate('administration_menu_' . $area, 'system')];
	}
}
