<?php

namespace Shipping_Simulator;

/**
 * Endpoints AJAX/REST da "Calculadora de frete" migrados do woo-better para o
 * shipping-simulator.
 *
 * Mesma requisição/resposta do woo-better, apenas com IDs próprios (prefixo
 * `wc_shipping_simulator_`). Os scripts `custom-product-postcode` e
 * `custom-cart-postcode` chamam estes endpoints.
 *
 * @since 2.6.0
 */
final class Calculadora_Api {
	const ACTION_GET_USER_POSTCODE     = 'wc_shipping_simulator_get_user_postcode';
	const ACTION_GET_NONCE             = 'wc_shipping_simulator_get_nonce';
	const ACTION_PERSIST_POSTCODE      = 'wc_shipping_simulator_persist_postcode';
	const ACTION_REGISTER_PRODUCT      = 'wc_shipping_simulator_register_product_address';
	const ACTION_REGISTER_CART         = 'wc_shipping_simulator_register_cart_address';
	const ACTION_GET_CART_STATUS       = 'wc_shipping_simulator_get_cart_shipping_status';
	const REST_NAMESPACE               = 'wc-shipping-simulator/v1';

	/**
	 * Faixas de CEP por UF (Correios/IBGE). Permite descobrir o estado de um CEP
	 * SEM consulta externa — o cálculo do frete depende da UF para casar as zonas
	 * por estado, e a BrasilAPI/ViaCEP pode estar inacessível na hospedagem.
	 *
	 * As faixas são NÃO SOBREPOSTAS de propósito: `state_from_postcode()` devolve a
	 * primeira que casar. Estados com faixa própria DENTRO da faixa de outro
	 * aparecem como entradas separadas, fatiando o mais amplo:
	 *  - RR (69300000-69399999) fica dentro de AM → AM vira 69000000-69299999 +
	 *    69400000-69899999;
	 *  - o Entorno do DF em GO (72800000-72999999) fica dentro de DF → DF vira
	 *    70000000-72799999 + 73000000-73699999 e GO fica 72800000-72999999 +
	 *    73700000-76799999.
	 *
	 * @var string
	 */
	private const STATE_RANGES_JSON = '[{"name":"SP","min":"01000000","max":"19999999"},{"name":"RJ","min":"20000000","max":"28999999"},{"name":"ES","min":"29000000","max":"29999999"},{"name":"MG","min":"30000000","max":"39999999"},{"name":"BA","min":"40000000","max":"48999999"},{"name":"SE","min":"49000000","max":"49999999"},{"name":"PE","min":"50000000","max":"56999999"},{"name":"AL","min":"57000000","max":"57999999"},{"name":"PB","min":"58000000","max":"58999999"},{"name":"RN","min":"59000000","max":"59999999"},{"name":"CE","min":"60000000","max":"63999999"},{"name":"PI","min":"64000000","max":"64999999"},{"name":"MA","min":"65000000","max":"65999999"},{"name":"PA","min":"66000000","max":"68899999"},{"name":"AP","min":"68900000","max":"68999999"},{"name":"AM","min":"69000000","max":"69299999"},{"name":"RR","min":"69300000","max":"69399999"},{"name":"AM","min":"69400000","max":"69899999"},{"name":"AC","min":"69900000","max":"69999999"},{"name":"DF","min":"70000000","max":"72799999"},{"name":"GO","min":"72800000","max":"72999999"},{"name":"DF","min":"73000000","max":"73699999"},{"name":"GO","min":"73700000","max":"76799999"},{"name":"RO","min":"76800000","max":"76999999"},{"name":"TO","min":"77000000","max":"77999999"},{"name":"MT","min":"78000000","max":"78899999"},{"name":"MS","min":"79000000","max":"79999999"},{"name":"PR","min":"80000000","max":"87999999"},{"name":"SC","min":"88000000","max":"89999999"},{"name":"RS","min":"90000000","max":"99999999"}]';

