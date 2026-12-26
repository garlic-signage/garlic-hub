<?php
/*
 garlic-hub: Digital Signage Management Platform

 Copyright (C) 2025 Nikolaos Sagiadinos <garlic@saghiadinos.de>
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

namespace Tests\Integration\Modules\Mediapool\Controller;

use App\Framework\Config\Config;
use App\Framework\Config\IniConfigLoader;
use App\Framework\Middleware\SecurityHeadersMiddleware;
use App\Framework\Localization\Translate\Translator;
use App\Framework\TemplateEngine\MustacheAdapter;
use App\Framework\TemplateEngine\MustacheEngineFactory;
use App\Framework\TemplateEngine\PageResponse;
use App\Modules\Auth\UserSession;
use App\Modules\Mediapool\Contracts\MediaReportsInterface;
use App\Modules\Mediapool\Controller\ShowController;
use App\Modules\Mediapool\Services\MediaTaggingService;
use App\Modules\Mediapool\Services\NodesService;
use App\Shared\Llm\ImageGeneration;
use App\Shared\Llm\LlmTask;
use App\Shared\Llm\UserLlmService;
use App\Shared\Settings\SettingsService;
use PHPUnit\Framework\Attributes\Group;

/**
 * The page of the mediapool: the data of the controller and the template which shows them belong together.
 */
#[Group('acl')]
class ShowControllerTest extends ControllerTestCase
{
	private function show(?string $edition = null): PageResponse
	{
		$controller = $this->container->get(ShowController::class);
		if ($edition !== null)
		{
			$root       = (string) realpath(__DIR__ . '/../../../../..');
			$controller = new ShowController(
				$this->container->get(NodesService::class),
				$this->container->get(UserSession::class),
				$this->container->get(Translator::class),
				new Config(new IniConfigLoader($root . '/config/settings'), ['systemDir' => $root], ['APP_PLATFORM_EDITION' => $edition]),
				$this->container->get(MediaTaggingService::class),
				$this->container->get(ImageGeneration::class),
				$this->container->get(MediaReportsInterface::class)
			);
		}
		$response = $controller->show($this->request('GET'), $this->newResponse());
		static::assertInstanceOf(PageResponse::class, $response);

		return $response;
	}

	private function html(PageResponse $page): string
	{
		$adapter = new MustacheAdapter(new MustacheEngineFactory()->create(__DIR__ . '/../../../../../templates'));

		return $adapter->render($page->getTemplate(), $page->getTemplateData());
	}

	public function testThePageHasItsTemplateTitleAndScripts(): void
	{
		$this->actingAs(2);

		$page = $this->show();

		static::assertSame('mediapool/overview', $page->getTemplate());
		$layout = $page->getMainLayoutData();
		static::assertSame($this->container->get(Translator::class)->translate('mediapool', 'menu'), $layout['LANG_PAGE_TITLE']);
		static::assertContains('/css/mediapool/overview.css', $layout['additional_css']);
		static::assertSame(['/js/mediapool/init.js'], $layout['footer_modules']);
		static::assertContains('/js/external/glightbox.min.js', $layout['footer_scripts']);
		// the webcam and the screencast record with sound
		static::assertSame(SecurityHeadersMiddleware::PERMISSIONS_WITH_CAMERA, $page->getHeaderLine('Permissions-Policy'));
	}

	/**
	 * Every text of the page is translated: an empty text would be an empty button.
	 */
	public function testEveryTextOfThePageIsThere(): void
	{
		$this->actingAs(2);

		$texts = array_filter($this->show()->getTemplateData(), static fn(string $key): bool => str_starts_with($key, 'LANG_') && $key !== 'LANG_JS', ARRAY_FILTER_USE_KEY);

		static::assertGreaterThan(50, count($texts));
		foreach ($texts as $key => $text)
			static::assertNotSame('', $text, $key . ' is empty');
	}

	public function testOnlyTheAdminMayAddRootFolders(): void
	{
		$this->actingAs(2);
		$user = $this->show();
		$this->actingAs(1);
		$admin = $this->show();

		static::assertArrayNotHasKey('add_root_folder', $user->getTemplateData());
		static::assertArrayNotHasKey('LANG_ADD_ROOT_FOLDER', $user->getTemplateData());
		static::assertArrayHasKey('add_root_folder', $admin->getTemplateData());
		static::assertNotSame('', $admin->getTemplateData()['LANG_ADD_ROOT_FOLDER']);
		// the text is in the texts for the scripts for everybody, the link to add a root folder is only for the admin
		static::assertStringNotContainsString('id="addRootFolder"', $this->html($user));
		static::assertStringContainsString('id="addRootFolder"', $this->html($admin));
	}

