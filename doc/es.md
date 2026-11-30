# DoliTalk

Mensajería entre los usuarios de Dolibarr, tan sencilla como la de un teléfono.

## Qué hace esta versión

- **Hilo de la ficha**: en cada ficha (tercero, presupuesto, pedido, factura, producto, proyecto...), un botón abajo a la izquierda abre el hilo de conversación de esta ficha. Los compañeros escriben allí para hablar del objeto.
- Intro envía, Mayús + Intro pasa a la línea siguiente. Los enlaces se vuelven clicables.
- Cada uno puede modificar o eliminar sus propios mensajes (pasando sobre el mensaje). Un mensaje eliminado deja « Mensaje eliminado ».
- El número de mensajes no leídos del hilo aparece en el botón.
- El administrador puede desactivar los hilos de las fichas (configuración del módulo, « Hilos de las fichas ») para reservar DoliTalk a las conversaciones entre compañeros.

Los mensajes directos, los grupos y la burbuja en todas las páginas llegan con las próximas versiones.

## Permisos

Ningún permiso se concede por defecto. Concédalos por usuario o por grupo de usuarios:

- **Usar los hilos de las fichas**: leer y escribir el hilo de las fichas que el usuario puede abrir.
- **Usar la mensajería**, **Crear grupos**, **Gestionar todos los grupos**: para los mensajes directos y los grupos (próximas versiones).

Un usuario vinculado a un tercero (cuenta de cliente o proveedor) nunca tiene acceso, ni siquiera con un permiso marcado. El derecho a leer la ficha se comprueba en cada llamada.

## Privacidad

- Solo texto: nada se interpreta como HTML.
- Los mensajes permanecen en la base de datos de Dolibarr. El servicio de tiempo real solo transporta números, nunca el texto.
- Un administrador no tiene ninguna pantalla para leer los mensajes de los demás.

## Tiempo real

Con el módulo **Tiempo real** (modo Rápido o Instantáneo), los mensajes nuevos aparecen al instante. Sin él, un hilo abierto se actualiza cada 20 segundos y el número de no leídos cada minuto.

## Requisitos

Dolibarr 24 o superior, o Dolibarr 18 a 23 con el módulo BackportDolContext.
