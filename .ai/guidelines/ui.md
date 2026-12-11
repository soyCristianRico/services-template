# UI criteria

Decisiones ya tomadas en pantallas reales. Valen para toda pantalla de gestión: una app entera, o
el admin de una web (`/admin`, `layouts.admin`), que muchas veces acaba siendo una app más (alumnos,
cobros, matrículas en cierzo-formacion). La web pública sigue `styling.md`.
`/app-build-screen` las aplica al construir y `/app-review-screen` las contrasta al repasar.

Los componentes que las implementan se nombran aquí sin prefijo. Viven en
`resources/views/components/app/` en una app (`x-app.search-input`) y en
`resources/views/components/admin/` en una web (`x-admin.search-input`): úsalos, no los reescribas.
Si al proyecto le falta uno (`row-button`, `view-tab`), cópialo de la plantilla que lo tenga
(app-template o cierzo-formacion; `list-row`, `row-project` y `row-person`, de ruklab) a su carpeta,
para que todas las listas cambien a la vez.

### Listados

- **Filtros:** solo el buscador (`search-input`) a la vista. Todo lo demás, el
  estado incluido (salvo la vista principal, abajo), va dentro del panel «Filtros» con contador (`filter-bar`). Los
  filtros activos son chips con su ×, y «Limpiar todo» al final.
- **Vista principal por estado:** cuando un estado es la forma en que el equipo mira el
  listado (alumnos en curso, pendientes de pago o antiguos), va a la vista como selector
  segmentado (`<flux:tabs variant="segmented">`) encima de la tabla: la opción más usada por
  defecto, en la URL, y el recuento de cada una con la búsqueda y los demás filtros aplicados.
  Una sola por listado; el resto de filtros, otros estados incluidos, siguen en «Filtros».
  Escondido en el panel, un estado por defecto oculta resultados sin avisar: quien busca a
  alguien dado de baja ve «0» y cree que no existe. El recuento le dice dónde está.
  Cada opción es un `view-tab`, que pone el número aparte y en gris, sin
  paréntesis: con «En curso (4)» el número pesa lo mismo que la etiqueta.
- **Buscador de personas:** un único scope en el modelo (`matching`) que usan todos los
  listados (y las tools de MCP, si las hay). Parte el texto en palabras y exige que cada una aparezca en el nombre,
  los apellidos, el DNI, el email o el teléfono, en cualquier orden. Nunca el texto entero
  contra una sola columna: «Marta Soriano» no está en ningún campo y no sale nada. El
  teléfono se compara sin espacios ni prefijo (`+34`). Tildes y mayúsculas ya las ignora la
  collation `utf8mb4_unicode_ci`: no hace falta normalizarlas.
- **Columnas:** ordenables solo si el valor se guarda y se compara tal cual (fechas,
  importes, nombres, plazas). Sin orden en campos calculados. El orden por defecto es
  el más útil para el equipo, no el alfabético; un estado se ordena en el orden en que
  se recorre (`CASE` en SQL), no por letra.
- **Orden y filtros en la URL** (`orden`, `sentido`, y cada filtro), para poder
  compartir o recargar la vista.
- **Filas de una sola línea en el escritorio:** el nombre truncado y los datos secundarios en su
  propia columna. En el móvil no (abajo, «Móvil»).
- **Entrar a la ficha:** clic en el nombre del registro (`record-link` en la primera columna). Sin botones «Editar» ni
  «Ficha» por fila, y sin pantalla «ver» aparte de la de editar.
- **Acciones de fila a la derecha** (archivar, borrar, los tres puntos): solo aparecen al
  pasar el ratón por la fila, con el foco del teclado o mientras su menú está abierto. En
  reposo la fila enseña sus datos y nada más; en el móvil, sin ratón, se ven siempre. Todas
  pasan por `row-button` (`icon` y `label`, que es su tooltip), en una fila con `group`,
  también como botón de un `flux:dropdown`. No se escribe otro.
- **Los tres puntos, siempre verticales** (`ellipsis-vertical`), en la fila y en la cabecera de
  la ficha. Mezclar vertical y horizontal en la misma app hace pensar que son menús distintos.
  Visto en insolen, 18/11/2026: la ficha los tenía en vertical y la lista de documentos en
  horizontal.
