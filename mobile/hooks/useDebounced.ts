import { useEffect, useState } from 'react';

/** Valeur qui ne change qu'après un temps d'arrêt (recherche : une requête par pause de frappe, pas par lettre). */
export function useDebounced<T>(value: T, delayMs = 300): T {
  const [debounced, setDebounced] = useState(value);
  useEffect(() => {
    const timer = setTimeout(() => setDebounced(value), delayMs);
    return () => clearTimeout(timer);
  }, [value, delayMs]);
  return debounced;
}
