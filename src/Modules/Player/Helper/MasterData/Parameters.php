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

namespace App\Modules\Player\Helper\MasterData;

use App\Framework\Http\Session;
use App\Framework\Utils\FormParameters\BaseEditParameters;
use App\Framework\Utils\FormParameters\ScalarType;
use App\Framework\Validation\Sanitizer;

/**
 * The master data of a player: where it is. The owner is added for the admins only.
 */
class Parameters extends BaseEditParameters
{
	public const string PARAMETER_LOCATION_DESCRIPTION = 'location_description';
	public const string PARAMETER_LOCATION_STREET      = 'location_street';
	public const string PARAMETER_LOCATION_COUNTRY     = 'location_country';
	public const string PARAMETER_LOCATION_ZIP         = 'location_zip';
	public const string PARAMETER_LOCATION_CITY        = 'location_city';
	public const string PARAMETER_LOCATION_LONGITUDE   = 'location_longitude';
	public const string PARAMETER_LOCATION_LATITUDE    = 'location_latitude';

	/**
	 * The coordinates are texts: an empty field is no coordinate and not 0.
	 *
	 * @var array<string, array{scalar_type: ScalarType, default_value: mixed, parsed: bool}>
	 */
	protected array $moduleParameters = [
		self::PARAMETER_LOCATION_DESCRIPTION => ['scalar_type' => ScalarType::STRING, 'default_value' => '', 'parsed' => false],
		self::PARAMETER_LOCATION_STREET      => ['scalar_type' => ScalarType::STRING, 'default_value' => '', 'parsed' => false],
		self::PARAMETER_LOCATION_COUNTRY     => ['scalar_type' => ScalarType::STRING, 'default_value' => '', 'parsed' => false],
		self::PARAMETER_LOCATION_ZIP         => ['scalar_type' => ScalarType::STRING, 'default_value' => '', 'parsed' => false],
		self::PARAMETER_LOCATION_CITY        => ['scalar_type' => ScalarType::STRING, 'default_value' => '', 'parsed' => false],
		self::PARAMETER_LOCATION_LONGITUDE   => ['scalar_type' => ScalarType::STRING, 'default_value' => '', 'parsed' => false],
		self::PARAMETER_LOCATION_LATITUDE    => ['scalar_type' => ScalarType::STRING, 'default_value' => '', 'parsed' => false],
	];

	public function __construct(Sanitizer $sanitizer, Session $session)
	{
		parent::__construct('player', $sanitizer, $session);
		$this->currentParameters = array_merge($this->defaultParameters, $this->moduleParameters);
	}
}
