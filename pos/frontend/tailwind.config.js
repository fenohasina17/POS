/** @type {import('tailwindcss').Config} */
import colors from 'tailwindcss/colors';

// Thème unique de la caisse : couleur de la société en primaire (rouge IGP par
// défaut, variables --color-primary-* de src/assets/main.css, remplacées au
// chargement par src/services/branding.js), ardoise (slate) pour les neutres.
// Succès, erreur et avertissement ont un sens : ils ne suivent pas la société.
// Les écrans n'utilisent que ces noms de couleurs ; les
// composants partagés (boutons, cartes, badges, modales…) sont dans
// src/assets/main.css.
const primary = Object.fromEntries(
  [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950].map((shade) => [
    shade,
    `rgb(var(--color-primary-${shade}) / <alpha-value>)`,
  ]),
);

export const content = [
  "./index.html",
  "./src/**/*.{vue,js,ts,jsx,tsx}",
];
export const theme = {
  extend: {
    colors: {
      primary,
      danger: colors.rose,
      success: colors.emerald,
      warning: colors.amber,
    },
  },
};
export const plugins = [];
