import { useEffect, useState } from 'react';

/**
 * Hauteur libre entre le haut d'un élément et le bas de la fenêtre (page remontée en haut), moins `bottomGap`
 * pour ce qui suit l'élément. Recalculée quand la fenêtre ou la page change de taille.
 * Retourne une ref callback à poser sur l'élément et la hauteur (null tant qu'elle n'est pas mesurée).
 */
export const useAvailableHeight = <T extends HTMLElement>(bottomGap = 0) => {
  const [node, setNode] = useState<T | null>(null);
  const [height, setHeight] = useState<number | null>(null);

  useEffect(() => {
    if (!node) return;
    let frame = 0;
    const measure = () => {
      cancelAnimationFrame(frame);
      frame = requestAnimationFrame(() => {
        const top = node.getBoundingClientRect().top + window.scrollY;
        setHeight(Math.max(0, Math.floor(window.innerHeight - top - bottomGap)));
      });
    };
    measure();
    // Le contenu au-dessus peut changer (alerte, chargement) : on suit la taille de la page entière.
    const observer = new ResizeObserver(measure);
    observer.observe(document.body);
    window.addEventListener('resize', measure);
    return () => {
      cancelAnimationFrame(frame);
      observer.disconnect();
      window.removeEventListener('resize', measure);
    };
  }, [node, bottomGap]);

  return [setNode, height] as const;
};
