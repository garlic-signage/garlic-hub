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

use App\Framework\Exceptions\CoreException;
use App\Modules\Player\Services\PlayerTaskService;
use Doctrine\DBAL\Exception;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The task list and the configuration of a player, below the public address of its index. The uuid is the key, as
 * for the index.
 */
class PlayerTasksController
{
	public function __construct(private readonly PlayerTaskService $playerTaskService)
	{}

	/**
	 * @param array<string,string> $args
	 * @throws CoreException
	 * @throws Exception
	 */
	public function taskSchedule(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
	{
		return $this->sendXml($request, $response, $this->playerTaskService->createTaskSchedule($args['uuid'] ?? '', $request->getServerParams(), $this->isFetched($request)));
	}

	/**
	 * @param array<string,string> $args
	 * @throws Exception
	 */
	public function configuration(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
	{
		return $this->sendXml($request, $response, $this->playerTaskService->createConfiguration($args['uuid'] ?? '', $args['checksum'] ?? '', $this->isFetched($request)));
	}

	private function isFetched(ServerRequestInterface $request): bool
	{
		return $request->getMethod() === 'GET';
	}

	private function sendXml(ServerRequestInterface $request, ResponseInterface $response, string $xml): ResponseInterface
	{
		$response = $response->withHeader('Cache-Control', 'no-store');
		if ($xml === '')
			return $response->withStatus(404);

		if ($this->isFetched($request))
			$response->getBody()->write($xml);

		return $response
			->withHeader('Access-Control-Allow-Origin', '*') // a browser player on another origin, as for the index
			->withHeader('Content-Type', 'application/xml')
			->withHeader('Content-Length', (string) strlen($xml));
	}
}
