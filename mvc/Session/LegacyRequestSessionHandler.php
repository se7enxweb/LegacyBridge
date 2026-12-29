<?php

/**
 * @copyright Copyright (C) 2026 7x (se7enx.com). All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
namespace eZ\Publish\Core\MVC\Legacy\Session;

use SessionHandlerInterface;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Ends sessions for the legacy kernel.
 *
 * Removing only the stored data of the running session is not enough: Symfony writes what it holds in memory back at
 * the end of the request, and with it the Platform's user. The running session is therefore invalidated, and the token
 * goes with it: the firewall would keep it in the session that follows.
 */
final class LegacyRequestSessionHandler
{
    public function __construct(
        private readonly ?SessionInterface $session,
        private readonly ?SessionHandlerInterface $saveHandler,
        private readonly ?TokenStorageInterface $tokenStorage = null
    ) {
    }

    public function destroy(string $sessionId): bool
    {
        if ($this->session !== null && $this->session->isStarted() && $this->session->getId() === $sessionId) {
            $this->tokenStorage?->setToken(null);

            return $this->session->invalidate();
        }

        return $this->saveHandler?->destroy($sessionId) ?? false;
    }

    public function gc(int $maxLifetime): int|false
    {
        return $this->saveHandler?->gc($maxLifetime) ?? false;
    }
}
