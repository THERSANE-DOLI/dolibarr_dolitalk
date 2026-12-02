# DoliTalk

Mensajería entre los usuarios de Dolibarr, tan sencilla como la de un teléfono.

## La burbuja

Una burbuja redonda abajo a la izquierda de todas las páginas de Dolibarr abre la mensajería. Su insignia roja cuenta los mensajes no leídos; un clic derecho en la burbuja ofrece **Marcar todo como leído**. El panel tiene tres pestañas:

- **Esta ficha** (solo en una ficha): el hilo de la ficha (tercero, presupuesto, pedido, factura, producto, proyecto...), para hablar del objeto con los compañeros.
- **Conversaciones**: sus conversaciones con los compañeros, primero las no leídas, con el último mensaje.
- **Compañeros**: escriba un nombre para encontrar a un compañero, un clic abre la conversación. La conversación existe desde el primer mensaje.

El panel se redimensiona por sus bordes: lo bastante ancho, muestra la lista a la izquierda y la conversación a la derecha. El botón **Ampliar** pasa a un tamaño grande.

## Escribir

- Intro envía, Mayús + Intro pasa a la línea siguiente. Los enlaces se vuelven clicables.
- Cada uno puede modificar o eliminar sus propios mensajes (pasando sobre el mensaje). Un mensaje eliminado deja la mención « Mensaje eliminado ».
- Con el módulo **Tiempo real** en modo Instantáneo, « X está escribiendo… » aparece mientras su compañero escribe.
- La campana del encabezado **silencia** una conversación: ni sonido ni retrato, sus mensajes siguen contados en gris.
- **Responder** a un mensaje (pasando sobre el mensaje, flecha): se cita encima de su respuesta; un clic en la cita vuelve al mensaje.
- **Mencionar** a un compañero: escriba **@** y el principio de su nombre y elíjalo (flechas e Intro, o clic). Oye el sonido « Mención » aunque la conversación esté silenciada. En el hilo de una ficha solo se proponen los compañeros que pueden abrir esa ficha; un compañero mencionado sigue después el hilo.
- Una **referencia** precedida de **#** (#PR2611-0042, #CO2611-0001, una referencia de producto…) se vuelve un enlace a su ficha para quien puede abrirla; para los demás sigue siendo texto.
- **Reaccionar** a un mensaje (pasando sobre él, cara): 👍 ❤️ 😂 😮 😢 🙏, una reacción por persona; la misma otra vez la quita. Al pasar sobre una reacción se ve quién la ha puesto.
- **Adjuntar archivos**: clip, arrastrar y soltar en la conversación, o pegar una captura de pantalla (Ctrl + V). Las imágenes se muestran en miniatura. Un clic abre la imagen o el PDF sobre la página (flechas para pasar por las imágenes del mensaje, descarga, apertura en una pestaña); con el módulo DocStudio se abre su visor, también para los archivos Office, CSV y de texto. Los demás archivos se descargan. En un teléfono vinculado, los PDF se descargan. Tamaño máximo y controles (antivirus, archivos ejecutables): los de la configuración de Dolibarr; 10 archivos como máximo por mensaje. Eliminar el mensaje elimina sus archivos.
- Los **hilos de fichas** en los que ha escrito o ha sido mencionado aparecen en Conversaciones; un clic abre la ficha con su hilo. La campana del encabezado del hilo detiene o reanuda el seguimiento.
- **Hilos vinculados**: en una ficha, el botón **Hilos vinculados (n)** bajo el encabezado lista los hilos de las fichas a su alrededor: los objetos vinculados en Dolibarr (el presupuesto de un pedido, sus facturas, sus envíos...), su tercero y su proyecto; en un tercero o un proyecto, sus fichas que tienen un hilo. Solo se muestran los hilos con mensajes cuya ficha puede abrir. Un clic abre el hilo en el panel, **Volver a** regresa al hilo de la ficha. Panel ancho: la lista aparece a la izquierda.
- **Borrador**: un mensaje empezado y no enviado se queda en el campo de su conversación, con el mensaje al que respondía: cierre el panel, pase a otra conversación o a otra página, vuelve al abrirla de nuevo. La lista Conversaciones lo muestra (« Borrador: » y su inicio). Se guarda solo en este navegador (no en otro equipo ni en el teléfono), sin los archivos adjuntos, y desaparece al enviarlo, al vaciar el campo o a los 30 días.

## Cuando llega un mensaje

