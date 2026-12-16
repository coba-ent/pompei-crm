# Implementation Plan: Filtros de la bandeja de Mercado Libre

**Branch**: `129-filtros-bandeja-ml` | **Date**: 2026-12-16 | **Spec**: [spec.md](spec.md)

## Summary

Los filtros viajan como parámetros del listado que ya existe y se aplican en el servidor, en una clase aparte del
controlador. Sin tablas, rutas ni paquetes nuevos.

## Technical Context

PHP 8.2, Laravel 12, DataTables con yajra, jQuery y Bootstrap 5. MySQL en producción, SQLite en los tests: se prueba en
los dos, porque el orden usa una subconsulta. Escala: unas 150 conversaciones por mes.

## Constitution Check

- **I. Documentación**: documento principal en el mismo cambio; el modelo de datos no cambia. ✅
- **II. Spec-driven**: cadena completa. ✅
- **III. Fiscal**: no toca comprobantes. ✅
- **IV. Testing**: tests del listado, del orden y de la búsqueda. ✅
- **V. Laravel + español**. ✅
- **Diseño (CLAUDE.md)**: AJAX sin recarga. El select de gestión tiene 5 opciones fijas, no datos dinámicos: va nativo.
  La bandeja es una lista de chats de una sola columna, por eso no lleva colvis ni colReorder (spec 032). ✅
- **Fidelidad a Contagram**: módulo sin informe; diseño propio. ✅

## Project Structure

```text
app/Services/MercadoLibre/Mensajeria/FiltrosBandeja.php          # nuevo: filtros, búsqueda y orden
app/Http/Controllers/Mensajeria/ConversacionController.php       # datatable() la usa
resources/views/mensajeria/index.blade.php                       # botones, menú y estilos
resources/js/mensajeria.js                                       # estado de los filtros
tests/Feature/Mensajeria/FiltrosBandejaTest.php                  # nuevo
```
