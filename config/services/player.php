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

use App\Shared\Transitions\TransitionStore;
use App\Framework\Controller\JsonResponseHandler;
use App\Framework\Database\BaseRepositories\Transactions;
use App\Framework\Database\DuckDb;
use App\Shared\Acl\AclHelper;
use App\Shared\Acl\AclGrantService;
use App\Shared\Acl\AclUnitProvider;
use App\Shared\Acl\TableUnitProvider;
use App\Framework\Config\Config;
use App\Framework\Security\Crypt;
use App\Framework\Validation\Sanitizer;
use App\Framework\Http\Session;
use App\Framework\Localization\Translate\Translator;
use App\Framework\Database\Datatable\DatatableQuery;
use App\Framework\Database\Datatable\FilterConditions;
use App\Framework\SimpleApiExecutor;
use App\Framework\System\ShellExecutor;
use App\Framework\TemplateEngine\AdapterInterface;
use App\Framework\Utils\Datatable\BuildService;
use App\Framework\Utils\Datatable\DatatableTemplatePreparer;
use App\Framework\Utils\Datatable\PrepareService;
use App\Framework\Utils\Datatable\TimeUnitsCalculator;
use App\Modules\Auth\UserSession;
use App\Modules\Player\Controller\PlayerController;
use App\Modules\Player\Controller\PlayerPlaylistController;
use App\Modules\Player\Controller\PlayerIndexController;
use App\Modules\Player\Controller\ShowDatatableController;
use App\Modules\Player\Dashboard\PlayerDashboard;
use App\Modules\Player\Entities\PlayerEntityFactory;
use App\Modules\Player\Helper\Datatable\DatatableBuilder;
use App\Modules\Player\Helper\Datatable\Parameters;
use App\Modules\Player\Helper\Index\FileUtils;
use App\Modules\Player\Helper\Index\IndexResponseHandler;
use App\Modules\Player\Helper\PlayerPlaylist\Orchestrator;
use App\Modules\Player\Helper\PlayerPlaylist\ResponseBuilder;
use App\Modules\Player\IndexCreation\Builder\Preparers\PreparerFactory;
use App\Modules\Player\IndexCreation\Builder\TemplatePreparer;
use App\Modules\Player\IndexCreation\IndexCreator;
use App\Modules\Player\IndexCreation\FetchedIndex;
use App\Modules\Player\IndexCreation\IndexFile;
use App\Modules\Player\IndexCreation\IndexProvider;
use App\Modules\Player\IndexCreation\IndexTemplateSelector;
use App\Modules\Player\IndexCreation\PlaceholderIndex;
use App\Modules\Player\IndexCreation\PlayerDataAssembler;
use App\Modules\Player\IndexCreation\PlayerDetector;
use App\Modules\Player\IndexCreation\UserAgentHandler;
use App\Modules\Player\Repositories\PlayerIndexRepository;
use App\Modules\Player\Helper\Datatable\PlayerFilterDefinition;
use App\Shared\Branding\BrandingFiles;
use App\Shared\Branding\BrandingStore;
use App\Shared\Branding\PlaceholderImage;
use App\Modules\Player\Reports\ReportIngestService;
use App\Modules\Player\Reports\ReportParser;
use App\Modules\Player\Reports\ReportStore;
use App\Modules\Player\Reports\AnalyticsClient;
use App\Modules\Player\Reports\CommandExecutions;
use App\Modules\Player\Reports\DeviceState;
use App\Modules\Player\Reports\ConnectLog;
use App\Modules\Player\Reports\ConnectLogCollector;
use App\Modules\Player\Reports\Sinks\AnalyticsConnectSink;
use App\Modules\Player\Reports\Sinks\StoreConnectSink;
use App\Modules\Player\Scheduler\ConnectLogTask;
use App\Modules\Player\Reports\ReportType;
use App\Modules\Player\Reports\Sources\AnalyticsReportSource;
use App\Modules\Player\Reports\Sources\DuckDbReportSource;
use App\Modules\Player\Reports\Sources\ReportSource;
use App\Modules\Player\Repositories\ReportContentRepository;
use App\Modules\Player\Helper\Reports\CsvPreparer;
use App\Modules\Player\Helper\Reports\TemplatePreparer as ReportsTemplatePreparer;
use App\Modules\Player\Services\PlayerReportService;
use App\Modules\Player\Services\PlaylistReportService;
use App\Modules\Player\Services\GroupPlays;
use App\Modules\Player\Services\MediaReportService;
use App\Modules\Player\Services\PlayStatistics;
use App\Modules\Player\Controller\ShowReportsController;
use App\Framework\Security\CsrfToken;
use App\Modules\Player\Controller\ShowScreenTimesController;
use App\Modules\Player\Services\PlayerScreenTimesService;
use App\Modules\Player\Controller\ShowMediaReportsController;
use App\Modules\Mediapool\Contracts\MediaReportsInterface;
use App\Modules\Mediapool\Services\MediaService;
use App\Modules\Player\Controller\ShowPlaylistReportsController;
use App\Framework\Media\MediaUrlSigner;
use Slim\Flash\Messages;
use Defuse\Crypto\Crypto;
use App\Modules\Player\Repositories\PlayerInventoryRepository;
use App\Modules\Player\Repositories\PlayerRepository;
use App\Modules\Player\Services\PlayerPlaylistUsageFinder;
use App\Modules\Playlists\Contracts\PlaylistUsageFinderInterface;
use App\Modules\Playlists\Repositories\PlaylistsRepository;
use App\Modules\Playlists\Repositories\ItemsRepository;
use App\Modules\Playlists\Services\NestedPlaylists;
use App\Modules\Playlists\Contracts\PlaylistReportsInterface;
use App\Modules\Playlists\Helper\Compose\ItemThumbnailResolver;
use App\Modules\Player\Repositories\PlayerTokenRepository;
use App\Modules\Player\Services\AclValidator;
use App\Modules\Player\Helper\Datatable\DatatablePreparer;
use App\Modules\Player\Services\PlayerDatatableService;
use App\Modules\Player\Services\PlayerIndexService;
use App\Modules\Player\Services\PlayerRestAPIService;
use App\Modules\Player\Services\PlayerService;
use App\Modules\Player\Services\PlayerTokenService;
use App\Modules\Playlists\Collector\Builder\PlaylistBuilderFactory;
use App\Modules\Playlists\Collector\ContentReader;
use App\Modules\Playlists\Services\PlaylistsService;
use GuzzleHttp\Client;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Psr\Container\ContainerInterface;
use App\Shared\Acl\OwnerCell;
use App\Shared\User\UsersService;

