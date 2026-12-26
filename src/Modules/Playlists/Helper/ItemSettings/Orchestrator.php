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

namespace App\Modules\Playlists\Helper\ItemSettings;

use App\Framework\Controller\ReadsInput;
use App\Framework\Exceptions\CoreException;
use App\Framework\Exceptions\FrameworkException;
use App\Framework\Exceptions\ModuleException;
use App\Framework\Exceptions\UserException;
use App\Modules\Playlists\Helper\ConditionalPlay\ResponseBuilder;
use App\Modules\Playlists\Helper\TransitionChoice;
use App\Modules\Playlists\Services\ItemSettingsService;
use Doctrine\DBAL\Exception;
use Psr\Http\Message\ResponseInterface;
use Throwable;

/**
 * Validates the input of the settings of an item, builds their form and saves them.
 */
class Orchestrator
{
	use ReadsInput;

	private int $itemId = 0;
	/** @var array{disabled?:bool, locked?:bool, loggable?:bool, fit?:string, media_align?:string, transition?:TransitionChoice} */
	private array $settings = [];

	public function __construct(
		private readonly ResponseBuilder $responseBuilder,
		private readonly TemplatePreparer $templatePreparer,
		private readonly ItemSettingsService $itemSettingsService,
		private readonly Schema $schema
	) {}

	/**
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public function validate(ResponseInterface $response): ?ResponseInterface
	{
		$this->itemId = $this->id('item_id');
		if ($this->itemId === 0)
			return $this->responseBuilder->invalidItemId($response);

		return null;
	}

	/**
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public function validateSave(ResponseInterface $response): ?ResponseInterface
	{
		$answer = $this->validate($response);
		if ($answer !== null)
			return $answer;

		$settings = $this->schema->parse($this->input);
		if ($settings === null)
			return $this->responseBuilder->invalidItemSettings($response);

		$this->settings = $settings;

		return null;
	}

	/**
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws ModuleException
	 * @throws UserException
	 */
	public function fetch(ResponseInterface $response): ResponseInterface
	{
		$settings = $this->itemSettingsService->fetchSettings($this->itemId);

		return $this->responseBuilder->generalSuccess($response, [
			'data' => ['item_id' => $settings['item_id'], 'item_name' => $settings['item_name']],
			'html' => $this->templatePreparer->render($settings)
		]);
	}

	/**
	 * @throws Throwable
	 */
	public function save(ResponseInterface $response): ResponseInterface
	{
		return $this->responseBuilder->generalSuccess($response, ['data' => $this->itemSettingsService->saveSettings($this->itemId, $this->settings)]);
	}
}
