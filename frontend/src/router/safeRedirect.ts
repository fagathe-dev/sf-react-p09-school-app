/** Page de retour après connexion : chemin interne uniquement (jamais une URL externe). */
export const safeRedirect = (value: string | null): string => (value && value.startsWith('/') && !value.startsWith('//') ? value : '/');
