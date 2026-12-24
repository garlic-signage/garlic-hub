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
use App\Framework\TemplateEngine\PageResponse;
use App\Modules\Player\Helper\MasterData\Orchestrator;
use App\Modules\Player\Helper\MasterData\TemplatePreparer;
use Doctrine\DBAL\Exception;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Flash\Messages;

/**
 * The page with the master data of a player: owner and location.
 */
class ShowMasterDataController
{
	public function __construct(private readonly Orchestrator $orchestrator,
								private readonly TemplatePreparer $templatePreparer,
								private readonly Messages $flash)
	{}

	/**
	 * @param array<string,string> $args
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws UserException
	 */
	public function show(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
	{
		$player = $this->orchestrator->loadPlayer((int) ($args['player_id'] ?? 0));
		if ($player === [])
			return $this->redirectWithError($response);

		return $this->outputRenderedForm($player);
	}

	/**
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws ModuleException
	 * @throws UserException
	 */
	public function store(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		$input  = RequestInput::of($request->getParsedBody());
		$player = $this->orchestrator->loadPlayer($input->id('player_id'));
		if ($player === [])
			return $this->redirectWithError($response);

		$result = $this->orchestrator->store((int) $player['player_id'], $input->all());
		if (!$result['success'])
		{
			foreach ($result['errors'] ?? [] as $errorText)
			{
				$this->flash->addMessageNow('error', $errorText);
			}

			return $this->outputRenderedForm(($result['values'] ?? []) + $player);
		}

		$this->flash->addMessage('success', 'Player master data successfully stored.');
		return $response->withHeader('Location', '/player')->withStatus(302);
	}

	/**
	 * @param array<string,mixed> $player
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	private function outputRenderedForm(array $player): ResponseInterface
	{
		$formData = $this->orchestrator->buildForm($player);

		return new PageResponse($this->templatePreparer->prepare((string) $player['player_name'], $formData));
	}

	private function redirectWithError(ResponseInterface $response): ResponseInterface
	{
		$this->flash->addMessage('error', 'Player ID not accessible.');
		return $response->withHeader('Location', '/player')->withStatus(302);
	}
}
