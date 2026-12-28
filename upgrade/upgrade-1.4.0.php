<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Quita los overrides antiguos, registra los hooks que los sustituyen y crea el ajuste del
 * estado del pedido (pendiente de pago).
 */
function upgrade_module_1_4_0($module)
{
    // Si algún override no se puede quitar, la configuración del módulo lo avisa
    $module->removeOldOverrides();

    return $module->registerModuleHooks()
        && $module->getUpdater()->registerHooks()
        && $module->installConfig()
        && (bool) $module->getPendingStateId();
}
