<?php
/**
 * @license GPL-2.0-or-later
 * @file
 */
namespace MediaWiki\Extension\MobileApp;

use MediaWiki\Config\Config;
use MediaWiki\SpecialPage\UnlistedSpecialPage;
use MediaWiki\Title\Title;

/**
 * Redirects users based on the configured URLs and the User-Agent header. The
 * Wikipedia app is sent to the main page, while browsers are sent to the
 * configured app store for their platform. If that URL is not configured, the
 * portal URL is used; if the portal URL is also missing, the page returns 404.
 *
 * @ingroup SpecialPage
 * @since 1.47
 */
class MobileAppRedirect extends UnlistedSpecialPage {

	/**
	 * MAX_PARAM_VALUE_LENGTH is an arbitrary upper bound that keeps the redirect Location header
	 * small: real UTM values (source, medium, campaign...) are short identifiers, so longer
	 * values are truncated.
	 */
	private const MAX_PARAM_VALUE_LENGTH = 255;
	private const UTM_PARAM_NAMES = [
		'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'utm_id', 'utm_source_platform'
	];
	private const APP_USER_AGENT_REGEX = '/Wikipedia/i';
	private const IOS_USER_AGENT_REGEX = '/ipad|iphone|ipod/i';
	private const ANDROID_USER_AGENT_REGEX = '/android/i';

	public function __construct(
		private readonly Config $config,
	) {
		parent::__construct( 'MobileAppRedirect' );
	}

	/** @inheritDoc */
	public function getDescription() {
		return $this->msg( 'mobileapp-mobileappredirect-special-title' );
	}

	/** @inheritDoc */
	public function execute( $subPage ) {
		$this->getOutput()->addVaryHeader( 'User-Agent' );
		$this->getOutput()->disableClientCache();
		[ $targetUrl, $platform ] = $this->getTargetUrlAndPlatform();

		if ( $targetUrl === null ) {
			$this->getOutput()->setStatusCode( 404 );
			$this->getOutput()->showErrorPage( 'nosuchspecialpage', 'nospecialpagetext' );
			return;
		}

		$this->redirectWithParameters( $targetUrl, $platform );
	}

	private function getTargetUrlAndPlatform(): array {
		$redirectUrls = $this->config->get( 'MobileAppRedirectUrls' );
		if ( !is_array( $redirectUrls ) ) {
			return [ null, null ];
		}

		$platform = strtolower( $this->getRequest()->getVal( 'platform', '' ) );
		if ( array_key_exists( $platform, $redirectUrls ) ) {
			return [ $redirectUrls[$platform], $platform ];
		} elseif ( $platform !== '' ) {
			return [ null, null ];
		}

		$userAgent = $this->getRequest()->getHeader( 'User-Agent' ) ?: '';
		if ( $this->isWikipediaApp( $userAgent ) ) {
			return [ Title::newMainPage()->getFullURL(), null ];
		}

		$platform = $this->getBrowserPlatform( $userAgent );
		if ( $platform !== null && array_key_exists( $platform, $redirectUrls ) ) {
			return [ $redirectUrls[$platform], $platform ];
		}

		return [ $redirectUrls['portal'] ?? null, null ];
	}

	private function redirectWithParameters( string $url, ?string $platform ): void {
		$parameters = $this->getRequestParametersFilteredByPlatform( $platform );

		if ( $platform === 'android' && !array_key_exists( 'utm_source', $parameters ) ) {
			$refererHost = $this->getRefererHost();
			if ( $refererHost !== null ) {
				$parameters['utm_source'] = $refererHost;
			}
		}

		// The parameters in the configured URL are defaults. Request parameters override them.
		$configQuery = parse_url( $url, PHP_URL_QUERY );
		if ( is_string( $configQuery ) ) {
			$parameters = array_replace( wfCgiToArray( $configQuery ), $parameters );
			$queryStart = strpos( $url, '?' );
			// keep the fragment but drop the query part
			$url = substr( $url, 0, $queryStart ) . substr( $url, $queryStart + 1 + strlen( $configQuery ) );
		}

		$this->getOutput()->redirect( wfAppendQuery( $url, $parameters ) );
	}

	/**
	 * Retrieve platform specific parameters. This way we will filter out Apple tracking params
	 * for android store and vice versa. For default (portal) forward the wprov param.
	 */
	private function getRequestParametersFilteredByPlatform( ?string $platform ): array {
		$allowedKeys = array_flip( match ( $platform ) {
			'ios' => [ 'ct', 'pt', 'mt' ],
			'android' => [ ...self::UTM_PARAM_NAMES, 'referrer' ],
			default => [ ...self::UTM_PARAM_NAMES, 'wprov' ],
		} );

		$parameters = [];
		foreach ( $this->getRequest()->getQueryValuesOnly() as $name => $value ) {
			if ( !is_string( $value ) ) {
				continue;
			}

			$lowerName = strtolower( (string)$name );
			if ( !array_key_exists( $lowerName, $allowedKeys ) ) {
				continue;
			}

			$value = $this->sanitizeParameterValue( $value );
			if ( $value !== '' ) {
				$parameters[$lowerName] = $value;
			}
		}

		return $parameters;
	}

	/**
	 * Drops control characters, rejects invalid UTF-8 and caps the length.
	 * Returns an empty string when nothing usable is left.
	 */
	private function sanitizeParameterValue( string $value ): string {
		if ( !mb_check_encoding( $value, 'UTF-8' ) ) {
			return '';
		}

		$value = trim( preg_replace( '/[\x00-\x1F\x7F]+/', '', $value ) );
		return mb_substr( $value, 0, self::MAX_PARAM_VALUE_LENGTH );
	}

	private function getRefererHost(): ?string {
		$referer = $this->getRequest()->getHeader( 'Referer' ) ?: '';
		if ( $referer === '' || str_contains( $referer, "\0" ) ) {
			return null;
		}

		$urlParts = parse_url( $referer );
		if ( !is_array( $urlParts ) ||
			!isset( $urlParts['scheme'] ) ||
			!isset( $urlParts['host'] ) ||
			!in_array( strtolower( $urlParts['scheme'] ), [ 'http', 'https' ], true )
		) {
			return null;
		}

		$host = strtolower( rtrim( $urlParts['host'], '.' ) );
		return $host === '' ? null : $host;
	}

	private function isWikipediaApp( string $userAgent ): bool {
		return (bool)preg_match( self::APP_USER_AGENT_REGEX, $userAgent );
	}

	private function getBrowserPlatform( string $userAgent ): ?string {
		if ( preg_match( self::IOS_USER_AGENT_REGEX, $userAgent ) ) {
			return 'ios';
		}

		if ( preg_match( self::ANDROID_USER_AGENT_REGEX, $userAgent ) ) {
			return 'android';
		}

		return null;
	}
}
