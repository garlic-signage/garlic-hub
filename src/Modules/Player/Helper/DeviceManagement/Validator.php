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

use App\Framework\Exceptions\CoreException;
use App\Framework\Exceptions\FrameworkException;
use App\Framework\Exceptions\ModuleException;
use App\Framework\Localization\Translate\Translator;
use App\Framework\Validation\BaseValidator;

class Validator extends BaseValidator
{
	/** seconds */
	public const int MIN_REFRESH = 60;
	public const int MAX_REFRESH = 86400;

	public function __construct(Translator $translator, private readonly Parameters $parameters)
	{
		parent::__construct($translator);
	}

	/**
	 * @return string[]
	 * @throws CoreException
	 * @throws FrameworkException
	 * @throws ModuleException
	 */
	public function validateUserInput(): array
	{
		$errors = [];

		$contentUrl = $this->text(Parameters::PARAMETER_CONTENT_URL);
		if ($contentUrl !== '' && !$this->isContentUrl($contentUrl))
			$errors[] = $this->translator->translate('invalid_content_url', 'player');

		if (!$this->isPercent($this->text(Parameters::PARAMETER_VOLUME)) || !$this->isPercent($this->text(Parameters::PARAMETER_BRIGHTNESS)))
			$errors[] = $this->translator->translate('invalid_percent', 'player');

		$days = (array) $this->parameters->getValueOfParameter(Parameters::PARAMETER_REBOOT_DAYS);
		if (!in_array($this->text(Parameters::PARAMETER_ROTATION), ['', ...Parameters::ROTATIONS], true)
			|| !in_array($this->text(Parameters::PARAMETER_STANDBY_MODE), ['', ...Parameters::STANDBY_MODES], true)
			|| array_diff($days, array_keys(Parameters::WEEKDAYS)) !== [])
			$errors[] = $this->translator->translate('invalid_selection', 'player');

		$time = $this->text(Parameters::PARAMETER_REBOOT_TIME);
		if (($time !== '' || $days !== []) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $time) !== 1)
			$errors[] = $this->translator->translate('invalid_reboot_time', 'player');

		return $errors;
	}

	/**
	 * @return string[]
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public function validateGeneral(string $playerName, string $refresh): array
	{
		$errors = [];

		if (!$this->isPlayerName($playerName))
			$errors[] = $this->translator->translate('invalid_player_name', 'player');

		if (preg_match('/^\d{1,5}$/D', $refresh) !== 1 || (int) $refresh < self::MIN_REFRESH || (int) $refresh > self::MAX_REFRESH)
			$errors[] = $this->translator->translate('invalid_refresh', 'player');

		return $errors;
	}

	/**
	 * @throws ModuleException
	 */
	private function text(string $name): string
	{
		return (string) $this->parameters->getValueOfParameter($name);
	}

	/**
	 * The player sends its name in brackets in the user agent: "(UUID:…; NAME:…) garlic-…". A name which closes them
	 * would make the rest of the agent unreadable, the hub would not know the player any more.
	 */
	private function isPlayerName(string $name): bool
	{
		return $name !== '' && mb_strlen($name) <= 100 && !str_contains($name, ') ') && preg_match('/[\x00-\x1F]/', $name) !== 1;
	}

	/**
	 * Unlike the address of the API it may have a query, e.g. the owner of new players.
	 */
	private function isContentUrl(string $url): bool
	{
		if (strlen($url) > 2000 || preg_match('/[\x00-\x20\x7F]/', $url) === 1)
			return false;

		$parts = parse_url($url);

		return $parts !== false && in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) && ($parts['host'] ?? '') !== '';
	}

	private function isPercent(string $value): bool
	{
		return $value === '' || (preg_match('/^\d{1,3}$/D', $value) === 1 && (int) $value <= 100);
	}
}
