<?php
/**
 * Database schema migrator.
 *
 * @package KeluneSmtp
 */

declare(strict_types=1);

namespace KeluneSmtp\Database;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Creates and upgrades plugin tables via dbDelta.
 */
final class Migrator {

	/**
	 * Connections table name (with prefix).
	 */
	public static function connectionsTable(): string {
		global $wpdb;
		return $wpdb->prefix . 'kelunesmtp_connections';
	}

	/**
	 * Email logs table name (with prefix).
	 */
	public static function logsTable(): string {
		global $wpdb;
		return $wpdb->prefix . 'kelunesmtp_email_logs';
	}

	/**
	 * Run migrations.
	 */
	public static function migrate(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$conn = self::connectionsTable();
		$logs = self::logsTable();

		$sql_connections = "CREATE TABLE {$conn} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			title VARCHAR(191) NOT NULL,
			provider VARCHAR(20) NOT NULL,
			sender_email VARCHAR(191) NOT NULL,
			sender_name VARCHAR(191) NOT NULL DEFAULT '',
			force_from_email TINYINT(1) NOT NULL DEFAULT 1,
			force_from_name TINYINT(1) NOT NULL DEFAULT 0,
			return_path TINYINT(1) NOT NULL DEFAULT 1,
			settings LONGTEXT NULL,
			is_active TINYINT(1) NOT NULL DEFAULT 1,
			health_status VARCHAR(20) NOT NULL DEFAULT 'unknown',
			health_message TEXT NULL,
			health_checked_at DATETIME NULL,
			last_used_at DATETIME NULL,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY (id),
			UNIQUE KEY sender_email (sender_email),
			KEY provider (provider),
			KEY is_active_id (is_active, id)
		) {$charset};";

		$sql_logs = "CREATE TABLE {$logs} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			connection_id BIGINT UNSIGNED NULL,
			provider VARCHAR(20) NULL,
			from_email VARCHAR(191) NULL,
			from_name VARCHAR(191) NULL,
			to_primary VARCHAR(191) NULL,
			recipients LONGTEXT NULL,
			subject VARCHAR(500) NULL,
			body LONGTEXT NULL,
			headers LONGTEXT NULL,
			attachments LONGTEXT NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'sent',
			response LONGTEXT NULL,
			extra LONGTEXT NULL,
			resent_count INT UNSIGNED NOT NULL DEFAULT 0,
			source VARCHAR(191) NULL,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY (id),
			KEY created_at_status (created_at, status),
			KEY status_created_at (status, created_at),
			KEY connection_id (connection_id),
			KEY provider (provider)
		) {$charset};";

		dbDelta($sql_connections);
		dbDelta($sql_logs);

		update_option('kelune_smtp_db_version', KELUNE_SMTP_DB_VERSION, false);
	}

	/**
	 * Ensure schema is current (runs on admin init when version drifts).
	 */
	public static function maybeUpgrade(): void {
		$installed = get_option('kelune_smtp_db_version', '');
		if ($installed !== KELUNE_SMTP_DB_VERSION) {
			self::migrate();
		}
	}
}
