<?php
/**
 * Tiny service locator / DI container.
 *
 * @package KeluneSmtp
 */

declare(strict_types=1);

namespace KeluneSmtp\Core;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Lazy service container.
 */
final class Container {

	/**
	 * Factories keyed by id.
	 *
	 * @var array<string,callable>
	 */
	private $factories = array();

	/**
	 * Resolved instances.
	 *
	 * @var array<string,object>
	 */
	private $instances = array();

	/**
	 * Register a factory.
	 *
	 * @param string $id Service id.
	 * @param callable $factory Factory receiving the container.
	 */
	public function set(string $id, callable $factory): void {
		$this->factories[ $id ] = $factory;
		unset($this->instances[ $id ]);
	}

	/**
	 * Resolve a service.
	 *
	 * @template T of object
	 * @param class-string<T> $id Service id.
	 * @return T
	 */
	public function get(string $id) {
		if (!isset($this->instances[ $id ])) {
			if (!isset($this->factories[ $id ])) {
				throw new \RuntimeException(esc_html(sprintf('Unknown service: %s', $id)));
			}

			$this->instances[ $id ] = ($this->factories[ $id ])($this);
		}

		/** @var T $instance */
		$instance = $this->instances[ $id ];

		return $instance;
	}
}
