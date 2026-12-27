<?php
/*
 garlic-hub: Digital Signage Management Platform

 Copyright (C) 2024 Nikolaos Sagiadinos <garlic@saghiadinos.de>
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

use App\Shared\Transitions\TransitionService;
use App\Shared\Transitions\TransitionStore;
use App\Commands\MigrateCommand;
use App\Commands\ScheduleRunCommand;
use App\Framework\Controller\JsonResponseHandler;
use App\Shared\Acl\AclHelper;
use App\Shared\Acl\AclGrantService;
use App\Shared\Audit\AuditLogRepository;
use App\Shared\Audit\DatabaseAuditLog;
use App\Shared\Audit\NullAuditLog;
use App\Shared\Llm\CompanyLlmConnectionRepository;
use App\Shared\Llm\CompanyLlmTaskRepository;
use App\Shared\Llm\LlmNetworkStore;
use App\Shared\Llm\UserLlmConnectionRepository;
use App\Shared\Llm\UserLlmTaskRepository;
use App\Framework\Llm\LlmClientFactory;
use App\Shared\Scheduler\ScheduledTasks;
use App\Shared\Scheduler\Scheduler;
use App\Shared\Scheduler\SchedulerRunRepository;
use App\Shared\Settings\SettingsSchema;
use App\Shared\Versioning\UnitVersions;
use App\Shared\Versioning\UnitVersionsRepository;
use App\Shared\Settings\SettingsService;
use App\Shared\Acl\AclUnitProvider;
use App\Shared\Acl\EditionAclModules;
use App\Shared\User\Repositories\Core\UserAclRepository;
use App\Shared\User\Repositories\Core\UserVipRepository;
use App\Framework\Config\Config;
use App\Framework\Config\ConfigOverrides;
use App\Framework\Config\IniConfigLoader;
use App\Framework\Http\ClientIp;
use App\Framework\Http\Cookie;
use App\Framework\Security\Crypt;
use App\Framework\Security\CsrfToken;
use App\Framework\Localization\Locales\Locales;
use App\Framework\Localization\Locales\SessionLocaleExtractor;
use App\Framework\Validation\Sanitizer;
use App\Framework\Http\Session;
use App\Framework\System\AppVersion;
use App\Framework\System\SelfUpdate;
use App\Framework\System\ShellExecutor;
use App\Framework\System\SystemStats;
use App\Framework\Localization\Translate\IniTranslationLoader;
use App\Framework\Localization\Translate\MessageFormatterFactory;
use App\Framework\Localization\Translate\Translator;
use App\Framework\Dashboards\SystemDashboard;
use App\Framework\Database\BaseRepositories\Transactions;
use App\Framework\Database\Datatable\DatatableQuery;
use App\Framework\Database\Datatable\FilterConditions;
use App\Framework\Database\Migration\Repository;
use App\Framework\Database\Migration\Runner;
use App\Framework\Database\NestedSets\Calculator;
use App\Framework\Database\NestedSets\Service;
use App\Framework\Exceptions\CoreException;
use App\Framework\Media\DataUrlDecoder;
use App\Framework\Media\FileInfoWrapper;
use App\Framework\Media\MediaUrlSigner;
use App\Framework\Media\MimeTypeDetector;
use App\Framework\Media\MimeTypeExtensionMapper;
use App\Framework\Media\MimeTypeService;
use App\Framework\Middleware\FinalRenderMiddleware;
use App\Framework\TemplateEngine\AdapterInterface;
use App\Framework\TemplateEngine\LayoutDataProviderInterface;
use App\Framework\TemplateEngine\MustacheAdapter;
use App\Framework\TemplateEngine\MustacheEngineFactory;
use App\Framework\Utils\Datatable\BuildService;
use App\Framework\Utils\Datatable\DatatableTemplatePreparer;
use App\Framework\Utils\Datatable\Paginator\Builder;
use App\Framework\Utils\Datatable\Paginator\Preparer;
use App\Framework\Utils\Datatable\PrepareService;
use App\Framework\Utils\Datatable\Results\BodyPreparer;
use App\Framework\Utils\Datatable\Results\HeaderPreparer;
use App\Framework\Utils\Datatable\Results\TranslatorManager;
use App\Framework\Utils\Datatable\TimeUnitsCalculator;
use App\Framework\Utils\Datatable\UrlBuilder;
use App\Framework\Utils\Forms\FormTemplatePreparer;
use App\Framework\Utils\Html\FieldsFactory;
use App\Framework\Utils\Html\FieldsRenderFactory;
use App\Framework\Utils\Html\FormBuilder;
use App\Modules\Auth\UserSession;
use App\Modules\Mediapool\Services\BrandingImageService;
use App\Shared\Audit\AuditLog;
use App\Shared\Branding\BrandingFiles;
use App\Shared\Branding\BrandingService;
use App\Shared\Branding\BrandingStore;
use App\Shared\Branding\BrandingStylesheet;
use App\Shared\Branding\PlaceholderImage;
use App\Shared\Layout\FlashMessagesBuilder;
use App\Shared\Layout\HelpBuilder;
use App\Shared\Layout\LanguageSelectBuilder;
use App\Shared\Layout\LayoutDataProvider;
use App\Shared\Layout\MainMenuBuilder;
use App\Shared\Layout\UserMenuBuilder;
use App\Shared\Layout\AdministrationLinks;
use App\Shared\Layout\AdministrationMenuBuilder;
use App\Shared\User\UsersService;
use Defuse\Crypto\Key;
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Logging\Middleware;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use App\Framework\Database\SlowQueries\Middleware as SlowQueryMiddleware;
use App\Framework\Database\SlowQueries\SlowQueryLog;
use Monolog\Handler\StreamHandler;
use Monolog\Level;
use Monolog\Logger;
use Phpfastcache\Helper\Psr16Adapter;
use Psr\Container\ContainerInterface;
use Slim\App;
use Slim\Factory\AppFactory;
use Slim\Flash\Messages;
use Slim\Psr7\Factory\StreamFactory;
use Symfony\Component\Console\Application;

$dependencies = [];
$dependencies['ModuleLogger'] = DI\factory(function (ContainerInterface $container)
{
	$logger = new Logger('modules');
	$config = $container->get(Config::class);
	$logger->pushHandler(new StreamHandler($config->getPaths('logDir') . '/module.log', $config->getLogLevel()));

	return $logger;
});
$dependencies['FrameworkLogger'] = DI\factory(function (ContainerInterface $container)
{
	$logger = new Logger('modules');
	$config = $container->get(Config::class);
	$logger->pushHandler(new StreamHandler($config->getPaths('logDir') . '/framework.log', $config->getLogLevel()));

	return $logger;
});
$dependencies['AppLogger'] = DI\factory(function (ContainerInterface $container)
{
	$logger = new Logger('app');
	$config = $container->get(Config::class);
	$logger->pushHandler(new StreamHandler($config->getPaths('logDir') . '/app.log', $config->getLogLevel()));

	return $logger;
});
$dependencies[FinalRenderMiddleware::class] = DI\factory(function (ContainerInterface $container)
{
	return new FinalRenderMiddleware(
		$container->get(AdapterInterface::class),
		$container->get(LayoutDataProviderInterface::class),
		new StreamFactory()
	);
});
$dependencies[LayoutDataProviderInterface::class] = DI\get(LayoutDataProvider::class);
$dependencies[LayoutDataProvider::class] = DI\factory(function (ContainerInterface $container)
{
	$session    = $container->get(Session::class);
	$aclHelper  = $container->get(AclHelper::class);
	$translator = $container->get(Translator::class);
	$locales    = $container->get(Locales::class);
	// The flash messages need the session. This provider is built for every request, but only pages
	// use it: the lazy object creates Messages (and starts the session) when a message is needed.
	$flash      = new ReflectionClass(Messages::class)->newLazyProxy(static fn(): Messages => $container->get(Messages::class));

	$administrationLinks = new AdministrationLinks($aclHelper, $translator, $container->get(SelfUpdate::class));

	return new LayoutDataProvider(
		new MainMenuBuilder($session, $translator),
		new UserMenuBuilder($session, $translator, $container->get(SettingsService::class), $administrationLinks),
		new AdministrationMenuBuilder($session, $translator, $administrationLinks),
		new LanguageSelectBuilder($translator, $locales),
		new FlashMessagesBuilder($flash),
		new HelpBuilder($container->get(Config::class)->getPaths('translationDir'), $locales, $translator),
		$container->get(CsrfToken::class),
		$locales,
		$translator,
		$container->get(Config::class),
		$container->get(BrandingService::class),
		static function () use ($session, $aclHelper): bool
		{
			$user = $session->get('user');
			return is_array($user) && isset($user['UID']) && $aclHelper->isModuleAdmin((int) $user['UID'], 'system');
		}
	);
});
$dependencies[TransitionStore::class] = DI\factory(function (ContainerInterface $container)
{
	return new TransitionStore($container->get(Config::class)->getPaths('settingsOverrideDir'));
});
$dependencies[TransitionService::class] = DI\factory(function (ContainerInterface $container)
{
	return new TransitionService($container->get(TransitionStore::class), $container->get(AclHelper::class), $container->get(AuditLog::class));
});
$dependencies[BrandingService::class] = DI\factory(function (ContainerInterface $container)
{
	return new BrandingService(
		new BrandingStore($container->get(Config::class)->getPaths('settingsOverrideDir')),
		new BrandingFiles($container->get(Config::class)->getPaths('brandingDir')),
		new BrandingStylesheet(),
		// every page needs the service, only the design page needs the mediapool
		new ReflectionClass(BrandingImageService::class)->newLazyProxy(static fn(): BrandingImageService => $container->get(BrandingImageService::class)),
		new PlaceholderImage(),
		$container->get(AuditLog::class),
		$container->get('AppLogger'),
		$container->get(Config::class)->getEnv('APP_NAME') ?: 'Garlic-Hub'
	);
});
$dependencies[App::class] = Di\factory([AppFactory::class, 'createFromContainer']); // Slim App
$dependencies[Application::class] = DI\factory(function (){ return new Application();}); // symfony console app
// the session starts when it is used, see Session::open()
$dependencies[Session::class] = DI\factory(function () { return new Session(); });
$dependencies[Messages::class] = DI\factory(function (ContainerInterface $container)
{
	// the flash messages live in the session
	$container->get(Session::class)->start();
	return new Messages();
});
$dependencies[Crypt::class] = DI\factory(function (ContainerInterface $container)
{
	/** @var Config $config */
	$config = $container->get(Config::class);
	$keyString = file_get_contents($config->getPaths('varDir').'/keys/encryption.key');
	if (!$keyString)
		throw new CoreException('Encryption key file not found');

	$keyString = Key::loadFromAsciiSafeString(trim($keyString));
	return new Crypt($keyString);
});
$dependencies[ClientIp::class] = DI\factory(function (ContainerInterface $container)
{
	$trustedProxies = $container->get(Config::class)->getConfigValue('trusted_proxies', 'main', 'Proxy');

	return new ClientIp(IniConfigLoader::withoutComment($trustedProxies), $container->get('FrameworkLogger'));
});
$dependencies[Cookie::class] = DI\factory(function (ContainerInterface $container)
{
	return new Cookie($container->get(Crypt::class));
});