- **Panel cerrado**: el retrato de su compañero aparece encima de la burbuja, con su número de mensajes. Al pasar el ratón los retratos se abren en abanico y muestran los nombres; un clic abre la conversación. Para cerrar un retrato sin leer, quédese un segundo encima (o pulse Mayús) y haga clic en la cruz: la conversación sigue sin leer. Los retratos se mantienen de una página a otra.
- **Vista previa**: si es el único mensaje no leído de la conversación, aparece en una burbuja junto al retrato (3 líneas como máximo). La cruz lo marca como leído, el retrato se queda para responder; un clic en el texto abre la conversación; El clic derecho en un retrato o su burbuja (pulsación larga en una pantalla táctil) abre sus opciones: abrir la conversación, marcar como leído, no mostrar más la vista previa (o volver a mostrarla), silenciar, cerrar el retrato. En sus ajustes: todas las conversaciones, conversaciones directas y menciones, o nunca; las conversaciones apagadas se pueden volver a mostrar allí. Sin burbuja con el estado Ocupado o De vacaciones.
- **Sonido**: un sonido avisa de un mensaje que no ve llegar. Suena una sola vez, en la pestaña que mira (si no, la última usada), incluso con varias pestañas de Dolibarr abiertas. El navegador solo reproduce un sonido después de un primer clic en la página.

**Buscar**: el campo de arriba de Conversaciones busca en sus mensajes directos, sus grupos y los hilos de fichas que sigue (al menos dos letras, un nombre también encuentra sus menciones). Un clic abre la conversación en el mensaje encontrado.

## Buscar en una conversación

La lupa de la cabecera de una conversación busca solo en ella: « 3 / 12 », Intro para la más antigua, Mayús+Intro para la más reciente, Escape para cerrar. Las palabras encontradas se resaltan; en pantalla ancha, la columna Detalles lista los resultados. Los archivos se encuentran por su nombre, aquí como en la búsqueda en todas las conversaciones.

## Grupos

Con el permiso **Crear grupos**, el botón **Nuevo grupo** de la pestaña Conversaciones crea una conversación con varias personas: dele un nombre y luego

- **elija compañeros**: los miembros son fijos, los administradores del grupo añaden o quitan personas después;
- o **siga un grupo de usuarios** de Dolibarr: quien entra en ese grupo de usuarios se une a la conversación, quien sale la abandona. Una tarea programada recupera el resto cada hora (permiso dado o quitado, usuario reactivado).

El botón **Miembros** de la cabecera de un grupo abre su ficha: miembros, renombrar, añadir miembros, nombrar otros administradores, quitar a alguien, archivar. Un grupo archivado sigue siendo legible pero ya nadie escribe en él; se puede desarchivar.

Cada uno puede **salir** de un grupo. Esta elección se conserva: un grupo que sigue un grupo de usuarios no vuelve a añadir a la persona. Los grupos abandonados y archivados se agrupan al final de la lista de conversaciones, con un botón **Unirse** para volver. Quien ha sido quitado por un administrador no puede volver por sí mismo.

## Llamadas

Si el administrador eligió un **servicio de vídeo** (Jitsi Meet), los botones **Llamada de voz** y **Videollamada** aparecen en el encabezado de una conversación directa o de un grupo (nunca en el hilo de una ficha).

- La llamada se abre en una **ventana aparte** en el servicio: sigue trabajando en Dolibarr. DoliTalk no transporta ni voz ni vídeo y no graba nada.
- Deja un mensaje en la conversación con **Unirse**, válido 3 horas.
- Los miembros conectados oyen un **tono** de unos 30 s, una sola vez, con Unirse e Ignorar; con DoliTalk cerrado, una notificación del sistema (si está activada). Nada con el estado Ocupado o De vacaciones, ni para una conversación silenciada.
- El sonido « Llamada » se ajusta como los demás sonidos.

**Su propio servidor Jitsi**: la carpeta `dev/jitsi/` del módulo instala Jitsi Meet con Docker en un servidor de la empresa, de modo que solo los usuarios de Dolibarr abran salas (token firmado). `dev/jitsi/jitsi.sh init https://meet.example.com`, `start`, y luego `dolibarr` muestra lo que hay que introducir en la configuración. Detalles: `dev/jitsi/README.md`.

## Ajustes de cada uno

La rueda dentada del panel abre sus ajustes:

- **Sonidos**: desactivarlos, ajustar el volumen de cada uno de los tres sonidos: mensaje directo, grupo e hilo de ficha, mención de usted (botón Escuchar).
- **Notificaciones**: una notificación del navegador cuando Dolibarr no está en primer plano (el navegador pide su permiso una vez). Ninguna con el estado Ocupado o De vacaciones.
- **Burbuja**: moverla, plegarla en el borde, devolverla a su lugar. Plegada, se convierte en una pestaña en el borde de la pantalla: un clic abre la mensajería, arrástrela a lo largo del borde para colocarla, y « Desplegar la burbuja » (clic derecho) la vuelve redonda.