$dependencies = [];

$dependencies[PlaylistUsageFinderInterface::class] = DI\factory(function (ContainerInterface $container)
{
	return new PlayerPlaylistUsageFinder($container->get(PlayerRepository::class));
});
$dependencies[PlayerRepository::class] = DI\factory(function (ContainerInterface $container)
{
	return new PlayerRepository($container->get('SqlConnection'));
});
$dependencies['PlayerReportsDuckDb'] = DI\factory(function (ContainerInterface $container)
{
	$config = $container->get(Config::class);

	return new DuckDb($container->get(ShellExecutor::class), $config->getConfigValue('duckdb', 'player', 'Reports'), $config->getPaths('varDir') . '/reports/tmp');
});
$dependencies[ReportStore::class] = DI\factory(function (ContainerInterface $container)
{
	return new ReportStore($container->get('PlayerReportsDuckDb'), $container->get(Config::class)->getPaths('varDir') . '/reports');
});
$dependencies[PlayerInventoryRepository::class] = DI\factory(function (ContainerInterface $container)
{
	return new PlayerInventoryRepository($container->get('SqlConnection'));
});
$dependencies[ReportIngestService::class] = DI\factory(function (ContainerInterface $container)
{
	$config = $container->get(Config::class);
	$days   = [];
	foreach (ReportType::withHistory() as $type)
	{
		// the hours are counted from the play log, so both are kept for the same time
		$name               = $type === ReportType::PLAYLOG_HOURLY ? ReportType::PLAYLOG->value : $type->value;
		$days[$type->value] = (int) $config->getConfigValue($name . '_days', 'player', 'Reports');
	}

	return new ReportIngestService(
		$container->get(PlayerRepository::class),
		$container->get(PlayerInventoryRepository::class),
		new ReportParser(),
		$container->get(ReportStore::class),
		$config->getPaths('varDir') . '/devicelogs',
		$config->getPaths('varDir') . '/reports',
		$days,
		$container->get('ModuleLogger')
	);
});
// the pages do not know where the reports come from
$dependencies[ReportSource::class] = DI\factory(function (ContainerInterface $container)
{
	if ($container->get(Config::class)->getConfigValue('server', 'player', 'Reports') === 'external')
		return new AnalyticsReportSource($container->get(AnalyticsClient::class));

	return new DuckDbReportSource($container->get('PlayerReportsDuckDb'), $container->get(ReportStore::class));
});
$dependencies[AnalyticsClient::class] = DI\factory(function (ContainerInterface $container)
{
	$config = $container->get(Config::class);
	$apiKey = $config->getConfigValue('report_api_key', 'player', 'Reports');

	return new AnalyticsClient(
		new Client(['timeout' => 10, 'connect_timeout' => 5]),
		$config->getConfigValue('report_api_url', 'player', 'Reports'),
		$apiKey === '' ? '' : Crypto::decrypt($apiKey, $container->get(Crypt::class)->getEncryptionKey())
	);
});
$dependencies[ConnectLog::class] = DI\factory(function (ContainerInterface $container)
{
	$config = $container->get(Config::class);

	return new ConnectLog($config, $config->getPaths('varDir') . '/reports/connects', $container->get('ModuleLogger'));
});
$dependencies[ConnectLogTask::class] = DI\factory(function (ContainerInterface $container)
{
	$config = $container->get(Config::class);
	$logger = $container->get('ModuleLogger');
	$sink   = $config->getConfigValue('server', 'player', 'Reports') === 'external'
		? new AnalyticsConnectSink($container->get(AnalyticsClient::class), $logger)
		: new StoreConnectSink($container->get(ReportStore::class), $config->getPaths('varDir') . '/reports/tmp');

	return new ConnectLogTask(new ConnectLogCollector($sink, $config->getPaths('varDir') . '/reports/connects', $logger));
});
$dependencies[ReportContentRepository::class] = DI\factory(fn(ContainerInterface $container) => new ReportContentRepository($container->get('SqlConnection')));
$dependencies[PlayStatistics::class] = DI\factory(fn(ContainerInterface $container) => new PlayStatistics($container->get(ReportContentRepository::class), $container->get(ItemThumbnailResolver::class)));
$dependencies[DeviceState::class] = DI\factory(function (ContainerInterface $container)
{
	return new DeviceState(new ReportParser(), $container->get(Config::class), $container->get(Config::class)->getPaths('varDir') . '/reports/current');
});
$dependencies[PlayerReportService::class] = DI\factory(function (ContainerInterface $container)
{
	return new PlayerReportService(
		$container->get(Config::class),
		$container->get(ReportSource::class),
		$container->get(PlayStatistics::class),
		$container->get(ReportContentRepository::class),
		$container->get(PlayerInventoryRepository::class),
		$container->get(DeviceState::class)
	);
});
$dependencies[GroupPlays::class] = DI\factory(fn(ContainerInterface $container) => new GroupPlays($container->get(ReportSource::class)));
$dependencies[PlaylistReportService::class] = DI\factory(function (ContainerInterface $container)
{
	return new PlaylistReportService(
		$container->get(PlayerReportService::class),
		$container->get(GroupPlays::class),
		$container->get(PlayStatistics::class),
		new NestedPlaylists($container->get(ItemsRepository::class), $container->get(PlaylistsRepository::class))
	);
});
$dependencies[MediaReportService::class] = DI\factory(function (ContainerInterface $container)
{
	return new MediaReportService(
		$container->get(PlayerReportService::class),
		$container->get(GroupPlays::class),
		$container->get(PlayStatistics::class)
	);
});
$dependencies[MediaReportsInterface::class] = DI\factory(fn(ContainerInterface $container) => $container->get(MediaReportService::class));
$dependencies[ShowMediaReportsController::class] = DI\factory(function (ContainerInterface $container)
{
	return new ShowMediaReportsController(
		$container->get(MediaService::class),
		$container->get(PlayerService::class),
		$container->get(MediaReportService::class),
		new ReportsTemplatePreparer($container->get(Translator::class), $container->get(MediaUrlSigner::class)),
		new CsvPreparer($container->get(Translator::class)),
		$container->get(Translator::class),
		$container->get(Messages::class),
		$container->get('ModuleLogger')
	);
});
$dependencies[PlaylistReportsInterface::class] = DI\factory(fn(ContainerInterface $container) => $container->get(PlaylistReportService::class));
$dependencies[ShowPlaylistReportsController::class] = DI\factory(function (ContainerInterface $container)
{
	return new ShowPlaylistReportsController(
		$container->get(PlaylistsService::class),
		$container->get(PlayerService::class),
		$container->get(PlaylistReportService::class),
		new ReportsTemplatePreparer($container->get(Translator::class), $container->get(MediaUrlSigner::class)),
		new CsvPreparer($container->get(Translator::class)),
		$container->get(Translator::class),
		$container->get(Messages::class),
		$container->get('ModuleLogger')
	);
});
$dependencies[CommandExecutions::class] = DI\factory(function (ContainerInterface $container)
{
	return new CommandExecutions(new ReportParser(), $container->get(Config::class)->getPaths('varDir') . '/reports/current');
});
$dependencies[ShowScreenTimesController::class] = DI\factory(function (ContainerInterface $container)
{
	return new ShowScreenTimesController(
		new PlayerScreenTimesService($container->get(PlayerService::class), $container->get(PlayerRepository::class)),
		$container->get(Translator::class),
		$container->get(CsrfToken::class),
		$container->get(Messages::class)
	);
});
$dependencies[ShowReportsController::class] = DI\factory(function (ContainerInterface $container)
{
	return new ShowReportsController(
		$container->get(PlayerService::class),
		$container->get(PlayerReportService::class),
		new ReportsTemplatePreparer($container->get(Translator::class), $container->get(MediaUrlSigner::class)),
		new CsvPreparer($container->get(Translator::class)),
		$container->get(Translator::class),
		$container->get(Messages::class),
		$container->get('ModuleLogger')
	);
});
$dependencies[AclUnitProvider::class . '.player'] = DI\factory(function (ContainerInterface $container)
{
	return new TableUnitProvider($container->get('SqlConnection'), $container->get(PlayerRepository::class), 'player_name');
});
$dependencies[PlayerIndexRepository::class] = DI\factory(function (ContainerInterface $container)
{
	return new PlayerIndexRepository($container->get('SqlConnection'));
});
$dependencies[AclValidator::class] = DI\factory(function (ContainerInterface $container)
{
	return new AclValidator($container->get(AclHelper::class));
});
$dependencies[PlayerIndexController::class] = DI\factory(function (ContainerInterface $container)
{
	return new PlayerIndexController(
		$container->get(PlayerIndexService::class),
		new IndexResponseHandler(new FileUtils()),
		$container->get(Sanitizer::class),
		$container->get(PlayerService::class)
	);
});
$dependencies[IndexCreator::class] = DI\factory(function (ContainerInterface $container)
{
	return new IndexCreator(
		$container->get(PlaylistBuilderFactory::class),
		new IndexTemplateSelector(),
		new IndexFile($container->get('LocalFileSystem'), $container->get('ModuleLogger')),
		new TemplatePreparer(new PreparerFactory()),
		$container->get(AdapterInterface::class),
		$container->get(TransitionStore::class)
	);
});