$dependencies[Locales::class] = DI\factory(function (ContainerInterface $container)
{
	return new Locales(
		$container->get(Config::class),
		new SessionLocaleExtractor($container->get(Session::class))
	);
});
// dev keeps nothing between requests: changed translations count at once, and parallel requests
// of a page do not delete the files of each other (a warning would break their JSON)
$dependencies[Psr16Adapter::class] = DI\factory(function (ContainerInterface $container)
{
	return new Psr16Adapter($container->get(Config::class)->getEnv('APP_ENV') === 'dev' ? 'Memory' : 'Files');
});
$dependencies[Translator::class] = DI\factory(function (ContainerInterface $container)
{
	$translationDir = $container->get(Config::class)->getPaths('translationDir');
	return new Translator(
		$container->get(Locales::class),
		new IniTranslationLoader($translationDir),
		new MessageFormatterFactory(),
		$container->get(Psr16Adapter::class)
	);
});
$dependencies[AdapterInterface::class] = DI\factory(function (ContainerInterface $container)
{
	$mustacheEngine = new MustacheEngineFactory()->create(
		__DIR__ . '/../../templates',
		$container->get(Config::class)->getPaths('cacheDir') . '/mustache'
	);
	return new MustacheAdapter($mustacheEngine);
});
$dependencies['SqlConnection'] = DI\factory(function (ContainerInterface $container)
{
	$config = $container->get(Config::class);
	$driver = strtolower($config->getEnv('DB_MASTER_DRIVER'));
	switch ($driver) {
		case 'pdo_sqlite':
		case 'sqlite3':
			$connectionParams = [
				'path' => $config->getEnv('DB_MASTER_PATH'), // Für SQLite: Dateipfad
				'driver' => $driver,
			];
			break;
		case 'pdo_mysql':
		case 'mysqli':
		case 'pdo_pgsql':
		case 'pgsql':
			$connectionParams = [
				'dbname' => $config->getEnv('DB_MASTER_NAME'),
				'user' => $config->getEnv('DB_MASTER_USER'),
				'password' => $config->getEnv('DB_MASTER_PASSWORD'),
				'host' => $config->getEnv('DB_MASTER_HOST'),
				'port' => $config->getEnv('DB_MASTER_PORT'),
				'driver' => $driver,
			];
			if ($driver === 'pdo_mysql' || $driver === 'mysqli')
				$connectionParams['charset'] = 'utf8mb4';
			break;
		default:
			throw new InvalidArgumentException('Unsupported DBAL driver: ' . $driver);
	}

	$logger = new Logger('dbal');
	$logger->pushHandler(new StreamHandler($config->getPaths('logDir') . '/dbal.log', $config->getLogLevel()));
	$middlewares = [new Middleware($logger)];
	// off by default: the slow queries of a load test, written also in prod
	$slowQueryMs = (int) $config->getEnv('DB_SLOW_QUERY_MS');
	if ($slowQueryMs > 0)
	{
		$slowLogger = new Logger('slow_queries');
		$slowLogger->pushHandler(new StreamHandler($config->getPaths('logDir') . '/slow-queries.log', Level::Warning));
		$middlewares[] = new SlowQueryMiddleware(new SlowQueryLog($slowLogger, $slowQueryMs));
	}
	$dbalConfig = new Configuration();
	$dbalConfig->setMiddlewares($middlewares);

	$connection = DriverManager::getConnection($connectionParams, $dbalConfig);

	// WAL: the players read while an editor writes. The mode stays in the file, an existing database
	// changes on the first connection. A second writer waits instead of failing with "database is locked".
	if ($driver === 'pdo_sqlite' || $driver === 'sqlite3')
	{
		$connection->executeStatement('PRAGMA journal_mode = WAL');
		$connection->executeStatement('PRAGMA busy_timeout = 5000');
	}

	return $connection;
});
$dependencies[Transactions::class] = DI\factory(function (ContainerInterface $container)
{
	return new Transactions($container->get('SqlConnection'));
});
$dependencies[FilterConditions::class] = DI\factory(function ()
{
	return new FilterConditions();
});
$dependencies[DatatableQuery::class] = DI\factory(function (ContainerInterface $container)
{
	return new DatatableQuery($container->get('SqlConnection'));
});
$dependencies[Service::class] = DI\factory(function (ContainerInterface $container)
{
	return new Service(
		new \App\Framework\Database\NestedSets\Repository($container->get('SqlConnection'), '', ''),
		new Calculator(),
		$container->get(Transactions::class)
	);
});
$dependencies['LocalFileSystem'] = DI\factory(function (ContainerInterface $container)
{
	$systemDir = $container->get(Config::class)->getPaths('systemDir');
	return new Filesystem(new LocalFilesystemAdapter($systemDir));
});
if (php_sapi_name() === 'cli')
{
	$dependencies[Repository::class] = DI\factory(function (ContainerInterface $container)
	{
		return new Repository($container->get('SqlConnection'));
	});
	$dependencies[Runner::class] = DI\factory(function (ContainerInterface $container)
	{

		$config = $container->get(Config::class);
		// getEdition(): an empty edition in the .env is the core edition, too
		$path = $config->getPaths('migrationDir') . '/' . $config->getEdition() . '/';
		return new Runner(
			$container->get(Repository::class),
			new Filesystem(new LocalFilesystemAdapter($path))
		);
	});
	$dependencies[MigrateCommand::class] = DI\factory(function (ContainerInterface $container)
	{
		return new MigrateCommand($container->get(Runner::class));
	});
	$dependencies[Scheduler::class] = DI\factory(function (ContainerInterface $container)
	{
		$config = $container->get(Config::class);
		// a module with tasks has them in App\Modules\<Module>\Scheduler\<Module>ScheduledTasks
		$tasks  = [];
		foreach (EditionAclModules::getModules($config->getEdition()) as $module)
		{
			$class = 'App\\Modules\\' . ucfirst($module) . '\\Scheduler\\' . ucfirst($module) . 'ScheduledTasks';
			if (is_subclass_of($class, ScheduledTasks::class))
				$tasks = array_merge($tasks, $container->get($class)->tasks());
		}

		return new Scheduler(
			new SchedulerRunRepository($container->get('SqlConnection')),
			$tasks,
			$config->getPaths('cacheDir') . '/scheduler.lock',
			$container->get('AppLogger')
		);
	});
	$dependencies[ScheduleRunCommand::class] = DI\factory(function (ContainerInterface $container)
	{
		return new ScheduleRunCommand($container->get(Config::class), $container->get(Scheduler::class));
	});
}
$dependencies[FormBuilder::class] = DI\factory(function (ContainerInterface $container)
{
	return new FormBuilder(
		new FieldsFactory(),
		new FieldsRenderFactory(),
		$container->get(CsrfToken::class)
	);
});
$dependencies[Sanitizer::class] = DI\factory(function (ContainerInterface $container)
{
	$allowedTags = $container->get(Config::class)->getConfigValue('allowed_tags', 'main');
	return new Sanitizer($allowedTags);
});
$dependencies[BuildService::class] = DI\factory(function (ContainerInterface $container)
{
	return new BuildService(
		$container->get(FormBuilder::class),
		new Builder(),
		new \App\Framework\Utils\Datatable\Results\Builder()
	);
});
$dependencies[ConfigOverrides::class] = DI\factory(function (ContainerInterface $container)
{
	return new ConfigOverrides($container->get(Config::class)->getPaths('settingsOverrideDir'));
});
// the defaults without the changes of the admin, for the settings page
$dependencies['ConfigDefaults'] = DI\factory(function (ContainerInterface $container)
{
	return new IniConfigLoader($container->get(Config::class)->getPaths('configDir') . '/settings');
});
$dependencies[SettingsService::class] = DI\factory(function (ContainerInterface $container)
{
	// a module with changeable settings has its schema in App\Modules\<Module>\Settings\<Module>SettingsSchema
	$schemas = [];
	foreach (EditionAclModules::getModules($container->get(Config::class)->getEdition()) as $module)
	{
		$class = 'App\\Modules\\' . ucfirst($module) . '\\Settings\\' . ucfirst($module) . 'SettingsSchema';
		if (is_subclass_of($class, SettingsSchema::class))
			$schemas[$module] = $container->get($class);
	}

	return new SettingsService($container->get(AclHelper::class), $container->get('ConfigDefaults'), $container->get(ConfigOverrides::class), $schemas, $container->get(AuditLog::class), $container->get(Crypt::class));
});
$dependencies[AclHelper::class] = DI\factory(function (ContainerInterface $container)
{
	return new AclHelper(
		$container->get(UsersService::class),
		$container->get(Config::class)
	);
});
$dependencies[AclGrantService::class] = DI\factory(function (ContainerInterface $container)
{
	// every module with units registers its provider as AclUnitProvider::class . '.<module>'
	$unitProviders = [];
	foreach (EditionAclModules::getModules($container->get(Config::class)->getEdition()) as $module)
	{
		if ($container->has(AclUnitProvider::class . '.' . $module))
			$unitProviders[$module] = $container->get(AclUnitProvider::class . '.' . $module);
	}

	return new AclGrantService(
		$container->get(AclHelper::class),
		new UserAclRepository($container->get('SqlConnection')),
		new UserVipRepository($container->get('SqlConnection')),
		$container->get(UsersService::class),
		$container->get(Transactions::class),
		$unitProviders,
		$container->get(AuditLog::class)
	);
});
// the system is lean: without the switch nothing is recorded
$dependencies[UnitVersions::class] = DI\factory(function (ContainerInterface $container)
{
	$config = $container->get(Config::class);

	return new UnitVersions(
		new UnitVersionsRepository($container->get('SqlConnection')),
		$config->isSwitchOn('enabled', 'system', 'Versioning'),
		max(1, (int) $config->getConfigValue('max_versions', 'system', 'Versioning'))
	);
});
$dependencies[AuditLogRepository::class] = DI\factory(function (ContainerInterface $container)
{
	return new AuditLogRepository($container->get('SqlConnection'));
});
// the system is lean: without the switches nothing is written. The scheduler deletes the old entries
$dependencies[AuditLog::class] = DI\factory(function (ContainerInterface $container)
{
	$config = $container->get(Config::class);
	if (!$config->isSwitchOn('enabled', 'system', 'Scheduler') || !$config->isSwitchOn('enabled', 'system', 'Audit'))
		return new NullAuditLog();

	return new DatabaseAuditLog($container->get(AuditLogRepository::class));
});
$dependencies[UserLlmConnectionRepository::class] = DI\factory(function (ContainerInterface $container)
{
	return new UserLlmConnectionRepository($container->get('SqlConnection'));
});
$dependencies[UserLlmTaskRepository::class] = DI\factory(function (ContainerInterface $container)
{
	return new UserLlmTaskRepository($container->get('SqlConnection'));
});
$dependencies[CompanyLlmConnectionRepository::class] = DI\factory(function (ContainerInterface $container)
{
	return new CompanyLlmConnectionRepository($container->get('SqlConnection'));
});
$dependencies[CompanyLlmTaskRepository::class] = DI\factory(function (ContainerInterface $container)
{
	return new CompanyLlmTaskRepository($container->get('SqlConnection'));
});
$dependencies[LlmNetworkStore::class] = DI\factory(function (ContainerInterface $container)
{
	return new LlmNetworkStore($container->get(Config::class)->getPaths('settingsOverrideDir'));
});
$dependencies[LlmClientFactory::class] = DI\factory(function ()
{
	return new LlmClientFactory();
});
$dependencies[PrepareService::class] = DI\factory(function (ContainerInterface $container)
{
	$urlBuilder = new UrlBuilder();
	return new PrepareService(
		$container->get(FormBuilder::class),
		new Preparer($urlBuilder),
		new HeaderPreparer(
			new TranslatorManager($container->get(Translator::class)),
			$urlBuilder
		),
		new BodyPreparer()
	);
});
$dependencies[DatatableTemplatePreparer::class] = DI\factory(function (ContainerInterface $container)
{
	return new DatatableTemplatePreparer($container->get(Translator::class));
});
$dependencies[FormTemplatePreparer::class] = DI\factory(function ()
{
	return new FormTemplatePreparer();
});
$dependencies[TimeUnitsCalculator::class] = DI\factory(function (ContainerInterface $container)
{
	return new TimeUnitsCalculator($container->get(Translator::class));
});
$dependencies[ShellExecutor::class] = DI\factory(function ()
{
	return new ShellExecutor();
});
$dependencies[SystemStats::class] = DI\factory(function (ContainerInterface $container)
{
	return new SystemStats($container->get(ShellExecutor::class));
});
$dependencies[SystemDashboard::class] = DI\factory(function (ContainerInterface $container)
{
	$aclHelper   = $container->get(AclHelper::class);
	$userSession = $container->get(UserSession::class);

	return new SystemDashboard(
		$container->get(SystemStats::class),
		$container->get(Translator::class),
		$container->get(AppVersion::class),
		fn(): bool => $aclHelper->isModuleAdmin($userSession->getUID(), 'system')
	);
});
$dependencies[AppVersion::class] = DI\factory(function (ContainerInterface $container)
{
	return new AppVersion($container->get(Config::class)->getPaths('systemDir'));
});
// the update from the web page, only with APP_SELF_UPDATE=true (Raspberry Pi image)
$dependencies[SelfUpdate::class] = DI\factory(function (ContainerInterface $container)
{
	$config = $container->get(Config::class);
	return new SelfUpdate($config->getEnv('APP_SELF_UPDATE') === 'true', $config->getPaths('varDir') . '/update');
});
$dependencies[CsrfToken::class] = DI\factory(function (ContainerInterface $container)
{
	return new CsrfToken(
		$container->get(Crypt::class),
		$container->get(Session::class),
	);
});
$dependencies[JsonResponseHandler::class] = DI\factory(function ()
{
	return new JsonResponseHandler();
});
$dependencies[UserSession::class] = DI\factory(function (ContainerInterface $container)
{
	return new UserSession($container->get(Session::class));
});
$dependencies[MimeTypeDetector::class] = DI\factory(function (ContainerInterface $container)
{
	return new MimeTypeDetector(new FileInfoWrapper());
});
$dependencies[MimeTypeExtensionMapper::class] = DI\factory(function (ContainerInterface $container)
{
	return new MimeTypeExtensionMapper();
});
$dependencies[MimeTypeService::class] = DI\factory(function (ContainerInterface $container)
{
	return new MimeTypeService(
		$container->get(MimeTypeDetector::class),
		$container->get(MimeTypeExtensionMapper::class),
	);
});

$dependencies[DataUrlDecoder::class] = DI\factory(function (ContainerInterface $container)
{
	return new DataUrlDecoder($container->get(MimeTypeService::class));
});
$dependencies[MediaUrlSigner::class] = DI\factory(function (ContainerInterface $container)
{
	/** @var Config $config */
	$config = $container->get(Config::class);

	return new MediaUrlSigner(
		$config->getEnv('APP_SECRET'),
		(int) $config->getConfigValue('media_url_ttl', 'mediapool')
	);
});


return $dependencies;