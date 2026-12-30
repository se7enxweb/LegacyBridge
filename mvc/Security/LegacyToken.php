<?php

/**
 * @copyright Copyright (C) eZ Systems AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
namespace eZ\Publish\Core\MVC\Legacy\Security;

use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Security token for legacy mode usage.
 * Wraps the real token and ensures it is always marked as authenticated, authentication being done by legacy kernel.
 *
 * DO NOT USE OUTSIDE OF LEGACY MODE.
 */
class LegacyToken implements TokenInterface
{
    /**
     * @var TokenInterface
     */
    private $innerToken;

    public function __construct(TokenInterface $innerToken)
    {
        $this->innerToken = $innerToken;
    }

    /**
     * A copy has a user of its own.
     */
    public function __clone()
    {
        $this->innerToken = clone $this->innerToken;
    }

    public function __serialize(): array
    {
        return [$this->innerToken];
    }

    public function __unserialize(array $data): void
    {
        [$this->innerToken] = $data;
    }

    public function __toString(): string
    {
        return $this->innerToken->__toString();
    }

    public function getRoles(): array
    {
        return $this->innerToken->getRoleNames();
    }

    public function getRoleNames(): array
    {
        return $this->innerToken->getRoleNames();
    }

    public function getUserIdentifier(): string
    {
        return $this->innerToken->getUserIdentifier();
    }

    public function getUser(): ?UserInterface
    {
        return $this->innerToken->getUser();
    }

    public function setUser($user): void
    {
        $this->innerToken->setUser($user);
    }

    public function eraseCredentials(): void
    {
        $this->innerToken->eraseCredentials();
    }

    public function getAttributes(): array
    {
        return $this->innerToken->getAttributes();
    }

    public function setAttributes(array $attributes): void
    {
        $this->innerToken->setAttributes($attributes);
    }

    public function hasAttribute($name): bool
    {
        return $this->innerToken->hasAttribute($name);
    }

    public function getAttribute($name): mixed
    {
        return $this->innerToken->getAttribute($name);
    }

    public function setAttribute($name, $value): void
    {
        $this->innerToken->setAttribute($name, $value);
    }
}
