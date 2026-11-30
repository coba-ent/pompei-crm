# Posible requerimiento — Unificar en Mercado Libre las publicaciones del mismo producto en distintos colores

**Estado:** posible requerimiento, **sin spec ni implementación**. Relevado el 30/11/2026 a pedido de
los clientes (Pompei Sanitarios), con la documentación oficial de Mercado Libre leída por el MCP de ML
(página "Precio por variación", `developers.mercadolibre.com.ar/es_ar/precio-variacion`, actualizada
el 13/08/2026). Ninguna escritura en ML se hizo todavía.

## 1. El pedido

En el CRM, el mismo producto existe una vez por color (ej. "Tapa de inodoro … blanca" y "Tapa de
inodoro … negra"), y en Mercado Libre cada uno tiene **su propia publicación**. Los clientes quieren
que en ML se vean como **una sola publicación con selector de color**, hecho por la API para no
hacerlo a mano publicación por publicación. En el CRM los productos siguen separados por color.

## 2. Lo que dice la documentación de ML (confirmado)

- La cuenta de Pompei está en el modelo **User Products** (tag `user_product_seller`; las 276
  publicaciones vinculadas tienen `user_product_id` — ver `docs/investigacion_ml_crear_publicaciones.md`
  §2.3). En este modelo **no existen las variaciones clásicas**: *"en el nuevo modelo no se permitirá
  la creación de variaciones mediante un llamada POST o PUT en el recurso de ítems"*. El array
  `variations` deja de existir.
- La agrupación "una página con selector" la hace **ML automáticamente** por **familia**. Los ítems
  de una misma familia comparten `family_name`, dominio, condición, `seller_id` (y GTIN en el ejemplo
  de la guía), más los atributos **PARENT_PK** (marca, modelo…); varían sólo en los **CHILD_PK** que
  ML define por dominio (ej. `COLOR`). *"Es fundamental que todas las variantes tengan completados de
  manera consistente estos atributos que permiten la variación; de lo contrario, los productos pueden
  quedar desagrupados fuera de la misma familia."*
- **El `family_name` se puede modificar** con `PUT /items/{id}` (la guía recomienda a los
  integradores "permitir la edición del family_name del ítem"). Al modificarlo: *"El recálculo del
  family_id que hará que dicho User Product se traslade a otra familia de ser necesario"* y *"se
  replicará el nuevo family_name en todas las condiciones de venta (ítems) asociadas al User
  Product"* (o sea, la Clásica y la Premium del mismo producto se mueven juntas).
- **El título lo arma ML**: con `family_name` + dominio + atributos. Cambiar el `family_name`
  **recalcula el título**; intentar escribir `title` da 400.
- Al migrar la cuenta, ML hizo un *"barrido de ítems sin variantes a los cuales se les asignará un
  family_name"* — por eso las publicaciones viejas tienen cada una su propio `family_name` y hoy no
  se agrupan solas.
- Existe además un **Editor de familia** (`POST /user-products-families/{family_id}/tasks`,
  asíncrono) para cambiar a la vez nombre, dominio y atributos de **todos** los miembros de una familia
  manteniendo su `family_id`. No sirve para traer un UP de **otra** familia: si la configuración
  resultante corresponde a otra familia devuelve `family_id.collision` (cause_id 55).

## 3. Conclusión

- **Es automático en ML, pero requiere datos iguales**: ML no fusiona por "parecido". Hay que
  **igualar el `family_name`** (y tener marca/modelo/etc. consistentes y el `COLOR` cargado) en las
  publicaciones de cada par; con eso ML las agrupa solo.
- **No es una fusión real**: cada color **sigue siendo su propia publicación** (su MLA, su stock, su
  precio, sus ventas y opiniones); el comprador las ve juntas con "Blanco / Negro". No se cierra ni se
  recrea nada.
- **El CRM no cambia**: el vínculo sigue 1 a 1 (`ml_publicacion_producto`: producto negro ↔ su MLA,
  producto blanco ↔ su MLA). Stock y precio se siguen sincronizando igual. **No hay que revincular.**
  (Si en cambio se intentara armar una publicación con variaciones clásicas, el CRM sí se rompería:
  `VinculadorAutomatico` saltea ítems con variaciones y la sincronización de stock es por ítem, no por
  variación. Pero la cuenta tampoco lo permite.)

## 4. Riesgos / a tener en cuenta

- **Cambian los títulos** de las publicaciones (los recalcula ML); posible impacto en posicionamiento.
- Pares con **atributos desparejos** (marca, modelo, color sin cargar) pueden no agruparse hasta
  corregirlos.
- Es la **cuenta real del cliente**: cualquier cambio de `family_name` modifica publicaciones activas.
  Nada se escribe sin OK explícito (ver memoria "Tiendanube/ML: cuenta real").
- Sin confirmar todavía contra datos reales: que los pares actuales efectivamente tengan
  `family_name` distintos, y el comportamiento con publicaciones que ya tienen ventas.

## 5. Plan propuesto (si se aprueba)

1. **Relevamiento, sólo lectura**: detectar en el CRM los productos que vienen de a pares por color;
   para cada uno leer en ML (`GET /items/{id}`, `GET /user-products/{id}`) `family_name`, categoría /
   dominio, marca, modelo, color y si ya están en la misma familia. Entregar una lista en tres grupos:
   unificables directo / con atributos a corregir (y cuáles) / ya agrupados.
2. **Prueba con un solo par**, con OK explícito: `PUT /items/{id}` con el `family_name` del otro;
   verificar en ML que se agrupó, cómo quedó el título, y que el CRM sigue sincronizando stock y precio.
3. **Aplicación en masa** sobre la lista aprobada (script de una vez o comando artisan con
   `--dry-run`), con control posterior par por par.

Puede resolverse como tarea operativa (script) sin feature nueva en el CRM; si se quiere que el
operador lo haga desde una pantalla, pasa a ser spec.
