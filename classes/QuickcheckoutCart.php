<?php
/**
 * Operaciones sobre el carrito que comparten la página de checkout y el proceso del pedido:
 * dirección, transportista asignado, comprobaciones y totales.
 *
 * @author josra
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class QuickcheckoutCart
{
    /** @var Quickcheckout */
    protected $module;

    /** @var Context */
    protected $context;

    public function __construct($module, Context $context)
    {
        $this->module = $module;
        $this->context = $context;
    }

    /* ------------------------------------------------------------------ */
    /* Direcciones                                                         */
    /* ------------------------------------------------------------------ */

    /**
     * Direcciones activas del cliente, listas para la plantilla e indexadas por id_address.
     */
    public function getAddresses()
    {
        $list = array();
        foreach ($this->context->customer->getAddresses((int) $this->context->language->id) as $address) {
            $id = (int) $address['id_address'];
            $list[$id] = array(
                'id' => $id,
                'alias' => $address['alias'],
                'name' => trim($address['firstname'] . ' ' . $address['lastname']),
                'company' => isset($address['company']) ? (string) $address['company'] : '',
                'line1' => $this->join(array($address['address1'], $address['address2'])),
                'line2' => $this->join(array(
                    $address['postcode'],
                    $address['city'],
                    isset($address['state']) ? $address['state'] : '',
                    $address['country'],
                )),
            );
        }

        return $list;
    }

    protected function join(array $parts)
    {
        return implode(', ', array_filter(array_map('trim', array_map('strval', $parts)), 'strlen'));
    }

    /**
     * Pone la dirección en el carrito y en sus líneas. En 1.7 y 8 el pedido sale con la
     * dirección de las líneas (cart_product), no con la del carrito.
     */
    public function setAddress($idAddress)
    {
        $cart = $this->context->cart;
        $idAddress = (int) $idAddress;

        $cart->updateAddressId((int) $cart->id_address_delivery, $idAddress);
        $cart->id_address_delivery = $idAddress;
        $cart->id_address_invoice = $idAddress;
        if (!$cart->update()) {
            return false;
        }
        $this->syncProductAddresses();

        return true;
    }

    /**
     * Deja todas las líneas del carrito con la dirección del carrito (en 9 ya no hace falta).
     */
    public function syncProductAddresses()
    {
        if (version_compare(_PS_VERSION_, '9.0.0', '<')) {
            $this->context->cart->setNoMultishipping();
        }
    }

    /* ------------------------------------------------------------------ */
    /* Transportista                                                       */
    /* ------------------------------------------------------------------ */

    /**
     * Asigna al carrito el transportista configurado, solo si PrestaShop lo ofrece para este
     * carrito (zona, grupo, peso, precio y restricciones de los productos).
     *
     * @return string vacío si queda asignado, o el motivo por el que no se puede
     */
    public function applyCarrier()
    {
        $cart = $this->context->cart;
        if ($cart->isVirtualCart()) {
            return '';
        }

        $configured = $this->module->getConfiguredCarrier();
        if (!$configured) {
            return $this->module->getMessage($this->module->getConfiguredCarrierId() ? 'carrier_inactive' : 'carrier_missing');
        }

        $idAddress = (int) $cart->id_address_delivery;
        $options = $cart->getDeliveryOptionList(null, true);
        if (empty($options[$idAddress])) {
            return $this->module->getMessage('carrier_unavailable');
        }

        $key = null;
        foreach ($options[$idAddress] as $optionKey => $option) {
            $ids = array_keys($option['carrier_list']);
            if (count($ids) === 1 && (int) $ids[0] === (int) $configured->id) {
                $key = $optionKey;
                break;
            }
        }
        if ($key === null) {
            return $this->module->getMessage('carrier_unavailable');
        }

        $before = array($cart->delivery_option, (int) $cart->id_carrier);
        $cart->setDeliveryOption(array($idAddress => $key));
        if ($before !== array($cart->delivery_option, (int) $cart->id_carrier)) {
            $cart->update();
        }

        // Relee la opción sin caché: es la que usará el pedido
        $selected = $cart->getDeliveryOption(null, false, false);
        if (!isset($selected[$idAddress]) || (string) $selected[$idAddress] !== (string) $key) {
            return $this->module->getMessage('carrier_unavailable');
        }

        return '';
    }

    /* ------------------------------------------------------------------ */
    /* Comprobaciones                                                      */
    /* ------------------------------------------------------------------ */

    /**
     * ¿Hay algo en el carrito que impida pedir? Las mismas comprobaciones que hace el checkout
     * nativo: catálogo, existencias, cantidades y pedido mínimo.
     *
     * @return string vacío si se puede pedir, o el motivo
     */
    public function getCartProblem()
    {
        $cart = $this->context->cart;
        if (!Validate::isLoadedObject($cart) || !$cart->nbProducts()) {
            return $this->module->getMessage('cart_empty');
        }
        if (Configuration::isCatalogMode()) {
            return $this->module->getMessage('catalog_mode');
        }
        // Activo, a la venta y con existencias (o con pedidos sin stock permitidos)
        if ($cart->checkQuantities() !== true) {
            return $this->module->getMessage('stock');
        }
        if (method_exists($cart, 'checkAllProductsAreStillAvailableInThisState')
            && $cart->checkAllProductsAreStillAvailableInThisState() !== true) {
            return $this->module->getMessage('stock');
        }
        if (method_exists($cart, 'checkAllProductsHaveMinimalQuantities')
            && $cart->checkAllProductsHaveMinimalQuantities() !== true) {
            return $this->module->getMessage('minimal_quantity');
        }

        $minimum = (float) Tools::convertPrice((float) Configuration::get('PS_PURCHASE_MINIMUM'), $this->context->currency);
        Hook::exec('overrideMinimalPurchasePrice', array('minimalPurchase' => &$minimum));
        if ($minimum > 0 && (float) $cart->getOrderTotal(false, Cart::ONLY_PRODUCTS) < $minimum) {
            return sprintf($this->module->getMessage('minimum'), $this->module->formatPrice($minimum));
        }

        return '';
    }

    /**
     * Método de pago configurado, o null si no se puede usar.
     */
    public function getPaymentModule()
    {
        $name = $this->module->getConfiguredPaymentModule();
        $payment = $name !== '' ? Module::getInstanceByName($name) : false;

        return $payment instanceof PaymentModule && $payment->active ? $payment : null;
    }

    public function getPaymentProblem()
    {
        if ($this->module->getConfiguredPaymentModule() === '') {
            return $this->module->getMessage('payment_missing');
        }

        return $this->getPaymentModule() ? '' : $this->module->getMessage('payment_unavailable');
    }

    /* ------------------------------------------------------------------ */
    /* Totales                                                             */
    /* ------------------------------------------------------------------ */

    public function getTotal()
    {
        return (float) $this->context->cart->getOrderTotal(true, Cart::BOTH);
    }
}
