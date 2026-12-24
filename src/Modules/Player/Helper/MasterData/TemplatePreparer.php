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
use App\Framework\Localization\Translate\Translator;
use App\Framework\Utils\Forms\FormTemplatePreparer;

class TemplatePreparer
{
	public function __construct(private readonly Translator $translator,
								private readonly FormTemplatePreparer $formTemplatePreparer)
	{}

	/**
	 * @param array<string,mixed> $dataSections
	 * @return array<string,mixed>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public function prepare(string $playerName, array $dataSections): array
	{
		$dataSections['title']             = $this->translator->translate('master_data', 'player').': '.$playerName;
		$dataSections['additional_css']    = ['/css/player/edit.css'];
		$dataSections['footer_modules']    = ['/js/player/master-data/init.js'];
		$dataSections['template_name']     = 'player/master_data';
		$dataSections['form_action']       = '/player/master-data';
		$dataSections['save_button_label'] = $this->translator->translate('save', 'main');

		$template = $this->formTemplatePreparer->prepareUITemplate($dataSections);

		$template['this_layout']['data'] += [
			'LANG_COPY_FROM_PLAYER'   => $this->translator->translate('copy_from_player', 'player'),
			'LANG_COPY_OWNER'         => $this->translator->translate('copy_owner', 'player'),
			'LANG_COPY_LOCATION'      => $this->translator->translate('copy_location', 'player'),
			'LANG_MASTER_DATA_COPIED' => $this->translator->translate('master_data_copied', 'player'),
			'sections'                => $this->splitIntoSections($dataSections['visible'])
		];

		return $template;
	}

	/**
	 * @param list<array<string,string>> $elements
	 * @return list<array{LANG_SECTION: string, section_element: list<array<string,string>>}>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	private function splitIntoSections(array $elements): array
	{
		$isLocation = static fn(array $element): bool => str_starts_with($element['HTML_ELEMENT_ID'], 'location_');

		return [
			[
				'LANG_SECTION'    => $this->translator->translate('owner', 'main'),
				'section_element' => array_values(array_filter($elements, static fn(array $element): bool => !$isLocation($element)))
			],
			[
				'LANG_SECTION'    => $this->translator->translate('location', 'player'),
				'section_element' => array_values(array_filter($elements, $isLocation))
			]
		];
	}
}
