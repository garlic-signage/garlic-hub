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

use App\Framework\Exceptions\CoreException;
use App\Framework\Exceptions\FrameworkException;
use App\Framework\Utils\FormParameters\BaseEditParameters;
use App\Framework\Utils\FormParameters\BaseParameters;

class SettingsFormBuilder
{
	public function __construct(private readonly Parameters $parameters,
								private readonly FormElementsCreator $formElementsCreator)
	{}

	/**
	 * @param array<string,mixed> $player
	 * @return array<string,mixed>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public function buildForm(array $player): array
	{
		$form = [];
		$form[Parameters::PARAMETER_OWNER_COMPANY] = $this->formElementsCreator->createTextField(
			Parameters::PARAMETER_OWNER_COMPANY, (string) ($player[Parameters::PARAMETER_OWNER_COMPANY] ?? '')
		);

		if ($this->parameters->hasParameter(BaseParameters::PARAMETER_UID))
			$form[BaseParameters::PARAMETER_UID] = $this->formElementsCreator->createUIDField((int) $player['UID'], (string) ($player['username'] ?? ''));

		foreach ([Parameters::PARAMETER_OWNER_NAME, Parameters::PARAMETER_OWNER_PHONE, Parameters::PARAMETER_OWNER_FAX, Parameters::PARAMETER_OWNER_MOBILE] as $name)
			$form[$name] = $this->formElementsCreator->createTextField($name, (string) ($player[$name] ?? ''));

		$form[Parameters::PARAMETER_OWNER_EMAIL] = $this->formElementsCreator->createEmailField(
			Parameters::PARAMETER_OWNER_EMAIL, (string) ($player[Parameters::PARAMETER_OWNER_EMAIL] ?? '')
		);

		foreach ([Parameters::PARAMETER_LOCATION_NAME, Parameters::PARAMETER_LOCATION_STREET, Parameters::PARAMETER_LOCATION_COUNTRY, Parameters::PARAMETER_LOCATION_ZIP, Parameters::PARAMETER_LOCATION_CITY] as $name)
			$form[$name] = $this->formElementsCreator->createTextField($name, (string) ($player[$name] ?? ''));

		$form[Parameters::PARAMETER_LOCATION_DESCRIPTION] = $this->formElementsCreator->createDescriptionField(
			(string) ($player[Parameters::PARAMETER_LOCATION_DESCRIPTION] ?? '')
		);

		foreach ([Parameters::PARAMETER_LOCATION_LONGITUDE => 180, Parameters::PARAMETER_LOCATION_LATITUDE => 90] as $name => $max)
			$form[$name] = $this->formElementsCreator->createCoordinateField($name, (string) ($player[$name] ?? ''), $max);

		$form['player_id'] = $this->formElementsCreator->createHiddenPlayerIdField((int) $player['player_id']);
		$form[BaseEditParameters::PARAMETER_CSRF_TOKEN] = $this->formElementsCreator->createCSRFTokenField();

		return $this->formElementsCreator->prepareForm($form);
	}
}
