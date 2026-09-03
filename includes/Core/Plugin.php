<?php
/**
 * Plugin bootstrap.
 *
 * @package KeluneSmtp
 */

declare(strict_types=1);

namespace KeluneSmtp\Core;

use KeluneSmtp\Admin\AdminMenu;
use KeluneSmtp\Api\Controllers\ConnectionsController;
use KeluneSmtp\Api\Controllers\DashboardController;
use KeluneSmtp\Api\Controllers\LogsController;
use KeluneSmtp\Api\Controllers\SettingsController;
use KeluneSmtp\Api\Controllers\TestMailController;
use KeluneSmtp\Api\RestApi;
use KeluneSmtp\Database\Migrator;
use KeluneSmtp\Mailer\Mailer;
use KeluneSmtp\Mailer\PhpMailerBuilder;
use KeluneSmtp\Mailer\Providers\ProviderCatalogue;
use KeluneSmtp\Mailer\Providers\ProviderFactory;
use KeluneSmtp\Repositories\ConnectionRepository;
use KeluneSmtp\Repositories\EmailLogRepository;
use KeluneSmtp\Services\ConnectionResolver;
use KeluneSmtp\Services\Encryption;
use KeluneSmtp\Services\HealthService;
use KeluneSmtp\Services\LoggerService;
use KeluneSmtp\Services\SettingsService;
use KeluneSmtp\Services\StatsService;
use KeluneSmtp\Services\TestMailService;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Main plugin class.
 */
final class Plugin {

	/** @var self|null */
	private static $instance = null;

	/** @var Container */
	private $container;

	/** @var AdminMenu|null */
	private $menu = null;

