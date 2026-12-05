import { Text as RNText, TextInput as RNTextInput, type TextInputProps, type TextProps } from 'react-native';

/**
 * Texte et champ de saisie avec la police de l'application (Inter pour le texte, Sora pour les titres et montants).
 * React Native n'a pas de police par défaut héritée : on l'applique ici, sauf si une classe `font-*` est déjà donnée.
 */
const HAS_FONT = /(^|\s)font-(display|body-[a-z]+)(\s|$)/;

function withFont(className?: string) {
  if (className && HAS_FONT.test(className)) return className;
  return `font-body ${className ?? ''}`.trim();
}

export function Text({ className, ...props }: TextProps & { className?: string }) {
  return <RNText className={withFont(className)} {...props} />;
}

export function TextInput({ className, ...props }: TextInputProps & { className?: string }) {
  return <RNTextInput className={withFont(className)} {...props} />;
}
