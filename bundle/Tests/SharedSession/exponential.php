<?php

/**
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */

/*
 * The parts of Exponential the shared session touches, reduced to what they do with the session variables.
 */
if (!interface_exists('ezpKernelHandler', false)) {
    interface ezpKernelHandler
    {
    }
}
if (!interface_exists('ezpWebBasedKernelHandler', false)) {
    interface ezpWebBasedKernelHandler extends ezpKernelHandler
    {
    }
}

if (!class_exists('ezpKernel', false)) {
    class ezpKernel
    {
        protected static $instance;

        public function __construct(ezpKernelHandler $handler)
        {
        }

        public function setUseExceptions($useExceptions): void
        {
        }

        public function runCallback(Closure $callback, $postReinitialize = true)
        {
            return $callback();
        }
    }
}

if (!class_exists('eZSession', false)) {
    final class eZSession
    {
        public static ?Symfony\Component\HttpFoundation\Session\SessionInterface $session = null;

        public static function issetkey(string $key, bool $forceStart = true): bool
        {
            return self::$session->has($key);
        }

        public static function get(string $key, mixed $default = null): mixed
        {
            return self::$session->get($key, $default);
        }

        public static function set(string $key, mixed $value): void
        {
            self::$session->set($key, $value);
        }

        public static function unsetkey(string $key, bool $forceStart = true): void
        {
            self::$session->remove($key);
        }
    }
}

if (!class_exists('eZUser', false)) {
    final class eZUser
    {
        public const NO_SESSION_REGENERATE = 1;
        public const ANONYMOUS = 10;

        /** Exponential ends the session at its next check, for instance after a changed password */
        public static bool $sessionIsEnded = false;

        private function __construct(private readonly int $id)
        {
        }

        public static function fetch(int $id): self
        {
            return new self($id);
        }

        public static function currentUser(): self
        {
            return new self(self::$sessionIsEnded || ($GLOBALS['eZSiteBasics']['session-required'] ?? true) === false ? self::ANONYMOUS : (int)eZSession::get('eZUserLoggedInID', self::ANONYMOUS));
        }

        public static function setCurrentlyLoggedInUser(self $user, int $id, int $flags = 0): void
        {
            eZSession::set('eZUserLoggedInID', $id);
        }

        public function isAnonymous(): bool
        {
            return $this->id === self::ANONYMOUS;
        }

        public function attribute(string $name): int
        {
            return $this->id;
        }
    }
}
