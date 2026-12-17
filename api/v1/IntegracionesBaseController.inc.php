<?php

/**
 * @file plugins/generic/integraciones/api/v1/IntegracionesBaseController.inc.php
 *
 * Copyright (c) 2026 VLIM
 * Author: David Prudencio
 * Distributed under the GNU GPL v3. See <https://www.gnu.org/licenses/>.
 *
 * @class IntegracionesBaseController
 * @ingroup plugins_generic_integraciones
 *
 * @brief Shared helpers of the module controllers: current journal, objects
 *        that belong to it, and error responses.
 *
 *        Authorization (manager role + journal) is enforced by the core
 *        PKPSubmissionHandler before any controller method runs.
 */

import('classes.core.Services');
import('plugins.generic.integraciones.classes.IntegracionesSchemaMigration');
import('plugins.generic.integraciones.classes.lib.IntegracionesApiResponse');
import('plugins.generic.integraciones.classes.lib.IntegracionesServiceException');

abstract class IntegracionesBaseController {

	/** @var IntegracionesPlugin */
	protected $plugin;

	public function __construct($plugin) {
		$this->plugin = $plugin;
	}

	protected function context() {
		IntegracionesSchemaMigration::ensure();
		return Application::get()->getRequest()->getContext();
	}

	/**
	 * An article (submission) of the current journal, or null.
	 */
	protected function article($submissionId, $context) {
		$submission = Services::get('submission')->get((int) $submissionId);
		if (!$submission || (int) $submission->getData('contextId') !== (int) $context->getId()) {
			return null;
		}
		return $submission;
	}

	protected function notFound($response) {
		return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
	}

	protected function notConfigured($response, $service) {
		return IntegracionesApiResponse::error($response, 409, 'plugins.generic.integraciones.service.notConfigured', array('service' => $service));
	}

	protected function fromException($response, $service, IntegracionesServiceException $e) {
		if ($e->httpStatus === 502) {
			$payload = array(
				'error' => $e->localeKey,
				'errorMessage' => __($e->localeKey, array('service' => $service)),
				'service' => $service,
				'detail' => $e->detail,
			);
			return $response->withStatus(502)->withJson($payload);
		}
		$payload = array(
			'error' => $e->localeKey,
			'errorMessage' => __($e->localeKey, array('service' => $service)),
		);
		if ($e->detail) $payload['detail'] = $e->detail;
		return $response->withStatus($e->httpStatus)->withJson($payload);
	}
}
