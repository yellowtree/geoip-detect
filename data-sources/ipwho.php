<?php
namespace YellowTree\GeoipDetect\DataSources\IpWho;
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly
/*
Copyright 2013-2023 Yellow Tree, Siegen, Germany
Author: Benjamin Pick (wp-geoip-detect| |posteo.de)

This program is free software; you can redistribute it and/or modify
it under the terms of the GNU General Public License as published by
the Free Software Foundation; either version 3 of the License, or
(at your option) any later version.

This program is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
GNU General Public License for more details.

You should have received a copy of the GNU General Public License
along with this program; if not, write to the Free Software
Foundation, Inc., 51 Franklin St, Fifth Floor, Boston, MA  02110-1301  USA
*/


use YellowTree\GeoipDetect\DataSources\AbstractDataSource;

class Reader implements \YellowTree\GeoipDetect\DataSources\ReaderInterface {

	const URL = 'https://api.ipwho.org/ip/';
	protected $options = [];
	protected $params = [];

	function __construct($params, $locales, $options) {
		$this->params = $params;

		$default_options = [
			'timeout' => 2,
		];
		$this->options = $options + $default_options;
	}

	protected function api_call($ip) {
		if (!geoip_detect_is_ip($ip)) {
			throw new \RuntimeException('Invalid IP address.');
		}

		$response = wp_safe_remote_get(self::URL . $ip, [
			'timeout' => $this->options['timeout'],
			'headers' => [
				'X-API-Key' => $this->params['key'],
				'User-Agent' => GEOIP_DETECT_USER_AGENT,
			],
		]);
		if (is_wp_error($response)) {
			throw new \RuntimeException($response->get_error_message());
		}

		$respCode = (int) wp_remote_retrieve_response_code($response);
		$data = json_decode(wp_remote_retrieve_body($response), true);

		if ($respCode !== 200 || empty($data['success']) || empty($data['data'])) {
			// Lookup errors use "message", authentication errors use "error"
			if (!empty($data['message'])) {
				throw new \RuntimeException($data['message']);
			} elseif (!empty($data['error'])) {
				throw new \RuntimeException($data['error']);
			}
			throw new \RuntimeException('Invalid response (HTTP Status Code ' . $respCode . ')');
		}

		return $data;
	}

	public function city($ip) {
		$response = $this->api_call($ip);
		$data = $response['data'];

		$r = [];
		$r['extra']['original'] = $response;

		// The API only returns English names
		$geo = isset($data['geoLocation']) ? $data['geoLocation'] : [];

		if (!empty($geo['continent']))
			$r['continent']['names'] = [ 'en' => $geo['continent'] ];
		if (!empty($geo['continentCode']))
			$r['continent']['code'] = strtoupper($geo['continentCode']);
		if (!empty($geo['country']))
			$r['country']['names'] = [ 'en' => $geo['country'] ];
		if (!empty($geo['countryCode']))
			$r['country']['iso_code'] = strtoupper($geo['countryCode']);
		if (!empty($geo['regionCode']))
			$r['subdivisions'][0]['iso_code'] = $geo['regionCode'];
		if (!empty($geo['region']))
			$r['subdivisions'][0]['names'] = [ 'en' => $geo['region'] ];
		if (!empty($geo['city']))
			$r['city']['names'] = [ 'en' => $geo['city'] ];
		if (!empty($geo['postal_Code']))
			$r['postal']['code'] = $geo['postal_Code'];
		if (isset($geo['latitude']))
			$r['location']['latitude'] = $geo['latitude'];
		if (isset($geo['longitude']))
			$r['location']['longitude'] = $geo['longitude'];
		if (!empty($geo['accuracy_radius']))
			$r['location']['accuracy_radius'] = $geo['accuracy_radius'];

		if (!empty($data['timezone']['time_zone']))
			$r['location']['time_zone'] = $data['timezone']['time_zone'];

		if (!empty($data['connection']['asn_number']))
			$r['traits']['autonomous_system_number'] = $data['connection']['asn_number'];
		if (!empty($data['connection']['asn_org']))
			$r['traits']['autonomous_system_organization'] = $data['connection']['asn_org'];
		if (!empty($data['connection']['isp']))
			$r['traits']['isp'] = $data['connection']['isp'];

		if (!empty($data['flag']['flag_Icon']))
			$r['extra']['flag'] = $data['flag']['flag_Icon'];
		if (!empty($data['currency']['code']))
			$r['extra']['currency_code'] = $data['currency']['code'];

		$r['traits']['ip_address'] = $ip;

		return new \GeoIp2\Model\City($r, [ 'en' ]);
	}

	public function country($ip) {
		return $this->city($ip);
	}

	public function close() {

	}
}


class IpWhoSource extends AbstractDataSource {
	protected $params = [];

	public function __construct() {
		$this->params['key'] = get_option('geoip-detect-ipwho_key', '');
	}

	public function getId() { return 'ipwho'; }
	public function getLabel() { return __('IPWho.org', 'geoip-detect'); }

	public function getDescriptionHTML() { return __('Web-API over HTTPS (city and region names in English only). Requires an API key; there is a free plan with 2,000 lookups a day. <a href="https://www.ipwho.org/" target="_blank">Sign up</a>, <a href="https://www.ipwho.org/docs" target="_blank">API Documentation</a>', 'geoip-detect'); }

	public function getStatusInformationHTML() {
		$html = '';

		if (!$this->isWorking())
			$html .= '<div class="geoip_detect_error">' . __('IPWho.org only works with an API key.', 'geoip-detect') . '</div>';

		return $html;
	}

	public function getParameterHTML() {
		$label_key = __('API Access Key:', 'geoip-detect');

		$key = esc_attr($this->params['key']);

		return $label_key . ' <input type="text" autocomplete="off" size="40" name="options_ipwho[key]" value="' . $key . '" /><br />';
	}

	public function saveParameters($post) {
		$message = '';

		if (isset($post['options_ipwho']['key'])) {
			// Not sanitize_key(), as this would lowercase the key
			$key = sanitize_text_field($post['options_ipwho']['key']);
			update_option('geoip-detect-ipwho_key', $key);
			$this->params['key'] = $key;
		}

		if (geoip_detect2_is_source_active('ipwho') && !$this->isWorking())
			$message .= __('IPWho.org only works with an API key.', 'geoip-detect');

		return $message;
	}

	public function getReader($locales = [ 'en' ], $options = []) {
		return new Reader($this->params, $locales, $options);
	}

	public function isWorking() {
		return !empty($this->params['key']);
	}

}
geoip_detect2_register_source(new IpWhoSource());
