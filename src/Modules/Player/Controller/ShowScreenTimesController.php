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
use App\Framework\Exceptions\UserException;
use App\Framework\Localization\Translate\Translator;
use App\Framework\Security\CsrfToken;
use App\Framework\TemplateEngine\PageResponse;
use App\Modules\Player\Helper\DeviceManagement\Parameters;
use App\Modules\Player\Helper\ScreenTimes\ScreenTimes;
use App\Modules\Player\Services\PlayerScreenTimesService;
use Doctrine\DBAL\Exception;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Flash\Messages;

/**
 * The table of the week with the times when the screen of a player is on.
 */
readonly class ShowScreenTimesController
{
	public function __construct(
		private PlayerScreenTimesService $screenTimesService,
		private Translator $translator,
		private CsrfToken $csrfToken,
		private Messages $flash
	) {}

	/**
	 * @param array<string,string> $args
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws UserException
	 */
	public function show(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
	{
		$player = $this->screenTimesService->findPlayer((int) ($args['player_id'] ?? 0));
		if ($player === null)
			return $this->refuse($response);

		$title    = $this->translate('screen_times') . ': ' . $player['player_name'];
		$weekdays = $this->translator->translateArrayForOptions('weekday_selects', 'main');
		$days     = [];
		foreach (array_values(Parameters::WEEKDAYS) as $day => $key)
			$days[] = ['DAY' => $day, 'LANG_DAY' => $weekdays[$key] ?? '', 'LANG_COPY_DAY' => $this->translate('screen_times_copy_day'), 'LANG_CLEAR_DAY' => $this->translate('screen_times_clear_day')];

		return new PageResponse([
			'main_layout' => [
				'LANG_PAGE_TITLE' => $title,
				'additional_css'  => ['/css/player/screen-times.css'],
				'footer_modules'  => ['/js/player/screen-times/init.js']
			],
			'this_layout' => [
				'template' => 'player/screen_times',
				'data'     => [
					'LANG_PAGE_HEADER' => $title,
					'CSRF_TOKEN'       => $this->csrfToken->getToken(),
					'PLAYER_ID'        => $player['player_id'],
					'no_playlist'      => $player['has_playlist'] ? [] : [['LANG_NO_PLAYLIST' => $this->translate('screen_times_no_playlist')]],
					'SCREEN_TIMES'     => json_encode($player['screen_times']->toArray(), JSON_THROW_ON_ERROR),
					'ACTIVE_CHECKED'   => $player['screen_times']->isEmpty() ? '' : 'checked',
					'day'              => $days,
					'hour'             => array_map(static fn(int $hour): array => ['HOUR' => sprintf('%02d:00', $hour)], range(0, 23)),
					'LANG_ACTIVATE'    => $this->translate('screen_times_activate'),
					'LANG_USAGE'       => $this->translate('screen_times_usage'),
					'LANG_COPY'        => $this->translate('screen_times_copy'),
					'LANG_REMOVE'      => $this->translator->translate('remove', 'main'),
					'LANG_SAVE'        => $this->translator->translate('save', 'main')
				]
			]
		]);
	}

	/**
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws UserException
	 */
	public function store(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		$input       = RequestInput::of($request->getParsedBody());
		$playerId    = $input->id('player_id');
		$isActive    = $input->text('active') === '1';
		$screenTimes = $isActive ? ScreenTimes::fromJson($input->text('screen_times')) : null;

		// without any time the screen would stay off for ever
		if ($isActive && ($screenTimes === null || $screenTimes->isEmpty()))
			$this->flash->addMessage('error', $this->translate('screen_times_invalid'));
		elseif ($this->screenTimesService->save($playerId, $screenTimes))
			$this->flash->addMessage('success', $this->translate('screen_times_saved'));
		else
			return $this->refuse($response);

		return $response->withHeader('Location', '/player/screen-times/' . $playerId)->withStatus(302);
	}

	private function refuse(ResponseInterface $response): ResponseInterface
	{
		$this->flash->addMessage('error', 'Player ID not accessible.');

		return $response->withHeader('Location', '/player')->withStatus(302);
	}

	/**
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	private function translate(string $key): string
	{
		return $this->translator->translate($key, 'player');
	}
}
