# Quickstart — Validación de la spec 123

## Local
```bash
php artisan migrate        # crea agenda_franjas (lun–sáb 08:00–13:30) y agenda_bloqueos
npm run build
php artisan test tests/Feature/Planificaciones tests/Feature/Calendario tests/Feature/Agenda
```

## Navegador (Chrome DevTools, base local; servir el worktree en otro puerto que 8001)
1. Calendario, vista Semana: la tarde y el domingo sombreados.
2. Nueva Planificación martes 15:00 → error "fuera del horario de trabajo"; 09:00–12:00 → se guarda;
   domingo → "El domingo no se trabaja".
3. "Bloquear días": 25/12 todo el día "Navidad" → rojo en Mes/Semana con el motivo; agendar el 25/12 →
   "El 25/12/2026 está bloqueado: Navidad".
4. Bloqueo 24/12 de 10:00 a 13:30 → agendar 08:00–10:00 sí, 09:00–11:00 no, "Todo el día" no.
5. Bloquear un día con planificaciones → aviso con la lista.
6. Arrastrar una planificación al 25/12 → vuelve a su lugar con el aviso.
7. Editar notas de una planificación ya dentro de un bloqueo → se guarda.
8. "Cargar feriados" 2027 → lista con puentes desmarcados → confirmar → rojos; repetir → no duplica.
9. Configuración → Agenda: lunes 08:00–12:00 y 14:00–18:00 → guardar; agendar lunes 13:00 → error;
   franjas que se pisan → error en la franja.
10. Nueva Venta con planificación el 25/12 → la venta no se guarda y el modal reabre con el error.
11. Consola sin errores.

## Producción (cuando el usuario pida el deploy)
Backup → pull → migrate → build → caches. Sólo lectura: franjas cargadas (6), 0 bloqueos, y cuántas
planificaciones pendientes futuras quedan fuera del horario por defecto (para avisar).
