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

use App\Modules\Playlists\Helper\TransitionOptions;
use App\Shared\Transitions\TransitionStore;
use App\Framework\Controller\JsonResponseHandler;
use App\Shared\Acl\AclHelper;
use App\Shared\Acl\AclGrantService;
use App\Shared\Acl\AclUnitProvider;
use App\Shared\Acl\TableUnitProvider;
use App\Shared\Audit\AuditLog;
use App\Shared\Versioning\UnitVersions;
use App\Framework\Config\Config;
use App\Framework\Validation\Sanitizer;
use App\Framework\Http\Session;
use App\Framework\Localization\Translate\Translator;
use App\Framework\Database\BaseRepositories\Transactions;
use App\Framework\Database\Datatable\DatatableQuery;
use App\Framework\Database\Datatable\FilterConditions;
use App\Framework\Media\MediaUrlSigner;
use App\Framework\Media\MimeTypeExtensionMapper;
use App\Framework\TemplateEngine\AdapterInterface;
use App\Framework\Utils\Datatable\BuildService;
use App\Framework\Utils\Datatable\DatatableTemplatePreparer;
use App\Framework\Utils\Datatable\PrepareService;
use App\Framework\Utils\Widget\ConfigXML;
use App\Modules\Auth\UserSession;
use App\Modules\Mediapool\Services\MediaService;
use App\Modules\Playlists\Collector\Builder\BuildHelper;
use App\Modules\Playlists\Collector\Builder\PlaylistBuilderFactory;
use App\Modules\Playlists\Collector\ContentReader;
use App\Modules\Playlists\Collector\ExternalContentReader;
use App\Modules\Playlists\Collector\SimplePlaylistStructureFactory;
use App\Modules\Playlists\Controller\ConditionalPlayController;
use App\Modules\Playlists\Controller\ExportController;
use App\Modules\Playlists\Controller\ItemsController;
use App\Modules\Playlists\Controller\ItemSettingsController;
use App\Modules\Playlists\Controller\PlaylistsController;
use App\Modules\Playlists\Controller\ShowComposeController;
use App\Modules\Playlists\Dashboard\PlaylistsDashboard;
use App\Modules\Playlists\Controller\ShowDatatableController;
use App\Modules\Playlists\Controller\TriggerController;
use App\Modules\Playlists\Controller\WidgetsController;
use App\Modules\Playlists\Helper\Compose\ItemPreviewResolver;
use App\Modules\Playlists\Helper\Compose\ItemThumbnailResolver;
use App\Modules\Playlists\Helper\Compose\RightsChecker;
use App\Modules\Playlists\Helper\Compose\MultizonePresets;
use App\Modules\Playlists\Helper\Compose\UiTemplatesPreparer;
use App\Modules\Playlists\Helper\ConditionalPlay\Orchestrator;
use App\Modules\Playlists\Helper\ConditionalPlay\ResponseBuilder;
use App\Modules\Playlists\Helper\ConditionalPlay\Schema;
use App\Modules\Playlists\Helper\ConditionalPlay\TemplatePreparer;
use App\Modules\Playlists\Helper\Datatable\DatatableBuilder;
use App\Modules\Playlists\Helper\Datatable\DatatablePreparer;
use App\Modules\Playlists\Helper\Datatable\PlaylistsFilterDefinition;
use App\Framework\Media\DeliveryUrlBuilder;
use App\Modules\Playlists\Helper\ExportSmil\items\ItemsFactory;
use App\Modules\Playlists\Helper\ExportSmil\LocalWriter;
use App\Modules\Playlists\Helper\ExportSmil\PlaylistContent;
use App\Modules\Playlists\Helper\Settings\Parameters;
use App\Modules\Playlists\Helper\Settings\Validator;
use App\Modules\Playlists\Helper\TemplateItemName;
use App\Modules\Playlists\Helper\Trigger\TriggerPreparer;
use App\Modules\Playlists\Helper\Widgets\ContentDataPreparer;
use App\Modules\Playlists\Repositories\ItemsRepository;
use App\Modules\Playlists\Repositories\PlaylistsRepository;
use App\Modules\Playlists\Services\AclValidator;
use App\Modules\Playlists\Services\ConditionalPlayService;
use App\Modules\Playlists\Services\ExportItemsLoader;
use App\Modules\Playlists\Services\PlaylistFillingService;
use App\Modules\Playlists\Services\ExportService;
use App\Modules\Playlists\Services\InsertItems\InsertItemFactory;
use App\Modules\Playlists\Services\ItemsService;
use App\Modules\Playlists\Services\ItemSettingsService;
use App\Modules\Playlists\Services\PlaylistMetricsCalculator;
use App\Modules\Playlists\Services\PlaylistFiles;
use App\Modules\Playlists\Services\PlaylistMetricsUpdater;
use App\Modules\Playlists\Services\PlaylistRelease;
use App\Modules\Playlists\Services\PlaylistsDatatableService;
use App\Modules\Playlists\Services\PlaylistsService;
use App\Modules\Playlists\Services\PlaylistVersionsService;
use App\Modules\Playlists\Contracts\PlaylistReportsInterface;
use App\Modules\Playlists\Contracts\PlaylistUsageFinderInterface;
use App\Modules\Playlists\Services\PlaylistTemplateUsageCounter;
use App\Modules\Playlists\Services\PlaylistUsageService;
use App\Modules\Templates\Contracts\TemplateUsageCounterInterface;
use App\Modules\Playlists\Services\TriggerService;
use App\Modules\Playlists\Services\WidgetsService;
use App\Modules\Templates\Helper\Composer\ExportImage;
use App\Modules\Templates\Services\TemplatesService;
use GuzzleHttp\Client;
use Psr\Container\ContainerInterface;
use Slim\Flash\Messages;
use App\Shared\Acl\OwnerCell;
use App\Shared\User\UsersService;

