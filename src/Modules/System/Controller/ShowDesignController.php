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

namespace App\Modules\System\Controller;

use App\Framework\Controller\RequestInput;
use App\Framework\Exceptions\CoreException;
use App\Framework\Exceptions\FrameworkException;
use App\Framework\Exceptions\TranslatableModuleException;
use App\Framework\Localization\Translate\Translator;
use App\Framework\Security\CsrfToken;
use App\Framework\TemplateEngine\PageResponse;
use App\Modules\Auth\UserSession;
use App\Modules\System\Services\AclValidator;
use App\Shared\Branding\BrandingService;
use App\Shared\Branding\PlaceholderImage;
use Doctrine\DBAL\Exception;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Flash\Messages;

/**
 * Product name, colors, logo, favicon and the pictures of the players, for the module admin of system.
 */
readonly class ShowDesignController
{
	private const string MODULE_NAME = 'system';

	public function __construct(
		private BrandingService $brandingService,
		private AclValidator $aclValidator,
		private UserSession $userSession,
		private Translator $translator,
		private CsrfToken $csrfToken,
		private Messages $flash
	) {}

	/**
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 */
	public function show(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		if (!$this->aclValidator->isModuleAdmin($this->userSession->getUID()))
			return $this->leave($response);

		$settings = $this->brandingService->findSettings();
		$colors   = [];
		foreach ($settings['colors'] as $name => $color)
			$colors[] = ['NAME' => $name, 'VALUE' => $color['value'], 'DEFAULT' => $color['default'], 'LANG_LABEL' => $this->translate('design_' . $name), 'LANG_USAGE' => $this->translate('design_' . $name . '_usage')];

		$images = ['pages' => [], 'players' => []];
		foreach ($settings['images'] as $name => $image)
			$images[in_array($name, ['logo', 'favicon'], true) ? 'pages' : 'players'][] = [
				'NAME'        => $name,
				'VALUE'       => $image['changed'] ? BrandingService::KEEP_IMAGE : '',
				'URL'         => $image['url'],
				'DEFAULT_URL' => $image['default'],
				'LANG_LABEL'  => $this->translate('design_' . $name),
				'LANG_CHOOSE' => $this->translator->translate('choose_from_mediapool', 'player'),
				'LANG_REMOVE' => $this->translator->translate('remove', 'main')
			];

		$title = $this->translate('design');

		return new PageResponse([
			'main_layout' => [
				'LANG_PAGE_TITLE' => $title,
				'additional_css'  => ['/css/external/wunderbaum.css', '/css/mediapool/selector.css', '/css/system/design.css'],
				'footer_modules'  => ['/js/system/design/init.js']
			],
			'this_layout' => [
				'template' => 'system/design',
				'data'     => [
					'LANG_PAGE_HEADER'  => $title,
					'CSRF_TOKEN'        => $this->csrfToken->getToken(),
					'PRODUCT_NAME'      => $settings['product_name'],
					'DEFAULT_NAME'      => $settings['default_name'],
					'LANG_PRODUCT_NAME' => $this->translate('design_product_name'),
					'colors'            => $colors,
					'images'            => $images['pages'],
					'player_images'     => $images['players'],
					'positions'         => $this->options(PlaceholderImage::POSITIONS, 'design_position_', $settings['text_position']),
					'alignments'        => $this->options(PlaceholderImage::ALIGNMENTS, 'design_align_', $settings['text_align']),
					'ID_CHECKED'        => $settings['show_player_id'] ? 'checked' : '',
					'TEXT_COLOR'        => $settings['text_color'],
					'LANG_PLAYER_IMAGES' => $this->translate('design_player_images'),
					'LANG_SHOW_PLAYER_ID' => $this->translate('design_show_player_id'),
					'LANG_TEXT_POSITION' => $this->translate('design_text_position'),
					'LANG_TEXT_COLOR'   => $this->translate('design_text_color'),
					'LANG_COLORS'       => $this->translate('design_colors'),
					'LANG_IMAGES'       => $this->translate('design_images'),
					'LANG_RESET_COLORS' => $this->translate('design_reset_colors'),
					'LANG_SAVE'         => $this->translator->translate('save', 'main'),
					'LANG_APPLY'        => $this->translator->translate('apply', 'main'),
					'LANG_CANCEL'       => $this->translator->translate('cancel', 'main'),
					'LANG_CLOSE'        => $this->translator->translate('close', 'main')
				]
			]
		]);
	}

	/**
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 */
	public function store(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		$UID = $this->userSession->getUID();
		if (!$this->aclValidator->isModuleAdmin($UID))
			return $this->leave($response);

		$values = RequestInput::of($request->getParsedBody())->texts(['product_name', 'accent_color', 'secondary_color', 'link_color', 'logo', 'favicon', 'unreleased', 'no_playlist', 'show_player_id', 'text_position', 'text_align', 'text_color']);
		try
		{
			$this->brandingService->save($UID, $values);
			$this->flash->addMessage('success', $this->translate('design_saved'));
		}
		catch (TranslatableModuleException $e)
		{
			$this->flash->addMessage('error', $this->translator->translateException($e));
		}
		catch (CoreException $e)
		{
			// e.g. public/var is not writable
			$this->flash->addMessage('error', $this->translator->translate('settings_not_saved', self::MODULE_NAME, ['{reason}' => $e->getMessage()]));
		}

		return $response->withHeader('Location', '/system/design')->withStatus(302);
	}

	/**
	 * @param list<string> $options
	 * @return list<array{OPTION:string, LANG_OPTION:string, SELECTED:string}>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	private function options(array $options, string $key, string $selected): array
	{
		return array_map(fn(string $option): array => [
			'OPTION'      => $option,
			'LANG_OPTION' => $this->translate($key . $option),
			'SELECTED'    => $option === $selected ? 'selected' : ''
		], $options);
	}

	/**
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	private function leave(ResponseInterface $response): ResponseInterface
	{
		$this->flash->addMessage('error', $this->translate('settings_not_changeable'));
		return $response->withHeader('Location', '/')->withStatus(302);
	}

	/**
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	private function translate(string $key): string
	{
		return $this->translator->translate($key, self::MODULE_NAME);
	}
}