	/**
	 * Singleton.
	 */
	public static function instance(): self {
		if (null === self::$instance) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Boot hooks.
	 */
	public function boot(): void {
		$this->container = new Container();
		$this->registerServices();

		// Drift only happens on update; a front-end check would cost an option read per pageview.
		add_action(
			'admin_init',
			static function (): void {
				Migrator::maybeUpgrade();
			}
		);

		if (defined('WP_CLI') && WP_CLI) {
			add_action(
				'init',
				static function (): void {
					Migrator::maybeUpgrade();
				}
			);
		}

		add_filter(
			'pre_wp_mail',
			function ( $return, $atts ) {
				/** @var Mailer $mailer */
				$mailer = $this->container->get(Mailer::class);
				return $mailer->preWpMail($return, $atts);
			},
			10,
			2
		);

		add_action(
			'rest_api_init',
			function (): void {
				( new RestApi($this->container) )->register();
			}
		);

		add_action(
			'admin_menu',
			function (): void {
				$this->menu = new AdminMenu();
				$this->menu->register();
			}
		);

		add_action(
			'admin_enqueue_scripts',
			function ( string $hook ): void {
				$this->enqueueAdminAssets($hook);
			}
		);

		add_action(
			'kelune_smtp_daily_tasks',
			function (): void {
				/** @var HealthService $health */
				$health = $this->container->get(HealthService::class);
				$health->runDailyTasks();
			}
		);

		add_filter(
			'plugin_action_links_' . KELUNE_SMTP_BASENAME,
			static function ( array $links ): array {
				$url = admin_url('admin.php?page=kelune-smtp');
				array_unshift(
					$links,
					'<a href="' . esc_url($url) . '">' . esc_html__('Settings', 'kelune-smtp') . '</a>'
				);
				return $links;
			}
		);
	}

	/**
	 * Service container registrations.
	 */
	private function registerServices(): void {
		$c = $this->container;

		$c->set(Encryption::class, static function () {
			return new Encryption();
		});
		$c->set(SettingsService::class, static function () {
			return new SettingsService();
		});
		$c->set(
			ConnectionRepository::class,
			static function ( Container $c ) {
				return new ConnectionRepository($c->get(Encryption::class));
			}
		);
		$c->set(EmailLogRepository::class, static function () {
			return new EmailLogRepository();
		});
		$c->set(
			ConnectionResolver::class,
			static function ( Container $c ) {
				return new ConnectionResolver(
					$c->get(SettingsService::class),
					$c->get(ConnectionRepository::class)
				);
			}
		);
		$c->set(ProviderFactory::class, static function () {
			return new ProviderFactory();
		});
		$c->set(PhpMailerBuilder::class, static function () {
			return new PhpMailerBuilder();
		});
		$c->set(
			LoggerService::class,
			static function ( Container $c ) {
				return new LoggerService(
					$c->get(EmailLogRepository::class),
					$c->get(SettingsService::class)
				);
			}
		);
		$c->set(
			HealthService::class,
			static function ( Container $c ) {
				return new HealthService(
					$c->get(ConnectionRepository::class),
					$c->get(ProviderFactory::class),
					$c->get(SettingsService::class),
					$c->get(LoggerService::class)
				);
			}
		);
		$c->set(
			StatsService::class,
			static function ( Container $c ) {
				return new StatsService(
					$c->get(EmailLogRepository::class),
					$c->get(ConnectionRepository::class)
				);
			}
		);
		$c->set(
			TestMailService::class,
			static function ( Container $c ) {
				return new TestMailService($c->get(ConnectionRepository::class));
			}
		);
		$c->set(
			Mailer::class,
			static function ( Container $c ) {
				return new Mailer(
					$c->get(ConnectionResolver::class),
					$c->get(SettingsService::class),
					$c->get(ProviderFactory::class),
					$c->get(PhpMailerBuilder::class),
					$c->get(LoggerService::class),
					$c->get(ConnectionRepository::class)
				);
			}
		);
		$c->set(
			DashboardController::class,
			static function ( Container $c ) {
				return new DashboardController($c->get(StatsService::class));
			}
		);
		$c->set(
			ConnectionsController::class,
			static function ( Container $c ) {
				return new ConnectionsController(
					$c->get(ConnectionRepository::class),
					$c->get(ConnectionResolver::class),
					$c->get(ProviderFactory::class),
					$c->get(HealthService::class)
				);
			}
		);
		$c->set(
			LogsController::class,
			static function ( Container $c ) {
				return new LogsController(
					$c->get(EmailLogRepository::class),
					$c->get(LoggerService::class)
				);
			}
		);
		$c->set(
			SettingsController::class,
			static function ( Container $c ) {
				return new SettingsController(
					$c->get(SettingsService::class),
					$c->get(ConnectionResolver::class),
					$c->get(ConnectionRepository::class),
					$c->get(HealthService::class)
				);
			}
		);
		$c->set(
			TestMailController::class,
			static function ( Container $c ) {
				return new TestMailController($c->get(TestMailService::class));
			}
		);
	}

	/**
	 * Enqueue admin SPA assets.
	 *
	 * @param string $hook Hook suffix.
	 */
	private function enqueueAdminAssets(string $hook): void {
		if (!Capabilities::currentUserCanManage() || !$this->menu) {
			return;
		}

		// The sidebar renders on every admin screen, so its icon rules cannot sit
		// behind the plugin-screen guard below.
		$this->menu->enqueueMenuIcon();

		if (!$this->menu->isPluginScreen($hook)) {
			return;
		}

		$js = KELUNE_SMTP_PATH . 'assets/admin/dist/kelune-smtp-admin.js';
		$css = KELUNE_SMTP_PATH . 'assets/admin/dist/kelune-smtp-admin.css';

		if (is_readable($css)) {
			wp_enqueue_style(
				'kelune-smtp-admin',
				KELUNE_SMTP_URL . 'assets/admin/dist/kelune-smtp-admin.css',
				array(),
				KELUNE_SMTP_VERSION
			);
		}

		if (!is_readable($js)) {
			return;
		}

		wp_enqueue_script(
			'kelune-smtp-admin',
			KELUNE_SMTP_URL . 'assets/admin/dist/kelune-smtp-admin.js',
			array( 'react', 'react-dom', 'react-jsx-runtime', 'wp-i18n', 'wp-element' ),
			KELUNE_SMTP_VERSION,
			true
		);

		wp_set_script_translations('kelune-smtp-admin', 'kelune-smtp', KELUNE_SMTP_PATH . 'languages');

		/** @var ConnectionResolver $resolver */
		$resolver = $this->container->get(ConnectionResolver::class);

		wp_localize_script(
			'kelune-smtp-admin',
			'keluneSmtp',
			array(
				'api_url' => esc_url_raw(rest_url(RestApi::NAMESPACE)),
				'nonce' => wp_create_nonce('wp_rest'),
				'locale' => get_user_locale(),
				'providers' => array_values(ProviderCatalogue::all()),
				'default_connection_id' => $resolver->getDefaultId(),
				'dormant_reason' => $resolver->dormantReason(),
			)
		);
	}

	/**
	 * Container accessor (tests).
	 */
	public function container(): Container {
		return $this->container;
	}
}
