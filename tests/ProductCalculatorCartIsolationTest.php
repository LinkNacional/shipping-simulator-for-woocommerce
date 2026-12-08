<?php
/**
 * Regressão da issue #129: calcular o frete na página do produto NÃO pode
 * substituir o carrinho da sessão pelo item simulado.
 *
 * O simulador cota um único produto montando um pacote à parte. Para que os
 * filtros de frete enxerguem só esse produto, o carrinho em memória é trocado
 * por um item `simulated_*` durante o cálculo. Dois vetores reais fazem esse
 * item escapar para a sessão do cliente:
 *
 *   1. algo dentro da janela chama `WC()->cart->calculate_totals()` (métodos de
 *      frete de terceiro costumam recalcular) — o `set_session()` do core grava
 *      o carrinho simulado;
 *   2. o cálculo de frete lança — sem `finally` o carrinho simulado fica no lugar
 *      e o `shutdown` do WooCommerce persiste na sessão.
 *
 * Nos dois casos o cliente logado volta ao carrinho só com o produto da página.
 *
 * @package Shipping_Simulator\Tests
 */

namespace Shipping_Simulator\Tests;

use Shipping_Simulator\Calculadora_Api;
use Shipping_Simulator\Request;

class ProductCalculatorCartIsolationTest extends TestCase {

	/**
	 * IDs dos produtos do carrinho original.
	 *
	 * @var int[]
	 */
	private $cart_product_ids = [];

	/**
	 * Produto usado na simulação (o que NÃO está no carrinho).
	 *
	 * @var int
	 */
	private $simulated_product_id = 0;

	protected function setUp(): void {
		parent::setUp();

		wc_clear_notices();

		$this->create_shipping_zone();

		$this->cart_product_ids = [
			$this->create_simple_product( 30.0 )->get_id(),
			$this->create_simple_product( 45.0 )->get_id(),
		];
		$this->simulated_product_id = $this->create_simple_product( 20.0 )->get_id();

		if ( WC()->customer ) {
			WC()->customer->set_shipping_country( 'BR' );
			WC()->customer->set_billing_country( 'BR' );
		}
	}

	protected function tearDown(): void {
		remove_all_filters( 'woocommerce_before_get_rates_for_package' );
		wp_set_current_user( 0 );
		WC()->cart->empty_cart();
		parent::tearDown();
	}

	/**
	 * Cria uma zona de frete para todo o Brasil com um flat rate, para o cálculo
	 * devolver ao menos uma taxa.
	 */
	private function create_shipping_zone(): void {
		$zone = new \WC_Shipping_Zone();
		$zone->set_zone_name( 'Brasil (teste)' );
		$zone->add_location( 'BR', 'country' );
		$zone->save();

		$instance_id = $zone->add_shipping_method( 'flat_rate' );

		update_option(
			'woocommerce_flat_rate_' . $instance_id . '_settings',
			[
				'title'      => 'Frete teste',
				'tax_status' => 'none',
				'cost'       => '10',
			]
		);

		WC()->shipping()->load_shipping_methods();
	}

	private function create_simple_product( float $price ): \WC_Product {
		$product = new \WC_Product_Simple();
		$product->set_name( 'Produto ' . wp_rand( 1000, 9999 ) );
		$product->set_regular_price( (string) $price );
		$product->set_price( (string) $price );
		$product->set_status( 'publish' );
		$product->save();

		return $product;
	}

	/**
	 * Reproduz um plugin de frete que recalcula os totais do carrinho durante o
	 * cálculo das taxas (roda uma única vez, para não recursar).
	 */
	private function hook_totals_recalculation_inside_rates(): void {
		$done = false;

		add_action(
			'woocommerce_before_get_rates_for_package',
			function () use ( &$done ) {
				if ( $done ) {
					return;
				}
				$done = true;
				WC()->cart->calculate_totals();
			}
		);
	}

	/**
	 * Reproduz um método de frete que estoura durante o cálculo das taxas.
	 */
	private function hook_rate_exception(): void {
		add_action(
			'woocommerce_before_get_rates_for_package',
			function () {
				throw new \RuntimeException( 'Falha do método de frete' );
			}
		);
	}

