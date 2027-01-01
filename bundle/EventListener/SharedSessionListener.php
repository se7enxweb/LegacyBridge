<?php

/**
 * @copyright Copyright (C) 2026 7x (se7enx.com). All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
namespace eZ\Bundle\EzPublishLegacyBundle\EventListener;

use eZ\Publish\Core\MVC\Legacy\Security\LegacyToken;
use eZ\Publish\Core\MVC\Legacy\Session\PlatformSignIn;
use eZUser;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\Core\Repository\Values\User\UserReference;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;

/**
 * One session for Exponential and the Platform on siteaccesses in legacy_mode.
 *
 * The service ezpublish_legacy.request_listener puts the user of Exponential into the repository and the token. Projects
 * may replace that service; what the shared session needs is therefore done here, before and after it.
 */
class SharedSessionListener implements EventSubscriberInterface
{
    /**
     * The token of the Platform, while the user of Exponential takes its place.
     *
     * @var \WeakMap<\Symfony\Component\HttpFoundation\Request, TokenInterface>
     */
    private \WeakMap $platformTokens;

    public function __construct(
        private readonly ConfigResolverInterface $configResolver,
        private readonly Repository $repository,
        private readonly TokenStorageInterface $tokenStorage,
        private readonly \Closure $legacyKernelClosure
    ) {
        $this->platformTokens = new \WeakMap();
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => [
                // After the siteaccess is matched (45), before the firewall checks the access to it (8)
                ['onKernelRequestBeforeFirewall', 9],
                // After the firewall, before ezpublish_legacy.request_listener changes the token (0)
                ['onKernelRequestAfterFirewall', 1],
            ],
            // Before the firewall keeps the token in the session (0)
            KernelEvents::RESPONSE => ['onKernelResponse', 8],
        ];
    }

    /**
     * The access to the siteaccess is checked for the user of Exponential.
     */
    public function onKernelRequestBeforeFirewall(RequestEvent $event): void
    {
        if (!$this->isLegacyModeWithSession($event)) {
            return;
        }

        PlatformSignIn::remove($event->getRequest()->getSession());
        $legacyUserId = $this->getLegacyUserId($event->getRequest());
        if ($legacyUserId !== 0) {
            $this->repository->getPermissionResolver()->setCurrentUserReference(new UserReference($legacyUserId));
        }
    }

    /**
     * What follows gets a token of its own, for this request only: the Platform's token stays as it is.
     */
    public function onKernelRequestAfterFirewall(RequestEvent $event): void
    {
        $token = $this->tokenStorage->getToken();
        if (!$token instanceof TokenInterface || !$this->isLegacyModeWithSession($event)) {
            return;
        }

        $this->platformTokens[$event->getRequest()] = $token;
        $this->tokenStorage->setToken($token instanceof LegacyToken ? clone $token : new LegacyToken(clone $token));
    }

    /**
     * The firewall keeps the token of the Platform's user in the session; the user of Exponential is for legacy_mode.
     */
    public function onKernelResponse(ResponseEvent $event): void
    {
        $token = $event->isMainRequest() ? ($this->platformTokens[$event->getRequest()] ?? null) : null;
        if ($token === null) {
            return;
        }

        unset($this->platformTokens[$event->getRequest()]);
        // Without a token somebody has signed out in the meantime
        if ($this->tokenStorage->getToken() !== null) {
            $this->tokenStorage->setToken($token);
        }
    }

    /**
     * A main request in legacy_mode that brings a session. Without one nobody is signed in, and none is started.
     */
    private function isLegacyModeWithSession(RequestEvent $event): bool
    {
        return $event->isMainRequest()
            && $this->configResolver->getParameter('legacy_mode')
            // A request can arrive without a session, for instance when an earlier listener rejected it
            && $event->getRequest()->hasSession()
            && $event->getRequest()->hasPreviousSession();
    }

    /**
     * The user signed in in Exponential, as Exponential says it: it ends a session that is no longer valid, for
     * instance after the password was changed. 0 when nobody is signed in, and for a request that Exponential answers
     * without the session, such as an image made on demand: the sign-in stays, and the next request asks again.
     */
    private function getLegacyUserId(Request $request): int
    {
        $session = $request->getSession();
        $sessionUserId = (int)$session->get(PlatformSignIn::USER_KEY);
        $anonymousUserId = (int)$this->configResolver->getParameter('anonymous_user_id');
        if ($sessionUserId === 0 || $sessionUserId === $anonymousUserId) {
            return 0;
        }

        $legacyUserId = ($this->legacyKernelClosure)()->runCallback(
            static function (): ?int {
                // Exponential's own word for this request. Whether its session runs says less: it also ends by a sign-out.
                if (($GLOBALS['eZSiteBasics']['session-required'] ?? true) === false) {
                    return null;
                }

                $user = eZUser::currentUser();

                return $user->isAnonymous() ? 0 : (int)$user->attribute('contentobject_id');
            },
            false,
            false
        );
        if ($legacyUserId === 0 && (int)$session->get(PlatformSignIn::USER_KEY) === $sessionUserId) {
            $session->set(PlatformSignIn::USER_KEY, $anonymousUserId);
        }

        return (int)$legacyUserId;
    }
}
