<?php

/**
 * @file plugins/generic/integraciones/IntegracionesPlugin.inc.php
 *
 * Copyright (c) 2026 VLIM
 * Author: David Prudencio
 * Distributed under the GNU GPL v3. See <https://www.gnu.org/licenses/>.
 *
 * @class IntegracionesPlugin
 * @ingroup plugins_generic_integraciones
 *
 * @brief Connects OJS 3.3 with external services (Crossref and
 *        iThenticate); ORCID is left to the official orcidProfile plugin.
 *        Operated from the ECORFAN backoffice through REST endpoints added
 *        to the core submissions API, without modifying the core.
 */

import('lib.pkp.classes.plugins.GenericPlugin');

class IntegracionesPlugin extends GenericPlugin {

	/**
	 * Services handled by the plugin. Each one is an independent module: a
	 * failure in one never blocks the others.
	 */
	const SERVICES = 'crossref|similarity';

	/**
	 * @copydoc Plugin::register()
	 */
	public function register($category, $path, $mainContextId = null) {
		$success = parent::register($category, $path, $mainContextId);
		if ($success) {
			// Registered unconditionally: generic plugins load before the
			// request context is known, so getEnabled() is checked inside the
			// callback. See APIHandler::setupEndpoints().
			HookRegistry::register('APIHandler::endpoints', array($this, 'addEndpoints'));
			HookRegistry::register('AcronPlugin::parseCronTab', array($this, 'addScheduledTasks'));
			$this->import('classes.IntegracionesSchema');
			IntegracionesSchema::register();
		}
		return $success;
	}

	/**
	 * Hook callback for 'AcronPlugin::parseCronTab'.
	 *
	 * $args = array(&$taskFilesPath)
	 */
	public function addScheduledTasks($hookName, $args) {
		$taskFilesPath =& $args[0];
		$taskFilesPath[] = $this->getPluginPath() . DIRECTORY_SEPARATOR . 'scheduledTasks.xml';
		return false;
	}

	/**
	 * @copydoc Plugin::getInstallMigration()
	 */
	public function getInstallMigration() {
		$this->import('classes.IntegracionesSchemaMigration');
		return new IntegracionesSchemaMigration();
	}

	/**
	 * Hook callback for 'APIHandler::endpoints'.
	 *
	 * $args = array(&$endpoints, $apiHandler)
	 *
	 * Routes hang off the core submissions resource: OJS 3.3 cannot serve a
	 * new API resource from a plugin. The core route GET "/{submissionId}"
	 * has no pattern, so the status lives at "/integraciones/status".
	 *
	 * NOTE: APIHandler keys role assignments by handler *method name*, shared
	 * with the core routes. Every method name used here is distinct from
	 * PKPSubmissionHandler's own.
	 *
	 * @return boolean false, to let other hooks run
	 */
	public function addEndpoints($hookName, $args) {
		$endpoints =& $args[0];
		$handler = $args[1];

		if (!is_a($handler, 'PKPSubmissionHandler')) {
			return false;
		}

		$context = Application::get()->getRequest()->getContext();
		if (!$context || !$this->getEnabled($context->getId())) {
			return false;
		}

		$roles = array(ROLE_ID_MANAGER);
		$base = $handler->getEndpointPattern() . '/integraciones';
		$service = '{service:' . self::SERVICES . '}';

		$articles = '/articles/{submissionId:\d+}';

		$this->import('api.v1.IntegracionesConfigController');
		$config = new IntegracionesConfigController($this);
		$this->route($endpoints, 'GET', $base . '/status', $config, 'integracionesStatus', $roles);
		$this->route($endpoints, 'GET', $base . '/' . $service . '/config', $config, 'integracionesGetConfig', $roles);
		$this->route($endpoints, 'PUT', $base . '/' . $service . '/config', $config, 'integracionesEditConfig', $roles);

		$this->import('api.v1.IntegracionesEnviosController');
		$envios = new IntegracionesEnviosController($this);
		$this->route($endpoints, 'GET', $base . '/envios', $envios, 'integracionesEnvios', $roles);
		$this->route($endpoints, 'GET', $base . '/envios/{envioId:\d+}', $envios, 'integracionesEnvio', $roles);

		$this->import('api.v1.IntegracionesCrossrefController');
		$crossref = new IntegracionesCrossrefController($this);
		$this->route($endpoints, 'GET', $base . '/crossref' . $articles . '/xml', $crossref, 'integracionesCrossrefXml', $roles);
		$this->route($endpoints, 'POST', $base . '/crossref' . $articles . '/deposit', $crossref, 'integracionesCrossrefDeposit', $roles);
		$this->route($endpoints, 'GET', $base . '/crossref' . $articles . '/status', $crossref, 'integracionesCrossrefStatus', $roles);
		$this->route($endpoints, 'GET', $base . '/crossref/citedby', $crossref, 'integracionesCrossrefCitedBy', $roles);

		$this->import('api.v1.IntegracionesSimilarityController');
		$similarity = new IntegracionesSimilarityController($this);
		$this->route($endpoints, 'POST', $base . '/similarity' . $articles . '/check', $similarity, 'integracionesSimilarityCheck', $roles);
		$this->route($endpoints, 'GET', $base . '/similarity' . $articles . '/report', $similarity, 'integracionesSimilarityReport', $roles);

		return false;
	}

	/**
	 * Append one route definition.
	 */
	protected function route(&$endpoints, $method, $pattern, $controller, $action, $roles) {
		$endpoints[$method][] = array(
			'pattern' => $pattern,
			'handler' => array($controller, $action),
			'roles' => $roles,
		);
	}

	/**
	 * @copydoc Plugin::getDisplayName()
	 */
	public function getDisplayName() {
		return __('plugins.generic.integraciones.displayName');
	}

	/**
	 * @copydoc Plugin::getDescription()
	 */
	public function getDescription() {
		return __('plugins.generic.integraciones.description');
	}
}
