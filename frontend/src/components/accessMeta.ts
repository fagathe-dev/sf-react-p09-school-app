import type { BadgeVariant } from 'core-react/ui';
import type { CourseAccess } from '@/types/api';
import type { IconName } from './Icon';

/** Libellé, variante de badge (kit core-react), icône et classe d'état de chaque niveau d'accès à un chapitre. */
export const ACCESS_META: Record<CourseAccess, { label: string; variant: BadgeVariant; icon: IconName; item: string }> = {
  locked: { label: 'Verrouillé', variant: 'neutral', icon: 'lock', item: 'is-locked' },
  available: { label: 'À commencer', variant: 'primary', icon: 'play', item: 'is-available' },
  in_progress: { label: 'En cours', variant: 'primary', icon: 'book', item: 'is-in-progress' },
  cooldown: { label: 'Pause 24 h', variant: 'warning', icon: 'clock', item: 'is-blocked' },
  deep_review_required: { label: 'Relecture requise', variant: 'warning', icon: 'eye', item: 'is-blocked' },
  validated: { label: 'Validé', variant: 'success', icon: 'check', item: 'is-validated' },
};