$dependencies = [];

$dependencies[PlaylistsRepository::class] = DI\factory(function (ContainerInterface $container)
{
	return new PlaylistsRepository($container->get('SqlConnection'));
});
$dependencies[AclUnitProvider::class . '.playlists'] = DI\factory(function (ContainerInterface $container)
{
	return new TableUnitProvider($container->get('SqlConnection'), $container->get(PlaylistsRepository::class), 'playlist_name');
});
$dependencies[TemplateUsageCounterInterface::class] = DI\factory(function (ContainerInterface $container)
{
	return new PlaylistTemplateUsageCounter($container->get(ItemsRepository::class));
});
$dependencies[ItemsRepository::class] = DI\factory(function (ContainerInterface $container)
{
	return new ItemsRepository($container->get('SqlConnection'));
});
$dependencies[AclValidator::class] = DI\factory(function (ContainerInterface $container)
{
	return new AclValidator($container->get(AclHelper::class));
});
$dependencies[PlaylistsService::class] = DI\factory(function (ContainerInterface $container)
{
	return new PlaylistsService(
		$container->get(PlaylistsRepository::class),
		$container->get(PlaylistMetricsCalculator::class),
		$container->get(AclValidator::class),
		$container->get(UserSession::class),
		$container->get(AclGrantService::class),
		$container->get(UnitVersions::class),
		$container->get(AuditLog::class),
		$container->get(Transactions::class),
		$container->get(PlaylistFiles::class),
		$container->get('ModuleLogger')
	);
});
$dependencies[PlaylistFiles::class] = DI\factory(function (ContainerInterface $container)
{
	return new PlaylistFiles(
		$container->get(Config::class),
		$container->get('LocalFileSystem'),
		$container->get(ItemsRepository::class),
		$container->get(UnitVersions::class)
	);
});
$dependencies[PlaylistVersionsService::class] = DI\factory(function (ContainerInterface $container)
{
	return new PlaylistVersionsService(
		$container->get(PlaylistsService::class),
		$container->get(PlaylistsRepository::class),
		$container->get(ItemsRepository::class),
		$container->get(UnitVersions::class),
		$container->get(Transactions::class),
		$container->get(UserSession::class),
		$container->get(AuditLog::class)
	);
});
$dependencies[Parameters::class] = DI\factory(function (ContainerInterface $container)
{
	return new Parameters(
		$container->get(Sanitizer::class),
		$container->get(Session::class)
	);
});
$dependencies[Validator::class] = DI\factory(function (ContainerInterface $container)
{
	return new Validator(
		$container->get(Translator::class),
		$container->get(Parameters::class)
	);
});

