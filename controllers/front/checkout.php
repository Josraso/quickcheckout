<?php
/**
 * Página de checkout de QuickCheckout.
 *
 * @author josra
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class QuickcheckoutCheckoutModuleFrontController extends ModuleFrontController
{
    public $ssl = true;

    /** @var QuickcheckoutCart */
    protected $qcCart;

    /** @var array */
    protected $qcAddresses = array();

    public function init()
    {
        parent::init();

        $link = $this->context->link;
        // Sin acceso (o módulo apagado): el checkout nativo, que es el que le toca
        if (!$this->module->isQuickCheckoutEnabled() || !$this->module->currentCustomerHasAccess()) {
            Tools::redirect($link->getPageLink('order'));
        }
        if (!$this->context->customer->isLogged()) {
            Tools::redirect($link->getPageLink('authentication', null, null, array(
                'back' => urlencode($this->module->getCheckoutUrl()),
            )));
        }
        if (!$this->context->cart->nbProducts()) {
            Tools::redirect($this->module->getCartUrl());
        }

        $this->qcCart = new QuickcheckoutCart($this->module, $this->context);
        $this->qcAddresses = $this->qcCart->getAddresses();
        $this->prepareAddress();
    }

    /**
     * Deja en el carrito una dirección válida del cliente. Al cambiarla se recarga la página para
     * que impuestos, envío y totales se calculen con la nueva.
     */
    protected function prepareAddress()
    {
        if (!$this->qcAddresses) {
            return;
        }

        $current = (int) $this->context->cart->id_address_delivery;
        $requested = (int) Tools::getValue('qc_address');
        if ($requested && isset($this->qcAddresses[$requested])
            && hash_equals(Tools::getToken(false), (string) Tools::getValue('token'))) {
            if ($requested !== $current && $this->qcCart->setAddress($requested)) {
                Tools::redirect($this->module->getCheckoutUrl());
            }

            return;
        }

        // La de facturación es siempre la misma: puede quedar otra si pasó antes por el checkout nativo
        $valid = isset($this->qcAddresses[$current]);
        if (!$valid || (int) $this->context->cart->id_address_invoice !== $current) {
            $ids = array_keys($this->qcAddresses);
            // qc_set evita recargar sin fin si la dirección no se pudiera guardar
            if ($this->qcCart->setAddress($valid ? $current : $ids[0]) && !Tools::getValue('qc_set')) {
                Tools::redirect($this->module->getCheckoutUrl(array('qc_set' => 1)));
            }

            return;
        }

        $this->qcCart->syncProductAddresses();
    }

    public function initContent()
    {
        parent::initContent();

        $cart = $this->context->cart;
        $hasAddress = (bool) $this->qcAddresses;

        $carrierError = $hasAddress ? $this->qcCart->applyCarrier() : '';
        $blockError = $this->qcCart->getCartProblem();
        if ($blockError === '') {
            $blockError = $carrierError !== '' ? $carrierError : $this->qcCart->getPaymentProblem();
        }

        // Sin transportista asignado, el envío y el total todavía no son los del pedido
        $totalsReady = $hasAddress && $carrierError === '';
        $shipping = $totalsReady ? (float) $cart->getOrderTotal(true, Cart::ONLY_SHIPPING) : 0.0;
        $discounts = (float) $cart->getOrderTotal(true, Cart::ONLY_DISCOUNTS);
        $wrapping = $cart->gift ? (float) $cart->getOrderTotal(true, Cart::ONLY_WRAPPING) : 0.0;
        $total = $this->qcCart->getTotal();

        $token = Tools::getToken(false);
        $selected = (int) $cart->id_address_delivery;
        $addresses = array();
        foreach ($this->qcAddresses as $id => $address) {
            $address['url'] = $this->module->getCheckoutUrl(array('qc_address' => $id, 'token' => $token));
            $address['selected'] = $id === $selected;
            $addresses[] = $address;
        }

        $this->context->smarty->assign(array(
            'qc_products' => $this->getProducts(),
            'qc_subtotal' => $this->module->formatPrice($cart->getOrderTotal(true, Cart::ONLY_PRODUCTS)),
            'qc_discounts' => $discounts > 0 ? $this->module->formatPrice(-$discounts) : '',
            'qc_wrapping' => $wrapping > 0 ? $this->module->formatPrice($wrapping) : '',
            'qc_shipping' => $totalsReady ? $this->module->formatPrice($shipping) : '—',
            'qc_shipping_free' => $totalsReady && $shipping == 0,
            'qc_virtual' => (bool) $cart->isVirtualCart(),
            'qc_total' => $totalsReady ? $this->module->formatPrice($total) : '—',
            'qc_total_raw' => number_format($total, 6, '.', ''),
            'qc_addresses' => $addresses,
            'qc_selected_addr' => $selected,
            // Al guardar la dirección, PrestaShop vuelve a «order», que trae de nuevo a esta página
            'qc_add_address_url' => $this->context->link->getPageLink('address', null, null, array('back' => 'order')),
            'qc_can_order' => $hasAddress && $blockError === '',
            'qc_block_error' => $blockError,
            'qc_cart_url' => $this->module->getCartUrl(),
            'qc_process_url' => $this->context->link->getModuleLink($this->module->name, 'processorder', array(), true),
            'qc_connection_error' => $this->module->getMessage('connection'),
            'qc_token' => $token,
        ));

        $this->setTemplate('module:quickcheckout/views/templates/front/checkout.tpl');
    }

    protected function getProducts()
    {
        $products = array();
        foreach ($this->context->cart->getProducts() as $product) {
            // Llega como «producto-imagen»; el enlace solo necesita la imagen
            $image = isset($product['id_image']) ? (string) $product['id_image'] : '';
            if (strpos($image, 'default') === false && strpos($image, '-') !== false) {
                $image = substr($image, strrpos($image, '-') + 1);
            }
            $products[] = array(
                'name' => $product['name'],
                'reference' => $product['reference'],
                'quantity' => (int) $product['cart_quantity'],
                'unit_price' => $this->module->formatPrice($product['price_wt']),
                'total' => $this->module->formatPrice($product['total_wt']),
                'cover' => $image !== '' ? $this->context->link->getImageLink($product['link_rewrite'], $image, 'small_default') : '',
                'attributes' => isset($product['attributes']) ? $product['attributes'] : '',
                'product_url' => $this->context->link->getProductLink(
                    (int) $product['id_product'],
                    null,
                    null,
                    null,
                    null,
                    null,
                    (int) $product['id_product_attribute']
                ),
            );
        }

        return $products;
    }
}
