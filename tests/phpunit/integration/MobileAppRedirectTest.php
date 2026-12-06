<?php

namespace MediaWiki\Extension\MobileApp\Tests\Integration;

use MediaWiki\Request\FauxRequest;
use MediaWiki\Tests\Specials\SpecialPageTestBase;
use MediaWiki\Title\Title;

/**
 * @covers \MediaWiki\Extension\MobileApp\MobileAppRedirect
 * @group Database
 */
class MobileAppRedirectTest extends SpecialPageTestBase {

	private const IOS_URL = 'https://apps.apple.com/app/wikipedia/id324715238';
	private const ANDROID_URL = 'https://play.google.com/store/apps/details?id=org.wikipedia';
	private const WIKIPEDIA_PORTAL_URL = 'https://www.wikipedia.org';

	protected function setUp(): void {
		parent::setUp();

		$this->overrideConfigValues( [
			'MobileAppRedirectUrls' => [
				'ios' => self::IOS_URL,
				'android' => self::ANDROID_URL,
				'portal' => self::WIKIPEDIA_PORTAL_URL,
			],
		] );
	}

	protected function newSpecialPage() {
		return new \MediaWiki\Extension\MobileApp\MobileAppRedirect(
			$this->getServiceContainer()->getMainConfig()
		);
	}

	private function execute(
		string $userAgent,
		string $language = 'qqx',
		array $queryValues = [],
		?string $referer = null
	): array {
		$request = new FauxRequest( $queryValues );
		$request->setHeader( 'User-Agent', $userAgent );
		if ( $referer !== null ) {
			$request->setHeader( 'Referer', $referer );
		}

		return $this->executeSpecialPage( '', $request, $language, null, true );
	}

	private static function mainPageUrl( string $query ): string {
		$url = Title::newMainPage()->getFullURL();
		return $url . ( str_contains( $url, '?' ) ? '&' : '?' ) . $query;
	}

	public static function provideUserAgents(): iterable {
		yield 'Android Wikipedia app' => [
			'WikipediaApp/2.7.50411-r-2024-05-29 (Android 14; Pixel 8)',
			Title::newMainPage()->getFullURL(),
		];
		yield 'iOS Wikipedia app' => [
			'Wikipedia/7.5.1 (iOS 17.5; iPhone)',
			Title::newMainPage()->getFullURL(),
		];
		yield 'iPhone' => [
			'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X)',
			self::IOS_URL,
		];
		yield 'Android' => [
			'Mozilla/5.0 (Linux; Android 14; Pixel 8)',
			self::ANDROID_URL,
		];
		yield 'unrecognized platform' => [
			'Mozilla/5.0 (Windows NT 10.0; Win64; x64)',
			self::WIKIPEDIA_PORTAL_URL,
		];
		yield 'empty user agent' => [ '', self::WIKIPEDIA_PORTAL_URL ];
	}

	/** @dataProvider provideUserAgents */
	public function testRedirectsBasedOnUserAgent( string $userAgent, string $expectedUrl ): void {
		[ , $response ] = $this->execute( $userAgent );

		$this->assertSame( $expectedUrl, $response->getHeader( 'location' ) );
	}

	public static function provideSupportedPlatforms(): iterable {
		$ios = self::IOS_URL;
		$android = self::ANDROID_URL;

		yield 'platform=ios with desktop user agent' => [
			'ios',
			'Mozilla/5.0 (Windows NT 10.0; Win64; x64)',
			$ios,
		];
		yield 'platform=ios with Android user agent' => [
			'ios',
			'Mozilla/5.0 (Linux; Android 14; Pixel 8)',
			$ios,
		];
		yield 'platform=ios with empty user agent' => [
			'ios',
			'',
			$ios,
		];
		yield 'platform=ios with Wikipedia app user agent' => [
			'ios',
			'WikipediaApp/2.7.50411-r-2024-05-29 (Android 14; Pixel 8)',
			$ios,
		];
		yield 'platform=iOS case insensitive' => [
			'iOS',
			'Mozilla/5.0 (Windows NT 10.0; Win64; x64)',
			$ios,
		];
		yield 'platform=android with desktop user agent' => [
			'android',
			'Mozilla/5.0 (Windows NT 10.0; Win64; x64)',
			$android,
		];
		yield 'platform=android with iPhone user agent' => [
			'android',
			'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X)',
			$android,
		];
		yield 'platform=android with empty user agent' => [
			'android',
			'',
			$android,
		];
		yield 'platform=android with Wikipedia app user agent' => [
			'android',
			'WikipediaApp/2.7.50411-r-2024-05-29 (Android 14; Pixel 8)',
			$android,
		];
		yield 'platform=ANDROID case insensitive' => [
			'ANDROID',
			'Mozilla/5.0 (Windows NT 10.0; Win64; x64)',
			$android,
		];
	}

