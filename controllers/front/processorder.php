<?php
/**
 * Crea el pedido (AJAX desde la página de checkout).
 *
 * @author josra
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class QuickcheckoutProcessorderModuleFrontController extends ModuleFrontController
{
    public $ssl = true;

    public function postProcess()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            Tools::redirect($this->module->getCheckoutUrl());
        }

        // La misma puerta que la página: módulo activo, sesión iniciada, token y grupo con acceso
        if (!$this->module->isQuickCheckoutEnabled()) {
            $this->fail('disabled', true);
        }
        if (!$this->context->customer->isLogged()) {
            $this->fail('login', true);
        }
        if (!hash_equals(Tools::getToken(false), (string) Tools::getValue('token'))) {
            $this->fail('token', true);
        }
        if (!$this->module->currentCustomerHasAccess()) {
            $this->fail('disabled', true);
        }

        $cart = $this->context->cart;
        $customer = $this->context->customer;
        $qcCart = new QuickcheckoutCart($this->module, $this->context);

        if (!Validate::isLoadedObject($cart) || (int) $cart->id_customer !== (int) $customer->id) {
            $this->fail('cart_empty', true);
        }

        // La dirección que ve el cliente tiene que ser la del carrito
        $idAddress = (int) Tools::getValue('id_address_delivery');
        $addresses = $qcCart->getAddresses();
        if (!isset($addresses[$idAddress])) {
            $this->fail('address_invalid', true);
        }
        if ($idAddress !== (int) $cart->id_address_delivery || $idAddress !== (int) $cart->id_address_invoice) {
            $this->fail('changed', true);
        }
        $qcCart->syncProductAddresses();

        $problem = $qcCart->applyCarrier();
        if ($problem === '') {
            $problem = $qcCart->getCartProblem();
        }
        if ($problem === '') {
            $problem = $qcCart->getPaymentProblem();
        }
        if ($problem !== '') {
            $this->respond(array('success' => false, 'error' => $problem));
        }

        // Y el total, el que se le ha enseñado
        $total = $qcCart->getTotal();
        if (abs($total - (float) Tools::getValue('total')) >= 0.01) {
            $this->fail('changed', true);
        }

        $this->createOrder($cart, $customer, $qcCart->getPaymentModule(), $total);
    }

    protected function createOrder(Cart $cart, Customer $customer, PaymentModule $payment, $total)
    {
        $idCart = (int) $cart->id;
        $reason = '';
        try {
            $payment->validateOrder(
                $idCart,
                (int) $this->module->getOrderStateId($payment->name, $total),
                $total,
                $payment->displayName,
                null,
                $this->module->getPaymentMailVars($payment->name),
                (int) $this->context->currency->id,
                false,
                $customer->secure_key
            );
        } catch (Exception $e) {
            $reason = $e->getMessage();
        } catch (Throwable $e) {
            $reason = $e->getMessage();
        }

        // Si otro módulo falla después de crearlo, el pedido existe: el cliente no debe repetirlo
        $idOrder = (int) $payment->currentOrder;
        if (!$idOrder) {
            $idOrder = method_exists('Order', 'getIdByCartId')
                ? (int) Order::getIdByCartId($idCart)
                : (int) Order::getOrderByCartId($idCart);
        }
        if ($reason !== '' || !$idOrder) {
            PrestaShopLogger::addLog(
                'QuickCheckout: ' . ($idOrder ? 'pedido ' . $idOrder . ' creado, pero con un error: ' : 'no se pudo crear el pedido: ')
                . ($reason !== '' ? $reason : 'el método de pago ' . $payment->name . ' no devolvió ningún pedido'),
                3,
                null,
                'Cart',
                $idCart,
                true
            );
        }
        if (!$idOrder) {
            $this->respond(array(
                'success' => false,
                'error' => sprintf($this->module->getMessage('order_failed'), $idCart),
            ));
        }

        $this->respond(array(
            'success' => true,
            'redirectUrl' => $this->context->link->getPageLink('order-confirmation', null, null, array(
                'id_cart' => $idCart,
                'id_module' => (int) $payment->id,
                'id_order' => $idOrder,
                'key' => $customer->secure_key,
            )),
        ));
    }

    protected function fail($message, $reload = false)
    {
        $this->respond(array(
            'success' => false,
            'error' => $this->module->getMessage($message),
            'reload' => (bool) $reload,
        ));
    }

    protected function respond(array $data)
    {
        // Un aviso de PHP o de otro módulo no debe romper el JSON
        while (ob_get_level() > 0 && ob_get_length()) {
            ob_end_clean();
        }
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        die(json_encode($data));
    }
}
