// Menú lateral por secciones. Una opción sin permiso no aparece y una sección sin
// opciones tampoco; la seguridad real está en el middleware 'rol' (T6).
// `activa`: patrón de rutas que la marcan (p. ej. el detalle de un laboratorio).
export const SECCIONES = [
    {
        clave: 'inicio',
        nombre: '',
        opciones: [
            { nombre: 'Dashboard', ruta: 'dashboard', permiso: 'ver_ventas',
                icono: 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6' },
        ],
    },
    {
        clave: 'atencion',
        nombre: 'Atención a pacientes',
        opciones: [
            { nombre: 'Agenda', ruta: 'agenda',
                icono: 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z' },
            { nombre: 'Cotizaciones', ruta: 'cotizaciones',
                icono: 'M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z' },
            { nombre: 'Pacientes', ruta: 'pacientes', activa: 'pacientes*',
                icono: 'M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z' },
            { nombre: 'Cuentas por cobrar', ruta: 'cuentas.index', activa: 'cuentas.*',
                icono: 'M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2z' },
            { nombre: 'Repeticiones', ruta: 'repeticiones.index', activa: 'repeticiones.*', aviso: 'repeticionesPendientes',
                icono: 'M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15' },
        ],
    },
    {
        clave: 'resultados',
        nombre: 'Resultados',
        opciones: [
            { nombre: 'Captura de resultados', ruta: 'captura.resultados',
                icono: 'M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z' },
            { nombre: 'Captura rápida', ruta: 'captura.rapida', permiso: 'captura_rapida', activa: 'captura.rapida*',
                icono: 'M13 10V3L4 14h7v7l9-11h-7z' },
            { nombre: 'Lista de reportes', ruta: 'reportes.index', activa: 'reportes.*',
                icono: 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z' },
        ],
    },
    {
        clave: 'convenios',
        nombre: 'Médicos y laboratorios',
        opciones: [
            { nombre: 'Médicos', ruta: 'gestion.medicos', permiso: 'gestionar_catalogo',
                icono: 'M5.121 17.804A13.937 13.937 0 0112 16c2.5 0 4.847.655 6.879 1.804M15 10a3 3 0 11-6 0 3 3 0 016 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z' },
            { nombre: 'Comisiones', ruta: 'comisiones.index', permiso: 'ver_comisiones', activa: 'comisiones.*',
                icono: 'M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z' },
            { nombre: 'Laboratorios', ruta: 'laboratorios.index', permiso: 'gestionar_laboratorios', activa: 'laboratorios.*',
                icono: 'M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4' },
        ],
    },
    {
        clave: 'administracion',
        nombre: 'Administración',
        opciones: [
            { nombre: 'Estudios', ruta: 'gestion.estudios', permiso: 'gestionar_catalogo',
                icono: 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01' },
            { nombre: 'Inventario', ruta: 'inventario.index', permiso: 'gestionar_inventario', activa: 'inventario.*',
                icono: 'M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4' },
            { nombre: 'Página web', ruta: 'gestion.landing', permiso: 'gestionar_catalogo',
                icono: 'M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9' },
            { nombre: 'Usuarios', ruta: 'usuarios.index', permiso: 'gestionar_usuarios', activa: 'usuarios.*',
                icono: 'M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z' },
            { nombre: 'Bitácora', ruta: 'bitacora.index', permiso: 'ver_bitacora',
                icono: 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4' },
        ],
    },
];

const leer = (clave, porDefecto) => {
    try {
        return JSON.parse(localStorage.getItem(clave)) ?? porDefecto;
    } catch {
        return porDefecto; // sin almacenamiento (modo privado): solo no se recuerda
    }
};
const guardar = (clave, valor) => {
    try {
        localStorage.setItem(clave, JSON.stringify(valor));
    } catch { /* igual funciona, solo no se recuerda */ }
};

/** El menú se vuelve a crear en cada página: lo abierto y lo plegado se recuerda en el navegador. */
export const leerMenu = () => leer('biolab.menu.secciones', null);
export const guardarMenu = (abiertas) => guardar('biolab.menu.secciones', abiertas);
export const leerMenuAncho = () => leer('biolab.menu.ancho', true) !== false;
export const guardarMenuAncho = (ancho) => guardar('biolab.menu.ancho', ancho);