// Datatable
$dependencies[PlaylistsDatatableService::class] = DI\factory(function (ContainerInterface $container)
{
	return new PlaylistsDatatableService(
		new PlaylistsFilterDefinition($container->get(FilterConditions::class)),
		$container->get(DatatableQuery::class),
		$container->get(\App\Modules\Playlists\Helper\Datatable\Parameters::class),
		$container->get(AclValidator::class),
		new PlaylistUsageService(
			$container->get(PlaylistUsageFinderInterface::class),
			$container->get(ItemsRepository::class)),
		$container->get(UserSession::class),
		$container->get('ModuleLogger')
	);
});
$dependencies[\App\Modules\Playlists\Helper\Datatable\Parameters::class] = DI\factory(function (ContainerInterface $container)
{
	return new \App\Modules\Playlists\Helper\Datatable\Parameters(
		$container->get(Sanitizer::class),
		$container->get(Session::class)
	);
});
$dependencies[DatatableBuilder::class] = DI\factory(function (ContainerInterface $container)
{
	return new DatatableBuilder(
		$container->get(BuildService::class),
		$container->get(\App\Modules\Playlists\Helper\Datatable\Parameters::class),
		$container->get(AclValidator::class),
		$container->get(Translator::class),
		$container->get(UsersService::class),
		$container->get(PlaylistRelease::class)
	);
});
$dependencies[DatatablePreparer::class] = DI\factory(function (ContainerInterface $container)
{
	return new DatatablePreparer(
		$container->get(PrepareService::class),
		$container->get(AclValidator::class),
		$container->get(\App\Modules\Playlists\Helper\Datatable\Parameters::class),
		$container->get(Translator::class),
		$container->get(OwnerCell::class)
	);
});
$dependencies[\App\Modules\Playlists\Helper\Datatable\Orchestrator::class] = DI\factory(function (ContainerInterface $container)
{
	return new \App\Modules\Playlists\Helper\Datatable\Orchestrator(
		$container->get(DatatableBuilder::class),
		$container->get(DatatablePreparer::class),
		$container->get(PlaylistsDatatableService::class),
		$container->get(UserSession::class)
	);
});

$dependencies[ShowDatatableController::class] = DI\factory(function (ContainerInterface $container)
{
	return new ShowDatatableController(
		$container->get(\App\Modules\Playlists\Helper\Datatable\Orchestrator::class),
		$container->get(DatatableTemplatePreparer::class)
	);
});
$dependencies[ShowComposeController::class] = DI\factory(function (ContainerInterface $container)
{
	return new ShowComposeController(
		$container->get(PlaylistsService::class),
		new UiTemplatesPreparer(
			$container->get(Translator::class),
			new RightsChecker(
				$container->get(Translator::class), $container->get(AclValidator::class)),
			$container->get(PlaylistRelease::class),
			new MultizonePresets($container->get(Config::class)->getPaths('configDir') . '/multizone_presets.json', new \App\Modules\Playlists\Helper\Playlists\ZonesSchema()),
			new TransitionOptions($container->get(Translator::class), $container->get(TransitionStore::class))
		),
		$container->get(Messages::class),
		$container->get(PlaylistFillingService::class)
	);
});
$dependencies[PlaylistsController::class] = DI\factory(function (ContainerInterface $container)
{
	return new PlaylistsController(
		new \App\Modules\Playlists\Helper\Playlists\Orchestrator(
			new \App\Modules\Playlists\Helper\Playlists\ResponseBuilder($container->get(JsonResponseHandler::class), $container->get(Translator::class)),
			$container->get(PlaylistsService::class),
			$container->get(PlaylistsDatatableService::class),
			$container->get(\App\Modules\Playlists\Helper\Datatable\Parameters::class),
			new \App\Modules\Playlists\Helper\Playlists\ZonesSchema(),
			$container->get(AclValidator::class),
			$container->get(AclGrantService::class),
			$container->get(UserSession::class),
			$container->get(PlaylistReportsInterface::class)
		)
	);
});

