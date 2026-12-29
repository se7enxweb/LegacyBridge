<?php

/**
 * @copyright Copyright (C) 2026 7x (se7enx.com). All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
namespace eZ\Bundle\EzPublishLegacyBundle\EventListener;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Keeps the lifetime Exponential gives the session cookie ("Remember me").
 *
 * Symfony sends the cookie of the session itself, with the lifetime of its own settings, and removes the one
 * Exponential has set. Exponential keeps the lifetime in the session.
 */
class SessionCookieListener implements EventSubscriberInterface
{
    /** eZSession::COOKIE_LIFETIME_KEY; an older Exponential does not have it */
    private const LIFETIME_KEY = 'eZSessionCookieLifetime';

    private int $lifetime = 0;

    public static function getSubscribedEvents(): array
    {
        // Symfony saves the session and sets its cookie at -1000
        return [
            KernelEvents::RESPONSE => [['readLifetime', -999], ['setLifetime', -1001]],
        ];
    }

    public function readLifetime(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $this->lifetime = 0;
        $request = $event->getRequest();
        if ($request->hasSession(true) && $request->getSession()->isStarted()) {
            $this->lifetime = max(0, (int)$request->getSession()->get(self::LIFETIME_KEY, 0));
        }
    }

    public function setLifetime(ResponseEvent $event): void
    {
        if (!$event->isMainRequest() || $this->lifetime === 0) {
            return;
        }

        $name = $event->getRequest()->getSession()->getName();
        foreach ($event->getResponse()->headers->getCookies() as $cookie) {
            if ($cookie->getName() === $name && !$cookie->isCleared()) {
                $event->getResponse()->headers->setCookie($cookie->withExpires(time() + $this->lifetime));
            }
        }
        $this->lifetime = 0;
    }
}
