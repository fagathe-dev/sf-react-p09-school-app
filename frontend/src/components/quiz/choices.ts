const BOOLEAN_KEYS: Record<string, string> = { vrai: 'V', faux: 'F', true: 'V', false: 'F' };

/**
 * Texte de la pastille d'un choix : les clés courtes (a, b, 1…) telles quelles, « vrai »/« faux » en V/F,
 * et toute autre clé longue réduite à sa première lettre pour tenir dans la pastille ronde.
 */
export const choiceBadge = (key: string): string => {
  const known = BOOLEAN_KEYS[key.toLowerCase()];
  if (known) return known;
  return key.length <= 2 ? key : key.charAt(0).toUpperCase();
};

/** Classe de la liste de choix : les vrai/faux s'affichent côte à côte. */
export const choiceListClass = (type: string | undefined): string => (type === 'vrai_faux' ? 'choice-list is-binary' : 'choice-list');
