import type { CSSProperties } from 'react';
import { Icon as KitIcon } from 'core-react/icons';
import { ICON_NAMES, type IconName } from './iconNames';

export type { IconName } from './iconNames';

interface IconProps {
  name: IconName;
  size?: number;
  /** Libellé accessible ; sans lui, l'icône est décorative. */
  title?: string;
  className?: string;
  style?: CSSProperties;
}

/** Icône du LMS : proxy vers l'Icon du kit core-react (Material Design Icons du Design System). */
export const Icon = ({ name, size = 18, ...rest }: IconProps) => <KitIcon name={ICON_NAMES[name]} size={size} {...rest} />;
