<?php
/**
 * Connections REST controller.
 *
 * @package KeluneSmtp
 */

declare(strict_types=1);

namespace KeluneSmtp\Api\Controllers;

use KeluneSmtp\Mailer\Providers\ProviderCatalogue;
use KeluneSmtp\Mailer\Providers\ProviderFactory;
use KeluneSmtp\Repositories\ConnectionRepository;
use KeluneSmtp\Services\ConnectionResolver;
use KeluneSmtp\Services\HealthService;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Connections CRUD + bulk + health + validate.
 */
final class ConnectionsController extends BaseController {

	/** @var ConnectionRepository */
	private $connections;

	/** @var ConnectionResolver */
	private $resolver;

	/** @var ProviderFactory */
	private $providers;

	/** @var HealthService */
	private $health;

	/**
	 * @param ConnectionRepository $connections Connections.
	 * @param ConnectionResolver $resolver Resolver.
	 * @param ProviderFactory $providers Providers.
	 * @param HealthService $health Health.
	 */
	public function __construct(
		ConnectionRepository $connections,
		ConnectionResolver $resolver,
		ProviderFactory $providers,
		HealthService $health
	) {
		$this->connections = $connections;
		$this->resolver = $resolver;
		$this->providers = $providers;
		$this->health = $health;
	}

