<?php
use YellowTree\GeoipDetect\DataSources\DataSourceRegistry;

class IpWhoSourceTest extends WP_UnitTestCase_GeoIP_Detect {

	protected $response;
	protected $requestUrl;
	protected $requestArgs;

	public function set_up() {
		parent::set_up();

		$this->response = null;
		$this->requestUrl = null;
		$this->requestArgs = null;
		$this->getSource()->saveParameters([ 'options_ipwho' => [ 'key' => 'test-key' ] ]);
		add_filter('pre_http_request', [ $this, 'filter_mock_http' ], 101, 3);
	}

	public function tear_down() {
		remove_filter('pre_http_request', [ $this, 'filter_mock_http' ], 101);
		$this->getSource()->saveParameters([ 'options_ipwho' => [ 'key' => '' ] ]);

		parent::tear_down();
	}

	public function filter_mock_http($pre, $args, $url) {
		$this->requestUrl = $url;
		$this->requestArgs = $args;
		return $this->response;
	}

	protected function getSource() {
		return DataSourceRegistry::getInstance()->getSource('ipwho');
	}

	protected function mockReply($code, $fixture) {
		$this->response = [
			'headers'  => [],
			'response' => [ 'code' => $code, 'message' => '' ],
			'body'     => file_get_contents(__DIR__ . '/fixture_ipwho_' . $fixture . '.json'),
			'cookies'  => [],
		];
	}

	protected function lookup($ip) {
		return geoip_detect2_get_info_from_ip($ip, [ 'en' ], [ 'source' => 'ipwho', 'skipCache' => true ]);
	}

	public function testNeedsAnApiKey() {
		$this->assertTrue($this->getSource()->isWorking());

		$this->getSource()->saveParameters([ 'options_ipwho' => [ 'key' => '' ] ]);
		$this->assertFalse($this->getSource()->isWorking());
	}

	public function testKeyIsSavedUnchanged() {
		$this->getSource()->saveParameters([ 'options_ipwho' => [ 'key' => 'Test-Key' ] ]);
		$this->assertSame('Test-Key', get_option('geoip-detect-ipwho_key'));
	}

	public function testLookup() {
		$this->mockReply(200, 'ok_18_3_8_190');
		$record = $this->lookup('18.3.8.190');

		$this->assertSame('https://api.ipwho.org/ip/18.3.8.190', $this->requestUrl);
		$this->assertSame('test-key', $this->requestArgs['headers']['X-API-Key']);

		$this->assertValidGeoIP2Record($record, '18.3.8.190');
		$this->assertSame('ipwho', $record->extra->source);
		$this->assertSame('NA', $record->continent->code);
		$this->assertSame('US', $record->country->isoCode);
		$this->assertSame('United States', $record->country->name);
		$this->assertSame('MA', $record->mostSpecificSubdivision->isoCode);
		$this->assertSame('Massachusetts', $record->mostSpecificSubdivision->name);
		$this->assertSame('Cambridge', $record->city->name);
		$this->assertSame('02139', $record->postal->code);
		$this->assertSame(42.3649, $record->location->latitude);
		$this->assertSame(-71.0987, $record->location->longitude);
		$this->assertSame(20, $record->location->accuracyRadius);
		$this->assertSame('America/New_York', $record->location->timeZone);
		$this->assertSame(3, $record->traits->autonomousSystemNumber);
		$this->assertSame('USD', $record->extra->currencyCode);
		$this->assertSame('🇺🇸', $record->extra->flag);
	}

	public function testNullFieldsStayUnset() {
		$this->mockReply(200, 'ok_8_8_8_8');
		$record = $this->lookup('8.8.8.8');

		$this->assertValidGeoIP2Record($record, '8.8.8.8');
		$this->assertNull($record->city->name);
		$this->assertNull($record->mostSpecificSubdivision->isoCode);
		$this->assertNull($record->mostSpecificSubdivision->name);
		$this->assertNull($record->postal->code);
		$this->assertSame(37.751, $record->location->latitude);
	}

	public function testReservedIp() {
		$this->mockReply(404, 'ok_203_0_113_9');
		$record = $this->lookup('203.0.113.9');

		$this->assertEmptyGeoIP2Record($record, '203.0.113.9');
		$this->assertStringContainsString('Reserved range/Invalid IP address', $record->extra->error);
	}

	public function testWrongApiKey() {
		$this->mockReply(401, 'err_badkey');
		$record = $this->lookup('8.8.8.8');

		$this->assertEmptyGeoIP2Record($record, '8.8.8.8');
		$this->assertStringContainsString('invalid_api_key', $record->extra->error);
	}

	public function testHtmlErrorPage() {
		$this->response = [
			'headers'  => [],
			'response' => [ 'code' => 502, 'message' => '' ],
			'body'     => '<html><body><h1>502 Bad Gateway</h1></body></html>',
			'cookies'  => [],
		];
		$record = $this->lookup('8.8.8.8');

		$this->assertEmptyGeoIP2Record($record, '8.8.8.8');
		$this->assertStringContainsString('HTTP Status Code 502', $record->extra->error);
	}

	public function testConnectionError() {
		$this->response = new \WP_Error('http_request_failed', 'Connection timed out');
		$record = $this->lookup('8.8.8.8');

		$this->assertEmptyGeoIP2Record($record, '8.8.8.8');
		$this->assertStringContainsString('Connection timed out', $record->extra->error);
	}
}
