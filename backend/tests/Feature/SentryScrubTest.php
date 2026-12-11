<?php

namespace Tests\Feature;

use App\Support\SentryScrubber;
use Sentry\Event;
use Sentry\ExceptionDataBag;
use Sentry\UserDataBag;
use Tests\TestCase;

class SentryScrubTest extends TestCase
{
    public function test_events_lose_the_user_the_query_string_and_phone_numbers(): void
    {
        $event = Event::createEvent();
        $event->setUser(UserDataBag::createFromUserIdentifier('abc'));
        $event->setRequest(['method' => 'POST', 'url' => 'https://api.test/api/auth/login?phone=0707000001', 'data' => ['password' => 'secret'], 'headers' => ['Authorization' => 'Bearer x']]);
        $event->setExceptions([new ExceptionDataBag(new \RuntimeException('Échec pour +225 07 07 00 00 01'))]);

        $clean = SentryScrubber::scrub($event);

        $this->assertNull($clean->getUser());
        $this->assertSame(['method' => 'POST', 'url' => 'https://api.test/api/auth/login'], $clean->getRequest());
        $this->assertStringNotContainsString('07 07', $clean->getExceptions()[0]->getValue());
        $this->assertStringContainsString('[numéro masqué]', $clean->getExceptions()[0]->getValue());
    }

    public function test_sentry_is_disabled_without_a_dsn(): void
    {
        $this->assertEmpty(config('sentry.dsn'));
    }
}