// Items
$dependencies[TemplateItemName::class] = DI\factory(function (ContainerInterface $container)
{
	return new TemplateItemName($container->get(Config::class)->getEnv('APP_SECRET'));
});
$dependencies[InsertItemFactory::class] = DI\factory(function (ContainerInterface $container)
{
	return new InsertItemFactory(
		$container->get(MediaService::class),
		$container->get(ItemsRepository::class),
		$container->get(Transactions::class),
		$container->get(PlaylistsService::class),
		$container->get(TemplatesService::class),
		$container->get(Config::class),
		$container->get('LocalFileSystem'),
		$container->get(MediaUrlSigner::class),
		$container->get(TemplateItemName::class),
		$container->get(PlaylistMetricsCalculator::class),
		$container->get(WidgetsService::class),
		$container->get(UserSession::class),
		$container->get('ModuleLogger')
	);
});
$dependencies[ItemsController::class] = DI\factory(function (ContainerInterface $container)
{
	return new ItemsController(
		new \App\Modules\Playlists\Helper\Items\Orchestrator(
			new \App\Modules\Playlists\Helper\Items\ResponseBuilder($container->get(JsonResponseHandler::class), $container->get(Translator::class)),
			$container->get(ItemsService::class),
			$container->get(InsertItemFactory::class)
		)
	);
});
$dependencies[PlaylistMetricsCalculator::class] = DI\factory(function (ContainerInterface $container)
{
	return 		new PlaylistMetricsCalculator(
		$container->get(ItemsRepository::class),
		$container->get(AclValidator::class),
		$container->get(Config::class),
		$container->get(UserSession::class)
	);
});
$dependencies[ItemThumbnailResolver::class] = DI\factory(fn(ContainerInterface $container) => new ItemThumbnailResolver(
	$container->get(Config::class),
	$container->get(MediaUrlSigner::class),
	$container->get(TemplateItemName::class)
));
$dependencies[ItemsService::class] = DI\factory(function (ContainerInterface $container)
{
	return new ItemsService(
		$container->get(ItemsRepository::class),
		$container->get(Transactions::class),
		$container->get(MediaService::class),
		$container->get(PlaylistsService::class),
		$container->get(PlaylistMetricsCalculator::class),
		$container->get(ItemThumbnailResolver::class),
		new ItemPreviewResolver($container->get(Config::class), $container->get(MediaUrlSigner::class)),
		$container->get('ModuleLogger')
	);
});
$dependencies[ExportService::class] = DI\factory(function (ContainerInterface $container)
{
	return new ExportService(
		$container->get(Config::class),
		$container->get(PlaylistsService::class),
		new ExportItemsLoader(
			$container->get(ItemsRepository::class),
			$container->get(PlaylistMetricsCalculator::class),
			$container->get(MediaService::class)
		),
		new PlaylistMetricsUpdater(
			$container->get(ItemsRepository::class),
			$container->get(PlaylistsService::class),
			$container->get(PlaylistMetricsCalculator::class),
			$container->get('ModuleLogger')
		),
		$container->get(Transactions::class),
		new LocalWriter($container->get(Config::class), $container->get('LocalFileSystem')),
		new PlaylistContent(
			new ItemsFactory($container->get(Config::class)),
			new DeliveryUrlBuilder($container->get(Config::class)->getConfigValue('url', 'mediapool', 'content_server')),
			$container->get(MimeTypeExtensionMapper::class),
			$container->get(TemplateItemName::class)
		),
		$container->get(TemplateItemName::class),
		$container->get(PlaylistVersionsService::class),
		$container->get(PlaylistRelease::class),
		$container->get('ModuleLogger')
	);
});
$dependencies[PlaylistRelease::class] = DI\factory(function (ContainerInterface $container)
{
	return new PlaylistRelease(
		$container->get(Config::class)->isSwitchOn('enabled', 'playlists', 'Release'),
		$container->get(PlaylistsService::class),
		$container->get(AclValidator::class),
		$container->get(UserSession::class)
	);
});
$dependencies[PlaylistsDashboard::class] = DI\factory(function (ContainerInterface $container)
{
	return new PlaylistsDashboard(
		$container->get(PlaylistsService::class),
		$container->get(PlaylistRelease::class),
		$container->get(Translator::class)
	);
});
$dependencies[ExportController::class] = DI\factory(function (ContainerInterface $container)
{
	return new ExportController(
		new \App\Modules\Playlists\Helper\Export\Orchestrator(
			new \App\Modules\Playlists\Helper\Export\ResponseBuilder($container->get(JsonResponseHandler::class), $container->get(Translator::class)),
			$container->get(ExportService::class),
			$container->get(PlaylistRelease::class)
		)
	);
});