	public function testTheTextsForTheScriptsAreValidJsonWhichCanNotLeaveTheScriptTag(): void
	{
		$this->actingAs(2);

		$json = $this->show()->getTemplateData()['LANG_JS'];

		static::assertIsArray(json_decode($json, true));
		static::assertEqualsCanonicalizing(['add_root_folder', 'add_sub_folder', 'edit_folder', 'start_record_video', 'stop_record_video', 'search_results', 'tag_folder_status', 'tag_folder_done', 'tag_folder_nothing', 'tag_folder_failed'], array_keys(json_decode($json, true)));
		static::assertStringNotContainsString('<', $json);
		static::assertStringNotContainsString('>', $json);
	}

	public function testTheEditionCoreHasNoChoiceOfTheVisibility(): void
	{
		$this->actingAs(2);

		static::assertArrayNotHasKey('folder_dialog_visibility', $this->show()->getTemplateData());
		static::assertArrayNotHasKey('folder_dialog_visibility', $this->show(Config::PLATFORM_EDITION_CORE)->getTemplateData());
	}

	public function testTheEditionEnterpriseOffersTheVisibilityInTheFolderDialog(): void
	{
		$this->actingAs(2);

		$dialog = $this->show(Config::PLATFORM_EDITION_ENTERPRISE)->getTemplateData()['folder_dialog_visibility'];

		static::assertNotSame('', $dialog['LANG_FOLDER_VISIBILITY']);
		static::assertNotSame([], $dialog['visibility_options']);
	}

	/**
	 * The tab of the uploader for an image of the AI is there when the user has an AI for images.
	 */
	public function testTheTabForAnImageOfTheAiNeedsAnAiForImages(): void
	{
		$this->actingAs(2);
		static::assertStringNotContainsString('id="aiImageTab"', $this->html($this->show()));

		$this->connection->executeStatement("INSERT INTO company_llm_tasks (company_id, task, mode) VALUES (1, ?, 'user_own')", [LlmTask::IMAGE_GENERATION]);
		$service = $this->container->get(UserLlmService::class);
		$service->saveConnection(2, 0, ['name' => 'Ollama', 'api_type' => 'openai', 'base_url' => 'http://localhost:11434/v1', 'api_key' => '']);
		$service->saveTasks(2, [LlmTask::IMAGE_GENERATION => ['connection_id' => $service->findConnections(2)[0]['connection_id'], 'model' => 'flux-schnell']]);

		$page = $this->show();
		$translator = $this->container->get(Translator::class);
		static::assertSame([
			'LANG_UPLOAD_AI_IMAGE'      => $translator->translate('upload_ai_image', 'mediapool'),
			'LANG_DESCRIBE_IMAGE'       => $translator->translate('describe_image', 'mediapool'),
			'LANG_NEGATIVE_PROMPT'      => $translator->translate('negative_prompt', 'mediapool'),
			'LANG_NEGATIVE_PROMPT_HINT' => $translator->translate('negative_prompt_hint', 'mediapool'),
			'LANG_IMAGE_FORMAT'         => $translator->translate('image_format', 'mediapool'),
			'LANG_GENERATE_IMAGE'       => $translator->translate('generate_image', 'mediapool'),
			'MAX_PROMPT_LENGTH'         => ImageGeneration::MAX_PROMPT_LENGTH,
			'image_formats'             => [
				['VALUE' => 'landscape', 'LANG_VALUE' => $translator->translate('image_format_landscape', 'mediapool')],
				['VALUE' => 'portrait', 'LANG_VALUE' => $translator->translate('image_format_portrait', 'mediapool')],
				['VALUE' => 'square', 'LANG_VALUE' => $translator->translate('image_format_square', 'mediapool')],
			]
		], $page->getTemplateData()['image_generation']);
		$html = $this->html($page);
		static::assertStringContainsString('id="aiImageTab"', $html);
		static::assertStringContainsString('data-tab="aiImageTab"', $html);
	}

