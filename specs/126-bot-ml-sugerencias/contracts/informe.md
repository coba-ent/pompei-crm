# Contrato: `php artisan mensajeria:bot-informe`

| Opción | Efecto |
|---|---|
| `--desde=AAAA-MM-DD` | por defecto, hace 30 días |
| `--hasta=AAAA-MM-DD` | por defecto, hoy |
| `--caso=factura` | limita a un caso |
| `--detalle` | lista descartadas, con cambios y sin usar: texto del comprador, sugerido y enviado |

Sólo lee la base: no consulta a la IA ni a Mercado Libre, no escribe. Fechas en hora argentina.

```
Bot de ML — sugerencias del 15/12/2026 al 14/01/2027

Caso                   Total  Sin cambios  Con cambios  Descartadas  Sin usar  Pendientes  % sin cambios  ¿Listo?
Pide factura              24           18            0            0         5           1          100 %  SÍ
Indicaciones de entrega   11            7            1            0         3           0           88 %  no: faltan envíos
Producto dañado            9            6            0            1         2           0          100 %  no: 1 descartada

Para una persona: 31 (reclamo 4, garantía 6, no está seguro 9, ...)
Sin acción: 22 · Errores: 1 · Pedidas a mano: 3 (no cuentan) · Costo IA: USD 0,03

"Listo" = 15 o más enviadas, 95 % o más sin cambios y 0 descartadas. Las "sin usar" hay que revisarlas (--detalle).
Entrega e instalación tienen textos provisorios sin confirmar por Pompei.
```

- Salida sin `--detalle`: ningún texto ni dato de comprador.
- Período sin datos: lo dice y termina con código 0. Fecha inválida: código 1.
