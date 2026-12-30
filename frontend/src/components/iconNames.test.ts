import { DS_ICONS } from 'core-react/icons';
import { describe, expect, it } from 'vitest';
import { APP_ICONS } from '@/ui/appIcons';
import { ICON_NAMES, trackIcon } from './iconNames';

describe('icônes du LMS', () => {
  it('résout chaque nom vers une icône du kit ou de appIcons.ts', () => {
    const missing = Object.entries(ICON_NAMES).filter(([, mdi]) => !(mdi in DS_ICONS) && !(mdi in APP_ICONS));
    expect(missing).toEqual([]);
  });

  it("donne une icône de repli aux parcours sans icône connue", () => {
    expect(trackIcon('pipeline')).toBe('pipeline');
    expect(trackIcon('inconnue')).toBe('route');
    expect(trackIcon(null)).toBe('route');
  });
});