	/**
	 * The filter of the kind of media offers the values which the list and the search of the media understand.
	 */
	public function testTheFilterOfTheKindOfMediaOffersTheKindsOfTheEndpoints(): void
	{
		$this->actingAs(2);
		$page = $this->show();

		$options = $page->getTemplateData()['media_type_filter'];
		static::assertSame(['', 'images', 'videos', 'audios', 'documents'], array_column($options, 'VALUE'));
		foreach ($options as $option)
			static::assertNotSame('', $option['LANG_VALUE']);
		static::assertStringContainsString('<option value="videos">', $this->html($page));
	}

	/**
	 * The menu item of a medium for the tagging is there when the user has an AI for it.
	 */
	public function testTheSuggestionOfTagsNeedsAnAiForTheTask(): void
	{
		$this->actingAs(2);
		$withoutAi = $this->html($this->show());
		static::assertStringNotContainsString('id="suggestTags"', $withoutAi);
		static::assertStringNotContainsString('id="tag_node"', $withoutAi);
		static::assertStringNotContainsString('id="folderTaggingDialog"', $withoutAi);

		$this->connection->executeStatement("INSERT INTO company_llm_tasks (company_id, task, mode) VALUES (1, ?, 'user_own')", [LlmTask::IMAGE_TAGGING]);
		$service = $this->container->get(UserLlmService::class);
		$service->saveConnection(2, 0, ['name' => 'Ollama', 'api_type' => 'openai', 'base_url' => 'http://localhost:11434/v1', 'api_key' => '']);
		$service->saveTasks(2, [LlmTask::IMAGE_TAGGING => ['connection_id' => $service->findConnections(2)[0]['connection_id'], 'model' => 'gemma3']]);

		$page = $this->show();
		$translator = $this->container->get(Translator::class);
		static::assertSame([
			'LANG_SUGGEST_TAGS' => $translator->translate('suggest_tags', 'mediapool'),
			'LANG_TAG_FOLDER'   => $translator->translate('tag_folder', 'mediapool'),
			'LANG_TAG_AFTER_UPLOAD' => $translator->translate('tag_after_upload', 'mediapool')
		], $page->getTemplateData()['media_tagging']);
		static::assertStringContainsString('id="tagAfterUpload"', $this->html($page));
		$html = $this->html($page);
		static::assertStringContainsString('id="suggestTags"', $html);
		static::assertStringContainsString('id="tag_node"', $html);
		static::assertStringContainsString('id="folderTaggingDialog"', $html);
	}

	public function testThePageIsRenderedWithTheTextsOfTheController(): void
	{
		$this->actingAs(2);
		$page = $this->show();

		$html = $this->html($page);

		static::assertStringContainsString($page->getTemplateData()['LANG_START_UPLOAD'], $html);
		static::assertStringContainsString($page->getTemplateData()['LANG_UPLOAD_LOCAL_FILES'], $html);
	}

