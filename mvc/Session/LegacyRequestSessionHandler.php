<?php

/**
 * @copyright Copyright (C) 2026 7x (se7enx.com). All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
namespace eZ\Publish\Core\MVC\Legacy\Session;

use SessionHandlerInterface;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

/**
 * Ends sessions for the legacy kernel.
 *
 * Removing only the stored data of the running session is not enough: Symfony writes what it holds in memory back at
 * the end of the request, and with it the Platform's user. The running session is therefore invalidated.
 */
final class LegacyRequestSessionHandler
{
    public function __construct(
        private readonly ?SessionInterface $session,
        private readonly ?SessionHandlerInterface $saveHandler
    ) {
    }

    public function destroy(string $sessionId): bool
    {
        if ($this->session !== null && $this->session->isStarted() && $this->session->getId() === $sessionId) {
            return $this->session->invalidate();
        }

        return $this->saveHandler?->destroy($sessionId) ?? false;
    }

    public function gc(int $maxLifetime): int|false
    {
        return $this->saveHandler?->gc($maxLifetime) ?? false;
    }
}
