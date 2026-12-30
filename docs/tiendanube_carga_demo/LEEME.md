# Carga del catálogo de Pompei en la tienda demo (pompeidemo, #8033097)

Rehecha el 30/12/2026 con la regla del usuario: **las variantes son sólo Color y Medida (Ancho)**.
Modelo, tipo de puerta (lisa / vidrio) y con o sin cajón van como **productos distintos**.
La carga anterior, del 16/12, agrupaba por Modelo / Ancho / Color y está reemplazada.

Resultado verificado: 96 productos y 176 variantes. Las 176 tienen el mismo precio, promoción, stock y SKU
que el CRM de producción del 30/12. Las 102 publicaciones de la tienda real están cubiertas.

Pasos (en el orden en que se corren):
1. `real_det.py`: lee la web pública de la tienda real. Los nombres salen de `urls_real.txt` (sitemap) y produce `real_det.json`.
2. `prod_ro.php`: lee producción **sólo lectura** (`ssh ... 'php' < prod_ro.php > prod.json`).
3. `dump.php`: baja el estado de la demo a `demo.json` (`php artisan tinker --execute="require ..."` con `CARGA_DIR`).
4. `plan2.py`: arma `carga2.json`, que tiene los grupos, las variantes existentes a actualizar y los productos viejos a borrar.
5. `carga2.php`: crea los productos que faltan, actualiza precio y stock de los que ya están y sube fotos y metafields.
   Con `CARGA_BORRAR=si` borra los productos combinados viejos. Aborta si la tienda no es la demo.
6. `verif2.py`: compara la demo contra `carga2.json`.

`carga2.json` es la **lista de agrupación** que se usa para la fusión en la tienda real: qué producto del CRM va en
cada producto/variante. `mapa2.json` relaciona cada variante de la demo con su producto del CRM.