	/**
	 * Every text of the page belongs to its key: a text under the wrong key or a lost key is a wrong or empty button.
	 */
	public function testEveryTextOfThePageHasItsTranslation(): void
	{
		$this->actingAs(2);
		$translator = $this->container->get(Translator::class);
		$expected   = [];
		foreach ([
			'LANG_DRAG_AND_DROP' => ['drag_and_drop', 'mediapool'],
			'LANG_INSERT_FILES_HERE' => ['insert_files_here', 'mediapool'],
			'LANG_START_UPLOAD' => ['start_upload', 'mediapool'],
			'LANG_SAVE' => ['save', 'main'],
			'LANG_CANCEL' => ['cancel', 'main'],
			'LANG_CLOSE' => ['close', 'main'],
			'LANG_FOLDER_NAME' => ['name', 'main'],
			'LANG_EDIT' => ['edit', 'main'],
			'LANG_CLONE' => ['clone', 'main'],
			'LANG_DOWNLOAD' => ['download', 'main'],
			'LANG_ADD_SUB_FOLDER' => ['add_sub_folder', 'mediapool'],
			'LANG_EDIT_FOLDER' => ['edit_folder', 'mediapool'],
			'LANG_REMOVE' => ['remove', 'main'],
			'LANG_SHARE' => ['share_unit', 'users'],
			'LANG_INFORMATION' => ['information', 'main'],
			'LANG_OWNER' => ['owner', 'main'],
			'LANG_UPLOADER' => ['uploader', 'mediapool'],
			'LANG_FILENAME' => ['filename', 'mediapool'],
			'LANG_DESCRIPTION' => ['description', 'mediapool'],
			'LANG_TAGS' => ['tags', 'mediapool'],
			'LANG_SEARCH_MEDIA' => ['search_media', 'mediapool'],
			'LANG_MEDIA_TYPE' => ['media_type', 'mediapool'],
			'LANG_TAGS_HINT' => ['tags_hint', 'mediapool'],
			'LANG_MIMETYPE' => ['mimetype', 'mediapool'],
			'LANG_FILESIZE' => ['filesize', 'mediapool'],
			'LANG_DIMENSIONS' => ['dimensions', 'mediapool'],
			'LANG_MEDIA_DURATION' => ['media_duration', 'mediapool'],
			'LANG_ENTER_FILE_URL' => ['enter_file_url', 'mediapool'],
			'LANG_DETECT_CAMERAS' => ['detect_cameras', 'mediapool'],
			'LANG_RECORD_CAMERA' => ['record_camera', 'mediapool'],
			'LANG_SELECT_CAMERA' => ['select_camera', 'mediapool'],
			'LANG_ACTIVATE_CAMERA' => ['activate_camera', 'mediapool'],
			'LANG_CAPTURE_PHOTO' => ['capture_photo', 'mediapool'],
			'LANG_START_RECORD_VIDEO' => ['start_record_video', 'mediapool'],
			'LANG_STOP_RECORD_VIDEO' => ['stop_record_video', 'mediapool'],
			'LANG_RECORD_YOUR_SCREEN' => ['record_your_screen', 'mediapool'],
			'LANG_ACTIVATE_SCREENCAST' => ['activate_screencast', 'mediapool'],
			'LANG_SEARCH_STOCK_MEDIA' => ['search_stock_media', 'mediapool'],
			'LANG_ENTER_SEARCH_TERM' => ['enter_search_term', 'mediapool'],
			'LANG_ENTER_API_TOKEN' => ['enter_api_token', 'mediapool'],
			'LANG_SEARCH' => ['search', 'main'],
			'LANG_MARK_FOR_DOWNLOAD' => ['mark_for_download', 'mediapool'],
			'LANG_DOWNLOAD_MARKED' => ['download_marked', 'mediapool'],
			'LANG_UPLOAD_LOCAL_FILES' => ['upload_local_files', 'mediapool'],
			'LANG_UPLOAD_EXTERNAL_FILES' => ['upload_external_files', 'mediapool'],
			'LANG_UPLOAD_CAMERA' => ['upload_camera', 'mediapool'],
			'LANG_UPLOAD_SCREENCAST' => ['upload_screencast', 'mediapool'],
			'LANG_UPLOAD_STOCK_LIBRARIES' => ['upload_stock_libraries', 'mediapool'],
			'LANG_UPLOADED_AT' => ['uploaded_at', 'mediapool'],
			'LANG_MEDIA_ORIGIN' => ['media_origin', 'mediapool'],
			'LANG_PAGE_URL' => ['page_url', 'mediapool'],
			'LANG_STOCK_DESCRIPTION' => ['stock_description', 'mediapool'],
			'LANG_STOCK_USERNAME' => ['stock_username', 'mediapool'],
			'LANG_STOCK_REALNAME' => ['stock_realname', 'mediapool'],
			'LANG_STOCK_USER_URL' => ['stock_user_url', 'mediapool'],
			'LANG_CONFIGURATION' => ['configuration', 'main'],
			'LANG_IMAGES_SEARCH' => ['images_search', 'mediapool'],
			'LANG_VIDEOS_SEARCH' => ['videos_search', 'mediapool'],
			'LANG_UPLOAD_STREAM_URL' => ['upload_stream_url', 'mediapool'],
			'LANG_UPLOAD_STREAM_NAME' => ['upload_stream_name', 'mediapool'],
			'LANG_UPLOAD_STREAM_ENTER_STREAM_URL' => ['upload_stream_enter_stream_url', 'mediapool'],
			'LANG_UPLOAD_STREAM_USE_AUTH' => ['upload_stream_use_auth', 'mediapool'],
			'LANG_UPLOAD_STREAM_USERNAME' => ['upload_stream_username', 'mediapool'],
			'LANG_UPLOAD_STREAM_PASSWORD' => ['upload_stream_password', 'mediapool'],
			'LANG_UPLOAD_STREAM_URL_HELPER' => ['upload_stream_url_helper', 'mediapool'],
			'LANG_UPLOAD_STREAM_NAME_HELPER' => ['upload_stream_name_helper', 'mediapool'],
			'LANG_UPLOAD_STREAM_AUTHENTICATION_LABEL' => ['upload_stream_authentication_label', 'mediapool'],
			'LANG_UPLOAD_STREAM_CREDENTIALS_HINT' => ['upload_stream_credentials_hint', 'mediapool'],
		] as $key => [$text, $module])
			$expected[$key] = $translator->translate($text, $module);

		$data  = $this->show()->getTemplateData();
		$texts = array_filter($data, static fn(int|string $key): bool => is_string($key) && str_starts_with($key, 'LANG_') && $key !== 'LANG_JS', ARRAY_FILTER_USE_KEY);

		ksort($expected);
		ksort($texts);
		static::assertSame($expected, $texts);
		// no text slipped in without a key
		static::assertSame([], array_filter(array_keys($data), is_int(...)));
	}

