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

namespace App\Modules\Player\Controller;

use App\Framework\Controller\RequestInput;
use App\Framework\Exceptions\CoreException;
use App\Framework\Exceptions\FrameworkException;
use App\Framework\Exceptions\ModuleException;
use App\Framework\Exceptions\UserException;
use App\Framework\Localization\Translate\Translator;
use App\Framework\TemplateEngine\PageResponse;
use App\Modules\Player\Helper\DeviceManagement\Orchestrator;
use App\Modules\Player\Helper\DeviceManagement\TemplatePreparer;
use Doctrine\DBAL\Exception;
use League\Flysystem\FilesystemException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Flash\Messages;

/**
 * The device management of a player: name and refresh, commands, configuration, reports and connectivity. For the admins of the player only.
 */
class ShowDeviceManagementController
{
	public function __construct(private readonly Orchestrator $orchestrator,
								private readonly TemplatePreparer $templatePreparer,
								private readonly Translator $translator,
								private readonly Messages $flash)
	{}

	/**
	 * @param array<string,string> $args
	 * @throws CoreException
	 * @throws Exception
	 * @throws FilesystemException
	 * @throws FrameworkException
	 * @throws UserException
	 */
	public function show(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
	{
		$player = $this->orchestrator->loadPlayer((int) ($args['player_id'] ?? 0));
		if ($player === [])
			return $this->redirectWithError($response);

		return new PageResponse($this->templatePreparer->prepare($player));
	}

	/**
	 * A button gives its command or cancels it.
	 *
	 * @throws CoreException
	 * @throws Exception
	 * @throws FilesystemException
	 * @throws FrameworkException
	 * @throws UserException
	 */
	public function storeCommands(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		$input  = RequestInput::of($request->getParsedBody());
		$player = $this->orchestrator->loadPlayer($input->id('player_id'));
		if ($player === [] || !$player['has_firmware'])
			return $this->redirectWithError($response);

		$cancelled = $input->text('cancel');
		if ($cancelled !== '')
		{
			$isCancelled = $this->orchestrator->cancelCommand($player, $cancelled);
			$this->flash->addMessage($isCancelled ? 'success' : 'error', $this->translator->translate($isCancelled ? 'command_cancelled' : 'command_fetched', 'player'));

			return $response->withHeader('Location', '/player/device-management/' . $player['player_id'] . '#commands')->withStatus(302);
		}

		if (!$this->orchestrator->giveCommand($player, $input->text('command'), $input->text('firmware')))
			return $this->showErrors($player, [$this->translator->translate('invalid_selection', 'player')]);

		return $this->redirectWithSuccess($response, (int) $player['player_id'], 'commands');
	}

	/**
	 * @throws CoreException
	 * @throws Exception
	 * @throws FilesystemException
	 * @throws FrameworkException
	 * @throws UserException
	 */
	public function storeGeneral(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		$input  = RequestInput::of($request->getParsedBody());
		$player = $this->orchestrator->loadPlayer($input->id('player_id'));
		if ($player === [])
			return $this->redirectWithError($response);

		$errors = $this->orchestrator->storeGeneral($player, trim($input->text('player_name')), $input->text('refresh'));

		return $errors === [] ? $this->redirectWithSuccess($response, (int) $player['player_id'], 'general') : $this->showErrors($player, $errors);
	}

	/**
	 * @throws CoreException
	 * @throws Exception
	 * @throws FilesystemException
	 * @throws FrameworkException
	 * @throws ModuleException
	 * @throws UserException
	 */
	public function storeConfiguration(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		$input  = RequestInput::of($request->getParsedBody());
		$player = $this->orchestrator->loadPlayer($input->id('player_id'));
		if ($player === [] || !$player['has_configuration'])
			return $this->redirectWithError($response);

		$errors = $this->orchestrator->storeConfiguration($player, $input->all());

		return $errors === [] ? $this->redirectWithSuccess($response, (int) $player['player_id'], 'configuration') : $this->showErrors($player, $errors);
	}

	/**
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws UserException
	 */
	public function storeReports(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		$input  = RequestInput::of($request->getParsedBody());
		$player = $this->orchestrator->loadPlayer($input->id('player_id'));
		if ($player === [] || $player['selectable_reports'] === [])
			return $this->redirectWithError($response);

		$this->orchestrator->storeReports($player, $input->all());

		return $this->redirectWithSuccess($response, (int) $player['player_id'], 'reports');
	}

	/**
	 * @throws CoreException
	 * @throws Exception
	 * @throws FilesystemException
	 * @throws FrameworkException
	 * @throws ModuleException
	 * @throws UserException
	 */
	public function storeConnectivity(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		$input  = RequestInput::of($request->getParsedBody());
		$player = $this->orchestrator->loadPlayer($input->id('player_id'));
		if ($player === [])
			return $this->redirectWithError($response);

		$errors = $this->orchestrator->storeConnectivity($player, $input->all());

		return $errors === [] ? $this->redirectWithSuccess($response, (int) $player['player_id'], 'connectivity') : $this->showErrors($player, $errors);
	}

	/**
	 * @param array<string,mixed> $player
	 * @param string[] $errors
	 * @throws CoreException
	 * @throws FilesystemException
	 * @throws FrameworkException
	 */
	private function showErrors(array $player, array $errors): ResponseInterface
	{
		foreach ($errors as $error)
			$this->flash->addMessageNow('error', $error);

		return new PageResponse($this->templatePreparer->prepare($player));
	}

	/**
	 * Back to the tab: it shows what is pending.
	 *
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	private function redirectWithSuccess(ResponseInterface $response, int $playerId, string $tab): ResponseInterface
	{
		$this->flash->addMessage('success', $this->translator->translate($tab . '_saved', 'player'));
		return $response->withHeader('Location', '/player/device-management/' . $playerId . '#' . $tab)->withStatus(302);
	}

	private function redirectWithError(ResponseInterface $response): ResponseInterface
	{
		$this->flash->addMessage('error', 'Player ID not accessible.');
		return $response->withHeader('Location', '/player')->withStatus(302);
	}
}
