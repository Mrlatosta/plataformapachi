const pesos = new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' });

export const moneda = (valor) => pesos.format(Number(valor) || 0);
export const cantidad = (valor) => (Number(valor) || 0).toLocaleString('es-MX', { maximumFractionDigits: 3 });

/** "Glucosa (QS-6)" coincide con "glucosa qs": sin acentos y por palabras. */
export const coincide = (texto, busqueda) => {
    const limpiar = (t) => String(t ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    const donde = limpiar(texto);
    return limpiar(busqueda).split(/\s+/).filter(Boolean).every((p) => donde.includes(p));
};
