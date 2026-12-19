<?php

/**
 * @copyright Copyright (C) eZ Systems AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
namespace eZ\Bundle\EzPublishLegacyBundle\EventListener;

use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use eZ\Publish\Core\MVC\Legacy\Security\LegacyToken;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Ibexa\Core\MVC\Symfony\Security\User;

class RequestListener implements EventSubscriberInterface
{
    /**
     * @var \eZ\Publish\Core\MVC\ConfigResolverInterface
     */
    private $configResolver;

    /**
     * @var \eZ\Publish\API\Repository\Repository
     */
    private $repository;

    /**
     * @var \Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface
     */
    private $tokenStorage;

    public function __construct(ConfigResolverInterface $configResolver, Repository $repository, TokenStorageInterface $tokenStorage)
    {
        $this->configResolver = $configResolver;
        $this->repository = $repository;
        $this->tokenStorage = $tokenStorage;
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => 'onKernelRequest',
        ];
    }

    /**
     * If user is logged-in in legacy_mode (e.g. legacy admin interface),
     * will inject currently logged-in user in the repository.
     *
     * @param RequestEvent $event
     */
    public function onKernelRequest(RequestEvent $event)
    {
        /** @var \eZ\Publish\Core\MVC\ConfigResolverInterface $configResolver */
        $request = $event->getRequest();
        if (
            $event->getRequestType() !== HttpKernelInterface::MAIN_REQUEST
            || !$this->configResolver->getParameter('legacy_mode')
            // A request can arrive without a session, for instance when an earlier
            // listener rejected it; getSession() would throw SessionNotFoundException.
            || !$request->hasSession()
        ) {
            return;
        }

        $session = $request->getSession();
        if (!($session->isStarted() && $session->has('eZUserLoggedInID'))) {
            return;
        }

        try {
            $legacyUserId = (int)$session->get('eZUserLoggedInID');
            $token = $this->tokenStorage->getToken();

            // Check if token is already legacy token, and user already loaded by Platform
            if ($token instanceof LegacyToken &&
                $token->getUser() instanceof User &&
                $token->getUser()->getAPIUserReference()->getUserId() === $legacyUserId &&
                $this->repository->getPermissionResolver()->getCurrentUserReference()->getUserId() === $legacyUserId
            ) {
                // All seems ok, we can skip loading anything here
                return;
            }

            // Load user and set as current
            $apiUser = $this->repository->getUserService()->loadUser($legacyUserId);
            $this->repository->getPermissionResolver()->setCurrentUserReference($apiUser);

            if ($token instanceof TokenInterface) {
                $token->setUser(new User($apiUser));
                // Don't embed if we already have a LegacyToken, to avoid nested session storage.
                if (!$token instanceof LegacyToken) {
                    $this->tokenStorage->setToken(new LegacyToken($token));
                }
            }
        } catch (NotFoundException $e) {
            // Invalid user ID, the user may have been removed => invalidate the token and the session.
            $this->tokenStorage->setToken(null);
            $session->invalidate();
        }
    }
}
