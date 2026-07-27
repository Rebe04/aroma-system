// Busqueda insensible a mayusculas, a tildes y a puntuacion. Los nombres de
// extractos llevan acentos y apostrofos ("J'adore", "Ámbar Real") que nadie
// escribe con un cliente enfrente, asi que los dos lados de la comparacion se
// reducen a letras, digitos y espacios en minuscula antes de compararse.
export function normalize(text) {
    return String(text ?? '')
        .normalize('NFD')
        // El rango es el de los diacriticos combinantes. Se escribe escapado y
        // no con los caracteres literales: pegados en el archivo serian
        // invisibles y cualquier editor podria normalizarlos al guardar.
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        // Tambien se quita la puntuacion (apostrofos, guiones, etc.), no solo
        // los diacriticos: "J'adore" es el ejemplo que motivo esta busqueda y
        // un cajero real no va a escribir el apostrofo frente a un cliente.
        // Los espacios se conservan a proposito: quitarlos haria que "ab"
        // encuentre "Ambar Real", que sorprende mas de lo que ayuda.
        .replace(/[^a-z0-9\s]/g, '')
        .trim();
}

export function matches(haystack, needle) {
    return normalize(haystack).includes(normalize(needle));
}
