<?php

namespace Shipping_Simulator;

/**
 * Protege o carrinho da sessão durante a cotação simulada.
 *
 * As duas calculadoras trocam `WC()->cart->cart_contents` por um item
 * `simulated_*` para cotar um produto isolado. Se algo dentro dessa janela
 * gravar a sessão (recálculo de totais de um método de frete, `shutdown` após
 * uma exceção), o cliente logado perde o carrinho real.
 *
 * Uso:
 *
 *     $guard = Cart_Session_Guard::start();
 *     try { ... } finally { $guard->stop(); }
 *
 * @since 3.0.8
 */
final class Cart_Session_Guard {

	/**
	 * Valores da sessão antes da janela simulada.
	 *
	 * @var array<string, mixed>|null
	 */
	private $session_backup = null;

	/**
	 * Indica se este guard desligou as atualizações de sessão do carrinho.
	 *
	 * @var bool
	 */
	private $disabled_updates = false;

	/**
	 * Inicia a proteção: guarda o carrinho da sessão e, quando o WooCommerce
	 * oferece a API, impede que a sessão seja regravada durante a janela.
	 */
	public static function start () {
		$guard = new self();

		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return $guard;
		}

		$guard->session_backup = [
			'cart'        => WC()->session->get( 'cart' ),
			'cart_totals' => WC()->session->get( 'cart_totals' ),
		];

		// WooCommerce 11.2+: suspende a gravação da sessão para este carrinho.
		if ( WC()->cart && class_exists( '\WC_Cart_Session' )
			&& method_exists( '\WC_Cart_Session', 'set_updates_enabled_for_cart' ) ) {
			\WC_Cart_Session::set_updates_enabled_for_cart( WC()->cart, false );
			$guard->disabled_updates = true;
		}

		return $guard;
	}

	/**
	 * Encerra a proteção e devolve ao carrinho da sessão o conteúdo anterior.
	 */
	public function stop () {
		if ( function_exists( 'WC' ) && WC()->cart && $this->disabled_updates
			&& class_exists( '\WC_Cart_Session' )
			&& method_exists( '\WC_Cart_Session', 'set_updates_enabled_for_cart' ) ) {
			\WC_Cart_Session::set_updates_enabled_for_cart( WC()->cart, true );
			$this->disabled_updates = false;
		}

		if ( null === $this->session_backup || ! function_exists( 'WC' ) || ! WC()->session ) {
			return;
		}

		foreach ( $this->session_backup as $key => $value ) {
			if ( null === $value ) {
				WC()->session->__unset( $key );
			} else {
				WC()->session->set( $key, $value );
			}
		}

		$this->session_backup = null;
	}
}