$dependencies[BuildHelper::class] = DI\factory(function (ContainerInterface $container)
{
	$config = $container->get(Config::class);
	return new BuildHelper(
		new ContentReader(
			$config,
			$container->get('LocalFileSystem')
		),
		new ExternalContentReader(
			$container->get('LocalFileSystem'),
			new Client(),
			$config->getConfigValue('path_playlists', 'playlists')
		),
		$container->get('ModuleLogger')
	);
});
$dependencies[PlaylistBuilderFactory::class] = DI\factory(function (ContainerInterface $container)
{
	return new PlaylistBuilderFactory(
		$container->get(BuildHelper::class),
		new SimplePlaylistStructureFactory()
	);
});
$dependencies[WidgetsService::class] = DI\factory(function (ContainerInterface $container)
{
	return new WidgetsService(
		$container->get(ItemsService::class),
		new ContentDataPreparer(new ConfigXML()),
		$container->get('ModuleLogger')
	);
});
$dependencies[WidgetsController::class] = DI\factory(function (ContainerInterface $container)
{
	return new WidgetsController(
		new \App\Modules\Playlists\Helper\Widgets\Orchestrator(
			new \App\Modules\Playlists\Helper\Widgets\ResponseBuilder($container->get(JsonResponseHandler::class), $container->get(Translator::class)),
			$container->get(WidgetsService::class)
		)
	);
});
$dependencies[ConditionalPlayService::class] = DI\factory(function (ContainerInterface $container)
{
	return new ConditionalPlayService(
		$container->get(ItemsService::class),
		$container->get('ModuleLogger')
	);
});
$dependencies[ConditionalPlayController::class] = DI\factory(function (ContainerInterface $container)
{
	return new ConditionalPlayController(
		new Orchestrator(
			new ResponseBuilder($container->get(JsonResponseHandler::class), $container->get(Translator::class)),
			new TemplatePreparer($container->get(Translator::class), $container->get(AdapterInterface::class)),
			$container->get(ConditionalPlayService::class),
			new Schema(),
		)
	);
});
$dependencies[ItemSettingsController::class] = DI\factory(function (ContainerInterface $container)
{
	return new ItemSettingsController(
		new \App\Modules\Playlists\Helper\ItemSettings\Orchestrator(
			new ResponseBuilder($container->get(JsonResponseHandler::class), $container->get(Translator::class)),
			new \App\Modules\Playlists\Helper\ItemSettings\TemplatePreparer($container->get(Translator::class), $container->get(AdapterInterface::class), new TransitionOptions($container->get(Translator::class), $container->get(TransitionStore::class))),
			new ItemSettingsService(
				$container->get(ItemsService::class),
				$container->get(PlaylistsService::class),
				$container->get(PlaylistMetricsCalculator::class),
				$container->get(Transactions::class),
				$container->get(Config::class)
			),
			new \App\Modules\Playlists\Helper\ItemSettings\Schema()
		)
	);
});
$dependencies[TriggerController::class] = DI\factory(function (ContainerInterface $container)
{
	return new TriggerController(
		new \App\Modules\Playlists\Helper\Trigger\Orchestrator(
			new ResponseBuilder($container->get(JsonResponseHandler::class), $container->get(Translator::class)),
			new \App\Modules\Playlists\Helper\Trigger\TemplatePreparer($container->get(AdapterInterface::class), new TriggerPreparer($container->get(Translator::class))),
			new TriggerService($container->get(ItemsService::class), $container->get('ModuleLogger')),
			new \App\Modules\Playlists\Helper\Trigger\Schema()
		)
	);
});
$dependencies[\App\Modules\Playlists\Helper\Templates\Orchestrator::class] = DI\factory(function (ContainerInterface $container)
{
	return new \App\Modules\Playlists\Helper\Templates\Orchestrator(
		$container->get(ItemsService::class),
		$container->get(ExportImage::class),
		$container->get(\App\Modules\Templates\Helper\Composer\TemplatePreparer::class),
		$container->get(TemplateItemName::class),
		$container->get(Config::class),
		$container->get(MediaUrlSigner::class),
		$container->get(\App\Modules\Mediapool\Services\MediaService::class)
	);
});

return $dependencies;
