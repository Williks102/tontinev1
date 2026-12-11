import * as Sentry from '@sentry/react-native';

const PHONE = /\+?\d[\d\s.-]{7,}\d/g;

/** Supervision des plantages. Sans EXPO_PUBLIC_SENTRY_DSN (identifiant public, pas un secret), rien n'est envoyé. */
export function initSentry(): void {
  const dsn = process.env.EXPO_PUBLIC_SENTRY_DSN;
  if (!dsn) return;

  Sentry.init({
    dsn,
    sendDefaultPii: false,
    tracesSampleRate: 0,
    enableNativeNagger: false,
    // Aucune donnée sensible : ni utilisateur, ni corps de requête, ni en-têtes, ni numéro de téléphone dans les messages
    beforeSend(event) {
      delete event.user;
      delete event.request;
      delete event.extra;
      event.breadcrumbs = [];
      event.exception?.values?.forEach((v) => {
        if (v.value) v.value = v.value.replace(PHONE, '[numéro masqué]');
      });
      if (event.message) event.message = event.message.replace(PHONE, '[numéro masqué]');
      return event;
    },
  });
}
