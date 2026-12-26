WAS MAXCHST DU GEARDE UND WARUM ERSTELLST DU SO VIELE DATEIEN?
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

namespace App\Modules\Player\Helper\DeviceManagement;

use App\Framework\Exceptions\AccessDeniedException;
use App\Framework\Exceptions\CoreException;
use App\Framework\Exceptions\FrameworkException;
use App\Framework\Exceptions\ModuleException;
use App\Framework\Exceptions\NotFoundException;
use App\Framework\Exceptions\UserException;
use App\Modules\Player\Helper\NetworkSettings\FormInputHandler;
use App\Modules\Player\Services\PlayerDeviceManagementService;
use App\Modules\Player\Services\PlayerService;
use Doctrine\DBAL\Exception;

/**
 * The forms of the device management. The stores give the errors of the input, empty when it is stored, and
 * put the input into the player: the page shows it again after a mistake.
 */
class Orchestrator
{
	public function __construct(
		private readonly PlayerDeviceManagementService $playerDeviceManagementService,
		private readonly PlayerService       $playerService,
		private readonly Parameters          $parameters,
		private readonly Validator           $validator,
		private readonly FormInputHandler    $networkInputHandler
	) {}

	/**
	 * Returns an empty array when the player does not exist or the user is not its admin.
	 *
	 * @return array<string,mixed>
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws UserException
	 */
	public function loadPlayer(int $playerId): array
	{
		if ($playerId <= 0)
			return [];

		try
		{
			return $this->playerDeviceManagementService->fetchPlayer($playerId);
		}
		catch (NotFoundException|AccessDeniedException)
		{
			// the html page redirects with a flash message instead of the standard error response
			return [];
		}
	}

	/**
	 * @param array<string,mixed> $player
	 * @return bool false when the player does not know the command or the chosen firmware does not exist
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws UserException
	 */
	public function giveCommand(array $player, string $command, string $firmwareId): bool
	{
		return $this->playerDeviceManagementService->giveCommand((int) $player['player_id'], $command, $firmwareId);
	}

	/**
	 * @param array<string,mixed> $player
	 * @return bool false when the player has already fetched it
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws UserException
	 */
	public function cancelCommand(array $player, string $command): bool
	{
		return $this->playerDeviceManagementService->cancelCommand((int) $player['player_id'], $command);
	}

	/**
	 * @param array<string,mixed> $player
	 * @return string[]
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws UserException
	 */
	public function storeGeneral(array &$player, string $playerName, string $refresh): array
	{
		$errors = $this->validator->validateGeneral($playerName, $refresh);

		if ($errors === [])
			$this->playerDeviceManagementService->updateGeneral((int) $player['player_id'], $playerName, (int) $refresh);
		else
			$player = ['entered_name' => $playerName, 'refresh' => $refresh] + $player;

		return $errors;
	}

	/**
	 * @param array<string,mixed> $player
	 * @param array<string,mixed> $post
	 * @return string[]
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws ModuleException
	 * @throws UserException
	 */
	public function storeConfiguration(array &$player, array $post): array
	{
		$this->parameters->setUserInputs($post)->parseInputAllParameters();
		$errors        = $this->validator->validateUserInput();
		$configuration = array_combine($this->parameters->getInputParametersKeys(), $this->parameters->getInputValuesArray());

		if ($errors === [])
			$this->playerDeviceManagementService->updateConfiguration((int) $player['player_id'], $configuration);
		else
			$player = ['configuration' => $configuration, 'stored_content_url' => $player['configuration'][Parameters::PARAMETER_CONTENT_URL] ?? ''] + $player;

		return $errors;
	}

	/**
	 * @param array<string,mixed> $player
	 * @param array<string,mixed> $post
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws UserException
	 */
	public function storeReports(array $player, array $post): void
	{
		$this->playerDeviceManagementService->updateReports((int) $player['player_id'], $this->textsOf($post, 'reports'));
	}

	/**
	 * The checked boxes of a form.
	 *
	 * @param array<string,mixed> $post
	 * @return list<string>
	 */
	private function textsOf(array $post, string $name): array
	{
		return is_array($post[$name] ?? null) ? array_values(array_filter($post[$name], is_string(...))) : [];
	}

	/**
	 * @param array<string,mixed> $player
	 * @param array<string,mixed> $post
	 * @return string[]
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws ModuleException
	 * @throws UserException
	 */
	public function storeConnectivity(array &$player, array $post): array
	{
		$errors = $this->networkInputHandler->validate($post);
		$values = $this->networkInputHandler->getParsed();

		if ($errors === [])
			$this->playerService->updatePlayer((int) $player['player_id'], ['api_endpoint' => (string) $values['api_endpoint'], 'is_intranet' => (int) $values['is_intranet']]);
		else
			$player = $values + $player; // the form shows what was understood of the input, not the input

		return $errors;
	}
}