- **Listas que configura el equipo** (niveles, áreas, puestos, centros...): se archivan, no se
  borran. Una sola acción, Archivar, que se puede deshacer; lo archivado deja de salir en los
  desplegables, quien ya lo tenía lo conserva, y la lista lo enseña plegado al final bajo
  «Archivados (n)» con su Recuperar. Ordenar es arrastrar la fila, no flechas.
- **Una pantalla de configurar no filtra:** consultar «qué hay en este centro» es un filtro del
  listado que corresponde, en su panel «Filtros». Si la pantalla de ajustes filtra, deja de
  poder ordenarse y cambia de modo sin avisar.
- **Alertas derivadas, no estados:** «vencida», «sin plaza»... se calculan desde las
  fechas y el estado que ya existen. Se guarda un estado solo si es una acción del
  equipo.

### Lo que va encima de la tabla

- **Como mucho dos líneas de controles antes de la primera fila:** el buscador con «Filtros», y
  el selector de vista. Si sale una tercera, algo está fuera de su sitio.
- **Las acciones de la cabecera del listado:** la principal («Nuevo recibo») siempre a la vista, como
  botón. Si solo hay una acción secundaria, también a la vista; con dos o más (exportar, un ajuste
  como el plazo de impago…), todas al menú de tres puntos (`record-menu`). Cifras y desgloses
  no van en ese menú: son información, no acciones, y escondidos no se leen. Van en una vista del
  listado o al pie de la tabla. Caso: Cobros de cierzo-formacion, 18/11/2026, con «Exportar a Excel» y
  «Plazo de impago» al lado del título.
- **Cada cosa se elige en un solo control.** El periodo, con «‹ Noviembre 2026 ▾ ›»: flechas
  para el mes de al lado y un desplegable con pocos meses (3 antes, 2 después) y «Todos los
  meses». Nada de botones sueltos de «Mes en curso» o «Todos». Las fechas del panel «Filtros»
  quedan para los rangos raros.
- **El contexto de la pantalla va con el título** («Cobros ‹ Noviembre 2026 ›»), no como un
  filtro más.
- **Lo que un valor por defecto deja fuera se ve con su número, donde ya se mira.** Si el mes en
  curso esconde lo atrasado, «Atrasadas» es una vista más con el recuento en ámbar, no un banner.
- **Un banner (`flux:callout`) solo para lo que pide actuar y no es un trozo del listado:** un
  cobro que ha fallado, un error de una integración, algo por configurar. Uno por pantalla como
  mucho: si todo avisa, nada avisa.
- **La selección masiva vive en la tabla:** una casilla en la cabecera (`flux:checkbox.all`
  dentro de un `flux:checkbox.group`) marca la página. «Seleccionar las N de todas las páginas»
  y las acciones en bloque aparecen solo al marcar algo.
- Caso: Cobros de cierzo-formacion, 16/11/2026. Encima de la tabla había cinco franjas (vistas,
  mes con cuatro botones, aviso de meses anteriores, «Seleccionar las 2 cuotas…») y quedaron dos.

### Resumen y fichas de consulta

Lo que se lee, no lo que se rellena: el Resumen, un panel, y los bloques de una ficha que
enseñan datos (el estado de un pedido, una reserva, de dónde vino un contacto).

- **Cada bloque en su tarjeta** (`flux:card`) con `card-header`: icono de marca, título, una línea
  de resumen y la acción del bloque a la derecha. Sin tarjeta, los bloques se leen como uno solo
  sobre el mismo fondo; con tarjetas sin cabecera, como una pila de cajas iguales. El icono dice
  qué bloque es antes de leer el título.
- **El Resumen abre con una fila de cifras** (`stat`): cuántos hay de cada cosa pendiente, cada
  una enlazada a su lista, en ámbar (`urgent`) lo que hay que perseguir. Debajo, cada lista en su
  tarjeta, y las tendencias al final.
- **Los listados no van en tarjeta:** la tabla ya es el bloque; los separan las pestañas y los
  filtros.
- Si al proyecto le faltan `card-header` o `stat`, cópialos de rental-template (o de insolen y
  cierzo-formacion, de donde salen).
- Caso: bricoteca, 23/11/2026. El Resumen y la ficha del pedido eran títulos y espacio sobre el
  mismo gris y «no se diferenciaba un bloque de otro»; insolen (fichas), cierzo-formacion
  (Resumen) y ruklab (paneles) ya lo hacían con tarjetas.

