# Cambios

## 1.4.2 — 2026-12-28

Arreglado:
- Se repone la clave del servidor de actualizaciones que llevaba la 1.4.0. La de la 1.4.1 no era la de este módulo.

## 1.4.1 — 2026-12-28

Arreglado:
- «Volver a pedir», desde el historial del cliente, vuelve a llenar el carrito y lleva a QuickCheckout. Antes no hacía nada para los grupos con acceso.
- La dirección de facturación del pedido es siempre la misma que la de envío. Antes podía salir otra si el cliente la había elegido antes en el checkout nativo.
- Con el estado automático, los pedidos a 0 € (un cupón cubre todo) entran como «Pago aceptado». Antes quedaban pendientes de un pago que no existe.
- Con «Saltar página del carrito» activado, los enlaces para quitar un cupón funcionan siempre.

## 1.4.0 — 2026-12-28

Arreglado:
- Los pedidos entran como **pendientes de pago**. Antes entraban todos como «Pago aceptado» y con el pago registrado aunque no se hubieran cobrado. El estado se elige en la configuración.
- Funciona en PrestaShop 9: ya no da error en el carrito, el checkout ni la página del módulo. El módulo deja de usar overrides y quita los que instaló en versiones anteriores.
- El pedido sale siempre con la dirección que elige el cliente.
- El pedido sale siempre con el transportista asignado en la configuración, también si se edita después. Solo se admite si cubre la zona, el peso y el grupo del cliente.
- Solo pueden pedir por aquí los clientes de los grupos marcados.
- El total muestra los descuentos y el envoltorio de regalo, y coincide con el del pedido.
- Al cambiar de dirección se recalculan el envío y el total.
- Se comprueban las existencias, las cantidades mínimas, el pedido mínimo y el modo catálogo antes de crear el pedido.
- Al añadir una dirección se vuelve al checkout.
- Con «Saltar página del carrito» activado, «Volver al carrito» ya deja entrar en el carrito.
- Quien inicia sesión sin acceso va al checkout nativo, no a la portada.
- Los textos en inglés se muestran traducidos.
- Los avisos de error dicen qué ha pasado y qué hacer.

Nuevo:
- Actualizaciones desde la configuración del módulo y, en PrestaShop 8.1 o superior, desde el gestor de módulos.
- Se pueden asignar transportistas creados por otros módulos.
- La configuración avisa si falta algo para que los clientes puedan pedir.

## 1.3.1

- Acceso por grupos de clientes, página de checkout propia, transportista y método de pago asignados.
