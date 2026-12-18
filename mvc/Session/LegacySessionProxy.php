<?php

/**
 * @copyright Copyright (C) eZ Systems AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
namespace eZ\Publish\Core\MVC\Legacy\Session;

use Symfony\Component\HttpFoundation\Session\Storage\Proxy\AbstractProxy;
use SessionHandlerInterface;
use SessionIdInterface;
use SessionUpdateTimestampHandlerInterface;
use Closure;
use ezpEvent;
use eZDB;
use eZSession;

/**
 * Session handler proxy for legacy.
 * Ensures that appropriate legacy session events are triggered whenever needed.
 */
class LegacySessionProxy extends AbstractProxy implements SessionHandlerInterface, SessionIdInterface, SessionUpdateTimestampHandlerInterface
{
    /**
     * @var callable
     */
    private $legacyKernelClosure;

    /**
     * @var SessionHandlerInterface|null
     */
    private $sessionHandler;

    public function __construct(Closure $legacyKernelClosure, SessionHandlerInterface $sessionHandler)
    {
        $this->legacyKernelClosure = $legacyKernelClosure;
        $this->sessionHandler = $sessionHandler;
        $this->wrapper = true;
        $this->saveHandlerName = ini_get('session.save_handler');
    }

    /**
     * @return \ezpKernelHandler
     */
    private function getLegacyKernel()
    {
        $closure = $this->legacyKernelClosure;

        return $closure();
    }

    public function open($savePath, $sessionName): bool
    {
        $return = (bool)$this->sessionHandler->open($savePath, $sessionName);

        if ($return === true) {
            $this->active = true;
        }

        return $return;
    }

    public function close(): bool
    {
        $this->active = false;

        return (bool)$this->sessionHandler->close();
    }

    #[\ReturnTypeWillChange]
    public function read($sessionId)
    {
        return (string)$this->sessionHandler->read($sessionId);
    }

    public function write($sessionId, $data): bool
    {
        return (bool)$this->sessionHandler->write($sessionId, $data);
    }

    public function destroy($sessionId): bool
    {
        $this->getLegacyKernel()->runCallback(
            static function () use ($sessionId) {
                ezpEvent::getInstance()->notify('session/destroy', [$sessionId]);
            },
            false
        );

        return (bool)$this->sessionHandler->destroy($sessionId);
    }

    #[\ReturnTypeWillChange]
    public function gc($maxlifetime)
    {
        $sessionHandler = $this->sessionHandler;

        return $this->getLegacyKernel()->runCallback(
            static function () use ($maxlifetime, $sessionHandler) {
                ezpEvent::getInstance()->notify('session/gc', [$maxlifetime]);
                $db = eZDB::instance();
                eZSession::triggerCallback('gc_pre', [$db, $maxlifetime]);

                $success = $sessionHandler->gc($maxlifetime);

                eZSession::triggerCallback('gc_post', [$db, $maxlifetime]);

                return $success;
            },
            false
        );
    }

    /**
     * A new session id, as Symfony's SessionHandlerProxy creates it. PHP 8.6 warns about a
     * session handler class without create_sid() and validateId(); PHP 9 will require them.
     */
    public function create_sid(): string
    {
        $sessionId = session_create_id();
        if ($sessionId === false) {
            throw new \RuntimeException('Unable to create a session ID.');
        }

        return $sessionId;
    }

    /**
     * Whether a session with this id exists (asked by PHP in session.use_strict_mode), as the
     * wrapped handler answers it; a handler that cannot tell accepts the id.
     */
    public function validateId($sessionId): bool
    {
        return !$this->sessionHandler instanceof SessionUpdateTimestampHandlerInterface
            || $this->sessionHandler->validateId($sessionId);
    }

    /**
     * Updates the timestamp of an unchanged session (session.lazy_write).
     */
    public function updateTimestamp($sessionId, $data): bool
    {
        return $this->sessionHandler instanceof SessionUpdateTimestampHandlerInterface
            ? $this->sessionHandler->updateTimestamp($sessionId, $data)
            : $this->write($sessionId, $data);
    }
}
