<?php

/**
 * @copyright Copyright (C) 2026 7x (se7enx.com). All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
namespace eZ\Publish\Core\MVC\Legacy\Session;

use LogicException;
use SessionHandlerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\SessionBagInterface;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\HttpFoundation\Session\Storage\MetadataBag;
use Symfony\Component\HttpFoundation\Session\Storage\SessionStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * The session storage handed to the legacy kernel: the session of the main request.
 *
 * Symfony has no session or storage service, it creates both together with the main request. This storage acts on
 * that session, so the legacy kernel starts, renews and ends the very session the Platform uses.
 */
class LegacyRequestSessionStorage implements SessionStorageInterface
{
    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly ?SessionHandlerInterface $saveHandler = null,
        private readonly ?TokenStorageInterface $tokenStorage = null
    ) {
    }

    public function start(): bool
    {
        return $this->getSession()->start();
    }

    public function isStarted(): bool
    {
        return $this->getSession()->isStarted();
    }

    public function getId(): string
    {
        return $this->getSession()->getId();
    }

    public function setId(string $id): void
    {
        $this->getSession()->setId($id);
    }

    public function getName(): string
    {
        return $this->getSession()->getName();
    }

    public function setName(string $name): void
    {
        $this->getSession()->setName($name);
    }

    public function regenerate(bool $destroy = false, ?int $lifetime = null): bool
    {
        return $this->getSession()->migrate($destroy, $lifetime);
    }

    public function save(): void
    {
        $this->getSession()->save();
    }

    public function clear(): void
    {
        $this->getSession()->clear();
    }

    public function getBag(string $name): SessionBagInterface
    {
        return $this->getSession()->getBag($name);
    }

    public function registerBag(SessionBagInterface $bag): void
    {
        $this->getSession()->registerBag($bag);
    }

    public function getMetadataBag(): MetadataBag
    {
        return $this->getSession()->getMetadataBag();
    }

    /**
     * What the legacy kernel ends sessions with, as NativeSessionStorage::getSaveHandler() gives it.
     */
    public function getSaveHandler(): LegacyRequestSessionHandler
    {
        return new LegacyRequestSessionHandler($this->hasSession() ? $this->getSession() : null, $this->saveHandler, $this->tokenStorage);
    }

    /**
     * Whether there is a main request with a session: on the command line there is none.
     */
    public function hasSession(): bool
    {
        return $this->requestStack->getMainRequest()?->hasSession() ?? false;
    }

    private function getSession(): SessionInterface
    {
        if (!$this->hasSession()) {
            throw new LogicException('The legacy kernel needs the session of the main request, and there is none.');
        }

        return $this->requestStack->getMainRequest()->getSession();
    }
}
