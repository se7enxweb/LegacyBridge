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
use Symfony\Component\HttpFoundation\Session\Storage\SessionStorageInterface;

/**
 * Session storage handed to the legacy kernel when the session is configured with
 * "framework.session.storage_factory_id".
 *
 * There is no "session.storage" service in that set-up: Symfony creates the storage together with the
 * session of the main request. This storage acts on that session, so the legacy kernel starts and
 * regenerates the very session Symfony uses, as it does with "framework.session.storage_id".
 */
class LegacyRequestSessionStorage implements SessionStorageInterface
{
    /**
     * @var \Symfony\Component\HttpFoundation\RequestStack
     */
    private $requestStack;

    /**
     * @var \SessionHandlerInterface|null
     */
    private $saveHandler;

    public function __construct(RequestStack $requestStack, SessionHandlerInterface $saveHandler = null)
    {
        $this->requestStack = $requestStack;
        $this->saveHandler = $saveHandler;
    }

    public function start()
    {
        return $this->getSession()->start();
    }

    public function isStarted()
    {
        return $this->getSession()->isStarted();
    }

    public function getId()
    {
        return $this->getSession()->getId();
    }

    public function setId(string $id)
    {
        $this->getSession()->setId($id);
    }

    public function getName()
    {
        return $this->getSession()->getName();
    }

    public function setName(string $name)
    {
        $this->getSession()->setName($name);
    }

    public function regenerate(bool $destroy = false, ?int $lifetime = null)
    {
        return $this->getSession()->migrate($destroy, $lifetime);
    }

    public function save()
    {
        $this->getSession()->save();
    }

    /**
     * Clears the attributes of the session, the data the legacy kernel shares with Symfony.
     */
    public function clear()
    {
        $this->getSession()->clear();
    }

    public function getBag(string $name)
    {
        return $this->getSession()->getBag($name);
    }

    public function registerBag(SessionBagInterface $bag)
    {
        $this->getSession()->registerBag($bag);
    }

    public function getMetadataBag()
    {
        return $this->getSession()->getMetadataBag();
    }

    /**
     * The save handler of the session, as NativeSessionStorage::getSaveHandler() gives it to the legacy kernel.
     *
     * @return \SessionHandlerInterface|null
     */
    public function getSaveHandler()
    {
        return $this->saveHandler;
    }

    /**
     * Tells whether the main request has a session this storage can act on.
     */
    public function hasSession(): bool
    {
        $request = $this->requestStack->getMainRequest();

        return $request !== null && $request->hasSession();
    }

    private function getSession(): SessionInterface
    {
        $request = $this->requestStack->getMainRequest();
        if ($request === null || !$request->hasSession()) {
            throw new LogicException('The legacy kernel needs the session of the main request, and there is none.');
        }

        return $request->getSession();
    }
}