	/** @dataProvider provideSupportedPlatforms */
	public function testRedirectsBasedOnPlatformParam(
		string $platform,
		string $userAgent,
		string $expectedUrl
	): void {
		[ , $response ] = $this->execute( $userAgent, 'qqx', [ 'platform' => $platform ] );

		$this->assertSame( $expectedUrl, $response->getHeader( 'location' ) );
	}

	public static function provideUnsupportedPlatforms(): iterable {
		yield 'unsupported platform with iPhone user agent' => [
			'windows',
			'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X)',
		];
		yield 'unsupported platform with Android user agent' => [
			'windows',
			'Mozilla/5.0 (Linux; Android 14; Pixel 8)',
		];
		yield 'unsupported platform with desktop user agent' => [
			'windows',
			'Mozilla/5.0 (Windows NT 10.0; Win64; x64)',
		];
		yield 'unsupported platform with Wikipedia app user agent' => [
			'invalid',
			'WikipediaApp/2.7.50411-r-2024-05-29 (Android 14; Pixel 8)',
		];
		yield 'unsupported platform with empty user agent' => [
			'invalid',
			'',
		];
	}

	/** @dataProvider provideUnsupportedPlatforms */
	public function testReturns404WhenPlatformIsUnsupported(
		string $platform,
		string $userAgent
	): void {
		[ , $response ] = $this->execute( $userAgent, 'qqx', [ 'platform' => $platform ] );

		$this->assertSame( 404, $response->getStatusCode() );
		$this->assertNull( $response->getHeader( 'location' ) );
	}

	public function testReturns404WhenPlatformIsNotConfigured(): void {
		$this->overrideConfigValues( [
			'MobileAppRedirectUrls' => [
				'android' => self::ANDROID_URL,
				'portal' => self::WIKIPEDIA_PORTAL_URL,
			],
		] );

		[ , $response ] = $this->execute(
			'Mozilla/5.0 (Windows NT 10.0; Win64; x64)',
			'qqx',
			[ 'platform' => 'ios' ]
		);

		$this->assertSame( 404, $response->getStatusCode() );
		$this->assertNull( $response->getHeader( 'location' ) );
	}

	public function testEmptyPlatformParamFallsBackToUserAgent(): void {
		[ , $response ] = $this->execute(
			'Mozilla/5.0 (Linux; Android 14; Pixel 8)',
			'qqx',
			[ 'platform' => '' ]
		);

		$this->assertSame( self::ANDROID_URL, $response->getHeader( 'location' ) );

		[ , $desktopResponse ] = $this->execute(
			'Mozilla/5.0 (Windows NT 10.0; Win64; x64)',
			'qqx',
			[ 'platform' => '' ]
		);

		$this->assertSame( self::WIKIPEDIA_PORTAL_URL, $desktopResponse->getHeader( 'location' ) );
	}

	public function testPassesUtmParametersToAndroidReferrer(): void {
		$queryValues = [
			'utm_source' => 'discord',
			'utm_campaign' => 'fall campaign & extra',
			'not_utm' => 'ignored',
			'referrer' => 'tracking_for_app',
		];

		[ , $androidResponse ] = $this->execute(
			'Mozilla/5.0 (Linux; Android 14; Pixel 8)',
			'qqx',
			$queryValues,
			'https://ignored.example/private'
		);
		$this->assertSame(
			self::ANDROID_URL .
				'&utm_source=discord&utm_campaign=fall+campaign+%26+extra&referrer=tracking_for_app',
			$androidResponse->getHeader( 'location' )
		);
	}

	public function testIosIgnoresUtmAndOnlyPassesCampaignTokens(): void {
		$queryValues = [
			'utm_source' => 'discord',
			'utm_campaign' => 'fall campaign & extra',
		];

		[ , $ignoresUtmResponse ] = $this->execute(
			'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X)',
			'qqx',
			$queryValues
		);
		$this->assertSame( self::IOS_URL, $ignoresUtmResponse->getHeader( 'location' ) );

		[ , $campaignTokensResponse ] = $this->execute(
			'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X)',
			'qqx',
			[ 'ct' => 'test', 'pt' => '123' ]
		);
		$this->assertSame(
			self::IOS_URL . '?ct=test&pt=123', $campaignTokensResponse->getHeader( 'location' )
		);
	}