### Tablas de cifras

Resúmenes con importes o recuentos por mes, canal o grupo (un dashboard, un informe).

- **Cada columna responde una pregunta distinta.** Nada de una columna que es la suma de
  otras dos que ya están (facturado = cobrado + pendiente): repite el dato y obliga a
  leer tres números para entender uno.
- **Cabeceras en palabras del equipo**, no de contable: «Cuotas por cobrar», no
  «Pendiente»; «Temarios vendidos», no «Temarios».
- **Ni barras ni gráficos sin su cifra al lado.** Una barra suelta no dice cuánto es; en
  una tabla, lo que se lee son números.
- **Color solo en lo que hay que perseguir** (ámbar en lo que falta por cobrar de un mes
  ya pasado). Si todo tiene color, nada destaca.
- **Una fila distinta lleva una etiqueta** (`<flux:badge size="sm" color="zinc">Previsión</flux:badge>`),
  no un texto pegado con «·». Lo evidente (el mes en curso) no lleva nada: basta la negrita.

### Formularios y fichas

- **Crear:** una sola página, con secciones en orden y título de sección. Sin pasos ni
  pestañas: un error de validación en una pestaña oculta no se ve. Las secciones viven
  en `partials/` para compartirlas con la edición.
- **Editar:** aquí sí hay pestañas, para bloques que se tocan por separado, con la
  activa en la URL (`?tab=`). Un solo Guardar para todas; si la validación falla en una
  pestaña oculta, la pantalla salta a la pestaña del campo con error. Los datos
  sensibles van en su propia sección dentro de la pestaña que les toca, no en un aviso
  general.
- **Campos opcionales:** `<flux:label badge="Opcional">`. Lo que no lleva etiqueta se
  lee como obligatorio.
- **Tooltips** (`info-tooltip`) al lado de la etiqueta, nunca dentro: dentro, el
  clic en el icono activa el campo.
- **Interruptores y botones «añadir»** debajo de su etiqueta, en su propia línea.
- **Estados excluyentes:** un único selector, nunca dos interruptores. El formulario
  deriva los booleanos al guardar.
- **Título:** el nombre del registro se edita en el propio título y guarda al salir,
  solo ese campo — no un título de texto fijo con el nombre como campo en una pestaña.
  En el alta es un campo normal.
- **Selectores:** el desplegable de Flux (`variant="listbox"`), nunca el `<select>`
  nativo; `searchable` si es una lista de personas o puestos, `clearable` si el valor
  es opcional (en vez de una opción vacía). La fecha usa el calendario de Flux en español
  (abajo, «Selectores y fechas»).
- **Guardar y Cancelar:** barra `sticky bottom-0` a todo el ancho, con borde superior y fondo
  sólido igual al de la página (`bg-background` en las apps; `bg-zinc-50 dark:bg-zinc-900` en el
  admin de las webs), siempre visible.
- **Anchos:** listados a ancho completo, con el buscador de ancho fijo (en el móvil, a toda la fila). Fichas
  estrechas y centradas: `max-w-3xl` con pestañas, `max-w-2xl` en un formulario corto.
  La barra de Guardar/Cancelar a todo el ancho y la página con `pb-28` para que no tape
  el último campo.
- **Separadores en un formulario:** ninguno. Espacio entre secciones (`space-y-10`) y un título
  pequeño dentro de cada una. Lo que se lee y no se edita va en tarjeta (abajo, «Resumen y fichas
  de consulta»).
- **Cabecera:** `page-header` con `breadcrumbs`; las acciones secundarias, en el
  menú de tres puntos (`record-menu`).
- **Título del navegador (`<title>`):** cada pantalla pone el suyo; nunca se deja el del layout
  («Task Manager - Ruk Lab»). Es lo que se lee en la pestaña, en el historial y al buscar entre
  pestañas abiertas. Se escribe como las migas de pan al revés, de lo concreto a lo general:
  «Revisar el texto de la home / Lo que necesita de ti la IA», «Clínica Sanz / Plan del mes».
  - Una ficha (toda ruta con un registro en la URL) nombra el registro: `->title()` en
    `render()` con su nombre o título, nunca un `#[Title('Seguimiento')]` fijo, que es igual en
    todas las fichas y no distingue una pestaña de otra.
  - Un listado puede llevar `#[Title('Seguimientos')]`; si es de un proyecto, con el proyecto.
  - `tests/Feature/Routing/PageTitlesTest.php` lo vigila (cópialo de ruklab): recorre las rutas
    de Livewire y falla con una página sin título o con una ficha de título fijo.

  Visto en ruklab, 11/12/2026: la ficha de «Lo que necesita de ti la IA» salía como «Task
  Manager - Ruk Lab», y once pantallas más tenían el genérico o uno fijo.