	/**
	 * Monta o carrinho original de um cliente logado e devolve as chaves
	 * persistidas na sessão.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function seed_logged_in_cart(): array {
		$user_id = self::factory()->user->create( [ 'role' => 'customer' ] );
		wp_set_current_user( $user_id );

		foreach ( $this->cart_product_ids as $product_id ) {
			WC()->cart->add_to_cart( $product_id, 1 );
		}

		WC()->cart->calculate_totals();
		WC()->cart->set_session();
		WC()->session->save_data();

		return (array) WC()->session->get( 'cart', [] );
	}

	/**
	 * Chama o endpoint AJAX do simulador da página do produto e captura o JSON.
	 * A exceção de um método de frete sobe até aqui, como na requisição real.
	 */
	private function dispatch_product_simulation( int $product_id ): void {
		$_SERVER['HTTP_NONCE'] = wp_create_nonce( Calculadora_Api::ACTION_REGISTER_PRODUCT );

		$_POST = [
			'action'     => Calculadora_Api::ACTION_REGISTER_PRODUCT,
			'product_id' => $product_id,
			'quantity'   => 1,
			'shipping'   => [
				'postcode'  => '01310-100',
				'country'   => 'BR',
				'state'     => 'SP',
				'city'      => 'São Paulo',
				'address_1' => 'Avenida Paulista',
			],
		];

		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter(
			'wp_die_ajax_handler',
			function () {
				return function () {
					throw new \WPDieException( 'ajax_die' );
				};
			}
		);

		// wp_send_json() imprime o JSON e chama wp_die(): o buffer evita que a
		// saída vaze para o PHPUnit (o que marcaria o teste como risky).
		ob_start();
		try {
			( new Calculadora_Api() )->register_product_address();
		} catch ( \WPDieException $e ) {
			// wp_send_json() encerra a requisição: o JSON já foi impresso.
		} finally {
			ob_end_clean();
		}
	}

	/**
	 * Nenhuma chave `simulated_*` pode sobrar na sessão, e os itens originais
	 * precisam continuar lá.
	 *
	 * @param array<string, array<string, mixed>> $session_cart Carrinho da sessão.
	 * @param string                              $message      Contexto da falha.
	 */
	private function assert_session_cart_untouched( array $session_cart, string $message ): void {
		foreach ( array_keys( $session_cart ) as $key ) {
			$this->assertStringNotContainsString( 'simulated_', (string) $key, $message );
		}

		$product_ids = array_map(
			static function ( $item ) {
				return (int) $item['product_id'];
			},
			array_values( $session_cart )
		);

		sort( $product_ids );
		$expected = $this->cart_product_ids;
		sort( $expected );

		$this->assertSame( $expected, $product_ids, $message );
	}

	public function test_session_cart_survives_totals_recalculation_inside_the_simulation(): void {
		$original_session_cart = $this->seed_logged_in_cart();
		$this->assertCount( 2, $original_session_cart, 'Pré-condição: carrinho com 2 itens.' );

		$this->hook_totals_recalculation_inside_rates();

		$this->dispatch_product_simulation( $this->simulated_product_id );

		$this->assert_session_cart_untouched(
			(array) WC()->session->get( 'cart', [] ),
			'Recálculo de totais dentro da simulação não pode trocar o carrinho da sessão.'
		);
	}

	public function test_in_memory_cart_survives_rate_exception(): void {
		$this->seed_logged_in_cart();

		$this->hook_rate_exception();

		try {
			$this->dispatch_product_simulation( $this->simulated_product_id );
		} catch ( \RuntimeException $e ) {
			// A falha do método de frete sobe na requisição real; o carrinho
			// precisa ter sido restaurado mesmo assim.
		}

		$keys = array_map( 'strval', array_keys( WC()->cart->get_cart() ) );

		foreach ( $keys as $key ) {
			$this->assertStringNotContainsString( 'simulated_', $key, 'Carrinho em memória ficou com o item simulado.' );
		}

		$this->assertCount( 2, $keys, 'Carrinho em memória deve continuar com os 2 itens.' );
	}

	public function test_session_cart_survives_rate_exception(): void {
		$this->seed_logged_in_cart();

		$this->hook_rate_exception();

		try {
			$this->dispatch_product_simulation( $this->simulated_product_id );
		} catch ( \RuntimeException $e ) {
			// idem
		}

		// O `shutdown` do WooCommerce é quem persiste a sessão no fim da
		// requisição: simula esse momento.
		WC()->session->save_data();

		$this->assert_session_cart_untouched(
			(array) WC()->session->get( 'cart', [] ),
			'Exceção no cálculo não pode deixar o carrinho simulado na sessão.'
		);
	}

	/**
	 * A calculadora legada usa o mesmo truque (`Shipping_Package::modify_cart_info`)
	 * e sofre do mesmo vazamento.
	 */
	public function test_legacy_simulator_does_not_leak_into_the_session(): void {
		$this->seed_logged_in_cart();

		$this->hook_totals_recalculation_inside_rates();

		$_POST = [
			'product_id' => $this->simulated_product_id,
			'quantity'   => 1,
			'postcode'   => '01310-100',
		];

		$request = new Request();
		// ReflectionMethod::invoke() acessa métodos privados sem setAccessible()
		// desde o PHP 8.1 (a chamada emite deprecation no PHP 8.5).
		$method  = new \ReflectionMethod( Request::class, 'calculate_shipping' );

		ob_start();
		try {
			$method->invoke( $request, $_POST );
		} catch ( \Throwable $e ) {
			// Rates podem falhar; o carrinho tem que voltar de qualquer jeito.
		} finally {
			ob_end_clean();
		}

		$this->assert_session_cart_untouched(
			(array) WC()->session->get( 'cart', [] ),
			'A calculadora legada também não pode trocar o carrinho da sessão.'
		);
	}
}
