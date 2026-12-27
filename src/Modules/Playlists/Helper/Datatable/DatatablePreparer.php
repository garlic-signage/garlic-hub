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

namespace App\Modules\Playlists\Helper\Datatable;

use App\Framework\Config\Config;
use App\Framework\Exceptions\CoreException;
use App\Framework\Exceptions\FrameworkException;
use App\Framework\Localization\Translate\Translator;
use App\Framework\Utils\Datatable\AbstractDatatablePreparer;
use App\Framework\Utils\Datatable\PrepareService;
use App\Framework\Utils\Datatable\Results\HeaderField;
use App\Modules\Playlists\Helper\PlaylistMode;
use App\Modules\Playlists\Services\AclValidator;
use Doctrine\DBAL\Exception;

/**
 * This class is responsible for preparing data tables related to playlists.
 * It handles the transformation of raw data into a structured format suitable for rendering
 * in a tabular format. It also manages playlist-specific logic, such as determining actions,
 * formatting context menus, and ensuring proper ACL validation.
 */
class DatatablePreparer extends AbstractDatatablePreparer
{
	private AclValidator $aclValidator;

	public function __construct(PrepareService $prepareService, AclValidator $aclValidator, Parameters $parameters, Translator $translator)
	{
		$this->aclValidator = $aclValidator;
		parent::__construct('playlists', $prepareService, $parameters, $translator);
	}

	/**
	 * This method is cringe, but I do not have a better idea without starting over engineering
	 *
	 * @param list<array{"UID": int, "company_id": int, playlist_id:int, playlist_name:string, username?:string|null, duration:int, playlist_mode: string,...}> $currentFilterResults
	 * @param list<HeaderField> $fields
	 * @return list<array<string,mixed>>
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 */
	public function prepareTableBody(array $currentFilterResults, array $fields, int $currentUID): array
	{
		$body = [];
		foreach($currentFilterResults as $playlist)
		{
			$list            = [];
			$list['UNIT_ID'] = $playlist['playlist_id'];
			foreach($fields as $HeaderField)
			{
				$innerKey = $HeaderField->getName();

				$resultElements = [];
				$resultElements['CONTROL_NAME_BODY'] = $innerKey;
				switch ($innerKey)
				{
					case 'playlist_name':
						$resultElements['is_link'] = $this->prepareService->getBodyPreparer()->formatLink(
							$playlist['playlist_name'],
							$this->translator->translate('composer', 'playlists'),
							'/playlists/compose/'.$playlist['playlist_id'],
							'playlist_name_'.$playlist['playlist_id']
						);
						break;
					case 'UID':
						// the owner may not exist any more
						$resultElements['is_UID'] = $this->prepareService->getBodyPreparer()->formatUID($playlist['UID'], $playlist['username'] ?? '');
						break;
					case 'duration':
						$resultElements['is_text'] = $this->prepareService->getBodyPreparer()->formatText($this->convertSeconds((int) $playlist['duration']));
						break;
					case 'playlist_mode':
						$selectableModes = $this->translator->translateArrayForOptions('playlist_mode_selects', 'playlists');
						$resultElements['is_text'] = $this->prepareService->getBodyPreparer()->formatText($selectableModes[$playlist['playlist_mode']]);
						break;
					case 'release_status':
						$statuses = $this->translator->translateArrayForOptions('release_status_selects', 'playlists');
						// @infection-ignore-all the cast is for databases which give no text, ours gives text
						$resultElements['is_text'] = $this->prepareService->getBodyPreparer()->formatText($statuses[(string) ($playlist['release_status'] ?? '')] ?? '');
						break;
					default:
						$resultElements['is_text'] = $this->prepareService->getBodyPreparer()->formatText((string) $playlist[$innerKey]);
						break;
				}
				$list['elements_result_element'][] = $resultElements;
			}

			if ($playlist['UID'] == $currentUID || $this->aclValidator->isSimpleAdmin($currentUID))
			{
				$list['has_action'][] = $this->prepareService->getBodyPreparer()->formatAction(
					$this->translator->translate('actions', 'playlists'),
					'playlist-contextmenu',
					(string) $playlist['playlist_id'],
					'three-dots playlist-contextmenu',
				);
			}
			$body[] = $list;
		}

		return $body;
	}

	/**
	 * @return list<array<string,mixed>>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public function formatContextMenu(): array
	{
		$list = $this->translator->translateArrayForOptions('playlist_mode_selects', 'playlists');
		$data = [];
		$edition = $this->aclValidator->getConfig()->getEdition();
		foreach ($list as $key => $value)
		{
			if ($edition === Config::PLATFORM_EDITION_CORE && !$this->isPlaylistModeAllowedInCore($key))
				continue;

			$data[] = [
				'CREATE_PLAYLIST_MODE' => $key,
				'LANG_CREATE_PLAYLIST_MODE' => $value
			];
		}
		return $data;
	}

	/**
	 * The context menu of a playlist row. Which entries are shown, decides /async/playlists/acls.
	 *
	 * @return array<string,string>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public function formatActionsContextMenu(): array
	{
		return [
			'LANG_COMPOSE'                 => $this->translator->translate('composer', 'playlists'),
			'LANG_SETTINGS'                => $this->translator->translate('edit_settings', 'playlists'),
			'LANG_REPORTS'                 => $this->translator->translate('device_management_reports', 'player'),
			'LANG_SHARE'                   => $this->translator->translate('share_unit', 'users'),
			'LANG_VERSIONS'                => $this->translator->translate('versions', 'main'),
			'LANG_PLAYLIST_DELETE'         => $this->translator->translate('delete', 'main'),
			'LANG_PLAYLIST_DELETE_CONFIRM' => $this->translator->translate('confirm_delete', 'playlists')
		];
	}

	private function isPlaylistModeAllowedInCore(string $key): bool
	{
		if ($key === PlaylistMode::CHANNEL->value)
			return false;

		if ($key === PlaylistMode::EXTERNAL->value)
			return false;

		return true;
	}

	private function convertSeconds(int $seconds): string
	{
		$seconds = max(0, $seconds);

		return sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
	}
}