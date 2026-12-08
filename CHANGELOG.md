# Changelog

All notable changes to this project will be documented in this file.

## 3.1.0 - 2026-10-21

[Source code changes](https://github.com/LinkNacional/shipping-simulator-for-woocommerce/compare/3.0.7...3.1.0)

-   A tela de configurações foi refeita com abas (Geral, Frete grátis, Shortcodes, Produto, Carrinho, Cache) e cards, deixando as opções relacionadas agrupadas.
-   Um cartão lateral reúne os canais de suporte (WhatsApp e Telegram) e apresenta os recursos da versão PRO.
-   As opções de cor passam a usar seletor de cor, com o código hexadecimal ao lado.
-   Títulos, subtítulos e descrições dos campos foram reposicionados para facilitar a leitura de cada opção.
-   As opções dependentes agora ficam aninhadas logo abaixo da opção que as habilita. Nenhuma configuração salva muda de nome, então os ajustes já feitos continuam valendo.
-   As opções que ficam travadas por dependerem de outra (ex.: "Somente frete grátis" com o frete grátis por valor mínimo desligado) não guardam mais o valor antigo — o bloqueio agora é só visual e o valor exibido é o que fica salvo.

## 3.0.8 - 2026-12-08

[Source code changes](https://github.com/LinkNacional/shipping-simulator-for-woocommerce/compare/3.0.7...3.0.8)

-   Calcular o frete na página do produto não substitui mais o carrinho do cliente logado. Se algo dentro da cotação recalculasse os totais (método de frete de terceiro) ou o cálculo falhasse, o item simulado `simulated_*` era gravado na sessão no lugar do carrinho real, e o cliente voltava ao carrinho só com o produto da página. O carrinho agora é guardado e restaurado nas duas calculadoras, inclusive quando o cálculo lança exceção.

## 3.0.7 - 2026-11-25

[Source code changes](https://github.com/LinkNacional/shipping-simulator-for-woocommerce/compare/3.0.6...3.0.7)

-   A barra de progresso de frete grátis deixa de tratar falhas de outros plugins como erro próprio: o script não repassa mais a rejeição da Store API e, quando a consulta do carrinho falha, mantém o último estado válido em vez de exibir "Um erro desconhecido ocorreu".

## 3.0.6 - 2026-10-26

[Source code changes](https://github.com/LinkNacional/shipping-simulator-for-woocommerce/compare/3.0.5...3.0.6)

-   No carrinho clássico (shortcode), o estado passa a ser sempre preenchido a partir do CEP, mesmo quando a consulta de CEP está indisponível. Antes, o cálculo podia rodar sem o estado e o carrinho exibia "Nenhuma opção de entrega foi encontrada para XXXXX-XXX" para qualquer CEP.
-   As consultas de CEP agora ficam em cache, então cálculos repetidos de frete deixam de depender do serviço externo a cada requisição.
-   Um CEP desconhecido passa a exibir um aviso claro ("confira o número e tente novamente") em vez de apenas o resultado vazio de frete.
-   O estado deduzido do CEP passou a respeitar as faixas próprias de Roraima e do Entorno do Distrito Federal em Goiás, que antes eram lidas como Amazonas e Distrito Federal.

## 3.0.5 - 2026-10-21

[Source code changes](https://github.com/LinkNacional/shipping-simulator-for-woocommerce/compare/3.0.4...3.0.5)

-   As opções que ficam travadas por dependerem de outra (ex.: "Somente frete grátis" com o frete grátis por valor mínimo desligado) não guardam mais o valor antigo — o bloqueio agora é só visual e o valor exibido é o que fica salvo.

## 3.0.4 - 2026-10-21

[Source code changes](https://github.com/LinkNacional/shipping-simulator-for-woocommerce/compare/3.0.3...3.0.4)

-   Durante o carregamento, o texto abaixo da barra de progresso deixa de repetir a mensagem que já aparece dentro da barra e mantém a própria altura reservada, então o componente não "pula" mais a cada atualização do carrinho.
-   A altura reservada é medida novamente ao girar o celular ou redimensionar a janela, mantendo o layout estável em qualquer largura de tela.

## 3.0.3 - 2026-10-08

[Source code changes](https://github.com/LinkNacional/shipping-simulator-for-woocommerce/compare/3.0.2...3.0.3)

-   Em lojas do Brasil, a calculadora de frete nativa no carrinho (shortcode) agora exibe apenas o campo de CEP; os campos de país, estado e cidade ficam ocultos (outras lojas seguem com a calculadora padrão).
-   Ao informar o CEP, o endereço é preenchido automaticamente para cobrança e entrega (cidade, estado e rua), e o bairro é guardado na sessão/perfil.
-   O CEP agora é salvo no formato brasileiro (00000-000).

## 3.0.2 - 2026-09-09

[Source code changes](https://github.com/LinkNacional/shipping-simulator-for-woocommerce/compare/3.0.1...3.0.2)

-   O aviso de woo-better desatualizado agora volta a aparecer depois que o usuário dispensa o aviso de beta-teste (enquanto o woo-better continua abaixo da 5.0.0), evitando que o usuário fique sem botão de atualização.
-   Removida a menção à correção do campo de número do Gutenberg (pertencente ao woo-better) do texto da tela de configurações.

## 3.0.1 - 2026-09-08

[Source code changes](https://github.com/LinkNacional/shipping-simulator-for-woocommerce/compare/3.0.0...3.0.1)

-   O aviso de atualização do woo-better agora instala a versão 5.0.0 diretamente do GitHub e só aparece quando a versão instalada é inferior a 4.17.2.
-   Removido o aviso desatualizado de formato de CNPJ alfanumérico da tela de configurações.

## 3.0.0 - 2026-08-27

[Source code changes](https://github.com/LinkNacional/shipping-simulator-for-woocommerce/compare/2.5.0...3.0.0)

-   Nova calculadora de frete por CEP nas páginas de produto e carrinho, com preenchimento automático do endereço (rua/cidade/estado), campo e botão estilizados e lista de métodos de envio com preço e prazo estimado.
-   Resultados armazenados em cache e último CEP lembrado, evitando novas consultas desnecessárias.
-   Barra de progresso de frete grátis no carrinho com valor mínimo, mensagem de valor restante e mensagem de sucesso configuráveis.
-   Opção de "Frete Grátis" por produto (aba Envio do produto) e regras de frete grátis por valor mínimo.
-   Corrigida a ocultação dos campos de endereço no checkout e carrinho quando o frete está desabilitado, incluindo checkout em blocos (Gutenberg) e checkout clássico/shortcode.
-   Nova aba "Calculadora de frete" (WooCommerce > Configurações) com configurações importadas automaticamente do plugin woo-better quando instalado.

## 2.5.0 - 2026-08-18

[Source code changes](https://github.com/LinkNacional/shipping-simulator-for-woocommerce/compare/2.4.4...2.5.0)

-   Removido o aviso de doação do painel administrativo.
-   Corrigidos os text-domains para melhor suporte a traduções.
-   Requer WordPress 6.0+ e PHP 8.2+.
-   Permitir múltiplos simuladores de frete na mesma página (corrige compatibilidade com Elementor).

## 2.4.3 - 2025-09-29

[Source code changes](https://github.com/LinkNacional/shipping-simulator-for-woocommerce/compare/2.4.2...2.4.3)

-   Minor fix.
-   Tested up to WooCommerce 10.2

## 2.4.2 - 2025-04-10

[Source code changes](https://github.com/LinkNacional/shipping-simulator-for-woocommerce/compare/2.4.1...2.4.2)

-   Fix: wierd bug since WooCommerce 9.8

## 2.4.1 - 2025-04-09

[Source code changes](https://github.com/LinkNacional/shipping-simulator-for-woocommerce/compare/2.4.0...2.4.1)

-   Misc: Fix w.org plugin tags

## 2.4.0 - 2025-04-08

[Source code changes](https://github.com/LinkNacional/shipping-simulator-for-woocommerce/compare/2.3.5...2.4.0)

-   Tested up to WordPress 6.8
-   Improve shortcode

## 2.3.5 - 2024-12-05

[Source code changes](https://github.com/LinkNacional/shipping-simulator-for-woocommerce/compare/2.3.4...2.3.5)

-   Tested up to WordPress 6.7
-   Minor fixes

## 2.3.4 - 2024-08-26

[Source code changes](https://github.com/LinkNacional/shipping-simulator-for-woocommerce/compare/2.3.3...2.3.4)

-   Tested up to WordPress 6.6
-   Autofill don't includes complement (address_2) anymore.

## 2.3.3 - 2023-11-19

[Source code changes](https://github.com/LinkNacional/shipping-simulator-for-woocommerce/compare/2.3.2...2.3.3)

-   Tested up to WordPress 6.4

## 2.3.2 - 2023-09-22

[Source code changes](https://github.com/LinkNacional/shipping-simulator-for-woocommerce/compare/2.3.1...2.3.2)

-   Fix: missing translation for some strings.

## 2.3.1 - 2023-09-20

[Source code changes](https://github.com/LinkNacional/shipping-simulator-for-woocommerce/compare/2.3.0...2.3.1)

-   Fix: Street name duplicated in customer address.

## 2.3.0 - 2023-09-19

[Source code changes](https://github.com/LinkNacional/shipping-simulator-for-woocommerce/compare/2.2.2...2.3.0)

-   Tweak: Now uses the [OpenCEP API](https://opencep.com/) to search addresses.
-   Tweak: Renamed filter hook from `woocommerce_correios_get_estimating_delivery` to `wc_shipping_simulator_get_estimating_delivery`.
-   Tweak: Delivery estimating will be shown for other delivery methods.
-   Fix: street name was not updating.

## 2.2.2 - 2023-08-14

[Source code changes](https://github.com/LinkNacional/shipping-simulator-for-woocommerce/compare/2.2.1...2.2.2)

-   Tweak: Remove an uncessary internal check for variations.

## 2.2.1 - 2023-07-20

[Source code changes](https://github.com/LinkNacional/shipping-simulator-for-woocommerce/compare/2.2.0...2.2.1)

-   Add `data-cfasync="false"` attribute on simulator's script tag. This makes the Cloudflare Rocket Loader ignore this tag.
-   Add `defer` attribute on simulator's script tag.
-   New filter hook: `wc_shipping_simulator_script_use_defer`.
-   New filter hook: `wc_shipping_simulator_script_disable_cfrocket`.

## 2.2.0 - 2023-06-20

[Source code changes](https://github.com/LinkNacional/shipping-simulator-for-woocommerce/compare/2.1.0...2.2.0)

-   New filter hook: `woocommerce_correios_get_estimating_delivery`.
-   New filter hook: `wc_shipping_simulator_integration_estimating_delivery_enabled`.
-   New filter hook: `wc_shipping_simulator_integration_estimating_delivery_check_rate`.
-   New filter hook: `wc_shipping_simulator_integration_estimating_delivery_metadata`.
-   New filter hook: `wc_shipping_simulator_integration_estimating_delivery_days`.

## 2.1.0 - 2023-05-28

[Source code changes](https://github.com/LinkNacional/shipping-simulator-for-woocommerce/compare/2.0.0...2.1.0)

-   New filter hook: `wc_shipping_simulator_wrapper_css_class`.
-   Tweak: improve inline inputs form layout.
-   Tweak: improve general CSS.
-   Fix: hide free shipping if requires coupon.

## 2.0.0 - 2023-05-15

[Source code changes](https://github.com/LinkNacional/shipping-simulator-for-woocommerce/compare/1.9.0...2.0.0)

-   Tweak: Removed nonce validation from simulator form.
-   Tweak: Added CSS to make the simulator input and button appears side by side.

## 1.9.0 - 2023-03-08

[Source code changes](https://github.com/LinkNacional/shipping-simulator-for-woocommerce/compare/1.8.0...1.9.0)

-   Tweak: Change input mask for Brazilian postcodes from "99 999-999" to "99999-999" (removed a whitespace).
-   Tweak: Improve the shipping calculation for better compatibility with other plugins.

## 1.8.0 - 2023-03-02

[Source code changes](https://github.com/LinkNacional/shipping-simulator-for-woocommerce/compare/1.7.0...1.8.0)

-   The simulator now notifies when an error is preventing it from working correctly. An empty screen is no longer shown.

## 1.7.0 - 2023-01-16

[Source code changes](https://github.com/LinkNacional/shipping-simulator-for-woocommerce/compare/1.6.0...1.7.0)

-   Feature: Display the simulator in backorder products.

## 1.6.0 - 2022-10-28

[Source code changes](https://github.com/LinkNacional/shipping-simulator-for-woocommerce/compare/1.5.0...1.6.0)

-   Feature: Improve simulator/frontend accessibility. #36
-   New action hook: `wc_shipping_simulator_form_before_button`. #42

## 1.5.0 - 2022-10-25

[Source code changes](https://github.com/LinkNacional/shipping-simulator-for-woocommerce/compare/1.4.0...1.5.0)

-   Fix: Shipping simulator appearing for external and grouped products. #39

## 1.4.0 - 2022-09-28

[Source code changes](https://github.com/LinkNacional/shipping-simulator-for-woocommerce/compare/1.3.3...1.4.0)

-   Feature: automatically disables built-in shipping simulator of "Melhor Envio" plugin.

## 1.3.3 - 2022-08-02

[Source code changes](https://github.com/LinkNacional/shipping-simulator-for-woocommerce/compare/1.3.2...1.3.3)

-   Fix: delete plugin database options on uninstallation.
-   New filter hook: `wc_shipping_simulator_get_template_full_path` can be used to override the path of a template file.

## 1.3.2 - 2022-08-01

[Source code changes](https://github.com/LinkNacional/shipping-simulator-for-woocommerce/compare/1.3.1...1.3.2)

-   Fix: conflict with jquery-mask library (present on many sites).

## 1.3.1 - 2022-07-26

[Source code changes](https://github.com/LinkNacional/shipping-simulator-for-woocommerce/compare/1.3.0...1.3.1)

-   Feature: Correios integration now fill the package address with city, street and neighborhood. Useful to some shipping methods like Lalamove.
-   Fix: better message when missing a variation.
-   Fix: free shipping was unavailable for non logged in users.
-   Fix: PHP v8+ deprecation notice.
-   i18n: Frontend unexpected error and timeout is now translatable.

## 1.3.0 - 2022-07-25

[Source code changes](https://github.com/LinkNacional/shipping-simulator-for-woocommerce/compare/1.2.0...1.3.0)

-   New settings option: Update customer address (disabled by default). Now, the customer address can be updated when a shipping simulation returns shipping options.
-   New filter hook: `wc_shipping_simulator_settings_field`
-   Fix: don't display the simulator in products out of stock.

## 1.2.0 - 2022-07-24

[Source code changes](https://github.com/LinkNacional/shipping-simulator-for-woocommerce/compare/1.1.1...1.2.0)

-   Feature: automatically simulates shipping when the customer finishes typing the postcode.
-   Fix: simulator no longer crashes on timeout error.

## 1.1.1 - 2022-07-20

[Source code changes](https://github.com/LinkNacional/shipping-simulator-for-woocommerce/compare/1.1.0...1.1.1)

-   Remove `Update URI: false` from header.

## 1.1.0 - 2022-07-20

[Source code changes](https://github.com/LinkNacional/shipping-simulator-for-woocommerce/compare/1.0.2...1.1.0)

-   Fix correios integration
-   Fix shipping simulations with product variations
-   New settings option: Debug mode (disabled by default)
-   New settings option: Product variation is required (enabled by default). Disable this option to allow customers simulate shipping rates even when a variation is not selected on variable products.
-   Now is possible log the shipping simulations with debug mode enabled
-   Now a box with helpful informations appears on product page with debug mode enabled
-   New filter hook: `wc_shipping_simulator_package_validate_virtual_product`
-   Renamed filter hook: from `wc_shipping_simulator_shipping_package_item` to `wc_shipping_simulator_package_item`
-   Renamed filter hook: from `wc_shipping_simulator_shipping_package_rates` to `wc_shipping_simulator_package_rates`
-   Renamed filter hook: from `wc_shipping_simulator_shipping_package_data` to `wc_shipping_simulator_package_data`

## 1.0.2 - 2022-07-19

[Source code changes](https://github.com/LinkNacional/shipping-simulator-for-woocommerce/compare/1.0.1...1.0.2)

-   Improve frontend javascript

## 1.0.1 - 2022-07-19

[Source code changes](https://github.com/LinkNacional/shipping-simulator-for-woocommerce/compare/1.0.0...1.0.1)

-   Move support and donation links from plugin actions to plugin meta

## 1.0.0 - 2022-07-18

-   Initial release