- **Confirmaciones** con toast (`Flux::toast(text:, variant: 'success')`). Si el
  guardado redirige, el mensaje se deja en sesión (`status`) y el toast sale en
  `mount()`.
- **Avisos con acción:** `flux:callout` con `inline`, `flux:callout.heading` y
  `<x-slot:actions>`.

### Selectores y fechas

- Todo selector es el desplegable de Flux, `<flux:select variant="listbox">`; nunca el
  `<select>` nativo (un `<flux:select>` a secas lo renderiza). `searchable` si la lista es
  de personas o puestos, `clearable` si el valor es opcional, nunca una opción vacía
  del tipo «Nadie».
- La fecha usa el calendario de Flux con `locale="es-ES"`, y `clearable` si es opcional:
  ```blade
  <flux:date-picker wire:model="form.startsOn" locale="es-ES">
      <x-slot name="trigger">
          <flux:date-picker.input variant="custom" clearable />
      </x-slot>
  </flux:date-picker>
  ```
  Nunca `<flux:input type="date">` (ni `time` o `datetime-local`), ni un `flux:date-picker` sin
  `locale`: los dos siguen el idioma del navegador, y en uno en inglés salen «mm/dd/yyyy» y
  «October». Visto en gestiona-tu-restaurante, 16/11/2026.
  `tests/Unit/NativeDateFieldsTest.php` lo vigila (cópialo de app-template): falla con un campo así
  en una vista nueva, y su lista de vistas antiguas solo encoge. Al tocar una de esas vistas, pasa
  sus fechas al calendario y quítala de la lista.
- Un mes (el de unas nóminas, un cierre) se elige en un `<flux:select variant="listbox">` con los
  meses escritos en español («Octubre 2026»), no con `type="month"`: el campo nativo del mes habla el
  idioma del navegador y en uno en inglés sale «October 2026». Visto en gestiona-tu-restaurante,
  16/11/2026.

### Móvil

El admin también se usa desde el móvil.

- **El bloque del usuario (avatar, nombre y su menú con «Perfil» y «Cerrar sesión») va abajo de la
  barra lateral también en el móvil**, igual que en el escritorio. Nada de esconderlo con
  `max-lg:hidden` ni de cambiarlo por un «Salir» suelto en la cabecera: sin él, en el móvil no hay
  forma de llegar a perfil (cambiar la contraseña, conectar un asistente). La cabecera del móvil
  lleva solo la hamburguesa. Visto en gestiona-tu-restaurante, 19/11/2026, como los demás de esta sección.
- **En una fila estrecha, lo secundario baja debajo del título.** Una etiqueta (quién se encarga,
  un estado) a la derecha de un título largo lo estruja a una palabra por línea: en el móvil va
  debajo (`flex-col` y `sm:flex-row`), y en el escritorio vuelve a su sitio.
