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

namespace App\Modules\Playlists\Helper\Playlists;

use App\Framework\Exceptions\AccessDeniedException;
use App\Framework\Exceptions\CoreException;
use App\Framework\Exceptions\FrameworkException;
use App\Framework\Exceptions\ModuleException;
use App\Framework\Exceptions\NotFoundException;
use App\Framework\Exceptions\TranslatableModuleException;
use App\Framework\Exceptions\UserException;
use App\Framework\Utils\FormParameters\BaseFilterParametersInterface;
use App\Framework\Controller\ReadsInput;
use App\Modules\Auth\UserSession;
use App\Modules\Playlists\Contracts\PlaylistReportsInterface;
use App\Modules\Playlists\Helper\Datatable\Parameters;
use App\Modules\Playlists\Services\AclValidator;
use App\Modules\Playlists\Services\PlaylistsDatatableService;
use App\Modules\Playlists\Services\PlaylistsService;
use App\Shared\Acl\AclGrantService;
use Doctrine\DBAL\Exception;
use Psr\Http\Message\ResponseInterface;

/**
 * Validates the input for the playlist endpoints and executes the
 * requested action. Every validate method returns a response on error
 * and null when the input is valid.
 */
class Orchestrator
{
	use ReadsInput;

	private int $playlistId = 0;

	public function __construct(
		private readonly ResponseBuilder $responseBuilder,
		private readonly PlaylistsService $playlistsService,
		private readonly PlaylistsDatatableService $playlistsDatatableService,
		private readonly Parameters $parameters,
		private readonly ZonesSchema $zonesSchema,
		private readonly AclValidator $aclValidator,
		private readonly AclGrantService $aclGrantService,
		private readonly UserSession $userSession,
		private readonly PlaylistReportsInterface $playlistReports
	) {}

	public function validate(ResponseInterface $response): ?ResponseInterface
	{
		$this->playlistId = $this->id('playlist_id');
		if ($this->playlistId === 0)
			return $this->responseBuilder->invalidPlaylistId($response);

		return null;
	}

	/**
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public function validateShufflePicking(ResponseInterface $response): ?ResponseInterface
	{
		$answer = $this->validate($response);
		if ($answer !== null)
			return $answer;

		// the number of the items which are played: 1 or more
		if ($this->id('shuffle_picking') === 0)
			return $this->responseBuilder->missingPickingValue($response);

		return null;
	}

	/**
	 * The context menu of a playlist asks what the user may do. Asking is no error:
	 * without rights the answer is "nothing".
	 *
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws UserException
	 */
	public function determineRights(ResponseInterface $response, int $playlistId): ResponseInterface
	{
		$rights = ['can_edit' => false, 'can_delete' => false, 'can_share' => false, 'can_version' => false, 'has_reports' => false];
		try
		{
			$playlist = $this->playlistsService->loadWithUserById($playlistId);
		}
		catch (NotFoundException|AccessDeniedException)
		{
			return $this->responseBuilder->generalSuccess($response, $rights);
		}

		$UID     = $this->userSession->getUID();
		$rights['can_edit']      = true;
		$rights['can_delete']    = $this->aclValidator->isUnitDeletable($UID, $playlist) && !$this->isInUse($playlistId);
		$rights['can_share']     = $this->aclGrantService->canShareUnit($UID, 'playlists', $playlistId);
		$rights['can_version']   = $this->playlistsService->isVersioningEnabled();
		$rights['has_reports']   = $this->playlistReports->isAvailable();
		$rights['playlist_id']   = $playlistId;
		// @infection-ignore-all the cast is for databases which give no text, ours gives text
		$rights['playlist_name'] = (string) ($playlist['playlist_name'] ?? '');

		return $this->responseBuilder->generalSuccess($response, $rights);
	}

