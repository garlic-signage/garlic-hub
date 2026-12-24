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

namespace App\Modules\Player\Helper\Remote;

use App\Framework\Http\Session;
use App\Framework\Utils\FormParameters\BaseEditParameters;
use App\Framework\Utils\FormParameters\ScalarType;
use App\Framework\Validation\Sanitizer;

/**
 * The configuration which the hub sends to a player. The numbers are texts: an empty field is not 0, it leaves the
 * value of the player as it is.
 */
class Parameters extends BaseEditParameters
{
	public const string PARAMETER_PLAYER_NAME  = 'player_name';
	public const string PARAMETER_CONTENT_URL  = 'content_url';
	public const string PARAMETER_VOLUME       = 'volume';
	public const string PARAMETER_BRIGHTNESS   = 'brightness';
	public const string PARAMETER_ROTATION     = 'rotation';
	public const string PARAMETER_STANDBY_MODE = 'standby_mode';
	public const string PARAMETER_REBOOT_TIME  = 'reboot_time';
	public const string PARAMETER_REBOOT_DAYS  = 'reboot_days';

	public const array ROTATIONS     = ['0', '90', '180', '270'];
	public const array STANDBY_MODES = ['no_standby', 'partially', 'deep'];
	/** the names the player knows, with their keys in the translated list of the weekdays */
	public const array WEEKDAYS      = ['monday' => 2, 'tuesday' => 3, 'wednesday' => 4, 'thursday' => 5, 'friday' => 6, 'saturday' => 7, 'sunday' => 1];

	/**
	 * @var array<string, array{scalar_type: ScalarType, default_value: mixed, parsed: bool}>
	 */
	protected array $moduleParameters = [
		self::PARAMETER_PLAYER_NAME  => ['scalar_type' => ScalarType::STRING, 'default_value' => '', 'parsed' => false],
		self::PARAMETER_CONTENT_URL  => ['scalar_type' => ScalarType::STRING, 'default_value' => '', 'parsed' => false],
		self::PARAMETER_VOLUME       => ['scalar_type' => ScalarType::STRING, 'default_value' => '', 'parsed' => false],
		self::PARAMETER_BRIGHTNESS   => ['scalar_type' => ScalarType::STRING, 'default_value' => '', 'parsed' => false],
		self::PARAMETER_ROTATION     => ['scalar_type' => ScalarType::STRING, 'default_value' => '', 'parsed' => false],
		self::PARAMETER_STANDBY_MODE => ['scalar_type' => ScalarType::STRING, 'default_value' => '', 'parsed' => false],
		self::PARAMETER_REBOOT_TIME  => ['scalar_type' => ScalarType::STRING, 'default_value' => '', 'parsed' => false],
		self::PARAMETER_REBOOT_DAYS  => ['scalar_type' => ScalarType::STRING_ARRAY, 'default_value' => [], 'parsed' => false],
	];

	public function __construct(Sanitizer $sanitizer, Session $session)
	{
		parent::__construct('player', $sanitizer, $session);
		$this->currentParameters = array_merge($this->defaultParameters, $this->moduleParameters);
	}
}
