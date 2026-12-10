/**
 * Calendario de Planificaciones (spec 108): FullCalendar v5.5.1 (la carpeta registrada del
 * template, ver research.md Decisión 1) mostrando las Planificaciones de la spec 107 en su fecha,
 * con gestión completa (abrir/editar/estado/eliminar/crear/arrastrar) reutilizando el modal y los
 * endpoints de la 107 vía `window.AppPlanificaciones` (planificaciones.js). Ninguna operación
 * recarga la página (CLAUDE.md regla 2).
 */
(function () {
    'use strict';

    const $ = window.jQuery;
    if (!$) { console.error('[calendario] jQuery no está disponible.'); return; }

    const $grilla = document.getElementById('calendario-grilla');
    if (!$grilla || !window.FullCalendar) { return; }

    const cfg = window.CalendarioConfig || {};
    const rutasEventos = (cfg.rutas || {}).eventos;

    if (window.toastr) {
        window.toastr.options = {
            closeButton: true, progressBar: true, positionClass: 'toast-top-right',
            preventDuplicates: true, newestOnTop: true, timeOut: 4000, extendedTimeOut: 1500,
        };
    }
    function toast(tipo, mensaje) {
        if (window.toastr && window.toastr[tipo]) { window.toastr[tipo](mensaje); }
        else { console.log('[calendario][' + tipo + ']', mensaje); }
    }

    const hasSelect2 = !!($.fn && $.fn.select2);
    function initSelect2($el, opts) {
        if (!hasSelect2 || !$el || !$el.length) { return; }
        $el.select2(Object.assign({ width: '100%' }, opts || {}));
    }

    // ---- Filtros (US3): tipo/estado son opciones fijas, técnico/transportista se cargan por AJAX ----
    initSelect2($('#cal-f-tipo'), { placeholder: 'Todos los tipos' });
    initSelect2($('#cal-f-estado'), { placeholder: 'Todos los estados' });

    const rutasPlanif = (window.PlanificacionesConfig || {}).rutas || {};
    initSelect2($('#cal-f-tecnico'), {
        placeholder: 'Todos los técnicos',
        ajax: {
            url: rutasPlanif.tecnicosOpciones,
            data: () => ({}),
            processResults: (resp) => ({ results: (resp.data || []).map((t) => ({ id: t.id, text: t.nombre })) }),
        },
    });
    initSelect2($('#cal-f-transportista'), {
        placeholder: 'Todos los transportistas',
        ajax: {
            url: rutasPlanif.transportistasOpciones,
            data: (params) => ({ q: params.term }),
            processResults: (resp) => ({ results: (resp.data || []).map((t) => ({ id: t.id, text: t.nombre })) }),
        },
    });

    function filtrosActuales() {
        return {
            tipo: $('#cal-f-tipo').val() || [],
            estado: $('#cal-f-estado').val() || [],
            tecnico_id: $('#cal-f-tecnico').val() || [],
            transportista_id: $('#cal-f-transportista').val() || [],
        };
    }

    // ---- Descarte de respuestas tardías (FR-008, Decisión 3): sólo la última consulta pedida es
    // la que puede pintar la grilla; toda respuesta de un rango que ya no es el visible se ignora. ----
    let ultimoRangoPedido = null;

    const calendar = new window.FullCalendar.Calendar($grilla, {
        locale: 'es',
        // Por defecto FullCalendar omite los minutos cuando son "en punto" (ej. "8" en vez de
        // "8:00"), que en una agenda de trabajo se lee como si faltara el dato. Se fuerza
        // siempre HH:MM de 24hs, sin AM/PM (coherente con el <input type="time"> del modal).
        eventTimeFormat: { hour: '2-digit', minute: '2-digit', hour12: false },
        initialView: 'dayGridMonth',
        headerToolbar: {
            left: 'prev,next today',
            center: 'title',
            right: 'dayGridMonth,timeGridWeek,timeGridDay',
        },
        // `height: 'auto'` hace crecer las filas para mostrar TODOS los eventos y anula
        // `dayMaxEvents` (necesita una altura de fila acotada para saber cuándo "no entra").
        // Con altura fija chica (650) la fila apenas tenía lugar para 1 evento y ya mostraba
        // "+N más" con sólo 2-3 planificaciones un mismo día, que se leía como una celda casi
        // vacía en vez de aprovechar el espacio disponible. Se sube la altura y se limita a un
        // número de filas (no `true`, que colapsa apenas no entra ni un segundo evento en una
        // fila corta) — hasta 4 eventos apilados por día se ven todos; recién de ahí en más
        // colapsa a "+N más" con el popover (T022, edge case con 15 eventos en un mismo día).
        height: 900,
        editable: true, // US4: habilita el arrastre
        // Spec 120: no se estira un evento para cambiar la fecha hasta (fuera de alcance: se cambia
        // desde Editar); sólo se arrastra, y el arrastre corre el rango entero.
        eventDurationEditable: false,
        dayMaxEvents: 4,

        // Indicador de carga (05/12/2026, pedido del usuario): al cambiar de mes/semana o de
        // filtro, la grilla nueva se dibujaba vacía mientras llegaban los eventos y parecía que
        // no había nada agendado. FullCalendar avisa inicio/fin del fetch con `loading`: se
        // tapa la grilla con un velo + spinner hasta que terminan de llegar.
        loading: function (cargando) {
            $('#calendario-cargando').toggleClass('d-none', !cargando);
        },

        events: function (info, successCallback, failureCallback) {
            const rango = { start: info.startStr, end: info.endStr };
            ultimoRangoPedido = rango;

            $.ajax({
                url: rutasEventos,
                data: $.extend({ start: rango.start, end: rango.end }, filtrosActuales()),
            }).done((eventos) => {
                if (ultimoRangoPedido !== rango) { return; } // llegó tarde: se descarta (FR-008)
                successCallback(eventos);
            }).fail((xhr) => {
                if (ultimoRangoPedido !== rango) { return; }
                if (window.AppErrores) { window.AppErrores.toast(xhr, 'No se pudieron cargar las planificaciones.'); }
                else { toast('error', 'No se pudieron cargar las planificaciones.'); }
                failureCallback(xhr);
            });
        },

        // Al clickear un evento se ofrece elegir entre Editar (el modal de la 107) y Ver (modal
        // de sólo lectura, spec 108) con un menú flotante en el punto del click, en vez de ir
        // directo a edición como antes.
        eventClick: function (info) {
            info.jsEvent.preventDefault();
            // clientX/clientY (relativas al viewport), no pageX/pageY (relativas al documento
            // completo, con scroll incluido): el menú se posiciona con `position: fixed`, que es
            // relativo al viewport, así que pageX/pageY lo hacían aparecer lejos del evento en
            // cuanto la página tenía scroll vertical.
            window.AppPlanificaciones.abrirMenuEvento(
                info.event.id,
                info.jsEvent.clientX,
                info.jsEvent.clientY,
                () => calendar.refetchEvents(),
                info.event.extendedProps, // tipo/estado para las acciones rápidas de estado
            );
        },

        // US2 (T014): alta con la fecha del día clickeado precargada vía AppFecha.set (FR-011, FR-024).
        dateClick: function (info) {
            window.AppPlanificaciones.abrirModal({
                fecha: info.dateStr.slice(0, 10),
                onGuardado: () => calendar.refetchEvents(),
            });
        },

        // US4 (T020/T021) + spec 120: arrastrar corre el rango COMPLETO (fecha desde y hasta) la
        // misma cantidad de días, conservando la duración. El corrimiento sale de `info.delta`, no de
        // `event.start/end`: al pasar de día completo a una franja horaria FullCalendar le inventa una
        // duración y el `end` deja de servir. Soltado en una franja horaria ⇒ hora desde = la de la
        // franja (la hora hasta se corre lo mismo); soltado en día completo ⇒ "Todo el día".
        // El endpoint PUT exige el objeto completo (un PUT parcial le vaciaría `venta_ids` y los
        // trabajos), así que primero se trae el dato y se reenvía igual salvo rango/horario. Si
        // falla, se revierte la posición visual (FR-015) — nunca queda "mintiendo" en pantalla.
        eventDrop: function (info) {
            const dias = info.delta.days || 0;
            const enFranja = !info.event.allDay;
            const startStr = info.event.startStr; // 'YYYY-MM-DD' o 'YYYY-MM-DDTHH:MM:SS...'

            function correrDias(iso, n) {
                const d = new Date(iso + 'T12:00:00'); // mediodía: sin saltos por horario de verano
                d.setDate(d.getDate() + n);
                return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
            }
            function aMinutos(hhmm) { const p = hhmm.split(':'); return (+p[0]) * 60 + (+p[1]); }
            function aHora(min) { return String(Math.floor(min / 60)).padStart(2, '0') + ':' + String(min % 60).padStart(2, '0'); }

            $.getJSON(rutasPlanif.base + '/' + info.event.id).done((data) => {
                const desdeOriginal = data.fecha;
                const hastaOriginal = data.fecha_hasta || data.fecha;
                // En la vista de franjas el día se lee del start; en día completo, del delta.
                const fecha = enFranja ? startStr.slice(0, 10) : correrDias(desdeOriginal, dias);
                const duracion = Math.round((new Date(hastaOriginal + 'T12:00:00') - new Date(desdeOriginal + 'T12:00:00')) / 86400000);
                const fechaHasta = correrDias(fecha, duracion);

                // Sin cambiar de franja (barra de días → barra de días, p. ej. en la vista Mes) se
                // conserva el horario: una planificación de varios días con 09:00–17:00 se dibuja
                // como barra y moverla de día no tiene que volverla "Todo el día". Sólo soltarla
                // en la franja de día completo viniendo de una franja horaria la deja sin horas.
                const mismaFranja = info.oldEvent.allDay === info.event.allDay;
                let hora = null;
                let horaHasta = null;
                if (!enFranja && mismaFranja) {
                    hora = data.hora || null;
                    horaHasta = data.hora_hasta || null;
                } else if (enFranja) {
                    hora = startStr.slice(11, 16);
                    if (data.hora && data.hora_hasta) {
                        const fin = aMinutos(data.hora_hasta) + (aMinutos(hora) - aMinutos(data.hora));
                        horaHasta = fin > aMinutos(hora) && fin <= 23 * 60 + 59 ? aHora(fin) : null;
                    }
                }

                $.ajax({
                    url: rutasPlanif.base + '/' + info.event.id,
                    method: 'PUT',
                    data: {
                        tipo: data.tipo,
                        fecha: fecha,
                        fecha_hasta: fechaHasta,
                        todo_el_dia: hora ? 0 : 1,
                        hora: hora,
                        hora_hasta: horaHasta,
                        estado: data.estado,
                        direccion: data.direccion,
                        notas: data.notas,
                        tecnico_id: data.tecnico_id,
                        transportista_id: data.transportista_id,
                        responsable_id: data.responsable_id,
                        venta_ids: (data.ventas || []).map((v) => v.id),
                        trabajo_ids: (data.trabajos || []).map((tr) => tr.id),
                    },
                }).done((resp) => {
                    toast('success', resp.mensaje || 'Planificación reprogramada.');
                    calendar.refetchEvents();
                }).fail((xhr) => {
                    info.revert();
                    if (window.AppErrores) { window.AppErrores.toast(xhr, 'No se pudo reprogramar. Se revirtió el cambio.'); }
                    else { toast('error', 'No se pudo reprogramar. Se revirtió el cambio.'); }
                });
            }).fail(() => {
                info.revert();
                toast('error', 'No se pudo reprogramar. Se revirtió el cambio.');
            });
        },
    });

    calendar.render();

    // US3 (T018): cambiar filtros vuelve a pedir el rango visible actual, sin resetear la vista
    // ni el período — se mantienen al navegar de mes y al cambiar de vista porque sólo afectan
    // el fetch, no el estado del calendario.
    $('#cal-f-tipo, #cal-f-estado, #cal-f-tecnico, #cal-f-transportista').on('change', function () {
        calendar.refetchEvents();
        actualizarCuentaFiltros();
    });

    // Panel de filtros plegable (05/12/2026): cerrado por defecto; el badge del botón "Filtros"
    // cuenta cuántos filtros están aplicados, para que no queden "escondidos" con el panel cerrado.
    // Abierto/cerrado se recuerda por navegador (comodidad del usuario, no estado de negocio).
    function actualizarCuentaFiltros() {
        const n = ['#cal-f-tipo', '#cal-f-estado', '#cal-f-tecnico', '#cal-f-transportista']
            .filter((sel) => ($(sel).val() || []).length > 0).length;
        $('#calendario-filtros-cuenta').text(n).toggleClass('d-none', n === 0);
    }
    const CLAVE_FILTROS_ABIERTOS = 'calendario.filtrosAbiertos';
    try {
        if (window.localStorage.getItem(CLAVE_FILTROS_ABIERTOS) === '1') {
            $('#calendario-filtros').addClass('show');
            $('#btn-calendario-filtros').attr('aria-expanded', 'true');
            $('#cal-f-tipo, #cal-f-estado, #cal-f-tecnico, #cal-f-transportista').trigger('change.select2');
        }
    } catch (e) { /* sin storage: queda cerrado */ }
    $('#calendario-filtros').on('shown.bs.collapse hidden.bs.collapse', function (e) {
        try { window.localStorage.setItem(CLAVE_FILTROS_ABIERTOS, e.type === 'shown' ? '1' : '0'); } catch (err) { /* ignorar */ }
        if (e.type === 'shown') {
            calendar.updateSize();
            // Select2 calcula el ancho del buscador (y por ende si se ve el placeholder "Todos
            // los ...") al inicializarse; con el panel plegado ese ancho da 0 y los filtros
            // quedaban como cajas vacías. Al mostrarse se le pide que lo recalcule.
            $('#cal-f-tipo, #cal-f-estado, #cal-f-tecnico, #cal-f-transportista').trigger('change.select2');
        }
    });
    $('#calendario-filtros').on('hidden.bs.collapse', function () { calendar.updateSize(); });
    actualizarCuentaFiltros();

    // US3 (T019): borrar todos los filtros de una vez.
    $('#cal-f-limpiar').on('click', function () {
        $('#cal-f-tipo, #cal-f-estado, #cal-f-tecnico, #cal-f-transportista').val(null).trigger('change.select2').trigger('change');
    });

    // Alta desde el botón de la cabecera (sin fecha precargada: la de hoy, como en el detalle de Venta).
    $('#btn-calendario-nueva-planificacion').on('click', function () {
        window.AppPlanificaciones.abrirModal({ onGuardado: () => calendar.refetchEvents() });
    });
})();