	public function testSanitizesUtmParameters(): void {
		$queryValues = [
			'utm_source' => "dis\r\ncord\0 ",
			'utm_campaign' => str_repeat( 'a', 300 ),
			'utm_medium' => "\xC3\x28",
			'utm_term' => "\r\n",
			'utm_content' => [ 'array' ],
		];

		[ , $response ] = $this->execute(
			'Mozilla/5.0 (Windows NT 10.0; Win64; x64)', 'qqx', $queryValues
		);

		$this->assertSame(
			self::WIKIPEDIA_PORTAL_URL . '?utm_source=discord&utm_campaign=' . str_repeat( 'a', 255 ),
			$response->getHeader( 'location' )
		);
	}

	public function testIncomingIdDoesNotOverrideGooglePlayAppId(): void {
		[ , $response ] = $this->execute(
			'Mozilla/5.0 (Linux; Android 14; Pixel 8)',
			'qqx',
			[ 'id' => 'another.app', 'utm_source' => 'example' ]
		);

		$this->assertSame(
			self::ANDROID_URL . '&utm_source=example',
			$response->getHeader( 'location' )
		);
	}

	public static function provideConfigUrlDefaults(): iterable {
		yield 'config value is used as default' => [
			[ 'ct' => 'campaign' ],
			self::IOS_URL . '?pt=config&mt=8&ct=campaign#fragment',
		];
		yield 'request value overrides config value' => [
			[ 'pt' => 'user', 'ct' => 'campaign' ],
			self::IOS_URL . '?pt=user&mt=8&ct=campaign#fragment',
		];
		yield 'no request values' => [
			[],
			self::IOS_URL . '?pt=config&mt=8#fragment',
		];
	}

	/** @dataProvider provideConfigUrlDefaults */
	public function testConfigUrlParametersAreDefaults( array $queryValues, string $expectedUrl ): void {
		$this->overrideConfigValues( [
			'MobileAppRedirectUrls' => [
				'ios' => self::IOS_URL . '?pt=config&mt=8#fragment',
			],
		] );

		[ , $response ] = $this->execute(
			'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X)',
			'qqx',
			$queryValues
		);

		$this->assertSame( $expectedUrl, $response->getHeader( 'location' ) );
	}

	public static function provideAppStoreDestinations(): iterable {
		yield 'Android store' => [ 'Mozilla/5.0 (Linux; Android 14; Pixel 8)' ];
		yield 'iOS store' => [ 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X)' ];
	}

	/** @dataProvider provideAppStoreDestinations */
	public function testIncomingWprovIsDroppedForAppStores( string $userAgent ): void {
		[ , $response ] = $this->execute(
			$userAgent,
			'qqx',
			[ 'wprov' => 'example & source', 'utm_source' => 'example' ]
		);

		$this->assertStringNotContainsString( 'wprov', $response->getHeader( 'location' ) );
	}

	public static function provideOwnInfrastructureDestinations(): iterable {
		yield 'portal' => [ 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)' ];
		yield 'Wikipedia app main page' => [ 'WikipediaApp/2.7.50411-r-2024-05-29 (Android 14; Pixel 8)' ];
	}

	/** @dataProvider provideOwnInfrastructureDestinations */
	public function testIncomingWprovIsKeptForOwnInfrastructure( string $userAgent ): void {
		[ , $response ] = $this->execute(
			$userAgent,
			'qqx',
			[ 'wprov' => 'example' ]
		);

		$this->assertStringContainsString( 'wprov=example', $response->getHeader( 'location' ) );
	}

	public function testPassesUtmToWikipediaAppMainPageRedirect(): void {
		[ , $response ] = $this->execute(
			'WikipediaApp/2.7.50411-r-2024-05-29 (Android 14; Pixel 8)',
			'qqx',
			[ 'utm_campaign' => 'campaign' ]
		);

		$this->assertSame(
			self::mainPageUrl( 'utm_campaign=campaign' ),
			$response->getHeader( 'location' )
		);
	}

