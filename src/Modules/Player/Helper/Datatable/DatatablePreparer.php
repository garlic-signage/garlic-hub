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

namespace App\Modules\Player\Helper\Datatable;

use App\Framework\Exceptions\CoreException;
use App\Framework\Exceptions\FrameworkException;
use App\Framework\Localization\Translate\Translator;
use App\Framework\Utils\Datatable\AbstractDatatablePreparer;
use App\Framework\Utils\Datatable\PrepareService;
use App\Framework\Utils\Datatable\Results\HeaderField;
use App\Framework\Utils\Datatable\TimeUnitsCalculator;
use App\Modules\Player\Enums\PlayerStatus;
use DateMalformedStringException;
use DateTime;
use DateTimeZone;

/**
 * Class DatatablePreparer
 *
 * Extends the AbstractDatatablePreparer to process and organize data for use in datatables. This class
 * handles the preparation of table body and player context menus with necessary translations, formatting,
 * and element mapping.
 */
class DatatablePreparer extends AbstractDatatablePreparer
{
	private TimeUnitsCalculator $timeUnitsCalculator;

	/**
	 * @param DateTimeZone|null $databaseTimezone the zone of the times which the database writes itself (last_access):
	 *                          SQLite writes UTC, MariaDB the zone of its server, which is that of PHP (null)
	 */
	public function __construct(PrepareService $prepareService, Parameters $parameters, TimeUnitsCalculator $timeUnitsCalculator, Translator $translator, private readonly ?DateTimeZone $databaseTimezone = null)
	{
		$this->timeUnitsCalculator = $timeUnitsCalculator;

		parent::__construct('player', $prepareService, $parameters, $translator);
	}

	/**
	 * This method is cringe, but I do not have a better idea without starting over engineering
	 *
	 * @param list<array<string,mixed>> $currentFilterResults
	 * @param list<HeaderField> $fields
	 * @param int $currentUID
	 * @return list<array<string,mixed>>
	 * @throws CoreException
	 * @throws FrameworkException
	 * @throws DateMalformedStringException
	 */
	public function prepareTableBody(array $currentFilterResults, array $fields, int $currentUID): array
	{
		$body = [];
		foreach($currentFilterResults as $player)
		{
			$list            = [];
			$list['UNIT_ID'] = $player['player_id'];
			foreach($fields as $HeaderField)
			{
				$innerKey = $HeaderField->getName();

				$resultElements = [];
				$resultElements['CONTROL_NAME_BODY'] = $innerKey;
				switch ($innerKey)
				{
					case 'last_access':

						$lastAccessSince = $this->timeUnitsCalculator->calculateLastAccess(
							new DateTime('now'), new DateTime($player['last_access'], $this->databaseTimezone)
						)->getLastAccessTimeStamp();

						$class = match (true) {
							$lastAccessSince < (2 * $player['refresh']) => 'player-active',
							$lastAccessSince < (4 * $player['refresh']) => 'player-pending',
							default => 'player-inactive'
						};

						$resultElements['is_span'] = $this->prepareService->getBodyPreparer()->formatSpan(
							$this->timeUnitsCalculator->printDistance(),
							$player['last_access'],
							'last_access',
							$class
						);
						break;
					case 'UID':
						// the owner may not exist any more
						$resultElements['is_UID'] = $this->prepareService->getBodyPreparer()->formatUID($player['UID'], $player['username'] ?? '');
						break;
					case 'status':
						$title = $this->translator->translateArrayForOptions('status_selects', 'player')[$player['status']];
						$iconClass = match ($player['status'])
						{
							PlayerStatus::RELEASED->value => 'bi bi-check',
							PlayerStatus::UNRELEASED->value => 'bi bi-x',
							default => 'bi bi-bug',
						};

						$resultElements['is_icon'] = $this->prepareService->getBodyPreparer()->formatIcon($iconClass, $title);

						break;
					case 'model':
						$resultElements['is_text'] = $this->prepareService->getBodyPreparer()->formatText($this->translator->translateArrayForOptions('model_selects', 'player')[$player['model']]);
						break;
					case 'playlist_id':
						if ($player['status'] == PlayerStatus::RELEASED->value && $player['playlist_id'] > 0)
							$resultElements['is_link'] = $this->prepareService->getBodyPreparer()->formatLink(
								$player['playlist_name'],
								$this->translator->translate('goto_playlist', 'player'),
								'/playlists/compose/'.$player['playlist_id'],
								'playlist_name_'.$player['player_id'],
							);
						else
							$resultElements['is_text'] = '';
						break;
					case 'player_name':
						$resultElements['is_link'] = $this->prepareService->getBodyPreparer()->formatLink(
							$player[$innerKey],
							$this->translator->translate('master_data', 'player'),
							'/player/master-data/'.$player['player_id'],
							'player_name_'.$player['player_id'],
						);
						break;
					default:
						$resultElements['is_text'] = $this->prepareService->getBodyPreparer()->formatText($player[$innerKey]);
						break;
				}
				$list['elements_result_element'][] = $resultElements;
			}

			$list['has_action'][] = $this->prepareService->getBodyPreparer()->formatAction(
				$this->translator->translate('player_actions', 'player'),
				'player-contextmenu',
				(string) $player['player_id'],
				'three-dots player-contextmenu',
			);


			$body[] = $list;
		}

		return $body;
	}

	/**
	 * @return array<string,string>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public function formatContextMenu(): array
	{
		return [
			'LANG_PLAYLIST' => $this->translator->translate('playlist_id', 'player'),
			'LANG_SELECT_PLAYLIST' => $this->translator->translate('select_playlist', 'player'),
			'LANG_PLAYLIST_NOT_FOUND' => $this->translator->translate('playlist_not_found', 'player'),
			'LANG_SAVE' => $this->translator->translate('save', 'main'),
			'LANG_UNASSIGN_PLAYLIST' => $this->translator->translate('remove', 'main'),
			'LANG_CLOSE' => $this->translator->translate('close', 'main'),
			'LANG_GOTO_PLAYLIST' => $this->translator->translate('goto_playlist', 'player'),
			'LANG_PUSH_PLAYLIST' => $this->translator->translate('push_playlist', 'player'),
			'LANG_PREVIEW' => $this->translator->translate('preview', 'player'),
			'LANG_MASTER_DATA' => $this->translator->translate('master_data', 'player'),
			'LANG_SCREEN_TIMES' => $this->translator->translate('screen_times', 'player'),
			'LANG_REPORTS' => $this->translator->translate('device_management_reports', 'player'),
			'LANG_DEVICE_MANAGEMENT' => $this->translator->translate('device_management', 'player'),
			'LANG_SHARE' => $this->translator->translate('share_unit', 'users'),
			'LANG_PLAYER_DELETE' => $this->translator->translate('delete', 'main'),
			'LANG_PLAYER_DELETE_CONFIRM' => $this->translator->translate('delete_confirm', 'player')
		];
	}
}