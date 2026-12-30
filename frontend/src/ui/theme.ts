import { type AppTheme, type ColorScale, createAppTheme } from 'core-react/theme';

/**
 * Thème du kit core-react aligné sur la charte Digital School (styles/_variables.scss) :
 * Indigo #1E3A8A pour les actions, Émeraude pour la réussite, gris slate, Inter + JetBrains Mono.
 * Le kit prend le ton 600 comme couleur de base d'un rôle, 700 au survol, 100 en fond léger.
 */
const brand: ColorScale = {
  50: '#eef2ff',
  100: '#e0e7ff',
  200: '#c7d2fe',
  300: '#a5b4fc',
  400: '#6b84d8',
  500: '#3b5bdb',
  600: '#1e3a8a',
  700: '#1a3175',
  800: '#172a63',
  900: '#13214d',
  950: '#0f172a',
};

const emerald: ColorScale = {
  50: '#ecfdf5',
  100: '#d1fae5',
  200: '#a7f3d0',
  300: '#6ee7b7',
  400: '#34d399',
  500: '#10b981',
  600: '#059669',
  700: '#047857',
  800: '#065f46',
  900: '#064e3b',
  950: '#022c22',
};

/** Bleu « info » de la charte (#0369A1) placé au ton 600. */
const sky: ColorScale = {
  50: '#f0f9ff',
  100: '#e0f2fe',
  200: '#bae6fd',
  300: '#7dd3fc',
  400: '#38bdf8',
  500: '#0284c7',
  600: '#0369a1',
  700: '#075985',
  800: '#0c4a6e',
  900: '#0b3a57',
  950: '#082f49',
};

// Le kit type ses polices comme des littéraux (Inter / Fira Code) : la charte impose JetBrains Mono pour le code
// et les chiffres, d'où la conversion explicite.
const FONTS = {
  sans: "'Inter', system-ui, -apple-system, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif",
  mono: "'JetBrains Mono', ui-monospace, 'SFMono-Regular', Menlo, Consolas, monospace",
} as unknown as AppTheme['typography']['fonts'];

export const { lightTheme, darkTheme } = createAppTheme({
  palettes: { brand, emerald, sky },
  // tertiary = émeraude : c'est la variante de bouton « valider / continuer » (le kit n'a pas de bouton success).
  roles: { primary: 'brand', secondary: 'slate', tertiary: 'emerald', success: 'emerald', warning: 'amber', info: 'sky', danger: 'red' },
  overrides: {
    // Rayons de la charte : 6 / 10 / 14 px
    radii: { sm: '0.375rem', md: '0.625rem', base: '0.625rem', lg: '0.875rem', xl: '1rem' },
    typography: { fonts: FONTS },
  },
});

// Le ThemeProvider reçoit le thème à valeurs concrètes du mode courant (clair ou sombre, cf. AppProviders) plutôt
// que le thème à variables CSS : pas besoin du GlobalStyle du kit, la base SCSS (body, titres) reste maîtresse et
// déclare ses propres variables de couleur (styles/_theme.scss) sous le même attribut data-theme.