	/**
	 * Editing is not enough: an editor of a shared playlist must not delete it, and a playlist
	 * which is played by a player or nested in another playlist stays.
	 *
	 * @throws AccessDeniedException
	 * @throws NotFoundException
	 * @throws TranslatableModuleException
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws UserException
	 */
	public function delete(ResponseInterface $response): ResponseInterface
	{
		// who may not see it learns nothing about its use. The right to delete the service checks
		$this->playlistsService->loadWithUserById($this->playlistId);
		if ($this->isInUse($this->playlistId))
			throw new TranslatableModuleException('playlists', 'playlist_in_use', ['playlist_id' => $this->playlistId]);

		if ($this->playlistsService->delete($this->playlistId) === 0)
			return $this->responseBuilder->playlistNotFound($response);

		return $this->responseBuilder->generalSuccess($response, []);
	}

	/**
	 * @throws Exception
	 */
	private function isInUse(int $playlistId): bool
	{
		return array_key_exists($playlistId, $this->playlistsDatatableService->getPlaylistsInUse([$playlistId]));
	}

	/**
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws ModuleException
	 * @throws UserException
	 */
	public function toggleShuffle(ResponseInterface $response): ResponseInterface
	{
		$data = $this->playlistsService->toggleShuffle($this->playlistId);
		if ($data['affected'] === 0)
			return $this->responseBuilder->playlistNotFound($response);

		return $this->responseBuilder->generalSuccess($response, ['playlist_metrics' => $data['playlist_metrics']]);
	}

	/**
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws ModuleException
	 * @throws UserException
	 */
	public function shufflePicking(ResponseInterface $response): ResponseInterface
	{
		$data = $this->playlistsService->shufflePicking($this->playlistId, $this->id('shuffle_picking'));
		if ($data['affected'] === 0)
			return $this->responseBuilder->playlistNotFound($response);

		return $this->responseBuilder->generalSuccess($response, ['playlist_metrics' => $data['playlist_metrics']]);
	}

	/**
	 * @throws UserException
	 */
	public function loadZone(ResponseInterface $response): ResponseInterface
	{
		$multizone = $this->playlistsService->loadPlaylistForMultizone($this->playlistId);

		return $this->responseBuilder->generalSuccess($response, ['zones' => $multizone]);
	}

	/**
	 * @throws UserException
	 */
	public function saveZone(ResponseInterface $response): ResponseInterface
	{
		$zones = $this->zonesSchema->parse($this->input);
		if ($zones === null)
			return $this->responseBuilder->invalidZoneData($response);

		if ($this->playlistsService->saveZones($this->playlistId, $zones) === 0)
			return $this->responseBuilder->zoneSaveFailed($response);

		return $this->responseBuilder->generalSuccess($response, []);
	}

	/**
	 * @throws UserException
	 */
	public function findById(ResponseInterface $response): ResponseInterface
	{

		return $this->responseBuilder->plainData($response, $this->playlistsService->loadNameById($this->playlistId));
	}

	/**
	 * @throws CoreException
	 * @throws Exception
	 * @throws ModuleException
	 * @throws UserException
	 */
	public function findByName(ResponseInterface $response): ResponseInterface
	{
		$this->parameters->setUserInputs(
			array_merge($this->input, [
				BaseFilterParametersInterface::PARAMETER_ELEMENTS_PER_PAGE => 0,
				BaseFilterParametersInterface::PARAMETER_SORT_COLUMN => 'playlist_id',
				BaseFilterParametersInterface::PARAMETER_SORT_ORDER => 'DESC',
			])
		);
		$this->parameters->parseInputAllParameters();

		$this->playlistsDatatableService->loadForSelection();
		$results = [];
		foreach ($this->playlistsDatatableService->getCurrentFilterResults() as $value)
		{
			$results[] = ['id' => $value['playlist_id'], 'name' => $value['playlist_name']];
		}

		return $this->responseBuilder->plainData($response, $results);
	}

	/**
	 * @throws CoreException
	 * @throws Exception
	 * @throws ModuleException
	 * @throws UserException
	 */
	public function findForPlayerAssignment(ResponseInterface $response): ResponseInterface
	{
		$this->input['playlist_mode'] = 'master,multizone'; // important! no space after comma

		return $this->findByName($response);
	}
}