	/**
	 * Cache por requisição das consultas de CEP, para não repetir a mesma
	 * requisição HTTP quando o CEP é resolvido mais de uma vez no mesmo
	 * request (ex.: montar o destino do pacote + autopreencher o endereço).
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private static $cep_lookup_cache = [];

	public function __start () {
		add_action( 'rest_api_init', [ $this, 'register_rest_routes' ] );

		add_action( 'wp_ajax_' . self::ACTION_GET_USER_POSTCODE, [ $this, 'get_user_postcode' ] );
		add_action( 'wp_ajax_nopriv_' . self::ACTION_GET_USER_POSTCODE, [ $this, 'get_user_postcode' ] );

		add_action( 'wp_ajax_' . self::ACTION_GET_NONCE, [ $this, 'get_nonce' ] );
		add_action( 'wp_ajax_nopriv_' . self::ACTION_GET_NONCE, [ $this, 'get_nonce' ] );

		add_action( 'wp_ajax_' . self::ACTION_PERSIST_POSTCODE, [ $this, 'persist_postcode' ] );
		add_action( 'wp_ajax_nopriv_' . self::ACTION_PERSIST_POSTCODE, [ $this, 'persist_postcode' ] );

		add_action( 'wp_ajax_' . self::ACTION_REGISTER_PRODUCT, [ $this, 'register_product_address' ] );
		add_action( 'wp_ajax_nopriv_' . self::ACTION_REGISTER_PRODUCT, [ $this, 'register_product_address' ] );

		add_action( 'wp_ajax_' . self::ACTION_REGISTER_CART, [ $this, 'register_cart_address' ] );
		add_action( 'wp_ajax_nopriv_' . self::ACTION_REGISTER_CART, [ $this, 'register_cart_address' ] );

		add_action( 'wp_ajax_' . self::ACTION_GET_CART_STATUS, [ $this, 'get_cart_shipping_status' ] );
		add_action( 'wp_ajax_nopriv_' . self::ACTION_GET_CART_STATUS, [ $this, 'get_cart_shipping_status' ] );
	}

	/**
	 * Registra a rota REST de consulta de CEP.
	 */
	public function register_rest_routes () {
		register_rest_route( self::REST_NAMESPACE, '/cep/', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'get_cep_info' ],
			'permission_callback' => '__return_true',
			'args'                => [
				'postcode' => [
					'required' => true,
				],
			],
		] );
	}

	/**
	 * Endpoint REST para consultar CEP (BrasilAPI com fallback ViaCEP).
	 *
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response
	 */
	public function get_cep_info ( \WP_REST_Request $request ) {
		$cep = $request->get_param( 'postcode' );

		if ( $this->is_playground_environment() ) {
			return new \WP_REST_Response( [
				'status'      => true,
				'city'        => 'Cidade',
				'state_sigla' => 'SP',
				'state'       => 'Sao Paulo',
				'address'     => 'Endereço',
			], 200 );
		}

		$country = 'BR';
		if ( function_exists( 'WC' ) && WC()->customer && method_exists( WC()->customer, 'get_shipping_country' ) ) {
			$country = WC()->customer->get_shipping_country();
		}

		if ( isset( $country ) && strtolower( $country ) !== 'br' ) {
			return new \WP_REST_Response( [
				'status'  => false,
				'message' => 'Somente CEPs do Brasil são aceitos.',
			], 400 );
		}

		if ( ! preg_match( '/^\d{8}$/', $cep ) && ! preg_match( '/^\d{5}-\d{3}$/', $cep ) ) {
			return new \WP_REST_Response( [
				'status'  => false,
				'message' => 'CEP inválido. O formato correto é XXXXX-XXX ou XXXXXXXX.',
			], 400 );
		}

		if ( preg_match( '/^\d{5}-\d{3}$/', $cep ) ) {
			$cep = str_replace( '-', '', $cep );
		}

		$info = self::lookup_cep( $cep );

		if ( empty( $info['status'] ) ) {
			return new \WP_REST_Response( [
				'status'  => false,
				'message' => isset( $info['message'] ) ? $info['message'] : 'CEP não encontrado.',
			], 404 );
		}

		return new \WP_REST_Response( [
			'status'       => true,
			'city'         => $info['city'],
			'state_sigla'  => $info['state_sigla'],
			'state'        => $info['state'],
			'address'      => $info['address'],
			'neighborhood' => $info['neighborhood'],
		], 200 );
	}

	/**
	 * Consulta um CEP brasileiro (BrasilAPI com fallback ViaCEP) e retorna os dados
	 * normalizados do endereço. Reutilizável fora da REST (ex.: preenchimento do
	 * calculador de frete do carrinho via hook).
	 *
	 * @param string $cep CEP com ou sem máscara.
	 * @return array{status:bool,city?:string,state_sigla?:string,state?:string,address?:string,neighborhood?:string,message?:string}
	 */
	public static function lookup_cep ( $cep ) {
		$cep = preg_replace( '/[^0-9]/', '', (string) $cep );

		if ( ! preg_match( '/^\d{8}$/', $cep ) ) {
			return [
				'status'  => false,
				'message' => 'CEP inválido. O formato correto é XXXXX-XXX ou XXXXXXXX.',
			];
		}

		if ( isset( self::$cep_lookup_cache[ $cep ] ) ) {
			return self::$cep_lookup_cache[ $cep ];
		}

		$cache_key = 'wc_shipping_simulator_cep_' . $cep;
		$cached    = get_transient( $cache_key );

		if ( is_array( $cached ) && isset( $cached['status'] ) ) {
			self::$cep_lookup_cache[ $cep ] = $cached;

			return $cached;
		}

		$info = self::fetch_cep_info( $cep );

		// Cache persistente: acertos por mais tempo (evita depender da API a cada
		// cálculo) e falhas por pouco tempo (não fixa erro temporário de rede).
		$ttl = ! empty( $info['status'] )
			? (int) apply_filters( 'wc_shipping_simulator_cep_cache_ttl', 7 * DAY_IN_SECONDS, $cep, $info )
			: (int) apply_filters( 'wc_shipping_simulator_cep_cache_error_ttl', 5 * MINUTE_IN_SECONDS, $cep, $info );

		if ( $ttl > 0 ) {
			set_transient( $cache_key, $info, $ttl );
		}

		// Só memoriza resultados válidos no cache da requisição, para não fixar
		// falhas temporárias de rede.
		if ( ! empty( $info['status'] ) ) {
			self::$cep_lookup_cache[ $cep ] = $info;
		}

		return $info;
	}

	/**
	 * Faixas de CEP por UF.
	 *
	 * @return array<int, array{name:string,min:string,max:string}>
	 */
	public static function get_cep_state_ranges () {
		$ranges = \json_decode( self::STATE_RANGES_JSON, true );

		if ( ! is_array( $ranges ) ) {
			return [];
		}

		return (array) apply_filters( 'wc_shipping_simulator_cep_state_ranges', $ranges );
	}

	/**
	 * Descobre a UF (sigla) de um CEP brasileiro pelas faixas de CEP.
	 *
	 * Não faz nenhuma consulta externa: serve de fallback quando a BrasilAPI e o
	 * ViaCEP estão inacessíveis, garantindo que o cálculo do frete continue com a
	 * UF preenchida (sem ela, zonas por estado não casam e o carrinho exibe
	 * "Nenhuma opção de entrega foi encontrada para XXXXX-XXX").
	 *
	 * @param string $postcode CEP com ou sem máscara.
	 * @return string Sigla da UF ou '' quando o CEP não pertence às faixas conhecidas.
	 */
	public static function state_from_postcode ( $postcode ) {
		$cep = preg_replace( '/[^0-9]/', '', (string) $postcode );

		if ( ! preg_match( '/^\d{8}$/', $cep ) ) {
			return '';
		}

		$cep = (int) $cep;

		foreach ( self::get_cep_state_ranges() as $range ) {
			if ( $cep >= (int) $range['min'] && $cep <= (int) $range['max'] ) {
				return (string) apply_filters( 'wc_shipping_simulator_state_from_postcode', (string) $range['name'], $postcode );
			}
		}

		return '';
	}

	/**
	 * Consulta um CEP brasileiro na BrasilAPI (com fallback ViaCEP) e devolve os
	 * dados normalizados. Não usa cache — ver `lookup_cep()`.
	 *
	 * @param string $cep CEP com 8 dígitos (sem máscara).
	 * @return array<string, mixed>
	 */
	private static function fetch_cep_info ( $cep ) {
		$response  = \wp_remote_get( "https://brasilapi.com.br/api/cep/v2/{$cep}" );
		$http_code = \wp_remote_retrieve_response_code( $response );

		if ( \is_wp_error( $response ) || 200 !== $http_code ) {
			$ws_response = \wp_remote_get( "https://viacep.com.br/ws/{$cep}/json/" );
			$ws_data     = \json_decode( \wp_remote_retrieve_body( $ws_response ), true );

			if ( isset( $ws_data['cep'] ) ) {
				return [
					'status'       => true,
					'city'         => $ws_data['localidade'],
					'state_sigla'  => $ws_data['uf'],
					'state'        => $ws_data['estado'],
					'address'      => $ws_data['logradouro'],
					'neighborhood' => $ws_data['bairro'] ?? '',
				];
			}

			return [ 'status' => false, 'message' => 'CEP inválido.' ];
		}

		$data = \json_decode( \wp_remote_retrieve_body( $response ), true );

		if ( isset( $data['cep'] ) ) {
			return [
				'status'       => true,
				'city'         => $data['city'],
				'state_sigla'  => $data['state'],
				'state'        => self::get_state_name_from_sigla( $data['state'] ),
				'address'      => $data['street'],
				'neighborhood' => $data['neighborhood'] ?? '',
			];
		}

		if ( isset( $data['errors'] ) && ! empty( $data['errors'] ) ) {
			return [ 'status' => false, 'message' => 'Cep não encontrado ou inválido.' ];
		}

		return [ 'status' => false, 'message' => 'CEP não encontrado.' ];
	}

	/**
	 * AJAX: retorna um nonce atualizado para a ação informada.
	 */
	public function get_nonce () {
		if ( ! isset( $_REQUEST['action_nonce'] ) || empty( $_REQUEST['action_nonce'] ) ) {
			wp_send_json_error( [
				'error'   => true,
				'message' => 'Parâmetro action_nonce obrigatório.',
			], 400 );
		}

		$action = sanitize_text_field( wp_unslash( $_REQUEST['action_nonce'] ) );
		$nonce  = wp_create_nonce( $action );
		wp_send_json_success( [ 'nonce' => $nonce ] );
	}

	/**
	 * AJAX: obtém o CEP do usuário da sessão.
	 */
	public function get_user_postcode () {
		header( 'Cache-Control: no-cache, no-store, must-revalidate, max-age=0' );
		header( 'Pragma: no-cache' );
		header( 'Expires: Wed, 11 Jan 1984 05:00:00 GMT' );

		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), self::ACTION_GET_USER_POSTCODE ) ) {
			wp_send_json_error( [
				'error'   => true,
				'message' => 'Falha na verificação de segurança (nonce).',
			], 403 );
		}

		if ( ! function_exists( 'WC' ) ) {
			wp_send_json_error( [
				'error'   => true,
				'message' => 'WooCommerce não está disponível.',
			], 400 );
		}

		$cart_cep = '';
		if ( WC()->customer ) {
			$cart_cep = WC()->customer->get_billing_postcode();
			if ( empty( $cart_cep ) ) {
				$cart_cep = WC()->customer->get_shipping_postcode();
			}
		}

		wp_send_json_success( [ 'postcode' => $cart_cep ] );
	}

	/**
	 * AJAX: persiste apenas o CEP no WC()->customer (usado quando a API de CEP
	 * retorna erro — CEP inválido).
	 */
	public function persist_postcode () {
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), self::ACTION_GET_USER_POSTCODE ) ) {
			wp_send_json_error( [
				'error'   => true,
				'message' => 'Falha na verificação de segurança (nonce).',
			], 403 );
		}

		if ( ! function_exists( 'WC' ) ) {
			wp_send_json_error( [
				'error'   => true,
				'message' => 'WooCommerce não está disponível.',
			], 400 );
		}

		$postcode = isset( $_POST['postcode'] ) ? sanitize_text_field( wp_unslash( $_POST['postcode'] ) ) : '';

		if ( empty( $postcode ) || ! WC()->customer ) {
			wp_send_json_error( [
				'error'   => true,
				'message' => 'CEP inválido ou cliente não disponível.',
			], 400 );
		}

		WC()->customer->set_shipping_postcode( $postcode );
		WC()->customer->set_billing_postcode( $postcode );
		WC()->customer->set_shipping_country( 'BR' );
		WC()->customer->set_billing_country( 'BR' );

		WC()->customer->set_shipping_address_1( '' );
		WC()->customer->set_shipping_address_2( '' );
		WC()->customer->set_shipping_city( '' );
		WC()->customer->set_shipping_state( '' );
		WC()->customer->set_billing_address_1( '' );
		WC()->customer->set_billing_address_2( '' );
		WC()->customer->set_billing_city( '' );
		WC()->customer->set_billing_state( '' );

		WC()->customer->save();

		if ( WC()->session ) {
			WC()->session->__unset( 'billing_number' );
			WC()->session->__unset( 'shipping_number' );
			WC()->session->__unset( 'billing_neighborhood' );
			WC()->session->__unset( 'shipping_neighborhood' );
			WC()->session->__unset( 'billing_address_1' );
			WC()->session->__unset( 'shipping_address_1' );
			WC()->session->__unset( 'billing_city' );
			WC()->session->__unset( 'shipping_city' );
			WC()->session->__unset( 'billing_state' );
			WC()->session->__unset( 'shipping_state' );
			WC()->session->__unset( 'billing_postcode' );
			WC()->session->__unset( 'shipping_postcode' );
			WC()->session->save_data();
		}

		if ( is_user_logged_in() ) {
			$user_id = get_current_user_id();
			update_user_meta( $user_id, 'billing_number', '' );
			update_user_meta( $user_id, 'shipping_number', '' );
			update_user_meta( $user_id, 'billing_neighborhood', '' );
			update_user_meta( $user_id, 'shipping_neighborhood', '' );
		}

		wp_send_json_success( [ 'postcode' => $postcode ] );
	}

	/**
	 * AJAX: registra o endereço e calcula o frete para um produto único.
	 */
	public function register_product_address () {
		$nonce = isset( $_SERVER['HTTP_NONCE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_NONCE'] ) ) : '';

		if ( ! wp_verify_nonce( $nonce, self::ACTION_REGISTER_PRODUCT ) ) {
			wp_send_json_error( [
				'status'  => false,
				'message' => 'Requisição não autorizada.',
			], 403 );
		}

		if ( ! function_exists( 'WC' ) ) {
			wp_send_json_error( [
				'status'  => false,
				'message' => 'WooCommerce não está carregado.',
			], 500 );
		}

		// Garante sessão ativa ANTES de gravar qualquer dado. Com carrinho vazio
		// e visitante (guest), o WooCommerce não emite o cookie de sessão até que
		// exista algo no carrinho; sem isso, o endereço era salvo no WC()->customer
		// (baseado em sessão) mas descartado por falta de sessão persistida.
		if ( ! WC()->session->has_session() ) {
			WC()->session->set_customer_session_cookie( true );
		}

		if ( ! WC()->customer ) {
			WC()->initialize_session();
		}

		$shipping = isset( $_POST['shipping'] ) && is_array( $_POST['shipping'] )
			? array_map( 'sanitize_text_field', wp_unslash( $_POST['shipping'] ) )
			: [];

		if ( is_array( $shipping ) ) {
			$shipping = array_map( 'sanitize_text_field', $shipping );
		}

		if ( empty( $shipping ) || ! is_array( $shipping ) ) {
			wp_send_json_error( [
				'status'  => false,
				'message' => 'O parâmetro "shipping" é obrigatório e deve ser um array.',
			], 400 );
		}

		$shipping_data = [
			'first_name'   => isset( $shipping['first_name'] ) ? sanitize_text_field( $shipping['first_name'] ) : null,
			'last_name'    => isset( $shipping['last_name'] ) ? sanitize_text_field( $shipping['last_name'] ) : null,
			'company'      => isset( $shipping['company'] ) ? sanitize_text_field( $shipping['company'] ) : null,
			'address_1'    => isset( $shipping['address_1'] ) ? sanitize_text_field( $shipping['address_1'] ) : null,
			'address_2'    => isset( $shipping['address_2'] ) ? sanitize_text_field( $shipping['address_2'] ) : null,
			'city'         => isset( $shipping['city'] ) ? sanitize_text_field( $shipping['city'] ) : null,
			'state'        => isset( $shipping['state'] ) ? sanitize_text_field( $shipping['state'] ) : null,
			'postcode'     => isset( $shipping['postcode'] ) ? sanitize_text_field( $shipping['postcode'] ) : null,
			'country'      => isset( $shipping['country'] ) ? sanitize_text_field( $shipping['country'] ) : 'BR',
			'phone'        => isset( $shipping['phone'] ) ? sanitize_text_field( $shipping['phone'] ) : null,
			'neighborhood' => isset( $shipping['neighborhood'] ) ? sanitize_text_field( $shipping['neighborhood'] ) : '',
		];

		WC()->customer->set_props( [
			'shipping_first_name' => $shipping_data['first_name'],
			'shipping_last_name'  => $shipping_data['last_name'],
			'shipping_company'    => $shipping_data['company'],
			'shipping_address_1'  => $shipping_data['address_1'],
			'shipping_address_2'  => $shipping_data['address_2'],
			'shipping_city'       => $shipping_data['city'],
			'shipping_state'      => $shipping_data['state'],
			'shipping_postcode'   => $shipping_data['postcode'],
			'shipping_country'    => $shipping_data['country'],
			'shipping_phone'      => $shipping_data['phone'],
			'billing_first_name'  => $shipping_data['first_name'],
			'billing_last_name'   => $shipping_data['last_name'],
			'billing_company'     => $shipping_data['company'],
			'billing_address_1'   => $shipping_data['address_1'],
			'billing_address_2'   => $shipping_data['address_2'],
			'billing_city'        => $shipping_data['city'],
			'billing_state'       => $shipping_data['state'],
			'billing_postcode'    => $shipping_data['postcode'],
			'billing_country'     => $shipping_data['country'],
			'billing_phone'       => $shipping_data['phone'],
		] );

		// Campo customizado "bairro" não é nativo do WC_Customer, então é
		// persistido separadamente (sessão + customer + user meta quando logado).
		$neighborhood = (string) $shipping_data['neighborhood'];

		if ( WC()->session ) {
			WC()->session->set( 'billing_neighborhood', $neighborhood );
			WC()->session->set( 'shipping_neighborhood', $neighborhood );
		}

		if ( WC()->customer ) {
			WC()->customer->update_meta_data( 'billing_neighborhood', $neighborhood );
			WC()->customer->update_meta_data( 'shipping_neighborhood', $neighborhood );
		}

		// Sincroniza a sessão com os campos de endereço lidos pelo PRO
		// (reapply_extension_address_to_customer). Sem isso, a sessão mantém o
		// CEP do pedido anterior e o PRO reverte o endereço recém-digitado.
		if ( WC()->session ) {
			foreach ( [ 'postcode', 'address_1', 'address_2', 'city', 'state' ] as $field ) {
				$value = isset( $shipping_data[ $field ] ) ? (string) $shipping_data[ $field ] : '';
				WC()->session->set( 'shipping_' . $field, $value );
				WC()->session->set( 'billing_' . $field, $value );
			}
		}

		if ( is_user_logged_in() ) {
			$user_id = get_current_user_id();

			// Bairro (customizado).
			update_user_meta( $user_id, 'billing_neighborhood', $neighborhood );
			update_user_meta( $user_id, 'shipping_neighborhood', $neighborhood );

			// Campos nativos de endereço. `WC()->customer` é baseado em sessão
			// (ver initialize_cart), então NÃO grava no banco automaticamente.
			// Aqui persistimos explicitamente no user meta do cliente logado,
			// para o endereço sobreviver mesmo com o carrinho vazio.
			foreach ( [ 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country', 'phone' ] as $field ) {
				$value = isset( $shipping_data[ $field ] ) ? $shipping_data[ $field ] : null;

				if ( is_null( $value ) ) {
					continue;
				}

				update_user_meta( $user_id, 'billing_' . $field, $value );
				update_user_meta( $user_id, 'shipping_' . $field, $value );
			}
		}

		WC()->customer->save();

		$product_id   = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$variation_id = isset( $_POST['variation_id'] ) ? absint( $_POST['variation_id'] ) : 0;

		if ( ! $product_id || ! get_post( $product_id ) ) {
			wp_send_json_error( [
				'status'  => false,
				'message' => 'Produto inválido ou não encontrado.',
			], 400 );
		}

		if ( $variation_id > 0 ) {
			$product = wc_get_product( $variation_id );
			if ( ! $product || $product->get_parent_id() !== $product_id ) {
				wp_send_json_error( [
					'status'  => false,
					'message' => 'Variação de produto inválida.',
				], 400 );
			}
		} else {
			$product = wc_get_product( $product_id );
		}

		if ( ! $product ) {
			wp_send_json_error( [
				'status'  => false,
				'message' => 'Produto não encontrado.',
			], 400 );
		}

		if ( $product->is_virtual() || $product->is_downloadable() ) {
			wp_send_json_success( [
				'status'       => true,
				'digital'      => true,
				'product_name' => $product->get_name(),
				'message'      => 'O produto é digital ou baixável e não requer cálculo de frete.',
			], 200 );
		}

		$product_price = floatval( $product->get_price() );

		$quantity = isset( $_POST['quantity'] ) ? absint( wp_unslash( $_POST['quantity'] ) ) : 1;
		if ( $quantity <= 0 ) {
			$quantity = 1;
		}

		$line_total = $product_price * $quantity;

		$simulated_key = 'simulated_' . wp_rand( 1000, 99999 );

		$simulated_item = [
			'key'               => $simulated_key,
			'product_id'        => $product_id,
			'variation_id'      => $variation_id,
			'variation'         => [],
			'quantity'          => $quantity,
			'data'              => $product,
			'line_total'        => $line_total,
			'line_subtotal'     => $line_total,
			'line_tax'          => 0,
			'line_subtotal_tax' => 0,
			'line_tax_data'     => [ 'total' => [], 'subtotal' => [] ],
		];

		$original_cart_contents = WC()->cart->cart_contents;

		WC()->cart->cart_contents = [ $simulated_key => $simulated_item ];

		$package = [
			'contents'        => WC()->cart->cart_contents,
			'contents_cost'   => $line_total,
			'applied_coupons' => [],
			'user'            => [
				'ID' => get_current_user_id(),
			],
			'destination'     => [
				'country'   => $shipping_data['country'],
				'state'     => $shipping_data['state'],
				'postcode'  => $shipping_data['postcode'],
				'city'      => $shipping_data['city'],
				'address_1' => $shipping_data['address_1'],
				'address_2' => $shipping_data['address_2'],
			],
		];

		$shipping = WC()->shipping();
		$shipping->load_shipping_methods();

		// O carrinho simulado não pode chegar à sessão do cliente: qualquer
		// recálculo de totais (ou exceção) dentro da janela persistiria o item
		// `simulated_*` no lugar do carrinho real (issue #129).
		$guard = Cart_Session_Guard::start();

		try {
			Calculadora_Frete::$is_product_address_calculation = true;
			$calculated_package = $shipping->calculate_shipping_for_package( $package, 0 );
		} finally {
			Calculadora_Frete::$is_product_address_calculation = false;
			WC()->cart->cart_contents = $original_cart_contents;
			$guard->stop();
		}

		$shipping_rates     = [];
		$currency_symbol    = get_woocommerce_currency_symbol();
		$currency_minor_unit = wc_get_price_decimals();

		$product_info = [
			'name'                => $product->get_name(),
			'quantity'            => $quantity,
			'currency_symbol'     => $currency_symbol,
			'currency_minor_unit' => $currency_minor_unit,
		];

		if ( isset( $calculated_package['rates'] ) && is_array( $calculated_package['rates'] ) ) {
			foreach ( $calculated_package['rates'] as $rate ) {
				$shipping_rates[] = [
					'id'        => $rate->get_id(),
					'label'     => $rate->get_label(),
					'cost'      => $rate->get_cost(),
					'meta_data' => $rate->get_meta_data(),
				];
			}
		}

		WC()->customer->save();
		WC()->session->save_data();

		wp_send_json_success( [
			'message'        => 'Endereço de envio registrado com sucesso e frete calculado.',
			'product'        => $product_info,
			'shipping_rates' => $shipping_rates,
		] );
	}

	/**
	 * AJAX: registra o endereço e calcula o frete para o carrinho.
	 */
	public function register_cart_address () {
		$nonce = isset( $_SERVER['HTTP_NONCE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_NONCE'] ) ) : '';

		if ( ! wp_verify_nonce( $nonce, self::ACTION_REGISTER_CART ) ) {
			wp_send_json_error( [
				'status'  => false,
				'message' => 'Requisição não autorizada.',
			], 403 );
		}

		if ( ! function_exists( 'WC' ) ) {
			wp_send_json_error( [
				'status'  => false,
				'message' => 'WooCommerce não está carregado.',
			], 500 );
		}

		$shipping = isset( $_POST['shipping'] ) && is_array( $_POST['shipping'] )
			? array_map( 'sanitize_text_field', wp_unslash( $_POST['shipping'] ) )
			: [];

		if ( empty( $shipping ) || ! is_array( $shipping ) ) {
			wp_send_json_error( [
				'status'  => false,
				'message' => 'O parâmetro "shipping" é obrigatório e deve ser um array.',
			], 400 );
		}

		$shipping_data = [
			'first_name'   => isset( $shipping['first_name'] ) ? sanitize_text_field( $shipping['first_name'] ) : null,
			'last_name'    => isset( $shipping['last_name'] ) ? sanitize_text_field( $shipping['last_name'] ) : null,
			'company'      => isset( $shipping['company'] ) ? sanitize_text_field( $shipping['company'] ) : null,
			'address_1'    => isset( $shipping['address_1'] ) ? sanitize_text_field( $shipping['address_1'] ) : null,
			'address_2'    => isset( $shipping['address_2'] ) ? sanitize_text_field( $shipping['address_2'] ) : null,
			'city'         => isset( $shipping['city'] ) ? sanitize_text_field( $shipping['city'] ) : null,
			'state'        => isset( $shipping['state'] ) ? sanitize_text_field( $shipping['state'] ) : null,
			'postcode'     => isset( $shipping['postcode'] ) ? sanitize_text_field( $shipping['postcode'] ) : null,
			'country'      => isset( $shipping['country'] ) ? sanitize_text_field( $shipping['country'] ) : 'BR',
			'phone'        => isset( $shipping['phone'] ) ? sanitize_text_field( $shipping['phone'] ) : null,
			'neighborhood' => isset( $shipping['neighborhood'] ) ? sanitize_text_field( $shipping['neighborhood'] ) : '',
		];

		WC()->customer->set_props( [
			'shipping_first_name' => $shipping_data['first_name'],
			'shipping_last_name'  => $shipping_data['last_name'],
			'shipping_company'    => $shipping_data['company'],
			'shipping_address_1'  => $shipping_data['address_1'],
			'shipping_address_2'  => $shipping_data['address_2'],
			'shipping_city'       => $shipping_data['city'],
			'shipping_state'      => $shipping_data['state'],
			'shipping_postcode'   => $shipping_data['postcode'],
			'shipping_country'    => $shipping_data['country'],
			'shipping_phone'      => $shipping_data['phone'],
			'billing_first_name'  => $shipping_data['first_name'],
			'billing_last_name'   => $shipping_data['last_name'],
			'billing_company'     => $shipping_data['company'],
			'billing_address_1'   => $shipping_data['address_1'],
			'billing_address_2'   => $shipping_data['address_2'],
			'billing_city'        => $shipping_data['city'],
			'billing_state'       => $shipping_data['state'],
			'billing_postcode'    => $shipping_data['postcode'],
			'billing_country'     => $shipping_data['country'],
			'billing_phone'       => $shipping_data['phone'],
		] );

		// Campo customizado "bairro" não é nativo do WC_Customer, então é
		// persistido separadamente (sessão + customer + user meta quando logado).
		$neighborhood = (string) $shipping_data['neighborhood'];

		if ( WC()->session ) {
			WC()->session->set( 'billing_neighborhood', $neighborhood );
			WC()->session->set( 'shipping_neighborhood', $neighborhood );
		}

		if ( WC()->customer ) {
			WC()->customer->update_meta_data( 'billing_neighborhood', $neighborhood );
			WC()->customer->update_meta_data( 'shipping_neighborhood', $neighborhood );
		}

		// Sincroniza a sessão com os campos de endereço lidos pelo PRO
		// (reapply_extension_address_to_customer). Sem isso, a sessão mantém o
		// CEP do pedido anterior e o PRO reverte o endereço recém-digitado.
		if ( WC()->session ) {
			foreach ( [ 'postcode', 'address_1', 'address_2', 'city', 'state' ] as $field ) {
				$value = isset( $shipping_data[ $field ] ) ? (string) $shipping_data[ $field ] : '';
				WC()->session->set( 'shipping_' . $field, $value );
				WC()->session->set( 'billing_' . $field, $value );
			}
		}

		WC()->customer->save();

		if ( is_user_logged_in() ) {
			$user_id = get_current_user_id();

			if ( ! is_null( $shipping_data['first_name'] ) ) {
				update_user_meta( $user_id, 'shipping_first_name', $shipping_data['first_name'] );
			}
			if ( ! is_null( $shipping_data['last_name'] ) ) {
				update_user_meta( $user_id, 'shipping_last_name', $shipping_data['last_name'] );
			}
			if ( ! is_null( $shipping_data['company'] ) ) {
				update_user_meta( $user_id, 'shipping_company', $shipping_data['company'] );
			}
			if ( ! is_null( $shipping_data['address_1'] ) ) {
				update_user_meta( $user_id, 'shipping_address_1', $shipping_data['address_1'] );
			}
			update_user_meta( $user_id, 'shipping_address_2', '' );

			if ( ! is_null( $shipping_data['city'] ) ) {
				update_user_meta( $user_id, 'shipping_city', $shipping_data['city'] );
			}
			if ( ! is_null( $shipping_data['state'] ) ) {
				update_user_meta( $user_id, 'shipping_state', $shipping_data['state'] );
			}
			if ( ! is_null( $shipping_data['postcode'] ) ) {
				update_user_meta( $user_id, 'shipping_postcode', $shipping_data['postcode'] );
			}
			if ( ! is_null( $shipping_data['country'] ) ) {
				update_user_meta( $user_id, 'shipping_country', $shipping_data['country'] );
			}
			if ( ! is_null( $shipping_data['phone'] ) ) {
				update_user_meta( $user_id, 'shipping_phone', $shipping_data['phone'] );
			}
			update_user_meta( $user_id, 'shipping_neighborhood', $shipping_data['neighborhood'] );
			update_user_meta( $user_id, 'shipping_number', '' );

			if ( ! is_null( $shipping_data['first_name'] ) ) {
				update_user_meta( $user_id, 'billing_first_name', $shipping_data['first_name'] );
			}
			if ( ! is_null( $shipping_data['last_name'] ) ) {
				update_user_meta( $user_id, 'billing_last_name', $shipping_data['last_name'] );
			}
			if ( ! is_null( $shipping_data['company'] ) ) {
				update_user_meta( $user_id, 'billing_company', $shipping_data['company'] );
			}
			if ( ! is_null( $shipping_data['address_1'] ) ) {
				update_user_meta( $user_id, 'billing_address_1', $shipping_data['address_1'] );
			}
			update_user_meta( $user_id, 'billing_address_2', '' );

			if ( ! is_null( $shipping_data['city'] ) ) {
				update_user_meta( $user_id, 'billing_city', $shipping_data['city'] );
			}
			if ( ! is_null( $shipping_data['state'] ) ) {
				update_user_meta( $user_id, 'billing_state', $shipping_data['state'] );
			}
			if ( ! is_null( $shipping_data['postcode'] ) ) {
				update_user_meta( $user_id, 'billing_postcode', $shipping_data['postcode'] );
			}
			if ( ! is_null( $shipping_data['country'] ) ) {
				update_user_meta( $user_id, 'billing_country', $shipping_data['country'] );
			}
			if ( ! is_null( $shipping_data['phone'] ) ) {
				update_user_meta( $user_id, 'billing_phone', $shipping_data['phone'] );
			}
			update_user_meta( $user_id, 'billing_neighborhood', $shipping_data['neighborhood'] );
			update_user_meta( $user_id, 'billing_number', '' );
		}

		$cart_items = WC()->cart->get_cart();

		if ( empty( $cart_items ) ) {
			wp_send_json_error( [
				'status'  => false,
				'message' => 'O carrinho está vazio.',
			], 400 );
		}

		$only_digital = true;
		foreach ( $cart_items as $cart_item ) {
			$product = $cart_item['data'];
			if ( ! $product->is_virtual() && ! $product->is_downloadable() ) {
				$only_digital = false;
				break;
			}
		}

		if ( $only_digital ) {
			$cart_count = WC()->cart->get_cart_contents_count();

			$message = $cart_count === 1
				? 'O produto no carrinho é digital ou baixável e não requer cálculo de frete.'
				: 'Todos os produtos no carrinho são digitais ou baixáveis e não requerem cálculo de frete.';

			wp_send_json_success( [
				'status'     => true,
				'digital'    => true,
				'cart_count' => $cart_count,
				'message'    => $message,
			], 200 );
		}

		$contents_cost = 0;
		foreach ( $cart_items as $cart_item ) {
			$contents_cost += floatval( $cart_item['line_total'] );
		}

		$package = [
			'contents'        => $cart_items,
			'contents_cost'   => $contents_cost,
			'applied_coupons' => WC()->cart->get_applied_coupons(),
			'user'            => [
				'ID' => get_current_user_id(),
			],
			'destination'     => [
				'country'   => $shipping_data['country'],
				'state'     => $shipping_data['state'],
				'postcode'  => $shipping_data['postcode'],
				'city'      => $shipping_data['city'],
				'address_1' => $shipping_data['address_1'],
				'address_2' => $shipping_data['address_2'],
			],
		];

		WC()->shipping()->reset_shipping();

		WC()->customer->set_shipping_location(
			$shipping_data['country'],
			$shipping_data['state'],
			$shipping_data['postcode'],
			$shipping_data['city']
		);

		WC()->cart->calculate_totals();

		$packages = WC()->shipping()->get_packages();

		$shipping_rates      = [];
		$currency_symbol     = get_woocommerce_currency_symbol();
		$currency_minor_unit = wc_get_price_decimals();

		foreach ( $packages as $package ) {
			if ( isset( $package['rates'] ) && is_array( $package['rates'] ) ) {
				foreach ( $package['rates'] as $rate ) {
					$shipping_rates[] = [
						'id'        => $rate->get_id(),
						'label'     => $rate->get_label(),
						'cost'      => $rate->get_cost(),
						'meta_data' => $rate->get_meta_data(),
					];
				}
			}
		}

		$total_quantity = 0;
		foreach ( WC()->cart->get_cart() as $cart_item ) {
			$total_quantity += $cart_item['quantity'];
		}

		wp_send_json_success( [
			'message' => 'Endereço de envio registrado com sucesso e frete calculado.',
			'cart'    => [
				'currency_symbol'     => $currency_symbol,
				'currency_minor_unit' => $currency_minor_unit,
				'quantity'            => $total_quantity,
			],
			'shipping_rates' => $shipping_rates,
		] );
	}

	/**
	 * AJAX: retorna total do carrinho e status de frete grátis.
	 *
	 * Usado pela barra de progresso de frete grátis.
	 */
	public function get_cart_shipping_status () {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			wp_send_json_error( [
				'error'   => true,
				'message' => 'WooCommerce não está disponível.',
			], 400 );
		}

		$cart     = WC()->cart;
		$customer = WC()->customer;

		$calc_base = \Shipping_Simulator\Admin\Calculadora_Settings::get_option( 'woo_better_free_shipping_calc_base', 'subtotal' );

		if ( 'total' === $calc_base ) {
			$cart_total = (float) $cart->get_subtotal() - (float) $cart->get_discount_total();
		} else {
			$cart_total = $cart->get_displayed_subtotal();
		}

		$has_free_shipping              = false;
		$is_free_shipping_by_product_rate = false;

		if ( $customer && method_exists( $customer, 'get_shipping_postcode' ) && ! empty( $customer->get_shipping_postcode() ) ) {
			$cart->calculate_shipping();

			$packages = $cart->get_shipping_packages();

			foreach ( $packages as $package_key => $package ) {
				$session_key  = 'shipping_for_package_' . $package_key;
				$stored_rates = WC()->session->get( $session_key );

				if ( ! empty( $stored_rates['rates'] ) ) {
					foreach ( $stored_rates['rates'] as $rate_id => $rate ) {
						if ( floatval( $rate->cost ) === 0.0 ) {
							$has_free_shipping = true;

							if ( method_exists( $rate, 'get_label' ) && strpos( $rate->get_label(), 'Frete Grátis (Produto)' ) !== false ) {
								$is_free_shipping_by_product_rate = true;
							}
							break 2;
						}
					}
				}
			}
		}

		wp_send_json_success( [
			'freeShipping'           => $has_free_shipping,
			'cartTotal'              => $cart_total,
			'freeShippingByProduct'  => $is_free_shipping_by_product_rate,
		] );
	}

	/**
	 * Converte sigla de estado em nome por extenso.
	 *
	 * @param string $sigla
	 * @return string
	 */
	private static function get_state_name_from_sigla ( $sigla ) {
		$estados = [
			'AC' => 'Acre', 'AL' => 'Alagoas', 'AP' => 'Amapá', 'AM' => 'Amazonas',
			'BA' => 'Bahia', 'CE' => 'Ceará', 'DF' => 'Distrito Federal',
			'ES' => 'Espírito Santo', 'GO' => 'Goiás', 'MA' => 'Maranhão',
			'MT' => 'Mato Grosso', 'MS' => 'Mato Grosso do Sul', 'MG' => 'Minas Gerais',
			'PA' => 'Pará', 'PB' => 'Paraíba', 'PR' => 'Paraná', 'PE' => 'Pernambuco',
			'PI' => 'Piauí', 'RJ' => 'Rio de Janeiro', 'RN' => 'Rio Grande do Norte',
			'RS' => 'Rio Grande do Sul', 'RO' => 'Rondônia', 'RR' => 'Roraima',
			'SC' => 'Santa Catarina', 'SP' => 'São Paulo', 'SE' => 'Sergipe',
			'TO' => 'Tocantins',
		];

		return array_key_exists( $sigla, $estados ) ? $estados[ $sigla ] : $sigla;
	}

	/**
	 * Verifica se está rodando no WordPress Playground.
	 *
	 * @return bool
	 */
	private function is_playground_environment () {
		$current_url = home_url();

		if ( is_multisite() ) {
			$network_url = network_home_url();
			if ( strpos( $network_url, 'playground.wordpress.net' ) !== false ) {
				return true;
			}
		}

		$server_name = isset( $_SERVER['SERVER_NAME'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_NAME'] ) ) : '';
		if ( strpos( $server_name, 'playground.wordpress.net' ) !== false ) {
			return true;
		}

		return strpos( $current_url, 'playground.wordpress.net' ) !== false;
	}

}