$dependencies[IndexProvider::class] = DI\factory(function (ContainerInterface $container)
{
	$config = $container->get(Config::class);

	return new IndexProvider(
		$config,
		$container->get(IndexCreator::class),
		new PlaceholderIndex(
			$config,
			new BrandingStore($config->getPaths('settingsOverrideDir')),
			new BrandingFiles($config->getPaths('brandingDir')),
			new PlaceholderImage(),
			$container->get('ModuleLogger')
		)
	);
});
$dependencies[PlayerDataAssembler::class] = DI\factory(function (ContainerInterface $container)
{
	return new PlayerDataAssembler(
		new UserAgentHandler(new PlayerDetector($container->get(Config::class))),
		$container->get(PlayerIndexRepository::class),
		$container->get(Config::class),
		new PlayerEntityFactory($container->get(Config::class)),
		new ContentReader($container->get(Config::class), $container->get('LocalFileSystem'))
	);
});
$dependencies[FetchedIndex::class] = DI\factory(function (ContainerInterface $container)
{
	$fileSystem = $container->get('LocalFileSystem');
	$logger     = $container->get('ModuleLogger');

	return new FetchedIndex($fileSystem, new IndexFile($fileSystem, $logger), $container->get(Config::class), $logger);
});
$dependencies[PlayerIndexService::class] = DI\factory(function (ContainerInterface $container)
{
	return new PlayerIndexService(
		$container->get(PlayerDataAssembler::class),
		$container->get(IndexProvider::class),
		$container->get('ModuleLogger'),
		$container->get(ConnectLog::class),
		$container->get(FetchedIndex::class));
});
$dependencies[PlayerService::class] = DI\factory(function (ContainerInterface $container)
{
	return new PlayerService(
		$container->get(PlayerRepository::class),
		$container->get(PlaylistsService::class),
		$container->get(AclValidator::class),
		$container->get(UserSession::class),
		$container->get(AclGrantService::class),
		$container->get(Transactions::class),
		$container->get(PlayerTokenService::class));
});


