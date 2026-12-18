<?php

/**
 * @file plugins/generic/integraciones/classes/crossref/IntegracionesCrossrefCollector.inc.php
 *
 * Copyright (c) 2026 VLIM
 * Author: David Prudencio
 * Distributed under the GNU GPL v3. See <https://www.gnu.org/licenses/>.
 *
 * @class IntegracionesCrossrefCollector
 * @ingroup plugins_generic_integraciones
 *
 * @brief Reads an article, its issue, its journal and its contributors from
 *        OJS and returns the array IntegracionesCrossrefXml expects.
 */

import('classes.core.Services');

class IntegracionesCrossrefCollector {

	/**
	 * @param Submission $submission
	 * @param Context $context
	 * @param array $depositor {name, email}
	 * @param string|null $crossmarkPolicy DOI of the Crossmark policy page
	 * @return array
	 */
	public function collect($submission, $context, $depositor, $crossmarkPolicy = null) {
		$publication = $submission->getCurrentPublication();
		$locale = $publication->getData('locale') ?: $submission->getData('locale') ?: $context->getPrimaryLocale();
		$request = Application::get()->getRequest();
		$dispatcher = $request->getDispatcher();

		$contributors = array();
		foreach ((array) $publication->getData('authors') as $author) {
			$contributors[] = $this->contributor($author, $locale, 'author');
		}

		$issue = null;
		if ($publication->getData('issueId')) {
			$issue = DAORegistry::getDAO('IssueDAO')->getById($publication->getData('issueId'), $context->getId());
		}
		$issueData = array();
		if ($issue) {
			$issueData = array(
				'volume' => $issue->getVolume() ?: null,
				'number' => $issue->getNumber() ?: null,
				'title' => $issue->getShowTitle() ? $issue->getLocalizedTitle() : null,
				'publicationDate' => $issue->getDatePublished() ? substr($issue->getDatePublished(), 0, 10) : ($issue->getYear() ? (string) $issue->getYear() : null),
				'doi' => $issue->getStoredPubId('doi'),
				'url' => $this->issuePdfUrl($issue),
			);
		}

		$issns = array();
		if ($context->getData('onlineIssn')) $issns[] = array('value' => $context->getData('onlineIssn'), 'type' => 'electronic');
		if ($context->getData('printIssn')) $issns[] = array('value' => $context->getData('printIssn'), 'type' => 'print');

		$crossmark = $crossmarkPolicy ? array(
			'policy' => $crossmarkPolicy,
			'updates' => (array) $publication->getData('crossmarkUpdates'),
		) : null;

		$datePublished = $publication->getData('datePublished')
			?: (isset($issueData['publicationDate']) && strlen($issueData['publicationDate']) === 10 ? $issueData['publicationDate'] : null)
			?: substr(Core::getCurrentDate(), 0, 10);

		return array(
			'batchId' => 'ojs-' . $context->getId() . '-' . $submission->getId() . '-' . time(),
			'timestamp' => date('YmdHis'),
			'depositor' => $depositor,
			'registrant' => $context->getData('publisherInstitution') ?: $context->getLocalizedName(),
			'journal' => array(
				'title' => $context->getLocalizedName(),
				'abbrevTitle' => $context->getLocalizedData('abbreviation'),
				'language' => $context->getPrimaryLocale(),
				'issns' => $issns,
				'url' => $dispatcher->url($request, ROUTE_PAGE, $context->getPath()),
			),
			'issue' => $issueData,
			'article' => array(
				'language' => $locale,
				'title' => trim($this->localized($publication, 'prefix', $locale) . ' ' . $this->localized($publication, 'title', $locale)),
				'subtitle' => $this->localized($publication, 'subtitle', $locale),
				'abstract' => $this->localized($publication, 'abstract', $locale),
				'contributors' => $contributors,
				'publicationDate' => $datePublished,
				'pages' => $this->pages($publication->getData('pages')),
				'doi' => $publication->getStoredPubId('doi'),
				'url' => $this->articlePdfUrl($publication),
				'funders' => (array) $publication->getData('funders'),
				'license' => $publication->getData('licenseUrl') ?: $context->getData('licenseUrl'),
				'citations' => $this->citations($publication->getData('citationsRaw')),
				'crossmark' => $crossmark,
			),
		);
	}

	/**
	 * URL of the article PDF: the DOI opens the file, not the OJS page.
	 */
	public function articlePdfUrl($publication) {
		foreach ((array) $publication->getData('galleys') as $galley) {
			if ($galley->getRemoteURL()) {
				return $galley->getRemoteURL();
			}
		}
		return '';
	}

	/**
	 * URL of the full issue PDF (its remote galley), for an issue with DOI.
	 */
	public function issuePdfUrl($issue) {
		$galleys = DAORegistry::getDAO('IssueGalleyDAO')->getByIssueId($issue->getId());
		foreach ($galleys as $galley) {
			if ($galley->getData('remoteUrl')) {
				return $galley->getData('remoteUrl');
			}
		}
		return '';
	}

	protected function contributor($author, $locale, $role) {
		return array(
			'given' => $this->localized($author, 'givenName', $locale),
			'family' => $this->localized($author, 'familyName', $locale),
			'role' => $role,
			'orcid' => $author->getData('orcid'),
			// The orcidProfile plugin keeps a token only for confirmed iDs
			'orcidAuthenticated' => (string) $author->getData('orcidAccessToken') !== '',
			'affiliation' => $this->localized($author, 'affiliation', $locale),
			'ror' => $author->getData('rorId'),
			'credit' => (array) $author->getData('creditRoles'),
		);
	}

	/**
	 * "1-16" → {first: 1, last: 16}
	 */
	protected function pages($pages) {
		if (!preg_match('/^\s*(\w+)\s*(?:[-–—]\s*(\w+))?\s*$/u', (string) $pages, $m)) {
			return null;
		}
		return array('first' => $m[1], 'last' => isset($m[2]) ? $m[2] : null);
	}

	/**
	 * One reference per line.
	 */
	protected function citations($raw) {
		$lines = preg_split('/\r\n|\r|\n/', (string) $raw);
		return array_values(array_filter(array_map('trim', $lines), 'strlen'));
	}

	/**
	 * Localized value in the given locale, falling back to any locale.
	 */
	protected function localized($object, $key, $locale) {
		$value = $object->getData($key, $locale);
		if ($value === null || $value === '') {
			$value = $object->getData($key);
			if (is_array($value)) {
				$value = '';
				foreach ($object->getData($key) as $candidate) {
					if ($candidate !== null && $candidate !== '') {
						$value = $candidate;
						break;
					}
				}
			}
		}
		return is_string($value) ? $value : '';
	}
}