	/**
	 * List connections.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function index(WP_REST_Request $request) {
		$args = array(
			'page' => (int) $request->get_param('page'),
			'per_page' => (int) $request->get_param('per_page'),
			'search' => (string) $request->get_param('search'),
			'provider' => (string) $request->get_param('provider'),
			'status' => (string) $request->get_param('status'),
			'orderby' => (string) $request->get_param('orderby'),
			'order' => (string) $request->get_param('order'),
		);

		$defaultId = $this->resolver->getDefaultId();
		$items = array();
		foreach ($this->connections->query($args) as $conn) {
			$items[] = $this->connectionToApi($conn, $defaultId);
		}

		$response = $this->paginated(
			$items,
			$this->connections->count($args),
			max(1, $args['page'] ?: 1),
			max(1, $args['per_page'] ?: 20)
		);
		$data = $response->get_data();
		$data['default_connection_id'] = $defaultId;
		$response->set_data($data);
		return $response;
	}

	/**
	 * Create.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create(WP_REST_Request $request) {
		$data = $this->collectPayload($request);
		$err = $this->validatePayload($data, 0);
		if (is_wp_error($err)) {
			return $err;
		}

		$id = $this->connections->insert($data);
		if (!$id) {
			return $this->error('kelune_smtp_create_failed', __('Could not create connection.', 'kelune-smtp'), 500);
		}

		$this->resolver->flushMemo();
		$this->resolver->getDefaultId();

		$conn = $this->connections->find((int) $id, true);
		if (!$conn) {
			return $this->error('kelune_smtp_not_found', __('Connection was created but could not be read back.', 'kelune-smtp'), 500);
		}

		return $this->success(
			$this->connectionToApi($conn, $this->resolver->getDefaultId()),
			__('Connection created.', 'kelune-smtp'),
			201
		);
	}

	/**
	 * Single.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function show(WP_REST_Request $request) {
		$conn = $this->connections->find((int) $request->get_param('id'), true);
		if (!$conn) {
			return $this->error('kelune_smtp_not_found', __('Connection not found.', 'kelune-smtp'), 404);
		}
		return $this->success($this->connectionToApi($conn, $this->resolver->getDefaultId()));
	}

	/**
	 * Update.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update(WP_REST_Request $request) {
		$id = (int) $request->get_param('id');
		$conn = $this->connections->find($id, true);
		if (!$conn) {
			return $this->error('kelune_smtp_not_found', __('Connection not found.', 'kelune-smtp'), 404);
		}

		$data = $this->collectPayload($request, true);
		$err = $this->validatePayload($data, $id, true);
		if (is_wp_error($err)) {
			return $err;
		}

		$this->connections->update($id, $data);
		$this->resolver->flushMemo();
		$this->resolver->getDefaultId();

		$updated = $this->connections->find($id, true);
		if (!$updated) {
			return $this->error('kelune_smtp_not_found', __('Connection not found.', 'kelune-smtp'), 404);
		}

		return $this->success(
			$this->connectionToApi($updated, $this->resolver->getDefaultId()),
			__('Connection updated.', 'kelune-smtp')
		);
	}

	/**
	 * Delete.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function destroy(WP_REST_Request $request) {
		$id = (int) $request->get_param('id');
		$conn = $this->connections->find($id, false);
		if (!$conn) {
			return $this->error('kelune_smtp_not_found', __('Connection not found.', 'kelune-smtp'), 404);
		}
		$this->connections->delete($id);
		$this->resolver->repairAfterDelete($id);
		return $this->success(null, __('Connection deleted.', 'kelune-smtp'));
	}

	/**
	 * Bulk actions.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function bulk(WP_REST_Request $request) {
		$action = (string) $request->get_param('action');
		$ids = array_map('absint', (array) $request->get_param('ids'));
		$ids = array_values(array_filter($ids));

		if (!$ids) {
			return $this->error('kelune_smtp_invalid', __('No connections selected.', 'kelune-smtp'));
		}

		$count = 0;
		switch ($action) {
			case 'activate':
				$count = $this->connections->setActiveBulk($ids, 1);
				break;
			case 'deactivate':
				$count = $this->connections->setActiveBulk($ids, 0);
				break;
			case 'delete':
				foreach ($ids as $id) {
					$this->connections->delete($id);
					$this->resolver->repairAfterDelete($id);
					++$count;
				}
				break;
			default:
				return $this->error('kelune_smtp_invalid', __('Invalid bulk action.', 'kelune-smtp'));
		}

		$this->resolver->flushMemo();
		$this->resolver->getDefaultId();

		return $this->success(
			array( 'affected' => $count ),
			sprintf(
				/* translators: %d: number of connections */
				_n('%d connection updated.', '%d connections updated.', $count, 'kelune-smtp'),
				$count
			)
		);
	}

	/**
	 * Set default.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function setDefault(WP_REST_Request $request) {
		$id = (int) $request->get_param('id');
		if (!$this->resolver->setDefault($id)) {
			return $this->error('kelune_smtp_invalid', __('Connection must exist and be active to set as default.', 'kelune-smtp'));
		}
		$conn = $this->connections->find($id, true);
		if (!$conn) {
			return $this->error('kelune_smtp_not_found', __('Connection not found.', 'kelune-smtp'), 404);
		}

		return $this->success($this->connectionToApi($conn, $id), __('Default connection updated.', 'kelune-smtp'));
	}

	/**
	 * Health probe.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function health(WP_REST_Request $request) {
		$result = $this->health->checkConnection((int) $request->get_param('id'));
		$conn = $this->connections->find((int) $request->get_param('id'), true);
		return $this->success(
			array(
				'result' => $result,
				'connection' => $conn ? $this->connectionToApi($conn, $this->resolver->getDefaultId()) : null,
			),
			$result['message']
		);
	}

	/**
	 * Validate credentials without saving.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function validate(WP_REST_Request $request) {
		$provider = sanitize_key((string) $request->get_param('provider'));
		$driver = $this->providers->make($provider);
		if (!$driver) {
			return $this->error('kelune_smtp_invalid', __('Unknown provider.', 'kelune-smtp'));
		}
		$errors = $driver->validate(ProviderCatalogue::sanitizeSettings($provider, (array) $request->get_param('settings')));
		if ($errors) {
			return $this->error(
				'kelune_smtp_validation',
				__('Validation failed.', 'kelune-smtp'),
				422,
				array( 'errors' => $errors )
			);
		}
		return $this->success(array( 'valid' => true ), __('Credentials look valid.', 'kelune-smtp'));
	}

	/**
	 * Provider catalogue.
	 * @return WP_REST_Response
	 */
	public function providers() {
		return $this->success(array_values(ProviderCatalogue::all()));
	}

	/**
	 * Collect create/update payload.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param bool $partial Partial update.
	 * @return array<string,mixed>
	 */
	private function collectPayload(WP_REST_Request $request, bool $partial = false): array {
		$data = array();
		$map = array(
			'title' => 'title',
			'provider' => 'provider',
			'sender_email' => 'sender_email',
			'sender_name' => 'sender_name',
			'force_from_email' => 'force_from_email',
			'force_from_name' => 'force_from_name',
			'return_path' => 'return_path',
			'settings' => 'settings',
			'is_active' => 'is_active',
		);
		foreach ($map as $param => $key) {
			if ($partial && null === $request->get_param($param)) {
				continue;
			}
			$data[ $key ] = $request->get_param($param);
		}
		if (isset($data['provider'])) {
			$data['provider'] = sanitize_key((string) $data['provider']);
		}
		if (isset($data['title'])) {
			$data['title'] = sanitize_text_field((string) $data['title']);
		}
		if (isset($data['sender_email'])) {
			$data['sender_email'] = sanitize_email((string) $data['sender_email']);
		}
		if (isset($data['sender_name'])) {
			$data['sender_name'] = sanitize_text_field((string) $data['sender_name']);
		}
		if (array_key_exists('settings', $data)) {
			$provider = isset($data['provider']) ? (string) $data['provider'] : $this->providerOf((int) $request->get_param('id'));
			$data['settings'] = ProviderCatalogue::sanitizeSettings($provider, (array) $data['settings']);
		}
		return $data;
	}

	/**
	 * Provider already stored on a connection, or '' when there is none.
	 *
	 * @param int $id Connection id.
	 */
	private function providerOf(int $id): string {
		if ($id < 1) {
			return '';
		}
		$existing = $this->connections->find($id, false);

		return $existing ? $existing->provider : '';
	}

	/**
	 * The settings a write will actually leave in the row.
	 *
	 * A partial update carries only the keys the client sent, so validating the
	 * fragment alone would report saved fields as missing. Mirrors
	 * mergeSettingsKeepingSecrets(), including "an emptied secret keeps the stored one".
	 *
	 * @param array<string,mixed> $incoming Sanitized incoming settings.
	 * @param int $id Connection being updated, or 0 on create.
	 * @param bool $partial Whether this is a partial update.
	 * @return array<string,mixed>
	 */
	private function effectiveSettings(array $incoming, int $id, bool $partial): array {
		if (!$partial || $id < 1) {
			return $incoming;
		}

		$existing = $this->connections->find($id, true);
		if (!$existing) {
			return $incoming;
		}

		$merged = array_merge($existing->settings, $incoming);
		foreach (array( 'password', 'secret_key', 'api_key' ) as $secret) {
			if (array_key_exists($secret, $incoming) && '' === (string) $incoming[ $secret ]) {
				$merged[ $secret ] = $existing->settings[ $secret ] ?? '';
			}
		}

		return $merged;
	}

	/**
	 * Validate payload.
	 *
	 * @param array<string,mixed> $data Data.
	 * @param int $exclude Exclude id for uniqueness.
	 * @param bool $partial Partial.
	 * @return true|\WP_Error
	 */
	private function validatePayload(array $data, int $exclude = 0, bool $partial = false) {
		if (!$partial || isset($data['provider'])) {
			$provider = (string) ( $data['provider'] ?? '' );
			if (!in_array($provider, ProviderCatalogue::keys(), true)) {
				return $this->error('kelune_smtp_invalid', __('Invalid provider.', 'kelune-smtp'), 422, array( 'errors' => array( 'provider' => __('Invalid provider.', 'kelune-smtp') ) ));
			}
			// Credentials do not carry across providers; the form disables the field too.
			$stored = $this->providerOf($exclude);
			if ('' !== $stored && $provider !== $stored) {
				return $this->error(
					'kelune_smtp_invalid',
					__('The provider of an existing connection cannot be changed.', 'kelune-smtp'),
					422,
					array( 'errors' => array( 'provider' => __('The provider of an existing connection cannot be changed.', 'kelune-smtp') ) )
				);
			}
		}
		if (!$partial || isset($data['title'])) {
			if ('' === trim((string) ( $data['title'] ?? '' ))) {
				return $this->error('kelune_smtp_invalid', __('Title is required.', 'kelune-smtp'), 422, array( 'errors' => array( 'title' => __('Title is required.', 'kelune-smtp') ) ));
			}
		}
		if (!$partial || isset($data['sender_email'])) {
			$email = (string) ( $data['sender_email'] ?? '' );
			if (!is_email($email)) {
				return $this->error('kelune_smtp_invalid', __('A valid sender email is required.', 'kelune-smtp'), 422, array( 'errors' => array( 'sender_email' => __('A valid sender email is required.', 'kelune-smtp') ) ));
			}
			$conflict = $this->connections->findConflictBySenderEmail($email, $exclude);
			if ($conflict) {
				return $this->error(
					'kelune_smtp_conflict',
					sprintf(
						/* translators: %s: existing connection title */
						__('Sender email is already used by “%s”.', 'kelune-smtp'),
						$conflict->title
					),
					422,
					array(
						'errors' => array(
							'sender_email' => sprintf(
								/* translators: %s: existing connection title */
								__('Sender email is already used by “%s”.', 'kelune-smtp'),
								$conflict->title
							),
						),
					)
				);
			}
		}

		if (array_key_exists('settings', $data)) {
			$provider = isset($data['provider']) ? (string) $data['provider'] : $this->providerOf($exclude);
			$driver = '' !== $provider ? $this->providers->make($provider) : null;
			if ($driver) {
				$errors = $driver->validate($this->effectiveSettings((array) $data['settings'], $exclude, $partial));
				if ($errors) {
					return $this->error('kelune_smtp_validation', __('Validation failed.', 'kelune-smtp'), 422, array( 'errors' => $errors ));
				}
			}
		}

		return true;
	}
}
