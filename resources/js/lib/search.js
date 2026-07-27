// Busqueda insensible a mayusculas y a tildes. Los nombres de extractos
// llevan acentos y apostrofos ("J'adore", "Ámbar Real") que nadie escribe con
// un cliente enfrente, asi que los dos lados de la comparacion se reducen a
// letras planas en minuscula antes de compararse.
export function normalize(text) {
    return String(text ?? '')
        .normalize('NFD')
        // El rango es el de los diacriticos combinantes. Se escribe escapado y
        // no con los caracteres literales: pegados en el archivo serian
        // invisibles y cualquier editor podria normalizarlos al guardar.
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .trim();
}

export function matches(haystack, needle) {
    return normalize(haystack).includes(normalize(needle));
}
