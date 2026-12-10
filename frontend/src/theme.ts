import type { ThemeConfig } from 'antd'

// Design tokens : colorError = rupture de stock, colorWarning = sous le seuil d'alerte.
// Contraste WCAG AA : texte >= 4.5:1, bordures de contrôle >= 3:1 (valeurs calculées sur les tokens générés).
export const theme: ThemeConfig = {
  token: {
    colorPrimary: '#1f5fa8',
    colorInfo: '#1f5fa8', // liens et Tag « Actif » : #1677ff par défaut (4.1:1)
    colorLinkHover: '#114282',
    colorError: '#b00020',
    colorErrorBg: '#fdeaec',
    colorWarning: '#a14b00',
    colorWarningBg: '#fff1e0',
    colorSuccess: '#21702a',
    colorSuccessBg: '#e6f4e7', // le fond dérivé (#b3bdb1) paraissait gris
    colorTextTertiary: 'rgba(0, 0, 0, 0.62)', // libellés, descriptions, icônes (0.45 par défaut : 3.4:1)
    colorTextPlaceholder: 'rgba(0, 0, 0, 0.62)',
    colorBorder: '#8c8c8c', // bordure des champs et cases (#d9d9d9 par défaut : 1.4:1)
    borderRadius: 6,
    fontSizeHeading1: 30, // titres de page en h1, à la taille d'un h2
    fontFamily: "system-ui, -apple-system, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif",
  },
  components: {
    Layout: { headerBg: '#ffffff', bodyBg: '#f5f6f8' },
  },
}
