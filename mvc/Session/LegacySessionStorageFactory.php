<?php

/**
 * @copyright Copyright (C) 2026 7x (se7enx.com). All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
namespace eZ\Publish\Core\MVC\Legacy\Session;

use Closure;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Storage\SessionStorageFactoryInterface;
use Symfony\Component\HttpFoundation\Session\Storage\SessionStorageInterface;

/**
 * Session storage factory proxy for legacy.
 *
 * Used when the session is configured with "framework.session.storage_factory_id". Every storage the
 * configured factory creates is proxied by LegacySessionStorage, so the legacy session events are
 * triggered as they are with "framework.session.storage_id".
 */
class LegacySessionStorageFactory implements SessionStorageFactoryInterface
{
    /**
     * @var \Closure
     */
    private $legacyKernelClosure;

    /**
     * @var \Symfony\Component\HttpFoundation\Session\Storage\SessionStorageFactoryInterface
     */
    private $innerStorageFactory;

    public function __construct(Closure $legacyKernelClosure, SessionStorageFactoryInterface $innerStorageFactory)
    {
        $this->legacyKernelClosure = $legacyKernelClosure;
        $this->innerStorageFactory = $innerStorageFactory;
    }

    public function createStorage(?Request $request): SessionStorageInterface
    {
        return new LegacySessionStorage(
            $this->legacyKernelClosure,
            $this->innerStorageFactory->createStorage($request)
        );
    }
}