	public function testTheStylesAndScriptsOfThePage(): void
	{
		$this->actingAs(2);

		$layout = $this->show()->getMainLayoutData();

		static::assertSame([
			'/css/external/bootstrap-icons.min.css',
			'/css/external/wunderbaum.css',
			'/css/external/glightbox.min.css',
			'/css/mediapool/overview.css',
			'/css/mediapool/media-list.css',
			'/css/mediapool/uploads.css'
		], $layout['additional_css']);
		static::assertSame(['/js/external/glightbox.min.js', '/js/external/jszip.min.js'], $layout['footer_scripts']);
	}

	public function testTheAdminGetsTheTextToAddARootFolder(): void
	{
		$this->actingAs(1);
		$text = $this->container->get(Translator::class)->translate('add_root_folder', 'mediapool');

		$data = $this->show()->getTemplateData();

		static::assertSame(['LANG_ADD_ROOT_FOLDER' => $text], $data['add_root_folder']);
		static::assertSame($text, $data['LANG_ADD_ROOT_FOLDER']);
	}

	public function testEveryKindOfMediaHasItsText(): void
	{
		$this->actingAs(2);
		$translator = $this->container->get(Translator::class);

		$options = $this->show()->getTemplateData()['media_type_filter'];

		static::assertSame([
			['VALUE' => '', 'LANG_VALUE' => $translator->translate('media_type_all', 'mediapool')],
			['VALUE' => 'images', 'LANG_VALUE' => $translator->translate('media_type_images', 'mediapool')],
			['VALUE' => 'videos', 'LANG_VALUE' => $translator->translate('media_type_videos', 'mediapool')],
			['VALUE' => 'audios', 'LANG_VALUE' => $translator->translate('media_type_audios', 'mediapool')],
			['VALUE' => 'documents', 'LANG_VALUE' => $translator->translate('media_type_documents', 'mediapool')],
		], $options);
	}

	public function testTheVisibilityOfTheEditionEnterpriseHasItsTextAndOptions(): void
	{
		$this->actingAs(2);
		$translator = $this->container->get(Translator::class);

		$dialog = $this->show(Config::PLATFORM_EDITION_ENTERPRISE)->getTemplateData()['folder_dialog_visibility'];

		static::assertSame([
			'LANG_FOLDER_VISIBILITY' => $translator->translate('visibility', 'main'),
			'visibility_options'     => $translator->translateArrayForOptions('visibility_selects', 'main')
		], $dialog);
	}

	public function testWhileTheReportsAreOffTheyAreNotInTheMenu(): void
	{
		$this->actingAs(1);
		static::assertArrayNotHasKey('media_reports', $this->show()->getTemplateData());
	}

	public function testTheReportsAreInTheMenuOfAMedium(): void
	{
		$this->actingAs(1);
		$this->container->get(SettingsService::class)->save(1, 'player', ['Reports.enabled' => '1', 'Reports.server' => 'internal']);
		static::assertStringContainsString('id="mediaReports"', $this->html($this->show()));
	}
}
