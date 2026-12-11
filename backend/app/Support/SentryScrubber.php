<?php

namespace App\Support;

use Sentry\Event;
use Sentry\EventHint;

/** Retire d'un événement Sentry tout ce qui pourrait identifier un utilisateur ou ouvrir un compte. */
class SentryScrubber
{
    public static function scrub(Event $event, ?EventHint $hint = null): ?Event
    {
        $event->setRequest([
            'method' => $event->getRequest()['method'] ?? null,
            'url' => preg_replace('/\?.*$/', '', (string) ($event->getRequest()['url'] ?? '')),
        ]);
        $event->setUser(null);
        $event->setExtra([]);

        // Les messages d'exception peuvent contenir un numéro : on le masque
        foreach ($event->getExceptions() as $exception) {
            $exception->setValue(preg_replace('/\+?\d[\d\s.\-]{7,}\d/', '[numéro masqué]', $exception->getValue()));
        }
        if ($event->getMessage() !== null) {
            $event->setMessage(preg_replace('/\+?\d[\d\s.\-]{7,}\d/', '[numéro masqué]', $event->getMessage()));
        }

        return $event;
    }
}
