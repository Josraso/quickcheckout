<?php
/**
 * QuickCheckout: checkout en una página para los grupos de clientes elegidos, con
 * transportista y método de pago asignados.
 *
 * @author josra
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__FILE__) . '/classes/QuickcheckoutUpdater.php';
require_once dirname(__FILE__) . '/classes/QuickcheckoutCart.php';

class Quickcheckout extends Module
{
    /** Valor de QUICKCHECKOUT_ORDER_STATE: el estado pendiente que corresponda al método de pago */
    const STATE_AUTO = 0;

    public function __construct()
    {
        $this->name = 'quickcheckout';
        $this->tab = 'checkout';
        $this->version = '1.4.2';
        $this->author = 'josra';
        $this->need_instance = 0;
        $this->bootstrap = true;
        $this->ps_versions_compliancy = array(
            'min' => '1.7.0.0',
            'max' => _PS_VERSION_,
        );

        parent::__construct();

        $this->displayName = $this->l('QuickCheckout');
        $this->description = $this->l('Checkout en una sola página para los grupos de clientes que elijas, con transportista y método de pago asignados.');
    }

    /* =========================================================
       INSTALACIÓN
    ========================================================= */

    public function install()
    {
        // Restos de versiones antiguas subidas por FTP: el módulo ya no usa overrides
        $this->removeOldOverrides();

        return parent::install()
            && $this->registerModuleHooks()
            && $this->getUpdater()->registerHooks()
            && $this->installConfig()
            && (bool) $this->getPendingStateId();
    }

    public function uninstall()
    {
        $this->getUpdater()->notifyUninstall();

        foreach (array_keys($this->getDefaults()) as $key) {
            Configuration::deleteByName($key);
        }
        Configuration::deleteByName('QUICKCHECKOUT_OS_PENDING');
        Configuration::deleteByName('QUICKCHECKOUT_UPD_TS');
        Configuration::deleteByName('QUICKCHECKOUT_UPD_INFO');
        Configuration::deleteByName('QUICKCHECKOUT_UPD_SU');
        Configuration::deleteByName('QUICKCHECKOUT_UPD_LT');

        return parent::uninstall();
    }

    public function getDefaults()
    {
        return array(
            'QUICKCHECKOUT_ENABLED' => 0,
            'QUICKCHECKOUT_SKIP_CART' => 0,
            'QUICKCHECKOUT_CARRIER_ID' => 0,
            'QUICKCHECKOUT_PAYMENT_MODULE' => '',
            'QUICKCHECKOUT_GROUPS' => '',
            'QUICKCHECKOUT_ORDER_STATE' => self::STATE_AUTO,
        );
    }

    /**
     * Crea los ajustes que falten sin tocar los que ya existen.
     */
    public function installConfig()
    {
        foreach ($this->getDefaults() as $key => $value) {
            if (Configuration::get($key) === false) {
                Configuration::updateValue($key, $value);
            }
        }

        return true;
    }

    public function registerModuleHooks()
    {
        $ok = true;
        foreach (array('displayHeader', 'actionFrontControllerSetMedia') as $hook) {
            if (!$this->isRegisteredInHook($hook)) {
                $ok = $this->registerHook($hook) && $ok;
            }
        }

        return $ok;
    }

    /**
     * Quita de la tienda los overrides de CartController y OrderController que instalaban las
     * versiones anteriores a la 1.4.0 (en PrestaShop 9 daban error fatal).
     *
     * @return bool true si ya no queda ninguno
     */
    public function removeOldOverrides()
    {
        $dir = _PS_MODULE_DIR_ . $this->name . '/override';
        $files = $this->getOldOverrides();

        if ($files && is_dir($dir)) {
            try {
                $this->uninstallOverrides();
            } catch (Exception $e) {
                PrestaShopLogger::addLog('QuickCheckout: no se pudieron quitar los overrides antiguos: ' . $e->getMessage(), 3);
            } catch (Throwable $e) {
                PrestaShopLogger::addLog('QuickCheckout: no se pudieron quitar los overrides antiguos: ' . $e->getMessage(), 3);
            }
            $files = $this->getOldOverrides();
        }

        // Sin la copia del módulo, PrestaShop no sabe quitarlos: se borra el archivo si es solo nuestro
        foreach ($files as $file) {
            $code = (string) file_get_contents($file);
            preg_match_all('/\*\s*module:\s*(\S+)/i', $code, $owners);
            if (preg_match_all('/\bfunction\s+\w+/i', $code) === 1
                && array_unique(array_map('strtolower', $owners[1])) === array($this->name)) {
                @unlink($file);
            }
        }
        if ($files) {
            PrestaShopAutoload::getInstance()->generateIndex();
            clearstatcache();
        }

        $left = $this->getOldOverrides();
        // La carpeta solo se borra cuando ya no hace falta para desinstalarlos
        if (!$left && is_dir($dir)) {
            Tools::deleteDirectory($dir, true);
        }

        return !$left;
    }

    /**
     * Overrides de la tienda que todavía contienen código de este módulo (los comentarios no cuentan).
     */
    public function getOldOverrides()
    {
        $found = array();
        foreach (array('CartController', 'OrderController') as $class) {
            $file = _PS_ROOT_DIR_ . '/override/controllers/front/' . $class . '.php';
            if (is_file($file) && stripos(php_strip_whitespace($file), 'quickcheckout') !== false) {
                $found[] = $file;
            }
        }

        return $found;
    }

    /* =========================================================
       ACTUALIZACIONES
    ========================================================= */

    public function getUpdater()
    {
        return new QuickcheckoutUpdater($this);
    }

    /** Aviso periódico al servidor de actualizaciones (solo en el back-office) */
    public function hookActionAdminControllerSetMedia($params)
    {
        $this->getUpdater()->maybePing();
    }

    /** PS 8.1+: la versión nueva aparece en Gestor de módulos > Actualizaciones */
    public function hookActionListModules($params)
    {
        return $this->getUpdater()->getNativeModuleList();
    }

    /* =========================================================
       CONFIGURACIÓN
    ========================================================= */

    public function getContent()
    {
        $updater = $this->getUpdater();
        $output = $updater->processRequest();

        // Autorreparación: por si el módulo se ha subido por FTP
        $this->registerModuleHooks();
        $this->installConfig();
        if (($this->getOldOverrides() || is_dir(_PS_MODULE_DIR_ . $this->name . '/override')) && !$this->removeOldOverrides()) {
            $output .= $this->displayError(sprintf(
                $this->l('No se ha podido quitar el código de una versión antigua de QuickCheckout en: %s. Revisa los permisos o borra ahí el método init() de quickcheckout; en PrestaShop 9 provoca un error.'),
                implode(', ', $this->getOldOverrides())
            ));
        }

        if (Tools::isSubmit('submitQuickCheckout')) {
            $output .= $this->saveConfig();
        }
        $output .= $this->renderConfigWarnings();

        $form = $this->renderConfigForm();
        $panel = $updater->renderPanel();
        $info = $updater->getInfo();

        return !empty($info['update_available'])
            ? $output . $panel . $form
            : $output . $form . $panel;
    }

    private function saveConfig()
    {
        $payment = (string) Tools::getValue('QUICKCHECKOUT_PAYMENT_MODULE');
        if ($payment !== '' && !Validate::isModuleName($payment)) {
            return $this->displayError($this->l('No se ha guardado: el método de pago elegido no es válido.'));
        }

        // Las casillas llegan como QUICKCHECKOUT_GROUPS_{id_group}
        $groups = array();
        foreach (Group::getGroups((int) $this->context->language->id) as $group) {
            if (Tools::getValue('QUICKCHECKOUT_GROUPS_' . (int) $group['id_group'])) {
                $groups[] = (int) $group['id_group'];
            }
        }

        Configuration::updateValue('QUICKCHECKOUT_ENABLED', (int) Tools::getValue('QUICKCHECKOUT_ENABLED'));
        Configuration::updateValue('QUICKCHECKOUT_SKIP_CART', (int) Tools::getValue('QUICKCHECKOUT_SKIP_CART'));
        Configuration::updateValue('QUICKCHECKOUT_CARRIER_ID', (int) Tools::getValue('QUICKCHECKOUT_CARRIER_ID'));
        Configuration::updateValue('QUICKCHECKOUT_PAYMENT_MODULE', $payment);
        Configuration::updateValue('QUICKCHECKOUT_ORDER_STATE', (int) Tools::getValue('QUICKCHECKOUT_ORDER_STATE'));
        Configuration::updateValue('QUICKCHECKOUT_GROUPS', implode(',', $groups));

        return $this->displayConfirmation($this->l('Configuración guardada correctamente.'));
    }

    /**
     * Avisa de lo que falta para que los clientes puedan pedir.
     */
    private function renderConfigWarnings()
    {
        if (!$this->isQuickCheckoutEnabled()) {
            return '';
        }

        $missing = array();
        if (!$this->getConfiguredGroupIds()) {
            $missing[] = $this->l('No has marcado ningún grupo: nadie usará QuickCheckout.');
        }
        if (!$this->getConfiguredCarrier()) {
            $missing[] = $this->l('El transportista no está elegido o ya no está activo: los clientes no podrán completar el pedido.');
        }
        $payment = $this->getConfiguredPaymentModule();
        if ($payment === '' || !Module::isEnabled($payment)) {
            $missing[] = $this->l('El método de pago no está elegido o está desactivado: los clientes no podrán completar el pedido.');
        }

        $html = '';
        foreach ($missing as $text) {
            $html .= $this->displayWarning($text);
        }

        return $html;
    }

    private function renderConfigForm()
    {
        $idLang = (int) $this->context->language->id;

        $carriers = array(array('id_carrier' => 0, 'name' => $this->l('-- Selecciona un transportista --')));
        foreach (Carrier::getCarriers($idLang, true, false, false, null, Carrier::ALL_CARRIERS) as $carrier) {
            $carriers[] = array(
                'id_carrier' => (int) $carrier['id_carrier'],
                'name' => $carrier['name'] !== '0' ? $carrier['name'] : Configuration::get('PS_SHOP_NAME'),
            );
        }

        $payments = array(array('module' => '', 'name' => $this->l('-- Selecciona un método de pago --')));
        foreach (PaymentModule::getInstalledPaymentModules() as $payment) {
            $instance = Module::getInstanceByName($payment['name']);
            if ($instance instanceof PaymentModule) {
                $payments[] = array('module' => $payment['name'], 'name' => $instance->displayName);
            }
        }

        $states = array(array('id_order_state' => self::STATE_AUTO, 'name' => $this->l('Pendiente de pago (según el método de pago)')));
        foreach (OrderState::getOrderStates($idLang) as $state) {
            $states[] = array('id_order_state' => (int) $state['id_order_state'], 'name' => $state['name']);
        }

        $groups = array();
        foreach (Group::getGroups($idLang) as $group) {
            $groups[] = array('id_group' => (int) $group['id_group'], 'name' => $group['name']);
        }

        $yesNo = function ($id) {
            return array(
                array('id' => $id . '_on', 'value' => 1, 'label' => $this->l('Sí')),
                array('id' => $id . '_off', 'value' => 0, 'label' => $this->l('No')),
            );
        };

        $form = array('form' => array(
            'legend' => array('title' => $this->l('Configuración de QuickCheckout'), 'icon' => 'icon-cog'),
            'input' => array(
                array(
                    'type' => 'switch',
                    'label' => $this->l('Activar QuickCheckout'),
                    'name' => 'QUICKCHECKOUT_ENABLED',
                    'is_bool' => true,
                    'values' => $yesNo('qc_enabled'),
                    'desc' => $this->l('Si está desactivado, todos los clientes usan el checkout nativo.'),
                ),
                array(
                    'type' => 'switch',
                    'label' => $this->l('Saltar página del carrito'),
                    'name' => 'QUICKCHECKOUT_SKIP_CART',
                    'is_bool' => true,
                    'values' => $yesNo('qc_skip'),
                    'desc' => $this->l('Los grupos permitidos van directamente al checkout. Desde allí pueden volver al carrito para cambiar cantidades o poner un cupón.'),
                ),
                array(
                    'type' => 'checkbox',
                    'label' => $this->l('Grupos de clientes con acceso a QuickCheckout'),
                    'name' => 'QUICKCHECKOUT_GROUPS',
                    'values' => array('query' => $groups, 'id' => 'id_group', 'name' => 'name'),
                    'desc' => $this->l('Solo los grupos marcados usarán QuickCheckout. El resto irá al checkout nativo. Si no marcas ninguno, nadie lo usará.'),
                ),
                array(
                    'type' => 'select',
                    'label' => $this->l('Transportista asignado'),
                    'name' => 'QUICKCHECKOUT_CARRIER_ID',
                    'options' => array('query' => $carriers, 'id' => 'id_carrier', 'name' => 'name'),
                    'desc' => $this->l('Todos los pedidos salen con este transportista. Si no cubre la dirección, el peso o el grupo del cliente, no se puede completar el pedido.'),
                ),
                array(
                    'type' => 'select',
                    'label' => $this->l('Método de pago asignado'),
                    'name' => 'QUICKCHECKOUT_PAYMENT_MODULE',
                    'options' => array('query' => $payments, 'id' => 'module', 'name' => 'name'),
                    'desc' => $this->l('Debe ser un método sin pasarela (transferencia, contra reembolso...). Con tarjeta, Bizum o PayPal el pedido se crearía sin cobrar.'),
                ),
                array(
                    'type' => 'select',
                    'label' => $this->l('Estado del pedido nuevo'),
                    'name' => 'QUICKCHECKOUT_ORDER_STATE',
                    'options' => array('query' => $states, 'id' => 'id_order_state', 'name' => 'name'),
                    'desc' => $this->l('Con un estado pagado, como «Pago aceptado», el pedido queda registrado como cobrado y se genera su factura.'),
                ),
            ),
            'submit' => array('title' => $this->l('Guardar')),
        ));

        $helper = new HelperForm();
        $helper->show_toolbar = false;
        $helper->table = $this->table;
        $helper->module = $this;
        $helper->default_form_language = $idLang;
        $helper->submit_action = 'submitQuickCheckout';
        // La URL ya lleva su token
        $helper->currentIndex = $this->getModuleUrl();
        $helper->token = '';

        // Si el transportista se ha editado, PrestaShop le ha dado un ID nuevo
        $carrier = $this->getConfiguredCarrier();
        $helper->fields_value = array(
            'QUICKCHECKOUT_ENABLED' => (int) Configuration::get('QUICKCHECKOUT_ENABLED'),
            'QUICKCHECKOUT_SKIP_CART' => (int) Configuration::get('QUICKCHECKOUT_SKIP_CART'),
            'QUICKCHECKOUT_CARRIER_ID' => $carrier ? (int) $carrier->id : 0,
            'QUICKCHECKOUT_PAYMENT_MODULE' => $this->getConfiguredPaymentModule(),
            'QUICKCHECKOUT_ORDER_STATE' => (int) Configuration::get('QUICKCHECKOUT_ORDER_STATE'),
        );
        $selected = $this->getConfiguredGroupIds();
        foreach ($groups as $group) {
            $helper->fields_value['QUICKCHECKOUT_GROUPS_' . $group['id_group']] = in_array($group['id_group'], $selected, true);
        }

        return $helper->generateForm(array($form));
    }

    /**
     * URL completa de esta configuración, con su token. En PS 9 es una ruta de Symfony; en
     * 1.7 y 8 esa ruta redirige y perdería lo enviado, así que se usa la clásica.
     */
    private function getModuleUrl()
    {
        if (version_compare(_PS_VERSION_, '9.0.0', '>=')) {
            return $this->context->link->getAdminLink('AdminModules', true, array(
                'route' => 'admin_module_configure_action',
                'module_name' => $this->name,
            ));
        }

        return Tools::getShopDomainSsl(true) . __PS_BASE_URI__ . basename(_PS_ADMIN_DIR_)
            . '/index.php?controller=AdminModules&configure=' . $this->name
            . '&token=' . Tools::getAdminTokenLite('AdminModules');
    }

    /* =========================================================
       AJUSTES
    ========================================================= */

    public function isQuickCheckoutEnabled()
    {
        return (bool) Configuration::get('QUICKCHECKOUT_ENABLED');
    }

    public function isSkipCartEnabled()
    {
        return $this->isQuickCheckoutEnabled() && (bool) Configuration::get('QUICKCHECKOUT_SKIP_CART');
    }

    public function getConfiguredCarrierId()
    {
        return (int) Configuration::get('QUICKCHECKOUT_CARRIER_ID');
    }

    /**
     * Transportista configurado con su ID actual: al editarlo, PrestaShop crea uno nuevo con la
     * misma referencia.
     *
     * @return Carrier|null
     */
    public function getConfiguredCarrier()
    {
        $saved = new Carrier($this->getConfiguredCarrierId());
        if (!Validate::isLoadedObject($saved)) {
            return null;
        }
        $carrier = $saved->deleted ? Carrier::getCarrierByReference((int) $saved->id_reference) : $saved;

        return Validate::isLoadedObject($carrier) && $carrier->active ? $carrier : null;
    }

    public function getConfiguredPaymentModule()
    {
        return (string) Configuration::get('QUICKCHECKOUT_PAYMENT_MODULE');
    }

    public function getConfiguredGroupIds()
    {
        return array_values(array_filter(array_map('intval', explode(',', (string) Configuration::get('QUICKCHECKOUT_GROUPS')))));
    }

    /**
     * ¿Tiene acceso a QuickCheckout el cliente (o visitante) actual?
     */
    public function currentCustomerHasAccess()
    {
        $allowed = $this->getConfiguredGroupIds();
        if (!$allowed) {
            return false;
        }

        $customer = Context::getContext()->customer;
        $groups = $customer && $customer->isLogged()
            ? $customer->getGroups()
            : array((int) Configuration::get('PS_UNIDENTIFIED_GROUP'));

        return (bool) array_intersect($allowed, array_map('intval', $groups));
    }

    public function getCheckoutUrl(array $params = array())
    {
        return $this->context->link->getModuleLink($this->name, 'checkout', $params, true);
    }

    /**
     * Carrito nativo. El parámetro evita que «Saltar página del carrito» devuelva al checkout.
     */
    public function getCartUrl()
    {
        return $this->context->link->getPageLink('cart', null, null, array('action' => 'show', 'qc_cart' => 1));
    }

    public function formatPrice($amount)
    {
        $currency = $this->context->currency;
        if (method_exists($this->context, 'getCurrentLocale') && $this->context->getCurrentLocale()) {
            return $this->context->getCurrentLocale()->formatPrice((float) $amount, $currency->iso_code);
        }

        return Tools::displayPrice((float) $amount, $currency);
    }

    /* =========================================================
       ESTADO DEL PEDIDO
    ========================================================= */

    /**
     * Estado con el que se crean los pedidos.
     */
    public function getOrderStateId($paymentName, $total)
    {
        $configured = (int) Configuration::get('QUICKCHECKOUT_ORDER_STATE');
        if ($configured !== self::STATE_AUTO && $this->loadOrderState($configured)) {
            return $configured;
        }

        // Nada que cobrar (un cupón cubre todo): pagado, como en el checkout nativo
        if ((float) $total <= 0) {
            $paid = $this->loadOrderState((int) Configuration::get('PS_OS_PAYMENT'));
            if ($paid) {
                return (int) $paid->id;
            }
        }

        // Estado pendiente propio de cada método nativo: es el que envía al cliente sus datos de pago
        $native = array(
            'ps_wirepayment' => 'PS_OS_BANKWIRE',
            'ps_checkpayment' => 'PS_OS_CHEQUE',
            'ps_cashondelivery' => 'PS_OS_COD_VALIDATION',
        );
        if (isset($native[$paymentName])) {
            $state = $this->loadOrderState((int) Configuration::get($native[$paymentName]));
            // En tiendas migradas la clave puede apuntar a otro estado: nunca uno pagado
            if ($state && !$state->paid && !$state->logable) {
                return (int) $state->id;
            }
        }

        return $this->getPendingStateId();
    }

    private function loadOrderState($id)
    {
        if ($id <= 0) {
            return null;
        }
        $state = new OrderState($id);

        return Validate::isLoadedObject($state) && !$state->deleted ? $state : null;
    }

    /**
     * Estado «Pendiente de pago» del módulo, sin factura ni correo propio. Si no existe, lo crea.
     */
    public function getPendingStateId()
    {
        $state = $this->loadOrderState((int) Configuration::getGlobalValue('QUICKCHECKOUT_OS_PENDING'));
        if (!$state) {
            // Reinstalación: se reutiliza el que ya se creó
            $state = $this->loadOrderState((int) Db::getInstance()->getValue(
                'SELECT `id_order_state` FROM `' . _DB_PREFIX_ . 'order_state`
                WHERE `module_name` = \'' . pSQL($this->name) . '\' AND `deleted` = 0'
            ));
        }
        if (!$state) {
            $state = new OrderState();
            $state->name = array();
            foreach (Language::getLanguages(false) as $language) {
                $state->name[(int) $language['id_lang']] = $language['iso_code'] === 'es' ? 'Pendiente de pago' : 'Awaiting payment';
            }
            $state->module_name = $this->name;
            $state->color = '#34209E';
            $state->send_email = false;
            $state->invoice = false;
            $state->logable = false;
            $state->paid = false;
            $state->delivery = false;
            $state->shipped = false;
            $state->hidden = false;
            $state->unremovable = false;
            if (!$state->add()) {
                return 0;
            }
        }
        Configuration::updateGlobalValue('QUICKCHECKOUT_OS_PENDING', (int) $state->id);

        return (int) $state->id;
    }

    /**
     * Datos de pago que necesitan los correos de los métodos nativos.
     */
    public function getPaymentMailVars($paymentName)
    {
        if ($paymentName === 'ps_wirepayment') {
            return array(
                '{bankwire_owner}' => (string) Configuration::get('BANK_WIRE_OWNER'),
                '{bankwire_details}' => nl2br((string) Configuration::get('BANK_WIRE_DETAILS')),
                '{bankwire_address}' => nl2br((string) Configuration::get('BANK_WIRE_ADDRESS')),
            );
        }
        if ($paymentName === 'ps_checkpayment') {
            return array(
                '{check_name}' => (string) Configuration::get('CHEQUE_NAME'),
                '{check_address}' => (string) Configuration::get('CHEQUE_ADDRESS'),
                '{check_address_html}' => nl2br((string) Configuration::get('CHEQUE_ADDRESS')),
            );
        }

        return array();
    }

    /* =========================================================
       TEXTOS PARA EL CLIENTE
    ========================================================= */

    public function getMessage($key)
    {
        switch ($key) {
            case 'carrier_missing':
                return $this->l('No hay ningún transportista configurado. Contacta con nosotros.');
            case 'carrier_inactive':
                return $this->l('El transportista configurado no está activo. Contacta con nosotros.');
            case 'carrier_unavailable':
                return $this->l('No disponemos de envío para esta dirección con los productos de tu carrito. Prueba con otra dirección o contacta con nosotros.');
            case 'payment_missing':
                return $this->l('No hay ningún método de pago configurado. Contacta con nosotros.');
            case 'payment_unavailable':
                return $this->l('El método de pago configurado no está disponible. Contacta con nosotros.');
            case 'cart_empty':
                return $this->l('Tu carrito está vacío.');
            case 'catalog_mode':
                return $this->l('La tienda no admite pedidos en este momento.');
            case 'stock':
                return $this->l('Algún producto de tu carrito ya no está disponible en la cantidad que has pedido. Vuelve al carrito para revisarlo.');
            case 'minimal_quantity':
                return $this->l('Algún producto de tu carrito no llega a su cantidad mínima. Vuelve al carrito para revisarlo.');
            case 'minimum':
                return $this->l('El pedido mínimo es de %s sin impuestos ni envío. Vuelve al carrito para añadir más productos.');
            case 'disabled':
                return $this->l('Esta forma de pedir ya no está activa. Recarga la página para continuar.');
            case 'login':
                return $this->l('Tu sesión ha caducado. Inicia sesión de nuevo para completar el pedido.');
            case 'token':
                return $this->l('La página ha caducado. La recargamos para que puedas completar el pedido.');
            case 'address_invalid':
                return $this->l('La dirección seleccionada ya no existe. Recargamos la página para que elijas otra.');
            case 'changed':
                return $this->l('Tu carrito o tu dirección han cambiado. Recargamos la página para que revises el pedido antes de completarlo.');
            case 'order_failed':
                return $this->l('La tienda no ha podido registrar el pedido y no se ha creado. Contacta con nosotros e indica tu número de carrito: %d.');
            case 'connection':
                return $this->l('No hemos recibido respuesta de la tienda. Antes de volver a intentarlo, mira en tu historial si el pedido ya se ha creado.');
        }

        return '';
    }

    /* =========================================================
       HOOKS DEL FRONT
    ========================================================= */

    /**
     * Lleva el checkout nativo (y el carrito, si se salta) a la página del módulo.
     */
    public function hookActionFrontControllerSetMedia($params)
    {
        $controller = $this->context->controller;
        $isOrder = $controller instanceof OrderController;
        $isCart = $controller instanceof CartController;
        if ((!$isOrder && !$isCart) || !$this->isQuickCheckoutEnabled()) {
            return;
        }
        if (!empty($controller->ajax) || Tools::getValue('ajax') || $_SERVER['REQUEST_METHOD'] !== 'GET') {
            return;
        }
        // «Volver a pedir»: PrestaShop llena el carrito después de este hook y entonces trae de nuevo a «order»
        if ($isOrder && Tools::isSubmit('submitReorder')) {
            return;
        }
        if (!$this->currentCustomerHasAccess()) {
            return;
        }

        if ($isCart) {
            if (!$this->isSkipCartEnabled() || Tools::getValue('qc_cart')) {
                return;
            }
            // Solo al ver el carrito, no al añadir, quitar o cambiar productos
            if (!in_array((string) Tools::getValue('action'), array('', 'show'), true)) {
                return;
            }
            foreach (array('add', 'update', 'delete', 'addDiscount', 'deleteDiscount') as $operation) {
                if (Tools::getIsset($operation)) {
                    return;
                }
            }
            // Si hay algo que corregir, el cliente tiene que ver el carrito
            $cart = new QuickcheckoutCart($this, $this->context);
            if ($cart->getCartProblem() !== '') {
                return;
            }
        }

        Tools::redirect($this->getCheckoutUrl());
    }

    public function hookDisplayHeader($params)
    {
        $controller = $this->context->controller;
        if (!$controller instanceof ModuleFrontController
            || $controller->module->name !== $this->name
            || !$this->isQuickCheckoutEnabled()) {
            return;
        }

        $controller->addCSS($this->_path . 'views/css/quickcheckout.css');
        $controller->addJS($this->_path . 'views/js/quickcheckout.js');
    }
}