- **Una fila de listado en el móvil (una acción, un ticket, un seguimiento, un contacto…) se lee
  así, en todos los listados de gestión** (`list-row`, con `row-project` y `row-person`):
  - **El título, en dos líneas como mucho** (`line-clamp-2 break-words sm:truncate`), nunca truncado
    a una: en 390 px son unas 25 letras y «[Prueba] Responder dudas d…» no dice qué hay que hacer.
  - **Debajo, una sola línea de datos en texto, separados por «/»**: «🌐 ruklab.com / 11 dic /
    Andrea / 0/3». El proyecto con su favicon delante (`row-project`); fechas cercanas en palabras
    («Hoy», «Mañana») y las atrasadas en rojo; el estado o el tipo escritos en su color, no en una
    insignia. Lo largo se corta con «…» (`min-w-0 truncate`): la línea no se parte en dos.
  - **Solo lo que distingue una fila de otra.** Nada de una bandera de prioridad en cada fila cuando
    casi todo es «Alta»: solo sale «Urgente», escrito. Quien mira no sale (en su lista se repetiría en
    cada fila); sale el nombre de otra persona o «Sin asignar» (`row-person`).
  - **Lo que en el escritorio es una columna baja a esa línea**; nunca se esconde con
    `hidden sm:block`, que deja al móvil sin el dato.
  - **Iconos a la izquierda (el estado, la casilla) y los tres puntos arriba a la derecha**, fuera de
    la línea de datos, que queda alineada con el título. Una insignia de ancho variable a la izquierda
    (un tipo, un verbo) pasa en el móvil a ser la primera palabra de la línea de datos, o los títulos no
    quedan alineados.
  - En el escritorio, la fila de siempre: una línea, título truncado y los datos en columnas.
  - **Una tabla de registros (`flux:table`) lo hace sola con `resources/css/phone-rows.css`**, importado en
    `app.css`: por debajo de 640 px, la tabla cuyo nombre enlaza a su ficha (un `record-link`, que lleva
    `data-record-link`, o un enlace en la primera celda) pasa a filas con el nombre en dos líneas y las demás
    columnas debajo, separadas por «/». Las tablas de cifras no tienen ese enlace y siguen como tabla; a una
    que deba seguir siéndolo se le pone `data-phone-rows="off"`. El fichero es el mismo en todos los
    proyectos: si cambia, se copia a todos.

  Visto en ruklab, 08/12/2026: en las listas de acciones, tickets y seguimientos solo se leían tres
  palabras del título, el proyecto y el estado no salían en el móvil, y la línea de datos era una
  hilera de iconos (favicon, bandera, avatar) que no se entendía.
- **La cabecera de la pantalla: título arriba y botones debajo** cuando no caben a su lado
  (`page-header` lo hace solo, con `flex-wrap` y el título con `min-w-48 flex-1`); una cabecera de
  listado escrita a mano lleva `flex flex-wrap justify-between gap-4`. Un menú de tres puntos solo cabe y se queda a
  la derecha. Al lado, los botones tapaban el título («O… Insertar en tu web») y salían de la pantalla.
- **El buscador ocupa la fila en el móvil** (`w-full sm:w-72` en `search-input`); con su ancho
  fijo se cortaba el texto («Buscar p»).
- **Un solo margen lateral en el móvil.** `flux:main` ya pone el suyo; la raíz de cada pantalla
  lleva `lg:p-8`, no `p-8`, o en el móvil se suman y quedan 56 px a cada lado. Con barra fija de
  Guardar: `pb-28 lg:p-8 lg:pb-28`. La barra `sticky`, que sangra hasta el borde, lleva
  `-mx-6 px-6 lg:-mx-8 lg:px-8`: con `-mx-8` a secas sobresale 8 px y la página entera se desplaza
  de lado. Visto en cierzo-formacion, 19/11/2026: 73 pantallas con el margen doble.
- **Las pestañas segmentadas (`flux:tabs variant="segmented"`) se deslizan dentro de su caja:**
  `class="max-w-full overflow-x-auto [scrollbar-width:none]"`. Sin eso, las vistas de un listado o
  las pestañas de una ficha no caben en 390 px y empujan la página entera de lado. Dentro de un
  `<fieldset>`, este lleva `min-w-0`: por defecto no encoge por debajo de su contenido. Visto en
  cierzo-formacion, 19/11/2026.
- **`tests/Unit/MobileLayoutTest.php` lo vigila** (en las webs, `AdminMobileLayoutTest.php`; cópialo
  de app-template o de cierzo-formacion): falla con un `p-8` o un `-mx-8` en una vista de gestión, o
  con unas pestañas segmentadas sin `overflow-x-auto`.
- **Se revisa a 390 px de ancho**, con cada rol, no solo con el escritorio. Orca no cambia el ancho
  de la ventana (`viewport --width` y `set device` devuelven éxito y la página sigue a ancho de
  escritorio): se abre una página de la app o del admin, se cambia su `body` por un `<iframe>` de 390 px con la
  pantalla a revisar (mismo origen, así lleva la sesión) y se compara `scrollWidth` con
  `clientWidth` dentro del iframe. Si el primero es mayor, la página se desplaza de lado: busca el
  elemento cuyo borde derecho pasa del ancho y que no está dentro de una caja con scroll propio.