Mantenga pulsada la tecla **Esc**: la burbuja y la mensajería se desvanecen para ver la página, y vuelven al soltarla (nada se cierra).

Las mismas acciones están en el menú del **clic derecho** sobre la burbuja (pulsación larga en una pantalla táctil). Para moverla: mantenga pulsada la burbuja un momento y arrástrela, o elija « Mover la burbuja » y arrástrela (o use las flechas, Intro para confirmar, Esc para cancelar). Se ancla a la esquina más cercana y conserva su lugar cuando la ventana cambia de tamaño. Sus ajustes le siguen en todos sus equipos.

## Aplicación

DoliTalk también se abre como **aplicación**: una ventana propia, sin los menús de Dolibarr, con su icono en la barra de tareas y el número de mensajes no leídos.

- Menú de la burbuja (clic derecho) o ajustes: **Abrir la aplicación**, y luego **Instalar DoliTalk en este ordenador** (Chrome o Edge, en Windows y Linux).
- **Instalar en mi teléfono**: un código QR para escanear con la cámara, válido una vez, 5 minutos. El teléfono pide conectarse y muestra un **número de 2 cifras**; su ordenador propone 3 números: toque el del teléfono (o « No es mi teléfono »). Sin esa elección no se conecta nada, y un número incorrecto rechaza el teléfono: si otra persona vio el código QR (pantalla compartida), su teléfono no muestra ningún número. El teléfono solo abre luego **DoliTalk**, sin sesión de Dolibarr: una ficha (factura, presupuesto...) se abre en el navegador y pide la conexión habitual. Sigue conectado mientras se usa (30 días sin uso por defecto, 180 días como máximo) y se desconecta solo al cambiar la contraseña, al desactivar la cuenta o al retirar el acceso. Ajustes, **Mis teléfonos**: ver y desconectar sus teléfonos. Luego Android ofrece « Instalar »; en iPhone (iOS 16.4 o posterior), Safari, Compartir y luego « Añadir a pantalla de inicio ». Sin el módulo Tiempo real 1.3 (o si el administrador desactivó los dispositivos de confianza), el código QR solo lleva la dirección y el teléfono se conecta con su usuario y contraseña.
- Una ficha (#referencia, hilo de ficha) se abre en el navegador, no en la aplicación.
- **Notificaciones incluso con DoliTalk cerrado** (con el módulo Tiempo real 1.2 o posterior): ajustes, sección Notificaciones, « Avisarme en este dispositivo, incluso con DoliTalk cerrado », dispositivo por dispositivo (ordenador, teléfono). A elegir: quién escribe y el principio del texto (por defecto), solo quién escribe, o solo « Nuevo mensaje ». Una notificación por conversación, sustituida por la siguiente, cerrada al leer la conversación; un clic abre la conversación. Nada con el estado Ocupado o De vacaciones, ni mientras usa Dolibarr. La notificación pasa, cifrada, por el servicio de su navegador (Google, Apple o Mozilla). Botón « Enviar una prueba ».
- Límites: ningún icono junto al reloj; el navegador debe estar en marcha (incluso sin ventana); en iPhone, solo desde la aplicación añadida a la pantalla de inicio.

## En Inbox

Con el módulo **Inbox**, DoliTalk tiene su sitio en la barra de la izquierda de Inbox, justo encima del cambio de tema: un clic lo abre en toda la página (conversaciones a la izquierda, la conversación a la derecha), con los colores de Inbox, sin la burbuja.

- El número de mensajes no leídos aparece en el icono (ajuste: un punto en su lugar).
- Quien le escribe aparece en la barra, encima del icono (3 retratos como máximo), con el inicio del mensaje al lado; un clic abre la conversación.
- Pantalla ancha: una tercera columna **Detalles** (botón ⓘ de la cabecera para ocultarla) muestra a la persona (cargo, estado, **Escribir un correo**, su ficha si puede leer los usuarios), los documentos citados (#referencia) y los 5 últimos archivos compartidos; « Todos los archivos (N) » los lista todos, y el botón junto a un archivo lleva a su mensaje.
- Clic derecho (o pulsación larga) en el icono: **Marcar todo como leído** (mientras quede algo sin leer), No molestar, Cambiar mi estado, Silenciar los sonidos, Ajustes, **Quitar DoliTalk de Inbox**.
- Quitado, DoliTalk sale de Inbox solo para usted; sus conversaciones siguen en la burbuja de las demás páginas. Para volver a ponerlo: ajustes de DoliTalk, sección **Inbox**, « Mostrar DoliTalk en Inbox ».
- Mientras está en el correo, DoliTalk se comporta como la burbuja cerrada: los mensajes siguen sin leer y los sonidos suenan.

## Estado y presencia

Un punto de color en los retratos muestra si un compañero está: **en línea** (verde), **ausente** (naranja, tras 10 minutos sin actividad), **ocupado** (rojo), **de vacaciones** (violeta, según unas vacaciones aprobadas del módulo Vacaciones), **desconectado** (anillo gris). Su propio estado está en la burbuja.

- Haga clic en su punto en el encabezado del panel (o clic derecho en la burbuja) para elegir su estado: automático, ausente, ocupado o invisible, con una duración y un mensaje personal (« En una reunión hasta las 15 h »).
- **Ocupado** y **De vacaciones** desactivan los sonidos, las notificaciones y la animación de los retratos; sus mensajes llegan igualmente. Quien le escribe ve que leerá más tarde.
- **Invisible**: aparece desconectado pero puede leer y escribir.
- El administrador puede ocultar la presencia para todos. Solo se guarda la última actividad, sin historial.

## Mover el panel

Una vez abierto, el panel se mueve arrastrando su encabezado (o Alt + flechas). Se queda entero en la pantalla, bajo el menú superior, y vuelve a su lugar en todos sus equipos. Tire de un borde o una esquina para cambiar su tamaño (Alt + Mayús + flechas con el teclado); a partir de 560 px de ancho, la lista y la conversación se muestran lado a lado. El botón Ampliar pasa a un tamaño grande y vuelve; doble clic en una esquina para el tamaño por defecto. Doble clic en el encabezado (o « Acoplar el panel a la burbuja » en el menú de la burbuja) para devolverlo junto a la burbuja.

## Burbujas de otros módulos

Si otro módulo pone una burbuja en la misma esquina, ambas se colocan una al lado de la otra, siempre en el mismo orden. Una burbuja que usted ha movido ya no se mueve.

## Configuración (administrador)

- **Hilos de las fichas**: desactívelos para reservar DoliTalk a las conversaciones entre compañeros.
- **Mensajes que un usuario puede enviar por minuto**: protección contra un envío en bucle (20 por defecto).
- **Distancia de la burbuja** al borde izquierdo y a la parte inferior de la pantalla (20 px por defecto).
- **Mostrar la presencia de los compañeros**: No para que nadie vea el estado de los demás.
- **Conservar los mensajes de las conversaciones y grupos** (1 año por defecto) y **de los hilos de las fichas** (sin límite por defecto): cada noche una tarea programada elimina los mensajes más antiguos y sus archivos; una conversación vaciada conserva sus miembros.
- **Los usuarios pueden mover la burbuja**: No para imponer su lugar (cada uno puede seguir plegándola).
- **Vista previa de los mensajes junto a los retratos**: la elección inicial de cada uno (conversaciones directas y menciones por defecto); cada uno puede cambiarla en sus ajustes.

## Permisos

No se da ningún permiso por defecto. Concédalos por usuario o por grupo de usuarios:

- **Usar la mensajería**: pestañas Conversaciones y Compañeros. Solo los usuarios con este permiso aparecen en Compañeros y pueden recibir un mensaje.
- **Usar los hilos de las fichas**: leer y escribir el hilo de las fichas que el usuario puede abrir.
- **Crear grupos**: botón Nuevo grupo; quien lo crea es su administrador.
- **Gestionar todos los grupos**: botón Todos los grupos; renombrar, cambiar los miembros y archivar cualquier grupo, sin leer sus mensajes cuando no se es miembro; uno no se añade a sí mismo (lo hace un administrador del grupo).

Un usuario vinculado a un tercero (cuenta de cliente o proveedor) nunca tiene acceso, ni siquiera con un permiso marcado. Si un compañero pierde su acceso, la conversación con él sigue siendo legible, pero ya no se puede responder.

## Privacidad

- Solo texto: nada se interpreta como HTML.
- Los mensajes se quedan en la base de datos de Dolibarr. El servicio de tiempo real solo transporta números, nunca el texto.
- Un administrador no tiene pantalla para leer los mensajes de los demás.
- Hilo de una ficha: solo sigue visible (lista, búsqueda, notificaciones) para quien aún puede leer la ficha. Para los objetos de otros módulos que no lo indican ellos mismos, la ficha debe haberse abierto en los últimos 7 días.

## Tiempo real

Con el módulo **Tiempo real** (modo Rápido o Instantáneo), los mensajes nuevos aparecen enseguida. Sin él, una conversación abierta se actualiza cada 20 segundos y los no leídos cada minuto.

## Requisitos

Dolibarr 24 o posterior, o Dolibarr 18 a 23 con el módulo BackportDolContext.