// Datatable
$dependencies[PlayerDatatableService::class] = DI\factory(function (ContainerInterface $container)
{
	return new PlayerDatatableService(
		new PlayerFilterDefinition($container->get(FilterConditions::class), $container->get('SqlConnection')->getDatabasePlatform()),
		$container->get(DatatableQuery::class),
		$container->get(Parameters::class),
		$container->get(AclValidator::class),
		$container->get(UserSession::class),
		$container->get('ModuleLogger')
	);
});$dependencies[Parameters::class] = DI\factory(function (ContainerInterface $container)
{
	return new Parameters(
		$container->get(Sanitizer::class),
		$container->get(Session::class)
	);
});
$dependencies[DatatableBuilder::class] = DI\factory(function (ContainerInterface $container)
{
	return new DatatableBuilder(
		$container->get(BuildService::class),
		$container->get(Parameters::class),
		$container->get(AclValidator::class),
		$container->get(Translator::class),
		$container->get(UsersService::class)
	);
});
$dependencies[DatatablePreparer::class] = DI\factory(function (ContainerInterface $container)
{
	return new DatatablePreparer(
		$container->get(PrepareService::class),
		$container->get(Parameters::class),
		$container->get(TimeUnitsCalculator::class),
		$container->get(Translator::class),
		$container->get(OwnerCell::class),
		// SQLite writes the time of the last access in UTC, the other databases in the zone of the server
		$container->get('SqlConnection')->getDatabasePlatform() instanceof SQLitePlatform ? new DateTimeZone('UTC') : null
	);
});
$dependencies[\App\Modules\Player\Helper\Datatable\Orchestrator::class] = DI\factory(function (ContainerInterface $container)
{
	return new \App\Modules\Player\Helper\Datatable\Orchestrator(
		$container->get(DatatableBuilder::class),
		$container->get(DatatablePreparer::class),
		$container->get(PlayerDatatableService::class),
		$container->get(UserSession::class)
	);
});
$dependencies[ShowDatatableController::class] = DI\factory(function (ContainerInterface $container)
{
	return new ShowDatatableController(
		$container->get(\App\Modules\Player\Helper\Datatable\Orchestrator::class),
		$container->get(DatatableTemplatePreparer::class)
	);
});
$dependencies[PlayerDashboard::class] = DI\factory(function (ContainerInterface $container)
{
	return new PlayerDashboard(
		$container->get(PlayerService::class),
		$container->get(Translator::class)
	);
});
$dependencies[PlayerTokenService::class] = DI\factory(function (ContainerInterface $container)
{
	return new PlayerTokenService(
		new PlayerTokenRepository($container->get('SqlConnection')),
		$container->get(Crypt::class)
	);
});
$dependencies[PlayerRestAPIService::class] = DI\factory(function (ContainerInterface $container)
{
	return new PlayerRestAPIService(
		new SimpleApiExecutor(new Client()),
		$container->get(PlayerTokenService::class)
	);
});
$dependencies[Orchestrator::class] = DI\factory(function (ContainerInterface $container)
{
	return new Orchestrator(
		new ResponseBuilder($container->get(JsonResponseHandler::class), $container->get(Translator::class)),
		$container->get(PlayerService::class),
		$container->get(PlayerRestAPIService::class)
	);
});
$dependencies[PlayerPlaylistController::class] = DI\factory(function (ContainerInterface $container)
{
	return new PlayerPlaylistController($container->get(Orchestrator::class));
});
$dependencies[PlayerController::class] = DI\factory(function (ContainerInterface $container)
{
	return new PlayerController(
		$container->get(JsonResponseHandler::class),
		$container->get(PlayerService::class),
		$container->get(AclGrantService::class),
		$container->get(UserSession::class),
		$container->get(Config::class)
	);
});


return $dependencies;