	public static function provideMissingOrEmptyUtmSource(): iterable {
		$windows = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)';
		$android = 'Mozilla/5.0 (Linux; Android 14; Pixel 8)';
		$iphone = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X)';
		$referer = 'https://Example.COM.:8443/a/path?private=value#fragment';
		$portalUrl = self::WIKIPEDIA_PORTAL_URL . '?utm_campaign=campaign';

		yield 'no utm_source, no Referer' => [
			$windows, [ 'utm_campaign' => 'campaign' ], null, $portalUrl,
		];
		yield 'empty utm_source, no Referer' => [
			$windows, [ 'utm_campaign' => 'campaign', 'utm_source' => '' ], null, $portalUrl,
		];
		yield 'utm_source with only control characters, no Referer' => [
			$windows, [ 'utm_campaign' => 'campaign', 'utm_source' => "\r\n" ], null, $portalUrl,
		];
		yield 'no utm_source, Referer' => [
			$windows, [ 'utm_campaign' => 'campaign' ], $referer, $portalUrl,
		];
		yield 'empty utm_source, Referer' => [
			$windows, [ 'utm_campaign' => 'campaign', 'utm_source' => '' ], $referer, $portalUrl,
		];
		yield 'no utm_source, malformed Referer' => [
			$windows, [ 'utm_campaign' => 'campaign' ], 'not a URL', $portalUrl,
		];
		yield 'no UTM parameters, Referer, Android store' => [
			$android, [], $referer, self::ANDROID_URL . '&utm_source=example.com',
		];
		yield 'no UTM parameters, Referer, iOS store' => [
			$iphone, [], $referer, self::IOS_URL,
		];
		yield 'no UTM parameters, malformed Referer, Android store' => [
			$android, [], 'not a URL', self::ANDROID_URL,
		];
	}

	/** @dataProvider provideMissingOrEmptyUtmSource */
	public function testUsesRefererOnlyForAndroidWhenUtmSourceIsMissingOrEmpty(
		string $userAgent,
		array $queryValues,
		?string $referer,
		string $expectedUrl
	): void {
		[ , $response ] = $this->execute( $userAgent, 'qqx', $queryValues, $referer );

		$this->assertSame( $expectedUrl, $response->getHeader( 'location' ) );
	}

	public function testUtmParameterNamesAreCaseInsensitive(): void {
		[ , $response ] = $this->execute(
			'Mozilla/5.0 (Windows NT 10.0; Win64; x64)',
			'qqx',
			[ 'UTM_SOURCE' => 'discord' ]
		);

		$this->assertSame(
			self::WIKIPEDIA_PORTAL_URL . '?utm_source=discord',
			$response->getHeader( 'location' )
		);
	}

	public function testFallsBackToPortalWhenStoreIsNotConfigured(): void {
		$this->overrideConfigValue( 'MobileAppRedirectUrls', [ 'portal' => self::WIKIPEDIA_PORTAL_URL ] );

		[ , $response ] = $this->execute(
			'Mozilla/5.0 (Linux; Android 14; Pixel 8)',
			'qqx',
			[ 'utm_source' => 'example' ]
		);

		$this->assertSame(
			self::WIKIPEDIA_PORTAL_URL . '?utm_source=example',
			$response->getHeader( 'location' )
		);
	}

	public function testReturns404WhenRedirectUrlsAreNotConfigured(): void {
		$this->overrideConfigValue( 'MobileAppRedirectUrls', false );

		[ , $response ] = $this->execute( '', 'en' );

		$this->assertSame( 404, $response->getStatusCode() );
		$this->assertNull( $response->getHeader( 'location' ) );
	}

	public function testReturns404WhenPortalIsNotConfigured(): void {
		$this->overrideConfigValue( 'MobileAppRedirectUrls', [] );

		[ , $response ] = $this->execute( '' );

		$this->assertSame( 404, $response->getStatusCode() );
		$this->assertNull( $response->getHeader( 'location' ) );
	}

	public function testHeadersPreventUserAgentSpecificRedirectCaching(): void {
		[ , $response ] = $this->execute( 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)' );

		$this->assertStringContainsString( 'User-Agent', $response->getHeader( 'vary' ) );
		$this->assertStringContainsString( 'no-store', $response->getHeader( 'cache-control' ) );
	}

	public function testUsesPrefixedTitleMessage(): void {
		$page = $this->getServiceContainer()->getSpecialPageFactory()->getPage( 'MobileAppRedirect' );

		$this->assertSame(
			'mobileapp-mobileappredirect-special-title',
			$page->getDescription()->getKey()
		);
	}
}
